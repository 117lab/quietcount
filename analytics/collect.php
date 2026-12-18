<?php
require_once __DIR__ . '/lib.php';

analytics_cors_headers();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    analytics_json_response(['error' => 'method_not_allowed'], 405);
}

if (analytics_config('RESPECT_DO_NOT_TRACK', true)) {
    if (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1') {
        http_response_code(204);
        exit;
    }
}

$ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
if (analytics_config('IGNORE_BOTS', true) && analytics_is_bot($ua)) {
    http_response_code(204);
    exit;
}

$raw = file_get_contents('php://input');
if ($raw === false || $raw === '' || strlen($raw) > analytics_config('MAX_EVENT_BYTES', 45000)) {
    analytics_json_response(['error' => 'invalid_payload'], 400);
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    analytics_json_response(['error' => 'invalid_json'], 400);
}

// Vom Tracker als ferngesteuerter Browser gemeldet (navigator.webdriver): Wie ein Bot behandeln.
if (analytics_config('IGNORE_BOTS', true) && !empty($payload['automated'])) {
    http_response_code(204);
    exit;
}

$site = isset($payload['site']) ? (string)$payload['site'] : 'default';
$allowed = analytics_config('ALLOWED_SITE_IDS', []);
if (!analytics_site_allowed($site, $allowed)) {
    analytics_json_response(['error' => 'site_not_allowed'], 403);
}

if (!analytics_config('TRACK_INTERNAL_ANALYTICS', false)) {
    $path = isset($payload['path']) ? (string)$payload['path'] : '';
    if (strpos($path, '/analytics/') === 0 || $path === '/analytics') {
        http_response_code(204);
        exit;
    }
}

$event = analytics_normalize_event($payload);
if (!analytics_append_event($event)) {
    analytics_json_response(['error' => 'write_failed'], 500);
}

http_response_code(204);
// Wochenbericht: Ist er fällig, geht er nach der Antwort an den Besucher raus (siehe lib.php).
analytics_report_after_response();
exit;
?>
