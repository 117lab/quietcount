<?php
function setup_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function setup_quote($value) {
    return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string)$value) . "'";
}

$configFile = __DIR__ . '/config.php';
$exampleConfig = __DIR__ . '/config.example.php';
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/pages.php';
quietcount_redirect_extra_path('setup');
// Neuinstallation ohne config.php: Aus der Vorlage anlegen. Geht das nicht (Ordner nicht
// beschreibbar), mit der Vorlage weitermachen und einen verständlichen Hinweis zeigen.
$configMissing = false;
if (!is_file($configFile) && is_file($exampleConfig)) {
    @copy($exampleConfig, $configFile);
}
if (is_file($configFile)) {
    require_once $configFile;
} else {
    $configMissing = true;
    require_once $exampleConfig;
}

function setup_bool_const($name, $fallback = false) {
    return defined($name) ? (bool) constant($name) : (bool) $fallback;
}

function setup_string_const($name, $fallback = '') {
    return defined($name) ? (string) constant($name) : (string) $fallback;
}

$defaultProjectDomain = 'deine-domain.de';
$projectDomain = setup_string_const('PROJECT_DOMAIN', '');
$setupCompleted = setup_bool_const('SETUP_COMPLETED', false);
// Platzhalter aus config.php / config.example.php gelten nicht als eigenes Passwort.
$placeholderPasswords = ['', 'bitte-aendern', 'dein-sicheres-passwort'];
$hasCustomPassword = (defined('DASHBOARD_PASSWORD_HASH') && DASHBOARD_PASSWORD_HASH !== '') || (defined('DASHBOARD_PASSWORD') && !in_array((string) DASHBOARD_PASSWORD, $placeholderPasswords, true));
$hasCustomDomain = $projectDomain !== '' && !in_array($projectDomain, [$defaultProjectDomain, 'example.com'], true);
$hasCustomOptions = (setup_string_const('DASHBOARD_TIMEZONE', 'Europe/Berlin') !== 'Europe/Berlin')
    || ((string) (defined('DASHBOARD_DEFAULT_DAYS') ? DASHBOARD_DEFAULT_DAYS : 7) !== '7')
    || (setup_bool_const('TRACK_HASH', true) !== true)
    || (setup_bool_const('TRACK_QUERY_STRING', false) !== false)
    || (setup_bool_const('ENABLE_GEO_LOOKUP', false) !== false)
    || (setup_bool_const('TREAT_SUBDOMAINS_AS_INTERNAL', false) !== false)
    || (setup_bool_const('DEMO_WHEN_EMPTY', true) !== true);
