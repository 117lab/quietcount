<?php
/**
 * Plugin Name:       QuietCount
 * Plugin URI:        https://dev.chrishoppe.de/quietcount/
 * Description:       QuietCount Web Analytics für WordPress in einem Schritt: Das Plugin installiert QuietCount auf deinem Server, bindet den Tracking-Code auf allen Seiten ein und zeigt die Zahlen von heute. Ohne Cookies, ohne Datenbank und ohne Daten bei Dritten.
 * Version:           2.9.2
 * Requires at least: 5.0
 * Requires PHP:      7.4
 * Author:            Chris Hoppe
 * Author URI:        https://dev.chrishoppe.de/
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       quietcount
 * Update URI:        https://github.com/chrishoppe/quietcount-analytics
 */

if (!defined('ABSPATH')) {
    exit;
}

const QUIETCOUNT_WP_VERSION = '2.9.2';
// Wie „Requires at least“ und „Tested up to“ in readme.txt. Bei Updates über GitHub liest WordPress sie nicht
// selbst, ohne diese Angaben stünde dort „Nicht getestet“.
const QUIETCOUNT_WP_REQUIRES = '5.0';
const QUIETCOUNT_WP_TESTED = '7.2';
const QUIETCOUNT_WP_OPTION = 'quietcount_settings';
const QUIETCOUNT_WP_RELEASES_API = 'https://api.github.com/repos/chrishoppe/quietcount-analytics/releases/latest';

/**
 * Sucht eine QuietCount-Installation auf demselben Server.
 * Rückgabe: ['dir' => Pfad, 'url' => Adresse mit / am Ende] oder null.
 */
function quietcount_wp_detect_local($refresh = false) {
    static $cache = false;
    if ($cache !== false && !$refresh) {
        return $cache;
    }
    $cache = quietcount_wp_find_local();
    return $cache;
}

function quietcount_wp_find_local() {
    $candidates = [];
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $candidates[] = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\') . '/analytics';
    }
    $wpDir = rtrim(ABSPATH, '/\\');
    // Neben WordPress: Auch die Ordner, die das Plugin beim Installieren anlegt, wenn „analytics“ schon vergeben war.
    $names = function_exists('quietcount_wp_install_names') ? quietcount_wp_install_names() : ['analytics'];
    foreach ($names as $name) {
        $candidates[] = $wpDir . '/' . $name;
    }
    $candidates[] = dirname($wpDir) . '/analytics';
    foreach (array_unique($candidates) as $dir) {
        if (is_file($dir . '/tracker.js') && is_file($dir . '/collect.php')) {
            $home = wp_parse_url(home_url('/'));
            $origin = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
            // Liegt der Ordner im Dokumenten-Hauptverzeichnis, ist er unter seinem Pfad dort erreichbar,
            // sonst relativ zur WordPress-Adresse.
            $docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\') : '';
            $real = realpath($dir);
            if ($docRoot !== '' && $real !== false && realpath($docRoot) !== false && strpos($real, realpath($docRoot)) === 0) {
                $rel = str_replace('\\', '/', substr($real, strlen(realpath($docRoot))));
                return ['dir' => $real, 'url' => $origin . '/' . trim($rel, '/') . '/'];
            }
            return ['dir' => $real ?: $dir, 'url' => dirname($dir) === $wpDir ? trailingslashit(site_url('/' . basename($dir))) : trailingslashit(home_url('/analytics'))];
        }
    }
    return null;
}

/** Version der lokalen QuietCount-Installation (aus version.php), sonst ''. */
function quietcount_wp_local_version($dir) {
    $file = rtrim((string) $dir, '/\\') . '/version.php';
    if (!is_file($file)) {
        return '';
    }
    $src = (string) @file_get_contents($file, false, null, 0, 4096);
    return preg_match("/QUIETCOUNT_VERSION\\s*=\\s*'([0-9A-Za-z.\\-]+)'/", $src, $m) ? $m[1] : '';
}

/** Ist Do-Not-Track in der lokalen QuietCount-Installation abgeschaltet (RESPECT_DO_NOT_TRACK = false)? */
function quietcount_wp_local_dnt_off($dir) {
    $file = rtrim((string) $dir, '/\\') . '/config.php';
    if (!is_file($file)) {
        return false;
    }
    return (bool) preg_match('/^\s*const\s+RESPECT_DO_NOT_TRACK\s*=\s*false\s*;/mi', (string) @file_get_contents($file, false, null, 0, 20000));
}

/** Site-ID aus einer Domain, wie QuietCount sie im Integrations-Bereich bildet. */
function quietcount_wp_site_id_from_host($host) {
    $host = strtolower(preg_replace('/^www\./i', '', (string) $host));
    $id = trim(preg_replace('/[^a-z0-9._-]+/i', '-', $host), '-');
    return $id !== '' ? $id : 'website';
}

function quietcount_wp_defaults() {
    $local = quietcount_wp_detect_local();
    return [
        'url' => $local ? $local['url'] : '',
        'site_id' => quietcount_wp_site_id_from_host(wp_parse_url(home_url('/'), PHP_URL_HOST)),
        'skip_logged_in' => 1,
    ];
}

function quietcount_wp_settings() {
    $saved = get_option(QUIETCOUNT_WP_OPTION, []);
    $settings = array_merge(quietcount_wp_defaults(), is_array($saved) ? array_filter($saved, function ($v) { return $v !== null; }) : []);
    // Leere Adresse aus der Datenbank: Lokale Installation verwenden, falls vorhanden.
    if ($settings['url'] === '') {
        $settings['url'] = quietcount_wp_defaults()['url'];
    }
    return $settings;
}

/* ---------------------------------------------------------------------------
 * Tracking-Code auf der Website
 * ------------------------------------------------------------------------- */

