#!/usr/bin/env bash
#
# Génère l'APK Android de Lfarmaçien (coque Capacitor qui charge https://pharmastock.kmt-service.com).
#
#   bash scripts/build-apk.sh   → dist-apk/Lfarmacien.apk (signé debug, installable directement)
#
# Pas de build web : l'app charge le site en ligne. Rebuilder seulement si la coque change
# (capacitor.config.json, icône, version).
set -euo pipefail

cd "$(dirname "$0")/.."
APP_DIR="$(pwd)"
OUT_DIR="dist-apk"

# Le CLI Capacitor plante si os.userInfo() n'est pas résolvable (voir le shim).
SHIM="${APP_DIR}/scripts/cap-userinfo-shim.cjs"
command -v cygpath >/dev/null 2>&1 && SHIM="$(cygpath -m "$SHIM")"
export NODE_OPTIONS="${NODE_OPTIONS:-} --require ${SHIM}"

# Capacitor 8 exige un JDK 21 ; le script pose aussi ANDROID_HOME sur ce PC.
. "${APP_DIR}/scripts/jdk21.sh"

npx cap sync android

( cd android && ./gradlew assembleDebug --no-daemon -q )

mkdir -p "$OUT_DIR"
cp android/app/build/outputs/apk/debug/app-debug.apk "$OUT_DIR/Lfarmacien.apk"
echo "APK : $APP_DIR/$OUT_DIR/Lfarmacien.apk ($(du -h "$OUT_DIR/Lfarmacien.apk" | cut -f1))"
