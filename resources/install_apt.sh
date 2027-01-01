#!/bin/bash
# Installe l'environnement Python réservé au démon epeugeotd.

PROGRESS_FILE=${1:-/tmp/jeedom/epeugeot/dependance}
BASEDIR="$(cd "$(dirname "$0")" && pwd)"
VENV="$BASEDIR/venv"

mkdir -p "$(dirname "$PROGRESS_FILE")"
echo 0 > "$PROGRESS_FILE"

finish() {
    rm -f "$PROGRESS_FILE"
    echo "*** Fin de l'installation des dépendances ($1) ***"
    exit "$2"
}

echo "*** Installation des paquets système ***"
apt-get update
echo 20 > "$PROGRESS_FILE"
apt-get install -y python3 python3-venv python3-pip || finish "échec" 1
echo 50 > "$PROGRESS_FILE"

echo "*** Création de l'environnement Python ***"
rm -rf "$VENV"
python3 -m venv "$VENV" || finish "échec" 1
"$VENV/bin/pip" install --upgrade pip
echo 70 > "$PROGRESS_FILE"
"$VENV/bin/pip" install -r "$BASEDIR/requirements.txt" || finish "échec" 1
chown -R www-data:www-data "$VENV" 2>/dev/null
echo 100 > "$PROGRESS_FILE"
finish "succès" 0
