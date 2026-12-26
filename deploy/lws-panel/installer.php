<?php

/**
 * Installation et mise à jour sur LWS Panel. À lancer dans le terminal du serveur :
 *   php ~/htdocs/josa-installer.php
 * Fichiers attendus dans htdocs : josa-livraison.zip et, la première fois, josa-config.php (rempli).
 * Écrit en PHP seul : le terminal de LWS n'offre que très peu de commandes (ni tee, ni df…).
 * Ne touche jamais au .env existant, aux fichiers des utilisateurs (storage) ni aux données.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
set_time_limit(0);
umask(0022);

$home = rtrim(getenv('HOME') ?: '/home', '/');
$root = is_dir("$home/htdocs") ? "$home/htdocs" : __DIR__;
$app = "$home/backend-josa";
$new = "$home/josa-livraison";
$journal = "$home/josa-journal.txt";
@unlink($journal);
touch($journal);
chmod($journal, 0600);

function say(string $text = ''): void
{
    echo $text, "\n";
    file_put_contents($GLOBALS['journal'], $text."\n", FILE_APPEND);
}

function stop(string $text): never
{
    say();
    say("ARRÊT : $text");
    say('Pour tout relire : clear; cat ~/josa-journal.txt');
    exit(1);
}

set_error_handler(function (int $level, string $message, string $file, int $line) {
    if (error_reporting() & $level) {
        throw new ErrorException($message, 0, $level, $file, $line);
    }

    return true;
});
set_exception_handler(function (Throwable $e) {
    stop($e->getMessage().' (ligne '.$e->getLine().')');
});

/** Lance un programme sans passer par un shell ; sa sortie est affichée et notée. */
function run(array $command, string $dir, bool $must = true): string
{
    $env = getenv();
    $env['COMPOSER_HOME'] = $GLOBALS['home'].'/.composer';
    $env['COMPOSER_ALLOW_SUPERUSER'] = '1';
    $env['COLUMNS'] = '100';
    if (! is_writable(sys_get_temp_dir())) {
        $env['TMPDIR'] = $GLOBALS['home'].'/.tmp';
        @mkdir($env['TMPDIR'], 0700);
    }
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $dir, $env);
    fclose($pipes[0]);
    $all = '';
    while (($line = fgets($pipes[1])) !== false) {
        $all .= $line;
        if ($must) {
            say(rtrim($line));
        }
    }
    fclose($pipes[1]);
    $code = proc_close($process);
    if ($must && $code !== 0) {
        stop('échec de « '.basename($command[1] ?? $command[0]).' '.($command[2] ?? '').' » (code '.$code.'). Envoyez les lignes ci-dessus, sans mot de passe.');
    }

    return $all;
}

function remove(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);
    } elseif (is_dir($path)) {
        foreach (array_diff(scandir($path), ['.', '..']) as $name) {
            remove("$path/$name");
        }
        rmdir($path);
    }
}

function copyTree(string $from, string $to): void
{
    if (! is_dir($from)) {
        copy($from, $to);

        return;
    }
    if (! is_dir($to)) {
        mkdir($to, 0755, true);
    }
    foreach (array_diff(scandir($from), ['.', '..']) as $name) {
        copyTree("$from/$name", "$to/$name");
    }
}

function fetch(string $url): array
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_TIMEOUT => 25]);
    $body = curl_exec($c);

    return [curl_getinfo($c, CURLINFO_HTTP_CODE), (string) $body, curl_error($c)];
}

$php = PHP_BINARY ?: 'php';
$first = ! is_file("$app/.env");

/* ----- Fichiers envoyés : ils quittent tout de suite le dossier web ----- */
$conf = [];
if (is_file("$root/josa-config.php")) {
    rename("$root/josa-config.php", "$home/josa-config.php");
}
if (is_file("$home/josa-config.php")) {
    chmod("$home/josa-config.php", 0600);
    try {
        $conf = require "$home/josa-config.php";
    } catch (ParseError $e) {
        stop('josa-config.php contient une erreur à la ligne '.$e->getLine().' (apostrophe ou virgule manquante). Corrigez-le et renvoyez-le dans htdocs.');
    }
}
if (is_file("$root/josa-livraison.zip")) {
    @unlink("$home/josa-livraison.zip");
    rename("$root/josa-livraison.zip", "$home/josa-livraison.zip");
}
if ($first && ! $conf) {
    stop('josa-config.php introuvable : remplissez-le et envoyez-le dans htdocs.');
}
if (! is_file("$home/josa-livraison.zip")) {
    stop('josa-livraison.zip introuvable : préparez-le sur votre ordinateur (bash deploy/lws-panel/preparer.sh) et envoyez-le dans htdocs.');
}

