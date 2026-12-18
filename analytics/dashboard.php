<?php
require_once __DIR__ . '/lib.php';
quietcount_redirect_extra_path('dashboard');
analytics_ensure_data_dir();
analytics_auth_start();
$error = '';
$passwordConfigured = analytics_password_configured();
// Frische Installation ohne eigenes Passwort: Statt einer Fehlermeldung direkt zum Setup führen.
$setupAvailable = !$passwordConfigured && is_file(__DIR__ . '/setup.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password']) && $passwordConfigured) {
    $wait = analytics_login_locked_for();
    if ($wait > 0) {
        $error = 'Zu viele Fehlversuche. Bitte in ' . max(1, (int)ceil($wait / 60)) . ' Minute(n) erneut versuchen.';
    } elseif (analytics_password_valid((string)$_POST['password'])) {
        analytics_login_clear_failures();
        session_regenerate_id(true);
        $_SESSION['analytics_logged_in'] = true;
        $_SESSION['analytics_pw'] = analytics_password_fingerprint();
        analytics_remember_set();
        header('Location: ' . quietcount_page_url('dashboard'));
        exit;
    } else {
        analytics_login_register_failure();
        usleep(random_int(400000, 900000));
        $error = 'Passwort ist nicht korrekt.';
    }
}
if (isset($_GET['logout'])) {
    analytics_remember_clear();
    $_SESSION = [];
    session_destroy();
    header('Location: ' . quietcount_page_url('dashboard'));
    exit;
}
$css = @file_get_contents(__DIR__ . '/assets/dashboard.css');
$js = @file_get_contents(__DIR__ . '/assets/dashboard.js');
$loggedIn = analytics_is_logged_in();
// Teilen-Link: Dashboard ohne Passwort, nur lesen. Der Schlüssel steht in der Adresse, deshalb
// wird er per Referrer-Policy nie an andere Seiten weitergegeben.
$shareGiven = isset($_GET['share']) ? (string)$_GET['share'] : '';
$shareMode = !$loggedIn && $shareGiven !== '' && analytics_share_valid($shareGiven);
$showApp = $loggedIn || $shareMode;
if ($shareGiven !== '') header('Referrer-Policy: no-referrer');
// Die Teilen-Ansicht ist nur lesbar und darf in andere Seiten eingebettet werden (z. B. ein Kundenportal);
// alles mit Anmeldung bleibt gesperrt.
if ($shareMode) header_remove('X-Frame-Options');
if (!$showApp && $shareGiven !== '' && $error === '') $error = 'Dieser Teilen-Link ist nicht mehr gültig. Bitte nach einem neuen Link fragen.';
$updateStatus = $loggedIn ? analytics_update_status() : null;
$updateAvailable = $updateStatus && $updateStatus['state'] === 'available';
$projectDomain = defined('PROJECT_DOMAIN') ? trim((string) PROJECT_DOMAIN) : '';
$dashboardTitle = $projectDomain !== '' ? 'Web Analytics für ' . $projectDomain : 'Web Analytics';
$defaultRange = (string) analytics_config('DASHBOARD_DEFAULT_DAYS', 7);
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php echo quietcount_author_meta(); ?>
<meta name="referrer" content="no-referrer">
<meta name="color-scheme" content="light dark">
<title>QuietCount – Dashboard</title>
<link rel="icon" href="assets/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<link rel="manifest" href="manifest.php">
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
</head>
<body>
<?php if (!$showApp): ?>
  <main class="login-shell">
    <section class="login-hero" aria-hidden="true">
      <div class="login-brand"><img src="assets/app-logo.svg" alt="" class="app-logo-img"><span class="brand-lockup"><span>QuietCount</span><small>Web Analytics. Einfach. Lokal.</small></span></div>
      <div class="login-claim">
        <p class="login-claim-title">Deine Besucherzahlen.<br>Auf deinem Server.</p>
        <p class="login-claim-text">Self-hosted Web Analytics ohne Cookies, ohne Datenbank und ohne Daten bei Dritten.</p>
      </div>
    </section>
    <section class="login-side">
      <form class="login-card" method="post" autocomplete="off">
        <div class="login-logo-mobile"><img src="assets/app-icon.png" alt="" class="app-logo-img"><span class="brand-lockup"><span>QuietCount</span><small>Web Analytics. Einfach. Lokal.</small></span></div>
