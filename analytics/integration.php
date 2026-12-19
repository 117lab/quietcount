<?php
require_once __DIR__ . '/lib.php';
quietcount_redirect_extra_path('integration');
analytics_auth_start();
if (!analytics_is_logged_in()) {
    header('Location: ' . quietcount_page_url('dashboard'));
    exit;
}
analytics_ensure_data_dir();
$css = @file_get_contents(__DIR__ . '/assets/dashboard.css');
$configFile = __DIR__ . '/config.php';
$backupDir = defined('BACKUP_DIR') ? BACKUP_DIR : __DIR__ . '/backup';
$settingsErrors = [];
$settingsSaved = isset($_GET['settings']) && $_GET['settings'] === 'saved';
if (empty($_SESSION['integration_csrf'])) {
    $_SESSION['integration_csrf'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['integration_csrf'];
$updateCheckedNow = isset($_GET['checked']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_check_now'
    && hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
    analytics_update_status(true, true);
    header('Location: ' . quietcount_page_url('integration', '?checked=1'));
    exit;
}
$updateStatus = analytics_update_status();
$updateAvailable = $updateStatus['state'] === 'available';
$updateErrors = [];
$updateFlash = $_SESSION['update_flash'] ?? null;
unset($_SESSION['update_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'self_update') {
    $wait = analytics_login_locked_for();
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $updateErrors[] = 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.';
    } elseif ($wait > 0) {
        $updateErrors[] = 'Zu viele Fehlversuche. Bitte in ' . max(1, (int)ceil($wait / 60)) . ' Minute(n) erneut versuchen.';
    } elseif (!analytics_password_valid((string)($_POST['update_password'] ?? ''))) {
        analytics_login_register_failure();
        usleep(random_int(400000, 900000));
        $updateErrors[] = 'Das Passwort ist nicht korrekt.';
    } elseif (!$updateAvailable) {
        $updateErrors[] = 'Es ist kein Update verfügbar.';
    } else {
        analytics_login_clear_failures();
        $updateError = '';
        $done = analytics_self_update($updateStatus['release'], $updateError);
        if ($done) {
            $_SESSION['update_flash'] = ['from' => QUIETCOUNT_VERSION, 'to' => $done['version'], 'rollback' => $done['rollback']];
            header('Location: ' . quietcount_page_url('integration', '?updated=1'));
            exit;
        }
        $updateErrors[] = $updateError;
    }
}
$updateProblems = $updateAvailable ? analytics_self_update_problems() : [];
$updateOneClick = $updateAvailable && !$updateProblems && !empty($updateStatus['release']['sha256']);

function integration_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function integration_quote($value) {
    return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string)$value) . "'";
}

function integration_bool_const($name, $fallback = false) {
    return defined($name) ? (bool) constant($name) : (bool) $fallback;
}

// DATA_DIR und BACKUP_DIR: Der Standard bleibt "__DIR__ . '/data'" (zieht beim Verschieben des
// Ordners mit um); ein von Hand eingetragener anderer Ordner bleibt beim Speichern erhalten.
function integration_dir_const($name, $default) {
    $value = defined($name) ? rtrim((string) constant($name), '/\\') : '';
    if ($value === '' || $value === __DIR__ . $default) return "__DIR__ . " . integration_quote($default);
    return integration_quote($value);
}

function integration_array_const($name, $fallback = []) {
    $value = defined($name) ? constant($name) : $fallback;
    return is_array($value) ? $value : $fallback;
}

function integration_clean_domain($domain) {
    $domain = trim((string)$domain);
    $domain = preg_replace('#^https?://#i', '', $domain);
    $domain = preg_replace('#/.*$#', '', $domain);
    return strtolower($domain);
}

// Volle Adresse einer Seite dieser Installation, so wie sie gerade aufgerufen wird (für Teilen-Link und Mail).
function integration_absolute_url($page, $suffix = '') {
    return (analytics_request_is_https() ? 'https' : 'http') . '://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost')
        . rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/analytics/integration.php'))), '/') . '/' . quietcount_page_url($page, $suffix);
}

function integration_backup_config($configFile, $backupDir, &$errors) {
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true)) {
        $errors[] = 'Backup-Ordner konnte nicht erstellt werden.';
        return false;
    }
    if (!is_file($backupDir . '/.htaccess')) {
        @file_put_contents($backupDir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n", LOCK_EX);
    }
    $target = rtrim($backupDir, '/\\') . '/config-backup-' . date('Y-m-d-His') . '.php';
    if (!@copy($configFile, $target)) {
        $errors[] = 'Config-Backup konnte nicht geschrieben werden.';
        return false;
    }
    // Nur die zehn neuesten Config-Backups behalten.
    $old = glob(rtrim($backupDir, '/\\') . '/config-backup-*.php') ?: [];
    sort($old);
    foreach (array_slice($old, 0, -10) as $file) @unlink($file);
    return true;
}

function integration_config_content($settings) {
    $allowedSiteIds = var_export(integration_array_const('ALLOWED_SITE_IDS', []), true);
    $allowedOrigins = var_export(integration_array_const('ALLOWED_ORIGINS', ['*']), true);
    $trustedProxies = var_export(integration_array_const('TRUSTED_PROXIES', []), true);
    $dashboardPassword = defined('DASHBOARD_PASSWORD') ? (string) DASHBOARD_PASSWORD : '';
    $dashboardPasswordHash = defined('DASHBOARD_PASSWORD_HASH') ? (string) DASHBOARD_PASSWORD_HASH : '';
    if (!empty($settings['password_hash'])) {
        // Neues Passwort: Nur der Hash wird gespeichert, ein altes Klartext-Passwort entfällt.
        $dashboardPassword = '';
        $dashboardPasswordHash = (string)$settings['password_hash'];
    }
    $sessionName = defined('DASHBOARD_SESSION_NAME') ? (string) DASHBOARD_SESSION_NAME : 'selfhosted_analytics_dashboard';
    $salt = defined('SECRET_SALT') ? (string) SECRET_SALT : rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $dataRotation = defined('DATA_ROTATION') ? (string) DATA_ROTATION : 'monthly';
    $geoTimeout = defined('GEO_TIMEOUT_SECONDS') ? (float) GEO_TIMEOUT_SECONDS : 1.6;
    $geoProvider = defined('GEO_PROVIDER_URL') ? (string) GEO_PROVIDER_URL : 'https://ipwho.is/%s?fields=success,country,country_code,region,city,latitude,longitude,timezone&lang=de';
    $maxEventBytes = defined('MAX_EVENT_BYTES') ? (int) MAX_EVENT_BYTES : 45000;
    // Ziele und Teilen-Link bleiben erhalten, wenn das Formular sie nicht mitschickt.
    $goals = array_key_exists('goals', $settings) ? $settings['goals'] : analytics_goals();
    $goals = array_values(array_map(function ($g) { return ['name' => (string)$g['name'], 'type' => $g['type'] === 'event' ? 'event' : 'page', 'value' => (string)$g['value']]; }, $goals));
    $shareToken = array_key_exists('share_token', $settings) ? (string)$settings['share_token'] : analytics_share_token();
    $excludedCountries = analytics_clean_country_codes(array_key_exists('excluded_countries', $settings) ? $settings['excluded_countries'] : analytics_excluded_countries());
    $report = array_key_exists('report', $settings) ? $settings['report'] : [
        'enabled' => (bool)analytics_config('REPORT_ENABLED', false),
        'recipients' => analytics_report_recipients(),
        'from' => analytics_report_clean_address(analytics_config('REPORT_FROM', '')),
        'dashboard_url' => analytics_report_dashboard_url(),
    ];

    return "<?php\n\ndeclare(strict_types=1);\n\n" .
        "const ANALYTICS_VERSION = " . integration_quote(QUIETCOUNT_VERSION) . ";\n" .
        "const SETUP_COMPLETED = true;\n\n" .
        "const ALLOWED_SITE_IDS = " . $allowedSiteIds . ";\n\n" .
        "const DASHBOARD_PASSWORD = " . integration_quote($dashboardPassword) . ";\n" .
        "const DASHBOARD_PASSWORD_HASH = " . integration_quote($dashboardPasswordHash) . ";\n" .
        "const DASHBOARD_SESSION_NAME = " . integration_quote($sessionName) . ";\n\n" .
        "const SECRET_SALT = " . integration_quote($salt) . ";\n\n" .
        "const DATA_DIR = " . integration_dir_const('DATA_DIR', '/data') . ";\n" .
        "const BACKUP_DIR = " . integration_dir_const('BACKUP_DIR', '/backup') . ";\n" .
        "const DATA_ROTATION = " . integration_quote($dataRotation) . ";\n" .
        "const DATA_RETENTION_MONTHS = " . (int)$settings['retention'] . ";\n" .
        "const EVENTS_FILE = DATA_DIR . '/events.ndjson';\n" .
        "const GEO_CACHE_FILE = DATA_DIR . '/geo_cache.json';\n\n" .
        "const RESPECT_DO_NOT_TRACK = " . (integration_bool_const('RESPECT_DO_NOT_TRACK', true) ? 'true' : 'false') . ";\n" .
        "const IGNORE_BOTS = " . (integration_bool_const('IGNORE_BOTS', true) ? 'true' : 'false') . ";\n" .
        "const IGNORE_SILENT_VISITS = " . (($settings['ignore_silent'] ?? true) ? 'true' : 'false') . ";\n" .
        "const TRACK_INTERNAL_ANALYTICS = " . (integration_bool_const('TRACK_INTERNAL_ANALYTICS', false) ? 'true' : 'false') . ";\n\n" .
        "const TRACK_HASH = " . ($settings['track_hash'] ? 'true' : 'false') . ";\n" .
        "const TRACK_QUERY_STRING = " . ($settings['track_query'] ? 'true' : 'false') . ";\n" .
        "const SITE_SEARCH = " . (($settings['site_search'] ?? analytics_site_search_enabled()) ? 'true' : 'false') . ";\n\n" .
        "const ENABLE_GEO_LOOKUP = " . ($settings['geo'] ? 'true' : 'false') . ";\n" .
        "const GEO_TIMEOUT_SECONDS = " . $geoTimeout . ";\n" .
        "const GEO_PROVIDER_URL = " . integration_quote($geoProvider) . ";\n\n" .
        "const ALLOWED_ORIGINS = " . $allowedOrigins . ";\n\n" .
        "const TRUSTED_PROXIES = " . $trustedProxies . ";\n\n" .
        "const MAX_EVENT_BYTES = " . $maxEventBytes . ";\n" .
        "const DASHBOARD_DEFAULT_DAYS = " . ($settings['default_filter'] === '24h' ? "'24h'" : (string)(int)$settings['default_filter']) . ";\n" .
        "const DASHBOARD_TIMEZONE = " . integration_quote($settings['timezone']) . ";\n\n" .
        "const PROJECT_DOMAIN = " . integration_quote($settings['project_domain']) . ";\n" .
        "const TREAT_SUBDOMAINS_AS_INTERNAL = " . ($settings['subdomains_internal'] ? 'true' : 'false') . ";\n\n" .
        "const DEMO_WHEN_EMPTY = " . ($settings['demo'] ? 'true' : 'false') . ";\n" .
        "const UPDATE_CHECK = " . ($settings['update_check'] ? 'true' : 'false') . ";\n\n" .
        "const GOALS = " . var_export($goals, true) . ";\n" .
        "const SHARE_TOKEN = " . integration_quote($shareToken) . ";\n" .
        "const EXCLUDED_COUNTRIES = " . var_export($excludedCountries, true) . ";\n" .
        "const REPORT_ENABLED = " . (!empty($report['enabled']) ? 'true' : 'false') . ";\n" .
        "const REPORT_RECIPIENTS = " . var_export(array_values(array_map('strval', $report['recipients'])), true) . ";\n" .
        "const REPORT_FROM = " . integration_quote($report['from']) . ";\n" .
        "const REPORT_DASHBOARD_URL = " . integration_quote($report['dashboard_url']) . ";\n" .
        "?>\n";
}

// Aktuelle Einstellungen, so wie sie in config.php stehen (für Änderungen außerhalb des Formulars).
function integration_current_settings() {
    $days = (string)(defined('DASHBOARD_DEFAULT_DAYS') ? DASHBOARD_DEFAULT_DAYS : 7);
    return [
        'project_domain' => defined('PROJECT_DOMAIN') ? (string)PROJECT_DOMAIN : '',
        'timezone' => defined('DASHBOARD_TIMEZONE') ? (string)DASHBOARD_TIMEZONE : 'Europe/Berlin',
        'default_filter' => $days,
        'track_hash' => integration_bool_const('TRACK_HASH', true),
        'track_query' => integration_bool_const('TRACK_QUERY_STRING', false),
        'site_search' => integration_bool_const('SITE_SEARCH', true),
        'geo' => integration_bool_const('ENABLE_GEO_LOOKUP', false),
        'subdomains_internal' => integration_bool_const('TREAT_SUBDOMAINS_AS_INTERNAL', false),
        'ignore_silent' => integration_bool_const('IGNORE_SILENT_VISITS', true),
        'demo' => integration_bool_const('DEMO_WHEN_EMPTY', true),
        'update_check' => analytics_update_check_enabled(),
        'retention' => (int)analytics_retention_months(),
    ];
}

// Schreibt config.php sicher neu: Erst Backup, dann temporäre Datei, dann austauschen.
function integration_write_config($settings, $configFile, $backupDir, &$errors) {
    if (!integration_backup_config($configFile, $backupDir, $errors)) return false;
    $tmp = $configFile . '.tmp';
    if (@file_put_contents($tmp, integration_config_content($settings), LOCK_EX) === false) {
        $errors[] = 'Temporäre Config konnte nicht geschrieben werden.';
        return false;
    }
    if (!@rename($tmp, $configFile)) {
        @unlink($tmp);
        $errors[] = 'Neue Config konnte nicht übernommen werden.';
        return false;
    }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($configFile, true);
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_config') {
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $settingsErrors[] = 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.';
    }
    $domain = integration_clean_domain($_POST['project_domain'] ?? '');
    $timezone = (string)($_POST['timezone'] ?? 'Europe/Berlin');
    $defaultFilter = (string)($_POST['default_days'] ?? '7');
    $allowedFilters = ['24h', '3', '7', '30', '90', '180', '365'];
    $retention = (string)($_POST['retention'] ?? '0');
    if (!in_array($retention, ['0', '6', '13', '25'], true)) {
        $settingsErrors[] = 'Bitte eine gültige Aufbewahrungsdauer wählen.';
    }
    if ($domain === '' || !preg_match('/^[a-z0-9.-]+(:[0-9]+)?$/', $domain)) {
        $settingsErrors[] = 'Bitte eine gültige Projekt-Domain eintragen.';
    }
    if (!in_array($timezone, timezone_identifiers_list(), true)) {
        $settingsErrors[] = 'Bitte eine gültige Zeitzone wählen.';
    }
    if (!in_array($defaultFilter, $allowedFilters, true)) {
        $settingsErrors[] = 'Bitte einen gültigen Standardfilter wählen.';
    }
    if (!is_writable($configFile)) {
        $settingsErrors[] = 'config.php ist nicht beschreibbar.';
    }
    $settings = [
        'project_domain' => $domain,
        'timezone' => $timezone,
        'default_filter' => $defaultFilter,
        'track_hash' => !empty($_POST['track_hash']),
        'track_query' => !empty($_POST['track_query']),
        'site_search' => !empty($_POST['site_search']),
        'geo' => !empty($_POST['geo']),
        'subdomains_internal' => !empty($_POST['subdomains_internal']),
        'ignore_silent' => !empty($_POST['ignore_silent']),
        'demo' => !empty($_POST['demo']),
        'update_check' => !empty($_POST['update_check']),
        'retention' => (int)$retention,
    ];
    if (!$settingsErrors && integration_write_config($settings, $configFile, $backupDir, $settingsErrors)) {
        header('Location: ' . quietcount_page_url('integration', '?settings=saved'));
        exit;
    }
}