/* ----- Adresse et dossier web ----- */
$domain = $argv[1] ?? $conf['adresse'] ?? '';
if ($domain === '' && ! $first && preg_match('/^APP_URL="?([^"\r\n]+)/m', file_get_contents("$app/.env"), $m)) {
    $domain = $m[1];
}
$domain = strtolower(explode('/', preg_replace('#^https?://#i', '', trim($domain)))[0]);
if (! preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domain)) {
    stop('« adresse » n\'est pas valable dans josa-config.php (exemple : gestion.groupejosa.com).');
}
$web = match (true) {
    is_dir("$root/$domain") => "$root/$domain",
    is_dir("$root/".explode('.', $domain)[0]) => "$root/".explode('.', $domain)[0],
    substr_count($domain, '.') === 1 => $root,
    default => stop("pas de dossier pour $domain dans htdocs. Dossiers présents : ".implode(', ', array_map('basename', glob("$root/*", GLOB_ONLYDIR))).'. Créez le sous-domaine dans LWS Panel.'),
};
$site = "https://$domain";

/* ----- Archive ----- */
remove($new);
$zip = new ZipArchive;
if ($zip->open("$home/josa-livraison.zip") !== true || ! $zip->extractTo($new)) {
    stop('josa-livraison.zip est abîmé (envoi interrompu ?). Renvoyez-le dans htdocs, en mode binaire.');
}
$zip->close();
if (! is_file("$new/backend/composer.lock") || ! is_file("$new/htdocs/index.php")) {
    stop('josa-livraison.zip est incomplet : refaites-le avec preparer.sh.');
}
say('Version : '.trim(file_get_contents("$new/version.txt")));
say("Adresse : $site");
say("Dossier : $web");

/* ----- Première fois : tout vérifier avant d'installer ----- */
if ($first) {
    $probe = 'josa-'.bin2hex(random_bytes(6)).'.txt';
    file_put_contents("$web/$probe", 'josa-ok');
    [$code, $body, $error] = fetch("$site/$probe");
    unlink("$web/$probe");
    if (trim($body) !== 'josa-ok') {
        stop("$site n'ouvre pas encore ce dossier (réponse $code $error). Sous-domaine récent ? Attendez quelques minutes, vérifiez son certificat SSL, puis relancez.");
    }
    if (mb_strlen($conf['superadmin_mot_de_passe'] ?? '') < 8) {
        stop('josa-config.php : choisissez un mot de passe Superadmin d\'au moins 8 caractères.');
    }
    [$host, $port] = array_pad(explode(':', trim($conf['base_serveur'] ?? ''), 2), 2, '3306');
    [$base, $user, $pass] = [trim($conf['base_nom'] ?? ''), trim($conf['base_utilisateur'] ?? ''), $conf['base_mot_de_passe'] ?? ''];
    say("Base    : $base, utilisateur $user, serveur $host:$port");
    try {
        new PDO("mysql:host=$host;port=$port;dbname=$base;charset=utf8mb4", $user, $pass, [PDO::ATTR_TIMEOUT => 10]);
    } catch (PDOException $e) {
        stop('connexion à la base refusée : '.$e->getMessage()."\nRien n'a été installé. Corrigez josa-config.php, renvoyez-le dans htdocs et relancez.");
    }
    say('Connexion à la base : OK');
}

/* ----- Code ----- */
say();
say('== Code');
if (! is_dir($app)) {
    mkdir($app, 0755);
}
foreach (glob("$app/bootstrap/cache/*.php") as $file) {
    unlink($file);
}
if (! $first && is_file("$app/vendor/autoload.php")) {
    run([$php, 'artisan', 'down'], $app, false);
}
foreach (['app', 'bootstrap', 'config', 'database', 'lang', 'resources', 'routes', 'public'] as $dir) {
    remove("$app/$dir");
    if (is_dir("$new/backend/$dir")) {
        copyTree("$new/backend/$dir", "$app/$dir");
    }
}
foreach (['artisan', 'composer.json', 'composer.lock'] as $file) {
    copy("$new/backend/$file", "$app/$file");
}
foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
    if (! is_dir("$app/storage/$dir")) {
        mkdir("$app/storage/$dir", 0755, true);
    }
}
if (! is_dir("$app/bootstrap/cache")) {
    mkdir("$app/bootstrap/cache", 0755, true);
}

