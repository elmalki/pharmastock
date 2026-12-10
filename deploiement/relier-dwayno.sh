#!/usr/bin/env bash
# Relie une installation PharmaStock (pharmacie ou parapharmacie) à Dwayno. À lancer SUR LE VPS :
#   bash relier-dwayno.sh <projet> <pharmacie|parapharmacie> <id pharmacie Dwayno> "<nom de la caisse>"
# La clé est créée dans Dwayno et écrite directement dans le .env du projet : elle n'est jamais affichée.
# Ne fait rien si le .env a déjà une clé (pour la changer : la désactiver dans Dwayno, retirer DWAYNO_CLE, relancer).
set -euo pipefail
PROJET=$1; TYPE=$2; PHARMACIE=$3; NOM=$4
ENV=/opt/stack/projects/$PROJET/app/.env
[[ $TYPE == pharmacie || $TYPE == parapharmacie ]] || { echo "type : pharmacie ou parapharmacie"; exit 1; }
sudo test -f "$ENV" || { echo "Introuvable : $ENV"; exit 1; }

if sudo grep -q '^DWAYNO_CLE=dwpv_' "$ENV"; then
  echo "$PROJET : déjà relié à Dwayno."
else
  CLE=$(sudo docker exec -u 33 -e HOME=/tmp -w /var/www/html dwayno-app php artisan tinker --execute="[\$p, \$c] = App\Models\PointDeVente::creer($PHARMACIE, '$NOM', '$TYPE'); echo \$c;" | tr -d '\r\n')
  [[ $CLE == dwpv_* ]] || { echo "Création de la clé impossible."; exit 1; }
  sudo sed -i '/^DWAYNO_URL=/d;/^DWAYNO_CLE=/d;/^OFFICINE_TYPE=/d' "$ENV"
  printf '\nOFFICINE_TYPE=%s\nDWAYNO_URL=https://pharma.kmt-service.com\nDWAYNO_CLE=%s\n' "$TYPE" "$CLE" | sudo tee -a "$ENV" >/dev/null
  unset CLE
  echo "$PROJET : relié à Dwayno (caisse « $NOM », $TYPE)."
fi
sudo docker exec -u 33 -w /var/www/html "$PROJET-app" php artisan optimize:clear >/dev/null
