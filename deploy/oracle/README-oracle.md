# Oracle Cloud Always Free VM ဖန်တီးခြင်း (A1 capacity မရတဲ့ ပြဿနာ ဖြေရှင်းနည်း)

Singapore မှာ "Out of host capacity" ဖြစ်ပြီး console က timeout ဖြစ်နေရင် ဒီ script က **A1 ရတဲ့အထိ အလိုအလျောက် ထပ်ခါထပ်ခါ ကြိုးစား** ပေးပါတယ်။
Script က **VM.Standard.A1.Flex (Always Free)** ကိုပဲ သုံးတယ် — 4 OCPU/24 GB → 2/12 → 1/6 အစဉ်လိုက် စမ်းတယ်။ တခြား shape ဘယ်တော့မှ မသုံးဘူး။

> ⚠️ **Pay As You Go ကို ဘယ်တော့မှ upgrade မလုပ်ပါနဲ့။** Always Free ကန့်သတ်ချက်: A1 စုစုပေါင်း **4 OCPU / 24 GB RAM**၊ block storage စုစုပေါင်း **200 GB** (ဒီ VM က boot disk 100 GB သုံးတယ်)။ ဒီအတွင်းမှာဆို ပိုက်ဆံ မကုန်ပါ။

## ၁။ OCI CLI ထည့်ခြင်း (Windows)

PowerShell ကို ဖွင့်ပြီး:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -Command "iex ((New-Object System.Net.WebClient).DownloadString('https://raw.githubusercontent.com/oracle/oci-cli/master/scripts/install/install.ps1'))"
```

မေးတာတွေကို Enter နှိပ်ပြီး default ယူပါ။ ပြီးရင် PowerShell ပိတ်ပြီး ပြန်ဖွင့် → `oci --version` စစ်ပါ။

## ၂။ API key ဖန်တီးခြင်း (console မှာ တစ်ကြိမ်ပဲ)

1. cloud.oracle.com → ညာဘက်အပေါ် **Profile** အိုင်ကွန် → **My profile** (User settings) → **API keys** → **Add API key**။
2. **Generate API key pair** → **Download private key** (ဥပမာ `oci_api_key.pem`) → `C:\Users\dell\.oci\` folder ထဲ ထားပါ။
3. **Add** နှိပ်ရင် **Configuration file preview** ပေါ်လာမယ် → အဲဒါကို copy ကူးပြီး `C:\Users\dell\.oci\config` ဖိုင်ထဲ paste လုပ်ပါ။
   `key_file=` လိုင်းကို ဒေါင်းထားတဲ့ ဖိုင်လမ်းကြောင်းနဲ့ ပြင်ပါ (ဥပမာ `key_file=C:\Users\dell\.oci\oci_api_key.pem`)။
4. စစ်ရန်: `oci iam region list` — region စာရင်း ပြရင် အဆင်ပြေပြီ။

Private key နဲ့ config ဖိုင်ကို git ထဲ (သို့) ဘယ်သူ့ကိုမှ မပေးပါနဲ့။

## ၃။ OCID တွေ ရှာခြင်း → `oci-launch.env`

`deploy\oracle\oci-launch.env.example` ကို `deploy\oracle\oci-launch.env` အဖြစ် copy ကူးပြီး ဖြည့်ပါ (ဒီဖိုင်ကို git က ignore လုပ်ထားတယ်)။

| ဖြည့်ရမယ့်အရာ | ဘယ်မှာ ရှာမလဲ |
| --- | --- |
| `COMPARTMENT_OCID` | config ထဲက `tenancy=` OCID (root compartment) ကို သုံးလို့ရတယ် |
| `AVAILABILITY_DOMAIN` | `oci iam availability-domain list --query "data[].name"` (ဥပမာ `xxxx:AP-SINGAPORE-1-AD-1`) |
| `SUBNET_OCID` | အောက်က VCN အပိုင်း ကြည့်ပါ |
| `IMAGE_OCID` | `oci compute image list --compartment-id <COMPARTMENT_OCID> --operating-system "Canonical Ubuntu" --operating-system-version "24.04" --shape VM.Standard.A1.Flex --sort-by TIMECREATED --query "data[0].{name:\"display-name\",id:id}"` — နာမည်မှာ **aarch64** ပါရမယ် |
| `SSH_PUBLIC_KEY_PATH` | `C:\Users\dell\.ssh\oracle_cactus.pub` (မရှိသေးရင် `ssh-keygen -t ed25519 -f C:\Users\dell\.ssh\oracle_cactus`) |

**VCN / subnet:** console မှာ စမ်းခဲ့တုန်းက **cactus-vcn** နဲ့ public subnet **cactus-public** ဖန်တီးပြီးသား ဖြစ်နိုင်တယ် — ရှိရင် အဲဒါကို ပြန်သုံးပါ:

```powershell
oci network vcn list --compartment-id <COMPARTMENT_OCID> --query "data[].{name:\"display-name\",id:id}"
oci network subnet list --compartment-id <COMPARTMENT_OCID> --vcn-id <VCN_OCID> --query "data[].{name:\"display-name\",id:id}"
```

မရှိရင် console → **Networking → Virtual cloud networks → Start VCN Wizard → "Create VCN with Internet Connectivity"** → နာမည် `cactus-vcn` → Next → Create။ ပြီးရင် public subnet ရဲ့ OCID ကို ယူပါ။

**Port 80/443 ဖွင့်ရန် (console မှာ တစ်ကြိမ်):** VCN → public subnet → Security List (Default) → **Add Ingress Rules** → Source `0.0.0.0/0`, TCP, Destination port `80` နဲ့ `443` (နှစ်ခု)။ VM ထဲက firewall ကို cloud-init က ဖွင့်ပေးပြီးသား။

## ၄။ Script run ခြင်း

```powershell
cd C:\Users\dell\projects\cactus-shop
powershell -ExecutionPolicy Bypass -File deploy\oracle\launch-a1.ps1
```

(Git Bash / Linux ဆို `bash deploy/oracle/launch-a1.sh`)

- Capacity မရရင် စက္ကန့် 60–180 စောင့်ပြီး ထပ်ကြိုးစားတယ် — ရတဲ့အထိ (နာရီပေါင်းများစွာ/ရက်အနည်းငယ် ကြာနိုင်) ဖွင့်ထားလိုက်ပါ။ ရပ်ချင်ရင် **Ctrl+C**။
- `cactus-erp` နာမည်နဲ့ VM ရှိပြီးသားဆို ဘာမှ မလုပ်ဘဲ ရပ်မယ် (နှစ်လုံး မဖြစ်အောင်)။
- ရသွားရင် Public IP နဲ့ ssh command ပြမယ်:
  `ssh -i C:\Users\dell\.ssh\oracle_cactus ubuntu@<IP>` (သို့) `deploy@<IP>`
- VM စတက်ပြီး ၅ မိနစ်လောက်မှာ cloud-init ပြီးမယ် (`/var/lib/cactus-ready` ဖိုင် ပေါ်လာရင် ပြီးပြီ)။ Docker, deploy user, port 80/443, fail2ban, auto security update, 4 GB swap အကုန် ထည့်ပြီးသား၊ password login ပိတ်ထားတယ်။

## ၅။ ပြီးရင်

VM ထဲမှာ repo ကို clone လုပ်ပြီး အဓိက README ရဲ့ **Production** အပိုင်း (`.env.production` ဖြည့်၊ `bash deploy/deploy.sh`) အတိုင်း ဆက်လုပ်ပါ။ Domain မရှိသေးရင် `erp.<IP-ကို-dash-နဲ့>.sslip.io` သုံးပါ။
