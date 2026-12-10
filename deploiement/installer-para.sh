#!/usr/bin/env bash
# Première installation de la parapharmacie (même code que PharmaStock, OFFICINE_TYPE=parapharmacie), sur le VPS :
#   bash ~/deploy-pharmastock/installer-para.sh
# Projet séparé : /opt/stack/projects/parastock, base « parastock », conteneurs parastock-app / parastock-web,
# domaine para.kmt-service.com. Ne touche à aucun autre projet (PharmaStock n'est que lu, pour copier vendor).
# Attend dans ~/deploy-pharmastock : pharmastock.bundle, build.tgz. Variable PARA_MDP : mot de passe des comptes de démo.
set -euo pipefail

SRC=~/deploy-pharmastock
DIR=/opt/stack/projects/parastock
APP=$DIR/app
MODELE=/opt/stack/projects/pharmastock
DOMAINE=para.kmt-service.com
[ -e "$DIR" ] && { echo "$DIR existe déjà : utilisez la mise à jour (deployer-para.sh)."; exit 1; }
[ -n "${PARA_MDP:-}" ] || { echo "PARA_MDP manquant."; exit 1; }

PORT=8120; while sudo ss -ltn | grep -q "127.0.0.1:$PORT "; do PORT=$((PORT + 1)); done
echo "== 1. Dossier et conteneurs (port local $PORT)"
sudo mkdir -p "$DIR" && sudo chown ubuntu:ubuntu "$DIR"
sed -e 's/^name: pharmastock/name: parastock/' -e 's/pharmastock-/parastock-/g' -e "s/127.0.0.1:8110:80/127.0.0.1:$PORT:80/" \
  "$MODELE/docker-compose.yml" > "$DIR/docker-compose.yml"
cp "$MODELE/nginx.conf" "$DIR/nginx.conf"
sed -i 's/pharmastock-app/parastock-app/g' "$DIR/nginx.conf"

echo "== 2. Code (vendor copié de PharmaStock, puis dernier commit)"
sudo rsync -a --exclude '.env' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/*' \
  --exclude 'storage/framework/views/*' --exclude 'storage/app/*' --exclude 'public/build' "$MODELE/app/" "$APP/"
sudo chown -R ubuntu:ubuntu "$APP"
git -C "$APP" fetch -q "$SRC/pharmastock.bundle" master:refs/remotes/bundle/master
git -C "$APP" reset -q --hard bundle/master
git -C "$APP" log --oneline -1
tar -xzf "$SRC/build.tgz" -C "$APP/public"

echo "== 3. Base de données dédiée"
MDP_BASE=$(openssl rand -hex 20)
sudo docker exec -i kmt-mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD"' <<SQL
CREATE DATABASE IF NOT EXISTS parastock CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'parastock'@'%' IDENTIFIED BY '$MDP_BASE';
ALTER USER 'parastock'@'%' IDENTIFIED BY '$MDP_BASE';
GRANT ALL PRIVILEGES ON parastock.* TO 'parastock'@'%';
FLUSH PRIVILEGES;
SQL

echo "== 4. .env (production, sans debug)"
cat > "$APP/.env" <<ENV
APP_NAME='KMT Parapharmacie'
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_TIMEZONE=UTC
APP_URL=https://$DOMAINE
APP_LOCALE=fr
APP_FALLBACK_LOCALE=fr
LOG_CHANNEL=stack
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=kmt-mysql
DB_PORT=3306
DB_DATABASE=parastock
DB_USERNAME=parastock
DB_PASSWORD=$MDP_BASE
SESSION_DRIVER=database
SESSION_LIFETIME=120
CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=log
OFFICINE_TYPE=parapharmacie
OFFICINE_MARGE=30
OFFICINE_TVA=20
ENV
unset MDP_BASE
chmod 640 "$APP/.env"
sudo chown -R 33:33 "$APP/storage" "$APP/bootstrap/cache" "$APP/.env"

echo "== 5. Démarrage et base"
(cd "$DIR" && sudo docker compose up -d)
A="sudo docker exec -u 33 -e HOME=/tmp -w /var/www/html parastock-app php artisan"
$A key:generate --force >/dev/null
$A migrate --force
sudo docker exec -u 33 -e HOME=/tmp -e PARA_MDP="$PARA_MDP" -w /var/www/html parastock-app php artisan db:seed --class=ParapharmacieSeeder --force
$A pharmastock:demo-activite --jours=30
$A optimize:clear >/dev/null

echo "== 6. Caddy ($DOMAINE)"
printf '%s {\n\tencode gzip\n\treverse_proxy 127.0.0.1:%s\n}\n' "$DOMAINE" "$PORT" | sudo tee /opt/stack/proxy/sites/parastock.caddy >/dev/null
sudo docker exec kmt-proxy caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
sudo docker exec kmt-proxy caddy reload --config /etc/caddy/Caddyfile --adapter caddyfile

echo "== Terminé"
sudo docker ps --format "{{.Names}}\t{{.Status}}" | grep parastock