$passwordErrors = [];
$passwordChanged = isset($_GET['changed']) && $_GET['changed'] === 'pw';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $current = (string)($_POST['current_password'] ?? '');
    $newPassword = (string)($_POST['new_password'] ?? '');
    $repeat = (string)($_POST['new_password_repeat'] ?? '');
    $wait = analytics_login_locked_for();
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $passwordErrors[] = 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.';
    } elseif ($wait > 0) {
        $passwordErrors[] = 'Zu viele Fehlversuche. Bitte in ' . max(1, (int)ceil($wait / 60)) . ' Minute(n) erneut versuchen.';
    } elseif (!analytics_password_valid($current)) {
        analytics_login_register_failure();
        usleep(random_int(400000, 900000));
        $passwordErrors[] = 'Das aktuelle Passwort ist nicht korrekt.';
    } else {
        if (strlen($newPassword) < 8) {
            $passwordErrors[] = 'Das neue Passwort braucht mindestens 8 Zeichen.';
        } elseif (in_array(strtolower($newPassword), analytics_insecure_default_passwords(), true)) {
            $passwordErrors[] = 'Bitte ein eigenes Passwort wählen, keinen Standardwert.';
        } elseif (!hash_equals($newPassword, $repeat)) {
            $passwordErrors[] = 'Die beiden neuen Passwörter stimmen nicht überein.';
        } elseif (hash_equals($current, $newPassword)) {
            $passwordErrors[] = 'Das neue Passwort ist dasselbe wie das bisherige.';
        } elseif (!is_writable($configFile)) {
            $passwordErrors[] = 'config.php ist nicht beschreibbar.';
        }
        if (!$passwordErrors) {
            $settings = integration_current_settings();
            $settings['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
            if (integration_write_config($settings, $configFile, $backupDir, $passwordErrors)) {
                analytics_login_clear_failures();
                session_regenerate_id(true);
                $_SESSION['analytics_logged_in'] = true;
                $_SESSION['analytics_pw'] = analytics_password_fingerprint($settings['password_hash']);
                analytics_remember_set(analytics_password_fingerprint($settings['password_hash']));
                header('Location: ' . quietcount_page_url('integration', '?changed=pw#password'));
                exit;
            }
        }
    }
}

// Ziele hinzufügen und entfernen.
$goalErrors = [];
$goalFlash = (string)($_GET['goals'] ?? '');
$goalForm = ['name' => '', 'type' => 'page', 'value' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['goal_add', 'goal_delete'], true)) {
    $goals = analytics_goals();
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $goalErrors[] = 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.';
    } elseif (!is_writable($configFile)) {
        $goalErrors[] = 'config.php ist nicht beschreibbar.';
    } elseif ($_POST['action'] === 'goal_add') {
        $clean = function ($v, $max) { return analytics_truncate(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$v), $max); };
        $goalForm = ['name' => $clean($_POST['goal_name'] ?? '', 60), 'type' => ($_POST['goal_type'] ?? '') === 'event' ? 'event' : 'page', 'value' => $clean($_POST['goal_value'] ?? '', 300)];
        if ($goalForm['type'] === 'page' && $goalForm['value'] !== '') {
            // Ganze Adresse eingefügt? Dann nur den Pfad nehmen.
            if (preg_match('#^https?://#i', $goalForm['value'])) $goalForm['value'] = (string)(parse_url($goalForm['value'], PHP_URL_PATH) ?: '/');
            if ($goalForm['value'][0] !== '/') $goalForm['value'] = '/' . $goalForm['value'];
        }
        if ($goalForm['name'] === '') $goalErrors[] = 'Bitte einen Namen für das Ziel eintragen.';
        if ($goalForm['value'] === '') $goalErrors[] = $goalForm['type'] === 'page' ? 'Bitte die Seite eintragen, z. B. /danke.' : 'Bitte den Namen des Events eintragen.';
        if (count($goals) >= ANALYTICS_MAX_GOALS) $goalErrors[] = 'Es sind höchstens ' . ANALYTICS_MAX_GOALS . ' Ziele möglich.';
        foreach ($goals as $g) {
            if (strtolower($g['name']) === strtolower($goalForm['name'])) { $goalErrors[] = 'Ein Ziel mit diesem Namen gibt es schon.'; break; }
        }
        if (!$goalErrors) $goals[] = $goalForm;
    } else {
        $index = (int)($_POST['goal_index'] ?? -1);
        if (!isset($goals[$index])) $goalErrors[] = 'Dieses Ziel gibt es nicht mehr. Bitte Seite neu laden.';
        else array_splice($goals, $index, 1);
    }
    if (!$goalErrors) {
        $settings = integration_current_settings();
        $settings['goals'] = $goals;
        if (integration_write_config($settings, $configFile, $backupDir, $goalErrors)) {
            header('Location: ' . quietcount_page_url('integration', '?goals=' . ($_POST['action'] === 'goal_add' ? 'added' : 'deleted') . '#goals'));
            exit;
        }
    }
}

// Notizen im Traffic-Verlauf anlegen und löschen, nur aus dem Dashboard (ajax): Antwort als JSON.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['note_add', 'note_delete'], true)) {
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        analytics_json_response(['ok' => false, 'error' => 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.'], 400);
    }
    $noteError = '';
    if ($_POST['action'] === 'note_add') {
        $note = analytics_note_add($_POST['date'] ?? '', $_POST['text'] ?? '', $noteError);
        analytics_json_response($note ? ['ok' => true, 'note' => $note] : ['ok' => false, 'error' => $noteError], $note ? 200 : 400);
    }
    $deleted = analytics_note_delete((string)($_POST['id'] ?? ''), $noteError);
    analytics_json_response($deleted ? ['ok' => true] : ['ok' => false, 'error' => $noteError], $deleted ? 200 : 400);
}

// Länder ausblenden und wieder zeigen. Auch aus dem Dashboard (Länder-Karte) mit ajax=1: Antwort als JSON.
$excludeErrors = [];
$excludeFlash = (string)($_GET['excluded'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['exclude_add', 'exclude_remove'], true)) {
    $ajax = ($_POST['ajax'] ?? '') === '1';
    $code = strtoupper(trim((string)($_POST['country'] ?? '')));
    $list = analytics_excluded_countries();
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $excludeErrors[] = 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.';
    } elseif (!is_writable($configFile)) {
        $excludeErrors[] = 'config.php ist nicht beschreibbar.';
    } elseif (!preg_match('/^[A-Z]{2}$/', $code) || !isset(analytics_geo_country_names()[$code])) {
        $excludeErrors[] = 'Bitte ein Land auswählen.';
    } elseif ($_POST['action'] === 'exclude_add') {
        if (in_array($code, $list, true)) $excludeErrors[] = analytics_country_name_de($code) . ' ist schon ausgeblendet.';
        elseif (count($list) >= ANALYTICS_MAX_EXCLUDED_COUNTRIES) $excludeErrors[] = 'Es sind höchstens ' . ANALYTICS_MAX_EXCLUDED_COUNTRIES . ' Länder möglich.';
        else $list[] = $code;
    } else {
        $list = array_values(array_diff($list, [$code]));
    }
    $written = false;
    if (!$excludeErrors) {
        $settings = integration_current_settings();
        $settings['excluded_countries'] = $list;
        $written = integration_write_config($settings, $configFile, $backupDir, $excludeErrors);
    }
    if ($ajax) {
        $list = analytics_clean_country_codes($list);
        analytics_json_response($written
            ? ['ok' => true, 'excluded_countries' => array_map(function ($c) { return ['code' => $c, 'name' => analytics_country_name_de($c)]; }, $list)]
            : ['ok' => false, 'error' => implode(' ', $excludeErrors)], $written ? 200 : 400);
    }
    if ($written) {
        header('Location: ' . quietcount_page_url('integration', '?excluded=' . ($_POST['action'] === 'exclude_add' ? 'added' : 'removed') . '&country=' . $code . '#ausschluesse'));
        exit;
    }
}

// Teilen-Link erzeugen oder ausschalten.
$shareErrors = [];
$shareFlash = (string)($_GET['shared'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['share_create', 'share_disable'], true)) {
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $shareErrors[] = 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.';
    } elseif (!is_writable($configFile)) {
        $shareErrors[] = 'config.php ist nicht beschreibbar.';
    } else {
        $settings = integration_current_settings();
        $settings['share_token'] = $_POST['action'] === 'share_create' ? bin2hex(random_bytes(16)) : '';
        if (integration_write_config($settings, $configFile, $backupDir, $shareErrors)) {
            header('Location: ' . quietcount_page_url('integration', '?shared=' . ($_POST['action'] === 'share_create' ? 'created' : 'disabled') . '#share'));
            exit;
        }
    }
}

// Wochenbericht: Einstellungen speichern; „Testmail senden“ speichert vorher. Das Ergebnis kommt über die
// Sitzung zurück, damit keine Adressen in der Adresszeile landen.
$reportErrors = [];
$reportForm = null;
$reportFlash = $_SESSION['report_flash'] ?? null;
unset($_SESSION['report_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['report_save', 'report_test'], true)) {
    $isTest = $_POST['action'] === 'report_test';
    $recipientInput = (string)($_POST['report_recipients'] ?? '');
    $fromInput = trim((string)($_POST['report_from'] ?? ''));
    [$recipients, $invalid] = analytics_report_parse_recipients($recipientInput);
    $from = analytics_report_clean_address($fromInput);
    $enabled = !empty($_POST['report_enabled']);
    $reportForm = ['enabled' => $enabled, 'recipients' => $recipientInput, 'from' => $fromInput];
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $reportErrors[] = 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.';
    } else {
        if ($invalid) $reportErrors[] = (count($invalid) === 1 ? 'Keine gültige Adresse: ' : 'Keine gültigen Adressen: ') . implode(', ', array_slice($invalid, 0, 3)) . '.';
        if (count($recipients) > ANALYTICS_REPORT_MAX_RECIPIENTS) $reportErrors[] = 'Bitte höchstens ' . ANALYTICS_REPORT_MAX_RECIPIENTS . ' Empfänger eintragen.';
        if (($enabled || $isTest) && !$recipients && !$invalid) $reportErrors[] = 'Bitte mindestens eine Empfänger-Adresse eintragen.';
        if ($fromInput !== '' && $from === '') $reportErrors[] = 'Bitte eine gültige Absender-Adresse eintragen oder das Feld leer lassen.';
        if ($isTest && !analytics_report_mail_available()) $reportErrors[] = 'Die Mail-Funktion von PHP ist auf diesem Server abgeschaltet.';
        if (!is_writable($configFile)) $reportErrors[] = 'config.php ist nicht beschreibbar.';
    }
    if (!$reportErrors) {
        $wasEnabled = analytics_report_enabled();
        $dashboardUrl = integration_absolute_url('dashboard');
        $settings = integration_current_settings();
        $settings['report'] = ['enabled' => $enabled, 'recipients' => $recipients, 'from' => $from === analytics_report_default_from() ? '' : $from, 'dashboard_url' => $dashboardUrl];
        if (integration_write_config($settings, $configFile, $backupDir, $reportErrors)) {
            if ($enabled && !$wasEnabled) analytics_report_mark_started();
            $flash = ['type' => 'saved', 'enabled' => $enabled];
            if ($isTest) {
                $result = analytics_report_send_test($recipients, null, ['from' => $from !== '' ? $from : analytics_report_default_from(), 'dashboard_url' => $dashboardUrl]);
                $flash = ['type' => 'test', 'sent' => $result['sent'] > 0 ? array_values(array_diff($recipients, $result['failed'])) : [], 'count' => (int)$result['sent'], 'failed' => $result['failed'], 'error' => $result['error']];
            }
            $_SESSION['report_flash'] = $flash;
            header('Location: ' . quietcount_page_url('integration', '#bericht'));
            exit;
        }
    }
}