<?php if (!$passwordConfigured): ?>
        <h1>Willkommen</h1>
        <p class="login-lead">QuietCount ist hochgeladen, aber noch nicht eingerichtet. Im Setup legst du Domain und Dashboard-Passwort fest, das dauert eine Minute.</p>
<?php if ($setupAvailable): ?>
        <a class="btn btn-primary btn-lg" href="<?php echo quietcount_page_url('setup'); ?>"><i class="bi bi-rocket-takeoff"></i> Jetzt einrichten</a>
<?php else: ?>
        <div class="alert alert-danger">Die Datei setup.php fehlt. Lade sie aus dem Release-ZIP wieder in den Ordner analytics hoch oder trage in config.php ein eigenes Passwort (mind. 8 Zeichen) bzw. DASHBOARD_PASSWORD_HASH ein.</div>
<?php endif; ?>
<?php else: ?>
        <h1>Anmelden</h1>
        <p class="login-lead">Einloggen, um Web Analytics für deine Domain zu sehen.</p>
        <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
        <label class="form-label visually-hidden" for="password">Dashboard-Passwort</label>
        <input class="form-control form-control-lg" type="password" id="password" name="password" placeholder="Passwort" required autofocus>
        <button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-lock-fill"></i> Einloggen</button>
<?php endif; ?>
        <p class="login-foot">© 2026 <a href="<?php echo htmlspecialchars(QUIETCOUNT_AUTHOR_URL, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars(QUIETCOUNT_AUTHOR, ENT_QUOTES, 'UTF-8'); ?></a> · v<?php echo htmlspecialchars(QUIETCOUNT_VERSION, ENT_QUOTES, 'UTF-8'); ?></p>
      </form>
    </section>
  </main>
