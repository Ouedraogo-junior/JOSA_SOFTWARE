# Suivi des marchés

Logiciel de suivi des marchés publics et privés (FasoDev). Version courte : la documentation complète sera rédigée à la fin du projet.

- `backend/` : API Laravel 13 (PHP 8.3+, MySQL 8), organisée en modules dans `app/Modules`.
- `frontend/` : interface React + TypeScript (Vite), mobile d'abord, installable (PWA), organisée en modules dans `src/modules`.

## Installation

Prérequis : PHP 8.3+, Composer, Node 20+, MySQL 8.

```bash
# API
cd backend
composer install
cp .env.example .env          # puis renseigner DB_DATABASE, DB_USERNAME, DB_PASSWORD
php artisan key:generate
php artisan migrate --seed
php artisan serve             # http://localhost:8000

# Interface (dans un second terminal)
cd frontend
npm install
npm run dev                   # http://localhost:5173
```

Comptes de démonstration (mot de passe : `password`). On se connecte avec le pseudo ou, s'il existe, l'e-mail ; les majuscules sont ignorées.

| Pseudo | E-mail | Rôle |
|---|---|---|
| abdine | admin@josa.bf | Administrateur JOSA AMC, agent dans la structure de démonstration |
| mariam | — | Agent JOSA AMC (compte sans e-mail) |
| aicha | secretariat@josa.bf | Agent JOSA AMC |
| fasodev | admin@fasodev.bf | Administrateur de la plateforme |

## Tests

```bash
cd backend && php artisan test
cd frontend && npm run build
```