add_action('wp_enqueue_scripts', function () {
    if (is_admin() || is_feed() || is_preview() || (function_exists('is_customize_preview') && is_customize_preview())) {
        return;
    }
    $s = quietcount_wp_settings();
    if ($s['url'] === '') {
        return;
    }
    if (!empty($s['skip_logged_in']) && is_user_logged_in()) {
        return;
    }
    // Versionsnummer nur übernehmen, wenn die Adresse auf die Installation auf diesem Server zeigt.
    $local = quietcount_wp_detect_local();
    $version = ($local && trailingslashit($local['url']) === trailingslashit($s['url'])) ? quietcount_wp_local_version($local['dir']) : '';
    wp_enqueue_script('quietcount', trailingslashit($s['url']) . 'tracker.js', [], $version !== '' ? $version : QUIETCOUNT_WP_VERSION, true);
});

// defer, Site-ID und Endpunkt direkt am Script-Tag. data-endpoint hält das Tracking auch dann am
// Laufen, wenn ein Optimierungs-Plugin Skripte zusammenfasst; die no-optimize-Attribute bitten
// gängige Caching-Plugins und Cloudflare Rocket Loader, das Skript unangetastet zu lassen.
add_filter('script_loader_tag', function ($tag, $handle) {
    if ($handle !== 'quietcount') {
        return $tag;
    }
    $s = quietcount_wp_settings();
    $attrs = ' defer data-site="' . esc_attr($s['site_id']) . '"'
        . ' data-endpoint="' . esc_url(trailingslashit($s['url']) . 'collect.php') . '"'
        . ' data-no-optimize="1" data-no-minify="1" data-cfasync="false"';
    // Do-Not-Track in der Installation auf diesem Server abgeschaltet: Auch dem Tracker mitteilen.
    $local = quietcount_wp_detect_local();
    if ($local && trailingslashit($local['url']) === trailingslashit($s['url']) && quietcount_wp_local_dnt_off($local['dir'])) {
        $attrs .= ' data-respect-dnt="0"';
    }
    // Fehlerseite: QuietCount listet den Aufruf unter "Nicht gefundene Seiten".
    if (function_exists('is_404') && is_404()) {
        $attrs .= ' data-not-found';
    }
    return preg_replace('/<script\b/', '<script' . $attrs, $tag, 1);
}, 10, 2);

/* ---------------------------------------------------------------------------
 * Verwaltung: Menüpunkt, Einstellungen, Status
 * ------------------------------------------------------------------------- */

add_action('admin_menu', function () {
    // Menü-Icon: Das QuietCount-"Q" als einfarbiges SVG; WordPress färbt es passend zum Admin-Farbschema ein.
    $icon = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik05LjgwIDIuMzMgQTYuOSA2LjkgMCAwIDEgMTUuNjggNi44NCBMMTMuMzMgNy43MCBBNC40IDQuNCAwIDAgMCA5LjU4IDQuODIgWiIvPjxwYXRoIGZpbGw9ImJsYWNrIiBkPSJNMTYuMDAgOC4wMCBBNi45IDYuOSAwIDEgMSA4LjYwIDIuMzMgTDguODIgNC44MiBBNC40IDQuNCAwIDEgMCAxMy41MyA4LjQ0IFoiLz48cmVjdCB4PSIxMC43MCIgeT0iMTEuNjAiIHdpZHRoPSI3LjA2IiBoZWlnaHQ9IjIuNDAiIHJ4PSIxLjIwIiB0cmFuc2Zvcm09InJvdGF0ZSgzNS4zOSAxMS45MCAxMi44MCkiIGZpbGw9ImJsYWNrIi8+PC9zdmc+';
    // Ohne Position steht QuietCount unten bei den anderen Plugins, nach „Einstellungen“.
    add_menu_page('QuietCount', 'QuietCount', 'manage_options', 'quietcount', 'quietcount_wp_render_page', $icon);
});

add_action('admin_init', function () {
    register_setting('quietcount', QUIETCOUNT_WP_OPTION, [
        'type' => 'array',
        'sanitize_callback' => 'quietcount_wp_sanitize',
        'default' => [],
    ]);
});

function quietcount_wp_sanitize($input) {
    $input = is_array($input) ? $input : [];
    $url = trim((string) ($input['url'] ?? ''));
    if ($url !== '') {
        $url = esc_url_raw($url, ['http', 'https']);
        // Wer versehentlich die Adresse von tracker.js oder des Dashboards einträgt, bekommt den Ordner.
        $url = preg_replace('#/(tracker\.js|collect\.php|dashboard(\.php)?|integration(\.php)?)(\?.*)?$#i', '/', $url);
        $url = $url !== '' ? trailingslashit($url) : '';
        if ($url === '') {
            add_settings_error(QUIETCOUNT_WP_OPTION, 'url', 'Die Adresse von QuietCount ist ungültig.');
        }
    }
    $site = preg_replace('/[^a-z0-9._-]+/i', '-', strtolower(trim((string) ($input['site_id'] ?? ''))));
    $site = trim(substr($site, 0, 80), '-');
    return [
        'url' => $url,
        'site_id' => $site !== '' ? $site : quietcount_wp_defaults()['site_id'],
        'skip_logged_in' => empty($input['skip_logged_in']) ? 0 : 1,
    ];
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=quietcount')) . '">Einstellungen</a>');
    return $links;
});

