#!/usr/bin/env bash
# Met à jour une installation sur le VPS. À lancer sur le VPS :
#   bash ~/deploy-pharmastock/installer-vps.sh              (pharmastock : la pharmacie)
#   bash ~/deploy-pharmastock/installer-vps.sh parastock    (la parapharmacie, même code)
# Attend dans ~/deploy-pharmastock : pharmastock.bundle (git bundle) et build.tgz (public/build compilé sur le PC).
# Ne touche à aucun autre projet. Le .env et vendor ne bougent pas.
set -euo pipefail

PROJET=${1:-pharmastock}
SRC=~/deploy-pharmastock
DIR=/opt/stack/projects/$PROJET
APP=$DIR/app
[ -d "$APP" ] || { echo "Introuvable : $APP"; exit 1; }

echo "== 1. Sauvegarde de la base avant mise à jour (5 dernières gardées)"
mkdir -p "$DIR/sauvegardes" && chmod 700 "$DIR/sauvegardes"
BASE=$(sudo grep '^DB_DATABASE=' "$APP/.env" | cut -d= -f2)
sudo docker exec kmt-mysql sh -c "mysqldump -uroot -p\"\$MYSQL_ROOT_PASSWORD\" --single-transaction --routines $BASE" \
  | gzip > "$DIR/sauvegardes/$BASE-avant-maj-$(date +%Y%m%d-%H%M).sql.gz"
ls -1t "$DIR"/sauvegardes/*-avant-maj-*.sql.gz | tail -n +6 | xargs -r rm -f
ls -1t "$DIR"/sauvegardes | head -1

echo "== 2. Code"
sudo chown -R ubuntu:ubuntu "$APP/storage" "$APP/bootstrap/cache"
git -C "$APP" fetch -q "$SRC/pharmastock.bundle" master:refs/remotes/bundle/master
git -C "$APP" reset -q --hard bundle/master
git -C "$APP" log --oneline -1
sudo rm -rf "$APP/public/build" && sudo tar -xzf "$SRC/build.tgz" -C "$APP/public"
sudo chown -R 33:33 "$APP/storage" "$APP/bootstrap/cache"

echo "== 3. Réglages de production, planificateur et sauvegarde de nuit"
# Jamais de mode debug en ligne (il affiche le code et la configuration en cas d'erreur).
sudo sed -i -e 's/^APP_ENV=.*/APP_ENV=production/' -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' -e 's/^LOG_LEVEL=.*/LOG_LEVEL=warning/' "$APP/.env"
# Sessions chiffrées, cookie envoyé en HTTPS seulement.
regle() { if sudo grep -q "^$1=" "$APP/.env"; then sudo sed -i "s/^$1=.*/$1=$2/" "$APP/.env"; else echo "$1=$2" | sudo tee -a "$APP/.env" >/dev/null; fi; }
regle SESSION_ENCRYPT true
regle SESSION_SECURE_COOKIE true
sed "s/__P__/$PROJET/g" "$APP/deploiement/docker-compose.override.yml" > "$DIR/docker-compose.override.yml"
cp "$APP/deploiement/sauvegarde-quotidienne.sh" "$DIR/sauvegarde-quotidienne.sh"
(cd "$DIR" && sudo docker compose up -d planif sauvegarde 2>&1 | sed "/^\s*$/d" | tail -3)

echo "== 4. Base et caches"
A="sudo docker exec -u 33 -e HOME=/tmp -w /var/www/html $PROJET-app php artisan"
$A migrate --force
# Le référentiel des médicaments ne sert qu'à la pharmacie.
if [ "$PROJET" = pharmastock ]; then $A pharmastock:importer-medicaments --si-vide; fi
$A optimize:clear >/dev/null
sudo docker restart "$PROJET-planif" >/dev/null   # relit le nouveau code

echo "== Terminé"
sudo docker ps --format "{{.Names}}\t{{.Status}}" | grep "$PROJET"
