<?php
// Adressen der Seiten (Dashboard, Integration, Hilfe, Setup).
// Ist mod_rewrite aktiv, setzt die .htaccess QUIETCOUNT_CLEAN_URLS und die Seiten
// sind ohne Endung erreichbar (z. B. /analytics/dashboard). Sonst bleibt es bei .php.

// Externe Adressen: die Projektseite von QuietCount und die Seite des Autors (Credits).
const QUIETCOUNT_PROJECT_URL = 'https://dev.chrishoppe.de/quietcount/';
const QUIETCOUNT_AUTHOR = 'Chris Hoppe';
const QUIETCOUNT_AUTHOR_URL = 'https://dev.chrishoppe.de/';

function quietcount_clean_urls() {
    foreach (['QUIETCOUNT_CLEAN_URLS', 'REDIRECT_QUIETCOUNT_CLEAN_URLS', 'REDIRECT_REDIRECT_QUIETCOUNT_CLEAN_URLS'] as $key) {
        if (!empty($_SERVER[$key]) || getenv($key)) {
            return true;
        }
    }
    return false;
}

function quietcount_page_url($page, $suffix = '') {
    return $page . (quietcount_clean_urls() ? '' : '.php') . $suffix;
}

// Adressen mit angehängtem Rest wie /analytics/dashboard/setup oder /analytics/setup/ liefern sonst
// die Seite ohne Styling aus (die relativen Pfade zu CSS und Skripten zeigen in einen Unterordner).
// Solche Aufrufe gehen per Weiterleitung auf die Seite selbst, z. B. /analytics/dashboard.
// Maßgeblich ist die aufgerufene Adresse, nicht PATH_INFO (das setzen manche Server auch ohne Rest).
function quietcount_redirect_extra_path($page) {
    $method = isset($_SERVER['REQUEST_METHOD']) ? (string)$_SERVER['REQUEST_METHOD'] : 'GET';
    if ($method !== 'GET' && $method !== 'HEAD') return;
    $path = (string)parse_url(isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
    if (!preg_match('#^(.*/)' . preg_quote($page, '#') . '(\.php)?/#', $path, $m)) return;
    $query = isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '';
    header('Location: ' . $m[1] . quietcount_page_url($page, $query), true, 302);
    exit;
}

// Adresse von tracker.js für den Tracking-Code. Läuft QuietCount auf der Projekt-Domain, reicht der
// Pfad (z. B. /analytics/tracker.js); sonst steht die Adresse der Installation davor. Der Pfad folgt
// dem Ordner, in dem QuietCount tatsächlich liegt.
function quietcount_tracker_src($projectDomain, $version) {
    $dir = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '/analytics/index.php')), '/');
    $path = $dir . '/tracker.js?v=' . rawurlencode((string)$version);
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower((string)$_SERVER['HTTP_HOST']) : '';
    if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/', $host)) return $path;
    $domain = strtolower(trim((string)$projectDomain));
    $domain = (string)preg_replace('#^https?://#', '', $domain);
    $domain = (string)preg_replace('#[/:].*$#', '', $domain);
    $bare = function ($h) { return (string)preg_replace('/^www\./', '', (string)preg_replace('/:\d+$/', '', $h)); };
    if ($domain === '' || $bare($host) === $bare($domain)) return $path;
    return (quietcount_request_is_https() ? 'https' : 'http') . '://' . $host . $path;
}

function quietcount_request_is_https() {
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
}

// Adresse der Website für Links (z. B. Opt-out): Normalerweise https. Läuft QuietCount auf derselben
// Domain und wird gerade ohne https aufgerufen, gilt http, sonst führten die Links ins Leere.
function quietcount_site_origin($domain) {
    $domain = strtolower(trim((string)$domain));
    $domain = (string)preg_replace('#^https?://#', '', $domain);
    $domain = (string)preg_replace('#/.*$#', '', $domain);
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower((string)$_SERVER['HTTP_HOST']) : '';
    $bare = function ($h) { return (string)preg_replace('/^www\./', '', (string)preg_replace('/:\d+$/', '', $h)); };
    $same = $host !== '' && $bare($host) === $bare($domain);
    return ($same && !quietcount_request_is_https() ? 'http' : 'https') . '://' . $domain;
}

