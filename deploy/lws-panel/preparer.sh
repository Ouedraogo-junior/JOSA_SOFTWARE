#!/usr/bin/env bash
# Sur votre ordinateur : prépare les deux fichiers à envoyer sur un hébergement LWS Panel.
#   bash deploy/lws-panel/preparer.sh
# Résultat, à la racine du projet : josa-livraison.zip et josa-installer.php (à déposer dans htdocs).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

if ! git ls-files --error-unmatch backend/composer.lock >/dev/null 2>&1; then
  echo "ARRÊT : backend/composer.lock n'est pas enregistré dans Git."
  echo "Lancez : git add backend/composer.lock && git commit -m \"Backend : composer.lock\""; exit 1
fi
if [ -n "$(git status --porcelain -- backend frontend)" ]; then
  echo "ARRÊT : des modifications ne sont pas enregistrées dans Git (commit d'abord) :"
  git status --short -- backend frontend; exit 1
fi

echo "== Interface"
(cd frontend && npm ci --no-audit --no-fund && npm run build)

echo "== Assemblage"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$TMP/htdocs"
# Uniquement les fichiers enregistrés dans Git : ni .env, ni vendor, ni fichiers des utilisateurs.
git archive HEAD backend | tar -x -C "$TMP"
rm -rf "$TMP/backend/tests" "$TMP/backend/phpunit.xml"
cp -R frontend/dist/. "$TMP/htdocs/"
cp backend/public/robots.txt "$TMP/htdocs/"
cp deploy/lws-panel/index.php "$TMP/htdocs/index.php"
# Une seule adresse (la session y est attachée) : toute autre y renvoie. __DOMAINE__ est remplacé à l'installation.
awk '{ print } /^ *RewriteEngine On/ && !done { print "    RewriteBase /"; print ""; print "    RewriteCond %{HTTP_HOST} !^__DOMAINE__$ [NC]"; print "    RewriteRule ^(.*)$ https://__DOMAINE__/$1 [L,R=301]"; done = 1 }' \
  backend/public/.htaccess > "$TMP/htdocs/.htaccess"
git log -1 --format='%h %s' > "$TMP/version.txt"

rm -f josa-livraison.zip
if command -v zip >/dev/null 2>&1; then
  (cd "$TMP" && zip -qr "$ROOT/josa-livraison.zip" .)
else
  python3 -c "import shutil,sys; shutil.make_archive(sys.argv[1], 'zip', sys.argv[2])" "$ROOT/josa-livraison" "$TMP"
fi
cp deploy/lws-panel/installer.php josa-installer.php
[ -f josa-config.php ] || cp deploy/lws-panel/josa-config.php josa-config.php

echo
echo "Prêt : josa-livraison.zip ($(du -h josa-livraison.zip | cut -f1)) et josa-installer.php"
echo "1. Envoyez les deux fichiers dans htdocs (FileZilla). Première installation : aussi josa-config.php, rempli."
echo "2. Dans le terminal du serveur : php ~/htdocs/josa-installer.php"
