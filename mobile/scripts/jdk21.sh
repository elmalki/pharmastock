#!/usr/bin/env bash
#
# Pose JAVA_HOME sur un JDK 21, exige par Capacitor 8 (Android Gradle Plugin
# 8.13, Gradle 8.14.3). A sourcer, pas a executer :
#
#   . "$(dirname "$0")/jdk21.sh"
#
# Trois sources, dans cet ordre :
#   1. JAVA_HOME deja pose par l'appelant, s'il est bien en 21 ;
#   2. un JDK 21 installe sur le systeme — on VERIFIE ce que java_home rend :
#      « java_home -v 21 » retourne le JDK 17 avec un code 0 quand aucun 21
#      n'est installe (macOS retombe sur le plus recent), et croire son code
#      de sortie menait droit a « invalid source release: 21 » ;
#   3. celui qu'Android Studio embarque (JBR) — sur ce Mac, c'est le seul :
#      le systeme n'a qu'un Temurin 17, qui compile en « invalid source
#      release: 21 ».
#
# Faute des trois, on s'arrete avec le message plutot que de laisser Gradle
# echouer cent lignes plus bas sur une erreur qui ne nomme pas la cause.

_jdk_est_21() {
  [ -x "$1/bin/java" ] && "$1/bin/java" -version 2>&1 | head -1 | grep -q '"21\.'
}

if [ -n "${JAVA_HOME:-}" ] && _jdk_est_21 "$JAVA_HOME"; then
  :
elif _jdk_du_systeme="$(/usr/libexec/java_home -v 21 2>/dev/null)" \
     && _jdk_est_21 "$_jdk_du_systeme"; then
  JAVA_HOME="$_jdk_du_systeme"
  export JAVA_HOME
elif _jdk_est_21 "/Applications/Android Studio.app/Contents/jbr/Contents/Home"; then
  JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home"
  export JAVA_HOME
# 4. Le PC Windows (2026-11-28) : JDK 21 et SDK poses dans %LOCALAPPDATA%\Android
#    (voir scripts/outils-android-windows.md).
elif [ -n "${LOCALAPPDATA:-}" ] && _jdk_est_21 "$(cygpath -u "$LOCALAPPDATA" 2>/dev/null)/Android/jdk21"; then
  JAVA_HOME="$(cygpath -u "$LOCALAPPDATA")/Android/jdk21"
  export JAVA_HOME
else
  echo "JDK 21 introuvable — Capacitor 8 ne compile pas sans lui." >&2
  echo "Installez-en un (brew install --cask temurin@21) ou installez Android Studio," >&2
  echo "dont le JDK embarque fait l'affaire." >&2
  exit 1
fi

echo "JDK : $("$JAVA_HOME/bin/java" -version 2>&1 | head -1) — $JAVA_HOME"

# Le SDK Android, quand rien ne le nomme : celui du PC Windows s'il est la.
if [ -z "${ANDROID_HOME:-}" ] && [ -n "${LOCALAPPDATA:-}" ]; then
  _sdk_windows="$(cygpath -w "$LOCALAPPDATA" 2>/dev/null)\Android\Sdk"
  if [ -d "$(cygpath -u "$_sdk_windows" 2>/dev/null)" ]; then
    ANDROID_HOME="$_sdk_windows"
    export ANDROID_HOME
  fi
fi
