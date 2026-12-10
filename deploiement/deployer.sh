#!/usr/bin/env bash
# Met en ligne la version commitée de pharmastock sur le VPS (pharmastock.kmt-service.com).
# À lancer depuis Git Bash sur le PC : bash deploiement/deployer.sh
# Étapes : build Vite dans WSL → bundle git + assets → envoi par SSH → installer-vps.sh sur le VPS.
set -euo pipefail
cd "$(dirname "$0")/.."

CLE=~/.ssh/id_ed25519_lrsmf_vps
VPS=ubuntu@51.75.161.73
TMP=$(mktemp -d)

if [ -n "$(git status --porcelain)" ]; then
  echo "Des modifications ne sont pas commitées : commitez d'abord (le serveur reçoit le dernier commit)." >&2
  exit 1
fi

echo "== Build des assets (WSL)"
MSYS_NO_PATHCONV=1 wsl -d Ubuntu-24.04 -u root -- bash /mnt/p/Devs/_outils/build-wsl.sh pharmastock public/build | tail -2

echo "== Paquet"
git bundle create "$TMP/pharmastock.bundle" master 2>/dev/null
tar -czf "$TMP/build.tgz" -C public build
cp deploiement/installer-vps.sh "$TMP/"

echo "== Envoi et installation"
ssh -i "$CLE" -o BatchMode=yes "$VPS" 'mkdir -p ~/deploy-pharmastock'
scp -q -i "$CLE" "$TMP/pharmastock.bundle" "$TMP/build.tgz" "$TMP/installer-vps.sh" "$VPS:deploy-pharmastock/"
ssh -i "$CLE" -o BatchMode=yes "$VPS" 'bash ~/deploy-pharmastock/installer-vps.sh 2>&1 | tail -15'
rm -rf "$TMP"

echo "== Vérification"
sleep 3
for p in login; do
  curl -s -o /dev/null -w "https://pharmastock.kmt-service.com/$p -> %{http_code}\n" "https://pharmastock.kmt-service.com/$p"
done
