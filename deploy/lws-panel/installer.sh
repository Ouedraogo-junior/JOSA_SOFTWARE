#!/usr/bin/env bash
# Sur le serveur LWS Panel : première installation ET mises à jour.
#   bash ~/htdocs/josa-installer.sh gestion.groupejosa.com
# Pour une mise à jour, l'adresse est facultative (elle est relue dans le .env).
# Sans aucune question : remplir josa-config.php et l'envoyer aussi dans htdocs.
# Ne touche jamais au .env existant, ni aux fichiers des utilisateurs (storage), ni aux données.
set -euo pipefail
ROOT="$HOME/htdocs"
APP="$HOME/backend-josa"
DOMAIN="${1:-}"

# Réponses préparées : le fichier quitte tout de suite le dossier web ; le déroulement est aussi écrit dans un journal.
CONF="$HOME/josa-config.php"
if [ -f "$ROOT/josa-config.php" ]; then mv -f "$ROOT/josa-config.php" "$CONF"; chmod 600 "$CONF"; fi
AUTO=non
conf() { php -r '$c = require $argv[1]; $v = $c[$argv[2]] ?? ""; echo is_bool($v) ? ($v ? "oui" : "non") : $v;' "$CONF" "$1"; }
if [ -f "$CONF" ]; then
  if ! php -l "$CONF" >/dev/null 2>&1; then echo "josa-config.php contient une erreur d'écriture (apostrophe ou virgule manquante). Corrigez-le et renvoyez-le."; exit 1; fi
  AUTO=oui
  rm -f "$HOME/josa-journal.txt"; (umask 077; : > "$HOME/josa-journal.txt")
  exec > >(tee "$HOME/josa-journal.txt") 2>&1
  DOMAIN="${DOMAIN:-$(conf adresse)}"
fi
if [ -z "$DOMAIN" ] && [ -f "$APP/.env" ]; then DOMAIN="$(sed -n 's/^APP_URL=//p' "$APP/.env")"; fi
if [ -z "$DOMAIN" ]; then read -r -p "Adresse du site (ex. gestion.groupejosa.com) : " DOMAIN; fi
DOMAIN="${DOMAIN#http://}"; DOMAIN="${DOMAIN#https://}"; DOMAIN="${DOMAIN%%/*}"

# Dossier web : celui du sous-domaine s'il existe, htdocs pour le domaine principal (ou 2e argument).
WEB="${2:-}"
if [ -z "$WEB" ]; then
  if [ -d "$ROOT/$DOMAIN" ]; then WEB="$ROOT/$DOMAIN"
  elif [ -d "$ROOT/${DOMAIN%%.*}" ]; then WEB="$ROOT/${DOMAIN%%.*}"
  elif [ "$(echo "$DOMAIN" | tr -cd . | wc -c)" -eq 1 ]; then WEB="$ROOT"
  else
    echo "Dossier du sous-domaine introuvable dans htdocs. Dossiers présents :"; ls -1 "$ROOT"
    echo "Créez le sous-domaine dans LWS Panel, ou indiquez son dossier : bash ~/htdocs/josa-installer.sh $DOMAIN ~/htdocs/LE_DOSSIER"
    exit 1
  fi
fi
NEW="$HOME/josa-livraison"
STEP="préparation"
trap 'echo; echo "ERREUR pendant : $STEP. Copiez ce qui précède (sans mot de passe) et envoyez-le."' ERR

for z in "$ROOT/josa-livraison.zip" "$WEB/josa-livraison.zip" "$HOME/josa-livraison.zip"; do [ -f "$z" ] && ZIP="$z" && break; done
if [ -z "${ZIP:-}" ]; then echo "josa-livraison.zip introuvable : envoyez-le dans htdocs."; trap - ERR; exit 1; fi
# L'archive ne reste pas dans le dossier web.
[ "$ZIP" = "$HOME/josa-livraison.zip" ] || mv -f "$ZIP" "$HOME/josa-livraison.zip"
rm -rf "$NEW" && mkdir "$NEW" && unzip -q "$HOME/josa-livraison.zip" -d "$NEW"
echo "Version : $(cat "$NEW/version.txt")"

SITE="https://$DOMAIN"
fetch() { # adresse, puis « code » ou « texte »
  php -r '$c = curl_init($argv[1]); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_SSL_VERIFYPEER => 0, CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_TIMEOUT => 20]); $r = curl_exec($c); echo $argv[2] === "code" ? curl_getinfo($c, CURLINFO_HTTP_CODE) : substr((string) $r, 0, 40);' "$1" "$2"
}
check() { fetch "$1" code; }