/** Prüft, ob tracker.js unter der eingestellten Adresse erreichbar ist. */
function quietcount_wp_status($s) {
    if ($s['url'] === '') {
        return ['ok' => false, 'text' => 'Keine Adresse eingetragen. Ohne Adresse wird kein Tracking-Code eingebunden.'];
    }
    $local = quietcount_wp_detect_local();
    if ($local && trailingslashit($local['url']) === trailingslashit($s['url'])) {
        $v = quietcount_wp_local_version($local['dir']);
        return ['ok' => true, 'text' => 'QuietCount auf diesem Server gefunden' . ($v !== '' ? ' (Version ' . $v . ')' : '') . '.'];
    }
    // Ergebnis 5 Minuten merken, damit die Seite nicht bei jedem Aufruf auf den Server wartet.
    $key = 'quietcount_status_' . md5($s['url']);
    $cached = get_transient($key);
    if (is_array($cached)) {
        return $cached;
    }
    $res = wp_remote_head(trailingslashit($s['url']) . 'tracker.js', ['timeout' => 4, 'redirection' => 2]);
    if (is_wp_error($res)) {
        $status = ['ok' => false, 'text' => 'tracker.js ist nicht erreichbar: ' . $res->get_error_message()];
    } else {
        $code = (int) wp_remote_retrieve_response_code($res);
        $status = $code === 200
            ? ['ok' => true, 'text' => 'tracker.js ist unter der eingestellten Adresse erreichbar.']
            : ['ok' => false, 'text' => 'tracker.js antwortet mit HTTP ' . $code . '. Bitte die Adresse prüfen.'];
    }
    set_transient($key, $status, 5 * MINUTE_IN_SECONDS);
    return $status;
}

/** Geheimer Schlüssel der lokalen Installation (SECRET_SALT aus config.php), sonst ''. */
function quietcount_wp_local_secret($dir) {
    $file = rtrim((string) $dir, '/\\') . '/config.php';
    if (!is_file($file)) {
        return '';
    }
    $src = (string) @file_get_contents($file, false, null, 0, 20000);
    return preg_match("/^\\s*const\\s+SECRET_SALT\\s*=\\s*'([A-Za-z0-9_\\-]{16,})'\\s*;/m", $src, $m) ? $m[1] : '';
}

/** Signatur für die Kurzabfrage: Zeitpunkt und Prüfsumme, wie QuietCount sie in analytics_summary_valid() erwartet. */
function quietcount_wp_summary_signature($secret, $ts) {
    return (int) $ts . '.' . hash_hmac('sha256', 'summary|' . (int) $ts, (string) $secret);
}

/** Liest die Antwort der Kurzabfrage. Rückgabe: Zahlen von heute oder null. */
function quietcount_wp_parse_summary($json) {
    $j = json_decode((string) $json, true);
    if (!is_array($j) || !isset($j['visitors'], $j['visits'], $j['pageviews'])) {
        return null;
    }
    return [
        'visitors' => max(0, (int) $j['visitors']),
        'visits' => max(0, (int) $j['visits']),
        'pageviews' => max(0, (int) $j['pageviews']),
        'last_visit' => isset($j['last_visit']) && is_numeric($j['last_visit']) ? (int) $j['last_visit'] : null,
        'now' => isset($j['now']) && is_numeric($j['now']) ? (int) $j['now'] : time(),
    ];
}

/**
 * Zahlen von heute aus der Installation auf diesem Server, zwei Minuten zwischengespeichert.
 * Die Anfrage bleibt auf dem eigenen Server. Rückgabe: Zahlen oder null (ältere Version, nicht erreichbar).
 */
function quietcount_wp_summary($local, $url) {
    $cached = get_transient('quietcount_summary');
    if (is_array($cached) && array_key_exists('data', $cached) && ($cached['url'] ?? '') === $url) {
        return $cached['data'];
    }
    $data = null;
    $secret = quietcount_wp_local_secret($local['dir']);
    if ($secret !== '') {
        $res = wp_remote_get(trailingslashit($url) . 'api.php?summary=1', [
            'timeout' => 5,
            'redirection' => 0,
            'headers' => ['X-QuietCount-Signature' => quietcount_wp_summary_signature($secret, time()), 'Accept' => 'application/json'],
        ]);
        if (!is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200) {
            $data = quietcount_wp_parse_summary(wp_remote_retrieve_body($res));
        }
    }
    set_transient('quietcount_summary', ['url' => $url, 'data' => $data], $data ? 2 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS);
    return $data;
}

