#!/usr/bin/env bash
# Construit l'interface React et la place dans backend/public (servie par Laravel, même domaine que l'API).
# À lancer sur le poste de développement (Node 20+) ou sur le serveur s'il dispose de Node.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PUBLIC="$ROOT/backend/public"

cd "$ROOT/frontend"
npm ci --no-audit --no-fund
npm run build

# Ancienne version de l'interface retirée (les fichiers de Laravel restent : index.php, .htaccess, robots.txt…)
rm -rf "$PUBLIC/assets" "$PUBLIC/icons"
rm -f "$PUBLIC/index.html" "$PUBLIC/sw.js" "$PUBLIC/registerSW.js" "$PUBLIC"/workbox-*.js "$PUBLIC/manifest.webmanifest" "$PUBLIC/favicon.svg"
cp -R dist/. "$PUBLIC/"

echo "Interface construite dans backend/public ($(du -sh dist | cut -f1))."
