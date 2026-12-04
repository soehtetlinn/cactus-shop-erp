#!/usr/bin/env bash
# Keeps trying to create the Always Free Ampere A1 VM "cactus-erp" until Oracle has capacity.
# Only VM.Standard.A1.Flex (4 OCPU/24 GB, then 2/12, then 1/6). Stop any time with Ctrl+C.
# Needs: OCI CLI configured (~/.oci/config) and deploy/oracle/oci-launch.env (copy the .example).
set -uo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ENV_FILE="$DIR/oci-launch.env"
USER_DATA="$DIR/cloud-init.yaml"
NAME="cactus-erp"
SHAPE="VM.Standard.A1.Flex"
CONFIGS=('{"ocpus":4,"memoryInGBs":24}' '{"ocpus":2,"memoryInGBs":12}' '{"ocpus":1,"memoryInGBs":6}')

[ -f "$ENV_FILE" ] || { echo "Missing $ENV_FILE - copy oci-launch.env.example and fill it in." >&2; exit 1; }
# OCI CLI: on PATH, or the isolated venv at ~/.oci/cli-venv
OCI=$(command -v oci || true)
for c in "$HOME/.oci/cli-venv/Scripts/oci.exe" "$HOME/.oci/cli-venv/bin/oci"; do [ -z "$OCI" ] && [ -x "$c" ] && OCI="$c"; done
[ -n "$OCI" ] || { echo "OCI CLI not found - see README-oracle.md" >&2; exit 1; }

# Read KEY=VALUE lines without shell expansion (Windows paths keep their backslashes).
while IFS='=' read -r key value; do
  key="${key//[$'\r\t ']/}"
  [[ -z "$key" || "$key" == \#* ]] && continue
  value="${value%$'\r'}"
  printf -v "$key" '%s' "$value"
done < "$ENV_FILE"

for v in COMPARTMENT_OCID SUBNET_OCID IMAGE_OCID AVAILABILITY_DOMAIN SSH_PUBLIC_KEY_PATH; do
  if [[ -z "${!v:-}" || "${!v}" == *REPLACE_ME* ]]; then echo "Set $v in $ENV_FILE" >&2; exit 1; fi
done
PROFILE="${OCI_PROFILE:-DEFAULT}"
KEY_PATH="$SSH_PUBLIC_KEY_PATH"
if command -v cygpath >/dev/null; then KEY_PATH="$(cygpath -u "$KEY_PATH")"; fi
[ -f "$KEY_PATH" ] || { echo "SSH public key not found: $KEY_PATH" >&2; exit 1; }

echo "Checking that no '$NAME' instance exists yet..."
existing=$("$OCI" --profile "$PROFILE" compute instance list --compartment-id "$COMPARTMENT_OCID" --display-name "$NAME" --all \
  --query 'data[?"lifecycle-state"!=`TERMINATED`].id' --raw-output 2>&1) || { echo "$existing" >&2; exit 1; }
if [[ "$existing" == *ocid1.instance* ]]; then
  echo "An instance named '$NAME' already exists (not terminated): $existing" >&2
  echo "Delete it in the console first, or just use it. Nothing was launched." >&2
  exit 1
fi

attempt=0
while true; do
  for cfg in "${CONFIGS[@]}"; do
    attempt=$((attempt + 1))
    echo "[$(date '+%H:%M:%S')] attempt $attempt: $SHAPE $cfg"
    out=$("$OCI" --profile "$PROFILE" compute instance launch \
      --compartment-id "$COMPARTMENT_OCID" \
      --availability-domain "$AVAILABILITY_DOMAIN" \
      --shape "$SHAPE" --shape-config "$cfg" \
      --subnet-id "$SUBNET_OCID" --assign-public-ip true \
      --image-id "$IMAGE_OCID" --boot-volume-size-in-gbs 100 \
      --display-name "$NAME" \
      --ssh-authorized-keys-file "$KEY_PATH" \
      --user-data-file "$USER_DATA" \
      --wait-for-state RUNNING --max-wait-seconds 900 \
      --query 'data.id' --raw-output 2>&1)
    status=$?

    if [[ $status -eq 0 && "$out" == *ocid1.instance* ]]; then
      id=$(grep -o 'ocid1\.instance[^" ]*' <<<"$out" | head -1)
      ip=$("$OCI" --profile "$PROFILE" compute instance list-vnics --instance-id "$id" --query 'data[0]."public-ip"' --raw-output)
      echo
      echo "Created $NAME ($cfg)"
      echo "Instance: $id"
      echo "Public IP: $ip"
      echo "SSH (wait ~5 min for cloud-init):  ssh -i ~/.ssh/oracle_cactus ubuntu@$ip"
      echo "Windows:  ssh -i C:\\Users\\dell\\.ssh\\oracle_cactus ubuntu@$ip"
      exit 0
    fi

    if grep -qiE 'out of host capacity|"status": *500|InternalError|TooManyRequests|"status": *429' <<<"$out"; then
      wait=$((60 + RANDOM % 121))
      echo "  no capacity / busy - waiting ${wait}s (Ctrl+C to stop)"
      sleep "$wait"
      continue
    fi

    echo "Launch failed with an error that retrying will not fix:" >&2
    echo "$out" >&2
    exit 1
  done
done