<?php else: ?>
  <div class="app">
    <div class="mobile-header">
      <div class="brand"><img src="assets/app-logo.svg" alt="" class="app-logo-img"><div><div class="brand-title">QuietCount</div><div class="brand-subtitle">Web Analytics. Einfach. Lokal.</div></div></div>
      <button class="mobile-menu-toggle<?php echo $updateAvailable ? ' has-update' : ''; ?>" type="button" aria-label="Menü öffnen<?php echo $updateAvailable ? ' (Update verfügbar)' : ''; ?>" aria-expanded="false"><i class="bi bi-list"></i></button>
    </div>
    <div class="mobile-menu-backdrop" aria-hidden="true"></div>
    <aside class="sidebar">
      <div class="brand">
        <img src="assets/app-logo.svg" alt="" class="app-logo-img">
        <div>
          <div class="brand-title">QuietCount</div>
          <div class="brand-subtitle">Web Analytics. Einfach. Lokal.</div>
        </div>
      </div>
      <nav class="nav">
        <a class="active" href="#top"><i class="bi bi-grid-1x2"></i><span>Übersicht</span></a>
        <a href="#goals"><i class="bi bi-flag"></i><span>Ziele</span></a>
        <a href="#audience"><i class="bi bi-people"></i><span>Publikum</span></a>
        <a href="#content"><i class="bi bi-file-earmark-text"></i><span>Inhalte</span></a>
        <a href="#marketing"><i class="bi bi-megaphone"></i><span>Marketing</span></a>
        <a href="#performance"><i class="bi bi-lightning-charge"></i><span>Performance</span></a>
        <a href="#events"><i class="bi bi-bullseye"></i><span>Events, Links &amp; Fehler</span></a>
      </nav>
      <?php if ($loggedIn): ?>
      <nav class="nav nav-secondary">
        <a href="<?php echo quietcount_page_url('integration'); ?>"><i class="bi bi-code-slash"></i><span>Integration</span><?php if ($updateAvailable): ?><span class="nav-badge" title="QuietCount <?php echo htmlspecialchars((string)$updateStatus['release']['version'], ENT_QUOTES, 'UTF-8'); ?> ist verfügbar">Update</span><?php endif; ?></a>
        <a href="<?php echo quietcount_page_url('hilfe'); ?>"><i class="bi bi-question-circle"></i><span>Hilfe</span></a>
        <?php echo quietcount_theme_toggle(); ?>
        <a href="<?php echo quietcount_page_url('dashboard', '?logout=1'); ?>"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
      </nav>
      <?php else: ?>
      <nav class="nav nav-secondary"><?php echo quietcount_theme_toggle(); ?></nav>
      <?php endif; ?>
      <div class="sidebar-footer">
        <?php if ($shareMode): ?>
        <strong>Nur-Lese-Ansicht</strong><br>
        Über einen Teilen-Link geöffnet. Zahlen ansehen und filtern geht, Einstellungen und Export nicht.
        <?php else: ?>
        <strong>Datenschutzfreundlich</strong><br>
        Keine Cookies, keine gespeicherten IP-Adressen<?php echo analytics_config('RESPECT_DO_NOT_TRACK', true) ? ', Do-Not-Track wird respektiert' : ''; ?>. Alles liegt in einfachen Dateien auf deinem Server.
        <?php endif; ?>
      </div>
    </aside>

    <main class="main">
      <header class="topbar">
        <div class="topbar-title">
          <span class="eyebrow"><?php echo $projectDomain !== '' ? 'Web Analytics für' : 'Self-hosted · Privacy-first'; ?></span>
          <h1><?php echo htmlspecialchars($projectDomain !== '' ? $projectDomain : 'Web Analytics', ENT_QUOTES, 'UTF-8'); ?></h1>
        </div>
        <?php if ($loggedIn): ?>
        <div class="topbar-actions">
          <button id="exportCsv" class="btn" type="button"><i class="bi bi-download"></i> CSV-Export</button>
          <button id="createBackup" class="btn" type="button"><i class="bi bi-archive"></i> Backup</button>
        </div>
        <?php else: ?>
        <div class="topbar-actions topbar-readonly"><span class="pill pill-readonly"><i class="bi bi-eye"></i> Nur lesen</span></div>
        <?php endif; ?>
      </header>

      <div class="range-bar">
        <button type="button" id="rangeToggle" class="range-toggle" aria-expanded="false" aria-controls="rangePanel">
          <span class="range-toggle-label"><i class="bi bi-calendar3" aria-hidden="true"></i> Zeitraum</span>
          <span id="rangeToggleValue" class="range-toggle-value">-</span>
          <i class="bi bi-chevron-down range-toggle-chevron" aria-hidden="true"></i>
        </button>
        <div id="rangePanel" class="range-panel">
        <div class="range-seg" role="group" aria-label="Zeitraum">
          <button type="button" data-range="24h">24 Std.</button>
          <button type="button" data-range="3">3 Tage</button>
          <button type="button" data-range="7">7 Tage</button>
          <button type="button" data-range="30">30 Tage</button>
          <button type="button" data-range="90">90 Tage</button>
          <button type="button" data-range="180">6 Monate</button>
          <button type="button" data-range="365">1 Jahr</button>
          <button type="button" data-range="manual">Manuell</button>
        </div>
        <select id="quickRange" class="visually-hidden" aria-hidden="true" tabindex="-1">
          <option value="manual">Manuell</option>
          <option value="24h" <?php echo $defaultRange === '24h' ? 'selected' : ''; ?>>Letzte 24h</option>
          <option value="3" <?php echo $defaultRange === '3' ? 'selected' : ''; ?>>3 Tage</option>
          <option value="7" <?php echo $defaultRange === '7' ? 'selected' : ''; ?>>7 Tage</option>
          <option value="30" <?php echo $defaultRange === '30' ? 'selected' : ''; ?>>30 Tage</option>
          <option value="90" <?php echo $defaultRange === '90' ? 'selected' : ''; ?>>90 Tage</option>
          <option value="180" <?php echo $defaultRange === '180' ? 'selected' : ''; ?>>6 Monate</option>
          <option value="365" <?php echo $defaultRange === '365' ? 'selected' : ''; ?>>1 Jahr</option>
        </select>
        <div class="range-dates">
          <label>Von <input id="dateFrom" class="date-control" type="date"></label>
          <label>Bis <input id="dateTo" class="date-control" type="date"></label>
          <button id="applyRange" class="btn btn-primary btn-sm" type="button">Anwenden</button>
        </div>
        <span id="lastUpdated" class="range-meta">-</span>
        </div>
      </div>

      <div id="filterBar" class="filter-bar hidden" aria-live="polite"></div>
      <p id="filterTip" class="filter-tip hidden"><i class="bi bi-funnel"></i> Tipp: Ein Klick auf eine Seite, eine Quelle, ein Land oder ein Gerät filtert das ganze Dashboard danach.</p>

      <div id="demoBanner" class="alert alert-demo hidden"><i class="bi bi-info-circle"></i> Es werden Demo-Daten angezeigt, weil noch keine echten Besuche erfasst wurden. Sobald der erste Besuch da ist, verschwinden sie.</div>
