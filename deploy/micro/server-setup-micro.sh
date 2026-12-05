#!/usr/bin/env bash
# One-time setup of the Oracle Always Free AMD micro VM (VM.Standard.E2.1.Micro, Ubuntu 24.04 Minimal, 1 GB RAM).
# Run as "ubuntu":  bash server-setup-micro.sh
# Swap, security updates, key-only SSH, ports 80/443 in iptables, Docker Engine + compose with capped logs.
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive

echo "==> 2 GB swap (swappiness 10)"
if ! swapon --show | grep -q /swapfile; then
  sudo fallocate -l 2G /swapfile
  sudo chmod 600 /swapfile
  sudo mkswap /swapfile >/dev/null
  sudo swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab >/dev/null
fi
echo 'vm.swappiness=10' | sudo tee /etc/sysctl.d/99-cactus-swap.conf >/dev/null
sudo sysctl -q -p /etc/sysctl.d/99-cactus-swap.conf

echo "==> apt upgrade + unattended security upgrades"
sudo apt-get update -q
sudo apt-get -y -q -o Dpkg::Options::=--force-confold upgrade
sudo apt-get install -y -q unattended-upgrades iptables-persistent ca-certificates curl gzip nano
echo 'APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";' | sudo tee /etc/apt/apt.conf.d/20auto-upgrades >/dev/null

echo "==> SSH: keys only"
echo 'PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin no' | sudo tee /etc/ssh/sshd_config.d/99-cactus.conf >/dev/null
sudo sshd -t && (sudo systemctl reload ssh || sudo systemctl reload sshd)

echo "==> Firewall: allow 80/443 (Oracle images block them), keep 22, persist"
for p in 80 443; do
  sudo iptables -C INPUT -p tcp --dport "$p" -m state --state NEW -j ACCEPT 2>/dev/null \
    || sudo iptables -I INPUT 5 -p tcp --dport "$p" -m state --state NEW -j ACCEPT
done
sudo iptables -C INPUT -p udp --dport 443 -j ACCEPT 2>/dev/null || sudo iptables -I INPUT 5 -p udp --dport 443 -j ACCEPT
sudo netfilter-persistent save

echo "==> Docker Engine + compose plugin, logs capped at 3 x 10 MB per container"
if ! command -v docker >/dev/null; then
  curl -fsSL https://get.docker.com | sudo sh
fi
sudo usermod -aG docker "$USER"
echo '{ "log-driver": "json-file", "log-opts": { "max-size": "10m", "max-file": "3" } }' | sudo tee /etc/docker/daemon.json >/dev/null
sudo systemctl restart docker
# Docker's own iptables rules must survive reboot next to ours: netfilter-persistent loads first, Docker adds its chains after.

echo "==> Daily database backup at 03:30 (keeps 14 days in ~/backups)"
mkdir -p "$HOME/backups"
( crontab -l 2>/dev/null | grep -v cactus-backup ; echo "30 3 * * * cd $HOME/cactus && bash deploy/micro/backup-micro.sh >> $HOME/backups/backup.log 2>&1 # cactus-backup" ) | crontab -

free -m
echo "Done. Log out and back in once (docker group)."
