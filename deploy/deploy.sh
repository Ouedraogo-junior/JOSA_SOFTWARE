#!/usr/bin/env bash
# Mise en ligne ou mise à jour, sur le serveur (hébergement mutualisé cPanel, LWS…).
#   cd ~/suivi-marches && bash deploy/deploy.sh
# Variables : PHP (binaire PHP 8.3+, ex. PHP=/opt/alt/php83/usr/bin/php), COMPOSER (ex. "php composer.phar").
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
cd "$ROOT"

echo "== Code"
git pull --ff-only

echo "== Dépendances PHP"
cd backend
$PHP -r 'version_compare(PHP_VERSION, "8.3.0", ">=") or exit("PHP 8.3 ou plus requis (actuel : ".PHP_VERSION."). Indiquez PHP=/chemin/vers/php83\n");'
$COMPOSER install --no-dev --optimize-autoloader --no-interaction --prefer-dist

if [ ! -f .env ]; then
  echo "Fichier backend/.env absent : copiez .env.production.example en .env, remplissez-le, puis relancez."; exit 1
fi
grep -q '^APP_KEY=base64' .env || $PHP artisan key:generate --force

echo "== Base de données"
$PHP artisan down --retry=30 || true
$PHP artisan migrate --force

echo "== Interface"
cd "$ROOT"
if [ -f frontend-dist.tar.gz ]; then
  P=backend/public
  rm -rf "$P/assets" "$P/icons"; rm -f "$P/index.html" "$P/sw.js" "$P/registerSW.js" "$P"/workbox-*.js "$P/manifest.webmanifest" "$P/favicon.svg"
  tar -xzf frontend-dist.tar.gz -C "$P" && rm frontend-dist.tar.gz
  echo "Interface mise à jour depuis frontend-dist.tar.gz"
elif command -v node >/dev/null 2>&1; then
  bash deploy/build-frontend.sh
else
  echo "(Interface inchangée : pas de Node ici et pas d'archive frontend-dist.tar.gz)"
fi

echo "== Caches"
cd backend
$PHP artisan optimize:clear >/dev/null
$PHP artisan config:cache
$PHP artisan route:cache
$PHP artisan view:cache
$PHP artisan up
echo "Terminé."
