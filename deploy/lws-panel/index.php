<?php

/**
 * Point d'entrée sur LWS Panel : le dossier web (htdocs ou htdocs/<sous-domaine>) est imposé et ne peut pas être un lien.
 * Seul le contenu de « public » est dans ce dossier ; l'application est à côté, dans home/backend-josa, hors du web.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// htdocs, ou htdocs/<sous-domaine> : on remonte jusqu'au dossier qui contient « home ».
foreach ([1, 2, 3] as $level) {
    $backend = rtrim(dirname(__DIR__, $level), '/').'/home/backend-josa';
    if (is_dir($backend)) {
        break;
    }
}

if (file_exists($maintenance = $backend.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $backend.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $backend.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