$locked = $setupCompleted || $hasCustomPassword || $hasCustomDomain || $hasCustomOptions;
// Nach "Komplett zurücksetzen" darf nur der Browser, der zurückgesetzt hat, das Setup ausführen.
$claimRequired = defined('SETUP_CLAIM_HASH') && (string) constant('SETUP_CLAIM_HASH') !== '';
$claimBlocked = $claimRequired && !hash_equals((string) constant('SETUP_CLAIM_HASH'), hash('sha256', (string) ($_COOKIE['qc_setup_claim'] ?? '')));
if ($claimBlocked) {
    $locked = true;
}
$afterReset = $claimRequired && !$claimBlocked;
$errors = [];
$done = false;
if ($configMissing) {
    $errors[] = 'config.php fehlt und konnte nicht automatisch angelegt werden. Bitte im Ordner analytics die Datei config.example.php in config.php umbenennen (oder dem Ordner Schreibrechte geben) und diese Seite neu laden.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$locked) {
    $domain = trim((string)($_POST['project_domain'] ?? ''));
    $domain = preg_replace('#^https?://#i', '', $domain);
    $domain = preg_replace('#/.*$#', '', $domain);
    $domain = strtolower($domain);
    $password = (string)($_POST['password'] ?? '');
    $timezone = (string)($_POST['timezone'] ?? 'Europe/Berlin');
    $trackHash = !empty($_POST['track_hash']);
    $trackQuery = !empty($_POST['track_query']);
    $demo = !empty($_POST['demo']);
    $geo = !empty($_POST['geo']);

    if ($domain === '' || !preg_match('/^[a-z0-9.-]+(:[0-9]+)?$/', $domain)) $errors[] = 'Bitte eine gültige Domain eintragen.';
    if (strlen($password) < 8) $errors[] = 'Das Passwort sollte mindestens 8 Zeichen haben.';
    if (!in_array($timezone, timezone_identifiers_list(), true)) $timezone = 'UTC';
    if (!$configMissing && !is_writable($configFile)) $errors[] = 'config.php ist nicht beschreibbar.';

    if (!$errors) {
        $salt = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $sessionName = 'selfhosted_analytics_dashboard';
        $content = "<?php\n\ndeclare(strict_types=1);\n\n" .
            "const ANALYTICS_VERSION = " . setup_quote(QUIETCOUNT_VERSION) . ";\n" .
            "const SETUP_COMPLETED = true;\n\n" .
            "const ALLOWED_SITE_IDS = [];\n\n" .
            "const DASHBOARD_PASSWORD = '';\n" .
            "const DASHBOARD_PASSWORD_HASH = " . setup_quote($hash) . ";\n" .
            "const DASHBOARD_SESSION_NAME = " . setup_quote($sessionName) . ";\n\n" .
            "const SECRET_SALT = " . setup_quote($salt) . ";\n\n" .
            "const DATA_DIR = __DIR__ . '/data';\n" .
            "const BACKUP_DIR = __DIR__ . '/backup';\n" .
            "const DATA_ROTATION = 'monthly';\n" .
            "const DATA_RETENTION_MONTHS = 13;\n" .
            "const EVENTS_FILE = DATA_DIR . '/events.ndjson';\n" .
            "const GEO_CACHE_FILE = DATA_DIR . '/geo_cache.json';\n\n" .
            "const RESPECT_DO_NOT_TRACK = true;\n" .
            "const IGNORE_BOTS = true;\n" .
            "const IGNORE_SILENT_VISITS = true;\n" .
            "const TRACK_INTERNAL_ANALYTICS = false;\n\n" .
            "const TRACK_HASH = " . ($trackHash ? 'true' : 'false') . ";\n" .
            "const SITE_SEARCH = true;\n" .
            "const TRACK_QUERY_STRING = " . ($trackQuery ? 'true' : 'false') . ";\n\n" .
            "const ENABLE_GEO_LOOKUP = " . ($geo ? 'true' : 'false') . ";\n" .
            "const GEO_TIMEOUT_SECONDS = 1.6;\n" .
            "const GEO_PROVIDER_URL = 'https://ipwho.is/%s?fields=success,country,country_code,region,city,latitude,longitude,timezone&lang=de';\n\n" .
            "const ALLOWED_ORIGINS = ['*'];\n\n" .
            "const TRUSTED_PROXIES = [];\n\n" .
            "const MAX_EVENT_BYTES = 45000;\n" .
            "const DASHBOARD_DEFAULT_DAYS = 7;\n" .
            "const DASHBOARD_TIMEZONE = " . setup_quote($timezone) . ";\n\n" .
            "const PROJECT_DOMAIN = " . setup_quote($domain) . ";\n" .
            "const TREAT_SUBDOMAINS_AS_INTERNAL = " . (!empty($_POST['subdomains_internal']) ? 'true' : 'false') . ";\n\n" .
            "const DEMO_WHEN_EMPTY = " . ($demo ? 'true' : 'false') . ";\n" .
            "const UPDATE_CHECK = true;\n\n" .
            "const GOALS = [];\n" .
            "const SHARE_TOKEN = '';\n" .
            "const EXCLUDED_COUNTRIES = [];\n" .
            "const REPORT_ENABLED = false;\n" .
            "const REPORT_RECIPIENTS = [];\n" .
            "const REPORT_FROM = '';\n" .
            "const REPORT_DASHBOARD_URL = '';\n" .
            "?>\n";
        if (@file_put_contents($configFile, $content, LOCK_EX) === false) {
            $errors[] = 'config.php konnte nicht gespeichert werden. Bitte dem Ordner analytics Schreibrechte geben (per FTP typischerweise 755 oder 775) und erneut speichern.';
        }
    }
    if (!$errors) {
        if (function_exists('opcache_invalidate')) @opcache_invalidate($configFile, true);
        if ($claimRequired) setcookie('qc_setup_claim', '', time() - 3600, '/');
        // Gleich angemeldet, damit "Dashboard öffnen" nicht sofort wieder nach dem Passwort fragt.
        // Gleiche Sitzung wie beim Login im Dashboard (analytics_auth_start in lib.php), mit dem
        // Fingerabdruck des neuen Passworts (wie analytics_password_fingerprint). Die hier schon
        // geladene alte Konfiguration kennt das neue Salt noch nicht, deshalb direkt berechnet.
        if (session_status() === PHP_SESSION_NONE) {
            $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
            session_name($sessionName);
            @ini_set('session.use_strict_mode', '1');
            @ini_set('session.use_only_cookies', '1');
            session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
            session_start();
            session_regenerate_id(true);
            $_SESSION['analytics_logged_in'] = true;
            $_SESSION['analytics_pw'] = substr(hash_hmac('sha256', 'pw|' . $hash, $salt), 0, 32);
            session_write_close();
        }
        $done = true;
        $locked = true;
    }
}
$setupSnippetDomain = 'website';
if ($done && isset($domain) && $domain !== '') {
    $setupSnippetDomain = $domain;
} elseif (defined('PROJECT_DOMAIN') && PROJECT_DOMAIN !== '') {
    $setupSnippetDomain = PROJECT_DOMAIN;
}
$css = @file_get_contents(__DIR__ . '/assets/dashboard.css');
$setupTrackerSnippet = '<script defer src="' . quietcount_tracker_src($setupSnippetDomain === 'website' ? '' : $setupSnippetDomain, QUIETCOUNT_VERSION) . '" data-site="' . strtolower((string)preg_replace('/[^a-z0-9._-]+/i', '-', $setupSnippetDomain)) . '"></script>';
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php echo quietcount_author_meta(); ?>
<title>QuietCount – Setup</title>
<meta name="color-scheme" content="light dark">
<?php echo quietcount_theme_head(); ?>
<link rel="icon" href="assets/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<link rel="stylesheet" href="assets/fonts/varela-round/varela-round.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<link rel="stylesheet" href="assets/fonts/inter/inter.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<link rel="stylesheet" href="assets/fonts/bootstrap-icons/bootstrap-icons.min.css?v=<?php echo urlencode(QUIETCOUNT_VERSION); ?>">
<style><?php echo $css ?: 'body{font-family:Arial,sans-serif;background:#f5f5f7;color:#1d1d1f}'; ?></style>
</head>
<body>
<?php $step = $done ? 2 : ($locked ? 3 : 1); ?>
<main class="login-shell">
  <section class="login-hero" aria-hidden="true">
    <div class="login-brand"><img src="assets/app-logo.svg" alt="" class="app-logo-img"><span class="brand-lockup"><span>QuietCount</span><small>Web Analytics. Einfach. Lokal.</small></span></div>
    <div class="login-claim">
      <p class="login-claim-title">In 3 Schritten startklar.</p>
      <p class="login-claim-text">Domain und Passwort festlegen, Tracking-Code einbauen, fertig. Alles bleibt auf deinem Server.</p>
      <ol class="setup-steps">
        <?php foreach (['Domain und Passwort festlegen', 'Tracking-Code einbauen', 'setup.php vom Server löschen'] as $i => $label): $n = $i + 1; ?>
        <li class="<?php echo $n < $step ? 'is-done' : ($n === $step ? 'is-current' : ''); ?>"><span><?php echo $n < $step ? '<i class="bi bi-check-lg"></i>' : $n; ?></span><?php echo setup_h($label); ?></li>
        <?php endforeach; ?>
      </ol>
    </div>
  </section>
  <section class="login-side">
    <div class="login-card setup-card">
      <div class="login-logo-mobile"><img src="assets/app-icon.png" alt="" class="app-logo-img"><span class="brand-lockup"><span>QuietCount</span><small>Web Analytics. Einfach. Lokal.</small></span></div>
