#!/usr/bin/env bash
# Keeps trying to create the Always Free Ampere A1 VM "cactus-erp" until Oracle has capacity.
# Only VM.Standard.A1.Flex (4 OCPU/24 GB, then 2/12, then 1/6). Stop any time with Ctrl+C.
# Checks before every attempt that no cactus-erp exists; stops after the first success.
# Retried: "Out of host capacity" (random 120-300 s), 429 (wait doubles up to 15 min), network errors and HTTP 5xx
# (5 min wait, stops after 20 in a row). Any other error stops. Success also goes to A1-SUCCESS.txt (git-ignored).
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

# Exit if a cactus-erp instance exists that is not terminated (checked before every attempt).
assert_no_instance() {
  local existing
  existing=$("$OCI" --profile "$PROFILE" compute instance list --compartment-id "$COMPARTMENT_OCID" --display-name "$NAME" --all     --query 'data[?"lifecycle-state"!=`TERMINATED` && "lifecycle-state"!=`TERMINATING`].id' --raw-output 2>&1) || { echo "STOP: could not list instances: $existing" >&2; exit 1; }
  if [[ "$existing" == *ocid1.instance* ]]; then
    echo "STOP: '$NAME' already exists (not terminated): $existing. Nothing launched."
    exit 0
  fi
}

throttle=0
net_errors=0
attempt=0
while true; do
  for cfg in "${CONFIGS[@]}"; do
    assert_no_instance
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
      printf 'Created %s (%s)\nInstance: %s\nPublic IP: %s\nssh -i ~/.ssh/oracle_cactus ubuntu@%s\n' "$(date '+%F %T')" "$cfg" "$id" "$ip" "$ip" > "$DIR/A1-SUCCESS.txt"
      exit 0
    fi

    if grep -qiE 'TooManyRequests|"status": *429' <<<"$out"; then
      net_errors=0
      if [ "$throttle" -eq 0 ]; then throttle=240; else throttle=$((throttle * 2)); [ "$throttle" -gt 900 ] && throttle=900; fi
      echo "  429 TooManyRequests - waiting ${throttle}s"
      sleep "$throttle"
      continue
    fi
    if grep -qi 'out of host capacity' <<<"$out"; then
      throttle=0
      net_errors=0
      wait=$((120 + RANDOM % 181))
      echo "  Out of host capacity - waiting ${wait}s (Ctrl+C to stop)"
      sleep "$wait"
      continue
    fi
    # Network / transport failures and HTTP 5xx: wait 5 min (the instance check catches a request that did succeed).
    if grep -qiE 'ConnectTimeout|ReadTimeout|timed out|Connection ?Error|connection (reset|refused|aborted)|RemoteDisconnected|NewConnectionError|Name ?Resolution|getaddrinfo|Failed to resolve|Max retries exceeded|SSLError|"status": *5[0-9][0-9]|InternalError|ServiceUnavailable|Bad ?Gateway|Gateway ?Timeout' <<<"$out"; then
      net_errors=$((net_errors + 1))
      if [ "$net_errors" -ge 20 ]; then echo "STOP: 20 network/5xx errors in a row" >&2; echo "$out" >&2; exit 1; fi
      echo "  network/5xx error ($net_errors in a row) - waiting 300s"
      sleep 300
      continue
    fi

    echo "Launch failed with an error that retrying will not fix:" >&2
    echo "$out" >&2
    exit 1
  done
done