function quietcount_wp_page_styles() {
    ?>
    <style>
    .qcwp { max-width: 980px; }
    .qcwp * { box-sizing: border-box; }
    .qcwp-head { display: flex; align-items: center; gap: 16px; background: #0b1f3a; border-radius: 12px; padding: 18px 22px; margin: 14px 0 16px; color: #fff; }
    .qcwp-head img { width: 44px; height: 44px; flex: none; }
    .qcwp-head-text { flex: 1 1 auto; min-width: 0; }
    .qcwp-name { font-size: 20px; font-weight: 600; line-height: 1.3; }
    .qcwp-sub { font-size: 13px; color: #b9c5d8; }
    .qcwp-version { font-size: 13px; color: #b9c5d8; white-space: nowrap; }
    .qcwp-open, .qcwp-open:focus { display: inline-block; background: #f5b941; color: #2a1c00; border-radius: 8px; padding: 9px 16px; font-size: 14px; font-weight: 600; text-decoration: none; white-space: nowrap; }
    .qcwp-open:hover { background: #ffc85a; color: #2a1c00; }
    .qcwp-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-bottom: 14px; }
    .qcwp-card { background: #fff; border: 1px solid #dcdfe4; border-radius: 12px; padding: 16px 18px; }
    .qcwp-card h2 { font-size: 16px; margin: 0 0 6px; }
    .qcwp-state { display: flex; gap: 12px; align-items: flex-start; }
    .qcwp-dot { flex: none; width: 26px; height: 26px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 15px; font-weight: 700; background: #e7f5ec; color: #17683a; }
    .qcwp-dot.is-warn { background: #fdf0d3; color: #7a5200; }
    .qcwp-dot.is-off { background: #eef0f3; color: #5b6475; }
    .qcwp-state strong { display: block; font-size: 14px; }
    .qcwp-state span { display: block; font-size: 13px; color: #5b6475; overflow-wrap: anywhere; }
    .qcwp-num { background: #f6f7f9; border-radius: 12px; padding: 14px 18px; }
    .qcwp-num span { display: block; font-size: 13px; color: #5b6475; }
    .qcwp-num b { display: block; font-size: 26px; font-weight: 600; color: #0b1f3a; line-height: 1.25; }
    .qcwp-steps { list-style: none; margin: 12px 0 4px; padding: 0; }
    .qcwp-steps li { display: flex; gap: 12px; align-items: flex-start; margin: 0 0 12px; font-size: 14px; }
    .qcwp-steps li > i { flex: none; width: 24px; height: 24px; border-radius: 50%; background: #e8eef7; color: #0b1f3a; font-style: normal; font-size: 12px; font-weight: 600; display: flex; align-items: center; justify-content: center; }
    .qcwp-steps label { display: block; margin-bottom: 6px; }
    .qcwp-install, .qcwp-install:focus { background: #0b1f3a; border-color: #0b1f3a; color: #fff; border-radius: 8px; padding: 6px 18px; font-size: 14px; min-height: 40px; cursor: pointer; }
    .qcwp-install:hover { background: #14305a; border-color: #14305a; color: #fff; }
    .qcwp-row { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding: 12px 0; border-top: 1px solid #eceef1; }
    .qcwp-row:first-of-type { border-top: 0; }
    .qcwp-row .description { margin: 2px 0 0; }
    .qcwp details { border-top: 1px solid #eceef1; padding-top: 12px; }
    .qcwp details.qcwp-manual { border-top: 0; padding-top: 0; }
    .qcwp summary { cursor: pointer; font-size: 14px; color: #0b1f3a; }
    .qcwp-field { margin: 14px 0 0; }
    .qcwp-field label { display: block; font-weight: 600; margin-bottom: 4px; }
    .qcwp-muted { color: #5b6475; font-size: 13px; }
    @media (max-width: 600px) { .qcwp-head { flex-wrap: wrap; } .qcwp-version { display: none; } }
    </style>
    <?php
}

function quietcount_wp_state_card($kind, $title, $text) {
    $mark = $kind === 'ok' ? '✓' : ($kind === 'warn' ? '!' : '–');
    echo '<div class="qcwp-card"><div class="qcwp-state"><i class="qcwp-dot' . ($kind === 'ok' ? '' : ($kind === 'warn' ? ' is-warn' : ' is-off')) . '" aria-hidden="true">' . $mark . '</i>'
        . '<div><strong>' . esc_html($title) . '</strong><span>' . esc_html($text) . '</span></div></div></div>';
}

function quietcount_wp_settings_fields($s, $local) {
    $name = esc_attr(QUIETCOUNT_WP_OPTION);
    ?>
    <div class="qcwp-field">
        <label for="quietcount_url">Adresse von QuietCount</label>
        <input type="url" class="regular-text code" id="quietcount_url" name="<?php echo $name; ?>[url]" value="<?php echo esc_attr($s['url']); ?>" placeholder="https://deine-domain.de/analytics/">
        <p class="description">
            Der Ordner, in dem QuietCount installiert ist.
            <?php echo $local ? 'Auf diesem Server gefunden: <code>' . esc_html($local['url']) . '</code>.' : 'Liegt QuietCount auf einem anderen Server oder in einem anderen Ordner, hier die Adresse eintragen.'; ?>
        </p>
    </div>
    <div class="qcwp-field">
        <label for="quietcount_site">Site-ID</label>
        <input type="text" class="regular-text code" id="quietcount_site" name="<?php echo $name; ?>[site_id]" value="<?php echo esc_attr($s['site_id']); ?>">
        <p class="description">Kennung dieser Website in QuietCount, standardmäßig die Domain.</p>
    </div>
    <?php
}

function quietcount_wp_render_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $s = quietcount_wp_settings();
    $local = quietcount_wp_detect_local();
    $isLocal = $local && $s['url'] !== '' && trailingslashit($local['url']) === trailingslashit($s['url']);
    $setup = !$local && $s['url'] === '';
    $dashboard = $s['url'] !== '' ? trailingslashit($s['url']) . 'dashboard.php' : '';
    $noticeKey = 'quietcount_notice_' . get_current_user_id();
    $notice = get_transient($noticeKey);
    if ($notice !== false) {
        delete_transient($noticeKey);
    }
    $name = esc_attr(QUIETCOUNT_WP_OPTION);
    quietcount_wp_page_styles();
    ?>
    <div class="wrap qcwp">
        <h1 class="screen-reader-text">QuietCount</h1>
        <?php settings_errors(); ?>
        <?php if (is_array($notice)): ?>
            <div class="notice <?php echo !empty($notice['ok']) ? 'notice-success' : 'notice-error'; ?> inline"><p><?php echo esc_html((string) ($notice['text'] ?? '')); ?></p></div>
        <?php endif; ?>

        <div class="qcwp-head">
            <img src="<?php echo esc_url(plugins_url('icon.svg', __FILE__)); ?>" alt="">
            <div class="qcwp-head-text">
                <div class="qcwp-name">QuietCount</div>
                <div class="qcwp-sub">Web Analytics. Einfach. Lokal.</div>
            </div>
            <?php if ($dashboard !== ''): ?>
                <a class="qcwp-open" href="<?php echo esc_url($dashboard); ?>" target="_blank" rel="noopener">Dashboard öffnen</a>
            <?php else: ?>
                <span class="qcwp-version">Version <?php echo esc_html(QUIETCOUNT_WP_VERSION); ?></span>
            <?php endif; ?>
        </div>

        <?php if ($setup): $check = quietcount_wp_install_check(); $host = quietcount_wp_project_domain(); ?>
            <div class="qcwp-card">
                <h2>In einem Schritt einrichten</h2>
                <p class="qcwp-muted">QuietCount wird auf diesem Server installiert: Ohne Cookies, ohne Datenbank und ohne Daten bei Dritten. Das Paket kommt von GitHub und wird vor dem Entpacken geprüft.</p>
                <?php if (!$check['ok']): ?>
                    <div class="notice notice-warning inline"><p><?php echo esc_html($check['error']); ?> QuietCount lässt sich dann von Hand installieren: <a href="https://github.com/chrishoppe/quietcount-analytics#installation" target="_blank" rel="noopener">Anleitung auf GitHub</a>.</p></div>
                <?php else: ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="quietcount_install">
                        <?php wp_nonce_field('quietcount_install'); ?>
                        <ol class="qcwp-steps">
                            <li><i>1</i><span>Website: <strong><?php echo esc_html($host); ?></strong> · Zeitzone: <?php echo esc_html(quietcount_wp_timezone()); ?> <span class="qcwp-muted">(aus WordPress übernommen)</span></span></li>
                            <li><i>2</i><span>
                                <label for="quietcount_password">Passwort für das Dashboard</label>
                                <input type="password" class="regular-text" id="quietcount_password" name="quietcount_password" minlength="8" required autocomplete="new-password" placeholder="mind. 8 Zeichen">
                                <span class="description" style="display:block">Eigenes Passwort, unabhängig vom WordPress-Login. WordPress speichert es nicht.</span>
                            </span></li>
                            <li><i>3</i><span>Ordner: <code>/<?php echo esc_html($check['name']); ?></code> neben WordPress</span></li>
                        </ol>
                        <button type="submit" class="button qcwp-install">QuietCount installieren</button>
                    </form>
                <?php endif; ?>
            </div>
            <div class="qcwp-card" style="margin-top:14px">
                <details class="qcwp-manual">
                    <summary>Schon installiert? Adresse von Hand eintragen</summary>
                    <form method="post" action="options.php">
                        <?php settings_fields('quietcount'); ?>
                        <input type="hidden" name="<?php echo $name; ?>[skip_logged_in]" value="<?php echo !empty($s['skip_logged_in']) ? '1' : ''; ?>">
                        <?php quietcount_wp_settings_fields($s, $local); ?>
                        <?php submit_button('Adresse speichern'); ?>
                    </form>
                </details>
            </div>
        <?php else:
            $status = quietcount_wp_status($s);
            $summary = $isLocal ? quietcount_wp_summary($local, $s['url']) : null;
            $version = $isLocal ? quietcount_wp_local_version($local['dir']) : '';
            $release = $isLocal ? get_site_transient('quietcount_wp_release') : null;
            $latest = is_array($release) && !empty($release['release']['version']) ? (string) $release['release']['version'] : '';
            ?>
            <div class="qcwp-grid">
                <?php
                if ($s['url'] === '') {
                    quietcount_wp_state_card('warn', 'Keine Adresse eingetragen', 'Unter „Erweitert“ die Adresse von QuietCount eintragen.');
                } elseif ($isLocal) {
                    $newer = $version !== '' && $latest !== '' && version_compare($latest, $version, '>');
                    quietcount_wp_state_card($newer ? 'warn' : 'ok', 'Installiert', $version === '' ? 'auf diesem Server' : ($newer ? 'Version ' . $version . ', Update auf ' . $latest . ' im Dashboard' : 'Version ' . $version));
                } else {
                    quietcount_wp_state_card($status['ok'] ? 'ok' : 'warn', $status['ok'] ? 'Verbunden' : 'Nicht erreichbar', $status['ok'] ? (string) wp_parse_url($s['url'], PHP_URL_HOST) : $status['text']);
                }
                quietcount_wp_state_card($s['url'] !== '' ? 'ok' : 'off', $s['url'] !== '' ? 'Tracking-Code eingebunden' : 'Kein Tracking-Code', $s['url'] === '' ? 'Ohne Adresse wird nichts gezählt.' : (!empty($s['skip_logged_in']) ? 'auf allen Seiten, ohne eingeloggte Benutzer' : 'auf allen Seiten'));
                if ($summary) {
                    $last = $summary['last_visit'] ? 'Letzter Besuch vor ' . human_time_diff($summary['last_visit'], max($summary['now'], $summary['last_visit'])) : 'Heute noch kein Besuch';
                    quietcount_wp_state_card($summary['last_visit'] ? 'ok' : 'off', $summary['last_visit'] ? 'Zählung aktiv' : 'Wartet auf Besuche', $last);
                } else {
                    quietcount_wp_state_card('off', 'Zahlen im Dashboard', $isLocal ? 'Die Kurzübersicht braucht QuietCount ab 2.4.0.' : 'Die Kurzübersicht gibt es nur auf demselben Server.');
                }
                ?>
            </div>
            <?php if ($summary): ?>
                <div class="qcwp-grid">
                    <div class="qcwp-num"><span>Besucher heute</span><b><?php echo esc_html(number_format_i18n($summary['visitors'])); ?></b></div>
                    <div class="qcwp-num"><span>Besuche heute</span><b><?php echo esc_html(number_format_i18n($summary['visits'])); ?></b></div>
                    <div class="qcwp-num"><span>Seitenaufrufe heute</span><b><?php echo esc_html(number_format_i18n($summary['pageviews'])); ?></b></div>
                </div>
            <?php endif; ?>

            <div class="qcwp-card">
                <h2>Einstellungen</h2>
                <form method="post" action="options.php">
                    <?php settings_fields('quietcount'); ?>
                    <div class="qcwp-row">
                        <label for="quietcount_skip">Eingeloggte Benutzer nicht zählen
                            <p class="description">Empfohlen, damit Besuche von Admins und Redakteuren die Statistik nicht verfälschen.</p>
                        </label>
                        <input type="checkbox" id="quietcount_skip" name="<?php echo $name; ?>[skip_logged_in]" value="1" <?php checked(!empty($s['skip_logged_in'])); ?>>
                    </div>
                    <details>
                        <summary>Erweitert: Adresse und Site-ID</summary>
                        <?php quietcount_wp_settings_fields($s, $local); ?>
                    </details>
                    <?php submit_button('Einstellungen speichern'); ?>
                </form>
                <p class="qcwp-muted">Das Dashboard hat ein eigenes Passwort, unabhängig vom WordPress-Login. Plugin-Version <?php echo esc_html(QUIETCOUNT_WP_VERSION); ?>.</p>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/* ---------------------------------------------------------------------------
 * QuietCount aus dem Plugin installieren
 * Lädt das aktuelle Release von GitHub, prüft es gegen die Prüfsumme des Releases, entpackt den
 * Ordner analytics neben WordPress und schreibt die Konfiguration. Nur für Administratoren.
 * ------------------------------------------------------------------------- */

/** Ordnernamen, unter denen das Plugin QuietCount anlegt und wiederfindet. */
function quietcount_wp_install_names() {
    return ['analytics', 'quietcount', 'statistik'];
}

/** Domain dieser Website, wie QuietCount sie als PROJECT_DOMAIN erwartet. */
function quietcount_wp_project_domain() {
    $home = wp_parse_url(home_url('/'));
    return strtolower((string) ($home['host'] ?? '')) . (isset($home['port']) ? ':' . (int) $home['port'] : '');
}

/** Zeitzone aus den WordPress-Einstellungen; ohne benannte Zeitzone (nur UTC-Abstand) UTC. */
function quietcount_wp_timezone() {
    $tz = function_exists('wp_timezone_string') ? (string) wp_timezone_string() : (string) get_option('timezone_string');
    return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC';
}

/** Kann hier installiert werden, und wohin? Rückgabe: ['ok' => true, 'dir', 'name'] oder ['ok' => false, 'error']. */
function quietcount_wp_install_check($base = null) {
    $base = rtrim($base === null ? ABSPATH : (string) $base, '/\\');
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Auf diesem Server fehlt die PHP-Erweiterung zum Entpacken von ZIP-Dateien.'];
    }
    if (!is_dir($base) || !is_writable($base)) {
        return ['ok' => false, 'error' => 'WordPress darf in seinem Hauptordner keine Ordner anlegen.'];
    }
    foreach (quietcount_wp_install_names() as $name) {
        if (!file_exists($base . '/' . $name)) {
            return ['ok' => true, 'dir' => $base . '/' . $name, 'name' => $name];
        }
    }
    return ['ok' => false, 'error' => 'Die Ordner ' . implode(', ', quietcount_wp_install_names()) . ' gibt es neben WordPress schon.'];
}

function quietcount_wp_php_string($value) {
    return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], (string) $value) . "'";
}

/**
 * Macht aus der mitgelieferten config.example.php die fertige config.php: Jede genannte Konstante
 * bekommt ihren neuen Wert (als PHP-Ausdruck). Fehlt eine in der Vorlage, gibt es null zurück.
 */
function quietcount_wp_build_config($example, $values) {
    $out = (string) $example;
    foreach ($values as $name => $literal) {
        $count = 0;
        $out = preg_replace_callback('/^const\s+' . preg_quote($name, '/') . '\s*=[^\n]*$/m', function () use ($name, $literal) {
            return 'const ' . $name . ' = ' . $literal . ';';
        }, $out, 1, $count);
        if ($count !== 1 || $out === null) {
            return null;
        }
    }
    return $out;
}

/** Löscht einen vom Plugin angelegten Zwischenordner (.quietcount-…) samt Inhalt, sonst nichts. */
function quietcount_wp_remove_tmp($dir) {
    if (strpos(basename((string) $dir), '.quietcount-') !== 0 || !is_dir($dir) || is_link($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

/** Entpackt den Ordner analytics aus dem Release-ZIP nach $tmp. Rückgabe: '' oder eine Fehlermeldung. */
function quietcount_wp_extract_app($zipFile, $tmp) {
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        return 'Das heruntergeladene Paket lässt sich nicht öffnen.';
    }
    $error = '';
    for ($i = 0; $i < $zip->numFiles && $error === ''; $i++) {
        $entry = (string) $zip->getNameIndex($i);
        if (strpos($entry, 'analytics/') !== 0 || $entry === 'analytics/') {
            continue;
        }
        $rel = substr($entry, strlen('analytics/'));
        // Nur Pfade innerhalb des Ordners: Kein „..“, kein Rückstrich, kein Nullbyte.
        if (in_array('..', explode('/', $rel), true) || strpos($rel, '\\') !== false || strpos($rel, "\0") !== false || $rel[0] === '/') {
            $error = 'Das Paket enthält unerwartete Pfade.';
            break;
        }
        $dest = $tmp . '/' . $rel;
        if (substr($rel, -1) === '/') {
            if (!is_dir($dest) && !@mkdir($dest, 0755, true)) {
                $error = 'Ein Ordner konnte nicht angelegt werden.';
            }
            continue;
        }
        if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) {
            $error = 'Ein Ordner konnte nicht angelegt werden.';
            break;
        }
        $in = $zip->getStream($entry);
        $out = $in ? @fopen($dest, 'wb') : false;
        if (!$in || !$out || stream_copy_to_stream($in, $out) === false) {
            $error = 'Eine Datei konnte nicht geschrieben werden.';
        }
        if ($in) {
            fclose($in);
        }
        if ($out) {
            fclose($out);
        }
    }
    $zip->close();
    if ($error !== '') {
        return $error;
    }
    foreach (['lib.php', 'tracker.js', 'collect.php', 'dashboard.php', 'version.php', 'config.example.php'] as $file) {
        if (!is_file($tmp . '/' . $file)) {
            return 'Das Paket ist unvollständig.';
        }
    }
    return '';
}

/**
 * Richtet ein entpacktes QuietCount ein: config.php schreiben, setup.php entfernen.
 * Rückgabe: '' oder eine Fehlermeldung.
 */
function quietcount_wp_configure_app($dir, $password, $domain, $timezone) {
    $example = @file_get_contents($dir . '/config.example.php');
    $config = $example === false ? null : quietcount_wp_build_config($example, [
        'SETUP_COMPLETED' => 'true',
        'DASHBOARD_PASSWORD' => "''",
        'DASHBOARD_PASSWORD_HASH' => quietcount_wp_php_string(password_hash((string) $password, PASSWORD_DEFAULT)),
        'SECRET_SALT' => quietcount_wp_php_string(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=')),
        'DASHBOARD_TIMEZONE' => quietcount_wp_php_string($timezone),
        'PROJECT_DOMAIN' => quietcount_wp_php_string($domain),
    ]);
    if ($config === null) {
        return 'Die Konfiguration passt nicht zu dieser Plugin-Version.';
    }
    if (@file_put_contents($dir . '/config.php', $config, LOCK_EX) === false) {
        return 'Die Konfiguration konnte nicht gespeichert werden.';
    }
    // Die Einrichtung ist erledigt; setup.php wird nicht mehr gebraucht.
    @unlink($dir . '/setup.php');
    return '';
}

/**
 * Entpackt ein geprüftes Release-ZIP und richtet es in $check['dir'] ein.
 * Rückgabe: '' oder eine Fehlermeldung; bei einem Fehler bleibt nichts zurück.
 */
function quietcount_wp_install_from_zip($zipFile, $check, $password, $domain, $timezone) {
    $tmp = dirname($check['dir']) . '/.quietcount-' . bin2hex(random_bytes(6));
    if (!@mkdir($tmp, 0755)) {
        return 'Der Ordner für QuietCount konnte nicht angelegt werden.';
    }
    $error = quietcount_wp_extract_app($zipFile, $tmp);
    if ($error === '') {
        $error = quietcount_wp_configure_app($tmp, $password, $domain, $timezone);
    }
    if ($error === '' && (file_exists($check['dir']) || !@rename($tmp, $check['dir']))) {
        $error = 'Der Ordner ' . $check['name'] . ' konnte nicht angelegt werden.';
    }
    if ($error !== '') {
        quietcount_wp_remove_tmp($tmp);
    }
    return $error;
}

/** Lädt das neueste QuietCount von GitHub und installiert es. Rückgabe: ['ok' => bool, 'text' => Meldung]. */
function quietcount_wp_install($password) {
    $password = (string) $password;
    if (strlen($password) < 8) {
        return ['ok' => false, 'text' => 'Das Passwort braucht mindestens 8 Zeichen.'];
    }
    if (quietcount_wp_find_local()) {
        return ['ok' => false, 'text' => 'QuietCount ist auf diesem Server schon installiert.'];
    }
    $check = quietcount_wp_install_check();
    if (!$check['ok']) {
        return ['ok' => false, 'text' => $check['error']];
    }
    $url = defined('QUIETCOUNT_WP_RELEASES_URL') ? (string) QUIETCOUNT_WP_RELEASES_URL : QUIETCOUNT_WP_RELEASES_API;
    $res = wp_remote_get($url, [
        'timeout' => 15,
        'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'QuietCount-WordPress/' . QUIETCOUNT_WP_VERSION],
    ]);
    $release = (!is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200)
        ? quietcount_wp_parse_release(wp_remote_retrieve_body($res), 'QuietCount-%s.zip') : null;
    if (!$release) {
        return ['ok' => false, 'text' => 'GitHub ist gerade nicht erreichbar. Bitte später noch einmal versuchen.'];
    }
    if ($release['sha256'] === '') {
        return ['ok' => false, 'text' => 'Zum Release gibt es keine Prüfsumme. Die Installation wurde abgebrochen.'];
    }
    if (!function_exists('download_url')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $file = download_url($release['package'], 300);
    if (is_wp_error($file)) {
        return ['ok' => false, 'text' => 'Der Download ist fehlgeschlagen: ' . $file->get_error_message()];
    }
    if (!hash_equals($release['sha256'], (string) hash_file('sha256', $file))) {
        @unlink($file);
        return ['ok' => false, 'text' => 'Das heruntergeladene Paket stimmt nicht mit der Prüfsumme des Releases überein. Die Installation wurde abgebrochen.'];
    }
    $error = quietcount_wp_install_from_zip($file, $check, $password, quietcount_wp_project_domain(), quietcount_wp_timezone());
    @unlink($file);
    if ($error !== '') {
        return ['ok' => false, 'text' => $error];
    }
    // Bisherige Einstellungen behalten (Site-ID, eingeloggte Benutzer), nur die Adresse kommt dazu.
    $saved = quietcount_wp_settings();
    $saved['url'] = trailingslashit(site_url('/' . $check['name']));
    update_option(QUIETCOUNT_WP_OPTION, $saved);
    delete_transient('quietcount_summary');
    quietcount_wp_detect_local(true);
    return ['ok' => true, 'text' => 'QuietCount ' . $release['version'] . ' ist installiert und zählt ab jetzt. Das Dashboard öffnest du mit dem eben vergebenen Passwort.'];
}

add_action('admin_post_quietcount_install', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Dafür fehlt die Berechtigung.', '', ['response' => 403]);
    }
    check_admin_referer('quietcount_install');
    // Das Passwort unverändert übernehmen (WordPress versieht Formularwerte mit Rückstrichen).
    $password = isset($_POST['quietcount_password']) ? (string) wp_unslash($_POST['quietcount_password']) : '';
    set_transient('quietcount_notice_' . get_current_user_id(), quietcount_wp_install($password), 5 * MINUTE_IN_SECONDS);
    wp_safe_redirect(admin_url('admin.php?page=quietcount'));
    exit;
});

/* ---------------------------------------------------------------------------
 * Updates über WordPress
 * Das Plugin fragt bei GitHub nach dem neuesten QuietCount-Release. Gibt es dort ein
 * neueres Plugin-ZIP, zeigt WordPress das Update wie bei jedem anderen Plugin an.
 * Der Server schickt dabei nur die Anfrage an GitHub, keine Besucherdaten.
 * ------------------------------------------------------------------------- */

/** Liest das Release aus der GitHub-Antwort ($zipName: Dateiname des gesuchten ZIPs, %s = Version). Rückgabe: Version, Seite, ZIP, Prüfsumme, Notizen, Datum, oder null. */
function quietcount_wp_parse_release($json, $zipName = 'QuietCount-WordPress-%s.zip') {
    $j = json_decode((string) $json, true);
    if (!is_array($j) || !empty($j['draft']) || !empty($j['prerelease'])) {
        return null;
    }
    $version = ltrim((string) ($j['tag_name'] ?? ''), 'vV');
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        return null;
    }
    $testing = defined('QUIETCOUNT_WP_RELEASES_URL');
    foreach ((array) ($j['assets'] ?? []) as $asset) {
        $name = (string) ($asset['name'] ?? '');
        $url = (string) ($asset['browser_download_url'] ?? '');
        if ($name === sprintf($zipName, $version) && (strpos($url, 'https://github.com/') === 0 || ($testing && preg_match('#^https?://#', $url)))) {
            $page = (string) ($j['html_url'] ?? '');
            return [
                'version' => $version,
                'page' => strpos($page, 'https://github.com/') === 0 ? $page : 'https://github.com/chrishoppe/quietcount-analytics/releases',
                'package' => $url,
                'sha256' => preg_match('/^sha256:([a-f0-9]{64})$/', (string) ($asset['digest'] ?? ''), $m) ? $m[1] : '',
                'notes' => substr((string) ($j['body'] ?? ''), 0, 20000),
                'date' => (string) ($j['published_at'] ?? ''),
            ];
        }
    }
    return null;
}

/** Neuestes Release, 12 Stunden zwischengespeichert (nach einem Fehler 1 Stunde). */
function quietcount_wp_latest_release($force = false) {
    $cached = get_site_transient('quietcount_wp_release');
    if (!$force && is_array($cached) && array_key_exists('release', $cached)) {
        return $cached['release'];
    }
    $url = defined('QUIETCOUNT_WP_RELEASES_URL') ? (string) QUIETCOUNT_WP_RELEASES_URL : QUIETCOUNT_WP_RELEASES_API;
    $res = wp_remote_get($url, [
        'timeout' => 10,
        'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'QuietCount-WordPress/' . QUIETCOUNT_WP_VERSION],
    ]);
    $release = null;
    if (!is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200) {
        $release = quietcount_wp_parse_release(wp_remote_retrieve_body($res));
    }
    set_site_transient('quietcount_wp_release', ['release' => $release], $release ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
    return $release;
}

// Liefert WordPress die Update-Daten (ab WordPress 5.8 über den Eintrag „Update URI“ im Plugin-Kopf).
add_filter('update_plugins_github.com', function ($update, $plugin_data, $plugin_file) {
    if ($plugin_file !== plugin_basename(__FILE__)) {
        return $update;
    }
    // „Erneut prüfen“ unter Dashboard → Aktualisierungen fragt sofort bei GitHub an.
    $force = is_admin() && !empty($_GET['force-check']);
    $release = quietcount_wp_latest_release($force);
    if (!$release) {
        return $update;
    }
    return [
        'id' => 'https://github.com/chrishoppe/quietcount-analytics',
        'slug' => 'quietcount',
        'version' => $release['version'],
        'url' => $release['page'],
        'package' => $release['package'],
        'requires' => QUIETCOUNT_WP_REQUIRES,
        'tested' => QUIETCOUNT_WP_TESTED,
        'requires_php' => '7.4',
        'icons' => ['svg' => plugins_url('icon.svg', __FILE__), '1x' => plugins_url('icon.svg', __FILE__)],
    ];
}, 10, 3);

// Prüfsumme: Das ZIP wird nur installiert, wenn es genau dem Release auf GitHub entspricht.
add_filter('upgrader_pre_download', function ($reply, $package) {
    $release = quietcount_wp_latest_release();
    if ($reply !== false || !$release || $package !== $release['package'] || $release['sha256'] === '') {
        return $reply;
    }
    if (!function_exists('download_url')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $file = download_url($package, 300);
    if (is_wp_error($file)) {
        return $file;
    }
    if (!hash_equals($release['sha256'], (string) hash_file('sha256', $file))) {
        @unlink($file);
        return new WP_Error('quietcount_checksum', 'Das heruntergeladene QuietCount-Plugin stimmt nicht mit der Prüfsumme des Releases überein. Das Update wurde abgebrochen.');
    }
    return $file;
}, 10, 2);

// Fenster „Details ansehen“ mit dem Changelog des Releases.
add_filter('plugins_api', function ($result, $action, $args) {
    if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'quietcount') {
        return $result;
    }
    $release = quietcount_wp_latest_release();
    if (!$release) {
        return $result;
    }
    return (object) [
        'name' => 'QuietCount',
        'slug' => 'quietcount',
        'version' => $release['version'],
        'author' => '<a href="https://dev.chrishoppe.de/">Chris Hoppe</a>',
        'homepage' => 'https://dev.chrishoppe.de/quietcount/',
        'requires' => QUIETCOUNT_WP_REQUIRES,
        'tested' => QUIETCOUNT_WP_TESTED,
        'requires_php' => '7.4',
        'last_updated' => $release['date'],
        'download_link' => $release['package'],
        'sections' => [
            'changelog' => '<h4>' . esc_html($release['version']) . '</h4>' . quietcount_wp_notes_html($release['notes'])
                . '<p><a href="' . esc_url($release['page']) . '" target="_blank" rel="noopener">Release auf GitHub ansehen</a></p>',
        ],
    ];
}, 10, 3);

/** Wandelt die Release-Notizen (Markdown-Liste) in einfaches HTML. */
function quietcount_wp_notes_html($md) {
    $html = '';
    $inList = false;
    foreach (preg_split('/\r?\n/', (string) $md) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $isItem = strpos($line, '- ') === 0 || strpos($line, '* ') === 0;
        $text = esc_html($isItem ? substr($line, 2) : $line);
        $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
        $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text);
        if ($isItem && !$inList) {
            $html .= '<ul>';
            $inList = true;
        } elseif (!$isItem && $inList) {
            $html .= '</ul>';
            $inList = false;
        }
        $html .= $isItem ? '<li>' . $text . '</li>' : '<p>' . $text . '</p>';
    }
    return $html . ($inList ? '</ul>' : '');
}
