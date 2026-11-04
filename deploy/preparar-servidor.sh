#!/bin/bash
# Prepara una VM Ubuntu 24.04 nueva: Docker, rotación de logs de Docker,
# swap de 2 GB y actualizaciones. Se pega como "launch script" de Lightsail
# (Lightsail lo ejecuta como shell, por eso no es cloud-config) o se corre a
# mano: sudo bash deploy/preparar-servidor.sh. Se puede repetir sin daño.
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive

apt-get update -q
apt-get -y -q -o Dpkg::Options::=--force-confold upgrade
apt-get install -y -q docker.io docker-compose-v2

mkdir -p /etc/docker
echo '{"log-driver":"json-file","log-opts":{"max-size":"10m","max-file":"3"}}' > /etc/docker/daemon.json

if ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
sysctl -w vm.swappiness=10
echo 'vm.swappiness=10' > /etc/sysctl.d/99-swappiness.conf

systemctl enable --now docker
systemctl restart docker
usermod -aG docker ubuntu
mkdir -p /opt/rm-sports
chown ubuntu:ubuntu /opt/rm-sports