<?php if (!$shareMode): ?>
      <div id="firstRunBanner" class="alert alert-demo hidden"><i class="bi bi-rocket-takeoff"></i> <span><strong>Noch keine Besuche erfasst.</strong> Sobald der Tracking-Code auf deiner Website steht, erscheinen hier die ersten Zahlen, meist schon nach wenigen Sekunden. Den Code findest du unter <a href="<?php echo quietcount_page_url('integration'); ?>">Integration</a>, für WordPress gibt es ein Plugin. Zum Ausprobieren die Website einmal normal aufrufen; Seiten, die du über Links hier im Dashboard öffnest, zählen nicht.</span></div>
<?php endif; ?>
      <div id="errorBox" class="alert alert-danger hidden"></div>
<?php if ($loggedIn): ?>
      <div id="accessWarning" class="alert alert-danger hidden" role="alert"><span><strong>Achtung: Der Datenordner ist von außen lesbar.</strong> Die Sperre über <code>.htaccess</code> greift auf diesem Server nicht (z. B. nginx oder Apache ohne <code>AllowOverride</code>). Bitte den Zugriff auf <code>analytics/data</code>, <code>analytics/backup</code> und <code>analytics/geo</code> in der Server-Konfiguration sperren. Wie das geht, steht im README unter „Server ohne .htaccess“.</span></div>
