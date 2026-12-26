# Mise en ligne sur un hébergement mutualisé cPanel (LWS)

L'interface React et l'API Laravel sont servies **par le même sous-domaine** : Laravel répond aux adresses
`/api/…` et renvoie l'interface pour toutes les autres. Pas de CORS, cookies de session Sanctum sur le même domaine.

```
~/suivi-marches/              ← dépôt Git
├── backend/                  ← Laravel
│   ├── public/               ← RACINE DU SOUS-DOMAINE (index.php + interface construite)
│   └── .env                  ← réglages de production (jamais dans Git)
├── frontend/                 ← sources React (construites sur le poste)
└── deploy/                   ← scripts de mise en ligne
```

> Seul `backend/public` est exposé au web : le code, le `.env` et les fichiers déposés restent hors d'atteinte.

## 1. Vérifier le serveur (terminal cPanel)

```bash
php -v                                   # PHP 8.3 ou plus requis
ls /opt/alt 2>/dev/null | grep php       # autres versions de PHP (CloudLinux)
composer -V                              # Composer présent ?
git --version
node -v                                  # facultatif (sinon l'interface est construite sur le poste)
php -m | grep -iE "pdo_mysql|mbstring|openssl|fileinfo|gd|curl|xml|bcmath|zip|intl|tokenizer|ctype"
```

Si `php -v` affiche une version inférieure à 8.3, utilisez le binaire 8.3 (ex. `/opt/alt/php83/usr/bin/php`)
partout à la place de `php`, ou `export PHP=/opt/alt/php83/usr/bin/php` avant les scripts.
Sans Composer : `curl -sS https://getcomposer.org/installer | php` puis `COMPOSER="php composer.phar"`.

## 2. Préparer dans cPanel

1. **Domaines › Créer un domaine (sous-domaine)** : `marches.fasodev.xx` (exemple), avec
   **racine du document** : `suivi-marches/backend/public` (et non `public_html/…`).
2. **MultiPHP Manager** : PHP **8.3** pour ce sous-domaine.
   **MultiPHP INI Editor** (même sous-domaine) : `upload_max_filesize = 20M`, `post_max_size = 25M`,
   `memory_limit = 256M`, `max_execution_time = 120`.
3. **Bases de données MySQL** : créer la base (ex. `c2814885c_marches`), l'utilisateur, et lui donner
   **tous les privilèges** sur la base.
4. **SSL/TLS Status** : lancer **AutoSSL** pour le sous-domaine (HTTPS obligatoire : les cookies sont sécurisés).

## 3. Installer (une fois)

```bash
cd ~
git clone <adresse du dépôt> suivi-marches     # dépôt privé : clé SSH de déploiement ou jeton HTTPS
cd suivi-marches
cp backend/.env.production.example backend/.env
nano backend/.env                               # sous-domaine, base, utilisateur, mot de passe
```

Sur le **poste de développement**, construire l'interface et l'envoyer :

```bash
bash deploy/package-frontend.sh                 # crée frontend-dist.tar.gz
scp frontend-dist.tar.gz c2814885c@<serveur>:~/suivi-marches/
```
(ou déposer `frontend-dist.tar.gz` dans `~/suivi-marches/` avec le Gestionnaire de fichiers de cPanel)

Puis sur le **serveur** :

```bash
cd ~/suivi-marches
bash deploy/deploy.sh                           # ou : PHP=/opt/alt/php83/usr/bin/php bash deploy/deploy.sh
```

Le script installe les dépendances PHP, génère la clé, applique les migrations, décompresse l'interface
et met les caches en place.

## 4. Premières données

**Présentation au client (données de démonstration JOSA)** :

```bash
cd ~/suivi-marches/backend && php artisan db:seed --force
```

Les comptes de démonstration ont le mot de passe `password` : **changez-les tout de suite** depuis l'espace
Superadmin (`/admin` › Utilisateurs › Réinitialiser), en commençant par `fasodev`
(`php artisan app:superadmin fasodev` permet aussi de le changer).

**Démarrage à vide** (mise en service réelle) :

```bash
cd ~/suivi-marches/backend && php artisan app:superadmin fasodev --name="Junior Omar OUEDRAOGO"
```
puis `/admin` › **Nouvelle structure** (JOSA AMC et son administrateur).

## 5. Mettre à jour

Sur le poste : appliquer les patchs, `git push`, puis `bash deploy/package-frontend.sh` et envoyer l'archive
si l'interface a changé. Sur le serveur :

```bash
cd ~/suivi-marches && bash deploy/deploy.sh
```

Le site passe quelques secondes en maintenance pendant les migrations.

## Bon à savoir

- **Aucune tâche planifiée (cron) ni file d'attente** : les alertes sont calculées à l'ouverture de la cloche.
- **Fichiers déposés** (pièces, scans, logos) : `backend/storage/app` — à inclure dans les sauvegardes avec la base.
- **Journaux** : `backend/storage/logs/laravel-AAAA-MM-JJ.log` (14 jours).
- **Erreur 500 après mise à jour** : `cd backend && php artisan optimize:clear`, puis relancer `deploy.sh`.
- **Page blanche ou ancienne interface** : l'interface installée (PWA) se met à jour au rechargement ; un bandeau
  « Nouvelle version disponible » le propose.

## Hébergement LWS Panel (sans cPanel)

Le dossier web `htdocs` est imposé et les liens qui en sortent sont refusés. L'application est donc installée dans
`~/backend-josa` (hors du web) et `htdocs` ne reçoit que le contenu public, avec un `index.php` adapté.

1. Sur le poste, tout étant enregistré dans Git : `bash deploy/lws-panel/preparer.sh`
2. Envoyer `josa-livraison.zip` et `josa-installer.sh` dans `htdocs`.
3. Dans le terminal du serveur : `bash ~/htdocs/josa-installer.sh gestion.groupejosa.com`
   (le sous-domaine doit déjà exister ; son dossier est cherché dans `htdocs`).

Pour éviter toute saisie dans le terminal : copier `deploy/lws-panel/josa-config.php`, le remplir et l'envoyer aussi dans `htdocs`
(il est retiré du web dès le lancement et effacé à la fin ; ne jamais l'enregistrer rempli dans Git). Sinon :

La première fois, la commande demande les accès de la base et le mot de passe du Superadmin (`fasodev`),
puis propose de créer la structure JOSA AMC sans données de démonstration (`php artisan app:josa`).
Pour une mise à jour, mêmes étapes : le `.env`, les fichiers des utilisateurs et les données sont conservés.
Ne pas lancer `db:seed` chez un client : cette commande crée des données et des comptes de démonstration.
