#!/usr/bin/env bash
# Sur le serveur LWS Panel : première installation ET mises à jour.
#   bash ~/htdocs/josa-installer.sh
# Ne touche jamais au .env existant, ni aux fichiers des utilisateurs (storage), ni aux données.
set -euo pipefail
DOMAIN="${1:-groupejosa.com}"
WEB="${JOSA_WEB:-$HOME/htdocs}"
APP="$HOME/backend-josa"
NEW="$HOME/josa-livraison"
STEP="préparation"
trap 'echo; echo "ERREUR pendant : $STEP. Copiez ce qui précède (sans mot de passe) et envoyez-le."' ERR

for z in "$WEB/josa-livraison.zip" "$HOME/josa-livraison.zip"; do [ -f "$z" ] && ZIP="$z" && break; done
if [ -z "${ZIP:-}" ]; then echo "josa-livraison.zip introuvable : envoyez-le dans htdocs."; trap - ERR; exit 1; fi
# L'archive ne reste pas dans le dossier web.
[ "$ZIP" = "$HOME/josa-livraison.zip" ] || mv -f "$ZIP" "$HOME/josa-livraison.zip"
rm -rf "$NEW" && mkdir "$NEW" && unzip -q "$HOME/josa-livraison.zip" -d "$NEW"
echo "Version : $(cat "$NEW/version.txt")"

FIRST=non
if [ ! -f "$APP/.env" ]; then
  FIRST=oui
  STEP="connexion à la base de données"
  echo
  echo "== Base de données (informations de LWS Panel)"
  ok=non
  for i in 1 2 3; do
    read -r -p "Serveur de la base : " DB_H
    read -r -p "Nom de la base : " DB_N
    read -r -p "Utilisateur : " DB_U
    read -r -s -p "Mot de passe (rien ne s'affiche, c'est normal) : " DB_P; echo
    export DB_H DB_N DB_U DB_P DOMAIN
    if php -r 'try { new PDO("mysql:host=".getenv("DB_H").";dbname=".getenv("DB_N").";charset=utf8mb4", getenv("DB_U"), getenv("DB_P"), [PDO::ATTR_TIMEOUT => 10]); } catch (Throwable $e) { echo "Connexion refusée : ", $e->getMessage(), "\n"; exit(1); }'; then ok=oui; break; fi
    echo "Vérifiez les informations et recommencez."; echo
  done
  if [ $ok = non ]; then echo "Rien n'a été installé. Relancez la commande avec les bonnes informations."; trap - ERR; exit 1; fi
  echo "Connexion à la base : OK"
fi

STEP="copie du code"
echo; echo "== Code"
mkdir -p "$APP"
rm -f "$APP"/bootstrap/cache/*.php
if [ $FIRST = non ] && [ -f "$APP/vendor/autoload.php" ]; then (cd "$APP" && php artisan down) || true; fi
for d in app bootstrap config database lang resources routes public; do
  rm -rf "${APP:?}/$d"
  if [ -d "$NEW/backend/$d" ]; then cp -R "$NEW/backend/$d" "$APP/$d"; fi
done
cp "$NEW/backend/artisan" "$NEW/backend/composer.json" "$NEW/backend/composer.lock" "$APP/"
# storage : seulement les dossiers, jamais son contenu.
(cd "$NEW/backend" && find storage -type d) | while read -r d; do mkdir -p "$APP/$d"; done
mkdir -p "$APP/bootstrap/cache"

if [ $FIRST = oui ]; then
  STEP="création du .env"
  APP_DIR="$APP" php <<'PHP'
<?php
$q = fn (string $v) => '"'.strtr($v, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']).'"';
$d = getenv('DOMAIN');
[$host, $port] = array_pad(explode(':', getenv('DB_H'), 2), 2, '3306');
$lines = [
    'APP_NAME="JOSA AMC"', 'APP_ENV=production', 'APP_KEY=', 'APP_DEBUG=false', "APP_URL=https://$d",
    'APP_LOCALE=fr', 'APP_FALLBACK_LOCALE=fr', 'APP_TIMEZONE=Africa/Ouagadougou', '',
    'LOG_CHANNEL=daily', 'LOG_LEVEL=error', 'LOG_DAILY_DAYS=14', '',
    'DB_CONNECTION=mysql', 'DB_HOST='.$host, 'DB_PORT='.$port, 'DB_DATABASE='.$q(getenv('DB_N')), 'DB_USERNAME='.$q(getenv('DB_U')), 'DB_PASSWORD='.$q(getenv('DB_P')), '',
    'SESSION_DRIVER=database', 'SESSION_LIFETIME=480', "SESSION_DOMAIN=$d", 'SESSION_SECURE_COOKIE=true', 'SESSION_SAME_SITE=lax', "SANCTUM_STATEFUL_DOMAINS=$d", '',
    'CACHE_STORE=database', 'QUEUE_CONNECTION=sync', 'FILESYSTEM_DISK=local', 'BROADCAST_CONNECTION=log', 'MAIL_MAILER=log', '',
];
umask(0077);
file_put_contents(getenv('APP_DIR').'/.env', implode("\n", $lines));
PHP
  chmod 600 "$APP/.env"
fi

cd "$APP"
STEP="installation des bibliothèques (composer)"
echo; echo "== Bibliothèques PHP"
composer install --no-dev --optimize-autoloader --no-interaction
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force

STEP="création des tables (migrate)"
echo; echo "== Base de données"
php artisan migrate --force

STEP="copie de l'interface"
echo "== Interface"
rm -rf "$WEB/assets"; rm -f "$WEB"/workbox-*.js
cp -R "$NEW/htdocs/." "$WEB/"
# Fichiers des essais précédents.
rm -f "$WEB/josa-test.php" "$WEB/test-josa-7391.php" "$HOME/josa-resultat.txt"
if [ -L "$WEB/test-lien" ]; then rm -f "$WEB/test-lien"; fi

STEP="caches"
echo; echo "== Caches"
php artisan optimize:clear >/dev/null
php artisan config:cache; php artisan route:cache; php artisan view:cache
php artisan up

# Compte Superadmin : demandé tant qu'aucun n'existe.
if [ "$(php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Modules\Core\Models\User::where("is_platform_admin", true)->exists() ? "oui" : "non";')" = non ]; then
  STEP="création du compte Superadmin"
  echo; echo "== Compte Superadmin (choisissez un mot de passe solide)"
  php artisan app:superadmin fasodev --name="FasoDev"
fi

STEP="vérification du site"
check() {
  php -r '$c = curl_init($argv[1]); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_SSL_VERIFYPEER => 0, CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_TIMEOUT => 20]); curl_exec($c); echo curl_getinfo($c, CURLINFO_HTTP_CODE);' "$1"
}
SITE="${JOSA_URL:-https://$DOMAIN}"
if [ "$(check "$SITE/robots.txt")" = 500 ]; then
  # Certains hébergements refusent la directive Options dans .htaccess.
  sed -i '/^ *Options /d' "$WEB/.htaccess"
fi
echo; echo "== Vérification"
echo "Application  /up      : $(check "$SITE/up") (attendu 200)"
echo "Interface    /        : $(check "$SITE/") (attendu 200)"
echo "API          /api/me  : $(check "$SITE/api/me") (attendu 401 : non connecté)"

rm -rf "$NEW" "$HOME/josa-livraison.zip"
trap - ERR
rm -f "$WEB/josa-installer.sh"
echo; echo "Terminé : $SITE"