<?php if ($claimBlocked && !$done): ?>
      <h1>Setup gesperrt</h1>
      <p class="login-lead">QuietCount wurde zurückgesetzt. Das neue Setup kann nur in dem Browser ausgeführt werden, in dem zurückgesetzt wurde.</p>
      <div class="alert alert-demo"><i class="bi bi-shield-exclamation"></i><span>Anderer Browser oder Gerät? Dann per FTP im Ordner <code>analytics</code> die Datei <code>config.php</code> löschen und diese Seite neu laden.</span></div>
<?php elseif ($locked && !$done): ?>
      <h1>Setup abgeschlossen</h1>
      <p class="login-lead">Es gibt bereits eine eigene Konfiguration, deshalb ist das Setup gesperrt. Einstellungen änderst du ab jetzt auf der Integrationsseite.</p>
      <div class="alert alert-demo"><i class="bi bi-shield-exclamation"></i><span>Aus Sicherheitsgründen <code>setup.php</code> vom Server löschen.</span></div>
      <a class="btn btn-primary btn-lg" href="<?php echo quietcount_page_url('dashboard'); ?>"><i class="bi bi-speedometer2"></i> Zum Dashboard</a>
<?php elseif ($done): ?>
      <h1>Fast geschafft</h1>
      <p class="login-lead">Die Konfiguration ist gespeichert. Füge diesen Code vor <code>&lt;/body&gt;</code> in deine Website ein.</p>
      <div class="alert alert-success"><i class="bi bi-check-circle"></i><span>Konfiguration gespeichert.</span></div>
      <div id="setupTrackerCode" class="snippet-box"><?php echo setup_h($setupTrackerSnippet); ?></div>
      <div class="copy-row" style="margin-top:0">
        <button class="btn btn-primary" type="button" id="copySetupTracker"><i class="bi bi-clipboard"></i> Code kopieren</button>
        <a class="btn" href="<?php echo quietcount_page_url('dashboard'); ?>"><i class="bi bi-speedometer2"></i> Dashboard öffnen</a>
      </div>
      <p id="copySetupFeedback" class="copy-feedback" style="margin:0"></p>
      <p class="setup-note"><i class="bi bi-wordpress"></i> WordPress? Dann statt des Codes das Plugin <code>QuietCount-WordPress</code> aus dem <a href="https://github.com/chrishoppe/quietcount-analytics/releases/latest" target="_blank" rel="noopener">neuesten Release</a> installieren, es baut den Code automatisch ein.</p>
      <div class="alert alert-demo"><i class="bi bi-shield-exclamation"></i><span>Jetzt <code>setup.php</code> vom Server löschen.</span></div>
