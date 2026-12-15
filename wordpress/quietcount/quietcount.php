<?php
/**
 * Plugin Name:       QuietCount
 * Plugin URI:        https://dev.chrishoppe.de/quietcount/
 * Description:       Bindet QuietCount Web Analytics unkompliziert in deine WordPress-Installation ein: Tracking-Code auf allen Seiten, Einstellungen und Link zum Dashboard. QuietCount selbst wird separat im Ordner /analytics installiert.
 * Version:           2.3.0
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

const QUIETCOUNT_WP_VERSION = '2.3.0';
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
function quietcount_wp_detect_local() {
    static $cache = false;
    if ($cache !== false) {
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
    $candidates[] = rtrim(ABSPATH, '/\\') . '/analytics';
    $candidates[] = dirname(rtrim(ABSPATH, '/\\')) . '/analytics';
    foreach (array_unique($candidates) as $dir) {
        if (is_file($dir . '/tracker.js') && is_file($dir . '/collect.php')) {
            $home = wp_parse_url(home_url('/'));
            $origin = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
            // Liegt der Ordner im Dokumenten-Hauptverzeichnis, ist er unter /analytics/ erreichbar,
            // sonst relativ zur WordPress-Adresse.
            $docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\') : '';
            $real = realpath($dir);
            if ($docRoot !== '' && $real !== false && realpath($docRoot) !== false && strpos($real, realpath($docRoot)) === 0) {
                $rel = str_replace('\\', '/', substr($real, strlen(realpath($docRoot))));
                return ['dir' => $real, 'url' => $origin . '/' . trim($rel, '/') . '/'];
            }
            return ['dir' => $real ?: $dir, 'url' => trailingslashit(home_url('/analytics'))];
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

function quietcount_wp_render_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $s = quietcount_wp_settings();
    $status = quietcount_wp_status($s);
    $local = quietcount_wp_detect_local();
    $dashboard = $s['url'] !== '' ? trailingslashit($s['url']) . 'dashboard.php' : '';
    ?>
    <div class="wrap">
        <h1>QuietCount</h1>
        <p>Web Analytics. Einfach. Lokal. – ohne Cookies, ohne Datenbank und ohne Daten bei Dritten.</p>
        <?php settings_errors(); ?>

        <div class="notice <?php echo $status['ok'] ? 'notice-success' : 'notice-warning'; ?> inline"><p><?php echo esc_html($status['text']); ?></p></div>

        <?php if ($dashboard !== ''): ?>
            <p><a class="button button-primary button-hero" href="<?php echo esc_url($dashboard); ?>" target="_blank" rel="noopener">Dashboard öffnen</a></p>
            <p class="description">Das Dashboard hat ein eigenes Passwort, unabhängig vom WordPress-Login.</p>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields('quietcount'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="quietcount_url">Adresse von QuietCount</label></th>
                    <td>
                        <input type="url" class="regular-text code" id="quietcount_url" name="<?php echo esc_attr(QUIETCOUNT_WP_OPTION); ?>[url]" value="<?php echo esc_attr($s['url']); ?>" placeholder="https://deine-domain.de/analytics/">
                        <p class="description">
                            Der Ordner, in dem QuietCount installiert ist.
                            <?php echo $local ? 'Auf diesem Server gefunden: <code>' . esc_html($local['url']) . '</code>.' : 'Auf diesem Server wurde kein Ordner <code>analytics</code> gefunden. Liegt QuietCount woanders, hier die Adresse eintragen.'; ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="quietcount_site">Site-ID</label></th>
                    <td>
                        <input type="text" class="regular-text code" id="quietcount_site" name="<?php echo esc_attr(QUIETCOUNT_WP_OPTION); ?>[site_id]" value="<?php echo esc_attr($s['site_id']); ?>">
                        <p class="description">Kennung dieser Website in QuietCount, standardmäßig die Domain.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Eigene Besuche</th>
                    <td>
                        <label><input type="checkbox" name="<?php echo esc_attr(QUIETCOUNT_WP_OPTION); ?>[skip_logged_in]" value="1" <?php checked(!empty($s['skip_logged_in'])); ?>> Eingeloggte Benutzer nicht zählen</label>
                        <p class="description">Empfohlen, damit Besuche von Admins und Redakteuren die Statistik nicht verfälschen.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button('Einstellungen speichern'); ?>
        </form>
    </div>
    <?php
}

/* ---------------------------------------------------------------------------
 * Updates über WordPress
 * Das Plugin fragt bei GitHub nach dem neuesten QuietCount-Release. Gibt es dort ein
 * neueres Plugin-ZIP, zeigt WordPress das Update wie bei jedem anderen Plugin an.
 * Der Server schickt dabei nur die Anfrage an GitHub, keine Besucherdaten.
 * ------------------------------------------------------------------------- */

/** Liest das Release aus der GitHub-Antwort. Rückgabe: Version, Seite, ZIP, Prüfsumme, Notizen, Datum, oder null. */
function quietcount_wp_parse_release($json) {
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
        if ($name === 'QuietCount-WordPress-' . $version . '.zip' && (strpos($url, 'https://github.com/') === 0 || ($testing && preg_match('#^https?://#', $url)))) {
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
