#!/usr/bin/env bash
# Met à jour pharmastock sur le VPS. À lancer sur le VPS : bash ~/deploy-pharmastock/installer-vps.sh
# Attend dans ~/deploy-pharmastock : pharmastock.bundle (git bundle) et build.tgz (public/build compilé sur le PC).
# Ne touche à aucun autre projet. Le .env et vendor ne bougent pas.
set -euo pipefail

SRC=~/deploy-pharmastock
DIR=/opt/stack/projects/pharmastock
APP=$DIR/app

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

echo "== 3. Base et caches"
sudo docker exec -u 33 -w /var/www/html pharmastock-app php artisan migrate --force
sudo docker exec -u 33 -w /var/www/html pharmastock-app php artisan pharmastock:importer-medicaments --si-vide
sudo docker exec -u 33 -w /var/www/html pharmastock-app php artisan optimize:clear >/dev/null

echo "== Terminé"
sudo docker ps --format "{{.Names}}\t{{.Status}}" | grep pharmastock
