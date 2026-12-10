# Référentiel des médicaments

`medicaments-cnops-2014.csv` vient du jeu de données ouvert « Référentiel des médicaments » de la CNOPS,
publié sur data.gov.ma (fichier `ref-des-medicaments-cnops-2014.xlsx`, téléchargé une fois le 2026-12-10).

- `code_ean` : code-barres EAN-13 de la boîte (vide quand le code du fichier n'était pas un EAN valide).
- `unites_boite` : nombre d'unités de prise lu dans la présentation (comprimés, gélules, sachets…), vide pour les flacons.
- `ppv`, `ph`, `prix_br` : **prix de 2014, à vérifier** : ils ont changé depuis (baisses de prix publiées au Bulletin officiel).

Import : `php artisan pharmastock:importer-medicaments` (relançable : met à jour sans doublon).
La base à jour de l'AMMPS (ammps.gov.ma) ne propose pas de fichier à télécharger : une mise à jour complète demande
une demande officielle à l'AMMPS, pas une lecture page par page du site.
