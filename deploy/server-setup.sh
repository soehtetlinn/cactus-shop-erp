#!/usr/bin/env bash
# One-time setup of a fresh Ubuntu 22.04/24.04 VM (Oracle Cloud Always Free, Ampere A1 / arm64).
# Run as the default "ubuntu" user:  bash deploy/server-setup.sh
set -euo pipefail

echo "==> Installing Docker Engine + compose plugin"
if ! command -v docker >/dev/null; then
  curl -fsSL https://get.docker.com | sudo sh
  sudo usermod -aG docker "$USER"
fi

echo "==> Opening ports 80 and 443 in the VM firewall (Oracle images block them by default)"
for p in 80 443; do
  sudo iptables -C INPUT -p tcp --dport "$p" -j ACCEPT 2>/dev/null || sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport "$p" -j ACCEPT
done
sudo iptables -C INPUT -p udp --dport 443 -j ACCEPT 2>/dev/null || sudo iptables -I INPUT 6 -p udp --dport 443 -j ACCEPT
sudo apt-get install -y iptables-persistent >/dev/null 2>&1 || true
sudo netfilter-persistent save || true

echo "==> Daily database backup at 03:30 (keeps 14 days in ~/backups)"
mkdir -p "$HOME/backups"
( crontab -l 2>/dev/null | grep -v cactus-backup ; echo "30 3 * * * cd $(pwd) && bash deploy/backup.sh >> $HOME/backups/backup.log 2>&1 # cactus-backup" ) | crontab -

echo
echo "Done. Log out and back in (docker group), then:"
echo "  cp .env.production.example .env.production && nano .env.production"
echo "  bash deploy/deploy.sh"
echo "Also add Ingress rules for TCP 80 and 443 in the Oracle Cloud console (VCN > Security List)."
