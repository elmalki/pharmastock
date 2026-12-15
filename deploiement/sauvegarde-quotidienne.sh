#!/usr/bin/env bash
# Tourne dans le conteneur <projet>-sauvegarde : une sauvegarde de la base par nuit (03:30 UTC), 30 gardées.
# Au démarrage, en fait une tout de suite s'il n'y en a pas encore pour aujourd'hui.
set -uo pipefail
lire() { grep "^$1=" /app/.env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

sauver() {
  local base f
  base=$(lire DB_DATABASE)
  f=/sauvegardes/$base-quotidien-$(date +%Y%m%d).sql.gz
  if MYSQL_PWD=$(lire DB_PASSWORD) mysqldump -h "$(lire DB_HOST)" -u "$(lire DB_USERNAME)" \
       --single-transaction --no-tablespaces "$base" | gzip > "$f.tmp"; then
    mv "$f.tmp" "$f" && echo "$(date '+%F %T') sauvegarde $(basename "$f") $(du -h "$f" | cut -f1)"
  else
    rm -f "$f.tmp"; echo "$(date '+%F %T') ÉCHEC de la sauvegarde"
  fi
  ls -1t /sauvegardes/*-quotidien-*.sql.gz 2>/dev/null | tail -n +31 | xargs -r rm -f
}

ls /sauvegardes/*-quotidien-"$(date +%Y%m%d)".sql.gz >/dev/null 2>&1 || sauver
while true; do
  maintenant=$(date +%s); cible=$(date -d "03:30" +%s)
  [ "$cible" -le "$maintenant" ] && cible=$((cible + 86400))
  sleep $((cible - maintenant))
  sauver
done
