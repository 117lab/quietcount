<?php
// Router fuer den lokalen Entwicklungsserver (php -S), nicht hochladen.
// Bildet die Regeln aus analytics/.htaccess nach: Saubere Adressen ohne .php,
// Umleitung der .php-Adressen und gesperrte Ordner data/, backup/ und geo/.
//
// Start aus dem Projektordner:
//   php -S localhost:8010 -t . tools/dev-router.php

$root = dirname(__DIR__);
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$query = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
$pages = 'dashboard|integration|setup|hilfe';

// Wie die .htaccess-Dateien in data/, backup/ und geo/: Kein Zugriff von aussen.
if (preg_match('#^/analytics/(data|backup|geo)(/|$)#', $path) || preg_match('#/\.#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

// Startseite des Projekts direkt aufs Dashboard.
if ($path === '/' || $path === '/analytics' || $path === '/analytics/') {
    header('Location: /analytics/dashboard');
    return true;
}

// Adresse mit angehaengtem Rest (z. B. /analytics/dashboard/setup) -> Seite selbst.
if (preg_match('#^(/analytics/)(' . $pages . ')(\.php)?/#', $path, $m)) {
    header('Location: ' . $m[1] . $m[2] . ($query !== '' ? '?' . $query : ''), true, 302);
    return true;
}

// .php-Adresse im Browser -> saubere Adresse.
if (preg_match('#^/analytics/(' . $pages . ')\.php$#', $path, $m)
    && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Location: /analytics/' . $m[1] . ($query !== '' ? '?' . $query : ''), true, 302);
    return true;
}

// Saubere Adresse -> PHP-Datei ausfuehren.
if (preg_match('#^/analytics/(' . $pages . ')$#', $path, $m)) {
    $file = $root . '/analytics/' . $m[1] . '.php';
    $_SERVER['QUIETCOUNT_CLEAN_URLS'] = '1';
    $_SERVER['SCRIPT_NAME'] = '/analytics/' . $m[1] . '.php';
    $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
    $_SERVER['SCRIPT_FILENAME'] = $file;
    chdir(dirname($file));
    require $file;
    return true;
}

// Alles andere (Assets, api.php, collect.php, tracker.js ...) normal ausliefern.
return false;
