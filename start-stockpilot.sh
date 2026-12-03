#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"

if ! command -v docker >/dev/null 2>&1; then
  echo "Docker is not installed in this environment. Install/start Docker Engine."
  exit 1
fi
if ! docker info >/dev/null 2>&1; then
  echo "Docker daemon is not running or your user cannot access it."
  echo "Try: sudo systemctl start docker"
  echo "If access is denied: sudo usermod -aG docker \"\$USER\"  (then restart WSL)."
  exit 1
fi
if ! docker compose version >/dev/null 2>&1; then
  echo "Docker Compose is missing. Install the Compose plugin for your Docker installation."
  exit 1
fi

if [ ! -f .env ]; then cp .env.example .env; fi
if grep -q '^ADMIN_PASSWORD=change-this-to-a-long-unique-password$' .env; then
  password=$(openssl rand -hex 16)
  sed -i "s/^ADMIN_PASSWORD=.*/ADMIN_PASSWORD=$password/" .env
  echo "New admin password (save it now): $password"
fi
chmod 600 .env || true
docker compose up -d --build
docker compose ps
echo "Dashboard: http://localhost/"
echo "PHP backend: http://localhost/api.php?action=health"
if command -v explorer.exe >/dev/null 2>&1; then explorer.exe 'http://localhost/' >/dev/null 2>&1 || true; fi