// Gefahrenzone: Alle Statistiken löschen oder alles zurücksetzen. Vorher immer ein Backup.
$dangerErrors = [];
$dangerScope = 'stats';
$dangerFlash = $_SESSION['danger_flash'] ?? null;
unset($_SESSION['danger_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'danger_reset') {
    $dangerScope = ($_POST['scope'] ?? '') === 'all' ? 'all' : 'stats';
    $confirmWord = strtoupper(str_replace(['ö', 'Ö'], 'OE', trim((string)($_POST['confirm_word'] ?? ''))));
    $wait = analytics_login_locked_for();
    if (!hash_equals($_SESSION['integration_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $dangerErrors[] = 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.';
    } elseif ($wait > 0) {
        $dangerErrors[] = 'Zu viele Fehlversuche. Bitte in ' . max(1, (int)ceil($wait / 60)) . ' Minute(n) erneut versuchen.';
    } elseif (!analytics_password_valid((string)($_POST['danger_password'] ?? ''))) {
        analytics_login_register_failure();
        usleep(random_int(400000, 900000));
        $dangerErrors[] = 'Das Passwort ist nicht korrekt.';
    } elseif ($confirmWord !== 'LOESCHEN') {
        $dangerErrors[] = 'Zur Bestätigung bitte LÖSCHEN eintippen.';
    } elseif ($dangerScope === 'all' && (!is_writable($configFile) || !is_file(__DIR__ . '/config.example.php'))) {
        $dangerErrors[] = 'config.php ist nicht beschreibbar oder config.example.php fehlt. Es wurde nichts gelöscht.';
    }
    if (!$dangerErrors) {
        analytics_login_clear_failures();
        $backupError = '';
        $backup = analytics_create_backup($backupError, $dangerScope === 'all' ? $configFile : null);
        if ($backup === null) {
            $dangerErrors[] = 'Das Backup konnte nicht angelegt werden (' . $backupError . '). Es wurde nichts gelöscht.';
        }
    }
    if (!$dangerErrors && $dangerScope === 'stats') {
        $failed = [];
        $removed = analytics_delete_stats($failed);
        $_SESSION['danger_flash'] = ['removed' => $removed, 'backup' => $backup['file'], 'failed' => $failed];
        header('Location: ' . quietcount_page_url('integration', '?reset=stats#danger'));
        exit;
    }
    if (!$dangerErrors && $dangerScope === 'all') {
        // Neue Konfiguration aus der Vorlage. Bis zum neuen Setup darf nur dieser Browser das
        // Setup ausführen (Einmal-Schlüssel im Cookie), damit niemand die Installation übernimmt.
        $claim = bin2hex(random_bytes(24));
        $fresh = (string)file_get_contents(__DIR__ . '/config.example.php');
        $claimLine = "// Setup nach dem Zurücksetzen nur mit dem Schlüssel aus dem Browser, der zurückgesetzt hat.\nconst SETUP_CLAIM_HASH = '" . hash('sha256', $claim) . "';\n";
        $fresh = preg_match('/\?>\s*$/', $fresh) ? preg_replace('/\?>\s*$/', $claimLine . "?>\n", $fresh) : $fresh . "\n" . $claimLine;
        $tmp = $configFile . '.tmp-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $fresh, LOCK_EX) === false || !@rename($tmp, $configFile)) {
            @unlink($tmp);
            $dangerErrors[] = 'config.php konnte nicht neu geschrieben werden. Es wurde nichts gelöscht.';
        } else {
            if (function_exists('opcache_invalidate')) @opcache_invalidate($configFile, true);
            $failed = [];
            analytics_delete_stats($failed);
            $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            if (PHP_VERSION_ID >= 70300) {
                setcookie('qc_setup_claim', $claim, ['expires' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
            } else {
                setcookie('qc_setup_claim', $claim, 0, '/; samesite=Strict', '', $secure, true);
            }
            analytics_remember_clear();
            $_SESSION = [];
            session_destroy();
            header('Location: ' . quietcount_page_url('setup', '?reset=1'));
            exit;
        }
    }
}
$statsSummary = analytics_stats_summary();

$projectDomain = defined('PROJECT_DOMAIN') ? trim((string) PROJECT_DOMAIN) : '';
$siteId = $projectDomain !== '' ? strtolower(preg_replace('/[^a-z0-9._-]+/i', '-', $projectDomain)) : 'website';
// Ist Do-Not-Track in config.php abgeschaltet, muss das auch der Tracker im Browser wissen.
$snippet = '<script defer src="' . quietcount_tracker_src($projectDomain, QUIETCOUNT_VERSION) . '" data-site="' . $siteId . '"' . (integration_bool_const('RESPECT_DO_NOT_TRACK', true) ? '' : ' data-respect-dnt="0"') . '></script>';
$cleanDomain = $projectDomain !== '' ? preg_replace('/^https?:\/\//i', '', $projectDomain) : 'example.com';
$optOutUrl = quietcount_site_origin($cleanDomain) . '/?rum=disable';
$optInUrl = quietcount_site_origin($cleanDomain) . '/?rum=enable';
$privacyVariants = [false => analytics_privacy_text($cleanDomain, false), true => analytics_privacy_text($cleanDomain, true)];
$currentEventsFile = analytics_current_events_file();
$defaultDays = (string) analytics_config('DASHBOARD_DEFAULT_DAYS', 7);

function integration_format_event_time($value) {
    $value = trim((string)$value);
    if ($value === '') return '';
    $tz = defined('DASHBOARD_TIMEZONE') ? DASHBOARD_TIMEZONE : 'Europe/Berlin';
    try {
        $zone = new DateTimeZone($tz);
    } catch (Exception $e) {
        $zone = new DateTimeZone('Europe/Berlin');
    }
    try {
        $dt = new DateTimeImmutable($value);
        return $dt->setTimezone($zone)->format('d.m.Y H:i:s') . ' ' . $zone->getName();
    } catch (Exception $e) {
        return $value;
    }
}

// Bekannte, öffentliche Beispielwerte gelten nicht als individuell.
function integration_salt_is_custom() {
    $salt = defined('SECRET_SALT') ? (string) SECRET_SALT : '';
    $known = ['', 'change-me', 'bitte-durch-setup-ersetzen', '1chPiKHoQ5cO36SCgXqmUOMWiFFwvgKdIRvkbD9q-jQ'];
    return strlen($salt) >= 16 && !in_array($salt, $known, true);
}

function integration_htaccess_check($dataDir, $backupDir) {
    $deny = "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n";
    $base = realpath(__DIR__);
    $missing = [];
    if (!is_file(__DIR__ . '/.htaccess')) $missing[] = 'analytics';
    foreach (['analytics/data' => $dataDir, 'analytics/backup' => $backupDir, 'analytics/geo' => __DIR__ . '/geo'] as $label => $dir) {
        $real = realpath((string)$dir);
        // Ordner außerhalb von analytics/ sind von außen ohnehin nicht erreichbar.
        if ($real === false || $base === false || strpos($real . DIRECTORY_SEPARATOR, $base . DIRECTORY_SEPARATOR) !== 0) continue;
        if (is_file($real . '/.htaccess')) continue;
        if (@file_put_contents($real . '/.htaccess', $deny, LOCK_EX) === false || !is_file($real . '/.htaccess')) $missing[] = $label;
    }
    return $missing;
}

function integration_last_event_time() {
    $files = analytics_event_files_for_range(null, null);
    rsort($files);
    foreach ($files as $file) {
        if (!is_file($file) || filesize($file) <= 0) continue;
        $fh = @fopen($file, 'rb');
        if (!$fh) continue;
        $line = '';
        $pos = -1;
        $stat = fstat($fh);
        $size = isset($stat['size']) ? (int)$stat['size'] : 0;
        while ($size + $pos >= 0) {
            fseek($fh, $pos, SEEK_END);
            $char = fgetc($fh);
            if ($char === "\n" && trim($line) !== '') break;
            $line = $char . $line;
            $pos--;
        }
        fclose($fh);
        $data = json_decode(trim($line), true);
        if (is_array($data) && !empty($data['ts'])) {
            return integration_format_event_time($data['ts']);
        }
    }
    return 'Noch nichts erfasst';
}

// Wert im Systemstatus: Lange Serverpfade brechen an den Schrägstrichen um, nicht mitten im Ordnernamen.
function integration_status_value($value) {
    $html = integration_h($value);
    if (strpos($value, ' ') === false && preg_match('~^([A-Za-z]:)?[/\\\\]~', $value)) {
        $html = str_replace(['/', '\\'], ['/<wbr>', '\\<wbr>'], $html);
    }
    return $html;
}

$systemChecks = [
    ['PHP-Version', PHP_VERSION, version_compare(PHP_VERSION, '7.4.0', '>=')],
    ['Tracker-Datei', file_exists(__DIR__ . '/tracker.js') ? 'vorhanden' : 'fehlt', file_exists(__DIR__ . '/tracker.js')],
    ['Daten-Ordner', DATA_DIR, is_writable(DATA_DIR)],
    ['Aktuelle Events-Datei', $currentEventsFile, is_writable($currentEventsFile)],
    ['Datenrotation', analytics_data_rotation() === 'monthly' ? 'monatlich (eine Datei pro Monat)' : 'keine (alles in einer Datei)', true],
    ['Backup-Ordner', $backupDir, is_dir($backupDir) || is_writable(__DIR__)],
    ['Verbindungen nach außen (cURL)', function_exists('curl_init') ? 'ja' : 'nein', function_exists('curl_init')],
    ['Dateien aus dem Netz laden (allow_url_fopen)', ini_get('allow_url_fopen') ? 'ja' : 'nein', (bool) ini_get('allow_url_fopen')],
    ['Länder (lokal)', ($geoDb = analytics_geo_db_info()) ? $geoDb['source'] . ' (' . $geoDb['license'] . '), Stand ' . $geoDb['version'] : 'Datenbank fehlt (analytics/geo)', (bool)$geoDb],
    ['Städte (externer Dienst)', ENABLE_GEO_LOOKUP ? 'aktiv – IP-Adressen gehen an ' . (parse_url((string)GEO_PROVIDER_URL, PHP_URL_HOST) ?: 'externen Dienst') : 'aus', true],
    ['Aktuelle Dateigröße', file_exists($currentEventsFile) ? number_format(filesize($currentEventsFile) / 1024, 1, ',', '.') . ' KB' : '0 KB', true],
    ['Letzte Erfassung', integration_last_event_time(), true],
];
// Geheimer Schlüssel (SECRET_SALT, schützt Besucher-Kennungen und Login-Cookies): Nur zeigen, wenn noch der Standardwert drin ist.
if (!integration_salt_is_custom()) $systemChecks[] = ['Geheimer Schlüssel', 'Standardwert – in config.php bei SECRET_SALT eine lange Zufallsfolge eintragen', false];
// Update per Klick nur zeigen, wenn es auf diesem Webspace nicht geht.
if ($oneClickProblems = analytics_self_update_problems()) $systemChecks[] = ['Update per Klick', 'nicht möglich: ' . implode(' ', $oneClickProblems), false];
// Schutzdateien (.htaccess): Fehlen sie, etwa weil versteckte Dateien beim Hochladen nicht mitkopiert wurden,
// legt QuietCount die Sperren für data/, backup/ und geo/ selbst wieder an. Nur was danach noch fehlt, erscheint im Status.
$htaccessMissing = integration_htaccess_check(DATA_DIR, $backupDir);
if ($htaccessMissing) $systemChecks[] = ['Schutzdateien (.htaccess)', 'fehlt in ' . implode(', ', $htaccessMissing) . ' – beim Hochladen die versteckten .htaccess-Dateien mitkopieren (am Mac im Finder mit Cmd + Shift + Punkt einblenden)', false];
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php echo quietcount_author_meta(); ?>
<title>QuietCount – Integration</title>
<link rel="icon" href="assets/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<link rel="manifest" href="manifest.php">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#0b1f3a" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0a1729" media="(prefers-color-scheme: dark)">
<?php echo quietcount_theme_head(); ?>
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="QuietCount">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="stylesheet" href="assets/fonts/varela-round/varela-round.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<link rel="stylesheet" href="assets/fonts/inter/inter.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<link rel="stylesheet" href="assets/fonts/bootstrap-icons/bootstrap-icons.min.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<style><?php echo $css ?: 'body{font-family:Arial,sans-serif;background:#f5f5f7;color:#1d1d1f}'; ?></style>
<style>
.integration-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(300px,380px);gap:16px;align-items:stretch}
.integration-grid>.card{height:100%}
.integration-grid>.card>.card-inner{height:100%;display:flex;flex-direction:column}
.wide-card{grid-column:1 / -1}
.info-list{display:flex;flex-direction:column}
.info-item{display:flex;justify-content:space-between;gap:16px;padding:11px 0;border-bottom:1px solid var(--line-soft);font-size:14px}
.info-item:last-child{border-bottom:0}
.card-header+.info-list>.info-item:first-child,.card-header+.settings-check{padding-top:0}
.info-item span:first-child{color:var(--muted)}
.info-item strong{font-weight:500;text-align:right;overflow-wrap:anywhere}
.integration-note{margin:0;font-size:13px;line-height:1.6;color:var(--muted)}
.integration-note+.integration-note{margin-top:8px}
.card .integration-note+.info-list{margin-top:10px}
.settings-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;align-items:stretch}
.settings-group{display:flex;flex-direction:column;gap:14px;min-width:0;padding:20px;border:1px solid var(--line-soft);border-radius:14px}
.settings-group-soft{background:var(--bg,#f6f7f9)}
.settings-group-title{margin:0;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:var(--faint)}
.settings-fields{display:flex;flex-direction:column;gap:14px}
.settings-fields .form-label{margin:0 0 6px}
.settings-hint{display:block;margin-top:6px}
.settings-group-sub{margin-top:8px}
/* Erste Schalter-Zeile so hoch wie das erste Feld in der Spalte daneben. */
.settings-group .settings-checks>.settings-check:first-child{padding-top:0}
.settings-advanced{margin-top:8px}
.settings-advanced summary{display:flex;align-items:center;gap:6px;width:max-content;cursor:pointer;list-style:none}
.settings-advanced summary::-webkit-details-marker{display:none}
.settings-advanced summary:hover{color:var(--muted)}
.settings-advanced summary:focus-visible{outline:2px solid var(--amber);outline-offset:3px;border-radius:4px}
.settings-advanced summary i{font-size:10px;transition:transform .15s}
.settings-advanced[open] summary i{transform:rotate(180deg)}
/* Unter „Erweitert“ derselbe Abstand wie unter den anderen Gruppentiteln (Abstand der Gruppe: 14px). */
.settings-advanced[open] summary{margin-bottom:14px}
.status-notes{margin-top:14px;padding-top:12px;border-top:1px solid var(--line-soft)}
.status-notes .bi{color:var(--faint);margin-right:4px}
.info-item a.table-link{text-align:right;overflow-wrap:anywhere;min-width:0}
.about-ok{font-size:12px;color:var(--faint);font-weight:400;margin-left:6px}
.about-badge{margin-left:6px;text-decoration:none}
#privacy .alert{margin:12px 0 4px}
.privacy-text{margin:12px 0 4px;padding:16px 20px;border:1px solid var(--line);border-radius:14px;background:var(--field);max-height:420px;overflow:auto}
.privacy-text h3{margin:0 0 8px;font-size:15px;font-weight:600;color:var(--ink)}
.privacy-text p{margin:0 0 10px;font-size:13.5px;line-height:1.6;color:var(--muted)}
.privacy-text p:last-child{margin-bottom:0}
.settings-footer.privacy-footer{margin-top:16px}
.privacy-footer .copy-feedback{margin:0;min-height:0}
.password-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
.pair-row{grid-column:1 / -1;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:stretch}
.pair-row>.card{height:100%;min-width:0}
.pair-row>.card>.card-inner{height:100%;display:flex;flex-direction:column}
.pair-row .password-grid{grid-template-columns:minmax(0,1fr);gap:12px}
.pair-row #password form{display:flex;flex-direction:column;flex:1}
.pair-row #password .settings-footer{margin-top:auto;padding-top:16px}
.campaign-presets{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:12px 0 14px}
.campaign-presets .integration-note{margin:0 4px 0 0}
.chip-btn{display:inline-flex;align-items:center;gap:5px;padding:5px 9px;border-radius:999px;border:1px solid var(--line);background:var(--card);color:var(--ink);font:inherit;font-size:12.5px;cursor:pointer}
.chip-btn:hover{border-color:var(--muted)}
.chip-btn i{color:var(--faint)}
.campaign-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.campaign-fields .campaign-target{grid-column:1 / -1}
.campaign-domain-hint{margin:6px 0 0;color:var(--amber-ink)}
.campaign-result{margin-top:auto;padding-top:20px}
.campaign-result-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px}
.campaign-result-head .copy-feedback{margin:0;min-height:0;text-align:right}
.campaign-result-head .form-label{white-space:nowrap}
.campaign-result .share-row{margin-top:0;align-items:flex-end}
.campaign-result .share-row .btn{flex:0 0 auto}
.campaign-result textarea{resize:none;font-family:var(--mono);font-size:12.5px;line-height:1.5;word-break:break-all;height:auto;min-height:0;overflow:hidden;padding-top:9px;padding-bottom:9px}
.password-hint{margin:6px 0 0}
.nowrap{white-space:nowrap}
.tracker-snippet{word-break:normal;overflow-wrap:normal}
.goal-presets{margin-top:-6px}
.goal-list{display:flex;flex-direction:column;gap:8px;margin-bottom:16px}
.exclude-chips{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0 4px}
.exclude-empty{font-size:13px;color:var(--faint)}
.exclude-chip{display:inline-flex;align-items:center;gap:8px;margin:0;padding:4px 4px 4px 12px;border:1px solid var(--line);border-radius:999px;background:var(--card);font-size:13.5px;color:var(--ink)}
.exclude-flag{font-size:15px;line-height:1}
.exclude-chip button{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border:0;border-radius:50%;background:transparent;color:var(--muted);cursor:pointer;font-size:11px}
.exclude-chip button:hover,.exclude-chip button:focus-visible{background:var(--line-soft);color:var(--ink)}
.exclude-form{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-top:16px}
.exclude-field{flex:1 1 260px}
.exclude-form>.btn{margin-left:auto}
/* Gesperrt, weil noch kein Link da ist, nicht weil etwas lädt: kein Lade-Cursor. */
#copyCampaign:disabled{cursor:default}
.exclude-field .form-label{margin:0 0 6px}
.exclude-hint{margin-top:6px}
.goal-item{display:flex;align-items:center;gap:12px;padding:10px 12px;border:1px solid var(--line);border-radius:var(--radius-sm);background:var(--card)}
.goal-item>.bi{font-size:18px;color:var(--ink);flex:0 0 auto}
.goal-text{flex:1 1 auto;min-width:0;display:flex;flex-direction:column;gap:2px}
.goal-text strong{font-weight:600;color:var(--ink)}
.goal-text small{color:var(--muted);font-size:12.5px;overflow-wrap:anywhere}
.goal-item form{margin:0}
.btn-icon{width:36px;height:36px;padding:0}
.goal-form{padding-top:18px;flex:1 1 auto;display:flex;flex-direction:column}
.goal-form .settings-footer{margin-top:auto;padding-top:20px}
.goal-hint{margin-top:6px}
.share-info{margin:6px 0 4px}
.share-row{margin-top:14px}
.settings-footer.share-footer{margin-top:auto;padding-top:18px}
.report-form{display:flex;flex-direction:column;flex:1;margin-top:10px}
.report-form>.settings-check{padding-top:11px}
.report-field{margin-top:12px}
.report-field .integration-note{margin:6px 0 0}
/* Hinweise unter Eingabefeldern: Dieselbe Schrift wie die Beschreibungen unter den Schaltern. */
.settings-hint,.goal-hint,.campaign-domain-hint,.exclude-hint,.password-hint,.report-field .integration-note{font-size:12px;line-height:1.45}
.settings-hint,.goal-hint,.exclude-hint,.password-hint,.report-field .integration-note{color:var(--faint)}
.report-info{margin-top:10px}
.report-error strong{color:var(--red)}
.report-advanced .share-row{margin-top:0}
.settings-footer.report-footer{margin-top:auto;padding-top:18px}
.report-footer .share-actions .btn{margin-left:0}
.report-footer .report-test{order:-1}
.share-footer form{margin:0}
.goal-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.goal-fields .goal-value{grid-column:1 / -1}
.share-row{display:flex;gap:8px}
.share-row .form-control{flex:1 1 auto;min-width:0;font-family:var(--mono);font-size:12.5px}
.share-row .form-control::placeholder{font-family:var(--font-sans);font-size:14px;white-space:nowrap}
.share-actions{display:flex;flex-wrap:wrap;gap:8px;margin-left:auto}
.share-actions form{margin:0}
@media(max-width:560px){.goal-fields,.campaign-fields{grid-template-columns:minmax(0,1fr)}.campaign-result .share-row{align-items:stretch}.share-row{flex-direction:column}}
.password-grid .form-label{margin:0 0 6px}
@media(max-width:900px){.password-grid{grid-template-columns:minmax(0,1fr)}}
.settings-footer{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-top:20px}
.settings-footer .btn{margin-left:auto}
.settings-column{display:flex;flex-direction:column;gap:16px;min-width:0}
.settings-check span,.settings-check{justify-content:space-between}
.settings-actions{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:auto}
.settings-alert{padding:11px 13px;border-radius:12px;margin-bottom:14px;font-size:13px}
.settings-alert.ok{background:var(--green-soft);color:var(--green)}
.settings-alert.err{background:var(--red-soft);color:var(--danger-text)}
.danger-card{border-color:rgba(180,35,24,.45);box-shadow:0 0 0 1px rgba(180,35,24,.12) inset}
.danger-card .card-title,.danger-card .card-title .bi{color:var(--red)}
.danger-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:16px 0}
.danger-option{display:flex;align-items:flex-start;gap:12px;padding:14px 16px;border:1px solid var(--line-soft);border-radius:12px;cursor:pointer;font-size:14px}
.danger-option input{flex:0 0 auto;width:18px;height:18px;margin:2px 0 0;accent-color:var(--red)}
.danger-option:has(input:checked){border-color:rgba(180,35,24,.55);background:var(--red-soft)}
.danger-fields{grid-template-columns:repeat(2,minmax(0,1fr))}
.btn-danger{background:var(--red);border-color:var(--red);color:#fff}
.btn-danger:hover{background:#912018;border-color:#912018;color:#fff}
@media (prefers-color-scheme: dark){:root:not([data-theme="light"]) .btn-danger{background:#b42318;border-color:#b42318}:root:not([data-theme="light"]) .btn-danger:hover{background:#c8301f;border-color:#c8301f}:root:not([data-theme="light"]) .danger-card{border-color:rgba(255,143,132,.4)}}
:root[data-theme="dark"] .btn-danger{background:#b42318;border-color:#b42318}:root[data-theme="dark"] .btn-danger:hover{background:#c8301f;border-color:#c8301f}:root[data-theme="dark"] .danger-card{border-color:rgba(255,143,132,.4)}
@media(max-width:900px){.danger-options,.danger-fields{grid-template-columns:minmax(0,1fr)}}
.integration-status-table th:nth-child(1),.integration-status-table td:nth-child(1){width:30%}
.integration-status-table th:nth-child(2),.integration-status-table td:nth-child(2){width:50%;overflow-wrap:anywhere}
.integration-status-table th:nth-child(3),.integration-status-table td:nth-child(3){width:20%;text-align:right;white-space:nowrap}
@media(max-width:1100px){.pair-row{grid-template-columns:minmax(0,1fr)}.integration-grid{grid-template-columns:minmax(0,1fr)}.wide-card{grid-column:auto}.settings-grid{grid-template-columns:minmax(0,1fr)}}
@media(max-width:560px){.copy-row{display:grid;grid-template-columns:1fr 1fr}.copy-row .btn{width:100%;min-width:0;white-space:normal;text-align:center}.integration-status-table th:nth-child(1),.integration-status-table td:nth-child(1){width:34%}.integration-status-table th:nth-child(2),.integration-status-table td:nth-child(2){width:40%}.integration-status-table th:nth-child(3),.integration-status-table td:nth-child(3){width:26%}}
</style>
</head>
<body>
<div class="app">
  <div class="mobile-header">
    <div class="brand"><img src="assets/app-logo.svg" alt="" class="app-logo-img"><div><div class="brand-title">QuietCount</div><div class="brand-subtitle">Web Analytics. Einfach. Lokal.</div></div></div>
    <button class="mobile-menu-toggle<?php echo $updateAvailable ? ' has-update' : ''; ?>" type="button" aria-label="Menü öffnen<?php echo $updateAvailable ? ' (Update verfügbar)' : ''; ?>" aria-expanded="false"><i class="bi bi-list"></i></button>
  </div>
  <div class="mobile-menu-backdrop" aria-hidden="true"></div>
  <aside class="sidebar">
    <div class="brand"><img src="assets/app-logo.svg" alt="" class="app-logo-img"><div><div class="brand-title">QuietCount</div><div class="brand-subtitle">Web Analytics. Einfach. Lokal.</div></div></div>
    <nav class="nav">
      <a href="<?php echo quietcount_page_url('dashboard'); ?>"><i class="bi bi-grid-1x2"></i><span>Übersicht</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#goals'); ?>"><i class="bi bi-flag"></i><span>Ziele</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#audience'); ?>"><i class="bi bi-people"></i><span>Publikum</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#content'); ?>"><i class="bi bi-file-earmark-text"></i><span>Inhalte</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#marketing'); ?>"><i class="bi bi-megaphone"></i><span>Marketing</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#performance'); ?>"><i class="bi bi-lightning-charge"></i><span>Performance</span></a>
      <a href="<?php echo quietcount_page_url('dashboard', '#events'); ?>"><i class="bi bi-bullseye"></i><span>Events, Links &amp; Fehler</span></a>
    </nav>
    <nav class="nav nav-secondary">
      <a class="active" href="<?php echo quietcount_page_url('integration'); ?>"><i class="bi bi-code-slash"></i><span>Integration</span><?php if ($updateAvailable): ?><span class="nav-badge" title="QuietCount <?php echo htmlspecialchars((string)$updateStatus['release']['version'], ENT_QUOTES, 'UTF-8'); ?> ist verfügbar">Update</span><?php endif; ?></a>
      <div class="nav-sub"><a href="#einbau">Einbau</a><a href="#einstellungen">Einstellungen</a><a href="#auswertung">Auswertung</a><a href="#teilen">Teilen &amp; Berichte</a><a href="#datenschutz">Datenschutz</a><a href="#system">Zugang &amp; System</a></div>
      <a href="<?php echo quietcount_page_url('hilfe'); ?>"><i class="bi bi-question-circle"></i><span>Hilfe</span></a>
      <?php echo quietcount_theme_toggle(); ?>
      <a href="<?php echo quietcount_page_url('dashboard', '?logout=1'); ?>"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
    </nav>
    <div class="sidebar-footer"><strong>Integration</strong><br>Tracker-Code, Einstellungen, Ziele und Systemstatus.</div>
  </aside>
  <main class="main">
    <header class="topbar"><div class="topbar-title"><span class="eyebrow">Einbau, Status &amp; Diagnose</span><h1>Integration</h1><p class="lead">Tracker-Code einbauen, Einstellungen, Ziele und Kampagnen-Links verwalten, Systemstatus prüfen.</p></div><div class="topbar-actions"><?php if (analytics_update_check_enabled()): ?><form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>" class="status-check-form"><input type="hidden" name="action" value="update_check_now"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>"><button class="btn" type="submit"><i class="bi bi-arrow-clockwise"></i> Nach Updates suchen</button></form><?php endif; ?><a class="btn" href="<?php echo quietcount_page_url('dashboard'); ?>"><i class="bi bi-arrow-left"></i> Dashboard</a></div></header>
    <?php if ($updateCheckedNow && $updateStatus['state'] !== 'available'): ?><div class="settings-alert <?php echo $updateStatus['state'] === 'unknown' ? 'err' : 'ok'; ?>" role="status"><?php echo $updateStatus['state'] === 'current' ? '<i class="bi bi-check-circle"></i> Geprüft: QuietCount ' . integration_h(QUIETCOUNT_VERSION) . ' ist aktuell.' : 'GitHub ist gerade nicht erreichbar. Bitte später erneut versuchen.'; ?></div><?php endif; ?>
    <div id="accessWarning" class="settings-alert err hidden" role="alert"><strong>Achtung: Der Datenordner ist von außen lesbar.</strong> Die Sperre über <code>.htaccess</code> greift auf diesem Server nicht (z. B. nginx oder Apache ohne <code>AllowOverride</code>). Bitte den Zugriff auf <code>analytics/data</code>, <code>analytics/backup</code> und <code>analytics/geo</code> in der Server-Konfiguration sperren. Wie das geht, steht im README unter „Server ohne .htaccess“.</div>
    <?php if ($updateFlash): ?>
    <div class="update-banner update-banner-done" role="status">
      <div class="update-banner-icon"><i class="bi bi-check-circle"></i></div>
      <div class="update-banner-text">
        <strong>QuietCount wurde auf <?php echo integration_h($updateFlash['to']); ?> aktualisiert</strong> <span class="update-banner-current">vorher: <?php echo integration_h($updateFlash['from']); ?></span>
        <small>Die bisherige Version ist gesichert in <code>analytics/backup/<?php echo integration_h($updateFlash['rollback']); ?></code>.<br>Falls sich der Tracker geändert hat: Im Tracking-Code auf der Website <code>tracker.js?v=<?php echo integration_h(QUIETCOUNT_VERSION); ?></code> eintragen (das WordPress-Plugin erledigt das automatisch).</small>
      </div>
    </div>
    <?php endif; ?>
    <?php if ($updateErrors && !$updateAvailable): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $updateErrors)); ?></div><?php endif; ?>
    <?php if ($updateAvailable): $rel = $updateStatus['release']; ?>
    <div class="update-banner" role="status">
      <div class="update-banner-icon"><i class="bi bi-arrow-up-circle"></i></div>
      <div class="update-banner-text">
        <strong>QuietCount <?php echo integration_h($rel['version']); ?> ist verfügbar</strong> <span class="update-banner-current">installiert: <?php echo integration_h(QUIETCOUNT_VERSION); ?></span>
        <?php if ($updateErrors && !$updateOneClick): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $updateErrors)); ?></div><?php endif; ?>
        <?php if (!$updateOneClick): ?>
        <small>Update: Den Ordner <code>analytics</code> ersetzen, <code>config.php</code>, <code>data/</code> und <code>backup/</code> bleiben erhalten. Details in den Release-Notizen.<?php if ($updateProblems): ?> Update per Klick ist hier nicht möglich: <?php echo integration_h(implode(' ', $updateProblems)); ?><?php endif; ?></small>
        <?php endif; ?>
      </div>
      <div class="update-banner-actions">
        <?php if ($updateOneClick): ?><button class="btn btn-primary update-now-btn" type="button" aria-controls="updatePanel" aria-expanded="<?php echo $updateErrors ? 'true' : 'false'; ?>" onclick="var p=document.getElementById('updatePanel'),o=p.hidden;p.hidden=!o;this.setAttribute('aria-expanded',o?'true':'false');if(o)document.getElementById('update_password').focus();"><i class="bi bi-arrow-repeat"></i> Jetzt aktualisieren</button><?php endif; ?>
        <?php if (!empty($rel['download'])): ?><a class="btn<?php echo $updateOneClick ? '' : ' btn-primary'; ?>" href="<?php echo integration_h($rel['download']); ?>" rel="noopener noreferrer"><i class="bi bi-download"></i> Download</a><?php endif; ?>
        <a class="btn" href="<?php echo integration_h($rel['page']); ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-journal-text"></i> Was ist neu?</a>
      </div>
      <?php if ($updateOneClick): ?>
      <div class="update-panel" id="updatePanel"<?php echo $updateErrors ? '' : ' hidden'; ?>>
        <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>" autocomplete="off" class="update-form" onsubmit="var b=this.querySelector('button');b.disabled=true;b.innerHTML='Wird aktualisiert …';">
          <input type="hidden" name="action" value="self_update"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>">
          <input type="text" name="username" value="QuietCount" autocomplete="username" hidden>
          <?php if ($updateErrors): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $updateErrors)); ?></div><?php endif; ?>
          <label class="form-label" for="update_password">Dashboard-Passwort zur Bestätigung</label>
          <div class="update-form-row"><input class="form-control" id="update_password" name="update_password" type="password" autocomplete="current-password" required><button class="btn btn-primary" type="submit">Update auf <?php echo integration_h($rel['version']); ?> installieren</button></div>
          <small>Lädt das ZIP von GitHub, prüft die Prüfsumme, sichert die bisherigen Programmdateien in <code>analytics/backup</code> und ersetzt sie. <code>config.php</code>, Daten und Backups bleiben unangetastet. Geht etwas schief, wird die bisherige Version wiederhergestellt.</small>
        </form>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <nav class="page-toc" aria-label="Bereiche"><a href="#einbau"><i class="bi bi-code-slash" aria-hidden="true"></i>Einbau</a><a href="#einstellungen"><i class="bi bi-toggles" aria-hidden="true"></i>Einstellungen</a><a href="#auswertung"><i class="bi bi-flag" aria-hidden="true"></i>Auswertung</a><a href="#teilen"><i class="bi bi-share" aria-hidden="true"></i>Teilen &amp; Berichte</a><a href="#datenschutz"><i class="bi bi-shield-check" aria-hidden="true"></i>Datenschutz</a><a href="#system"><i class="bi bi-gear" aria-hidden="true"></i>Zugang &amp; System</a></nav>

    <section id="einbau" class="section">
      <h2 class="section-label">Einbau</h2>
      <div class="integration-grid">
      <article class="card"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-braces"></i> Tracker-Code</h3><span class="card-subtitle">Version <?php echo integration_h(QUIETCOUNT_VERSION); ?></span></div><div id="trackerSnippet" class="snippet-box tracker-snippet"><?php echo str_replace('/', '/<wbr>', integration_h($snippet)); ?></div><div class="copy-row"><button id="copySnippet" class="btn btn-primary" type="button"><i class="bi bi-clipboard"></i> Code kopieren</button><a class="btn btn-secondary" href="<?php echo quietcount_page_url('dashboard'); ?>"><i class="bi bi-speedometer2"></i> Dashboard öffnen</a></div><div id="copyFeedback" class="copy-feedback"></div><p class="integration-note">Füge den Code vor dem schließenden <code>&lt;/body&gt;</code>-Tag deiner Website ein. Die Versionsnummer verhindert, dass Browser eine alte <code>tracker.js</code> aus dem Cache verwenden.</p><p class="integration-note"><strong>WordPress?</strong> Dann geht es ohne Code: Das QuietCount-Plugin bindet den Tracker automatisch ein und hält die Versionsnummer aktuell. Du findest es als <code>QuietCount-WordPress-<?php echo integration_h(QUIETCOUNT_VERSION); ?>.zip</code> im <a class="table-link" href="https://github.com/chrishoppe/quietcount-analytics/releases/latest" target="_blank" rel="noopener noreferrer">aktuellen Release auf GitHub</a>, zu installieren unter „Plugins → Installieren → Plugin hochladen“.</p></div></article>
      <article class="card"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-info-circle"></i> Projekt</h3><span class="card-subtitle">Aus der Konfiguration</span></div><div class="info-list"><div class="info-item"><span>Domain</span><strong><?php echo $projectDomain !== '' ? integration_h($projectDomain) : 'nicht gesetzt'; ?></strong></div><div class="info-item"><span>Site-ID</span><strong><?php echo integration_h($siteId); ?></strong></div><div class="info-item"><span>Zeitzone</span><strong><?php echo integration_h(DASHBOARD_TIMEZONE); ?></strong></div><div class="info-item"><span>Standardfilter</span><strong><?php echo ((string)DASHBOARD_DEFAULT_DAYS === '24h') ? 'Letzte 24h' : ((int)DASHBOARD_DEFAULT_DAYS . ' Tage'); ?></strong></div><div class="info-item"><span>Daten aufbewahren</span><strong><?php $keepMonths = (int)analytics_retention_months(); echo $keepMonths > 0 ? $keepMonths . ' Monate' : 'Unbegrenzt'; ?></strong></div></div></div></article>
      </div>
    </section>

    <section id="einstellungen" class="section">
      <h2 class="section-label">Einstellungen</h2>
      <div class="integration-grid">
      <article class="card wide-card"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-toggles"></i> Konfiguration</h3><span class="card-subtitle">Beim Speichern entsteht eine Sicherung</span></div><?php if ($settingsSaved): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> Konfiguration gespeichert.</div><?php endif; ?><?php if ($settingsErrors): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $settingsErrors)); ?></div><?php endif; ?><form method="post" autocomplete="off"><input type="hidden" name="action" value="save_config"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>">
        <div class="settings-grid">
          <section class="settings-group">
            <h3 class="settings-group-title">Allgemein</h3>
            <div class="settings-fields">
              <div><label class="form-label" for="project_domain">Projekt-Domain</label><input class="form-control" id="project_domain" name="project_domain" type="text" value="<?php echo integration_h($projectDomain); ?>" required><span class="settings-hint">Adresse deiner Website für Tracking-Code und Opt-out-Links.</span></div>
              <div><label class="form-label" for="timezone">Zeitzone</label><select class="form-control" id="timezone" name="timezone"><?php echo quietcount_timezone_options((string) analytics_config('DASHBOARD_TIMEZONE', 'Europe/Berlin')); ?></select><span class="settings-hint">Bestimmt, wann ein Tag beginnt, und die Uhrzeiten im Dashboard.</span></div>
              <div><label class="form-label" for="default_days">Standardfilter</label><select class="form-control" id="default_days" name="default_days"><?php foreach (['24h'=>'Letzte 24h','3'=>'3 Tage','7'=>'7 Tage','30'=>'30 Tage','90'=>'90 Tage','180'=>'6 Monate','365'=>'1 Jahr'] as $v=>$label): ?><option value="<?php echo integration_h($v); ?>" <?php echo $defaultDays === (string)$v ? 'selected' : ''; ?>><?php echo integration_h($label); ?></option><?php endforeach; ?></select><span class="settings-hint">Zeitraum beim ersten Öffnen. Danach merkt sich der Browser die letzte Auswahl.</span></div>
              <div><label class="form-label" for="retention">Daten aufbewahren</label><select class="form-control" id="retention" name="retention"><?php $retentionNow = (int)analytics_retention_months(); foreach (['6'=>'6 Monate','13'=>'13 Monate (empfohlen)','25'=>'25 Monate','0'=>'Unbegrenzt'] as $v=>$label): ?><option value="<?php echo integration_h($v); ?>" <?php echo $retentionNow === (int)$v ? 'selected' : ''; ?>><?php echo integration_h($label); ?></option><?php endforeach; ?></select><span class="settings-hint">Ältere Monate und Daten-Backups werden automatisch gelöscht.</span></div>
            </div>
          </section>
          <section class="settings-group settings-group-soft">
            <h3 class="settings-group-title">Erfassung &amp; Datenschutz</h3>
            <div class="settings-checks">
              <label class="settings-check"><input type="checkbox" name="site_search" <?php echo analytics_site_search_enabled() ? 'checked' : ''; ?>><span class="settings-text"><span>Suchbegriffe erfassen</span><small>Wonach Besucher suchen, ohne E-Mail-Adressen und Nummern.</small></span></label>
              <label class="settings-check"><input type="checkbox" name="geo" <?php echo ENABLE_GEO_LOOKUP ? 'checked' : ''; ?>><span class="settings-text"><span>Städte über externen Dienst</span><small>Sendet IP-Adressen an <?php echo integration_h(parse_url((string)GEO_PROVIDER_URL, PHP_URL_HOST) ?: 'einen externen Dienst'); ?>. Länder kommen immer lokal.</small></span></label>
              <label class="settings-check"><input type="checkbox" name="ignore_silent" <?php echo analytics_ignore_silent_visits() ? 'checked' : ''; ?>><span class="settings-text"><span>Besuche ohne Lebenszeichen nicht zählen</span><small>Eine Seite geladen, danach nichts mehr: Typisch für getarnte Bots.</small></span></label>
            </div>
            <h3 class="settings-group-title settings-group-sub">Anzeige &amp; Updates</h3>
            <div class="settings-checks">
              <label class="settings-check"><input type="checkbox" name="demo" <?php echo DEMO_WHEN_EMPTY ? 'checked' : ''; ?>><span class="settings-text"><span>Demo-Daten anzeigen</span><small>Beispielzahlen zeigen, solange noch keine Besuche da sind.</small></span></label>
              <label class="settings-check"><input type="checkbox" name="update_check" <?php echo analytics_update_check_enabled() ? 'checked' : ''; ?>><span class="settings-text"><span>Nach Updates suchen</span><small>Fragt einmal am Tag bei GitHub nach einer neuen Version.</small></span></label>
            </div>
            <?php // Selten geänderte Einstellungen; aufgeklappt, sobald eine davon vom Standard abweicht. ?>
            <details class="settings-advanced"<?php echo (!TRACK_HASH || TRACK_QUERY_STRING || TREAT_SUBDOMAINS_AS_INTERNAL) ? ' open' : ''; ?>>
              <summary class="settings-group-title">Erweitert <i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
              <div class="settings-checks">
                <label class="settings-check"><input type="checkbox" name="track_hash" <?php echo TRACK_HASH ? 'checked' : ''; ?>><span class="settings-text"><span>Hash/Anker erfassen</span><small>Sprungziele wie #kontakt als eigene Seite zählen.</small></span></label>
                <label class="settings-check"><input type="checkbox" name="track_query" <?php echo TRACK_QUERY_STRING ? 'checked' : ''; ?>><span class="settings-text"><span>Parameter in Adressen erfassen</span><small>Eigene Parameter wie ?q= in den Seitenadressen zeigen.</small></span></label>
                <label class="settings-check"><input type="checkbox" name="subdomains_internal" <?php echo TREAT_SUBDOMAINS_AS_INTERNAL ? 'checked' : ''; ?>><span class="settings-text"><span>Subdomains als intern behandeln</span><small>Besuche von z. B. shop.<?php echo integration_h($projectDomain); ?> nicht als Referrer zählen.</small></span></label>
              </div>
            </details>
          </section>
        </div>
        <div class="settings-footer"><button class="btn btn-primary" type="submit"><i class="bi bi-save"></i> Konfiguration speichern</button></div>
      </form></div></article>
      </div>
    </section>

    <section id="auswertung" class="section">
      <h2 class="section-label">Auswertung</h2>
      <div class="integration-grid">
      <div class="pair-row">
      <article class="card" id="goals"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-flag"></i> Ziele</h3><span class="card-subtitle">Abschlüsse im Dashboard</span></div>
        <?php if ($goalFlash === 'added'): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> Ziel angelegt. Das Dashboard zeigt es ab sofort, auch rückwirkend.</div><?php elseif ($goalFlash === 'deleted'): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> Ziel entfernt.</div><?php endif; ?>
        <?php if ($goalErrors): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $goalErrors)); ?></div><?php endif; ?>
        <?php $goalList = analytics_goals(); if ($goalList): ?>
        <div class="goal-list">
          <?php foreach ($goalList as $gi => $g): ?>
          <div class="goal-item"><i class="bi <?php echo $g['type'] === 'event' ? 'bi-bullseye' : 'bi-file-earmark-check'; ?>" aria-hidden="true"></i><div class="goal-text"><strong><?php echo integration_h($g['name']); ?></strong><small><?php echo $g['type'] === 'event' ? 'Event' : 'Seite'; ?> <code><?php echo integration_h($g['value']); ?></code></small></div>
            <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#goals"><input type="hidden" name="action" value="goal_delete"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>"><input type="hidden" name="goal_index" value="<?php echo (int)$gi; ?>"><button class="btn btn-icon" type="submit" aria-label="Ziel <?php echo integration_h($g['name']); ?> entfernen" title="Entfernen"><i class="bi bi-trash3"></i></button></form>
          </div>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="integration-note">Ein Ziel ist z. B. der Aufruf der Danke-Seite nach einer Anfrage oder ein abgeschicktes Formular. Das Dashboard zeigt, wie viele Besuche es erreicht haben.</p>
        <?php endif; ?>
        <?php if (count($goalList) < ANALYTICS_MAX_GOALS): ?>
        <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#goals" class="goal-form" autocomplete="off"><input type="hidden" name="action" value="goal_add"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>">
          <div class="campaign-presets goal-presets" role="group" aria-label="Vorlagen für Ziele">
            <span class="integration-note">Vorlage:</span>
            <button class="chip-btn" type="button" data-name="Anfrage" data-type="page" data-value="/danke"><i class="bi bi-file-earmark-check"></i> Danke-Seite</button>
            <button class="chip-btn" type="button" data-name="Formular" data-type="event" data-value="Formular gesendet"><i class="bi bi-ui-checks"></i> Formular</button>
            <button class="chip-btn" type="button" data-name="Newsletter-Anmeldung" data-type="page" data-value="/newsletter/danke"><i class="bi bi-envelope-check"></i> Newsletter</button>
            <button class="chip-btn" type="button" data-name="Bestellung" data-type="page" data-value="/bestellung/danke"><i class="bi bi-bag-check"></i> Bestellung</button>
          </div>
          <div class="goal-fields">
            <div><label class="form-label" for="goal_name">Name</label><input class="form-control" id="goal_name" name="goal_name" type="text" maxlength="60" placeholder="z. B. Anfrage" value="<?php echo integration_h($goalForm['name']); ?>" required></div>
            <div><label class="form-label" for="goal_type">Zählt, wenn</label><select class="form-control" id="goal_type" name="goal_type"><option value="page"<?php echo $goalForm['type'] === 'page' ? ' selected' : ''; ?>>Seite aufgerufen</option><option value="event"<?php echo $goalForm['type'] === 'event' ? ' selected' : ''; ?>>Event ausgelöst</option></select></div>
            <div class="goal-value"><label class="form-label" for="goal_value">Seite oder Event</label><input class="form-control" id="goal_value" name="goal_value" type="text" maxlength="300" placeholder="z. B. /danke" value="<?php echo integration_h($goalForm['value']); ?>" required><p class="integration-note goal-hint">Seite: Pfad wie <code>/danke</code>, mit <code>*</code> am Ende für alle Unterseiten (<code>/shop/*</code>). Event: Name wie unter <span class="nowrap">„Events &amp; Klicks“</span> oder aus den Karten für Links, Downloads, E-Mail und Telefon.</p></div>
          </div>
          <div class="settings-footer"><button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg"></i> Ziel hinzufügen</button></div>
        </form>
        <?php endif; ?>
      </div></article>
      <?php $campaignTarget = $projectDomain !== '' ? 'https://' . preg_replace('~^https?://~i', '', rtrim($projectDomain, '/')) . '/' : ''; ?>
      <article class="card" id="kampagnen"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-megaphone"></i> Kampagnen-Links</h3><span class="card-subtitle">Für die UTM-Auswertung</span></div>
        <p class="integration-note">Ein Link für Newsletter, Social Media oder Flyer: Wer darüber kommt, erscheint im Dashboard unter <span class="nowrap">„UTM-Quellen“</span>, <span class="nowrap">„UTM-Medium“</span> und „Kampagnen“.</p>
        <div class="campaign-presets" role="group" aria-label="Vorlagen">
          <span class="integration-note">Vorlage:</span>
          <button class="chip-btn" type="button" data-source="newsletter" data-medium="email"><i class="bi bi-envelope"></i> Newsletter</button>
          <button class="chip-btn" type="button" data-source="instagram" data-medium="social"><i class="bi bi-instagram"></i> Instagram</button>
          <button class="chip-btn" type="button" data-source="linkedin" data-medium="social"><i class="bi bi-linkedin"></i> LinkedIn</button>
          <button class="chip-btn" type="button" data-source="flyer" data-medium="print"><i class="bi bi-qr-code"></i> Flyer</button>
        </div>
        <div class="campaign-fields">
          <div class="campaign-target"><label class="form-label" for="cmpTarget">Zieladresse</label><input class="form-control" id="cmpTarget" data-domain="<?php echo integration_h(strtolower(preg_replace('~^(https?://)?(www\.)?~i', '', rtrim($projectDomain, '/')))); ?>" type="url" inputmode="url" autocomplete="off" spellcheck="false" placeholder="https://example.com/angebot" value="<?php echo integration_h($campaignTarget); ?>"><p class="integration-note campaign-domain-hint" id="cmpDomainHint" hidden></p></div>
          <div><label class="form-label" for="cmpSource">Quelle</label><input class="form-control" id="cmpSource" type="text" autocomplete="off" spellcheck="false" maxlength="100" placeholder="z. B. newsletter"></div>
          <div><label class="form-label" for="cmpMedium">Medium</label><input class="form-control" id="cmpMedium" type="text" autocomplete="off" spellcheck="false" maxlength="100" placeholder="z. B. email"></div>
          <div class="campaign-target"><label class="form-label" for="cmpCampaign">Kampagne</label><input class="form-control" id="cmpCampaign" type="text" autocomplete="off" spellcheck="false" maxlength="100" placeholder="z. B. fruehling-2026"></div>
        </div>
        <div class="campaign-result">
          <div class="campaign-result-head"><label class="form-label" for="cmpUrl">Fertiger Link</label><span id="campaignFeedback" class="copy-feedback" aria-live="polite"></span></div>
          <div class="share-row"><textarea class="form-control" id="cmpUrl" rows="1" readonly></textarea><button class="btn btn-primary" id="copyCampaign" type="button" disabled><i class="bi bi-clipboard"></i> Kopieren</button></div>
        </div>
      </div></article>
      </div>
      <?php
        $excludedNow = analytics_excluded_countries();
        // Länder aus den Daten der letzten 90 Tage, meiste Besuche zuerst (ausgeblendete fehlen dort ohnehin).
        $seenCountries = [];
        $exTz = (string)analytics_config('DASHBOARD_TIMEZONE', 'UTC');
        $exSt = analytics_stats_for_range(time() - 90 * 86400, time(), @timezone_open($exTz) ? $exTz : 'UTC', 'day', [], analytics_goals());
        foreach ($exSt['c']['countries'] ?? [] as $name => $count) {
            $code = analytics_geo_code_for_name($name);
            if ($code !== '' && $count > 0 && !in_array($code, $excludedNow, true)) $seenCountries[$code] = ($seenCountries[$code] ?? 0) + (int)$count;
        }
        arsort($seenCountries);
        unset($exSt);
        $allCountries = [];
        foreach (array_keys(analytics_geo_country_names()) as $code) if (!in_array($code, $excludedNow, true)) $allCountries[$code] = analytics_country_name_de($code);
        if (class_exists('Collator')) { $coll = new Collator('de_DE'); uasort($allCountries, function ($a, $b) use ($coll) { return $coll->compare($a, $b); }); }
        else uasort($allCountries, function ($a, $b) { return strcmp(strtr($a, ['Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u']), strtr($b, ['Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u'])); });
        $flag = function ($code) { return '&#' . (127397 + ord($code[0])) . ';&#' . (127397 + ord($code[1])) . ';'; };
        $flashCountry = strtoupper((string)($_GET['country'] ?? ''));
        $flashName = preg_match('/^[A-Z]{2}$/', $flashCountry) ? analytics_country_name_de($flashCountry) : '';
      ?>
      <div class="pair-row">
      <article class="card" id="ausschluesse"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-eye-slash"></i> Ausschlüsse</h3><span class="card-subtitle">Länder, die nicht mitzählen</span></div>
        <?php if ($excludeFlash === 'added'): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> <?php echo integration_h($flashName); ?> ist ausgeblendet. Das Dashboard rechnet ab sofort ohne, auch rückwirkend.</div><?php elseif ($excludeFlash === 'removed'): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> <?php echo integration_h($flashName); ?> zählt wieder mit, auch rückwirkend.</div><?php endif; ?>
        <?php if ($excludeErrors): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $excludeErrors)); ?></div><?php endif; ?>
        <p class="integration-note">Besuche aus diesen Ländern zählen in keinem Bericht mit: Nicht im Dashboard, nicht im Teilen-Link und nicht im CSV-Export. Nimmst du ein Land wieder heraus, ist alles wieder da, auch für vergangene Tage. Praktisch gegen Bots aus Ländern, aus denen sonst niemand deine Website besucht.</p>
        <div class="exclude-chips">
          <?php if (!$excludedNow): ?><span class="exclude-empty">Noch keine Länder ausgeblendet.</span><?php endif; ?>
          <?php foreach ($excludedNow as $code): ?>
          <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#ausschluesse" class="exclude-chip"><input type="hidden" name="action" value="exclude_remove"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>"><input type="hidden" name="country" value="<?php echo integration_h($code); ?>"><span class="exclude-flag" aria-hidden="true"><?php echo $flag($code); ?></span><span><?php echo integration_h(analytics_country_name_de($code)); ?></span><button type="submit" aria-label="<?php echo integration_h(analytics_country_name_de($code)); ?> wieder mitzählen" title="Wieder mitzählen"><i class="bi bi-x-lg"></i></button></form>
          <?php endforeach; ?>
        </div>
        <?php if (count($excludedNow) < ANALYTICS_MAX_EXCLUDED_COUNTRIES): ?>
        <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#ausschluesse" class="exclude-form"><input type="hidden" name="action" value="exclude_add"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>">
          <div class="exclude-field"><label class="form-label" for="exclude_country">Land ausblenden</label><select class="form-control" id="exclude_country" name="country" required>
            <option value="">Land wählen …</option>
            <?php if ($seenCountries): ?><optgroup label="In deinen Daten (letzte 90 Tage)"><?php foreach ($seenCountries as $code => $count): ?><option value="<?php echo integration_h($code); ?>"><?php echo integration_h(analytics_country_name_de($code) . ' (' . number_format($count, 0, ',', '.') . ')'); ?></option><?php endforeach; ?></optgroup><?php endif; ?>
            <optgroup label="Alle Länder"><?php foreach ($allCountries as $code => $name): ?><option value="<?php echo integration_h($code); ?>"><?php echo integration_h($name); ?></option><?php endforeach; ?></optgroup>
          </select></div>
          <button class="btn btn-primary" type="submit"><i class="bi bi-eye-slash"></i> Ausblenden</button>
        </form>
        <p class="integration-note exclude-hint">Tipp: Noch schneller geht’s per <i class="bi bi-eye-slash" aria-label="Auge"></i> in der <span class="nowrap">Dashboard-Karte „Länder“</span>.</p>
        <?php endif; ?>
      </div></article>
      <article class="card" id="optout"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-shield-check"></i> Opt-out</h3><span class="card-subtitle">Eigene Besuche ausschließen</span></div>
        <label class="settings-check device-ignore"><input type="checkbox" id="deviceIgnore"><span class="settings-text"><span>Dieses Gerät nicht zählen</span><small id="deviceIgnoreNote">Deine eigenen Besuche auf <strong><?php echo integration_h($cleanDomain); ?></strong> werden in diesem Browser nicht mitgezählt.</small></span></label>
        <p class="integration-note">Seiten, die du über Links hier in QuietCount öffnest, werden nie mitgezählt. Für deine übrigen Besuche kannst du das Tracking mit diesen Links in einem Browser ab- und wieder einschalten, auch wenn QuietCount auf einer anderen Domain läuft als die Website.</p><div class="info-list"><div class="info-item"><span>Deaktivieren</span><a class="table-link path-link" href="<?php echo integration_h($optOutUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo integration_h($optOutUrl); ?></a></div><div class="info-item"><span>Aktivieren</span><a class="table-link path-link" href="<?php echo integration_h($optInUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo integration_h($optInUrl); ?></a></div></div></div></article>
      </div>
      </div>
    </section>

    <section id="teilen" class="section">
      <h2 class="section-label">Teilen &amp; Berichte</h2>
      <div class="integration-grid">
      <div class="pair-row">
      <?php $shareToken = analytics_share_token(); $shareUrl = $shareToken !== '' ? integration_absolute_url('dashboard', '?share=' . $shareToken) : ''; ?>
      <article class="card" id="share"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-link-45deg"></i> Teilen-Link</h3><span class="card-subtitle">Dashboard ohne Passwort, nur lesen</span></div>
        <?php if ($shareFlash === 'created'): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> Neuer Link erstellt. Ein früherer Link funktioniert nicht mehr.</div><?php elseif ($shareFlash === 'disabled'): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> Teilen-Link ausgeschaltet.</div><?php endif; ?>
        <?php if ($shareErrors): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $shareErrors)); ?></div><?php endif; ?>
        <p class="integration-note">Für Kunden, Kollegen oder ein Team: Wer den Link hat, sieht das Dashboard ohne Passwort. Gib ihn nur an Personen weiter, die die Zahlen sehen dürfen.</p>
        <div class="info-list share-info">
          <div class="info-item"><span>Status</span><strong><?php if ($shareUrl !== ''): ?><span class="badge badge-success"><i class="bi bi-check-circle"></i> Aktiv</span><?php else: ?><span class="badge">Aus</span><?php endif; ?></strong></div>
          <div class="info-item"><span>Sichtbar</span><strong>Alle Zahlen, Ziele, letzte Besuche</strong></div>
          <div class="info-item"><span>Möglich</span><strong>Zeitraum wählen, filtern</strong></div>
          <div class="info-item"><span>Gesperrt</span><strong>Export, Backup, Einstellungen</strong></div>
        </div>
        <?php if ($shareUrl !== ''): ?>
        <div class="share-row"><input class="form-control" id="shareUrl" type="text" value="<?php echo integration_h($shareUrl); ?>" readonly aria-label="Teilen-Link"><button class="btn btn-primary" id="copyShare" type="button"><i class="bi bi-clipboard"></i> Kopieren</button></div>
        <div id="shareFeedback" class="copy-feedback"></div>
        <div class="settings-footer share-footer"><span class="integration-note">Ein neuer Link sperrt den alten.</span><div class="share-actions">
          <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#share"><input type="hidden" name="action" value="share_disable"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>"><button class="btn" type="submit"><i class="bi bi-x-circle"></i> Ausschalten</button></form>
          <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#share"><input type="hidden" name="action" value="share_create"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>"><button class="btn" type="submit"><i class="bi bi-arrow-repeat"></i> Neuer Link</button></form>
        </div></div>
        <?php else: ?>
        <div class="settings-footer share-footer"><span class="integration-note">Du kannst den Link jederzeit wieder ausschalten.</span><form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#share"><input type="hidden" name="action" value="share_create"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>"><button class="btn btn-primary" type="submit"><i class="bi bi-link-45deg"></i> Link erstellen</button></form></div>
        <?php endif; ?>
      </div></article>
      <?php
        $reportStatus = analytics_report_status();
        $reportValues = $reportForm ?? ['enabled' => (bool)analytics_config('REPORT_ENABLED', false), 'recipients' => implode(', ', analytics_report_recipients()), 'from' => analytics_report_clean_address(analytics_config('REPORT_FROM', ''))];
        $reportDefaultFrom = analytics_report_default_from();
        $reportZone = new DateTimeZone(analytics_report_timezone());
        $reportDay = function ($ts, $withTime) use ($reportZone) {
            $dt = (new DateTimeImmutable('@' . (int)$ts))->setTimezone($reportZone);
            return ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)$dt->format('N') - 1] . ', ' . $dt->format('d.m.Y') . ($withTime ? ', ' . $dt->format('G:i') . ' Uhr' : '');
        };
        $reportCronUrl = analytics_report_cron_key() !== '' ? dirname(integration_absolute_url('dashboard')) . '/api.php?report=1&key=' . analytics_report_cron_key() : '';
      ?>
      <article class="card" id="bericht"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-envelope-paper"></i> Wochenbericht</h3><span class="card-subtitle">Montags per Mail</span></div>
        <?php if ($reportFlash && $reportFlash['type'] === 'saved'): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> <?php echo !empty($reportFlash['enabled']) ? 'Gespeichert. Der erste Bericht kommt am ' . integration_h($reportDay($reportStatus['next'], false)) . ' ab 8 Uhr.' : 'Gespeichert.'; ?></div>
        <?php elseif ($reportFlash && $reportFlash['type'] === 'test' && $reportFlash['count'] > 0): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> Testmail gesendet an <?php echo integration_h(implode(', ', $reportFlash['sent'])); ?>. Kommt sie nicht an, schau im Spam-Ordner nach.<?php if ($reportFlash['failed']): ?> Nicht angenommen für: <?php echo integration_h(implode(', ', $reportFlash['failed'])); ?>.<?php endif; ?></div>
        <?php elseif ($reportFlash && $reportFlash['type'] === 'test'): ?><div class="settings-alert err"><?php echo integration_h($reportFlash['error'] !== '' ? $reportFlash['error'] : 'Die Testmail konnte nicht gesendet werden.'); ?></div><?php endif; ?>
        <?php if ($reportErrors): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $reportErrors)); ?></div><?php endif; ?>
        <?php if (!analytics_report_mail_available()): ?><div class="settings-alert err">Die Mail-Funktion von PHP ist auf diesem Server abgeschaltet. Frag deinen Hoster, ob er sie einschalten kann.</div><?php endif; ?>
        <p class="integration-note">Jeden Montag ab 8 Uhr die Zahlen der Vorwoche per Mail: Besucher, Top-Seiten, Herkunft und Ziele. Ohne Mailkonto und ohne Cronjob.</p>
        <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#bericht" class="report-form" autocomplete="off"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>">
          <label class="settings-check"><input type="checkbox" name="report_enabled" <?php echo $reportValues['enabled'] ? 'checked' : ''; ?>><span class="settings-text"><span>Wochenbericht senden</span><small>Nur zusammengefasste Zahlen, keine einzelnen Besuche.</small></span></label>
          <div class="report-field"><label class="form-label" for="report_recipients">Empfänger</label><input class="form-control" id="report_recipients" name="report_recipients" type="text" inputmode="email" autocomplete="off" spellcheck="false" placeholder="name@example.com" value="<?php echo integration_h($reportValues['recipients']); ?>"><p class="integration-note">Mehrere Adressen mit Komma trennen, höchstens <?php echo ANALYTICS_REPORT_MAX_RECIPIENTS; ?>. Jede bekommt eine eigene Mail.</p></div>
          <div class="info-list report-info">
            <div class="info-item"><span>Zuletzt gesendet</span><strong><?php echo $reportStatus['last_sent_at'] ? integration_h($reportDay($reportStatus['last_sent_at'], true)) : 'Noch nie'; ?></strong></div>
            <div class="info-item"><span>Nächster Bericht</span><strong><?php if (!$reportStatus['enabled']): ?>Aus<?php elseif ($reportStatus['pending']): ?>Mit dem nächsten Besuch<?php else: ?><?php echo integration_h($reportDay($reportStatus['next'], false)); ?>, ab 8 Uhr<?php endif; ?></strong></div>
            <?php if ($reportStatus['enabled'] && $reportStatus['error'] !== ''): ?><div class="info-item report-error"><span>Letzter Versand</span><strong><?php echo integration_h($reportStatus['error']); ?><?php echo $reportStatus['failed'] && $reportStatus['pending'] ? ' Neuer Versuch mit dem nächsten Besuch.' : ''; ?></strong></div><?php endif; ?>
          </div>
          <?php // Beim Laden immer zu, auch mit eigenem Absender. Offen nur, wenn eine Eingabe dort gerade abgelehnt wurde. ?>
          <details class="settings-advanced report-advanced"<?php echo ($reportErrors && $reportForm !== null && $reportForm['from'] !== '') ? ' open' : ''; ?>>
            <summary class="settings-group-title">Erweitert <i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
            <div class="report-field"><label class="form-label" for="report_from">Absender</label><input class="form-control" id="report_from" name="report_from" type="text" inputmode="email" autocomplete="off" spellcheck="false" placeholder="<?php echo integration_h($reportDefaultFrom !== '' ? $reportDefaultFrom : 'quietcount@example.com'); ?>" value="<?php echo integration_h($reportValues['from']); ?>"><p class="integration-note">Optional; eine Adresse deiner Domain landet seltener im Spam, ein Postfach muss es dafür nicht geben.</p></div>
            <?php if ($reportCronUrl !== ''): ?>
            <div class="report-field"><div class="campaign-result-head"><label class="form-label" for="reportCronUrl">Cronjob (optional)</label><span id="reportCronFeedback" class="copy-feedback" aria-live="polite"></span></div><div class="share-row"><input class="form-control" id="reportCronUrl" type="text" value="<?php echo integration_h($reportCronUrl); ?>" readonly><button class="btn btn-primary" id="copyReportCron" type="button"><i class="bi bi-clipboard"></i> Kopieren</button></div><p class="integration-note">Ohne Cronjob kommt der Bericht mit dem ersten Besuch nach 8 Uhr. Wer einen Cronjob einrichten kann, ruft diese Adresse z. B. stündlich auf, dann kommt er pünktlich.</p></div>
            <?php endif; ?>
          </details>
          <div class="settings-footer report-footer"><div class="share-actions"><button class="btn btn-primary" type="submit" name="action" value="report_save"><i class="bi bi-save"></i> Speichern</button><button class="btn report-test" type="submit" name="action" value="report_test"><i class="bi bi-send"></i> Testmail senden</button></div></div>
        </form>
      </div></article>
      </div>
      </div>
    </section>

    <section id="datenschutz" class="section">
      <h2 class="section-label">Datenschutz</h2>
      <div class="integration-grid">
      <article class="card wide-card" id="privacy"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-file-earmark-lock"></i> Datenschutzerklärung</h3><span class="card-subtitle">Textvorschlag passend zu deinen Einstellungen</span></div>
        <p class="integration-note">Diesen Abschnitt kannst du in die Datenschutzerklärung deiner Website übernehmen. Er beschreibt, was QuietCount mit den aktuellen Einstellungen erfasst, und passt sich an, wenn du sie änderst (dann den Text auf der Website bitte auch aktualisieren). Er ist ein Vorschlag, keine Rechtsberatung.</p>
        <div class="alert alert-demo"><i class="bi bi-info-circle"></i><span><strong>Cookie-Banner:</strong> QuietCount setzt keine Cookies, legt aber eine zufällige Kennung im Sitzungsspeicher des Browsers ab. Nach § 25 TDDDG kann auch dafür eine Einwilligung nötig sein; die deutschen Datenschutzbehörden sehen Reichweitenmessung meist nicht als „unbedingt erforderlich“ an. Ob du ein Banner brauchst, klärst du am besten mit deiner Datenschutzberatung.</span></div>
        <label class="settings-check"><input type="checkbox" id="privacyReturning"><span class="settings-text"><span>Wiederkehrende Besucher werden erkannt</span><small>Nur einschalten, wenn dein Tracker-Code <code>data-returning-visitors="1"</code> enthält.</small></span></label>
<?php foreach ($privacyVariants as $variantReturning => $blocks): ?>
        <div class="privacy-text<?php echo $variantReturning ? ' hidden' : ''; ?>" data-returning="<?php echo $variantReturning ? '1' : '0'; ?>" data-plain="<?php echo integration_h(analytics_privacy_text_plain($cleanDomain, (bool)$variantReturning)); ?>"><?php foreach ($blocks as $b): ?><?php echo isset($b['h']) ? '<h3>' . integration_h($b['h']) . '</h3>' : '<p>' . integration_h($b['p']) . '</p>'; ?><?php endforeach; ?></div>
<?php endforeach; ?>
        <div class="settings-footer privacy-footer"><span id="privacyFeedback" class="copy-feedback" aria-live="polite"></span><button id="copyPrivacy" class="btn btn-primary" type="button"><i class="bi bi-clipboard"></i> Text kopieren</button></div>
      </div></article>
      </div>
    </section>

    <section id="system" class="section">
      <h2 class="section-label">Zugang &amp; System</h2>
      <div class="integration-grid">
      <div class="pair-row">
      <article class="card" id="password"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-key"></i> Passwort ändern</h3><span class="card-subtitle">Meldet andere Geräte ab</span></div>
        <?php if ($passwordChanged): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> Passwort geändert. Du bleibst angemeldet, andere Geräte müssen sich neu einloggen.</div><?php endif; ?>
        <?php if ($passwordErrors): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $passwordErrors)); ?></div><?php endif; ?>
        <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#password" autocomplete="off"><input type="hidden" name="action" value="change_password"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>">
          <input type="text" name="username" value="QuietCount" autocomplete="username" hidden>
          <div class="password-grid">
            <div><label class="form-label" for="current_password">Aktuelles Passwort</label><input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password" required></div>
            <div><label class="form-label" for="new_password">Neues Passwort</label><input class="form-control" id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="8" required></div>
            <div><label class="form-label" for="new_password_repeat">Neues Passwort wiederholen</label><input class="form-control" id="new_password_repeat" name="new_password_repeat" type="password" autocomplete="new-password" minlength="8" required></div>
          </div>
          <p class="integration-note password-hint">Mindestens 8 Zeichen. Gespeichert wird nur ein Hash, nie das Passwort selbst.</p>
          <div class="settings-footer"><button class="btn btn-primary" type="submit"><i class="bi bi-key"></i> Passwort ändern</button></div>
        </form>
      </div></article>
      <article class="card"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-box-seam"></i> Über QuietCount</h3><span class="card-subtitle">Version, Links, Lizenz</span></div><div class="info-list">
        <div class="info-item"><span>Version</span><strong><?php echo integration_h(QUIETCOUNT_VERSION); ?><?php if ($updateAvailable): ?> <span class="nav-badge about-badge">Update verfügbar</span><?php elseif ($updateStatus['state'] === 'current'): ?> <span class="about-ok">aktuell</span><?php elseif ($updateStatus['state'] === 'off'): ?> <span class="about-ok">Update-Prüfung aus</span><?php else: ?> <span class="about-ok">GitHub nicht erreichbar</span><?php endif; ?></strong></div>
        <div class="info-item"><span>Projektseite</span><a class="table-link" href="<?php echo integration_h(QUIETCOUNT_PROJECT_URL); ?>" target="_blank" rel="noopener noreferrer">dev.chrishoppe.de/quietcount</a></div>
        <div class="info-item"><span>Neuerungen</span><a class="table-link" href="<?php echo integration_h(QUIETCOUNT_RELEASES_PAGE . '/tag/v' . QUIETCOUNT_VERSION); ?>" target="_blank" rel="noopener noreferrer">Release-Notizen</a></div>
        <div class="info-item"><span>Anleitung</span><a class="table-link" href="<?php echo integration_h(QUIETCOUNT_REPO_URL . '#readme'); ?>" target="_blank" rel="noopener noreferrer">README auf GitHub</a></div>
        <div class="info-item"><span>Problem melden</span><a class="table-link" href="<?php echo integration_h(QUIETCOUNT_REPO_URL . '/issues'); ?>" target="_blank" rel="noopener noreferrer">GitHub Issues</a></div>
        <div class="info-item"><span>Lizenz</span><a class="table-link" href="<?php echo integration_h(QUIETCOUNT_REPO_URL . '/blob/main/LICENSE'); ?>" target="_blank" rel="noopener noreferrer">MIT</a></div>
        <div class="info-item"><span>Länderdaten</span><strong><a class="table-link" href="https://db-ip.com" target="_blank" rel="noopener noreferrer">DB-IP</a> · <a class="table-link" href="https://creativecommons.org/licenses/by/4.0/deed.de" target="_blank" rel="noopener noreferrer">CC BY 4.0</a></strong></div>
      </div></div></article>
      </div>
      <article class="card wide-card" id="status"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-list-check"></i> Systemstatus</h3><span class="card-subtitle">Server & Dateien</span></div>
        <table class="table integration-status-table"><thead><tr><th>Prüfung</th><th>Wert</th><th>Status</th></tr></thead><tbody><?php foreach ($systemChecks as $c): ?><tr><td><?php echo integration_h($c[0]); ?></td><td><?php echo integration_status_value((string)$c[1]); ?></td><td><?php echo $c[2] ? '<span class="badge badge-success"><i class="bi bi-check-circle"></i> OK</span>' : '<span class="badge badge-danger"><i class="bi bi-x-circle"></i> Prüfen</span>'; ?></td></tr><?php endforeach; ?></tbody></table>
        <?php $statusProblem = false; foreach ($systemChecks as $c) { if (!$c[2] && in_array($c[0], ['Daten-Ordner', 'Aktuelle Events-Datei', 'Backup-Ordner', 'Update per Klick'], true)) { $statusProblem = true; break; } } ?>
        <?php if ($statusProblem): ?><div class="status-notes"><p class="integration-note"><i class="bi bi-info-circle"></i> Steht oben „Prüfen“ bei einem Ordner oder einer Datei, setze die Rechte per FTP typischerweise auf <code>755</code> oder <code>775</code>. Je nach Hosting kann der Provider andere Rechte verlangen.</p></div><?php endif; ?></div></article>
      <article class="card wide-card danger-card" id="danger"><div class="card-inner"><div class="card-header"><h3 class="card-title"><i class="bi bi-exclamation-octagon"></i> Gefahrenzone</h3><span class="card-subtitle">Mit Backup vorher</span></div>
        <?php if ($dangerFlash): ?><div class="settings-alert ok"><i class="bi bi-check-circle"></i> Alle Statistiken gelöscht<?php echo $dangerFlash['backup'] !== '' ? '. Backup: <code>' . integration_h($dangerFlash['backup']) . '</code> im Ordner <code>analytics/backup</code>' : ' (es gab keine Daten zu sichern)'; ?>.<?php echo $dangerFlash['failed'] ? ' Nicht löschbar: ' . integration_h(implode(', ', $dangerFlash['failed'])) . '.' : ''; ?></div><?php endif; ?>
        <?php if ($dangerErrors): ?><div class="settings-alert err"><?php echo integration_h(implode(' ', $dangerErrors)); ?></div><?php endif; ?>
        <p class="integration-note">Gespeichert sind aktuell <?php if ($statsSummary['months'] > 0): ?><strong><?php echo (int)$statsSummary['months']; ?> Monat<?php echo $statsSummary['months'] === 1 ? '' : 'e'; ?></strong> an Daten (seit <?php echo integration_h(date('m/Y', strtotime($statsSummary['first'] . '-01'))); ?>, <?php echo integration_h($statsSummary['bytes'] >= 1048576 ? number_format($statsSummary['bytes'] / 1048576, 1, ',', '.') . ' MB' : max(1, (int)round($statsSummary['bytes'] / 1024)) . ' KB'); ?>)<?php else: ?><strong>keine Besuchsdaten</strong><?php endif; ?>.</p>
        <form method="post" action="<?php echo integration_h(quietcount_page_url('integration')); ?>#danger" autocomplete="off" class="danger-form"><input type="hidden" name="action" value="danger_reset"><input type="hidden" name="csrf" value="<?php echo integration_h($csrfToken); ?>">
          <input type="text" name="username" value="QuietCount" autocomplete="username" hidden>
          <div class="danger-options" role="radiogroup" aria-label="Was soll gelöscht werden?">
            <label class="danger-option"><input type="radio" name="scope" value="stats" <?php echo $dangerScope === 'stats' ? 'checked' : ''; ?>><span class="settings-text"><span>Alle Statistiken löschen</span><small>Besuche, Seitenaufrufe und gespeicherte Städte. Domain, Passwort, Einstellungen und Tracking-Code bleiben, gezählt wird sofort weiter.</small></span></label>
            <label class="danger-option"><input type="radio" name="scope" value="all" <?php echo $dangerScope === 'all' ? 'checked' : ''; ?>><span class="settings-text"><span>Komplett zurücksetzen</span><small>Zusätzlich die Konfiguration. Danach geht es mit dem Setup weiter wie bei einer Neuinstallation. Falls du <code>setup.php</code> gelöscht hast, vorher wieder hochladen.</small></span></label>
          </div>
          <div class="password-grid danger-fields">
            <div><label class="form-label" for="danger_password">Dashboard-Passwort</label><input class="form-control" id="danger_password" name="danger_password" type="password" autocomplete="current-password" required></div>
            <div><label class="form-label" for="confirm_word">Zur Bestätigung <strong>LÖSCHEN</strong> eintippen</label><input class="form-control" id="confirm_word" name="confirm_word" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" required></div>
          </div>
          <div class="settings-footer"><span class="integration-note">Ein automatisches Backup enthält alle Daten (und beim Zurücksetzen die Konfiguration) und liegt danach im Ordner <code>analytics/backup</code>.</span><button class="btn btn-danger" type="submit"><i class="bi bi-trash3"></i> Endgültig löschen</button></div>
        </form>
      </div></article>
      </div>
    </section>
    <footer class="footer"><span class="footer-made">Entwickelt mit gaaaanz viel <i class="bi bi-cup-hot-fill" aria-label="Kaffee"></i> in Köln, Deutschland</span></footer>
  </main>
</div>
<script>
(function(){ var p = <?php echo json_encode(analytics_access_probe(), JSON_HEX_TAG); ?>, daily = false, key = 'qc_access_ok'; if (!p || !window.fetch) return; try { if (daily && Date.now() - Number(localStorage.getItem(key) || 0) < 864e5) return; } catch (e) {} fetch(p + '?t=' + Date.now(), {cache: 'no-store', credentials: 'omit'}).then(function(r){ return r.ok ? r.text() : ''; }).then(function(t){ var open = String(t).indexOf(<?php echo json_encode(ANALYTICS_ACCESS_PROBE); ?>) === 0; try { if (open) localStorage.removeItem(key); else localStorage.setItem(key, String(Date.now())); } catch (e) {} if (open) { var w = document.getElementById('accessWarning'); if (w) w.classList.remove('hidden'); } }).catch(function(){}); })();
(function(){
  var root = document.documentElement;
  var toggle = document.querySelector('.mobile-menu-toggle');
  var backdrop = document.querySelector('.mobile-menu-backdrop');
  function closeMenu(){ root.classList.remove('mobile-menu-open'); if(toggle) toggle.setAttribute('aria-expanded','false'); }
  function openMenu(){ root.classList.add('mobile-menu-open'); if(toggle) toggle.setAttribute('aria-expanded','true'); }
  if(toggle){ toggle.addEventListener('click', function(){ root.classList.contains('mobile-menu-open') ? closeMenu() : openMenu(); }); }
  if(backdrop){ backdrop.addEventListener('click', closeMenu); }
  document.addEventListener('keydown', function(e){ if(e.key === 'Escape') closeMenu(); });
  document.querySelectorAll('.nav a').forEach(function(a){ a.addEventListener('click', closeMenu); });
  // "Dieses Gerät nicht zählen": Derselbe Speicher wie der Tracker, wirkt daher nur, wenn das Dashboard
  // unter derselben Adresse läuft wie die Website (inklusive www).
  var ignore = document.getElementById('deviceIgnore');
  if (ignore) {
    var site = <?php echo json_encode(strtolower((string)preg_replace('/[\/:].*$/', '', $cleanDomain))); ?>;
    var sameHost = location.hostname.toLowerCase() === site;
    var ls = null; try { ls = window.localStorage; } catch (e) {}
    if (!ls || !sameHost) {
      ignore.disabled = true;
      ignore.closest('label').classList.add('is-disabled');
      document.getElementById('deviceIgnoreNote').textContent = !ls
        ? 'Dieser Browser erlaubt keinen lokalen Speicher. Nutze stattdessen den Link zum Deaktivieren.'
        : 'Nur möglich, wenn QuietCount unter derselben Adresse läuft wie die Website (' + site + '). Nutze stattdessen den Link zum Deaktivieren.';
    } else {
      ignore.checked = ls.getItem('qc_ignore_device') === '1';
      ignore.addEventListener('change', function(){
        try { if (ignore.checked) ls.setItem('qc_ignore_device', '1'); else ls.removeItem('qc_ignore_device'); } catch (e) {}
      });
    }
  }
  var btn = document.getElementById('copySnippet');
  var box = document.getElementById('trackerSnippet');
  var feedback = document.getElementById('copyFeedback');
  if(btn && box){ btn.addEventListener('click', function(){
    var text = box.textContent || '';
    function done(){ if(feedback) feedback.textContent = 'Tracking-Code in Zwischenablage kopiert…'; }
    if(navigator.clipboard && navigator.clipboard.writeText){ navigator.clipboard.writeText(text).then(done).catch(function(){ fallback(text); }); }
    else { fallback(text); }
  }); }
  function fallback(text){ var t=document.createElement('textarea'); t.value=text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); if(feedback) feedback.textContent='Tracking-Code in Zwischenablage kopiert…'; }
  // Datenschutztext: Variante mit/ohne wiederkehrende Besucher umschalten und als einfachen Text kopieren.
  var privToggle = document.getElementById('privacyReturning');
  var privTexts = [].slice.call(document.querySelectorAll('.privacy-text'));
  function privCurrent(){ var want = privToggle && privToggle.checked ? '1' : '0'; return privTexts.filter(function(el){ return el.getAttribute('data-returning') === want; })[0]; }
  if (privToggle) privToggle.addEventListener('change', function(){
    var cur = privCurrent();
    privTexts.forEach(function(el){ el.classList.toggle('hidden', el !== cur); });
    var out = document.getElementById('privacyFeedback'); if (out) out.textContent = '';
  });
  var privBtn = document.getElementById('copyPrivacy');
  if (privBtn) privBtn.addEventListener('click', function(){
    var cur = privCurrent(); if (!cur) return;
    var text = cur.getAttribute('data-plain') || '';
    var out = document.getElementById('privacyFeedback');
    function ok(){ if (out) out.textContent = 'Text in Zwischenablage kopiert…'; }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(ok).catch(function(){ privFallback(text); ok(); });
    else { privFallback(text); ok(); }
  });
  function privFallback(text){ var t=document.createElement('textarea'); t.value=text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
  var shareBtn = document.getElementById('copyShare');
  var shareInput = document.getElementById('shareUrl');
  if (shareBtn && shareInput) shareBtn.addEventListener('click', function(){
    var out = document.getElementById('shareFeedback');
    function ok(){ if (out) out.textContent = 'Link in Zwischenablage kopiert…'; }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(shareInput.value).then(ok).catch(function(){ shareInput.select(); document.execCommand('copy'); ok(); });
    else { shareInput.select(); document.execCommand('copy'); ok(); }
  });
  var cronBtn = document.getElementById('copyReportCron');
  var cronInput = document.getElementById('reportCronUrl');
  if (cronBtn && cronInput) cronBtn.addEventListener('click', function(){
    var out = document.getElementById('reportCronFeedback');
    function ok(){ if (out) out.textContent = 'Adresse kopiert…'; }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(cronInput.value).then(ok).catch(function(){ cronInput.select(); document.execCommand('copy'); ok(); });
    else { cronInput.select(); document.execCommand('copy'); ok(); }
  });
  // Platzhalter passend zur Art des Ziels: Seitenpfad oder Event-Name.
  var goalType = document.getElementById('goal_type'), goalValue = document.getElementById('goal_value');
  if (goalType && goalValue) goalType.addEventListener('change', function(){ goalValue.placeholder = goalType.value === 'event' ? 'z. B. Formular gesendet' : 'z. B. /danke'; });
  // Ziel-Vorlagen füllen das Formular mit Beispielwerten, die man an die eigene Website anpasst.
  [].slice.call(document.querySelectorAll('.goal-presets .chip-btn')).forEach(function(b){
    b.addEventListener('click', function(){
      var n = document.getElementById('goal_name'), t = document.getElementById('goal_type'), v = document.getElementById('goal_value');
      if (!n || !t || !v) return;
      n.value = b.getAttribute('data-name'); t.value = b.getAttribute('data-type'); v.value = b.getAttribute('data-value');
      t.dispatchEvent(new Event('change')); v.focus(); v.select();
    });
  });
  // Kampagnen-Links: Baut die Adresse mit UTM-Parametern nur im Browser zusammen.
  var cmp = { target: document.getElementById('cmpTarget'), source: document.getElementById('cmpSource'), medium: document.getElementById('cmpMedium'), campaign: document.getElementById('cmpCampaign') };
  var cmpOut = document.getElementById('cmpUrl'), cmpBtn = document.getElementById('copyCampaign'), cmpFb = document.getElementById('campaignFeedback');
  function cmpClean(v){
    return String(v || '').toLowerCase().replace(/ä/g,'ae').replace(/ö/g,'oe').replace(/ü/g,'ue').replace(/ß/g,'ss')
      .normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[\s/]+/g,'-').replace(/[^a-z0-9._~-]/g,'').replace(/-{2,}/g,'-').replace(/^-+|-+$/g,'');
  }
  function cmpBuild(){
    if (!cmpOut) return;
    if (cmpFb) cmpFb.textContent = '';
    var raw = (cmp.target.value || '').trim();
    var vals = { utm_source: cmpClean(cmp.source.value), utm_medium: cmpClean(cmp.medium.value), utm_campaign: cmpClean(cmp.campaign.value) };
    var url = null;
    if (raw !== '') { try { url = new URL(/^[a-z][a-z0-9+.-]*:/i.test(raw) ? raw : 'https://' + raw); } catch (e) { url = null; } }
    cmpDomain(url);
    if (!url || !/^https?:$/.test(url.protocol)) { cmpOut.value = ''; cmpFit(); cmpOut.placeholder = raw === '' ? 'Zieladresse eingeben' : 'Zieladresse prüfen'; cmpBtn.disabled = true; return; }
    if (!vals.utm_source && !vals.utm_medium && !vals.utm_campaign) { cmpOut.value = ''; cmpFit(); cmpOut.placeholder = 'Quelle, Medium oder Kampagne eintragen'; cmpBtn.disabled = true; return; }
    ['utm_source','utm_medium','utm_campaign'].forEach(function(k){ url.searchParams.delete(k); if (vals[k]) url.searchParams.set(k, vals[k]); });
    cmpOut.value = url.toString(); cmpBtn.disabled = false; cmpFit();
  }
  // Hinweis, wenn die Zieladresse nicht zur Projekt-Domain gehört: Dort zählt nur, wer den Tracker eingebaut hat.
  function cmpDomain(url){
    var hint = document.getElementById('cmpDomainHint'), want = cmp.target.getAttribute('data-domain') || '';
    if (!hint) return;
    var host = url && /^https?:$/.test(url.protocol) ? url.hostname.toLowerCase().replace(/^www\./, '') : '';
    var foreign = want !== '' && host !== '' && host !== want && host.slice(-(want.length + 1)) !== '.' + want;
    hint.hidden = !foreign;
    if (foreign) hint.textContent = 'Diese Adresse gehört nicht zu ' + want + '. Besuche werden nur gezählt, wenn dort der QuietCount-Tracker eingebaut ist.';
  }
  // Das Feld wächst mit dem Link, damit er immer ganz zu sehen ist.
  // Mindestens so hoch wie die übrigen Felder, der Text steht dabei mittig.
  function cmpFit(){
    cmpOut.style.paddingTop = cmpOut.style.paddingBottom = ''; cmpOut.style.height = 'auto';
    var cs = getComputedStyle(cmpOut), pt = parseFloat(cs.paddingTop) || 0, pb = parseFloat(cs.paddingBottom) || 0;
    var border = cmpOut.offsetHeight - cmpOut.clientHeight, content = cmpOut.scrollHeight - pt - pb;
    var minH = cmp.target ? cmp.target.offsetHeight : 0;
    if (content + pt + pb + border < minH) { pt = pb = (minH - border - content) / 2; cmpOut.style.paddingTop = cmpOut.style.paddingBottom = pt + 'px'; }
    cmpOut.style.height = (content + pt + pb + border) + 'px';
  }
  if (cmpOut) {
    Object.keys(cmp).forEach(function(k){
      var el = cmp[k]; if (!el) return;
      el.addEventListener('input', cmpBuild);
      // Beim Verlassen eines Felds die bereinigte Schreibweise zeigen, damit klar ist, was im Link landet.
      if (k !== 'target') el.addEventListener('blur', function(){ var c = cmpClean(el.value); if (c !== el.value) { el.value = c; cmpBuild(); } });
    });
    [].slice.call(document.querySelectorAll('.campaign-presets .chip-btn')).forEach(function(b){
      b.addEventListener('click', function(){ cmp.source.value = b.getAttribute('data-source'); cmp.medium.value = b.getAttribute('data-medium'); cmpBuild(); cmp.campaign.focus(); });
    });
    cmpBtn.addEventListener('click', function(){
      if (!cmpOut.value) return;
      function ok(){ if (cmpFb) cmpFb.textContent = 'Link in Zwischenablage kopiert…'; }
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(cmpOut.value).then(ok).catch(function(){ cmpOut.select(); document.execCommand('copy'); ok(); });
      else { cmpOut.select(); document.execCommand('copy'); ok(); }
    });
    window.addEventListener('resize', function(){ if (cmpOut.value) cmpFit(); });
    cmpBuild();
  }
})();
</script>
<?php echo quietcount_tips_script(); ?>
</body>
</html>
