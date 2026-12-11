<?php
// Web-App-Manifest: QuietCount lässt sich damit auf dem Home-Bildschirm ablegen und öffnet als eigenes
// Fenster ohne Browser-Leiste. Als PHP, damit die Startadresse zu den sauberen bzw. .php-Adressen passt.
// Enthält keine Daten aus der Konfiguration und ist deshalb ohne Login abrufbar.
require_once __DIR__ . '/pages.php';
require_once __DIR__ . '/version.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
header('X-Robots-Tag: noindex, nofollow');

$start = quietcount_page_url('dashboard');
$v = '?v=' . rawurlencode(QUIETCOUNT_VERSION);

echo json_encode([
    'id' => './',
    'name' => 'QuietCount',
    'short_name' => 'QuietCount',
    'description' => 'Web Analytics. Einfach. Lokal.',
    'lang' => 'de',
    'start_url' => $start,
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#f4f5f8',
    'theme_color' => '#0b1f3a',
    'icons' => [
        ['src' => 'assets/app-icon-192.png' . $v, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/app-icon-512.png' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/app-icon-maskable-192.png' . $v, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
        ['src' => 'assets/app-icon-maskable-512.png' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