// Auswahl der Zeitzone: Die im deutschsprachigen Raum üblichen zuerst, darunter alle übrigen.
function quietcount_timezone_options($current) {
    $common = ['Europe/Berlin', 'Europe/Vienna', 'Europe/Zurich', 'UTC'];
    $all = timezone_identifiers_list();
    if (!in_array($current, $all, true)) $current = 'Europe/Berlin';
    $option = function ($tz) use ($current) {
        $h = htmlspecialchars($tz, ENT_QUOTES, 'UTF-8');
        return '<option value="' . $h . '"' . ($tz === $current ? ' selected' : '') . '>' . $h . '</option>';
    };
    return '<optgroup label="Häufig">' . implode('', array_map($option, $common)) . '</optgroup>'
        . '<optgroup label="Alle Zeitzonen">' . implode('', array_map($option, array_values(array_diff($all, $common)))) . '</optgroup>';
}

// ---------- Darstellung: Automatisch, Hell oder Dunkel ----------
// Standard ist „Automatisch“ (folgt dem System). Eine feste Wahl merkt sich der Browser (localStorage)
// und setzt sie als data-theme auf <html>, bevor die Seite gezeichnet wird. Kein Cookie, nichts auf dem Server.
const QUIETCOUNT_THEME_KEY = 'quietcount_theme';

// Gehört in <head>, nach den theme-color-Angaben. Stellt window.qcTheme bereit (get, set).
function quietcount_theme_head() {
    return '<script>(function(){var d=document.documentElement,k=' . json_encode(QUIETCOUNT_THEME_KEY) . ';'
        . 'function apply(t){if(t!=="light"&&t!=="dark")t="";if(t)d.setAttribute("data-theme",t);else d.removeAttribute("data-theme");'
        . 'var ms=document.querySelectorAll(\'meta[name="theme-color"]\');for(var i=0;i<ms.length;i++){var m=ms[i];'
        . 'if(!m.hasAttribute("data-media")){m.setAttribute("data-media",m.getAttribute("media")||"");m.setAttribute("data-color",m.getAttribute("content")||"");}'
        . 'var dark=/dark/.test(m.getAttribute("data-media"));m.setAttribute("media",t?(i?"not all":"all"):m.getAttribute("data-media"));'
        . 'm.setAttribute("content",t?(t==="dark"?"#0a1729":"#0b1f3a"):m.getAttribute("data-color"));}return t;}'
        . 'var t="";try{t=localStorage.getItem(k)||"";}catch(e){}'
        . 'window.qcTheme={get:function(){return d.getAttribute("data-theme")||"";},set:function(v){v=apply(v);'
        . 'try{if(v)localStorage.setItem(k,v);else localStorage.removeItem(k);}catch(e){}'
        . 'try{window.dispatchEvent(new Event("qc-theme"));}catch(e){}return v;}};apply(t);})();</script>';
}

// Autor im Kopf jeder Seite.
function quietcount_author_meta() {
    return '<meta name="author" content="' . htmlspecialchars(QUIETCOUNT_AUTHOR, ENT_QUOTES, 'UTF-8') . '">';
}

// Blaue Hinweise statt der grauen Browser-Hinweise, auf allen Seiten mit Seitenleiste.
function quietcount_tips_script() {
    $js = @file_get_contents(__DIR__ . '/assets/tips.js');
    return $js === false ? '' : '<script>' . $js . '</script>';
}

// Knopf für die Seitenleiste: Schaltet Automatisch → Hell → Dunkel → Automatisch.
function quietcount_theme_toggle() {
    return '<button type="button" class="theme-toggle" data-theme-toggle data-tip-action="Klicken zum Wechseln"><i class="bi bi-circle-half" aria-hidden="true"></i><span>Darstellung</span><span class="theme-state" aria-hidden="true">Auto</span></button>'
        . '<script>(function(){var b=document.currentScript.previousElementSibling,L={"":["bi-circle-half","Auto","Automatisch"],light:["bi-sun","Hell","Hell"],dark:["bi-moon-stars","Dunkel","Dunkel"]},N={"":"light",light:"dark",dark:""};'
        . 'function show(){var t=window.qcTheme?window.qcTheme.get():"",l=L[t]||L[""];b.querySelector("i").className="bi "+l[0];b.querySelector(".theme-state").textContent=l[1];'
        . 'b.setAttribute("aria-label","Darstellung: "+l[2]+". Klicken zum Wechseln.");b.setAttribute("data-tip-name","Darstellung: "+l[2]);}'
        . 'b.addEventListener("click",function(){if(window.qcTheme)window.qcTheme.set(N[window.qcTheme.get()]);show();});show();})();</script>';
}
