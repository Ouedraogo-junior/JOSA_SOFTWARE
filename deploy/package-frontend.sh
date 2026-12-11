#!/usr/bin/env bash
# Hébergement sans Node (mutualisé) : construit l'interface sur le poste et produit une archive
# à envoyer sur le serveur, où deploy/deploy.sh la décompresse dans backend/public.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT/frontend"
npm ci --no-audit --no-fund
npm run build
tar -czf "$ROOT/frontend-dist.tar.gz" -C dist .
echo "Archive prête : $ROOT/frontend-dist.tar.gz"
echo "Envoi : scp frontend-dist.tar.gz UTILISATEUR@SERVEUR:~/suivi-marches/"