if ($first) {
    $q = fn (string $v) => '"'.strtr($v, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']).'"';
    $env = [
        'APP_NAME="JOSA AMC"', 'APP_ENV=production', 'APP_KEY=base64:'.base64_encode(random_bytes(32)), 'APP_DEBUG=false', "APP_URL=$site",
        'APP_LOCALE=fr', 'APP_FALLBACK_LOCALE=fr', 'APP_TIMEZONE=Africa/Ouagadougou', '',
        'LOG_CHANNEL=daily', 'LOG_LEVEL=error', 'LOG_DAILY_DAYS=14', '',
        'DB_CONNECTION=mysql', "DB_HOST=$host", "DB_PORT=$port", 'DB_DATABASE='.$q($base), 'DB_USERNAME='.$q($user), 'DB_PASSWORD='.$q($pass), '',
        'SESSION_DRIVER=database', 'SESSION_LIFETIME=480', "SESSION_DOMAIN=$domain", 'SESSION_SECURE_COOKIE=true', 'SESSION_SAME_SITE=lax', "SANCTUM_STATEFUL_DOMAINS=$domain", '',
        'CACHE_STORE=database', 'QUEUE_CONNECTION=sync', 'FILESYSTEM_DISK=local', 'BROADCAST_CONNECTION=log', 'MAIL_MAILER=log', '',
    ];
    touch("$app/.env");
    chmod("$app/.env", 0600);
    file_put_contents("$app/.env", implode("\n", $env));
    say('Fichier .env créé');
}

/* ----- Bibliothèques ----- */
say();
say('== Bibliothèques PHP (une à plusieurs minutes, patientez)');
$composer = null;
foreach (explode(PATH_SEPARATOR, getenv('PATH').PATH_SEPARATOR.'/usr/local/bin'.PATH_SEPARATOR.'/usr/bin') as $dir) {
    if ($dir !== '' && is_file("$dir/composer")) {
        $composer = "$dir/composer";
        break;
    }
}
if (! $composer) {
    stop('Composer est introuvable sur le serveur.');
}
$start = (string) file_get_contents($composer, false, null, 0, 300);
$command = str_contains($start, '<?php') || preg_match('/^#!.*php/', $start) ? [$php, $composer] : [$composer];
// Les scripts de Composer passent par un shell : l'étape utile est lancée juste après, directement.
run([...$command, 'install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress', '--no-scripts'], $app);
run([$php, 'artisan', 'package:discover'], $app);

/* ----- Tables ----- */
say();
say('== Base de données');
run([$php, 'artisan', 'migrate', '--force'], $app);

/* ----- Interface ----- */
say('== Interface');
remove("$web/assets");
foreach (glob("$web/workbox-*.js") as $file) {
    unlink($file);
}
$htaccess = str_replace('__DOMAINE__', $domain, file_get_contents("$new/htdocs/.htaccess"));
copyTree("$new/htdocs", $web);
file_put_contents("$web/.htaccess", $htaccess);

/* ----- Caches ----- */
say();
say('== Caches');
run([$php, 'artisan', 'optimize:clear'], $app, false);
foreach (['config:cache', 'route:cache', 'view:cache', 'up'] as $task) {
    run([$php, 'artisan', $task], $app);
}

/* ----- Comptes et structure : seulement s'il n'y en a pas ----- */
$count = fn (string $query) => (int) preg_replace('/\D/', '', run([$php, '-r', 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo '.$query.';'], $app, false));
if ($count('App\Modules\Core\Models\User::where("is_platform_admin", true)->count()') === 0) {
    if (! $conf) {
        stop('aucun compte Superadmin : renvoyez josa-config.php (rempli) dans htdocs et relancez.');
    }
    say('== Compte Superadmin');
    run([$php, 'artisan', 'app:superadmin', 'fasodev', '--name=FasoDev', '--password='.$conf['superadmin_mot_de_passe']], $app);
}
if (($conf['creer_structure_josa'] ?? false) && $count('App\Modules\Core\Models\Structure::count()') === 0) {
    say('== Structure JOSA AMC');
    run([$php, 'artisan', 'app:josa'], $app);
}

/* ----- Contrôle ----- */
if (fetch("$site/robots.txt")[0] === 500) {
    // Certains hébergements refusent la directive Options dans .htaccess.
    file_put_contents("$web/.htaccess", preg_replace('/^\s*Options .*$/m', '', $htaccess));
}
say();
say('== Vérification');
$ok = true;
foreach (['/up' => 200, '/' => 200, '/api/me' => 401] as $path => $expected) {
    $code = fetch($site.$path)[0];
    $ok = $ok && $code === $expected;
    say(sprintf('%-9s %d (attendu %d)%s', $path, $code, $expected, $code === $expected ? ' OK' : ' <-- PROBLEME'));
}

/* ----- Ménage : livraison, réponses et essais précédents ----- */
remove($new);
foreach (["$home/josa-livraison.zip", "$home/josa-config.php", "$home/josa-resultat.txt", "$root/josa-test.php", "$root/test-josa-7391.php", "$root/test-lien", "$root/josa-installer.sh", __FILE__] as $file) {
    if (is_link($file) || is_file($file)) {
        unlink($file);
    }
}
say();
say($ok ? "Terminé : $site" : "Installé, mais le site répond mal : envoyez ce qui précède.");
say('Pour tout relire : clear; cat ~/josa-journal.txt');