FIRST=non
if [ ! -f "$APP/.env" ]; then
  # Le sous-domaine ouvre-t-il bien ce dossier ? À savoir avant d'installer.
  PROBE="josa-$RANDOM$RANDOM.txt"
  echo "josa-ok" > "$WEB/$PROBE"
  SEEN="$(fetch "$SITE/$PROBE" texte)"
  rm -f "$WEB/$PROBE"
  if [ "$SEEN" != "josa-ok" ]; then
    echo "$SITE n'ouvre pas (encore) le dossier $WEB."
    echo "Sous-domaine créé il y a peu ? Attendez quelques minutes. Vérifiez aussi le certificat SSL du sous-domaine."
    GO=n
    if [ $AUTO = non ]; then read -r -p "Continuer quand même ? (o/N) " GO; fi
    if [ "$GO" != "o" ]; then echo "Rien n'a été installé."; exit 1; fi
  else
    echo "Adresse : $SITE ouvre bien $WEB"
  fi
fi
if [ ! -f "$APP/.env" ]; then
  FIRST=oui
  STEP="connexion à la base de données"
  echo
  echo "== Base de données (informations de LWS Panel)"
  ok=non
  if [ $AUTO = oui ]; then
    ADMIN_P="$(conf superadmin_mot_de_passe)"
    if [ "${#ADMIN_P}" -lt 8 ]; then echo "josa-config.php : choisissez un mot de passe Superadmin d'au moins 8 caractères."; exit 1; fi
  fi
  for i in 1 2 3; do
    if [ $AUTO = oui ]; then
      DB_H="$(conf base_serveur)"; DB_N="$(conf base_nom)"; DB_U="$(conf base_utilisateur)"; DB_P="$(conf base_mot_de_passe)"
      echo "Serveur : $DB_H   Base : $DB_N   Utilisateur : $DB_U"
    else
      read -r -p "Serveur de la base : " DB_H
      read -r -p "Nom de la base : " DB_N
      read -r -p "Utilisateur : " DB_U
      read -r -s -p "Mot de passe (rien ne s'affiche, c'est normal) : " DB_P; echo
    fi
    export DB_H DB_N DB_U DB_P DOMAIN
    if php -r 'try { new PDO("mysql:host=".getenv("DB_H").";dbname=".getenv("DB_N").";charset=utf8mb4", getenv("DB_U"), getenv("DB_P"), [PDO::ATTR_TIMEOUT => 10]); } catch (Throwable $e) { echo "Connexion refusée : ", $e->getMessage(), "\n"; exit(1); }'; then ok=oui; break; fi
    if [ $AUTO = oui ]; then echo "Corrigez josa-config.php, renvoyez-le dans htdocs et relancez."; break; fi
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
sed -i "s/__DOMAINE__/$DOMAIN/g" "$NEW/htdocs/.htaccess"
cp -R "$NEW/htdocs/." "$WEB/"
# Fichiers des essais précédents.
rm -f "$ROOT/josa-test.php" "$ROOT/test-josa-7391.php" "$HOME/josa-resultat.txt"
if [ -L "$ROOT/test-lien" ]; then rm -f "$ROOT/test-lien"; fi

STEP="caches"
echo; echo "== Caches"
php artisan optimize:clear >/dev/null
php artisan config:cache; php artisan route:cache; php artisan view:cache
php artisan up

# Compte Superadmin et structure : demandés tant qu'il n'y en a pas.
count() { php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo $argv[1] === "admin" ? App\Modules\Core\Models\User::where("is_platform_admin", true)->count() : App\Modules\Core\Models\Structure::count();' "$1"; }
if [ "$(count admin)" = 0 ]; then
  STEP="création du compte Superadmin"
  echo; echo "== Compte Superadmin (choisissez un mot de passe solide)"
  if [ $AUTO = oui ]; then php artisan app:superadmin fasodev --name="FasoDev" --password="$(conf superadmin_mot_de_passe)"
  else php artisan app:superadmin fasodev --name="FasoDev"; fi
fi
if [ "$(count structure)" = 0 ]; then
  STEP="création de la structure"
  echo; GO=n
  if [ $AUTO = non ]; then read -r -p "Créer la structure JOSA AMC avec son en-tête et ses modèles, sans marchés ? (O/n) " GO
  elif [ "$(conf creer_structure_josa)" = oui ]; then GO=o; fi
  if [ "$GO" != "n" ]; then php artisan app:josa; fi
fi

STEP="vérification du site"
if [ "$(check "$SITE/robots.txt")" = 500 ]; then
  # Certains hébergements refusent la directive Options dans .htaccess.
  sed -i '/^ *Options /d' "$WEB/.htaccess"
fi
echo; echo "== Vérification"
echo "Application  /up      : $(check "$SITE/up") (attendu 200)"
echo "Interface    /        : $(check "$SITE/") (attendu 200)"
echo "API          /api/me  : $(check "$SITE/api/me") (attendu 401 : non connecté)"

rm -rf "$NEW" "$HOME/josa-livraison.zip" "$CONF"
trap - ERR
rm -f "$ROOT/josa-installer.sh" "$WEB/josa-installer.sh"
echo; echo "Terminé : $SITE"
if [ $AUTO = oui ]; then sleep 1; echo "Pour tout relire : clear; cat ~/josa-journal.txt"; fi