<?php endif; ?>

      <section id="overview" class="kpi-grid">
        <article class="metric-card"><span class="metric-label">Besucher</span><span id="kpiVisitors" class="metric-value">-</span><span class="metric-note">unterschiedliche Personen</span></article>
        <article class="metric-card"><span class="metric-label">Besuche</span><span id="kpiSessions" class="metric-value">-</span><span class="metric-note">Aufenthalte auf der Website</span></article>
        <article class="metric-card"><span class="metric-label">Seitenaufrufe</span><span id="kpiPageviews" class="metric-value">-</span><span class="metric-note">insgesamt geöffnete Seiten</span></article>
        <article class="metric-card is-live"><span class="metric-label"><span class="live-dot"></span>Live</span><span id="kpiLive" class="metric-value">-</span><span class="metric-note">aktive Besucher</span></article>
      </section>
      <section class="kpi-grid kpi-compact">
        <article class="metric-card"><div><span class="metric-label">Ø&nbsp;Dauer</span><span class="metric-note">aktive Zeit pro Besuch</span></div><span id="kpiDuration" class="metric-value">-</span></article>
        <article class="metric-card"><div><span class="metric-label">Bounce Rate</span><span class="metric-note">Besuche mit nur 1 Seite</span></div><span id="kpiBounce" class="metric-value">-</span></article>
        <article class="metric-card"><div><span class="metric-label">Seiten / Besuch</span><span class="metric-note">Seitenaufrufe je Besuch</span></div><span id="kpiPps" class="metric-value">-</span></article>
        <article class="metric-card"><div><span class="metric-label">Ø&nbsp;Ladezeit</span><span class="metric-note">gemessen im Browser</span></div><span id="kpiLoad" class="metric-value">-</span></article>
      </section>

      <section id="traffic" class="card">
        <div class="card-header"><h2 class="card-title" id="trafficTitle">Traffic pro Tag</h2><button type="button" id="noteAdd" class="card-action card-action-add" aria-controls="noteForm" aria-expanded="false" hidden>Notiz hinzufügen</button></div>
        <div id="trafficChart" class="chart"></div>
        <form id="noteForm" class="note-form" autocomplete="off" hidden>
          <label class="note-field note-date"><span>Tag</span><input id="noteDate" class="date-control" type="date" required></label>
          <label class="note-field note-text"><span>Notiz</span><input id="noteText" class="form-control" type="text" maxlength="120" placeholder="z. B. Newsletter verschickt" required></label>
          <span class="note-actions"><button type="submit" class="btn btn-sm btn-primary">Speichern</button><button type="button" id="noteCancel" class="btn btn-sm">Abbrechen</button></span>
          <p id="noteError" class="note-error" role="alert" hidden></p>
        </form>
        <ul id="noteList" class="note-list" hidden></ul>
      </section>

      <div class="grid grid-2">
        <section class="card card-donut">
          <div class="card-header"><h2 class="card-title">Quellen</h2><span class="card-subtitle">Herkunft der Besuche</span></div>
          <div class="donut-layout"><div id="sourceDonut" class="donut" data-unit="Besuche"></div><div id="sourceLegend" class="legend-wrap"></div></div>
        </section>
        <section class="card">
          <div class="card-header"><h2 class="card-title">Letzte Besuche</h2><button type="button" id="recentMore" class="card-action" aria-controls="recentList" aria-expanded="false" hidden>Mehr anzeigen</button></div>
          <div id="recentList"></div>
        </section>
      </div>

      <section class="card heat-card">
        <div class="card-header"><h2 class="card-title">Aktivität nach Wochentag und Uhrzeit</h2><span class="heat-legend">weniger <span class="heat-scale"></span> mehr</span></div>
        <div class="heatmap-scroll"><div id="heatmap" class="heatmap"></div></div>
      </section>

      <section id="goals" class="section">
        <h2 class="section-label">Ziele</h2>
        <article class="card"><div class="card-header"><h3 class="card-title">Ziele &amp; Conversions</h3><span class="card-subtitle">Besuche, die ein Ziel erreicht haben</span></div><div id="goalTable"></div></article>
      </section>

      <section id="audience" class="section">
        <h2 class="section-label">Publikum</h2>
        <div class="grid grid-3">
          <article class="card"><div class="card-header"><h3 class="card-title">Länder</h3><button type="button" id="countryMore" class="card-action" aria-controls="countryBars" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="countryBars"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Städte</h3><button type="button" id="cityMore" class="card-action" aria-controls="cityBars" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="cityBars"></div></article>
          <article class="card card-donut"><div class="card-header"><h3 class="card-title">Geräte</h3></div><div class="donut-layout donut-stack"><div id="deviceDonut" class="donut" data-unit="Besuche"></div><div id="deviceLegend" class="legend-wrap"></div></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Browser</h3><button type="button" id="browserMore" class="card-action" aria-controls="browserBars" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="browserBars"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Betriebssysteme</h3><button type="button" id="osMore" class="card-action" aria-controls="osBars" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="osBars"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Sprachen</h3><button type="button" id="languageMore" class="card-action" aria-controls="languageBars" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="languageBars"></div></article>
        </div>
      </section>

      <section id="content" class="section">
        <h2 class="section-label">Inhalte</h2>
        <div class="grid grid-3">
          <article class="card"><div class="card-header"><h3 class="card-title">Top-Seiten</h3><button type="button" id="pageMore" class="card-action" aria-controls="pageTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="pageTable"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Einstiegsseiten</h3><button type="button" id="entryMore" class="card-action" aria-controls="entryTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="entryTable"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Ausstiegsseiten</h3><button type="button" id="exitMore" class="card-action" aria-controls="exitTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="exitTable"></div></article>
        </div>
        <?php // Ist „Suchbegriffe erfassen“ aus, fällt die Suchkarte weg und die 404-Karte nutzt die volle Breite. ?>
        <?php $siteSearch = analytics_site_search_enabled(); ?>
        <div class="grid<?php echo $siteSearch ? ' grid-2' : ''; ?>">
          <article class="card nf-card"><div class="card-header"><h3 class="card-title">Nicht gefunden (404)</h3><button type="button" id="notFoundMore" class="card-action" aria-controls="notFoundTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="notFoundTable"></div></article>
          <?php if ($siteSearch): ?>
          <article class="card"><div class="card-header"><h3 class="card-title">Suche auf der Website</h3><button type="button" id="searchMore" class="card-action" aria-controls="searchTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="searchTable"></div></article>
          <?php endif; ?>
        </div>
      </section>

      <section id="marketing" class="section">
        <h2 class="section-label">Marketing</h2>
        <div class="grid grid-2">
          <article class="card"><div class="card-header"><h3 class="card-title">Referrer</h3><button type="button" id="referrerMore" class="card-action" aria-controls="referrerTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="referrerTable"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">UTM-Quellen</h3><button type="button" id="utmSourceMore" class="card-action" aria-controls="utmSourceTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="utmSourceTable"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">UTM-Medium</h3><button type="button" id="utmMediumMore" class="card-action" aria-controls="utmMediumTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="utmMediumTable"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Kampagnen</h3><button type="button" id="utmCampaignMore" class="card-action" aria-controls="utmCampaignTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="utmCampaignTable"></div></article>
        </div>
      </section>

      <section id="performance" class="section">
        <h2 class="section-label">Performance</h2>
        <article class="card">
          <div class="card-header"><h3 class="card-title">Ladezeit &amp; Web Vitals</h3><span class="card-subtitle">gemessen im Browser der Besucher</span></div>
          <div class="perf-grid">
            <div class="perf-item"><div class="perf-head"><span class="perf-label">Load</span><span id="perfLoadRating" class="rating"></span></div><div id="perfLoad" class="perf-value">-</div><div class="perf-hint">vollständig geladen</div></div>
            <div class="perf-item"><div class="perf-head"><span class="perf-label">FCP</span><span id="perfFcpRating" class="rating"></span></div><div id="perfFcp" class="perf-value">-</div><div class="perf-hint">erster Inhalt sichtbar</div></div>
            <div class="perf-item"><div class="perf-head"><span class="perf-label">LCP</span><span id="perfLcpRating" class="rating"></span></div><div id="perfLcp" class="perf-value">-</div><div class="perf-hint">größtes Element sichtbar</div></div>
            <div class="perf-item"><div class="perf-head"><span class="perf-label">CLS</span><span id="perfClsRating" class="rating"></span></div><div id="perfCls" class="perf-value">-</div><div class="perf-hint">Layout-Verschiebung</div></div>
            <div class="perf-item"><div class="perf-head"><span class="perf-label">INP</span><span id="perfInpRating" class="rating"></span></div><div id="perfInp" class="perf-value">-</div><div class="perf-hint">Reaktion auf Eingaben</div></div>
          </div>
          <h4 class="sub-title">Langsamste Seiten</h4>
          <div id="slowTable"></div>
        </article>
      </section>

      <section id="events" class="section">
        <h2 class="section-label">Events, Links &amp; Fehler</h2>
        <div class="kpi-grid kpi-compact kpi-three">
          <article class="metric-card"><span class="metric-label">Events</span><span id="kpiEvents" class="metric-value">-</span></article>
          <article class="metric-card"><span class="metric-label">Fehler</span><span id="kpiErrors" class="metric-value">-</span></article>
          <article class="metric-card"><span class="metric-label">Ø&nbsp;Scrolltiefe</span><span id="kpiScroll" class="metric-value">-</span></article>
        </div>
        <div class="grid grid-2">
          <article class="card"><div class="card-header"><h3 class="card-title">Events &amp; Klicks</h3><button type="button" id="eventMore" class="card-action" aria-controls="eventTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="eventTable"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Fehler</h3><button type="button" id="errorMore" class="card-action" aria-controls="errorTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="errorTable"></div></article>
        </div>
        <div class="grid grid-3">
          <article class="card"><div class="card-header"><h3 class="card-title">Ausgehende Links</h3><button type="button" id="outboundMore" class="card-action" aria-controls="outboundTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="outboundTable"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">Downloads</h3><button type="button" id="downloadMore" class="card-action" aria-controls="downloadTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="downloadTable"></div></article>
          <article class="card"><div class="card-header"><h3 class="card-title">E-Mail &amp; Telefon</h3><button type="button" id="contactMore" class="card-action" aria-controls="contactTable" aria-expanded="false" hidden>Mehr anzeigen</button></div><div id="contactTable"></div></article>
        </div>
      </section>

      <footer class="footer"><span class="footer-made">Entwickelt mit gaaaanz viel <i class="bi bi-cup-hot-fill" aria-label="Kaffee"></i> in Köln, Deutschland</span></footer>
    </main>
  </div>
  <script>
    window.ANALYTICS_CONFIG = <?php echo json_encode(['apiUrl' => 'api.php', 'exportUrl' => 'export.php', 'backupUrl' => 'backup.php', 'defaultDays' => (string) analytics_config('DASHBOARD_DEFAULT_DAYS', 7), 'projectDomain' => $projectDomain, 'share' => $shareMode ? $shareGiven : '', 'readOnly' => $shareMode, 'integrationUrl' => quietcount_page_url('integration', '#goals'), 'campaignUrl' => quietcount_page_url('integration', '#kampagnen'), 'excludeUrl' => quietcount_page_url('integration'), 'csrf' => $loggedIn ? ($_SESSION['integration_csrf'] ?? ($_SESSION['integration_csrf'] = bin2hex(random_bytes(16)))) : ''], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  </script>
  <script><?php echo $js ?: ''; ?></script>
<?php if ($loggedIn): ?>
  <script>(function(){ var p = <?php echo json_encode(analytics_access_probe(), JSON_HEX_TAG); ?>, daily = true, key = 'qc_access_ok'; if (!p || !window.fetch) return; try { if (daily && Date.now() - Number(localStorage.getItem(key) || 0) < 864e5) return; } catch (e) {} fetch(p + '?t=' + Date.now(), {cache: 'no-store', credentials: 'omit'}).then(function(r){ return r.ok ? r.text() : ''; }).then(function(t){ var open = String(t).indexOf(<?php echo json_encode(ANALYTICS_ACCESS_PROBE); ?>) === 0; try { if (open) localStorage.removeItem(key); else localStorage.setItem(key, String(Date.now())); } catch (e) {} if (open) { var w = document.getElementById('accessWarning'); if (w) w.classList.remove('hidden'); } }).catch(function(){}); })();</script>
<?php endif; ?>
<?php endif; ?>
<?php echo quietcount_tips_script(); ?>
</body>
</html>
