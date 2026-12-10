#!/usr/bin/env bash
# Met en ligne la version commitée sur le VPS. Depuis Git Bash sur le PC :
#   bash deploiement/deployer.sh          (pharmacie : pharmastock.kmt-service.com)
#   bash deploiement/deployer.sh para     (parapharmacie : para.kmt-service.com, même code)
#   bash deploiement/deployer.sh tout     (les deux)
# Étapes : build Vite dans WSL → bundle git + assets → envoi par SSH → installer-vps.sh sur le VPS.
set -euo pipefail
cd "$(dirname "$0")/.."

CLE=~/.ssh/id_ed25519_lrsmf_vps
VPS=ubuntu@51.75.161.73
TMP=$(mktemp -d)
case "${1:-}" in
  para) CIBLES=(parastock) ;;
  tout) CIBLES=(pharmastock parastock) ;;
  *)    CIBLES=(pharmastock) ;;
esac

if [ -n "$(git status --porcelain)" ]; then
  echo "Des modifications ne sont pas commitées : commitez d'abord (le serveur reçoit le dernier commit)." >&2
  exit 1
fi

echo "== Build des assets (WSL)"
MSYS_NO_PATHCONV=1 wsl -d Ubuntu-24.04 -u root -- bash /mnt/p/Devs/_outils/build-wsl.sh pharmastock public/build | tail -2

echo "== Paquet"
git bundle create "$TMP/pharmastock.bundle" master 2>/dev/null
tar -czf "$TMP/build.tgz" -C public build
cp deploiement/installer-vps.sh deploiement/relier-dwayno.sh "$TMP/"

echo "== Envoi et installation"
ssh -i "$CLE" -o BatchMode=yes "$VPS" 'mkdir -p ~/deploy-pharmastock'
scp -q -i "$CLE" "$TMP/pharmastock.bundle" "$TMP/build.tgz" "$TMP/installer-vps.sh" "$TMP/relier-dwayno.sh" "$VPS:deploy-pharmastock/"
for c in "${CIBLES[@]}"; do
  echo "-- $c"
  ssh -i "$CLE" -o BatchMode=yes "$VPS" "bash ~/deploy-pharmastock/installer-vps.sh $c 2>&1 | tail -15"
done
rm -rf "$TMP"

echo "== Vérification"
sleep 3
for c in "${CIBLES[@]}"; do
  d=$([ "$c" = parastock ] && echo para.kmt-service.com || echo pharmastock.kmt-service.com)
  curl -s -o /dev/null -w "https://$d/login -> %{http_code}\n" "https://$d/login"
done
