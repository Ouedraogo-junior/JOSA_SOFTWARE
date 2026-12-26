<?php

/**
 * Point d'entrée sur LWS Panel : le dossier web (htdocs) est imposé et ne peut pas être un lien.
 * Seul le contenu de « public » est dans htdocs ; l'application est à côté, dans home/backend-josa, hors du web.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$backend = dirname(__DIR__).'/home/backend-josa';

if (file_exists($maintenance = $backend.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $backend.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $backend.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