<?php else: ?>
      <h1>Einrichten</h1>
      <p class="login-lead">Lege Domain, Dashboard-Passwort und Tracking-Optionen fest.</p>
<?php if ($afterReset): ?>      <div class="alert alert-success"><i class="bi bi-arrow-counterclockwise"></i><span>QuietCount wurde zurückgesetzt. Das Backup davor liegt im Ordner <code>analytics/backup</code>.</span></div>
<?php endif; ?>      <?php if ($errors): ?><div class="alert alert-danger"><i class="bi bi-exclamation-circle"></i><span><?php echo setup_h(implode(' ', $errors)); ?></span></div><?php endif; ?>
      <form method="post" autocomplete="off" class="login-card" style="max-width:none">
        <div>
          <label class="form-label" for="project_domain">Projekt-Domain</label>
          <input class="form-control form-control-lg" id="project_domain" name="project_domain" type="text" placeholder="example.com" value="<?php echo setup_h($_POST['project_domain'] ?? ''); ?>" required autofocus>
        </div>
        <div class="setup-row">
          <div>
            <label class="form-label" for="password">Dashboard-Passwort</label>
            <input class="form-control form-control-lg" id="password" name="password" type="password" minlength="8" placeholder="mind. 8 Zeichen" required>
          </div>
          <div>
            <label class="form-label" for="timezone">Zeitzone</label>
            <select class="form-control form-control-lg" id="timezone" name="timezone"><?php echo quietcount_timezone_options((string)($_POST['timezone'] ?? 'Europe/Berlin')); ?></select>
          </div>
        </div>
        <?php $posted = $_SERVER['REQUEST_METHOD'] === 'POST'; ?>
        <div class="settings-checks">
          <label class="settings-check"><input type="checkbox" name="track_hash" <?php echo (!$posted || !empty($_POST['track_hash'])) ? 'checked' : ''; ?>><span class="settings-text"><span>Hash/Anker erfassen</span><small>Sprungziele wie #kontakt als eigene Seite zählen.</small></span></label>
          <label class="settings-check"><input type="checkbox" name="track_query" <?php echo ($posted && !empty($_POST['track_query'])) ? 'checked' : ''; ?>><span class="settings-text"><span>Parameter in Adressen erfassen</span><small>Eigene Parameter wie ?q= in den Seitenadressen zeigen.</small></span></label>
          <label class="settings-check"><input type="checkbox" name="geo" <?php echo ($posted && !empty($_POST['geo'])) ? 'checked' : ''; ?>><span class="settings-text"><span>Städte über externen Dienst</span><small>Sendet IP-Adressen an ipwho.is. Länder kommen immer lokal.</small></span></label>
          <label class="settings-check"><input type="checkbox" name="subdomains_internal" <?php echo ($posted && !empty($_POST['subdomains_internal'])) ? 'checked' : ''; ?>><span class="settings-text"><span>Subdomains als intern behandeln</span><small>Besuche von z. B. shop.deine-domain.de nicht als Referrer zählen.</small></span></label>
          <label class="settings-check"><input type="checkbox" name="demo" <?php echo (!$posted || !empty($_POST['demo'])) ? 'checked' : ''; ?>><span class="settings-text"><span>Demo-Daten anzeigen</span><small>Beispielzahlen zeigen, solange noch keine Besuche da sind.</small></span></label>
        </div>
        <button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-check2-circle"></i> Konfiguration speichern</button>
        <p class="setup-hint">Die Einstellungen landen in <code>config.php</code>. Nach der Einrichtung <code>setup.php</code> vom Server löschen.</p>
      </form>
<?php endif; ?>
      <p class="login-foot">© 2026 <a href="<?php echo setup_h(QUIETCOUNT_AUTHOR_URL); ?>" target="_blank" rel="noopener"><?php echo setup_h(QUIETCOUNT_AUTHOR); ?></a> · v<?php echo setup_h(QUIETCOUNT_VERSION); ?></p>
    </div>
  </section>
</main>
<script>
(function(){
  var btn=document.getElementById('copySetupTracker');
  var code=document.getElementById('setupTrackerCode');
  var fb=document.getElementById('copySetupFeedback');
  if(!btn||!code)return;
  function done(){ if(fb) fb.textContent='Tracking-Code in die Zwischenablage kopiert.'; }
  btn.addEventListener('click',function(){
    var text=code.textContent||'';
    if(navigator.clipboard&&navigator.clipboard.writeText){ navigator.clipboard.writeText(text).then(done).catch(fallback); return; }
    fallback();
    function fallback(){ var ta=document.createElement('textarea'); ta.value=text; ta.style.position='fixed'; ta.style.opacity='0'; document.body.appendChild(ta); ta.select(); try{ document.execCommand('copy'); done(); }catch(e){} document.body.removeChild(ta); }
  });
})();
</script>
</body>
</html>
