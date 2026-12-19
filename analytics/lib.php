<?php
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/pages.php';
// Vor dem Setup gibt es noch keine config.php: Dann mit der Vorlage starten, damit Dashboard
// und Tracker nicht abstürzen. Ein Login ist damit nicht möglich (Platzhalter-Passwort).
require_once is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : __DIR__ . '/config.example.php';

date_default_timezone_set('UTC');

// Für jede Antwort: Nicht in Suchmaschinen, nicht in fremden Seiten einbettbar, Dateityp nicht raten.
// Steht hier und nicht nur in der .htaccess, weil nicht jeder Server deren Kopfzeilen übernimmt.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
}

// Kalendertag, an dem die tägliche Besucher-Kennung gilt. Er wechselt um Mitternacht der eingestellten
// Zeitzone, damit er zu den Tagen im Dashboard passt; mit Weltzeit läge der Wechsel in Deutschland um 1 oder
// 2 Uhr nachts, und wer davor und danach kommt, zählte am selben Tag als zwei Besucher.
function analytics_visitor_day($now, $tz) {
    $zone = @timezone_open((string)$tz) ?: new DateTimeZone('UTC');
    return (new DateTime('@' . (int)$now))->setTimezone($zone)->format('Y-m-d');
}

function analytics_config($name, $fallback = null) {
    return defined($name) ? constant($name) : $fallback;
}

function analytics_ensure_data_dir() {
    $dir = analytics_config('DATA_DIR', __DIR__ . '/data');
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $file = analytics_current_events_file();
    if (!file_exists($file)) {
        @touch($file);
    }
}

// Zugriffstest für den Datenordner. Die Sperre per .htaccess greift nicht auf jedem Server (nginx,
// Apache ohne AllowOverride); dann wären die Statistik-Dateien von außen lesbar. Eine harmlose
// Testdatei zeigt das: Dashboard und Integrationsseite lassen den Browser versuchen, sie zu laden,
// und warnen, wenn es gelingt. Rückgabe: Adresse der Testdatei relativ zu analytics/, oder ''
// wenn der Datenordner außerhalb liegt und damit ohnehin nicht erreichbar ist.
const ANALYTICS_ACCESS_PROBE = 'quietcount-zugriffstest';
function analytics_access_probe() {
    $base = realpath(__DIR__);
    $real = realpath((string)analytics_config('DATA_DIR', __DIR__ . '/data'));
    if ($base === false || $real === false || strpos($real . DIRECTORY_SEPARATOR, $base . DIRECTORY_SEPARATOR) !== 0) return '';
    $file = $real . DIRECTORY_SEPARATOR . 'zugriffstest.txt';
    if (!is_file($file) && @file_put_contents($file, ANALYTICS_ACCESS_PROBE . "\n", LOCK_EX) === false) return '';
    return str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($base) + 1)) . '/zugriffstest.txt';
}

// Ist die Site-ID des Trackers erlaubt? Eine leere Liste erlaubt alle. "www." am Anfang und
// Groß-/Kleinschreibung spielen keine Rolle: Das WordPress-Plugin bildet die Kennung ohne "www.",
// die Integrationsseite aus der Projekt-Domain, wie sie eingetragen ist.
function analytics_site_allowed($site, $allowed) {
    if (!is_array($allowed) || !$allowed) return true;
    $norm = function ($s) { return (string)preg_replace('/^www\./', '', strtolower(trim((string)$s))); };
    return in_array($norm($site), array_map($norm, $allowed), true);
}

function analytics_data_rotation() {
    return (string)analytics_config('DATA_ROTATION', 'single');
}

// Aufbewahrungsfrist in Monaten; 0 = unbegrenzt. Fehlt die Einstellung in config.php, wird nichts gelöscht.
function analytics_retention_months() {
    $months = (int)analytics_config('DATA_RETENTION_MONTHS', 0);
    return $months > 0 ? min($months, 1200) : 0;
}

// Formulierungsvorschlag für die Datenschutzerklärung der Website, passend zu den aktuellen
// Einstellungen. Liefert Absätze als Liste: ['h' => Überschrift] oder ['p' => Text].
// $returning: Tracker mit data-returning-visitors="1" (das steht nicht in der config.php).
// Was hier steht, muss zu collect.php/analytics_build_event und tracker.js passen.
function analytics_privacy_text($domain, $returning = false) {
    $domain = trim((string)$domain) !== '' ? trim((string)$domain) : 'example.com';
    $geo = (bool)analytics_config('ENABLE_GEO_LOOKUP', false);
    $geoHost = parse_url((string)analytics_config('GEO_PROVIDER_URL', 'https://ipwho.is/'), PHP_URL_HOST) ?: 'einen externen Dienst';
    $months = analytics_retention_months();
    $dnt = (bool)analytics_config('RESPECT_DO_NOT_TRACK', true);
    $query = (bool)analytics_config('TRACK_QUERY_STRING', false);

    $out = [];
    $out[] = ['h' => 'Webanalyse mit QuietCount'];
    $out[] = ['p' => 'Um zu verstehen, wie unsere Website genutzt wird, und sie zu verbessern, setzen wir die Analyse-Software QuietCount ein. QuietCount läuft auf unserem eigenen Webserver; die erfassten Daten werden dort gespeichert und ' . ($geo ? 'nur für die unten beschriebene Standortabfrage an Dritte übermittelt.' : 'nicht an Dritte übermittelt.')];
    $out[] = ['p' => 'Beim Aufruf einer Seite werden erfasst: Die aufgerufene Adresse' . ($query ? '' : ' (ohne Parameter)') . ' und der Seitentitel, der Zeitpunkt, die Website, von der Sie gekommen sind (Referrer), Kampagnen-Angaben in der Adresse (utm-Parameter), Browser, Betriebssystem und Gerätetyp, Spracheinstellung und Zeitzone des Browsers, Bildschirm- und Fenstergröße, Ladezeiten, Scrolltiefe und Verweildauer, Klicks auf Links, Schaltflächen und Downloads, das Absenden von Formularen (ohne deren Inhalt) sowie technische Fehlermeldungen des Browsers.'];
    if (analytics_config('SITE_SEARCH', true)) {
        $out[] = ['p' => 'Wenn Sie die Suche auf unserer Website nutzen, wird der Suchbegriff gespeichert, damit wir sehen, wonach gesucht wird. E-Mail-Adressen und längere Zahlenfolgen wie Telefonnummern werden dabei vor dem Speichern entfernt.'];
    }
    $out[] = ['p' => 'Ihre IP-Adresse wird nicht gespeichert. Sie wird beim Aufruf kurz verarbeitet, um daraus das Land zu bestimmen (mit einer Datenbank auf unserem Server, ohne Anfrage bei Dritten) und um pseudonyme Kennungen zu bilden: Aus IP-Adresse, Browserkennung und Datum entsteht mit einem geheimen Schlüssel eine Prüfsumme (Hash), mit der Seitenaufrufe zusammengefasst werden. Aus den gespeicherten Prüfsummen lässt sich die IP-Adresse nicht ablesen.'];
    if ($geo) {
        $out[] = ['p' => 'Um zusätzlich Region und Stadt zu bestimmen, wird Ihre IP-Adresse an den Dienst ' . $geoHost . ' übermittelt. Gespeichert werden nur Land, Region und Stadt, nicht die IP-Adresse.'];
    }
    $out[] = ['p' => 'QuietCount setzt keine Cookies. Damit mehrere Seitenaufrufe eines Besuchs zusammengezählt werden können, wird im Sitzungsspeicher Ihres Browsers (sessionStorage) eine zufällige Kennung abgelegt. Sie wird nach 30 Minuten ohne Aktivität erneuert und beim Schließen des Tabs automatisch gelöscht.'];
    if ($returning) {
        $out[] = ['p' => 'Zusätzlich wird im lokalen Speicher Ihres Browsers (localStorage) eine zufällige Kennung abgelegt, um wiederkehrende Besuche zu erkennen. Sie bleibt erhalten, bis Sie die Website-Daten in Ihrem Browser löschen.'];
    }
    $out[] = ['p' => $months > 0
        ? 'Die erfassten Daten werden nach ' . $months . ' Monaten automatisch gelöscht.'
        : 'Die erfassten Daten werden gespeichert, bis wir sie löschen.'];
    $optOut = 'Sie können der Erfassung jederzeit widersprechen: Rufen Sie dazu ' . quietcount_site_origin($domain) . '/?rum=disable auf. Ihr Browser wird dann nicht mehr erfasst; dafür wird im lokalen Speicher (localStorage) ein entsprechender Vermerk abgelegt. Mit ' . quietcount_site_origin($domain) . '/?rum=enable heben Sie den Widerspruch wieder auf.';
    if ($dnt) $optOut .= ' Ist in Ihrem Browser „Do Not Track“ oder „Global Privacy Control“ eingeschaltet, wird Ihr Besuch ebenfalls nicht erfasst.';
    $out[] = ['p' => $optOut];
    $out[] = ['p' => 'Rechtsgrundlage ist unser berechtigtes Interesse an der Analyse und Verbesserung unseres Angebots (Art. 6 Abs. 1 lit. f DSGVO).'];
    return $out;
}

// Dasselbe als einfacher Text zum Kopieren (Absätze durch Leerzeilen getrennt).
function analytics_privacy_text_plain($domain, $returning = false) {
    return implode("\n\n", array_map(function ($b) { return $b['h'] ?? $b['p']; }, analytics_privacy_text($domain, $returning)));
}

// Erster Monat, der noch aufbewahrt wird, als "YYYY-MM" (UTC). Bei 13 Monaten im Dezember 2026: "2025-12".
function analytics_retention_first_kept_month($months, $now = null) {
    $now = $now === null ? time() : (int)$now;
    $year = (int)gmdate('Y', $now);
    $month = (int)gmdate('n', $now) - ($months - 1);
    while ($month < 1) { $month += 12; $year--; }
    return sprintf('%04d-%02d', $year, $month);
}

// Löscht Daten, die älter als die Aufbewahrungsfrist sind: Monatsdateien, Einträge der alten
// Einzeldatei und Daten-Backups. Läuft höchstens einmal am Tag, außer mit $force.
function analytics_apply_retention($force = false) {
    $months = analytics_retention_months();
    if ($months === 0) return 0;
    $dir = analytics_config('DATA_DIR', __DIR__ . '/data');
    if (!is_dir($dir)) return 0;
    $marker = $dir . '/retention-check.json';
    $today = gmdate('Y-m-d');
    if (!$force && is_file($marker)) {
        $last = json_decode((string)@file_get_contents($marker), true);
        if (is_array($last) && ($last['day'] ?? '') === $today && (int)($last['months'] ?? 0) === $months) return 0;
    }
    $firstKept = analytics_retention_first_kept_month($months);
    $removed = 0;

    foreach (glob($dir . '/events-????-??.ndjson') ?: [] as $file) {
        if (preg_match('/events-(\d{4}-\d{2})\.ndjson$/', $file, $m) && $m[1] < $firstKept) {
            if (@unlink($file)) $removed++;
        }
    }

    $single = analytics_config('EVENTS_FILE', $dir . '/events.ndjson');
    if (is_file($single)) {
        $cutoff = strtotime($firstKept . '-01T00:00:00Z');
        $in = @fopen($single, 'c+');
        if ($in && flock($in, LOCK_EX)) {
            $tmp = $single . '.retention.tmp';
            $out = @fopen($tmp, 'w');
            $dropped = 0;
            if ($out) {
                while (($line = fgets($in)) !== false) {
                    $e = json_decode($line, true);
                    $t = is_array($e) && isset($e['ts']) ? strtotime((string)$e['ts']) : false;
                    if ($t !== false && $t < $cutoff) { $dropped++; continue; }
                    fwrite($out, $line);
                }
                fclose($out);
                if ($dropped > 0) {
                    // Inhalt in die gesperrte Datei zurückschreiben, damit parallele Schreiber nichts verlieren.
                    ftruncate($in, 0);
                    rewind($in);
                    fwrite($in, (string)file_get_contents($tmp));
                    fflush($in);
                    $removed += $dropped;
                }
                @unlink($tmp);
            }
            flock($in, LOCK_UN);
        }
        if ($in) fclose($in);
    }

    $backupDir = analytics_config('BACKUP_DIR', __DIR__ . '/backup');
    foreach (glob(rtrim($backupDir, '/\\') . '/analytics-backup-*.zip') ?: [] as $zip) {
        $mtime = @filemtime($zip);
        if ($mtime !== false && gmdate('Y-m', $mtime) < $firstKept) {
            if (@unlink($zip)) $removed++;
        }
    }

    if ($removed > 0) analytics_stats_cache_clear();
    @file_put_contents($marker, json_encode(['day' => $today, 'months' => $months, 'first_kept' => $firstKept]), LOCK_EX);
    return $removed;
}

// Dateien mit Statistikdaten: Besuche (monatlich und alt), Städte-Zwischenspeicher, Aufbewahrungs-Marker.
// login_attempts.json gehört nicht dazu (Schutz vor Passwort-Raten).
function analytics_stats_files() {
    $dir = rtrim((string)analytics_config('DATA_DIR', __DIR__ . '/data'), '/\\');
    $files = glob($dir . '/events-????-??.ndjson') ?: [];
    foreach ([analytics_config('EVENTS_FILE', $dir . '/events.ndjson'), analytics_config('GEO_CACHE_FILE', $dir . '/geo_cache.json'), $dir . '/retention-check.json', analytics_notes_file()] as $f) {
        if (is_file((string)$f)) $files[] = (string)$f;
    }
    return array_values(array_unique($files));
}

// Notizen im Traffic-Verlauf, z. B. „Newsletter verschickt“ an einem Tag. Sie liegen in data/notes.json,
// gehören zur Statistik (Backup, Löschen) und sind nur angemeldet zu sehen, nicht im Teilen-Link.
const ANALYTICS_NOTES_MAX = 500;
const ANALYTICS_NOTE_MAX_LEN = 120;

function analytics_notes_file() {
    return rtrim((string)analytics_config('DATA_DIR', __DIR__ . '/data'), '/\\') . '/notes.json';
}

// Alle Notizen, nach Datum sortiert: [['id' => 'ab12cd34', 'date' => '2026-12-16', 'text' => '...'], ...]
function analytics_notes() {
    $raw = @file_get_contents(analytics_notes_file());
    $list = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($list)) return [];
    $out = [];
    foreach ($list as $n) {
        if (!is_array($n) || !isset($n['id'], $n['date'], $n['text'])) continue;
        if (!preg_match('/^[a-f0-9]{8,16}$/', (string)$n['id']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$n['date'])) continue;
        $out[] = ['id' => (string)$n['id'], 'date' => (string)$n['date'], 'text' => (string)$n['text']];
    }
    usort($out, function ($a, $b) { return strcmp($a['date'], $b['date']) ?: strcmp($a['id'], $b['id']); });
    return $out;
}

// Notizen zwischen zwei Tagen (jeweils einschließlich, "YYYY-MM-DD").
function analytics_notes_between($from, $to) {
    return array_values(array_filter(analytics_notes(), function ($n) use ($from, $to) {
        return $n['date'] >= $from && $n['date'] <= $to;
    }));
}

function analytics_notes_write($notes, &$error) {
    analytics_ensure_data_dir();
    $file = analytics_notes_file();
    $tmp = $file . '.tmp';
    $json = json_encode(array_values($notes), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false || @file_put_contents($tmp, $json . "\n", LOCK_EX) === false || !@rename($tmp, $file)) {
        @unlink($tmp);
        $error = 'Die Notiz konnte nicht gespeichert werden. Ist der Datenordner beschreibbar?';
        return false;
    }
    return true;
}

// Legt eine Notiz an. Rückgabe: die neue Notiz oder null (Grund in $error).
function analytics_note_add($date, $text, &$error) {
    $error = '';
    $date = trim((string)$date);
    $text = preg_replace('/\s+/u', ' ', trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$text)));
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) { $error = 'Bitte ein gültiges Datum wählen.'; return null; }
    if ($text === '' || $text === null) { $error = 'Bitte einen Text für die Notiz eintragen.'; return null; }
    $text = analytics_truncate($text, ANALYTICS_NOTE_MAX_LEN);
    $notes = analytics_notes();
    if (count($notes) >= ANALYTICS_NOTES_MAX) { $error = 'Es sind höchstens ' . ANALYTICS_NOTES_MAX . ' Notizen möglich. Bitte alte Notizen löschen.'; return null; }
    $note = ['id' => bin2hex(random_bytes(6)), 'date' => $date, 'text' => $text];
    $notes[] = $note;
    return analytics_notes_write($notes, $error) ? $note : null;
}

function analytics_note_delete($id, &$error) {
    $error = '';
    $notes = analytics_notes();
    $keep = array_values(array_filter($notes, function ($n) use ($id) { return $n['id'] !== (string)$id; }));
    if (count($keep) === count($notes)) { $error = 'Diese Notiz gibt es nicht mehr. Bitte Seite neu laden.'; return false; }
    return analytics_notes_write($keep, $error);
}

// Hat die Installation schon echte Besuche gespeichert? Demo-Daten gibt es nur, solange das nicht so ist;
// ein leerer Zeitraum (z. B. heute früh oder in der Zukunft) zeigt sonst ehrlich 0 statt Beispielzahlen.
function analytics_has_real_events() {
    $dir = rtrim((string)analytics_config('DATA_DIR', __DIR__ . '/data'), '/\\');
    $files = glob($dir . '/events-????-??.ndjson') ?: [];
    $files[] = (string)analytics_config('EVENTS_FILE', $dir . '/events.ndjson');
    foreach ($files as $f) {
        if (is_file($f) && (int)@filesize($f) > 0) return true;
    }
    return false;
}

// Überblick für die Gefahrenzone: Anzahl Monatsdateien, ältester Monat, Gesamtgröße.
function analytics_stats_summary() {
    $months = [];
    $bytes = 0;
    foreach (analytics_stats_files() as $f) {
        $size = (int)@filesize($f);
        $bytes += $size;
        // Leere Monatsdateien (z. B. direkt nach der Installation) zählen nicht als Monat mit Daten.
        if ($size > 0 && preg_match('/events-(\d{4}-\d{2})\.ndjson$/', $f, $m)) $months[] = $m[1];
    }
    sort($months);
    return ['months' => count($months), 'first' => $months[0] ?? '', 'bytes' => $bytes];
}

// Legt ein Backup aller Datendateien als ZIP in BACKUP_DIR an. Mit $configFile wird die
// Konfiguration mitgesichert. Rückgabe: ['file','files','size'], ['file' => '', 'files' => 0]
// wenn es nichts zu sichern gab, oder null bei einem Fehler ($error enthält den Grund).
function analytics_create_backup(&$error, $configFile = null) {
    $error = '';
    if (!class_exists('ZipArchive')) { $error = 'ZipArchive ist auf diesem Server nicht verfügbar.'; return null; }
    $dataDir = realpath((string)analytics_config('DATA_DIR', __DIR__ . '/data'));
    if ($dataDir === false || !is_dir($dataDir)) { $error = 'data_dir_missing'; return null; }
    $backupDir = (string)analytics_config('BACKUP_DIR', __DIR__ . '/backup');
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true)) { $error = 'backup_dir_not_writable'; return null; }
    $htaccess = rtrim($backupDir, '/\\') . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($htaccess)) {
        @file_put_contents($htaccess, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    $zipName = 'analytics-backup-' . gmdate('Y-m-d-His') . '.zip';
    $zipPath = rtrim($backupDir, '/\\') . DIRECTORY_SEPARATOR . $zipName;
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { $error = 'zip_create_failed'; return null; }
    $count = 0;
    foreach (new DirectoryIterator($dataDir) as $fileInfo) {
        if (!$fileInfo->isFile()) continue;
        $filename = $fileInfo->getFilename();
        if ($filename === '.htaccess' || $filename === '.gitkeep' || $filename === 'login_attempts.json') continue;
        if (!in_array(strtolower($fileInfo->getExtension()), ['ndjson', 'json', 'jsonl', 'log'], true)) continue;
        $zip->addFile($fileInfo->getPathname(), 'data/' . $filename);
        $count++;
    }
    $withConfig = $configFile !== null && is_file($configFile);
    if ($withConfig) $zip->addFile($configFile, 'config.php');
    $zip->addFromString('backup-info.json', json_encode([
        'created_at' => gmdate('c'),
        'version' => QUIETCOUNT_VERSION,
        'files' => $count,
        'config' => $withConfig,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    if (!$zip->close()) { @unlink($zipPath); $error = 'zip_write_failed'; return null; }
    if ($count === 0 && !$withConfig) { @unlink($zipPath); return ['file' => '', 'files' => 0, 'size' => 0]; }
    return ['file' => $zipName, 'files' => $count, 'size' => (int)(filesize($zipPath) ?: 0)];
}

// Löscht alle Statistikdaten. Rückgabe: Zahl der gelöschten Dateien; $failed listet, was nicht ging.
function analytics_delete_stats(&$failed) {
    $failed = [];
    $removed = 0;
    foreach (analytics_stats_files() as $f) {
        if (@unlink($f)) $removed++; else $failed[] = basename($f);
    }
    analytics_stats_cache_clear();
    return $removed;
}

function analytics_events_file_for_ts($ts = null) {
    $dir = analytics_config('DATA_DIR', __DIR__ . '/data');
    if (analytics_data_rotation() === 'monthly') {
        $ts = $ts ?: time();
        return $dir . '/events-' . gmdate('Y-m', (int)$ts) . '.ndjson';
    }
    return analytics_config('EVENTS_FILE', $dir . '/events.ndjson');
}

function analytics_current_events_file() {
    return analytics_events_file_for_ts(time());
}

function analytics_event_files_for_range($fromTs = null, $toTs = null) {
    $dir = analytics_config('DATA_DIR', __DIR__ . '/data');
    $files = [];
    $single = analytics_config('EVENTS_FILE', $dir . '/events.ndjson');
    if (file_exists($single)) {
        $files[] = $single;
    }
    if (analytics_data_rotation() === 'monthly') {
        if ($fromTs === null || $toTs === null) {
            foreach (glob($dir . '/events-????-??.ndjson') ?: [] as $file) {
                $files[] = $file;
            }
        } else {
            // Rein in UTC rechnen, unabhängig von der gerade eingestellten Zeitzone (Sommer-/Winterzeit).
            $year = (int)gmdate('Y', (int)$fromTs);
            $month = (int)gmdate('n', (int)$fromTs);
            $endKey = gmdate('Y-m', (int)$toTs);
            for ($guard = 0; $guard < 1200; $guard++) {
                $key = sprintf('%04d-%02d', $year, $month);
                if ($key > $endKey) break;
                if (++$month > 12) { $month = 1; $year++; }
                $file = $dir . '/events-' . $key . '.ndjson';
                if (file_exists($file)) {
                    $files[] = $file;
                }
            }
        }
    } else {
        $file = analytics_config('EVENTS_FILE', $dir . '/events.ndjson');
        if (file_exists($file)) {
            $files[] = $file;
        }
    }
    return array_values(array_unique($files));
}

function analytics_json_response($payload, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function analytics_cors_headers() {
    $allowed = analytics_config('ALLOWED_ORIGINS', ['*']);
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
    if (in_array('*', $allowed, true)) {
        header('Access-Control-Allow-Origin: *');
    } elseif ($origin && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');
}

function analytics_auth_start() {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(analytics_config('DASHBOARD_SESSION_NAME', 'analytics_dashboard'));
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => analytics_request_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function analytics_request_is_https() {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) return true;
    if (isset($_SERVER['REMOTE_ADDR']) && analytics_is_trusted_proxy($_SERVER['REMOTE_ADDR'])) {
        $proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($proto === 'https') return true;
    }
    return false;
}

// Fingerabdruck des aktuellen Passworts. Jede Sitzung merkt ihn sich beim Login;
// wird das Passwort geändert, passt er nicht mehr und andere Geräte sind abgemeldet.
function analytics_password_fingerprint($hash = null) {
    if ($hash === null) {
        $hash = (string)analytics_config('DASHBOARD_PASSWORD_HASH', '');
        if ($hash === '') $hash = 'plain|' . (string)analytics_config('DASHBOARD_PASSWORD', '');
    }
    return substr(hash_hmac('sha256', 'pw|' . $hash, (string)analytics_config('SECRET_SALT', 'change-me')), 0, 32);
}

// Angemeldet bleiben: Nach dem Login merkt sich das Gerät die Anmeldung 30 Tage lang in einem
// signierten Cookie, auch wenn der Browser oder die Home-Bildschirm-App geschlossen wird
// (die PHP-Sitzung allein räumen viele Webhoster nach kurzer Zeit ab). Die Signatur enthält den
// Passwort-Fingerabdruck: Nach einem Passwortwechsel sind alle gemerkten Geräte abgemeldet.
const ANALYTICS_REMEMBER_DAYS = 30;
const ANALYTICS_REMEMBER_COOKIE = 'qc_remember';

function analytics_remember_signature($expires, $nonce, $fingerprint) {
    return hash_hmac('sha256', 'remember|' . $expires . '|' . $nonce . '|' . $fingerprint, (string)analytics_config('SECRET_SALT', 'change-me'));
}

function analytics_remember_cookie($value, $expires) {
    setcookie(ANALYTICS_REMEMBER_COOKIE, $value, [
        'expires' => $expires,
        'path' => '/',
        'secure' => analytics_request_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function analytics_remember_set($fingerprint = null) {
    $fingerprint = $fingerprint ?? analytics_password_fingerprint();
    $expires = time() + ANALYTICS_REMEMBER_DAYS * 86400;
    $nonce = bin2hex(random_bytes(16));
    analytics_remember_cookie($expires . '.' . $nonce . '.' . analytics_remember_signature($expires, $nonce, $fingerprint), $expires);
}

function analytics_remember_clear() {
    unset($_COOKIE[ANALYTICS_REMEMBER_COOKIE]);
    analytics_remember_cookie('', time() - 3600);
}

function analytics_remember_valid() {
    $raw = (string)($_COOKIE[ANALYTICS_REMEMBER_COOKIE] ?? '');
    if (!preg_match('/^(\d{9,12})\.([a-f0-9]{32})\.([a-f0-9]{64})$/', $raw, $m)) return false;
    if ((int)$m[1] < time()) return false;
    if (!analytics_password_configured()) return false;
    return hash_equals(analytics_remember_signature($m[1], $m[2], analytics_password_fingerprint()), $m[3]);
}

function analytics_is_logged_in() {
    analytics_auth_start();
    if (empty($_SESSION['analytics_logged_in'])) {
        if (!analytics_remember_valid()) return false;
        session_regenerate_id(true);
        $_SESSION['analytics_logged_in'] = true;
        $_SESSION['analytics_pw'] = analytics_password_fingerprint();
        return true;
    }
    $current = analytics_password_fingerprint();
    if (!isset($_SESSION['analytics_pw'])) {
        // Sitzung ohne Fingerabdruck des Passworts gilt nicht als angemeldet.
        return false;
    }
    if (!hash_equals($current, (string)$_SESSION['analytics_pw'])) {
        $_SESSION = [];
        if (isset($_COOKIE[ANALYTICS_REMEMBER_COOKIE])) analytics_remember_clear();
        return false;
    }
    return true;
}

function analytics_insecure_default_passwords() {
    return ['', 'bitte-aendern', 'dein-sicheres-passwort', 'change-me', 'changeme', 'password', 'passwort'];
}

// True, wenn ein Hash oder ein eigenes Klartext-Passwort (mind. 8 Zeichen, kein Standardwert) gesetzt ist.
function analytics_password_configured() {
    $hash = analytics_config('DASHBOARD_PASSWORD_HASH', '');
    if (is_string($hash) && $hash !== '') return true;
    $plain = (string)analytics_config('DASHBOARD_PASSWORD', '');
    return strlen($plain) >= 8 && !in_array(strtolower($plain), analytics_insecure_default_passwords(), true);
}

function analytics_password_valid($password) {
    $hash = analytics_config('DASHBOARD_PASSWORD_HASH', '');
    if (is_string($hash) && $hash !== '') {
        return password_verify((string)$password, $hash);
    }
    if (!analytics_password_configured()) {
        return false;
    }
    return hash_equals((string)analytics_config('DASHBOARD_PASSWORD', ''), (string)$password);
}

const ANALYTICS_LOGIN_MAX_FAILURES = 5;
// 5 Fehlversuche innerhalb von 15 Minuten sperren den Login für 15 Minuten (pro IP).
const ANALYTICS_LOGIN_WINDOW_SECONDS = 900;
const ANALYTICS_LOGIN_LOCK_SECONDS = 900;

function analytics_login_key() {
    // Bewusst REMOTE_ADDR statt analytics_client_ip(): Header lassen sich fälschen.
    $remote = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
    return analytics_hash('login|' . $remote);
}

// Liest/ändert data/login_attempts.json unter exklusivem Lock. $mutator(array &$data, int $now) liefert das Ergebnis.
function analytics_login_attempts_update($mutator) {
    $dir = analytics_config('DATA_DIR', __DIR__ . '/data');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $now = time();
    $fh = @fopen($dir . '/login_attempts.json', 'c+');
    if (!$fh) {
        $data = [];
        return $mutator($data, $now);
    }
    flock($fh, LOCK_EX);
    $data = json_decode((string)stream_get_contents($fh), true);
    if (!is_array($data)) $data = [];
    foreach ($data as $k => $entry) {
        $expired = !is_array($entry)
            || ((int)($entry['until'] ?? 0) <= $now && (int)($entry['first'] ?? 0) <= $now - ANALYTICS_LOGIN_WINDOW_SECONDS);
        if ($expired) unset($data[$k]);
    }
    $result = $mutator($data, $now);
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($data, JSON_UNESCAPED_SLASHES));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $result;
}

// Sekunden bis zum nächsten erlaubten Login-Versuch (0 = nicht gesperrt).
function analytics_login_locked_for() {
    $key = analytics_login_key();
    return analytics_login_attempts_update(function (&$data, $now) use ($key) {
        $until = isset($data[$key]['until']) ? (int)$data[$key]['until'] : 0;
        return $until > $now ? $until - $now : 0;
    });
}

function analytics_login_register_failure() {
    $key = analytics_login_key();
    analytics_login_attempts_update(function (&$data, $now) use ($key) {
        $entry = isset($data[$key]) && is_array($data[$key]) ? $data[$key] : [];
        if ((int)($entry['first'] ?? 0) <= $now - ANALYTICS_LOGIN_WINDOW_SECONDS) {
            $entry = ['count' => 0, 'first' => $now, 'until' => 0];
        }
        $entry['count'] = (int)($entry['count'] ?? 0) + 1;
        if ($entry['count'] >= ANALYTICS_LOGIN_MAX_FAILURES) {
            $entry['until'] = $now + ANALYTICS_LOGIN_LOCK_SECONDS;
        }
        $data[$key] = $entry;
        return null;
    });
}

function analytics_login_clear_failures() {
    $key = analytics_login_key();
    analytics_login_attempts_update(function (&$data, $now) use ($key) {
        unset($data[$key]);
        return null;
    });
}

function analytics_require_login() {
    if (!analytics_is_logged_in()) {
        analytics_json_response(['error' => 'not_authenticated'], 401);
    }
}

function analytics_truncate($value, $max = 500) {
    $value = is_scalar($value) ? (string)$value : '';
    $value = trim($value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

function analytics_hash($value) {
    return hash_hmac('sha256', (string)$value, (string)analytics_config('SECRET_SALT', 'change-me'));
}

// Prüft, ob $ip in $range liegt. $range ist eine einzelne IP oder CIDR (IPv4/IPv6).
function analytics_ip_in_range($ip, $range) {
    $range = trim((string)$range);
    $ipBin = @inet_pton((string)$ip);
    if ($ipBin === false || $range === '') return false;
    if (strpos($range, '/') === false) {
        $rangeBin = @inet_pton($range);
        return $rangeBin !== false && $rangeBin === $ipBin;
    }
    list($subnet, $bits) = explode('/', $range, 2);
    $subBin = @inet_pton($subnet);
    if ($subBin === false || strlen($subBin) !== strlen($ipBin) || !ctype_digit($bits)) return false;
    $bits = (int)$bits;
    if ($bits > strlen($ipBin) * 8) return false;
    $bytes = intdiv($bits, 8);
    $rest = $bits % 8;
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) return false;
    if ($rest > 0) {
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        if ((ord($ipBin[$bytes]) & $mask) !== (ord($subBin[$bytes]) & $mask)) return false;
    }
    return true;
}

function analytics_is_trusted_proxy($ip) {
    $list = analytics_config('TRUSTED_PROXIES', []);
    if (!is_array($list)) return false;
    foreach ($list as $range) {
        if (is_string($range) && analytics_ip_in_range($ip, $range)) return true;
    }
    return false;
}

// Forwarding-Header werden nur ausgewertet, wenn die Anfrage von einem Proxy aus TRUSTED_PROXIES kommt.
function analytics_client_ip() {
    $remote = isset($_SERVER['REMOTE_ADDR']) ? trim((string)$_SERVER['REMOTE_ADDR']) : '';
    if (!filter_var($remote, FILTER_VALIDATE_IP)) {
        return '0.0.0.0';
    }
    if (!analytics_is_trusted_proxy($remote)) {
        return $remote;
    }
    $cf = isset($_SERVER['HTTP_CF_CONNECTING_IP']) ? trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']) : '';
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
        return $cf;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        // Von rechts lesen: Der erste Eintrag, der kein vertrauter Proxy ist, ist der Client.
        $parts = array_reverse(array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])));
        foreach ($parts as $part) {
            if (!filter_var($part, FILTER_VALIDATE_IP)) break;
            if (analytics_is_trusted_proxy($part)) continue;
            return $part;
        }
    }
    return $remote;
}

function analytics_public_ip($ip) {
    return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

function analytics_is_bot($ua) {
    if (!$ua) return false;
    return (bool)preg_match('/bot|crawler|spider|preview|facebookexternalhit|slurp|bingpreview|monitoring|uptime|headless|phantom|lighthouse|pagespeed/i', $ua);
}

function analytics_detect_browser($ua) {
    $ua = (string)$ua;
    if (preg_match('/Edg(e|A|iOS)?\//i', $ua)) return 'Edge';
    if (preg_match('/OPR\//i', $ua)) return 'Opera';
    if (preg_match('/SamsungBrowser/i', $ua)) return 'Samsung Internet';
    if (preg_match('/(Firefox|FxiOS)\//i', $ua)) return 'Firefox';
    if (preg_match('/CriOS\//i', $ua)) return 'Chrome iOS';
    if (preg_match('/Chrome\//i', $ua) && !preg_match('/Chromium/i', $ua)) return 'Chrome';
    if (preg_match('/Safari\//i', $ua) && preg_match('/Version\//i', $ua)) return 'Safari';
    if (preg_match('/MSIE|Trident/i', $ua)) return 'Internet Explorer';
    return 'Unbekannt';
}

function analytics_detect_os($ua) {
    $ua = (string)$ua;
    if (preg_match('/Windows NT/i', $ua)) return 'Windows';
    if (preg_match('/Android/i', $ua)) return 'Android';
    if (preg_match('/iPhone|iPad|iPod/i', $ua)) return 'iOS / iPadOS';
    if (preg_match('/Mac OS X|Macintosh/i', $ua)) return 'macOS';
    if (preg_match('/Linux/i', $ua)) return 'Linux';
    return 'Unbekannt';
}

function analytics_detect_device($ua) {
    $ua = (string)$ua;
    if (preg_match('/bot|crawler|spider/i', $ua)) return 'Bot';
    if (preg_match('/iPad|Tablet|Nexus 7|Nexus 10|SM-T|Kindle|Silk/i', $ua)) return 'Tablet';
    if (preg_match('/Mobi|iPhone|Android.*Mobile|Windows Phone/i', $ua)) return 'Mobil';
    return 'Desktop';
}

function analytics_safe_url_parts($url) {
    $url = analytics_truncate($url, 2000);
    $parts = @parse_url($url);
    return is_array($parts) ? $parts : [];
}

function analytics_path_from_url($url) {
    $parts = analytics_safe_url_parts($url);
    $path = isset($parts['path']) ? $parts['path'] : '/';
    if ($path === '') $path = '/';
    return analytics_truncate($path, 300);
}

function analytics_query_params($url) {
    $parts = analytics_safe_url_parts($url);
    $params = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $params);
    }
    return is_array($params) ? $params : [];
}

function analytics_domain($url) {
    $parts = analytics_safe_url_parts($url);
    return isset($parts['host']) ? strtolower($parts['host']) : '';
}

function analytics_source_platform($domain) {
    $host = strtolower(trim((string)$domain));
    $host = preg_replace('/^www\./', '', $host);
    if ($host === '') return ['type' => '', 'name' => ''];

    $search = [
        'google.' => 'Google',
        'bing.com' => 'Bing',
        'duckduckgo.com' => 'DuckDuckGo',
        'ecosia.org' => 'Ecosia',
        'yahoo.' => 'Yahoo',
        'yandex.' => 'Yandex',
        'baidu.' => 'Baidu',
        'qwant.' => 'Qwant',
        'startpage.' => 'Startpage'
    ];
    foreach ($search as $needle => $name) {
        if (strpos($host, $needle) !== false) return ['type' => 'Suche', 'name' => $name];
    }

    $social = [
        'facebook.' => 'Facebook',
        'instagram.' => 'Instagram',
        'linkedin.' => 'LinkedIn',
        'tiktok.' => 'TikTok',
        'twitter.' => 'X / Twitter',
        'x.com' => 'X / Twitter',
        'youtube.' => 'YouTube',
        'youtu.be' => 'YouTube',
        'pinterest.' => 'Pinterest',
        'reddit.' => 'Reddit',
        'threads.net' => 'Threads',
        'snapchat.' => 'Snapchat'
    ];
    foreach ($social as $needle => $name) {
        if (strpos($host, $needle) !== false) return ['type' => 'Social', 'name' => $name];
    }

    if (strpos($host, 'mail.') !== false || strpos($host, 'webmail') !== false || strpos($host, 'newsletter') !== false) {
        return ['type' => 'Email', 'name' => 'Email'];
    }

    return ['type' => '', 'name' => ''];
}

function analytics_clean_host($host) {
    $host = strtolower(trim((string)$host));
    $host = preg_replace('/:\d+$/', '', $host);
    $host = preg_replace('/^www\./', '', $host);
    return $host;
}

function analytics_configured_project_host() {
    if (!defined('PROJECT_DOMAIN')) return '';
    $domain = trim((string)PROJECT_DOMAIN);
    $domain = preg_replace('#^https?://#i', '', $domain);
    $domain = preg_replace('#/.*$#', '', $domain);
    return analytics_clean_host($domain);
}

function analytics_treat_subdomains_as_internal() {
    return defined('TREAT_SUBDOMAINS_AS_INTERNAL') ? (bool)TREAT_SUBDOMAINS_AS_INTERNAL : false;
}

function analytics_host_is_subdomain_of($host, $parent) {
    $host = analytics_clean_host($host);
    $parent = analytics_clean_host($parent);
    return $host !== '' && $parent !== '' && substr($host, -strlen('.' . $parent)) === '.' . $parent;
}

function analytics_is_internal_referrer_host($host, $url) {
    $host = analytics_clean_host($host);
    if ($host === '') return false;

    $own = analytics_clean_host(analytics_domain($url));
    $project = analytics_configured_project_host();

    if ($own !== '' && $host === $own) return true;
    if ($project !== '' && $host === $project) return true;

    if (analytics_treat_subdomains_as_internal()) {
        if ($project !== '' && analytics_host_is_subdomain_of($host, $project)) return true;
        if ($project === '' && $own !== '' && analytics_host_is_subdomain_of($host, $own)) return true;
    }

    return false;
}

function analytics_referrer_info($referrer, $url, $utm, $params = []) {
    $ref = analytics_truncate($referrer, 1200);
    $host = analytics_domain($ref);
    $hasUtm = !empty($utm['source']) || !empty($utm['campaign']) || !empty($utm['medium']);

    if ($host === '') {
        if ($hasUtm) {
            $utmName = !empty($utm['source']) ? $utm['source'] : (!empty($utm['campaign']) ? $utm['campaign'] : 'Kampagne');
            return ['domain' => '', 'type' => 'Kampagne', 'name' => analytics_truncate(trim((string)$utmName), 160)];
        }
        $clickSource = analytics_click_id_source($params);
        if ($clickSource) {
            return ['domain' => '', 'type' => $clickSource['type'], 'name' => $clickSource['name']];
        }
        return ['domain' => '', 'type' => 'Direkt', 'name' => 'Direkt'];
    }

    if (analytics_is_internal_referrer_host($host, $url)) {
        return ['domain' => $host, 'type' => 'Intern', 'name' => 'Intern'];
    }

    $platform = analytics_source_platform($host);
    if ($platform['type'] !== '') {
        return ['domain' => $host, 'type' => $platform['type'], 'name' => $platform['name']];
    }

    if ($hasUtm) {
        $utmName = !empty($utm['source']) ? $utm['source'] : (!empty($utm['campaign']) ? $utm['campaign'] : 'Kampagne');
        return ['domain' => $host, 'type' => 'Kampagne', 'name' => analytics_truncate(trim((string)$utmName), 160)];
    }

    $niceHost = preg_replace('/^www\./', '', $host);
    return ['domain' => $host, 'type' => 'Referral', 'name' => $niceHost];
}

function analytics_source_category($event) {
    $type = isset($event['source_type']) ? trim((string)$event['source_type']) : '';
    $domain = isset($event['referrer_domain']) ? trim((string)$event['referrer_domain']) : '';
    $utmSource = isset($event['utm']['source']) ? trim((string)$event['utm']['source']) : '';
    $utmCampaign = isset($event['utm']['campaign']) ? trim((string)$event['utm']['campaign']) : '';

    $platform = analytics_source_platform($domain);
    if ($platform['type'] === 'Suche') return 'Suchmaschine';
    if ($platform['type'] === 'Social') return 'Social Media';
    if ($platform['type'] === 'Email') return 'E-Mail';

    if ($type === 'Suche') return 'Suchmaschine';
    if ($type === 'Social') return 'Social Media';
    if ($type === 'Email') return 'E-Mail';
    if ($type === 'Intern') {
        $eventUrl = isset($event['url']) ? (string)$event['url'] : '';
        return analytics_is_internal_referrer_host($domain, $eventUrl) ? 'Intern' : 'Referral';
    }
    if ($type === 'Referral') return 'Referral';
    if ($utmSource !== '' || $utmCampaign !== '' || $type === 'Kampagne') return 'Kampagne';
    if ($type === 'Direkt' || $type === '') return 'Direkt';
    return $type;
}

function analytics_referrer_domain_label($event) {
    $domain = isset($event['referrer_domain']) ? trim((string)$event['referrer_domain']) : '';
    if ($domain === '') return '';

    $eventUrl = isset($event['url']) ? (string)$event['url'] : '';
    if (analytics_is_internal_referrer_host($domain, $eventUrl)) return '';

    $domain = analytics_clean_host($domain);
    return $domain ?: '';
}

function analytics_nice_campaign_name($value) {
    $value = trim((string)$value);
    if ($value === '') return '';
    $value = str_replace(['_', '-'], ' ', $value);
    $value = preg_replace('/\s+/', ' ', $value);
    return function_exists('mb_convert_case') ? mb_convert_case($value, MB_CASE_TITLE, 'UTF-8') : ucwords(strtolower($value));
}

function analytics_recent_source_label($event) {
    $type = isset($event['source_type']) ? trim((string)$event['source_type']) : '';
    $name = isset($event['source_name']) ? trim((string)$event['source_name']) : '';
    $domain = isset($event['referrer_domain']) ? trim((string)$event['referrer_domain']) : '';
    $utmSource = isset($event['utm']['source']) ? analytics_nice_campaign_name($event['utm']['source']) : '';
    $utmCampaign = isset($event['utm']['campaign']) ? analytics_nice_campaign_name($event['utm']['campaign']) : '';

    $platform = analytics_source_platform($domain);
    if ($platform['name'] !== '') return $platform['name'];

    if ($type === 'Direkt' || $name === '' || $name === 'Direkt / Ohne Referrer') return 'Direkt';

    if ($type === 'Kampagne') {
        $label = $utmSource !== '' ? $utmSource : analytics_nice_campaign_name($name);
        if ($utmCampaign !== '' && strtolower($utmCampaign) !== strtolower($label)) {
            return 'Kampagne: ' . $label . ' / ' . $utmCampaign;
        }
        return 'Kampagne: ' . ($label !== '' ? $label : 'Unbenannt');
    }

    return $name;
}

function analytics_should_ignore_event_name($name) {
    $name = trim((string)$name);
    if ($name === '') return false;
    $lower = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtr(strtolower($name), ['Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü']);
    $lower = str_replace('ß', 'ss', $lower);
    $lower = preg_replace('/\s+/', ' ', $lower);
    $closeNames = [
        'klick: schließen',
        'klick: schliessen',
        'click: schließen',
        'click: schliessen',
        'klick: close',
        'click: close',
        'klick: x',
        'click: x',
        'klick: ×',
        'click: ×',
        'schließen',
        'schliessen',
        'close'
    ];
    return in_array($lower, $closeNames, true);
}

function analytics_event_label($name, $type = '') {
    $name = trim((string)$name);
    if ($name === '') $name = (string)$type;
    if ($name === 'click' || $name === 'Click') return 'Klick';
    if ($name === 'formsubmit' || $name === 'Form Submit') return 'Formular gesendet';
    if (strpos($name, 'Click: ') === 0) return 'Klick: ' . substr($name, 7);
    if (strpos($name, 'Outbound: ') === 0) return 'Outbound-Klick: ' . substr($name, 10);
    if ($name === 'Outbound Click') return 'Outbound-Klick';
    return $name;
}

// Lokale Laender-Datenbank (analytics/geo, gebaut mit tools/build_geo_country.php aus DB-IP Lite).
function analytics_geo_country_names() {
    static $names = null;
    if ($names === null) {
        $names = [];
        $meta = json_decode((string)@file_get_contents(__DIR__ . '/geo/countries.json'), true);
        if (is_array($meta) && isset($meta['countries']) && is_array($meta['countries'])) $names = $meta['countries'];
    }
    return $names;
}

function analytics_geo_db_info() {
    $meta = json_decode((string)@file_get_contents(__DIR__ . '/geo/countries.json'), true);
    if (!is_array($meta) || !is_file(__DIR__ . '/geo/country.bin')) return null;
    return ['source' => (string)($meta['source'] ?? ''), 'license' => (string)($meta['license'] ?? ''), 'version' => (string)($meta['version'] ?? '')];
}

// Laendercode zu einem gespeicherten Laendernamen (fuer Flaggen im Dashboard).
// Deutsche Ländernamen für die Anzeige. Gespeichert wird weiter der englische Name plus Ländercode.
const ANALYTICS_COUNTRY_SHORT_NAMES = ['HK' => 'Hongkong', 'MO' => 'Macau', 'CZ' => 'Tschechien'];

function analytics_geo_country_names_de() {
    static $names = null;
    if ($names === null) {
        $names = [];
        $meta = json_decode((string)@file_get_contents(__DIR__ . '/geo/countries.json'), true);
        if (is_array($meta) && isset($meta['countries_de']) && is_array($meta['countries_de'])) $names = $meta['countries_de'];
        // Kurze, geläufige Namen statt der amtlichen Langform.
        foreach (ANALYTICS_COUNTRY_SHORT_NAMES as $code => $short) if (isset($names[$code])) $names[$code] = $short;
    }
    return $names;
}

// Liefert ['code' => 'DE', 'name' => 'Deutschland'] für Anzeige und Export.
// Funktioniert mit Code, englischem oder deutschem Namen (auch für Einträge ohne Code).
function analytics_geo_display_country($name, $code = '') {
    $name = (string)$name;
    $code = strtoupper(trim((string)$code));
    if (!preg_match('/^[A-Z]{2}$/', $code)) $code = analytics_geo_code_for_name($name);
    if ($code === '') return ['code' => '', 'name' => $name];
    $de = analytics_geo_country_names_de();
    return ['code' => $code, 'name' => $de[$code] ?? $name];
}

function analytics_geo_code_for_name($name) {
    static $reverse = null;
    if ($reverse === null) {
        $reverse = [];
        foreach (analytics_geo_country_names_de() as $code => $n) $reverse[strtolower($n)] = $code;
        foreach (analytics_geo_country_names() as $code => $n) $reverse[strtolower($n)] = $code;
        // Frühere Langformen, falls sie irgendwo gespeichert sind.
        $reverse += ['sonderverwaltungszone hongkong' => 'HK', 'sonderverwaltungsregion macau' => 'MO', 'tschechische republik' => 'CZ'];
        // Andere englische Schreibweisen, wie sie der Städte-Dienst (ipwho.is) liefert.
        $reverse += [
            'hong kong' => 'HK', 'macao' => 'MO', 'viet nam' => 'VN', 'czechia' => 'CZ', 'czech republic' => 'CZ',
            'türkiye' => 'TR', 'turkiye' => 'TR', 'turkey' => 'TR', 'korea' => 'KR', 'republic of korea' => 'KR',
            'russian federation' => 'RU', 'united states of america' => 'US', 'iran, islamic republic of' => 'IR',
            'taiwan, province of china' => 'TW', 'syrian arab republic' => 'SY', "lao people's democratic republic" => 'LA',
            'moldova, republic of' => 'MD', 'tanzania, united republic of' => 'TZ', 'brunei darussalam' => 'BN',
            "cote d'ivoire" => 'CI', "côte d'ivoire" => 'CI', 'ivory coast' => 'CI', 'cabo verde' => 'CV',
            'eswatini' => 'SZ', 'north macedonia' => 'MK', 'macedonia' => 'MK', 'myanmar' => 'MM', 'burma' => 'MM',
            'palestine' => 'PS', 'palestine, state of' => 'PS', 'bolivia' => 'BO', 'venezuela' => 'VE',
        ];
    }
    $key = strtolower(trim((string)$name));
    return $reverse[$key] ?? '';
}

// Liefert ['code' => 'DE', 'name' => 'Germany'] oder null. Es verlaesst keine Anfrage den Server.
function analytics_geo_local_country($ip) {
    $packed = @inet_pton((string)$ip);
    if ($packed === false) return null;
    $file = __DIR__ . '/geo/country.bin';
    $fh = @fopen($file, 'rb');
    if (!$fh) return null;
    $head = fread($fh, 12);
    if (strlen($head) !== 12 || substr($head, 0, 4) !== 'QCG1') { fclose($fh); return null; }
    $n4 = unpack('N', substr($head, 4, 4))[1];
    $n6 = unpack('N', substr($head, 8, 4))[1];
    if (strlen($packed) === 4) {
        $key = $packed; $width = 4; $count = $n4; $offset = 12;
    } else {
        // IPv4-gemappte IPv6-Adressen (::ffff:1.2.3.4) wie IPv4 behandeln.
        if (substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $key = substr($packed, 12); $width = 4; $count = $n4; $offset = 12;
        } else {
            $key = substr($packed, 0, 8); $width = 8; $count = $n6; $offset = 12 + $n4 * 6;
        }
    }
    $rec = $width + 2;
    $lo = 0; $hi = $count - 1; $found = null;
    while ($lo <= $hi) {
        $mid = ($lo + $hi) >> 1;
        fseek($fh, $offset + $mid * $rec);
        $row = fread($fh, $rec);
        if (strlen($row) !== $rec) break;
        if (strcmp(substr($row, 0, $width), $key) <= 0) {
            $found = substr($row, $width, 2);
            $lo = $mid + 1;
        } else {
            $hi = $mid - 1;
        }
    }
    fclose($fh);
    if ($found === null || $found === '--') return null;
    $names = analytics_geo_country_names();
    return ['code' => $found, 'name' => $names[$found] ?? $found];
}

// Land kommt aus der lokalen Datenbank. Stadt, Region und Koordinaten gibt es nur, wenn der
// externe Dienst bewusst eingeschaltet ist (ENABLE_GEO_LOOKUP), denn dafuer verlaesst die
// IP-Adresse den Server. Liefert der Dienst einen Ort, kommt auch das Land aus seiner Antwort:
// Beide Quellen ordnen manche Adressen (z. B. iCloud Private Relay, Mobilfunk) verschiedenen
// Ländern zu, und Stadt und Land sollen zusammenpassen ("Köln, Deutschland", nicht "Köln, Belgien").
function analytics_geo_lookup($ip) {
    $geo = ['country' => 'Unbekannt', 'country_code' => '', 'region' => '', 'city' => 'Unbekannt', 'lat' => null, 'lon' => null, 'timezone' => ''];
    if (!analytics_public_ip($ip)) return $geo;
    $local = analytics_geo_local_country($ip);
    if ($local) {
        $geo['country'] = $local['name'];
        $geo['country_code'] = $local['code'];
    }
    if (!analytics_config('ENABLE_GEO_LOOKUP', false)) return $geo;
    $ext = analytics_geo_lookup_external($ip);
    $hasPlace = $ext['city'] !== 'Unbekannt' || $ext['region'] !== '';
    if ($hasPlace) {
        foreach (['region', 'city', 'lat', 'lon', 'timezone'] as $k) $geo[$k] = $ext[$k];
    }
    if (($hasPlace || !$local) && $ext['country'] !== 'Unbekannt') {
        // Den Namen über den Ländercode aus der lokalen Liste nehmen, damit Länder einheitlich
        // (englisch) heißen, auch wenn der Dienst deutsche Namen liefert.
        $code = isset($ext['country_code']) ? strtoupper((string)$ext['country_code']) : '';
        if ($code === '') $code = (string)analytics_geo_code_for_name($ext['country']);
        $names = analytics_geo_country_names();
        if ($code !== '' && isset($names[$code])) {
            $geo['country'] = $names[$code];
            $geo['country_code'] = $code;
        } elseif (!$local) {
            $geo['country'] = $ext['country'];
            $geo['country_code'] = $code;
        }
    }
    return $geo;
}

// Abfrage-URL des externen Dienstes. Bei ipwho.is werden deutsche Ortsnamen angefordert
// ("Köln" statt "Koln") und der Ländercode, damit das Land einheitlich benannt werden kann.
function analytics_geo_provider_url($ip) {
    $url = sprintf((string)analytics_config('GEO_PROVIDER_URL', 'https://ipwho.is/%s?fields=success,country,country_code,region,city,latitude,longitude,timezone'), rawurlencode((string)$ip));
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if ($host === 'ipwho.is' || substr($host, -9) === '.ipwho.is') {
        if (preg_match('/([?&]fields=)([^&]*)/', $url, $m) && !preg_match('/(^|,)country_code(,|$)/', $m[2])) {
            $url = str_replace($m[0], $m[1] . $m[2] . ',country_code', $url);
        }
        if (!preg_match('/[?&]lang=/', $url)) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . 'lang=de';
        }
    }
    return $url;
}

// Manche Einträge enthalten Ortsnamen ohne Umlaute oder auf Englisch ("Koln", "Cologne").
// Für die Anzeige werden die häufigsten Orte im deutschsprachigen Raum korrigiert.
function analytics_geo_display_city($city) {
    static $map = [
        'koln' => 'Köln', 'cologne' => 'Köln', 'dusseldorf' => 'Düsseldorf', 'munchen' => 'München', 'munich' => 'München',
        'nurnberg' => 'Nürnberg', 'nuremberg' => 'Nürnberg', 'monchengladbach' => 'Mönchengladbach', 'osnabruck' => 'Osnabrück',
        'lubeck' => 'Lübeck', 'saarbrucken' => 'Saarbrücken', 'wurzburg' => 'Würzburg', 'gottingen' => 'Göttingen',
        'tubingen' => 'Tübingen', 'furth' => 'Fürth', 'gutersloh' => 'Gütersloh', 'luneburg' => 'Lüneburg', 'lunen' => 'Lünen',
        'gorlitz' => 'Görlitz', 'hanover' => 'Hannover', 'brunswick' => 'Braunschweig',
        'mulheim' => 'Mülheim', 'mulheim an der ruhr' => 'Mülheim an der Ruhr', 'dusseldorf-altstadt' => 'Düsseldorf-Altstadt',
        'bruhl' => 'Brühl', 'hurth' => 'Hürth',
        'lowenich' => 'Löwenich', 'koln-ehrenfeld' => 'Köln-Ehrenfeld', 'koln-deutz' => 'Köln-Deutz', 'koln-mulheim' => 'Köln-Mülheim',
        'zurich' => 'Zürich', 'vienna' => 'Wien', 'sankt polten' => 'Sankt Pölten', 'st. polten' => 'St. Pölten', 'modling' => 'Mödling',
        'boblingen' => 'Böblingen', 'esslingen am neckar' => 'Esslingen am Neckar', 'lorrach' => 'Lörrach', 'nordlingen' => 'Nördlingen',
        'fussen' => 'Füssen', 'bad homburg vor der hohe' => 'Bad Homburg vor der Höhe', 'schwabisch hall' => 'Schwäbisch Hall',
        'schwabisch gmund' => 'Schwäbisch Gmünd', 'munster' => 'Münster',
        'hong kong' => 'Hongkong', 'macao' => 'Macau', 'singapore' => 'Singapur', 'luxembourg' => 'Luxemburg', 'luxembourg city' => 'Luxemburg',
    ];
    $key = strtolower(trim((string)$city));
    return $map[$key] ?? $city;
}

function analytics_geo_lookup_external($ip) {
    $unknown = ['country' => 'Unbekannt', 'region' => '', 'city' => 'Unbekannt', 'lat' => null, 'lon' => null, 'timezone' => ''];
    $cacheFile = analytics_config('GEO_CACHE_FILE', analytics_config('DATA_DIR') . '/geo_cache.json');
    // "de|": Der Schlüssel gilt für Einträge mit deutschen Ortsnamen.
    $key = analytics_hash('geo|de|' . $ip);
    $cache = [];
    if (file_exists($cacheFile)) {
        $raw = @file_get_contents($cacheFile);
        $decoded = json_decode((string)$raw, true);
        if (is_array($decoded)) $cache = $decoded;
    }
    if (isset($cache[$key]) && is_array($cache[$key]) && isset($cache[$key]['expires']) && $cache[$key]['expires'] > time()) {
        return $cache[$key]['value'];
    }
    $url = analytics_geo_provider_url($ip);
    $body = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, (int)ceil((float)analytics_config('GEO_TIMEOUT_SECONDS', 1.6)));
        curl_setopt($ch, CURLOPT_TIMEOUT, (int)ceil((float)analytics_config('GEO_TIMEOUT_SECONDS', 1.6)));
        curl_setopt($ch, CURLOPT_USERAGENT, 'QuietCount/' . QUIETCOUNT_VERSION);
        $body = curl_exec($ch);
        if (PHP_VERSION_ID < 80000) curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $context = stream_context_create(['http' => ['timeout' => (float)analytics_config('GEO_TIMEOUT_SECONDS', 1.6), 'header' => "User-Agent: QuietCount/" . QUIETCOUNT_VERSION . "\r\n"]]);
        $body = @file_get_contents($url, false, $context);
    }
    $geo = $unknown;
    if ($body) {
        $j = json_decode($body, true);
        if (is_array($j) && !empty($j['success'])) {
            $geo = [
                'country' => analytics_truncate(isset($j['country']) ? $j['country'] : 'Unbekannt', 80),
                'country_code' => isset($j['country_code']) && preg_match('/^[A-Za-z]{2}$/', (string)$j['country_code']) ? strtoupper((string)$j['country_code']) : '',
                'region' => analytics_truncate(isset($j['region']) ? $j['region'] : '', 120),
                'city' => analytics_truncate(isset($j['city']) ? $j['city'] : 'Unbekannt', 120),
                'lat' => isset($j['latitude']) ? (float)$j['latitude'] : null,
                'lon' => isset($j['longitude']) ? (float)$j['longitude'] : null,
                'timezone' => analytics_truncate(isset($j['timezone']['id']) ? $j['timezone']['id'] : '', 120),
            ];
        }
    }
    // Antwort des Dienstes 14 Tage merken; eine fehlgeschlagene Anfrage nur eine Stunde, damit ein
    // kurzer Ausfall des Dienstes nicht zwei Wochen lang "Unbekannt" liefert.
    $cache[$key] = ['expires' => time() + ($geo === $unknown ? 3600 : 60 * 60 * 24 * 14), 'value' => $geo];
    if (count($cache) > 5000) {
        $cache = array_slice($cache, -2500, null, true);
    }
    @file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return $geo;
}

function analytics_number($v, $min = null, $max = null) {
    if (!is_numeric($v)) return null;
    $n = (float)$v;
    if ($min !== null && $n < $min) $n = $min;
    if ($max !== null && $n > $max) $n = $max;
    return $n;
}

// Entfernt Fragment (#...) immer und den Query-String (?...), wenn er nicht gespeichert werden soll.
// Tracking-Parameter von Werbe- und Social-Plattformen (Klick-IDs, Kampagnen-Kennungen).
// Sie werden nie mit dem Pfad gespeichert: UTM-Werte landen separat unter "utm", Klick-IDs
// dienen nur der Quellen-Erkennung. Eigene Parameter wie ?q=... bleiben erhalten.
function analytics_is_tracking_param($key) {
    $key = strtolower(trim((string)$key));
    if ($key === '') return false;
    static $exact = [
        'fbclid', 'sfnsn', 'mibextid', 'igshid', 'igsh', 'gclid', 'gclsrc', 'gbraid', 'wbraid', 'dclid',
        'msclkid', 'ttclid', 'twclid', 'li_fat_id', 'yclid', 'srsltid', 'epik',
        'mc_cid', 'mc_eid', '_ga', '_gl', '_hsenc', '_hsmi', '__hssc', '__hstc', '__hsfp', 'hsctatracking',
        'mkt_tok', 'oly_anon_id', 'oly_enc_id', 'vero_id', 'vero_conv', 'rb_clickid', 's_cid', 'wickedid',
    ];
    if (in_array($key, $exact, true)) return true;
    foreach (['utm_', 'pk_', 'mtm_', 'fb_', 'ga_'] as $prefix) {
        if (strpos($key, $prefix) === 0) return true;
    }
    return false;
}

// Entfernt Tracking-Parameter aus einem Query-String ("?a=1&fbclid=..."). Liefert "" oder "?...".
function analytics_strip_tracking_query($query) {
    $query = ltrim((string)$query, "?");
    if ($query === "") return "";
    $keep = [];
    foreach (explode("&", $query) as $pair) {
        if ($pair === "") continue;
        $name = urldecode(explode("=", $pair, 2)[0]);
        if (!analytics_is_tracking_param($name)) $keep[] = $pair;
    }
    return $keep ? "?" . implode("&", $keep) : "";
}

// Bereinigt Pfad oder URL ("/seite?fbclid=...#anker") um Tracking-Parameter, Anker bleibt erhalten.
function analytics_strip_tracking_from_path($path) {
    $path = (string)$path;
    if (strpos($path, "?") === false) return $path;
    $hash = "";
    $hashPos = strpos($path, "#");
    if ($hashPos !== false) {
        $hash = substr($path, $hashPos);
        $path = substr($path, 0, $hashPos);
    }
    $qPos = strpos($path, "?");
    return substr($path, 0, $qPos) . analytics_strip_tracking_query(substr($path, $qPos)) . $hash;
}

// Suche auf der eigenen Website: Parameter, in denen Suchseiten den Suchbegriff übergeben
// (WordPress ?s=, viele andere ?q=, ?search=, ?query= oder ?suche=). Gespeichert wird nur der
// bereinigte Begriff, nie die übrigen Parameter der Adresse.
const ANALYTICS_SEARCH_PARAMS = ['s', 'q', 'search', 'query', 'suche'];
const ANALYTICS_SEARCH_MAX = 80;

function analytics_site_search_enabled() {
    return (bool)analytics_config('SITE_SEARCH', true);
}

// Bereinigt einen Suchbegriff: Steuerzeichen und mehrfache Leerzeichen weg, Kleinbuchstaben, gekürzt.
// E-Mail-Adressen und lange Ziffernfolgen (Telefon-, Kunden- oder Bestellnummern) werden ersetzt,
// damit keine persönlichen Angaben in der Statistik landen.
function analytics_clean_search_term($term) {
    if (is_array($term)) return '';
    $term = (string)$term;
    if (function_exists('mb_check_encoding') && !mb_check_encoding($term, 'UTF-8')) return '';
    $term = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $term);
    $term = preg_replace('/\s+/u', ' ', trim((string)$term));
    if ($term === '' || $term === null) return '';
    $term = function_exists('mb_strtolower') ? mb_strtolower($term, 'UTF-8') : strtolower($term);
    $term = preg_replace('/[^\s@]+@[^\s@]+\.[^\s@]+/u', '[E-Mail]', $term);
    $term = preg_replace('/\+?\d(?:[\s\/().-]*\d){5,}/u', '[Nummer]', $term);
    if (function_exists('mb_substr')) {
        if (mb_strlen($term, 'UTF-8') > ANALYTICS_SEARCH_MAX) $term = rtrim(mb_substr($term, 0, ANALYTICS_SEARCH_MAX, 'UTF-8')) . '…';
    } elseif (strlen($term) > ANALYTICS_SEARCH_MAX) {
        $term = rtrim(substr($term, 0, ANALYTICS_SEARCH_MAX)) . '…';
    }
    return (string)$term;
}

// Suchbegriff aus den Parametern einer Adresse, sonst ''.
function analytics_search_term_from_params($params) {
    if (!is_array($params)) return '';
    $lower = [];
    foreach ($params as $k => $v) $lower[strtolower((string)$k)] = $v;
    foreach (ANALYTICS_SEARCH_PARAMS as $name) {
        if (!isset($lower[$name])) continue;
        $term = analytics_clean_search_term($lower[$name]);
        if ($term !== '') return $term;
    }
    return '';
}

// Suchbegriff eines gespeicherten Seitenaufrufs: Neu erfasste tragen ihn unter "search", ältere
// mit gespeichertem Query-String (TRACK_QUERY_STRING) haben ihn noch im Pfad.
function analytics_event_search_term($e) {
    if (!empty($e['search']) && is_string($e['search'])) return $e['search'];
    $path = (string)($e['path'] ?? '');
    $qPos = strpos($path, '?');
    if ($qPos === false) return '';
    $query = substr($path, $qPos + 1);
    $hashPos = strpos($query, '#');
    if ($hashPos !== false) $query = substr($query, 0, $hashPos);
    parse_str($query, $params);
    return analytics_search_term_from_params($params);
}

// Nimmt die Suchparameter aus einem Pfad ("/?s=preise&seite=2" -> "/?seite=2"). Bei gespeicherten
// Query-Strings stünde sonst jede Suche zusätzlich als eigene Seite in den Listen.
function analytics_strip_search_from_path($path) {
    $path = (string)$path;
    $qPos = strpos($path, '?');
    if ($qPos === false) return $path;
    $hash = '';
    $hashPos = strpos($path, '#', $qPos);
    if ($hashPos !== false) {
        $hash = substr($path, $hashPos);
        $path = substr($path, 0, $hashPos);
    }
    $keep = [];
    foreach (explode('&', substr($path, $qPos + 1)) as $pair) {
        if ($pair === '') continue;
        $name = strtolower(urldecode(explode('=', $pair, 2)[0]));
        if (!in_array($name, ANALYTICS_SEARCH_PARAMS, true)) $keep[] = $pair;
    }
    return substr($path, 0, $qPos) . ($keep ? '?' . implode('&', $keep) : '') . $hash;
}

// Quelle aus Klick-IDs ableiten, wenn kein Referrer mitkam (typisch für In-App-Browser von Instagram/Facebook).
function analytics_click_id_source($params) {
    $has = function ($k) use ($params) { return is_array($params) && isset($params[$k]) && $params[$k] !== ""; };
    if ($has("fbclid") || $has("igshid") || $has("igsh")) return ["type" => "Social", "name" => "Facebook / Instagram"];
    if ($has("ttclid")) return ["type" => "Social", "name" => "TikTok"];
    if ($has("gclid") || $has("gbraid") || $has("wbraid")) return ["type" => "Kampagne", "name" => "Google Ads"];
    if ($has("msclkid")) return ["type" => "Kampagne", "name" => "Microsoft Ads"];
    return null;
}

// Gespeicherte Einträge für Anzeige und Export vereinheitlichen: Pfad bereinigen, "Direkt" mit
// Klick-ID richtig zuordnen, Schreibweisen angleichen.
function analytics_clean_stored_event($e) {
    // Smartphones heißen überall "Mobil", auch wenn ein Eintrag "Mobile" enthält.
    if (($e['device'] ?? '') === 'Mobile') $e['device'] = 'Mobil';
    if (isset($e["geo"]["city"]) && is_string($e["geo"]["city"])) {
        $e["geo"]["city"] = analytics_geo_display_city($e["geo"]["city"]);
    }
    if (isset($e["geo"]["country"]) && is_string($e["geo"]["country"])) {
        $c = analytics_geo_display_country($e["geo"]["country"], $e["geo"]["country_code"] ?? '');
        $e["geo"]["country"] = $c["name"];
        if ($c["code"] !== '') $e["geo"]["country_code"] = $c["code"];
    }
    $original = isset($e["path"]) ? (string)$e["path"] : "";
    if ($original !== "" && strpos($original, "?") !== false) {
        $e["path"] = analytics_strip_tracking_from_path($original);
        // Suchbegriff merken, dann die Suchparameter aus dem Pfad nehmen (siehe analytics_strip_search_from_path).
        if (analytics_site_search_enabled()) {
            if (empty($e["search"]) && ($e["type"] ?? "") === "pageview") {
                $term = analytics_event_search_term($e);
                if ($term !== "") $e["search"] = $term;
            }
            $e["path"] = analytics_strip_search_from_path($e["path"]);
        }
        $type = isset($e["source_type"]) ? (string)$e["source_type"] : "";
        if (($type === "" || $type === "Direkt") && empty($e["referrer_domain"]) && empty($e["utm"]["source"]) && empty($e["utm"]["campaign"])) {
            $qPos = strpos($original, "?");
            $hashPos = strpos($original, "#");
            $query = $hashPos !== false && $hashPos > $qPos ? substr($original, $qPos + 1, $hashPos - $qPos - 1) : substr($original, $qPos + 1);
            parse_str($query, $params);
            $src = analytics_click_id_source($params);
            if ($src) {
                $e["source_type"] = $src["type"];
                $e["source_name"] = $src["name"];
            }
        }
    }
    return $e;
}
function analytics_clean_stored_url($url, $keepQuery) {
    $url = preg_replace('/#.*$/s', '', (string)$url);
    if (!$keepQuery) {
        $url = preg_replace('/\?.*$/s', '', $url);
    } else {
        $url = analytics_strip_tracking_from_path($url);
    }
    return (string)$url;
}

function analytics_normalize_event($payload) {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    $ip = analytics_client_ip();
    $url = isset($payload['url']) ? analytics_truncate($payload['url'], 2000) : '';
    $rawPath = isset($payload['path']) ? analytics_truncate((string)$payload['path'], 300) : analytics_path_from_url($url);
    if ($rawPath === '' || $rawPath[0] !== '/') $rawPath = '/' . ltrim($rawPath, '/');
    $rawPath = preg_replace('/[\r\n\t]/', '', $rawPath);
    $rawPath = preg_replace('/[?#].*$/', '', $rawPath);
    if ($rawPath === '') $rawPath = '/';

    $params = analytics_query_params($url);

    $path = $rawPath;

    if (analytics_config('TRACK_QUERY_STRING', false)) {
        $payloadQuery = isset($payload['query']) ? analytics_truncate((string)$payload['query'], 500) : '';
        if ($payloadQuery === '' && strpos($url, '?') !== false) {
            $partsForQuery = analytics_safe_url_parts($url);
            $payloadQuery = isset($partsForQuery['query']) ? '?' . (string)$partsForQuery['query'] : '';
        }
        $payloadQuery = preg_replace('/[\r\n\t]/', '', $payloadQuery);
        if ($payloadQuery !== '') {
            $path .= analytics_strip_tracking_query($payloadQuery);
        }
    }

    if (analytics_config('TRACK_HASH', true)) {
        $payloadHash = isset($payload['hash']) ? analytics_truncate((string)$payload['hash'], 180) : '';
        if ($payloadHash !== '') {
            if ($payloadHash[0] !== '#') $payloadHash = '#' . ltrim($payloadHash, '#');
            $payloadHash = preg_replace('/[\r\n\t]/', '', $payloadHash);
            if (preg_match('/^#[A-Za-z0-9][A-Za-z0-9_.:-]{1,160}$/', $payloadHash)) {
                $path .= $payloadHash;
            }
        }
    }

    $path = analytics_truncate($path, 300);

    $utm = [
        'source' => analytics_truncate(isset($payload['utm']['source']) ? $payload['utm']['source'] : (isset($params['utm_source']) ? $params['utm_source'] : ''), 160),
        'medium' => analytics_truncate(isset($payload['utm']['medium']) ? $payload['utm']['medium'] : (isset($params['utm_medium']) ? $params['utm_medium'] : ''), 160),
        'campaign' => analytics_truncate(isset($payload['utm']['campaign']) ? $payload['utm']['campaign'] : (isset($params['utm_campaign']) ? $params['utm_campaign'] : ''), 200),
        'term' => analytics_truncate(isset($payload['utm']['term']) ? $payload['utm']['term'] : (isset($params['utm_term']) ? $params['utm_term'] : ''), 200),
        'content' => analytics_truncate(isset($payload['utm']['content']) ? $payload['utm']['content'] : (isset($params['utm_content']) ? $params['utm_content'] : ''), 200),
    ];

    // UTM-Parameter sind oben bereits aus der vollen URL gelesen; gespeichert wird nur die bereinigte Fassung.
    $keepQuery = (bool)analytics_config('TRACK_QUERY_STRING', false);
    $url = analytics_clean_stored_url($url, $keepQuery);
    $ref = isset($payload['referrer']) ? analytics_truncate($payload['referrer'], 1200) : '';
    $ref = analytics_clean_stored_url($ref, $keepQuery);
    $refInfo = analytics_referrer_info($ref, $url, $utm, $params);
    $geo = analytics_geo_lookup($ip);

    $site = analytics_truncate(isset($payload['site']) ? $payload['site'] : 'default', 80);
    if ($site === '') $site = 'default';
    $type = analytics_truncate(isset($payload['type']) ? $payload['type'] : 'pageview', 40);
    $allowedTypes = ['pageview', 'pageleave', 'event', 'click', 'formsubmit', 'error', 'perf', 'heartbeat'];
    if (!in_array($type, $allowedTypes, true)) $type = 'event';

    $sessionRaw = isset($payload['session_id']) ? analytics_truncate($payload['session_id'], 200) : '';
    $visitorRaw = isset($payload['visitor_id']) ? analytics_truncate($payload['visitor_id'], 200) : '';
    // Die IP-Adresse fließt nur in diese tagesbezogene Kennung ein; dauerhaft gleichbleibende Prüfsummen
    // von IP oder Browserkennung werden bewusst nicht gespeichert (siehe analytics_privacy_text).
    $dailyVisitorSeed = $ip . '|' . $ua . '|' . analytics_visitor_day(time(), (string)analytics_config('DASHBOARD_TIMEZONE', 'UTC'));

    $metrics = isset($payload['metrics']) && is_array($payload['metrics']) ? $payload['metrics'] : [];
    $client = isset($payload['client']) && is_array($payload['client']) ? $payload['client'] : [];
    $eventData = isset($payload['event']) && is_array($payload['event']) ? $payload['event'] : [];
    $errorData = isset($payload['error']) && is_array($payload['error']) ? $payload['error'] : [];

    $search = ($type === 'pageview' && analytics_site_search_enabled()) ? analytics_search_term_from_params($params) : '';

    return [
        'id' => bin2hex(random_bytes(8)),
        'ts' => gmdate('c'),
        'site' => $site,
        'type' => $type,
        'url' => $url,
        'path' => $path ?: '/',
        'title' => analytics_truncate(isset($payload['title']) ? $payload['title'] : '', 300),
        'referrer' => $ref,
        'referrer_domain' => $refInfo['domain'],
        'source_type' => $refInfo['type'],
        'source_name' => $refInfo['name'],
        'utm' => $utm,
        'browser' => analytics_detect_browser($ua),
        'os' => analytics_detect_os($ua),
        'device' => analytics_detect_device($ua),
        'geo' => $geo,
        'client' => [
            'language' => analytics_truncate(isset($client['language']) ? $client['language'] : '', 80),
            'timezone' => analytics_truncate(isset($client['timezone']) ? $client['timezone'] : '', 120),
            'screen' => analytics_truncate(isset($client['screen']) ? $client['screen'] : '', 40),
            'viewport' => analytics_truncate(isset($client['viewport']) ? $client['viewport'] : '', 40),
            'color_depth' => analytics_truncate(isset($client['color_depth']) ? $client['color_depth'] : '', 20),
        ],
        'metrics' => [
            'duration' => analytics_number(isset($metrics['duration']) ? $metrics['duration'] : null, 0, 86400),
            'scroll_depth' => analytics_number(isset($metrics['scroll_depth']) ? $metrics['scroll_depth'] : null, 0, 100),
            'load_time' => analytics_number(isset($metrics['load_time']) ? $metrics['load_time'] : null, 0, 120000),
            'fcp' => analytics_number(isset($metrics['fcp']) ? $metrics['fcp'] : null, 0, 120000),
            'lcp' => analytics_number(isset($metrics['lcp']) ? $metrics['lcp'] : null, 0, 120000),
            'cls' => analytics_number(isset($metrics['cls']) ? $metrics['cls'] : null, 0, 10),
            'inp' => analytics_number(isset($metrics['inp']) ? $metrics['inp'] : null, 0, 120000),
        ],
        'event' => [
            'name' => analytics_truncate(isset($eventData['name']) ? $eventData['name'] : '', 180),
            'category' => analytics_truncate(isset($eventData['category']) ? $eventData['category'] : '', 160),
            'label' => analytics_truncate(isset($eventData['label']) ? $eventData['label'] : '', 240),
            'value' => analytics_number(isset($eventData['value']) ? $eventData['value'] : null, null, null),
        ],
        'error' => [
            'message' => analytics_truncate(isset($errorData['message']) ? $errorData['message'] : '', 500),
            'source' => analytics_truncate(isset($errorData['source']) ? $errorData['source'] : '', 500),
            'line' => analytics_number(isset($errorData['line']) ? $errorData['line'] : null, 0, null),
            'column' => analytics_number(isset($errorData['column']) ? $errorData['column'] : null, 0, null),
        ],
        'session_hash' => analytics_hash('session|' . ($sessionRaw !== '' ? $sessionRaw : $dailyVisitorSeed)),
        'visitor_hash' => analytics_hash('visitor|' . ($visitorRaw !== '' ? $visitorRaw : $dailyVisitorSeed)),
        'returning' => !empty($payload['returning']),
        'search' => $search,
    ];
}

// Lässt leere Felder weg (null, leerer Text, false, leere Gruppen), bevor ein Event gespeichert wird.
// Das spart gut ein Viertel Platz und Einlesezeit. Alle Lesestellen behandeln ein fehlendes Feld
// wie ein leeres (?? bzw. empty()), ältere Dateien mit allen Feldern bleiben also lesbar.
// Zahlen bleiben immer erhalten, auch 0.
function analytics_compact_event($event) {
    foreach ($event as $key => $value) {
        if (is_array($value)) {
            $value = analytics_compact_event($value);
            if (!$value) { unset($event[$key]); continue; }
            $event[$key] = $value;
        } elseif ($value === null || $value === '' || $value === false) {
            unset($event[$key]);
        }
    }
    return $event;
}

function analytics_append_event($event) {
    analytics_ensure_data_dir();
    $ts = isset($event['ts']) ? strtotime((string)$event['ts']) : time();
    if ($ts === false) $ts = time();
    $file = analytics_events_file_for_ts($ts);
    $json = json_encode(analytics_compact_event($event), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return @file_put_contents($file, $json . "\n", FILE_APPEND | LOCK_EX) !== false;
}

// Liefert die Events eines Zeitraums einzeln (Generator), statt alle in den Speicher zu laden.
// Die Dateien werden chronologisch gelesen; jedes Event bekommt '_t' (Unix-Zeit).
// Zeilen außerhalb des Zeitraums werden über den ts-String verworfen, ohne JSON zu dekodieren.
// Nur collect.php schreibt in die Monatsdateien, und zwar mit der Uhrzeit des Aufrufs: Die Zeilen
// stehen also bis auf Sekunden zeitlich sortiert. Große Dateien werden deshalb nicht von vorn
// gelesen, sondern ab der Stelle kurz vor Beginn des Zeitraums, und nach seinem Ende abgebrochen,
// jeweils mit ANALYTICS_SORT_TOLERANCE Sekunden Abstand.
function analytics_iter_events($fromTs = null, $toTs = null) {
    // Dateiliste sofort bestimmen, nicht erst beim ersten Lesen (der Aufrufer kann die Zeitzone umstellen).
    analytics_ensure_data_dir();
    return analytics_iter_event_files(analytics_event_files_for_range($fromTs, $toTs), $fromTs, $toTs);
}

const ANALYTICS_SORT_TOLERANCE = 3600;
const ANALYTICS_SEEK_MIN_BYTES = 1048576;

// UTC-Zeitstempel einer Zeile im Format des Collectors ('YYYY-MM-DDTHH:MM:SS'), sonst null.
function analytics_line_ts($line) {
    $pos = strpos($line, '"ts":"');
    if ($pos === false) return null;
    $tsStr = substr($line, $pos + 6, 25);
    return strlen($tsStr) === 25 && substr($tsStr, 19) === '+00:00' ? substr($tsStr, 0, 19) : null;
}

// Binärsuche in einer zeitlich sortierten Datei: Eine Zeilengrenze, vor der nur Zeilen vor $targetStr
// liegen. Hat eine geprüfte Zeile ein anderes Format, wird vorsichtshalber von vorn gelesen (0).
function analytics_seek_offset($fh, $size, $targetStr) {
    $lo = 0;
    $hi = $size;
    while ($hi - $lo > 65536) {
        $mid = intdiv($lo + $hi, 2);
        fseek($fh, $mid);
        fgets($fh);
        $line = fgets($fh);
        if ($line === false) { $hi = $mid; continue; }
        $ts = analytics_line_ts($line);
        if ($ts === null) return 0;
        if ($ts < $targetStr) $lo = $mid; else $hi = $mid;
    }
    return $lo;
}

function analytics_iter_event_files($files, $fromTs, $toTs) {
    $fromStr = $fromTs !== null ? gmdate('Y-m-d\TH:i:s', (int)$fromTs) : null;
    $toStr = $toTs !== null ? gmdate('Y-m-d\TH:i:s', (int)$toTs) : null;
    $seekStr = $fromTs !== null ? gmdate('Y-m-d\TH:i:s', (int)$fromTs - ANALYTICS_SORT_TOLERANCE) : null;
    $stopStr = $toTs !== null ? gmdate('Y-m-d\TH:i:s', (int)$toTs + ANALYTICS_SORT_TOLERANCE) : null;
    foreach ($files as $file) {
        if (!file_exists($file) || filesize($file) === 0) continue;
        $fh = fopen($file, 'r');
        if (!$fh) continue;
        $size = (int)filesize($file);
        $sorted = preg_match('/^events-\d{4}-\d{2}\.ndjson$/', basename($file)) === 1;
        if ($sorted && $seekStr !== null && $size >= ANALYTICS_SEEK_MIN_BYTES) {
            $offset = analytics_seek_offset($fh, $size, $seekStr);
            fseek($fh, $offset);
            if ($offset > 0) fgets($fh);
        }
        while (($line = fgets($fh)) !== false) {
            if (trim($line) === '') continue;
            // Schnellprüfung nur für das vom Collector geschriebene UTC-Format.
            $prefix = analytics_line_ts($line);
            if ($prefix !== null) {
                if ($fromStr !== null && $prefix < $fromStr) continue;
                if ($toStr !== null && $prefix > $toStr) {
                    if ($sorted && $prefix > $stopStr) break;
                    continue;
                }
            }
            $event = json_decode($line, true);
            if (!is_array($event) || empty($event['ts'])) continue;
            $t = strtotime((string)$event['ts']);
            if ($t === false) continue;
            if ($fromTs !== null && $t < $fromTs) continue;
            if ($toTs !== null && $t > $toTs) continue;
            $event['_t'] = $t;
            yield $event;
        }
        fclose($fh);
    }
}

// ---------- Letzte Besuche ----------
// Die Karte "Letzte Besuche" zeigt je Besuch eine Zeile mit Einstiegs- und letzter Seite und auf Klick
// den Weg durch die Seiten; zuerst die fünf neuesten, auf Wunsch alle gelieferten. Jeder Zwischenstand
// merkt sich dafür die neuesten Besuche und
// zusätzlich alle Besuche am Rand seines Zeitraums, damit ein Besuch über Mitternacht oder ein
// Monatsende beim Zusammenfügen wieder vollständig wird (wie bei den Kennzahlen).
const ANALYTICS_RECENT_VISITS = 25;
const ANALYTICS_VISIT_STEPS = 20;

function analytics_visit_step(&$steps, $sid, $step) {
    if (!isset($steps[$sid])) $steps[$sid] = ['s' => [], 'more' => 0];
    $steps[$sid]['s'][] = $step;
    if (count($steps[$sid]['s']) > ANALYTICS_VISIT_STEPS) {
        array_shift($steps[$sid]['s']);
        $steps[$sid]['more']++;
    }
}

// Reihenfolge: Zuletzt aktive Seite zuerst; bei Gleichstand fest, damit Zwischenspeicher und
// Rechnung ohne ihn dasselbe Ergebnis liefern.
function analytics_visit_cmp($sa, $a, $sb, $b) {
    return (($b['last'] ?? 0) <=> ($a['last'] ?? 0)) ?: (($b['first'] ?? 0) <=> ($a['first'] ?? 0)) ?: strcmp((string)$sa, (string)$sb);
}

// Behält die neuesten Besuche mit Seitenaufruf und alle Besuche, deren Kennung in $keep steht.
function analytics_visits_trim($visits, $keep = []) {
    $top = [];
    foreach ($visits as $sid => $v) if (($v['pv'] ?? 0) > 0) $top[(string)$sid] = $v;
    uksort($top, function ($x, $y) use ($top) { return analytics_visit_cmp($x, $top[$x], $y, $top[$y]); });
    $out = array_slice($top, 0, ANALYTICS_RECENT_VISITS, true);
    foreach ($keep as $sid => $unused) {
        if (isset($visits[$sid]) && !isset($out[$sid])) $out[$sid] = $visits[$sid];
    }
    return $out;
}

// Zwei Teile desselben Besuchs ($a der frühere) zu einem zusammenfügen.
function analytics_visit_join($a, $b) {
    $out = $a;
    if ($a['first'] === null) { $out['first'] = $b['first']; $out['entry'] = $b['entry']; $out['meta'] = $b['meta']; }
    if ($b['last'] !== null) { $out['last'] = $b['last']; $out['exit'] = $b['exit']; }
    $out['pv'] = $a['pv'] + $b['pv'];
    $out['dur'] = $a['dur'] + $b['dur'];
    $out['vt'] = analytics_visit_time_join($a['vt'], $b['vt']);
    $out['g'] = $a['g'] | $b['g'];
    $steps = array_merge($a['steps'], $b['steps']);
    $drop = max(0, count($steps) - ANALYTICS_VISIT_STEPS);
    $out['steps'] = array_slice($steps, $drop);
    $out['more'] = $a['more'] + $b['more'] + $drop;
    return $out;
}

function analytics_visit_meta($first) {
    if (!is_array($first)) return null;
    $country = $first['geo']['country'] ?? 'Unbekannt';
    return [
        'source' => analytics_recent_source_label($first),
        'country' => $country,
        'country_code' => (string)analytics_geo_code_for_name($country),
        'city' => $first['geo']['city'] ?? 'Unbekannt',
        'device' => $first['device'] ?? 'Unbekannt',
        'browser' => $first['browser'] ?? 'Unbekannt',
    ];
}

// Beschriftung eines Ereignisses im Weg durch die Seiten, oder '' (wird nicht gezeigt).
function analytics_visit_event_label($type, $name, $li) {
    if ($li) {
        if ($li['kind'] === 'outbound') return 'Link zu ' . $li['name'];
        if ($li['kind'] === 'downloads') return 'Download: ' . $li['name'];
        return $li['name'];
    }
    if (analytics_should_ignore_event_name($name)) return '';
    // Einfache Klicks ("Klick: Menü") wären zu viele; Klicks mit eigenem Namen zählen.
    if ($type === 'click' && ($name === 'Klick' || strpos($name, 'Klick: ') === 0)) return '';
    return $name;
}

// Laufender Mittelwert ohne alle Einzelwerte zu speichern: [Summe, Anzahl].
function analytics_acc_add(&$acc, $value) {
    if (!is_numeric($value)) return;
    $acc[0] += (float)$value;
    $acc[1]++;
}

// Pause, nach der eine Sitzung als beendet gilt (Sekunden).
const ANALYTICS_SESSION_GAP = 1800;
// Abstand zum Rand eines Monats, in dem Besuche für das Zusammenfügen gemerkt werden.
const ANALYTICS_SESSION_EDGE = 3600;

// Sichtbare Zeit eines Besuchs aus den Abständen seiner Signale (Seitenaufruf, Herzschlag, Klick,
// Verlassen). Gezählt wird, solange die Seite zu sehen war: Der Abstand nach einem „Seite verlassen“
// (Tab im Hintergrund, Bildschirm aus) zählt nicht, bis auf die Sekunden, die das nächste Signal selbst
// als sichtbar meldet. Abstände über 30 Minuten zählen nie. Der Zwischenstand lässt sich über die Grenze
// zweier Zeiträume zusammenfügen: a0/a1 = erstes/letztes Signal, c0 = vom ersten Signal gemeldete
// sichtbare Sekunden, l1 = letztes Signal war ein Verlassen, vis = Summe in Sekunden.
function analytics_visit_time_blank() {
    return ['a0' => null, 'c0' => 0, 'a1' => null, 'l1' => false, 'vis' => 0];
}

// $seen: Sekunden, die die Seite laut Tracker vor diesem Signal sichtbar war (Herzschlag, Verlassen).
function analytics_visit_time_add(&$x, $t, $type, $seen = null) {
    $credit = (($type === 'heartbeat' || $type === 'pageleave') && is_numeric($seen)) ? max(0, (float)$seen) : 0;
    $leave = $type === 'pageleave';
    if ($x['a0'] === null) {
        $x['a0'] = $t; $x['c0'] = $credit; $x['a1'] = $t; $x['l1'] = $leave;
        return;
    }
    $gap = $t - $x['a1'];
    if ($gap < 0) return;
    if ($gap > 0 && $gap <= ANALYTICS_SESSION_GAP) $x['vis'] += $x['l1'] ? min($gap, $credit) : $gap;
    $x['a1'] = $t;
    $x['l1'] = $leave;
}

// Zwei Teile desselben Besuchs zusammenfügen ($a der frühere); beide mit den Feldern von oben.
function analytics_visit_time_join($a, $b) {
    $out = ['a0' => $a['a0'], 'c0' => $a['c0'], 'a1' => $a['a1'], 'l1' => $a['l1'], 'vis' => $a['vis']];
    if ($b['a0'] === null) return $out;
    if ($a['a0'] === null) return ['a0' => $b['a0'], 'c0' => $b['c0'], 'a1' => $b['a1'], 'l1' => $b['l1'], 'vis' => $b['vis']];
    $gap = $b['a0'] - $a['a1'];
    $out['vis'] = $a['vis'] + $b['vis'];
    if ($gap > 0 && $gap <= ANALYTICS_SESSION_GAP) $out['vis'] += $a['l1'] ? min($gap, $b['c0']) : $gap;
    if ($b['a1'] >= $a['a1']) { $out['a1'] = $b['a1']; $out['l1'] = $b['l1']; }
    return $out;
}

function analytics_acc_avg($acc) {
    return $acc[1] > 0 ? $acc[0] / $acc[1] : null;
}

// Nur die Felder des ersten Pageviews einer Session, die die Auswertung braucht.
function analytics_slim_event($e) {
    return [
        'url' => isset($e['url']) ? analytics_clean_stored_url($e['url'], false) : '',
        'geo' => [
            'country' => $e['geo']['country'] ?? 'Unbekannt',
            'city' => $e['geo']['city'] ?? 'Unbekannt',
            'region' => $e['geo']['region'] ?? 'Unbekannt',
        ],
        'browser' => $e['browser'] ?? 'Unbekannt',
        'os' => $e['os'] ?? 'Unbekannt',
        'device' => $e['device'] ?? 'Unbekannt',
        'client' => [
            'screen' => $e['client']['screen'] ?? 'Unbekannt',
            'language' => $e['client']['language'] ?? 'Unbekannt',
        ],
        'source_type' => $e['source_type'] ?? '',
        'source_name' => $e['source_name'] ?? '',
        'referrer_domain' => $e['referrer_domain'] ?? '',
        'utm' => [
            'source' => $e['utm']['source'] ?? '',
            'medium' => $e['utm']['medium'] ?? '',
            'campaign' => $e['utm']['campaign'] ?? '',
        ],
    ];
}

function analytics_inc(&$arr, $key, $amount = 1) {
    $key = (string)$key;
    if ($key === '') $key = 'Unbekannt';
    if (!isset($arr[$key])) $arr[$key] = 0;
    $arr[$key] += $amount;
}

// Ausgehende Links, Downloads, E-Mail- und Telefon-Klicks. Erkennt die Kategorien des Trackers
// und, rückwirkend, ältere Klicks anhand von Name und Ziel (z. B. "Klick: mailto:…").
const ANALYTICS_DOWNLOAD_EXT = 'pdf|zip|rar|7z|gz|tgz|tar|dmg|exe|msi|pkg|apk|ipa|iso|doc|docx|xls|xlsx|ppt|pptx|odt|ods|odp|csv|txt|rtf|epub|mobi|mp3|wav|m4a|mp4|mov|avi|webm|ics|vcf|key|numbers|pages|svg|psd|ai|eps|json|xml';

function analytics_download_name($target) {
    $target = trim((string)$target);
    if ($target === '' || preg_match('/\s/', $target)) return '';
    $path = (string)(parse_url($target, PHP_URL_PATH) ?? '');
    if (!preg_match('/\.(' . ANALYTICS_DOWNLOAD_EXT . ')$/i', $path)) return '';
    $base = rawurldecode(basename($path));
    return $base !== '' ? analytics_truncate($base, 120) : '';
}

function analytics_link_info($e) {
    $type = $e['type'] ?? '';
    if ($type !== 'click' && $type !== 'event') return null;
    $ev = isset($e['event']) && is_array($e['event']) ? $e['event'] : [];
    $cat = (string)($ev['category'] ?? '');
    $name = (string)($ev['name'] ?? '');
    $label = trim((string)($ev['label'] ?? ''));
    $lower = strtolower($label);
    if ($cat === 'E-Mail' || strpos($lower, 'mailto:') === 0) {
        $addr = $cat === 'E-Mail' && strpos($name, 'E-Mail: ') === 0 ? substr($name, 8) : substr($label, 7);
        $addr = strtolower(trim(rawurldecode(strtok($addr, '?') ?: '')));
        return ['kind' => 'contacts', 'name' => 'E-Mail: ' . ($addr !== '' ? $addr : 'unbekannt')];
    }
    if ($cat === 'Telefon' || strpos($lower, 'tel:') === 0) {
        $num = $cat === 'Telefon' && strpos($name, 'Telefon: ') === 0 ? substr($name, 9) : substr($label, 4);
        $num = trim(preg_replace('/[^0-9+*#]/', '', rawurldecode($num)));
        return ['kind' => 'contacts', 'name' => 'Telefon: ' . ($num !== '' ? $num : 'unbekannt')];
    }
    if ($cat === 'Download') {
        $file = strpos($name, 'Download: ') === 0 ? trim(substr($name, 10)) : analytics_download_name($label);
        return ['kind' => 'downloads', 'name' => $file !== '' ? $file : 'Datei'];
    }
    if ($type !== 'click') return null;
    $file = analytics_download_name($label);
    if ($file !== '') return ['kind' => 'downloads', 'name' => $file];
    if ($cat === 'Outbound-Klick' || strpos($name, 'Outbound: ') === 0) {
        $host = strpos($name, 'Outbound: ') === 0 ? substr($name, 10) : (string)(parse_url($label, PHP_URL_HOST) ?? '');
        $host = preg_replace('/^www\./i', '', strtolower(trim($host)));
        return ['kind' => 'outbound', 'name' => $host !== '' ? $host : 'unbekannt'];
    }
    return null;
}

// Seitenaufrufe, die der Tracker als "nicht gefunden" (404) gemeldet hat.
function analytics_is_not_found($e) {
    return ($e['type'] ?? '') === 'pageview' && (($e['event']['category'] ?? '') === '404');
}

// Herkunft eines 404-Aufrufs: Interne Seite (kaputter Link auf der eigenen Website), andere Website oder direkt.
function analytics_not_found_source($e) {
    $ref = (string)($e['referrer'] ?? '');
    if ($ref === '') return 'Direkt / unbekannt';
    $refHost = strtolower((string)(parse_url($ref, PHP_URL_HOST) ?? ''));
    $ownHost = strtolower((string)(parse_url((string)($e['url'] ?? ''), PHP_URL_HOST) ?? ''));
    $refHost = preg_replace('/^www\./', '', $refHost);
    if ($refHost !== '' && $refHost === preg_replace('/^www\./', '', $ownHost)) {
        $p = (string)(parse_url($ref, PHP_URL_PATH) ?? '/');
        return 'Intern: ' . ($p !== '' ? $p : '/');
    }
    return $refHost !== '' ? $refHost : 'Direkt / unbekannt';
}

function analytics_not_found_top($counter, $sources, $limit = 10) {
    $best = [];
    foreach ($sources as $key => $n) {
        $parts = explode("\t", (string)$key, 2);
        if (count($parts) < 2) continue;
        if (!isset($best[$parts[0]]) || $n > $best[$parts[0]][1]) $best[$parts[0]] = [$parts[1], (int)$n];
    }
    $out = [];
    foreach (analytics_top($counter, $limit) as $row) {
        $row['source'] = $best[$row['label']][0] ?? '';
        $out[] = $row;
    }
    return $out;
}

function analytics_top($counter, $limit = 10) {
    $out = [];
    foreach ($counter as $label => $value) $out[] = ['label' => (string)$label, 'value' => (int)$value];
    // Bei gleicher Anzahl alphabetisch, damit die Reihenfolge immer gleich bleibt (auch mit Zwischenspeicher).
    usort($out, function ($a, $b) { return ($b['value'] <=> $a['value']) ?: strcmp($a['label'], $b['label']); });
    return array_slice($out, 0, $limit);
}

// ---------- Teilen-Link ----------
// Ein geheimer Link (dashboard?share=...) zeigt das Dashboard ohne Passwort, nur zum Lesen.
// Der Schlüssel steht in config.php; ein neuer Schlüssel oder ein leerer Wert macht alte Links ungültig.
function analytics_share_token() {
    $token = defined('SHARE_TOKEN') ? (string)SHARE_TOKEN : '';
    return preg_match('/^[a-f0-9]{32,64}$/', $token) ? $token : '';
}

function analytics_share_valid($given) {
    $token = analytics_share_token();
    return $token !== '' && is_string($given) && hash_equals($token, $given);
}

// ---------- Kurzfassung für das WordPress-Plugin ----------
// Das Plugin auf demselben Server zeigt die Zahlen von heute an. Es weist sich mit einer Signatur aus,
// die nur bilden kann, wer config.php lesen darf (SECRET_SALT), also wer ohnehin an die Daten käme.
// Sie gilt fünf Minuten und nur für diese Kurzfassung, nicht für das Dashboard.
function analytics_summary_signature($ts) {
    return hash_hmac('sha256', 'summary|' . (int)$ts, (string)analytics_config('SECRET_SALT', ''));
}

function analytics_summary_valid($given, $now = null) {
    $salt = (string)analytics_config('SECRET_SALT', '');
    if (strlen($salt) < 16 || in_array($salt, ['change-me', 'bitte-durch-setup-ersetzen'], true)) return false;
    if (!is_string($given) || !preg_match('/^(\d{9,11})\.([a-f0-9]{64})$/', $given, $m)) return false;
    if (abs(($now ?? time()) - (int)$m[1]) > 300) return false;
    return hash_equals(analytics_summary_signature($m[1]), $m[2]);
}

// Besucher, Besuche und Seitenaufrufe von heute (eingestellte Zeitzone) und der Zeitpunkt des letzten Besuchs.
function analytics_summary() {
    $tz = (string)analytics_config('DASHBOARD_TIMEZONE', 'UTC');
    $zone = @timezone_open($tz) ?: timezone_open('UTC');
    $tz = $zone->getName();
    $now = time();
    $from = (new DateTimeImmutable('@' . $now))->setTimezone($zone)->setTime(0, 0, 0)->getTimestamp();
    $out = analytics_stats_output(analytics_stats_for_range($from, $now, $tz, 'day', [], analytics_goals()), $from, $now, false, $tz);
    $last = null;
    if (!empty($out['recent'][0]['time'])) {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', (string)$out['recent'][0]['time'], $zone);
        if ($dt) $last = $dt->getTimestamp();
    }
    return [
        'version' => QUIETCOUNT_VERSION,
        'visitors' => (int)($out['kpis']['visitors'] ?? 0),
        'visits' => (int)($out['kpis']['sessions'] ?? 0),
        'pageviews' => (int)($out['kpis']['pageviews'] ?? 0),
        'last_visit' => $last,
        'now' => $now,
    ];
}

// ---------- Wochenbericht ----------
// Jeden Montag ab 8 Uhr (Zeitzone des Dashboards) eine Mail mit den Zahlen der Vorwoche, Montag bis Sonntag.
// Ohne Cronjob: Der erste Tracker-Aufruf nach dem Termin verschickt den Bericht, nachdem die Antwort an den
// Besucher schon raus ist. Versand über das Mailprogramm des Servers, ohne Mailkonto. Eine Sperre und
// data/report-state.json sorgen dafür, dass jede Woche höchstens einmal rausgeht. Verpasste Wochen werden
// nicht nachgeschickt. Die Zahlen kommen aus derselben Berechnung wie im Dashboard, nie aus Beispieldaten.
const ANALYTICS_REPORT_HOUR = 8;
const ANALYTICS_REPORT_MAX_RECIPIENTS = 5;
const ANALYTICS_REPORT_RETRY_SECONDS = 3600;
const ANALYTICS_REPORT_MAX_ATTEMPTS = 2;
const ANALYTICS_REPORT_TEST_PAUSE = 60;

// Bewusst streng: Nur gewöhnliche Adressen, ohne Leerzeichen, Zeilenumbrüche oder Sonderzeichen, die in
// Mail-Kopfzeilen oder beim Aufruf von sendmail etwas anrichten könnten.
function analytics_report_clean_address($address) {
    $address = strtolower(trim((string)$address));
    if (strlen($address) > 254) return '';
    return preg_match('/^[a-z0-9._%+][a-z0-9._%+-]*@[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\.[a-z]{2,}$/', $address) ? $address : '';
}

// Eingabe aus dem Formular: Adressen getrennt durch Komma, Semikolon, Leerzeichen oder Zeilenumbruch.
function analytics_report_parse_recipients($text) {
    $valid = [];
    $invalid = [];
    foreach (preg_split('/[\s,;]+/', (string)$text, -1, PREG_SPLIT_NO_EMPTY) as $part) {
        $clean = analytics_report_clean_address($part);
        if ($clean === '') $invalid[] = $part;
        elseif (!in_array($clean, $valid, true)) $valid[] = $clean;
    }
    return [$valid, $invalid];
}

function analytics_report_recipients() {
    $list = analytics_config('REPORT_RECIPIENTS', []);
    $out = [];
    foreach (is_array($list) ? $list : [] as $address) {
        $clean = analytics_report_clean_address($address);
        if ($clean !== '' && !in_array($clean, $out, true)) $out[] = $clean;
    }
    return array_slice($out, 0, ANALYTICS_REPORT_MAX_RECIPIENTS);
}

function analytics_report_enabled() {
    return (bool)analytics_config('REPORT_ENABLED', false) && analytics_report_recipients() !== [];
}

// Absender: Eine Adresse der eigenen Domain landet seltener im Spam. Ein Postfach muss es dafür nicht geben.
function analytics_report_default_from() {
    $host = analytics_configured_project_host();
    return $host !== '' ? analytics_report_clean_address('quietcount@' . $host) : '';
}

function analytics_report_from() {
    $from = analytics_report_clean_address(analytics_config('REPORT_FROM', ''));
    return $from !== '' ? $from : analytics_report_default_from();
}

function analytics_report_dashboard_url() {
    $url = trim((string)analytics_config('REPORT_DASHBOARD_URL', ''));
    return preg_match('~^https?://[^\s"\'<>]+$~i', $url) ? $url : '';
}

function analytics_report_site() {
    $host = analytics_configured_project_host();
    return $host !== '' ? $host : 'QuietCount';
}

function analytics_report_timezone() {
    $tz = (string)analytics_config('DASHBOARD_TIMEZONE', 'UTC');
    return @timezone_open($tz) ? $tz : 'UTC';
}

function analytics_report_function_usable($name) {
    if (!function_exists($name)) return false;
    $disabled = array_map('trim', explode(',', strtolower((string)ini_get('disable_functions'))));
    return !in_array($name, $disabled, true);
}

// Der direkte Weg zum Mailprogramm des Servers (siehe analytics_report_pipe) steht nur dort offen, wo
// PHP ein Mailprogramm kennt und Programme starten darf.
function analytics_report_pipe_available($command = null) {
    $command = $command !== null ? (string)$command : (string)ini_get('sendmail_path');
    if (trim($command) === '' || DIRECTORY_SEPARATOR === '\\') return false;
    foreach (['popen', 'pclose', 'escapeshellarg'] as $fn) if (!analytics_report_function_usable($fn)) return false;
    return true;
}

function analytics_report_mail_available() {
    return analytics_report_function_usable('mail') || analytics_report_pipe_available();
}

// Sieben Tage ab $fromDate (Y-m-d) in der Zeitzone. Eine Woche mit Zeitumstellung hat 167 oder 169 Stunden.
function analytics_report_range($fromDate, $tz) {
    $zone = new DateTimeZone($tz);
    $start = new DateTimeImmutable($fromDate . ' 00:00:00', $zone);
    $end = $start->modify('+7 days');
    return [
        'from' => $start->getTimestamp(),
        'to' => $end->getTimestamp() - 1,
        'from_date' => $start->format('Y-m-d'),
        'to_date' => $end->modify('-1 day')->format('Y-m-d'),
        'week' => $start->format('o-\WW'),
    ];
}

// Der zuletzt fällige Bericht: Termin ist Montag um 8 Uhr, er umfasst die Woche davor.
// 'next' ist der Termin danach.
function analytics_report_current($now = null, $tz = null) {
    $tz = $tz ?: analytics_report_timezone();
    $zone = new DateTimeZone($tz);
    $local = (new DateTimeImmutable('@' . (int)($now ?? time())))->setTimezone($zone);
    $monday = (new DateTimeImmutable($local->format('Y-m-d') . ' 00:00:00', $zone))->modify('-' . ((int)$local->format('N') - 1) . ' days');
    if ($local < $monday->setTime(ANALYTICS_REPORT_HOUR, 0)) $monday = $monday->modify('-7 days');
    $range = analytics_report_range($monday->modify('-7 days')->format('Y-m-d'), $tz);
    $range['due'] = $monday->setTime(ANALYTICS_REPORT_HOUR, 0)->getTimestamp();
    $range['next'] = $monday->modify('+7 days')->setTime(ANALYTICS_REPORT_HOUR, 0)->getTimestamp();
    return $range;
}

// Für die Testmail: Die letzten sieben vollen Tage bis gestern.
function analytics_report_test_range($now = null, $tz = null) {
    $tz = $tz ?: analytics_report_timezone();
    $local = (new DateTimeImmutable('@' . (int)($now ?? time())))->setTimezone(new DateTimeZone($tz));
    return analytics_report_range($local->modify('-7 days')->format('Y-m-d'), $tz);
}

function analytics_report_state_file() {
    return rtrim((string)analytics_config('DATA_DIR', __DIR__ . '/data'), '/\\') . '/report-state.json';
}

function analytics_report_state() {
    $state = json_decode((string)@file_get_contents(analytics_report_state_file()), true);
    return is_array($state) ? $state : [];
}

function analytics_report_save_state($state) {
    $file = analytics_report_state_file();
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // Nur ein vollständig geschriebener Merker zählt (bei vollem Speicherplatz bleibt die Datei sonst leer oder halb).
    if (!is_string($json) || @file_put_contents($tmp, $json, LOCK_EX) !== strlen($json)) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

// Beim Einschalten zählt die gerade fällige Woche als erledigt: Der erste Bericht kommt am nächsten Montag,
// nicht sofort beim nächsten Besuch. Wie er aussieht, zeigt die Testmail.
function analytics_report_mark_started($now = null) {
    $state = analytics_report_state();
    $cur = analytics_report_current($now);
    if (($state['week'] ?? '') === $cur['week']) return true;
    return analytics_report_save_state(['week' => $cur['week'], 'status' => 'skipped', 'attempts' => 0, 'last_try' => (int)($now ?? time())]
        + array_intersect_key($state, array_flip(['test_at', 'last_sent_at', 'last_sent_week', 'last_sent_to'])));
}

// Fälliger Bericht oder null. Gesendet, übersprungen oder zweimal gescheitert ist erledigt; nach einem
// Fehler gibt es eine Stunde später einen zweiten Versuch.
function analytics_report_due($now = null, $state = null) {
    if (!analytics_report_enabled()) return null;
    $now = (int)($now ?? time());
    $cur = analytics_report_current($now);
    $state = $state ?? analytics_report_state();
    if (($state['week'] ?? '') === $cur['week']) {
        if (in_array($state['status'] ?? '', ['sent', 'skipped'], true)) return null;
        if ((int)($state['attempts'] ?? 0) >= ANALYTICS_REPORT_MAX_ATTEMPTS) return null;
        if ($now - (int)($state['last_try'] ?? 0) < ANALYTICS_REPORT_RETRY_SECONDS) return null;
    }
    return $cur;
}

// Verschickt den fälligen Bericht, falls es einen gibt. Läuft gerade ein anderer Versand, passiert nichts.
function analytics_report_maybe_send($now = null) {
    $now = (int)($now ?? time());
    if (!analytics_report_due($now)) return false;
    $dir = rtrim((string)analytics_config('DATA_DIR', __DIR__ . '/data'), '/\\');
    $lock = @fopen($dir . '/report.lock', 'c');
    if (!$lock) return false;
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return false;
    }
    try {
        $state = analytics_report_state();
        $cur = analytics_report_due($now, $state);
        if (!$cur) return false;
        $attempts = ($state['week'] ?? '') === $cur['week'] ? (int)($state['attempts'] ?? 0) + 1 : 1;
        $keep = array_intersect_key($state, array_flip(['test_at', 'last_sent_at', 'last_sent_week', 'last_sent_to']));
        $base = ['week' => $cur['week'], 'attempts' => $attempts, 'last_try' => $now] + $keep;
        // Noch nie ein Besuch gespeichert: Nichts zu berichten.
        if (!analytics_has_real_events()) {
            analytics_report_save_state(['status' => 'skipped'] + $base);
            return false;
        }
        // Ohne gespeicherten Merker kein Versand. Lässt er sich nicht schreiben (Speicherplatz voll, Ordner
        // schreibgeschützt), wüsste der nächste Aufruf nichts vom Versand und schickte den Bericht noch einmal:
        // bei jedem Besuch eine Mail.
        if (!analytics_report_save_state(['status' => 'sending'] + $base)) return false;
        $result = analytics_report_send(analytics_report_data($cur), analytics_report_recipients());
        if ($result['sent'] > 0) {
            analytics_report_save_state(['status' => 'sent', 'last_sent_at' => $now, 'last_sent_week' => $cur['week'], 'last_sent_to' => $result['sent'],
                'error' => $result['failed'] ? $result['error'] : ''] + $base);
            return true;
        }
        analytics_report_save_state(['status' => 'failed', 'error' => $result['error']] + $base);
        return false;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

// Für collect.php: Erst die Antwort an den Besucher abschließen, dann (einmal pro Woche) den Bericht senden.
function analytics_report_after_response() {
    if (!analytics_report_due()) return;
    @ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    analytics_report_maybe_send();
}

// Geheime Adresse für einen echten Cronjob (optional). Sie sendet nur, wenn ein Bericht fällig ist.
function analytics_report_cron_key() {
    $salt = (string)analytics_config('SECRET_SALT', '');
    return $salt === '' ? '' : substr(hash_hmac('sha256', 'report-cron', $salt), 0, 32);
}

function analytics_report_cron_valid($given) {
    $key = analytics_report_cron_key();
    return $key !== '' && is_string($given) && hash_equals($key, $given);
}

// Testmail an die angegebenen Adressen, höchstens eine pro Minute. $options (from, dashboard_url) gilt
// statt der Werte aus config.php, denn die gerade gespeicherten sind in dieser Anfrage noch nicht geladen.
function analytics_report_send_test($recipients, $now = null, $options = []) {
    $now = (int)($now ?? time());
    $state = analytics_report_state();
    if ($now - (int)($state['test_at'] ?? 0) < ANALYTICS_REPORT_TEST_PAUSE) {
        return ['sent' => 0, 'failed' => [], 'error' => 'Bitte eine Minute warten, bevor du die nächste Testmail sendest.'];
    }
    $state['test_at'] = $now;
    if (!analytics_report_save_state($state)) {
        return ['sent' => 0, 'failed' => [], 'error' => 'Der Daten-Ordner ist nicht beschreibbar, deshalb wurde nichts gesendet.'];
    }
    $data = analytics_report_data(analytics_report_test_range($now), true);
    if (isset($options['dashboard_url'])) $data['dashboard_url'] = (string)$options['dashboard_url'];
    return analytics_report_send($data, $recipients, $options['from'] ?? null);
}

// Zahlen für den Bericht: Zeitraum und die Woche davor, ohne Filter, mit den Zielen aus config.php.
function analytics_report_data($range, $test = false) {
    @set_time_limit(120);
    $tz = analytics_report_timezone();
    $goals = analytics_goals();
    $stats = function ($r) use ($tz, $goals) {
        return analytics_stats_output(analytics_stats_for_range($r['from'], $r['to'], $tz, 'day', [], $goals), $r['from'], $r['to'], false, $tz, 'day', $goals);
    };
    $cur = $stats($range);
    $prev = $stats(analytics_report_range((new DateTimeImmutable($range['from_date'] . ' 12:00:00', new DateTimeZone($tz)))->modify('-7 days')->format('Y-m-d'), $tz));
    $hasPrev = (int)$prev['kpis']['pageviews'] > 0;
    $keys = ['visitors', 'sessions', 'pageviews'];
    $goalRows = [];
    foreach ($cur['goals'] as $i => $g) {
        $goalRows[] = ['name' => (string)$g['name'], 'conversions' => (int)$g['conversions'], 'rate' => (float)$g['rate'],
            'previous' => $hasPrev ? (int)($prev['goals'][$i]['conversions'] ?? 0) : null];
    }
    return [
        'site' => analytics_report_site(),
        'range' => $range,
        'test' => (bool)$test,
        'kpis' => array_map('intval', array_intersect_key($cur['kpis'], array_flip($keys))),
        'previous' => $hasPrev ? array_map('intval', array_intersect_key($prev['kpis'], array_flip($keys))) : null,
        'days' => array_map(function ($row) { return ['date' => $row['date'], 'visitors' => (int)$row['visitors']]; }, $cur['series']),
        'pages' => array_slice($cur['tops']['pages'], 0, 5),
        'referrers' => array_slice($cur['tops']['referrers'], 0, 5),
        'goals' => $goalRows,
        'dashboard_url' => analytics_report_dashboard_url(),
    ];
}

function analytics_report_num($n) {
    return number_format((float)$n, 0, ',', '.');
}

// Veränderung zur Vorwoche in ganzen Prozent, null ohne Vergleichswert.
function analytics_report_delta($cur, $prev) {
    if ($prev === null || (int)$prev <= 0) return null;
    return (int)round(((int)$cur - (int)$prev) / (int)$prev * 100);
}

function analytics_report_delta_text($delta) {
    if ($delta === null) return '';
    return ($delta > 0 ? '+' : ($delta < 0 ? '−' : '±')) . abs($delta) . ' %';
}

function analytics_report_period_label($range) {
    $months = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    [$fy, $fm, $fd] = array_map('intval', explode('-', $range['from_date']));
    [$ty, $tm, $td] = array_map('intval', explode('-', $range['to_date']));
    if ($fy === $ty && $fm === $tm) return "$fd.–$td. {$months[$tm]} $ty";
    if ($fy === $ty) return "$fd. {$months[$fm]} – $td. {$months[$tm]} $ty";
    return "$fd. {$months[$fm]} $fy – $td. {$months[$tm]} $ty";
}

// Seitenpfade, Herkunft und Namen kann jeder über den Tracker einschleusen. In der Mail bleiben sie reiner
// Text: ohne Steuer- und Richtungszeichen, gekürzt, und mit einem unsichtbaren Trenner hinter Punkt, @ und
// Doppelpunkt, damit Mailprogramme daraus keine klickbaren Links machen.
function analytics_report_label($text, $max = 60) {
    $text = (string)preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', (string)$text);
    if (preg_match('/^.{' . ($max + 1) . '}/us', $text) && preg_match('/^.{' . ($max - 1) . '}/us', $text, $m)) $text = $m[0] . '…';
    return (string)preg_replace('/([.@:])/', "$1\u{200B}", $text);
}

// Betreff bleibt jede Woche gleich; die Zahlen stehen in der Vorschauzeile des Postfachs und in der Mail.
function analytics_report_subject($d) {
    return ($d['test'] ? 'Testmail – ' : '') . $d['site'] . ': Dein Wochenbericht';
}

function analytics_report_text($d) {
    $n = "\r\n";
    $week = 'KW ' . (int)substr($d['range']['week'], 6);
    $out = 'QuietCount · Wochenbericht für ' . $d['site'] . $n . analytics_report_period_label($d['range']) . ($d['test'] ? '' : ' (' . $week . ')') . $n . $n;
    if ($d['test']) $out .= 'Testmail: So sieht dein Wochenbericht aus, hier mit den letzten 7 Tagen. Die echten Berichte kommen montags ab 8 Uhr mit den Zahlen der Vorwoche.' . $n . $n;
    foreach (['visitors' => 'Besucher', 'sessions' => 'Besuche', 'pageviews' => 'Seitenaufrufe'] as $key => $label) {
        $delta = analytics_report_delta_text(analytics_report_delta($d['kpis'][$key], $d['previous'][$key] ?? null));
        $out .= str_pad($label, 15) . str_pad(analytics_report_num($d['kpis'][$key]), 9, ' ', STR_PAD_LEFT) . ($delta !== '' ? '   ' . $delta : '') . $n;
    }
    if ($d['previous']) $out .= '(Veränderung zur Vorwoche)' . $n;
    $days = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    $out .= $n . 'Besucher pro Tag' . $n . implode(' · ', array_map(function ($row) use ($days) {
        return $days[(int)date('N', strtotime($row['date'] . ' 12:00:00')) - 1] . ' ' . analytics_report_num($row['visitors']);
    }, $d['days'])) . $n;
    $list = function ($title, $rows, $empty) use ($n) {
        $s = $n . $title . $n;
        if (!$rows) return $s . $empty . $n;
        foreach ($rows as $row) $s .= str_pad(analytics_report_num($row['value']), 8, ' ', STR_PAD_LEFT) . '  ' . analytics_report_label($row['label']) . $n;
        return $s;
    };
    $out .= $list('Top-Seiten (Aufrufe)', $d['pages'], 'Keine Seitenaufrufe.');
    $out .= $list('Herkunft (Besuche)', $d['referrers'], 'Keine Besuche über andere Websites.');
    if ($d['goals']) {
        $out .= $n . 'Ziele' . $n;
        foreach ($d['goals'] as $g) $out .= str_pad(analytics_report_num($g['conversions']), 8, ' ', STR_PAD_LEFT) . '  ' . analytics_report_label($g['name']) . ' (' . number_format($g['rate'], 1, ',', '.') . ' % der Besuche)' . $n;
    }
    if ($d['dashboard_url'] !== '') $out .= $n . 'Dashboard öffnen: ' . $d['dashboard_url'] . $n;
    return $out . $n . '-- ' . $n . 'Nur zusammengefasste Zahlen, keine einzelnen Besuche.' . $n . 'Eingerichtet in QuietCount unter Integration → Teilen & Berichte, dort lässt sich der Bericht auch abschalten.' . $n;
}

function analytics_report_html($d) {
    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
    $week = 'KW ' . (int)substr($d['range']['week'], 6);
    $period = analytics_report_period_label($d['range']);
    $title = $d['test'] ? 'Testmail' : 'Wochenbericht';
    $preheader = analytics_report_num($d['kpis']['visitors']) . ' Besucher, ' . analytics_report_num($d['kpis']['sessions']) . ' Besuche, ' . analytics_report_num($d['kpis']['pageviews']) . ' Seitenaufrufe · ' . $period;
    $o = '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . $h($title . ' ' . $d['site']) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f4f5f8;">'
        . '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">' . $h($preheader) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f5f8;"><tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:14px;border-collapse:separate;font-family:' . $font . ';color:#0b1f3a;">';
    // Kopf: Oben die Marke (das „Q“ 10px vor dem Namen, wie in der Seitenleiste) und rechts kurz, was das ist (Woche oder
    // Testmail). Darunter der Zeitraum als Überschrift und eine Zeile, für welche Website. Die Zeilen stehen untereinander
    // und haben jede die volle Breite, damit auf schmalen Handys nichts nebeneinander um Platz streitet.
    // Das Logo hängt als Bild in der Mail selbst (cid), damit es ohne „Bilder laden“ erscheint und beim Öffnen
    // nichts vom Server geladen wird.
    // Umbrüche nur an sinnvollen Stellen: Ein Zeitraum über zwei Monate bricht nach dem Strich um, sonst höchstens
    // vor dem Monat, und eine Domain üblicher Länge gar nicht.
    $periodHtml = str_replace(' ', '&nbsp;', $h($period));
    $periodHtml = strpos($periodHtml, '–&nbsp;') !== false ? str_replace('–&nbsp;', '– ', $periodHtml) : preg_replace('/&nbsp;/', ' ', $periodHtml, 1);
    // Hinter jedem Punkt der Domain steckt ein unsichtbares Trennzeichen (gegen automatische Links); ohne den Rahmen
    // darf das Mailprogramm dort umbrechen und macht aus „example.com“ zwei Zeilen.
    $site = analytics_report_label($d['site'], 80);
    $siteHtml = strlen(str_replace("\u{200B}", '', $site)) <= 32 ? '<span style="white-space:nowrap;">' . $h($site) . '</span>' : $h($site);
    $o .= '<tr><td bgcolor="#0b1f3a" style="background:#0b1f3a;border-radius:14px 14px 0 0;padding:20px 24px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . (!empty($d['logo_cid']) ? '<td width="42" valign="middle" style="width:42px;padding:0;"><img src="cid:' . $h($d['logo_cid']) . '" width="32" height="32" alt="" style="display:block;width:32px;height:32px;border:0;outline:none;text-decoration:none;"></td>' : '')
        . '<td valign="middle" style="font-family:' . $font . ';font-size:18px;font-weight:700;line-height:32px;color:#ffffff;">QuietCount</td>'
        . '<td align="right" valign="middle" style="font-family:' . $font . ';font-size:13px;line-height:32px;color:#c5cddb;white-space:nowrap;">' . ($d['test'] ? 'Testmail' : str_replace(' ', '&nbsp;', $h($week))) . '</td>'
        . '</tr></table>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
        . '<tr><td style="padding:16px 0 0;font-family:' . $font . ';font-size:20px;font-weight:700;line-height:1.3;color:#ffffff;">' . $periodHtml . '</td></tr>'
        . '<tr><td style="padding:2px 0 0;font-family:' . $font . ';font-size:13px;line-height:1.5;color:#c5cddb;">Wochenbericht für ' . $siteHtml . '</td></tr>'
        . '</table></td></tr>';
    if ($d['test']) {
        $o .= '<tr><td style="padding:16px 24px 0;"><div style="background:#fdf3dc;border:1px solid #f5d896;border-radius:10px;padding:10px 14px;font-size:13px;line-height:1.5;color:#6b4a06;">'
            . 'So sieht dein Wochenbericht aus, hier mit den letzten 7 Tagen. Die echten Berichte kommen montags ab 8 Uhr mit den Zahlen der Vorwoche.</div></td></tr>';
    }
    // Kennzahlen
    $o .= '<tr><td style="padding:20px 18px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>';
    foreach (['visitors' => 'Besucher', 'sessions' => 'Besuche', 'pageviews' => 'Seitenaufrufe'] as $key => $label) {
        $delta = analytics_report_delta($d['kpis'][$key], $d['previous'][$key] ?? null);
        $color = $delta === null || $delta === 0 ? '#5b6475' : ($delta > 0 ? '#1f6b3a' : '#b42318');
        $o .= '<td width="33%" valign="top" style="padding:0 6px;"><div style="background:#f4f5f8;border-radius:10px;padding:12px 14px;">'
            . '<div style="font-size:12px;line-height:1.4;color:#5b6475;">' . $label . '</div>'
            . '<div style="font-size:22px;line-height:1.3;font-weight:700;color:#0b1f3a;">' . analytics_report_num($d['kpis'][$key]) . '</div>'
            . '<div style="font-size:12px;line-height:1.4;color:' . $color . ';">' . ($delta === null ? '&nbsp;' : $h(analytics_report_delta_text($delta))) . '</div></div></td>';
    }
    $o .= '</tr></table>' . ($d['previous'] ? '<div style="padding:6px 6px 0;font-size:12px;color:#6b7385;">Veränderung zur Vorwoche</div>' : '') . '</td></tr>';
    // Besucher pro Tag, als Tabelle, damit es auch in Outlook steht
    $max = max(1, max(array_map(function ($row) { return $row['visitors']; }, $d['days'] ?: [['visitors' => 0]])));
    $days = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    $o .= '<tr><td style="padding:22px 24px 0;"><div style="font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#5b6475;padding-bottom:10px;">Besucher pro Tag</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="table-layout:fixed;"><tr>';
    foreach ($d['days'] as $row) {
        $bar = $row['visitors'] > 0 ? max(3, (int)round($row['visitors'] / $max * 64)) : 2;
        $o .= '<td width="14%" valign="bottom" align="center" height="64" style="height:64px;padding:0 4px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td height="' . $bar . '" bgcolor="' . ($row['visitors'] > 0 ? '#14305a' : '#e5e8ee') . '" style="height:' . $bar . 'px;background:' . ($row['visitors'] > 0 ? '#14305a' : '#e5e8ee') . ';border-radius:4px 4px 0 0;font-size:0;line-height:0;">&nbsp;</td></tr></table></td>';
    }
    $o .= '</tr><tr>';
    foreach ($d['days'] as $row) {
        $o .= '<td align="center" style="padding:6px 2px 0;font-size:12px;line-height:1.3;color:#5b6475;">' . $days[(int)date('N', strtotime($row['date'] . ' 12:00:00')) - 1]
            . '<br><span style="color:#0b1f3a;">' . analytics_report_num($row['visitors']) . '</span></td>';
    }
    $o .= '</tr></table></td></tr>';
    // Listen
    $list = function ($title, $unit, $rows, $empty) use ($h) {
        $s = '<tr><td style="padding:22px 24px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
            . '<tr><td style="font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#5b6475;padding-bottom:6px;">' . $h($title) . '</td>'
            . '<td align="right" style="font-size:12px;color:#6b7385;padding-bottom:6px;">' . $h($unit) . '</td></tr>';
        if (!$rows) return $s . '<tr><td colspan="2" style="border-top:1px solid #e5e8ee;padding:9px 0;font-size:14px;color:#5b6475;">' . $h($empty) . '</td></tr></table></td></tr>';
        foreach ($rows as $row) {
            $s .= '<tr><td style="border-top:1px solid #e5e8ee;padding:9px 12px 9px 0;font-size:14px;line-height:1.4;color:#0b1f3a;word-break:break-word;">' . $h($row[0]) . '</td>'
                . '<td align="right" style="border-top:1px solid #e5e8ee;padding:9px 0;font-size:14px;line-height:1.4;color:#0b1f3a;white-space:nowrap;">' . $h($row[1]) . '</td></tr>';
        }
        return $s . '</table></td></tr>';
    };
    $rows = function ($top) { return array_map(function ($r) { return [analytics_report_label($r['label']), analytics_report_num($r['value'])]; }, $top); };
    $o .= $list('Top-Seiten', 'Aufrufe', $rows($d['pages']), 'Keine Seitenaufrufe.');
    $o .= $list('Herkunft', 'Besuche', $rows($d['referrers']), 'Keine Besuche über andere Websites.');
    if ($d['goals']) {
        $o .= $list('Ziele', 'Conversions', array_map(function ($g) {
            return [analytics_report_label($g['name']), analytics_report_num($g['conversions']) . ' · ' . number_format($g['rate'], 1, ',', '.') . ' %'];
        }, $d['goals']), '');
    }
    if ($d['dashboard_url'] !== '') {
        $o .= '<tr><td align="center" style="padding:26px 24px 4px;"><a href="' . $h($d['dashboard_url']) . '" style="display:inline-block;background:#0b1f3a;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;line-height:1;padding:13px 22px;border-radius:10px;">Dashboard öffnen</a></td></tr>';
    }
    $o .= '<tr><td style="padding:24px 24px 0;font-size:0;line-height:0;">&nbsp;</td></tr></table>'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;font-family:' . $font . ';">'
        . '<tr><td align="center" style="padding:14px 24px 0;font-size:12px;line-height:1.6;color:#5b6475;text-align:center;">'
        // Wortgruppen mit &nbsp; zusammenhalten, damit auf schmalen Bildschirmen kein Wort allein in einer Zeile steht.
        . 'Nur zusammengefasste Zahlen, keine&nbsp;einzelnen&nbsp;Besuche.<br>Eingerichtet in QuietCount unter Integration&nbsp;→&nbsp;Teilen&nbsp;&amp;&nbsp;Berichte, dort&nbsp;lässt&nbsp;sich&nbsp;der&nbsp;Bericht&nbsp;auch&nbsp;abschalten.</td></tr>'
        . '</table></td></tr></table></body></html>';
    return $o;
}

// Mail mit Text- und HTML-Teil. Der Betreff ist als UTF-8 kodiert, in Stücken, die kein Zeichen zerteilen.
// Logo für den Kopf der Mail: Das "Q" aus assets/app-logo.svg, auf seinen Umriss zugeschnitten, als PNG (108 px für 38 px Anzeige).
function analytics_report_logo() {
    $file = __DIR__ . '/assets/mail-logo.png';
    $png = is_file($file) && filesize($file) < 65536 ? (string)@file_get_contents($file) : '';
    return strncmp($png, "\x89PNG\r\n\x1a\n", 8) === 0 ? $png : '';
}

function analytics_report_message($d, $from = null) {
    $subject = analytics_report_subject($d);
    $parts = [];
    $chunk = '';
    foreach (preg_split('//u', $subject, -1, PREG_SPLIT_NO_EMPTY) as $char) {
        if (strlen($chunk . $char) > 45) { $parts[] = $chunk; $chunk = ''; }
        $chunk .= $char;
    }
    if ($chunk !== '') $parts[] = $chunk;
    $encoded = implode(' ', array_map(function ($p) { return '=?UTF-8?B?' . base64_encode($p) . '?='; }, $parts));
    $boundary = 'qc-' . bin2hex(random_bytes(12));
    $from = $from !== null && $from !== '' ? analytics_report_clean_address($from) : analytics_report_from();
    $headers = ['MIME-Version: 1.0', 'Content-Type: multipart/alternative; boundary="' . $boundary . '"', 'Auto-Submitted: auto-generated', 'X-Auto-Response-Suppress: All'];
    if ($from !== '') array_unshift($headers, 'From: QuietCount <' . $from . '>');
    // Das Logo reist als eingebettetes Bild mit (text/html und Bild zusammen in multipart/related).
    // Fehlt die Datei, geht die Mail ohne Logo raus.
    $logo = analytics_report_logo();
    $cid = $logo !== '' ? 'logo.' . bin2hex(random_bytes(8)) . '@quietcount' : '';
    $html = "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
        . quoted_printable_encode(analytics_report_html($cid !== '' ? ['logo_cid' => $cid] + $d : $d));
    if ($cid !== '') {
        $related = 'qcr-' . bin2hex(random_bytes(12));
        $html = "Content-Type: multipart/related; type=\"text/html\"; boundary=\"$related\"\r\n\r\n--$related\r\n" . $html
            . "\r\n--$related\r\nContent-Type: image/png; name=\"quietcount.png\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <$cid>\r\nContent-Disposition: inline; filename=\"quietcount.png\"\r\n\r\n"
            . chunk_split(base64_encode($logo), 76, "\r\n") . "--$related--";
    }
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode(analytics_report_text($d))
        . "\r\n--$boundary\r\n" . $html
        . "\r\n--$boundary--\r\n";
    return ['subject' => $encoded, 'subject_text' => $subject, 'headers' => implode("\r\n", $headers), 'body' => $body, 'from' => $from];
}

// Eine Mail je Empfänger, damit niemand die anderen Adressen sieht. Für die Tests lässt sich der Versand
// über $GLOBALS['analytics_report_mailer'] umleiten.
// Übergibt eine Mail direkt an das Mailprogramm des Servers (sendmail_path), Byte für Byte so, wie es
// mail() von PHP selbst tut. Der Grund für den eigenen Weg: Auf manchen Servern (beobachtet mit PHP 8.5
// unter PHP-FPM) stürzt der PHP-Prozess beim nächsten Aufruf ab, wenn mail() in einem Aufruf lief, der
// vorher viel Speicher bewegt hat, etwa die Berechnung des Berichts. Der nächste Besucher sah dann einmal
// „Service Unavailable“. Über den direkten Weg passiert das nicht.
// Rückgabe: true = angenommen, false = abgelehnt, null = dieser Weg steht hier nicht zur Verfügung.
function analytics_report_pipe($to, $subject, $body, $headers, $from = '', $command = null) {
    $command = trim($command !== null ? (string)$command : (string)ini_get('sendmail_path'));
    if (!analytics_report_pipe_available($command)) return null;
    // Wie mail(): Vom Server erzwungene Zusatzangaben gehen vor, sonst der Absender als Return-Path.
    $forced = trim((string)ini_get('mail.force_extra_parameters'));
    if ($forced !== '') $command .= ' ' . escapeshellcmd($forced);
    elseif ($from !== '') $command .= ' -f' . escapeshellarg($from);
    $pipe = @popen($command, 'w');
    if (!$pipe) return null;
    $data = 'To: ' . $to . "\r\n" . 'Subject: ' . $subject . "\r\n" . ($headers !== '' ? $headers . "\r\n" : '') . "\r\n" . $body . "\r\n";
    $written = @fwrite($pipe, $data);
    $code = pclose($pipe);
    // 75 bedeutet „angenommen, Zustellung später“; mail() wertet das ebenfalls als Erfolg.
    return $written === strlen($data) && ($code === 0 || $code === 75);
}

// Eine Mail an einen Empfänger: Zuerst direkt über das Mailprogramm, sonst über mail() von PHP. Jeweils
// zuerst mit Absender als Return-Path (-f); manche Server lehnen das ab, dann ohne.
function analytics_report_deliver($to, $msg) {
    $direct = $msg['from'] !== '' ? analytics_report_pipe($to, $msg['subject'], $msg['body'], $msg['headers'], $msg['from']) : false;
    if ($direct === false) $direct = analytics_report_pipe($to, $msg['subject'], $msg['body'], $msg['headers']);
    if ($direct === true) return true;
    if (!analytics_report_function_usable('mail')) return false;
    $ok = $msg['from'] !== '' && @mail($to, $msg['subject'], $msg['body'], $msg['headers'], '-f' . $msg['from']);
    if (!$ok) $ok = @mail($to, $msg['subject'], $msg['body'], $msg['headers']);
    return (bool)$ok;
}

function analytics_report_send($d, $recipients, $from = null) {
    $mailer = $GLOBALS['analytics_report_mailer'] ?? null;
    if (!is_callable($mailer) && !analytics_report_mail_available()) {
        return ['sent' => 0, 'failed' => $recipients, 'error' => 'Die Mail-Funktion von PHP ist auf diesem Server abgeschaltet.'];
    }
    if (!$recipients) return ['sent' => 0, 'failed' => [], 'error' => 'Keine Empfänger eingetragen.'];
    $msg = analytics_report_message($d, $from);
    $sent = 0;
    $failed = [];
    foreach ($recipients as $to) {
        if (is_callable($mailer)) {
            $ok = (bool)$mailer($to, $msg['subject'], $msg['body'], $msg['headers'], $msg['from']);
        } else {
            $ok = analytics_report_deliver($to, $msg);
        }
        if ($ok) $sent++;
        else $failed[] = $to;
    }
    return ['sent' => $sent, 'failed' => $failed, 'error' => $failed ? 'Der Server hat die Mail nicht angenommen.' : ''];
}

// Für die Karte auf der Integrationsseite.
function analytics_report_status($now = null) {
    $now = (int)($now ?? time());
    $state = analytics_report_state();
    $cur = analytics_report_current($now);
    $pending = analytics_report_due($now, $state) !== null;
    return [
        'enabled' => analytics_report_enabled(),
        'last_sent_at' => (int)($state['last_sent_at'] ?? 0),
        'last_sent_to' => (int)($state['last_sent_to'] ?? 0),
        'next' => $pending ? $cur['due'] : $cur['next'],
        'pending' => $pending,
        'error' => ($state['week'] ?? '') === $cur['week'] && !empty($state['error']) ? (string)$state['error'] : '',
        'failed' => ($state['week'] ?? '') === $cur['week'] && ($state['status'] ?? '') === 'failed',
    ];
}

// ---------- Ziele ----------
// Ziele stehen in config.php: [['name' => 'Kontakt', 'type' => 'page'|'event', 'value' => '/danke'], ...].
// Ein Seiten-Ziel passt auf genau diese Seite oder, mit * am Ende, auf alle Seiten mit diesem Anfang
// (z. B. /shop/*). Ein Event-Ziel passt auf den Namen, wie er unter "Events & Klicks" steht.
const ANALYTICS_MAX_GOALS = 20;

function analytics_goals() {
    $raw = defined('GOALS') && is_array(GOALS) ? GOALS : [];
    $out = [];
    foreach ($raw as $g) {
        if (!is_array($g)) continue;
        $name = trim((string)($g['name'] ?? ''));
        $type = ($g['type'] ?? '') === 'event' ? 'event' : 'page';
        $value = trim((string)($g['value'] ?? ''));
        if ($name === '' || $value === '') continue;
        $out[] = ['name' => $name, 'type' => $type, 'value' => $value];
        if (count($out) >= ANALYTICS_MAX_GOALS) break;
    }
    return $out;
}

function analytics_goal_matches($goal, $type, $value) {
    if ($goal['type'] !== $type) return false;
    $want = (string)$goal['value'];
    $value = (string)$value;
    if ($type === 'page') {
        if (substr($want, -1) === '*') return strncmp($value, substr($want, 0, -1), strlen($want) - 1) === 0;
        // "/danke" und "/danke/" gelten als dieselbe Seite.
        return ($value === '/' ? '/' : rtrim($value, '/')) === ($want === '/' ? '/' : rtrim($want, '/'));
    }
    // Events: Groß-/Kleinschreibung egal, damit "kontaktformular" auch "Kontaktformular" trifft.
    return strcasecmp($value, $want) === 0 || strcasecmp($value, analytics_event_label($want)) === 0;
}

// Ziel-Bits eines Events: Sein Name wie unter "Events & Klicks" und, bei Links, der Eintrag
// aus den Karten "Ausgehende Links", "Downloads" und "E-Mail & Telefon" (z. B. "Telefon: +49…").
function analytics_event_goal_bits($goals, $e, $name) {
    $bits = analytics_goal_bits($goals, 'event', $name);
    $li = analytics_link_info($e);
    if ($li) $bits |= analytics_goal_bits($goals, 'event', $li['name']);
    return $bits;
}

// Bitmaske der Ziele, die ein Seitenaufruf ('page', Pfad) oder ein Event ('event', Name) erfüllt.
function analytics_goal_bits($goals, $type, $value) {
    $bits = 0;
    foreach ($goals as $i => $g) {
        if (analytics_goal_matches($g, $type, $value)) $bits |= (1 << $i);
    }
    return $bits;
}

// ---------- Filter ----------
// Filter gelten für ganze Sitzungen: "Quelle: Instagram" zeigt alles, was Besucher aus Instagram
// getan haben; "Seite: /preise" alle Sitzungen, in denen /preise aufgerufen wurde.
const ANALYTICS_FILTER_DIMS = ['source', 'referrer', 'country', 'city', 'region', 'browser', 'os', 'device', 'language', 'utm_source', 'utm_medium', 'utm_campaign', 'page', 'entry', 'exit', 'event', 'goal', 'link', 'search'];

// Filter aus der Anfrage, z. B. f_source=Social Media&f_page=/preise. Unbekannte Felder zählen nicht.
function analytics_filters_from_request($get) {
    $out = [];
    foreach (ANALYTICS_FILTER_DIMS as $dim) {
        $key = 'f_' . $dim;
        if (!isset($get[$key]) || !is_string($get[$key])) continue;
        $value = trim($get[$key]);
        if ($value === '' || strlen($value) > 500) continue;
        if ($dim === 'device' && $value === 'Mobile') $value = 'Mobil'; // englische Schreibweise
        $out[$dim] = $value;
    }
    return $out;
}

function analytics_label_or_unknown($value) {
    $value = (string)$value;
    return $value === '' ? 'Unbekannt' : $value;
}

// Wert einer Sitzung für ein Filterfeld, genau so, wie ihn die Listen im Dashboard zeigen.
function analytics_session_dim_value($dim, $first) {
    switch ($dim) {
        case 'source': return analytics_label_or_unknown(analytics_source_category($first));
        case 'referrer': return analytics_referrer_domain_label($first);
        case 'country': return analytics_label_or_unknown($first['geo']['country'] ?? '');
        case 'city': return analytics_label_or_unknown($first['geo']['city'] ?? '');
        case 'region': return analytics_label_or_unknown($first['geo']['region'] ?? '');
        case 'browser': return analytics_label_or_unknown($first['browser'] ?? '');
        case 'os': return analytics_label_or_unknown($first['os'] ?? '');
        case 'device': return analytics_label_or_unknown($first['device'] ?? '');
        case 'language': return analytics_label_or_unknown($first['client']['language'] ?? '');
        case 'utm_source': return (string)($first['utm']['source'] ?? '');
        case 'utm_medium': return strtolower(trim((string)($first['utm']['medium'] ?? '')));
        case 'utm_campaign': return (string)($first['utm']['campaign'] ?? '');
    }
    return '';
}

function analytics_event_session_id($e, $t) {
    return $e['session_hash'] ?? ('session-' . ($e['ip_hash'] ?? '') . '-' . date('Y-m-d', $t));
}

// Erster Durchlauf bei aktiven Filtern: Welche Sitzungen erfüllen alle Filter? Rückgabe: [sid => true].
function analytics_filter_session_ids($events, $filters, $goals, $tz) {
    $origTz = date_default_timezone_get();
    date_default_timezone_set(@timezone_open($tz) ? $tz : 'UTC');
    $goalBit = null;
    if (isset($filters['goal'])) {
        $goalBit = 0;
        foreach ($goals as $i => $g) if ($g['name'] === $filters['goal']) $goalBit = 1 << $i;
    }
    $needPage = isset($filters['page']);
    $needEvent = isset($filters['event']);
    $needLink = isset($filters['link']);
    $needSearch = isset($filters['search']);
    $blank = ['f' => null, 'ft' => null, 'lt' => null, 'entry' => '', 'last' => '', 'page' => false, 'event' => false, 'link' => false, 'search' => false, 'goal' => 0];
    $s = [];
    foreach ($events as $e) {
        $type = $e['type'] ?? '';
        $isEvent = $type === 'event' || $type === 'click' || $type === 'formsubmit';
        if ($type !== 'pageview' && !($isEvent && ($needEvent || $needLink || $goalBit))) continue;
        $e = analytics_clean_stored_event($e);
        $t = isset($e['_t']) ? (int)$e['_t'] : strtotime($e['ts'] ?? '');
        if ($t === false) continue;
        $sid = analytics_event_session_id($e, $t);
        if (!isset($s[$sid])) $s[$sid] = $blank;
        if ($type === 'pageview') {
            $path = $e['path'] ?? '/';
            if ($s[$sid]['ft'] === null || $t < $s[$sid]['ft']) {
                $s[$sid]['ft'] = $t;
                $s[$sid]['f'] = analytics_slim_event($e);
                $s[$sid]['entry'] = $path;
            }
            if ($s[$sid]['lt'] === null || $t >= $s[$sid]['lt']) {
                $s[$sid]['lt'] = $t;
                $s[$sid]['last'] = $path;
            }
            if ($needPage && $path === $filters['page']) $s[$sid]['page'] = true;
            if ($needSearch && analytics_event_search_term($e) === $filters['search']) $s[$sid]['search'] = true;
            if ($goalBit) $s[$sid]['goal'] |= analytics_goal_bits($goals, 'page', $path);
        } else {
            $name = analytics_event_label($e['event']['name'] ?? $type, $type);
            if ($needEvent && $name === $filters['event']) $s[$sid]['event'] = true;
            if ($needLink) {
                $li = analytics_link_info($e);
                if ($li && $li['name'] === $filters['link']) $s[$sid]['link'] = true;
            }
            if ($goalBit) $s[$sid]['goal'] |= analytics_event_goal_bits($goals, $e, $name);
        }
    }
    $ids = [];
    foreach ($s as $sid => $x) {
        if ($x['f'] === null) continue;
        foreach ($filters as $dim => $want) {
            if ($dim === 'page') $hit = $x['page'];
            elseif ($dim === 'event') $hit = $x['event'];
            elseif ($dim === 'link') $hit = $x['link'];
            elseif ($dim === 'search') $hit = $x['search'];
            elseif ($dim === 'goal') $hit = $goalBit && ($x['goal'] & $goalBit);
            elseif ($dim === 'entry') $hit = $x['entry'] === $want;
            elseif ($dim === 'exit') $hit = $x['last'] === $want;
            else $hit = analytics_session_dim_value($dim, $x['f']) === $want;
            if (!$hit) continue 2;
        }
        $ids[$sid] = true;
    }
    date_default_timezone_set($origTz);
    return $ids;
}

// Nur die Events der gefundenen Sitzungen. Läuft innerhalb der Auswertung, die die Zeitzone schon gesetzt hat.
function analytics_filter_by_sessions($events, $ids) {
    foreach ($events as $e) {
        $t = isset($e['_t']) ? (int)$e['_t'] : strtotime($e['ts'] ?? '');
        if ($t === false) continue;
        if (isset($ids[analytics_event_session_id($e, $t)])) yield $e;
    }
}

// ---------- Besuche ohne Lebenszeichen ----------
// Ein echter Besucher meldet sich nach dem Seitenaufruf noch einmal: Beim Verlassen der Seite oder des Tabs,
// alle 30 Sekunden, solange er liest, mit einem Klick oder einer zweiten Seite. Ferngesteuerte Browser, die
// eine Seite laden und hart beendet werden, tun das nie. Solche Besuche zählen nicht mit (abschaltbar unter
// Integration → Konfiguration). Gespeichert bleiben sie; ausgeschaltet ist alles wieder da, auch rückwirkend.
// So lange nach dem Seitenaufruf zählt ein Besuch ohne Lebenszeichen noch mit (der erste Herzschlag
// kommt nach 30 bis 60 Sekunden, das Verlassen sofort).
const ANALYTICS_SILENT_GRACE = 120;

// $set: Nur für Tests, schaltet für den laufenden Aufruf ein oder aus.
function analytics_ignore_silent_visits($set = null) {
    static $override = null;
    if ($set !== null) $override = (bool)$set;
    return $override ?? (bool)analytics_config('IGNORE_SILENT_VISITS', true);
}

// Sitzungen mit genau einem Seitenaufruf und sonst nichts, älter als die Gnadenfrist. Rückgabe: [sid => true].
function analytics_silent_session_ids($events, $tz, $nowTs = null) {
    $nowTs = $nowTs ?? time();
    $origTz = date_default_timezone_get();
    date_default_timezone_set(@timezone_open($tz) ? $tz : 'UTC');
    $s = [];
    foreach ($events as $e) {
        $t = isset($e['_t']) ? (int)$e['_t'] : strtotime($e['ts'] ?? '');
        if ($t === false) continue;
        $sid = analytics_event_session_id($e, $t);
        $type = $e['type'] ?? '';
        if (!isset($s[$sid])) $s[$sid] = [0, false, 0];
        if ($type === 'pageview') {
            $s[$sid][0]++;
            if ($t > $s[$sid][2]) $s[$sid][2] = $t;
        } elseif (in_array($type, ['heartbeat', 'event', 'click', 'formsubmit'], true)) {
            $s[$sid][1] = true;
        } elseif ($type === 'pageleave') {
            // Wer die Seite nach weniger als einer Sekunde verlässt, hat nichts gesehen.
            $d = $e['metrics']['duration'] ?? null;
            if (is_numeric($d) && (float)$d >= 1) $s[$sid][1] = true;
        }
    }
    $ids = [];
    foreach ($s as $sid => $x) {
        if ($x[0] === 1 && !$x[1] && $x[2] < $nowTs - ANALYTICS_SILENT_GRACE) $ids[$sid] = true;
    }
    date_default_timezone_set($origTz);
    return $ids;
}

// Alle Events außer denen der genannten Sitzungen. Läuft innerhalb der Auswertung, die die Zeitzone schon gesetzt hat.
function analytics_without_sessions($events, $ids) {
    foreach ($events as $e) {
        $t = isset($e['_t']) ? (int)$e['_t'] : strtotime($e['ts'] ?? '');
        if ($t === false) continue;
        if (!isset($ids[analytics_event_session_id($e, $t)])) yield $e;
    }
}

// ---------- Besuche ----------
// Ein Besuch ist alles, was ein Besucher ohne mehr als 30 Minuten Pause macht, auch über mehrere Tabs,
// App-Starts oder Treffer aus der Suche hinweg. Der Tracker vergibt seine Sitzungskennung je Tab; ein
// neuer Tab hätte sonst immer einen neuen Besuch begonnen. Zwei Einträge gehören deshalb zum selben
// Besuch, wenn höchstens 30 Minuten dazwischen liegen und die Sitzungskennung (derselbe Tab, hält den
// Besuch auch bei einem Netzwechsel zusammen) oder die Besucherkennung (derselbe Besucher) gleich ist.
// Nach einer längeren Pause beginnt ein neuer Besuch, auch bei gleicher Kennung.
// Die Zuordnung entsteht beim Auswerten, nicht beim Speichern: Sie gilt damit auch für ältere Daten.

// So weit vor einem Zeitraum wird mitgelesen, um zu wissen, welche Besuche an seinem Anfang schon laufen.
// Reicht ein Besuch weiter zurück, greift die nächste Stufe (Sekunden).
const ANALYTICS_VISIT_LOOKBACK = [7200, 43200, 172800];
// Einträge, die einen Besuch fortsetzen. Messwerte und Fehler kommen auch aus Tabs im Hintergrund.
const ANALYTICS_VISIT_ACTIVE = ['pageview' => 1, 'pageleave' => 1, 'event' => 1, 'click' => 1, 'formsubmit' => 1, 'heartbeat' => 1];

function analytics_visit_state() {
    return ['sid' => [], 'vid' => [], 'first' => [], 'last' => [], 'n' => 0];
}

// Besuch zu einem Eintrag (Einträge in zeitlicher Reihenfolge). Die Kennung des Besuchs ergibt sich aus
// seinem ersten Eintrag und ist damit dieselbe, egal in welchem Abschnitt der Besuch gelesen wird.
function analytics_visit_assign(&$vs, $e, $t) {
    $sid = (string)analytics_event_session_id($e, $t);
    $vid = (string)($e['visitor_hash'] ?? ('visitor-' . ($e['ip_hash'] ?? '') . '-' . date('Y-m-d', $t)));
    $id = null;
    foreach ([$vs['sid'][$sid] ?? null, $vs['vid'][$vid] ?? null] as $known) {
        if ($known !== null && isset($vs['last'][$known]) && $t - $vs['last'][$known] <= ANALYTICS_SESSION_GAP) { $id = $known; break; }
    }
    if ($id === null) {
        $id = $sid . '@' . $t;
        if (!isset($vs['last'][$id])) { $vs['first'][$id] = $t; $vs['last'][$id] = $t; }
    }
    $vs['sid'][$sid] = $id;
    $vs['vid'][$vid] = $id;
    if ($t > $vs['last'][$id] && isset(ANALYTICS_VISIT_ACTIVE[$e['type'] ?? ''])) $vs['last'][$id] = $t;
    // Längst beendete Besuche vergessen, damit der Speicher bei langen Zeiträumen klein bleibt.
    if (++$vs['n'] % 5000 === 0) {
        $before = $t - ANALYTICS_SESSION_GAP - ANALYTICS_SORT_TOLERANCE;
        foreach ($vs['last'] as $old => $last) {
            if ($last < $before) unset($vs['last'][$old], $vs['first'][$old]);
        }
        foreach (['sid', 'vid'] as $map) {
            foreach ($vs[$map] as $key => $old) {
                if (!isset($vs['last'][$old])) unset($vs[$map][$key]);
            }
        }
    }
    return $id;
}

// Sitzungen ohne Lebenszeichen in einem Zeitraum: [sid => true]. $memo merkt sich das letzte Ergebnis,
// damit die beiden Durchläufe einer gefilterten Auswertung die Daten dafür nur einmal lesen.
function analytics_visit_silent($fromTs, $toTs, $tz, &$memo) {
    if (!analytics_ignore_silent_visits()) return [];
    if (is_array($memo) && $memo[0] <= $fromTs && $memo[1] >= $toTs) return $memo[2];
    $ids = analytics_silent_session_ids(analytics_counted_events($fromTs, $toTs), $tz);
    $memo = [$fromTs, $toTs, $ids];
    return $ids;
}

// Einträge eines Zeitraums, die mitzählen, jeder mit der Kennung seines Besuchs in session_hash (die
// Sitzungskennung des Tabs bleibt in _sid). Besuche ohne Lebenszeichen fallen heraus; ob eines kam,
// zeigt auch die Stunde vor und nach dem Zeitraum. Geprüft wird das je Tab, vor dem Zusammenfassen:
// Mehrere Seitenaufrufe ohne Lebenszeichen aus immer neuen Tabs sind kein echter Besuch.
// Gelesen wird mit Vorlauf, um zu wissen, welche Besuche am Anfang des Zeitraums schon laufen.
function analytics_visit_events($fromTs, $toTs, $tz, &$memo = null) {
    $fromTs = (int)$fromTs;
    $toTs = (int)$toTs;
    $levels = ANALYTICS_VISIT_LOOKBACK;
    foreach ($levels as $i => $back) {
        $start = $fromTs - $back;
        $silent = analytics_visit_silent($start - ANALYTICS_SESSION_EDGE, $toTs + ANALYTICS_SESSION_EDGE, $tz, $memo);
        $vs = analytics_visit_state();
        $events = analytics_counted_events($start, $toTs);
        $checked = false;
        $retry = false;
        foreach (($silent ? analytics_without_sessions($events, $silent) : $events) as $e) {
            $t = isset($e['_t']) ? (int)$e['_t'] : strtotime($e['ts'] ?? '');
            if ($t === false) continue;
            if (!$checked && $t >= $fromTs) {
                $checked = true;
                // Läuft zu Beginn des Zeitraums noch ein Besuch, der schon am Anfang des Vorlaufs da war,
                // kann er früher begonnen haben: Dann weiter zurück lesen, sonst hieße er je nach
                // Abschnitt anders und würde an der Grenze doppelt gezählt.
                if ($i < count($levels) - 1) {
                    foreach ($vs['last'] as $id => $last) {
                        if ($last >= $fromTs - ANALYTICS_SESSION_GAP && $vs['first'][$id] <= $start + ANALYTICS_SESSION_GAP) { $retry = true; break; }
                    }
                    if ($retry) break;
                }
            }
            $sid = (string)analytics_event_session_id($e, $t);
            $visit = analytics_visit_assign($vs, $e, $t);
            if ($t < $fromTs) continue;
            $e['_sid'] = $sid;
            $e['session_hash'] = $visit;
            yield $e;
        }
        if (!$retry) return;
    }
}

// Events eines Zeitraums, bei aktiven Filtern nur die passenden Besuche (zwei Durchläufe).
// $window: Zeitraum, in dem geprüft wird, ob ein Besuch passt. Er reicht bei Monatsstücken etwas über
// die Monatsgrenze, damit ein Besuch über Mitternacht in beiden Monaten gleich beurteilt wird.
function analytics_filtered_events($fromTs, $toTs, $filters, $goals, $tz, $window = null) {
    $memo = null;
    if (!$filters) return analytics_visit_events($fromTs, $toTs, $tz, $memo);
    $window = $window ?: [$fromTs, $toTs];
    $ids = analytics_filter_session_ids(analytics_visit_events($window[0], $window[1], $tz, $memo), $filters, $goals, $tz);
    return analytics_filter_by_sessions(analytics_visit_events($fromTs, $toTs, $tz, $memo), $ids);
}

// ---------- Ausgeblendete Länder ----------
// Integration → Ausschlüsse: Besuche aus diesen Ländern zählen in keiner Auswertung mit (Dashboard,
// Teilen-Link, CSV-Export). Gespeichert bleiben sie trotzdem; wird ein Land wieder herausgenommen,
// ist alles wieder da, auch rückwirkend.
const ANALYTICS_MAX_EXCLUDED_COUNTRIES = 60;

function analytics_clean_country_codes($codes) {
    $out = [];
    foreach ((array)$codes as $c) {
        $c = strtoupper(trim((string)$c));
        if (preg_match('/^[A-Z]{2}$/', $c)) $out[$c] = true;
    }
    $out = array_keys($out);
    sort($out);
    return array_slice($out, 0, ANALYTICS_MAX_EXCLUDED_COUNTRIES);
}

function analytics_excluded_countries() {
    return analytics_clean_country_codes(defined('EXCLUDED_COUNTRIES') && is_array(EXCLUDED_COUNTRIES) ? EXCLUDED_COUNTRIES : []);
}

// Ländercode eines gespeicherten Eintrags ('' = unbekannt).
function analytics_event_country_code($e) {
    $code = strtoupper((string)($e['geo']['country_code'] ?? ''));
    if (preg_match('/^[A-Z]{2}$/', $code)) return $code;
    return analytics_geo_code_for_name($e['geo']['country'] ?? '');
}

function analytics_without_countries($events, $codes) {
    $skip = array_flip($codes);
    foreach ($events as $e) {
        if (!isset($skip[analytics_event_country_code($e)])) yield $e;
    }
}

// Alle Einträge eines Zeitraums, die in der Auswertung mitzählen.
function analytics_counted_events($fromTs = null, $toTs = null) {
    $codes = analytics_excluded_countries();
    $events = analytics_iter_events($fromTs, $toTs);
    return $codes ? analytics_without_countries($events, $codes) : $events;
}

// Deutscher Name zu einem Ländercode, für Anzeige und Auswahl.
function analytics_country_name_de($code) {
    $de = analytics_geo_country_names_de();
    $en = analytics_geo_country_names();
    return (string)($de[$code] ?? ($en[$code] ?? $code));
}

function analytics_excluded_countries_info() {
    return array_map(function ($c) { return ['code' => $c, 'name' => analytics_country_name_de($c)]; }, analytics_excluded_countries());
}

// ---------- Auswertung ----------
// Die Auswertung sammelt erst Zwischenstände (analytics_stats_collect), die sich addieren lassen
// (analytics_stats_merge), und baut daraus am Ende die Antwort fürs Dashboard (analytics_stats_output).
// So lassen sich abgeschlossene Monate zwischenspeichern und lange Zeiträume schnell zusammensetzen.
const ANALYTICS_STATS_COUNTERS = ['countries', 'cities', 'regions', 'browsers', 'os', 'devices', 'screens', 'languages', 'pages', 'entry', 'exit', 'referrers', 'sources', 'utm_sources', 'utm_mediums', 'utm_campaigns', 'events', 'errors', 'outbound', 'downloads', 'contacts', 'notfound', 'notfound_src', 'searches'];

function analytics_stats_empty() {
    return [
        'pageviews' => 0,
        'visitors' => [],
        'live' => [],
        'c' => array_fill_keys(ANALYTICS_STATS_COUNTERS, []),
        'acc' => ['loads' => [0.0, 0], 'fcp' => [0.0, 0], 'lcp' => [0.0, 0], 'cls' => [0.0, 0], 'inp' => [0.0, 0], 'scrolls' => [0.0, 0]],
        'slow' => [],
        'series' => [],
        'heat' => array_fill(0, 7, array_fill(0, 24, 0)),
        'recent' => [],
        'sessions' => 0,
        'bounces' => 0,
        'dur' => [0.0, 0],
        'goals' => [],
        'edge_start' => [],
        'edge_end' => [],
        'span' => null,
    ];
}

// Zählt einen Besuch zum Zwischenstand hinzu ($sign = 1) oder nimmt ihn wieder heraus ($sign = -1).
function analytics_stats_apply_session(&$st, $s, $goals, $sign) {
    if (!empty($s['entry_path'])) analytics_stats_add($st['c']['entry'], $s['entry_path'], $sign);
    if (!empty($s['last_path'])) analytics_stats_add($st['c']['exit'], $s['last_path'], $sign);
    $first = $s['first_event'] ?? null;
    if (is_array($first)) {
        analytics_stats_add($st['c']['countries'], $first['geo']['country'] ?? 'Unbekannt', $sign);
        analytics_stats_add($st['c']['cities'], $first['geo']['city'] ?? 'Unbekannt', $sign);
        analytics_stats_add($st['c']['regions'], $first['geo']['region'] ?? 'Unbekannt', $sign);
        analytics_stats_add($st['c']['browsers'], $first['browser'] ?? 'Unbekannt', $sign);
        analytics_stats_add($st['c']['os'], $first['os'] ?? 'Unbekannt', $sign);
        analytics_stats_add($st['c']['devices'], $first['device'] ?? 'Unbekannt', $sign);
        analytics_stats_add($st['c']['screens'], $first['client']['screen'] ?? 'Unbekannt', $sign);
        analytics_stats_add($st['c']['languages'], $first['client']['language'] ?? 'Unbekannt', $sign);
        analytics_stats_add($st['c']['sources'], analytics_source_category($first), $sign);
        $refLabel = analytics_referrer_domain_label($first);
        if ($refLabel !== '') analytics_stats_add($st['c']['referrers'], $refLabel, $sign);
        if (!empty($first['utm']['source'])) analytics_stats_add($st['c']['utm_sources'], $first['utm']['source'], $sign);
        if (!empty($first['utm']['medium'])) analytics_stats_add($st['c']['utm_mediums'], strtolower(trim((string)$first['utm']['medium'])), $sign);
        if (!empty($first['utm']['campaign'])) analytics_stats_add($st['c']['utm_campaigns'], $first['utm']['campaign'], $sign);
    }
    // Nur Sitzungen mit mindestens einem Seitenaufruf im Zeitraum zählen (nicht z. B. ein
    // reines Verlassen-Signal, dessen Seitenaufruf vor dem Zeitraum lag).
    if (($s['pageviews'] ?? 0) <= 0) return;
    $st['sessions'] += $sign;
    if ($s['pageviews'] <= 1) $st['bounces'] += $sign;
    $duration = max((float)($s['duration'] ?? 0), (float)($s['vis'] ?? 0));
    if ($duration > 0) { $st['dur'][0] += $sign * $duration; $st['dur'][1] += $sign; }
    if ($s['g'] && is_array($first)) {
        $src = analytics_label_or_unknown(analytics_source_category($first));
        foreach ($goals as $i => $g) {
            if (!($s['g'] & (1 << $i))) continue;
            if (!isset($st['goals'][$i])) $st['goals'][$i] = ['conv' => 0, 'src' => []];
            $st['goals'][$i]['conv'] += $sign;
            analytics_stats_add($st['goals'][$i]['src'], $src, $sign);
        }
    }
}

function analytics_stats_add(&$arr, $key, $sign = 1) {
    $key = (string)$key;
    if ($key === '') $key = 'Unbekannt';
    $arr[$key] = ($arr[$key] ?? 0) + $sign;
    if ($arr[$key] === 0) unset($arr[$key]);
}

// Fügt die beiden Teile eines Besuchs zusammen, der über die Grenze zweier Zeiträume läuft ($a früher).
function analytics_stats_join_session($a, $b) {
    $out = $a;
    $out['pageviews'] = $a['pageviews'] + $b['pageviews'];
    $out['duration'] = $a['duration'] + $b['duration'];
    foreach (analytics_visit_time_join($a, $b) as $k => $v) $out[$k] = $v;
    $out['g'] = $a['g'] | $b['g'];
    if ($a['first'] === null) { $out['first'] = $b['first']; $out['entry_path'] = $b['entry_path']; $out['first_event'] = $b['first_event']; }
    if ($b['last'] !== null) { $out['last'] = $b['last']; $out['last_path'] = $b['last_path']; }
    return $out;
}

// $events: Array oder Generator in chronologischer Reihenfolge (siehe analytics_iter_events).
// $bounds: [von, bis] des Zeitraums, nur wenn er später mit Nachbarzeiträumen zusammengefügt wird.
function analytics_stats_collect($events, $tz = 'UTC', $seriesMode = 'day', $goals = [], $bounds = null) {
    $validTz = @timezone_open($tz) ? $tz : 'UTC';
    $origTz = date_default_timezone_get();
    date_default_timezone_set($validTz);
    $nowTs = time();
    $hourly = $seriesMode === 'hour';

    $st = analytics_stats_empty();
    $c = $st['c'];
    $acc = $st['acc'];
    $sessions = [];
    $seriesVisitors = [];
    $visitSteps = [];
    $searchSeen = [];

    foreach ($events as $e) {
        $e = analytics_clean_stored_event($e);
        $type = $e['type'] ?? '';
        $t = isset($e['_t']) ? (int)$e['_t'] : strtotime($e['ts'] ?? '');
        if ($t === false) continue;
        $day = date('Y-m-d', $t);
        $sid = $e['session_hash'] ?? ('session-' . ($e['ip_hash'] ?? '') . '-' . $day);
        $vid = $e['visitor_hash'] ?? ('visitor-' . ($e['ip_hash'] ?? '') . '-' . $day);
        if ($type === 'heartbeat' && !isset($sessions[$sid])) {
            continue;
        }
        if (!isset($sessions[$sid])) {
            $sessions[$sid] = ['pageviews' => 0, 'duration' => 0, 'first' => null, 'last' => null, 'last_path' => '', 'entry_path' => '', 'first_event' => null, 'g' => 0] + analytics_visit_time_blank();
        }
        if (in_array($type, ['pageview', 'pageleave', 'event', 'click', 'formsubmit', 'heartbeat'], true)) {
            analytics_visit_time_add($sessions[$sid], $t, $type, $e['metrics']['duration'] ?? null);
        }

        if ($type === 'pageview') {
            $st['pageviews']++;
            $path = $e['path'] ?? '/';
            $st['visitors'][$vid] = (!empty($st['visitors'][$vid]) || !empty($e['returning'])) ? 1 : 0;
            $sessions[$sid]['pageviews']++;
            if ($sessions[$sid]['first'] === null || $t < $sessions[$sid]['first']) {
                $sessions[$sid]['first'] = $t;
                $sessions[$sid]['entry_path'] = $path;
                $sessions[$sid]['first_event'] = analytics_slim_event($e);
            }
            if ($sessions[$sid]['last'] === null || $t >= $sessions[$sid]['last']) {
                $sessions[$sid]['last'] = $t;
                $sessions[$sid]['last_path'] = $path;
            }
            if ($goals) $sessions[$sid]['g'] |= analytics_goal_bits($goals, 'page', $path);
            if ($t <= $nowTs && $t >= $nowTs - 300) $st['live'][$sid] = 1;
            $seriesKey = $hourly ? date('Y-m-d H:00', $t) : $day;
            if (!isset($st['series'][$seriesKey])) $st['series'][$seriesKey] = [0, 0];
            $st['series'][$seriesKey][0]++;
            $seriesVisitors[$seriesKey][$vid] = true;
            $dow = (int)date('N', $t) - 1;
            $hour = (int)date('G', $t);
            if (isset($st['heat'][$dow][$hour])) $st['heat'][$dow][$hour]++;

            analytics_inc($c['pages'], $path);
            if (analytics_site_search_enabled()) {
                // Jeder Begriff zählt je Besuch einmal, auch wenn jemand durch die Ergebnisseiten blättert.
                $term = analytics_event_search_term($e);
                if ($term !== '' && !isset($searchSeen[$sid][$term])) {
                    analytics_inc($c['searches'], $term);
                    $searchSeen[$sid][$term] = true;
                }
            }
            if (analytics_is_not_found($e)) {
                analytics_inc($c['notfound'], $path);
                analytics_inc($c['notfound_src'], $path . "\t" . analytics_not_found_source($e));
            }

            $m = $e['metrics'] ?? [];
            if (isset($m['load_time']) && is_numeric($m['load_time'])) {
                analytics_acc_add($acc['loads'], $m['load_time']);
                if (!isset($st['slow'][$path])) $st['slow'][$path] = [0.0, 0];
                analytics_acc_add($st['slow'][$path], $m['load_time']);
            }
            if (isset($m['fcp']) && is_numeric($m['fcp'])) analytics_acc_add($acc['fcp'], $m['fcp']);
            if (isset($m['lcp']) && is_numeric($m['lcp'])) analytics_acc_add($acc['lcp'], $m['lcp']);
            if (isset($m['cls']) && is_numeric($m['cls'])) analytics_acc_add($acc['cls'], $m['cls']);
            if (isset($m['inp']) && is_numeric($m['inp'])) analytics_acc_add($acc['inp'], $m['inp']);

            analytics_visit_step($visitSteps, $sid, [$t, 'p', $path]);
        } elseif ($type === 'pageleave') {
            $m = $e['metrics'] ?? [];
            if (isset($m['duration']) && is_numeric($m['duration'])) {
                // Eine sichtbare Phase zählt höchstens 30 Minuten (Tab offen, aber niemand da).
                $sessions[$sid]['duration'] += min((float)$m['duration'], ANALYTICS_SESSION_GAP);
            }
            if (isset($m['scroll_depth']) && is_numeric($m['scroll_depth'])) {
                analytics_acc_add($acc['scrolls'], $m['scroll_depth']);
            }
        } elseif ($type === 'event' || $type === 'click' || $type === 'formsubmit') {
            $name = analytics_event_label($e['event']['name'] ?? $type, $type);
            $li = analytics_link_info($e);
            if ($li) {
                analytics_inc($c[$li['kind']], $li['name']);
            } elseif (!analytics_should_ignore_event_name($name)) {
                analytics_inc($c['events'], $name);
            }
            if ($goals) $sessions[$sid]['g'] |= analytics_event_goal_bits($goals, $e, $name);
            $stepLabel = analytics_visit_event_label($type, $name, $li);
            if ($stepLabel !== '') analytics_visit_step($visitSteps, $sid, [$t, 'e', analytics_truncate($stepLabel, 160)]);
        } elseif ($type === 'error') {
            $msg = $e['error']['message'] ?? 'JavaScript Error';
            analytics_inc($c['errors'], $msg);
        } elseif ($type === 'perf') {
            $m = $e['metrics'] ?? [];
            if (isset($m['load_time']) && is_numeric($m['load_time'])) analytics_acc_add($acc['loads'], $m['load_time']);
            if (isset($m['fcp']) && is_numeric($m['fcp'])) analytics_acc_add($acc['fcp'], $m['fcp']);
            if (isset($m['lcp']) && is_numeric($m['lcp'])) analytics_acc_add($acc['lcp'], $m['lcp']);
            if (isset($m['cls']) && is_numeric($m['cls'])) analytics_acc_add($acc['cls'], $m['cls']);
            if (isset($m['inp']) && is_numeric($m['inp'])) analytics_acc_add($acc['inp'], $m['inp']);
        }
    }

    foreach ($seriesVisitors as $key => $set) {
        $st['series'][$key][1] = count($set);
    }

    $st['c'] = $c;
    $st['acc'] = $acc;
    foreach ($sessions as $sid => $s) {
        analytics_stats_apply_session($st, $s, $goals, 1);
        // Besuche am Rand des Zeitraums merken: Läuft ein Besuch über die Grenze zum nächsten
        // Monat, fügt analytics_stats_merge die beiden Teile wieder zu einem Besuch zusammen.
        if ($bounds && $s['a0'] !== null) {
            $rec = ['pageviews' => $s['pageviews'], 'duration' => $s['duration'], 'first' => $s['first'], 'last' => $s['last'], 'last_path' => $s['last_path'], 'entry_path' => $s['entry_path'], 'first_event' => $s['first_event'], 'g' => $s['g'], 'a0' => $s['a0'], 'c0' => $s['c0'], 'a1' => $s['a1'], 'l1' => $s['l1'], 'vis' => $s['vis']];
            if ($s['a0'] <= $bounds[0] + ANALYTICS_SESSION_EDGE) $st['edge_start'][$sid] = $rec;
            if ($s['a1'] >= $bounds[1] - ANALYTICS_SESSION_EDGE) $st['edge_end'][$sid] = $rec;
        }
    }
    $st['span'] = $bounds;

    // Letzte Besuche: Die neuesten und die am Rand des Zeitraums (siehe analytics_visits_trim).
    $order = [];
    foreach ($sessions as $sid => $s) if ($s['pageviews'] > 0) $order[(string)$sid] = ['last' => $s['last'], 'first' => $s['first']];
    uksort($order, function ($x, $y) use ($order) { return analytics_visit_cmp($x, $order[$x], $y, $order[$y]); });
    $pick = array_slice($order, 0, ANALYTICS_RECENT_VISITS, true) + $st['edge_start'] + $st['edge_end'];
    foreach ($pick as $sid => $unused) {
        if (!isset($sessions[$sid])) continue;
        $s = $sessions[$sid];
        $st['recent'][(string)$sid] = [
            'first' => $s['first'], 'last' => $s['last'], 'entry' => $s['entry_path'], 'exit' => $s['last_path'],
            'pv' => $s['pageviews'], 'dur' => $s['duration'], 'vt' => ['a0' => $s['a0'], 'c0' => $s['c0'], 'a1' => $s['a1'], 'l1' => $s['l1'], 'vis' => $s['vis']], 'g' => $s['g'],
            'steps' => $visitSteps[$sid]['s'] ?? [], 'more' => $visitSteps[$sid]['more'] ?? 0,
            'meta' => analytics_visit_meta($s['first_event']),
        ];
    }
    date_default_timezone_set($origTz);
    return $st;
}

// Addiert zwei Zwischenstände (z. B. zwei Monate).
function analytics_stats_merge($a, $b) {
    $joined = [];
    foreach (($a['edge_end'] ?? []) as $sid => $left) {
        if (!isset($b['edge_start'][$sid])) continue;
        $right = $b['edge_start'][$sid];
        $joined[$sid] = analytics_stats_join_session($left, $right);
    }
    $a['pageviews'] += $b['pageviews'];
    foreach ($b['visitors'] as $vid => $returning) {
        $a['visitors'][$vid] = (!empty($a['visitors'][$vid]) || $returning) ? 1 : 0;
    }
    $a['live'] += $b['live'];
    foreach ($b['c'] as $name => $counter) {
        foreach ($counter as $label => $value) {
            $a['c'][$name][$label] = ($a['c'][$name][$label] ?? 0) + $value;
        }
    }
    foreach ($b['acc'] as $name => $pair) {
        $a['acc'][$name][0] += $pair[0];
        $a['acc'][$name][1] += $pair[1];
    }
    foreach ($b['slow'] as $path => $pair) {
        if (!isset($a['slow'][$path])) $a['slow'][$path] = [0.0, 0];
        $a['slow'][$path][0] += $pair[0];
        $a['slow'][$path][1] += $pair[1];
    }
    foreach ($b['series'] as $key => $row) {
        if (!isset($a['series'][$key])) $a['series'][$key] = [0, 0];
        $a['series'][$key][0] += $row[0];
        $a['series'][$key][1] += $row[1];
    }
    for ($d = 0; $d < 7; $d++) {
        for ($h = 0; $h < 24; $h++) $a['heat'][$d][$h] += $b['heat'][$d][$h] ?? 0;
    }
    $visits = $a['recent'];
    foreach ($b['recent'] as $sid => $v) $visits[$sid] = isset($visits[$sid]) ? analytics_visit_join($visits[$sid], $v) : $v;
    $a['sessions'] += $b['sessions'];
    $a['bounces'] += $b['bounces'];
    $a['dur'][0] += $b['dur'][0];
    $a['dur'][1] += $b['dur'][1];
    foreach ($b['goals'] as $i => $g) {
        if (!isset($a['goals'][$i])) $a['goals'][$i] = ['conv' => 0, 'src' => []];
        $a['goals'][$i]['conv'] += $g['conv'];
        foreach ($g['src'] as $label => $value) {
            $a['goals'][$i]['src'][$label] = ($a['goals'][$i]['src'][$label] ?? 0) + $value;
        }
    }
    // Beide Teile eines Besuchs über die Grenze herausnehmen und als einen Besuch zählen.
    $goalList = analytics_goals();
    foreach ($joined as $sid => $whole) {
        analytics_stats_apply_session($a, $a['edge_end'][$sid], $goalList, -1);
        analytics_stats_apply_session($a, $b['edge_start'][$sid], $goalList, -1);
        analytics_stats_apply_session($a, $whole, $goalList, 1);
        if (isset($a['edge_start'][$sid])) $a['edge_start'][$sid] = $whole;
        if (isset($b['edge_end'][$sid])) $b['edge_end'][$sid] = $whole;
    }
    $edgeStart = $a['edge_start'] ?? [];
    if (($a['span'] ?? null) === null) $edgeStart += ($b['edge_start'] ?? []);
    $a['edge_start'] = $edgeStart;
    $a['edge_end'] = $b['edge_end'] ?? [];
    $a['recent'] = analytics_visits_trim($visits, $a['edge_start'] + $a['edge_end']);
    $a['span'] = [($a['span'][0] ?? ($b['span'][0] ?? null)), ($b['span'][1] ?? ($a['span'][1] ?? null))];
    if ($a['span'][0] === null && $a['span'][1] === null) $a['span'] = null;
    return $a;
}

// Baut aus einem Zwischenstand die Antwort für das Dashboard.
function analytics_stats_output($st, $fromTs, $toTs, $demo = false, $tz = 'UTC', $seriesMode = 'day', $goals = []) {
    $validTz = @timezone_open($tz) ? $tz : 'UTC';
    $origTz = date_default_timezone_get();
    date_default_timezone_set($validTz);
    $zone = new DateTimeZone($validTz);

    $series = [];
    if ($seriesMode === 'hour') {
        $start = (new DateTimeImmutable('@' . $fromTs))->setTimezone($zone)->setTime((int)(new DateTimeImmutable('@' . $fromTs))->setTimezone($zone)->format('G'), 0, 0);
        $end = (new DateTimeImmutable('@' . $toTs))->setTimezone($zone)->setTime((int)(new DateTimeImmutable('@' . $toTs))->setTimezone($zone)->format('G'), 0, 0);
        for ($cursorDt = $start; $cursorDt <= $end; $cursorDt = $cursorDt->modify('+1 hour')) {
            $key = $cursorDt->format('Y-m-d H:00');
            $row = $st['series'][$key] ?? [0, 0];
            $series[$key] = [
                'date' => $key,
                'label' => $cursorDt->format('H:00'),
                'tooltip_label' => $cursorDt->format('d.m.Y, H:00'),
                'pageviews' => (int)$row[0],
                'visitors' => (int)$row[1],
            ];
        }
    } else {
        $startDay = (new DateTimeImmutable('@' . $fromTs))->setTimezone($zone)->setTime(0, 0, 0);
        $endDay = (new DateTimeImmutable('@' . $toTs))->setTimezone($zone)->setTime(0, 0, 0);
        for ($cursorDt = $startDay; $cursorDt <= $endDay; $cursorDt = $cursorDt->modify('+1 day')) {
            $d = $cursorDt->format('Y-m-d');
            $row = $st['series'][$d] ?? [0, 0];
            $series[$d] = ['date' => $d, 'pageviews' => (int)$row[0], 'visitors' => (int)$row[1]];
        }
    }

    $slowOut = [];
    foreach ($st['slow'] as $path => $vals) {
        $slowOut[] = ['label' => (string)$path, 'value' => round(analytics_acc_avg($vals) ?: 0)];
    }
    usort($slowOut, function ($a, $b) { return ($b['value'] <=> $a['value']) ?: strcmp($a['label'], $b['label']); });
    $slowOut = array_slice($slowOut, 0, 5);

    $recent = [];
    $nowTs = time();
    foreach (array_slice(analytics_visits_trim($st['recent']), 0, ANALYTICS_RECENT_VISITS, true) as $sid => $v) {
        $goalNames = [];
        foreach ($goals as $i => $g) if ($v['g'] & (1 << $i)) $goalNames[] = $g['name'];
        $recent[] = [
            'id' => substr(md5('visit|' . $sid), 0, 12),
            'time' => date('Y-m-d H:i', $v['last']),
            'start' => date('Y-m-d H:i', $v['first']),
            'entry' => (string)$v['entry'],
            'exit' => (string)$v['exit'],
            'pageviews' => (int)$v['pv'],
            'duration' => (int)round(max((float)$v['dur'], (float)$v['vt']['vis'])),
            'live' => $v['last'] >= $nowTs - 300 && $v['last'] <= $nowTs,
            'goals' => $goalNames,
            'more' => (int)$v['more'],
            'steps' => array_map(function ($s) {
                return $s[1] === 'p' ? ['time' => date('Y-m-d H:i', $s[0]), 'path' => (string)$s[2]] : ['time' => date('Y-m-d H:i', $s[0]), 'event' => (string)$s[2]];
            }, $v['steps']),
        ] + ($v['meta'] ?: ['source' => 'Direkt', 'country' => 'Unbekannt', 'country_code' => '', 'city' => 'Unbekannt', 'device' => 'Unbekannt', 'browser' => 'Unbekannt']);
    }
    $sessionCount = (int)$st['sessions'];
    $c = $st['c'];
    $acc = $st['acc'];
    $returning = 0;
    foreach ($st['visitors'] as $flag) if ($flag) $returning++;

    $goalsOut = [];
    foreach ($goals as $i => $g) {
        $gs = $st['goals'][$i] ?? ['conv' => 0, 'src' => []];
        $bySource = [];
        foreach ($gs['src'] as $label => $conv) {
            $label = (string)$label;
            $sess = (int)($c['sources'][$label] ?? 0);
            $bySource[] = ['label' => $label, 'sessions' => $sess, 'conversions' => (int)$conv, 'rate' => $sess ? round($conv / $sess * 100, 1) : 0];
        }
        usort($bySource, function ($a, $b) { return [$b['conversions'], $b['rate']] <=> [$a['conversions'], $a['rate']]; });
        // Quellen mit gleich vielen Abschlüssen wie die beste: Das Dashboard zeigt sie als „+N weitere“.
        $tied = 0;
        foreach ($bySource as $s) if ($s['conversions'] === $bySource[0]['conversions']) $tied++;
        $goalsOut[] = [
            'name' => $g['name'],
            'type' => $g['type'],
            'value' => $g['value'],
            'conversions' => (int)$gs['conv'],
            'rate' => $sessionCount ? round($gs['conv'] / $sessionCount * 100, 1) : 0,
            'sources' => array_slice($bySource, 0, 5),
            'tied' => $tied,
        ];
    }

    $rangeFromLocal = date('Y-m-d', $fromTs);
    $rangeToLocal = date('Y-m-d', $toTs);
    date_default_timezone_set($origTz);

    return [
        'demo' => $demo,
        'range' => ['from' => $rangeFromLocal, 'to' => $rangeToLocal],
        'generated_at' => gmdate('c'),
        'kpis' => [
            'visitors' => count($st['visitors']),
            'pageviews' => (int)$st['pageviews'],
            'sessions' => $sessionCount,
            'live' => count($st['live']),
            'bounce_rate' => $sessionCount ? round(($st['bounces'] / $sessionCount) * 100, 1) : 0,
            'avg_duration' => round(analytics_acc_avg($st['dur']) ?: 0),
            'pages_per_session' => $sessionCount ? round($st['pageviews'] / $sessionCount, 2) : 0,
            'avg_load_time' => round(analytics_acc_avg($acc['loads']) ?: 0),
            'avg_scroll_depth' => round(analytics_acc_avg($acc['scrolls']) ?: 0, 1),
            'returning_visitors' => $returning,
            'events' => array_sum($c['events']) + array_sum($c['outbound']) + array_sum($c['downloads']) + array_sum($c['contacts']),
            'errors' => array_sum($c['errors']),
        ],
        'series' => array_values($series),
        'series_granularity' => $seriesMode === 'hour' ? 'hour' : 'day',
        'tops' => [
            'pages' => analytics_top($c['pages'], 25),
            'entry_pages' => analytics_top($c['entry'], 25),
            'exit_pages' => analytics_top($c['exit'], 25),
            'countries' => array_map(function ($row) { $row['code'] = analytics_geo_code_for_name($row['label']); return $row; }, analytics_top($c['countries'], 25)),
            'cities' => analytics_top($c['cities'], 25),
            'cities_enabled' => (bool)analytics_config('ENABLE_GEO_LOOKUP', false),
            'regions' => analytics_top($c['regions'], 8),
            'browsers' => analytics_top($c['browsers'], 25),
            'os' => analytics_top($c['os'], 25),
            'devices' => analytics_top($c['devices'], 6),
            'screens' => analytics_top($c['screens'], 8),
            'languages' => analytics_top($c['languages'], 25),
            'sources' => analytics_top($c['sources'], 8),
            'referrers' => analytics_top($c['referrers'], 25),
            'utm_sources' => analytics_top($c['utm_sources'], 25),
            'utm_mediums' => analytics_top($c['utm_mediums'], 25),
            'utm_campaigns' => analytics_top($c['utm_campaigns'], 25),
            'events' => analytics_top($c['events'], 25),
            'errors' => analytics_top($c['errors'], 25),
            'outbound' => analytics_top($c['outbound'], 25),
            'downloads' => analytics_top($c['downloads'], 25),
            'contacts' => analytics_top($c['contacts'], 25),
            'not_found' => analytics_not_found_top($c['notfound'], $c['notfound_src'], 25),
            'searches' => analytics_top($c['searches'] ?? [], 25),
            'search_total' => array_sum($c['searches'] ?? []),
            'search_enabled' => analytics_site_search_enabled(),
            'slow_pages' => $slowOut,
        ],
        'performance' => [
            'load_time' => round(analytics_acc_avg($acc['loads']) ?: 0),
            'fcp' => round(analytics_acc_avg($acc['fcp']) ?: 0),
            'lcp' => round(analytics_acc_avg($acc['lcp']) ?: 0),
            'cls' => round(analytics_acc_avg($acc['cls']) ?: 0, 3),
            'inp' => round(analytics_acc_avg($acc['inp']) ?: 0),
        ],
        'heatmap' => $st['heat'],
        'recent' => $recent,
        'goals' => $goalsOut,
    ];
}

// Für Beispieldaten und einfache Aufrufe: Alles in einem Schritt.
function analytics_build_stats($events, $fromTs, $toTs, $demo = false, $tz = 'UTC', $seriesMode = 'day', $goals = []) {
    return analytics_stats_output(analytics_stats_collect($events, $tz, $seriesMode, $goals), $fromTs, $toTs, $demo, $tz, $seriesMode, $goals);
}

// ---------- Zwischenspeicher für abgeschlossene Monate ----------
// Ohne Zwischenspeicher würde jeder Aufruf alle Events des Zeitraums neu einlesen. Deshalb wird der
// Zwischenstand jedes vollständig abgeschlossenen Kalendermonats und in angebrochenen Monaten (etwa im
// laufenden) jedes abgeschlossenen Tages einmal berechnet und in data/cache/ abgelegt; frisch gerechnet
// wird nur der Rest, meist der heutige Tag. Besuche über Mitternacht oder das Monatsende fügt
// analytics_stats_merge wieder zusammen. Der Schlüssel enthält Zeitraum, Zeitzone, Filter, Ziele,
// Einstellungen und die Datendateien: Abgeschlossene Monatsdateien mit Größe und Änderungszeit, die
// laufende Monatsdatei nur mit Namen. In die laufende Datei kommen nur noch neue Events (mit der
// aktuellen Uhrzeit), vergangene Tage ändern sich darin also nicht mehr; der Eintrag gilt, solange
// sie nicht kleiner geworden ist als beim Speichern (siehe analytics_stats_cache_get).
// Ändert sich die Auswertung selbst (andere Zahlen aus denselben Events), ANALYTICS_STATS_CACHE_FORMAT
// erhöhen, sonst bleiben alte Zwischenstände gültig, auch über Updates hinweg.
const ANALYTICS_STATS_CACHE_FORMAT = 14;
const ANALYTICS_STATS_CACHE_MAX_FILES = 1500;
// Ein Abschnitt gilt erst als abgeschlossen, wenn sein Ende so viele Sekunden zurückliegt (laufende Schreibvorgänge).
const ANALYTICS_STATS_CACHE_SETTLE = 120;

function analytics_stats_cache_dir() {
    return rtrim((string)analytics_config('DATA_DIR', __DIR__ . '/data'), '/\\') . '/cache';
}

function analytics_stats_cache_enabled() {
    if (analytics_data_rotation() !== 'monthly') return false;
    $dir = rtrim((string)analytics_config('DATA_DIR', __DIR__ . '/data'), '/\\');
    $single = (string)analytics_config('EVENTS_FILE', $dir . '/events.ndjson');
    return !is_file($single) || (int)@filesize($single) === 0;
}

// Kalendermonate (in der Zeitzone des Dashboards) im Zeitraum: [[von, bis, vollständig und vorbei, 'YYYY-MM'], ...].
function analytics_month_segments($fromTs, $toTs, $tz) {
    $zone = new DateTimeZone(@timezone_open($tz) ? $tz : 'UTC');
    $now = time();
    $out = [];
    $start = (int)$fromTs;
    for ($guard = 0; $start <= $toTs && $guard < 1200; $guard++) {
        $monthStart = (new DateTimeImmutable('@' . $start))->setTimezone($zone)->modify('first day of this month')->setTime(0, 0, 0);
        $monthEnd = $monthStart->modify('first day of next month')->getTimestamp() - 1;
        $segEnd = min((int)$toTs, $monthEnd);
        $full = $start === $monthStart->getTimestamp() && $segEnd === $monthEnd && $monthEnd < $now;
        $out[] = [$start, $segEnd, $full, $monthStart->format('Y-m')];
        $start = $monthEnd + 1;
    }
    return $out;
}

// Abschnitte für den Zwischenspeicher: [[von, bis, speicherbar, Bezeichnung], ...]. Vollständige, vergangene
// Kalendermonate als Ganzes; in den übrigen Monaten jeder Tag einzeln, vergangene Tage speicherbar.
// $closedBefore: Abschnitte, die vor diesem Zeitpunkt enden, ändern sich nicht mehr.
function analytics_cache_segments($fromTs, $toTs, $tz, $closedBefore) {
    $zone = new DateTimeZone(@timezone_open($tz) ? $tz : 'UTC');
    $out = [];
    foreach (analytics_month_segments($fromTs, $toTs, $tz) as $m) {
        if ($m[2] && $m[1] < $closedBefore) { $out[] = [$m[0], $m[1], true, $m[3]]; continue; }
        $start = $m[0];
        for ($guard = 0; $start <= $m[1] && $guard < 40; $guard++) {
            $day = (new DateTimeImmutable('@' . $start))->setTimezone($zone)->setTime(0, 0, 0);
            $dayEnd = $day->modify('+1 day')->setTime(0, 0, 0)->getTimestamp() - 1;
            $segEnd = min($m[1], $dayEnd);
            $full = $start === $day->getTimestamp() && $segEnd === $dayEnd && $dayEnd < $closedBefore;
            $out[] = [$start, $segEnd, $full, $day->format('Y-m-d')];
            $start = $dayEnd + 1;
        }
    }
    return $out;
}

// Datendateien eines Abschnitts: Abgeschlossene Monate mit Größe und Änderungszeit, die laufende
// (und spätere) Monatsdatei nur mit Größe, die beim Lesen höchstens gewachsen sein darf.
function analytics_stats_cache_files($window) {
    $closed = [];
    $open = [];
    $current = gmdate('Y-m');
    foreach (analytics_event_files_for_range($window[0], $window[1]) as $f) {
        clearstatcache(true, $f);
        $name = basename($f);
        if (preg_match('/^events-(\d{4}-\d{2})\.ndjson$/', $name, $mm) && $mm[1] >= $current) {
            $open[$name] = (int)@filesize($f);
        } else {
            $closed[] = [$name, (int)@filesize($f), (int)@filemtime($f)];
        }
    }
    return [$closed, $open];
}

function analytics_stats_cache_key($fromTs, $toTs, $tz, $filters, $goals, $window = null, $files = null) {
    $window = $window ?: [(int)$fromTs, (int)$toTs];
    [$closed, $open] = $files ?: analytics_stats_cache_files($window);
    $files = $closed;
    foreach (array_keys($open) as $name) $files[] = [$name];
    return sha1(json_encode([
        ANALYTICS_STATS_CACHE_FORMAT, (int)$fromTs, (int)$toTs, $tz, $filters, $goals, $files,
        $window === [(int)$fromTs, (int)$toTs] ? null : [(int)$window[0], (int)$window[1]],
        (string)analytics_config('PROJECT_DOMAIN', ''), (bool)analytics_config('TREAT_SUBDOMAINS_AS_INTERNAL', false), (bool)analytics_config('ENABLE_GEO_LOOKUP', false),
        analytics_excluded_countries(), analytics_ignore_silent_visits(), analytics_site_search_enabled(),
    ]));
}

// $open: Größe der laufenden Monatsdateien jetzt. Ist eine kleiner als beim Speichern (Datei ersetzt
// oder geleert), gilt der Eintrag nicht mehr.
function analytics_stats_cache_get($key, $open = []) {
    $file = analytics_stats_cache_dir() . '/stats-' . $key . '.json';
    if (!is_file($file)) return null;
    $data = json_decode((string)@file_get_contents($file), true);
    if (!is_array($data) || ($data['format'] ?? 0) !== ANALYTICS_STATS_CACHE_FORMAT || !is_array($data['stats'] ?? null)) return null;
    foreach ((array)($data['open'] ?? []) as $name => $size) {
        if (!isset($open[$name]) || $open[$name] < (int)$size) return null;
    }
    @touch($file);
    return $data['stats'];
}

function analytics_stats_cache_put($key, $label, $stats, $open = []) {
    $dir = analytics_stats_cache_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return;
    $json = json_encode(['format' => ANALYTICS_STATS_CACHE_FORMAT, 'segment' => $label, 'open' => (object)$open, 'stats' => $stats], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) return;
    $file = $dir . '/stats-' . $key . '.json';
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $file)) {
        @unlink($tmp);
        return;
    }
    $all = glob($dir . '/stats-*.json') ?: [];
    if (count($all) > ANALYTICS_STATS_CACHE_MAX_FILES) {
        usort($all, function ($a, $b) { return (int)@filemtime($a) <=> (int)@filemtime($b); });
        foreach (array_slice($all, 0, count($all) - ANALYTICS_STATS_CACHE_MAX_FILES) as $old) @unlink($old);
    }
}

function analytics_stats_cache_clear() {
    $removed = 0;
    foreach (glob(analytics_stats_cache_dir() . '/stats-*.json') ?: [] as $f) {
        if (@unlink($f)) $removed++;
    }
    return $removed;
}

// Zwischenstand für einen Zeitraum: Abgeschlossene Monate und Tage aus dem Zwischenspeicher, der Rest frisch.
function analytics_stats_for_range($fromTs, $toTs, $tz, $seriesMode, $filters = [], $goals = []) {
    $groups = [];
    $silent = analytics_ignore_silent_visits();
    if ($seriesMode !== 'hour' && analytics_stats_cache_enabled()) {
        // Mit Filtern zählt auch die Stunde nach dem Abschnitt (Besuche über die Grenze), erst danach steht er fest.
        // Ebenso, wenn Besuche ohne Lebenszeichen herausfallen: Das Lebenszeichen kann nach dem Abschnitt kommen.
        $closedBefore = time() - ANALYTICS_STATS_CACHE_SETTLE - (($filters || $silent) ? ANALYTICS_SESSION_EDGE : 0);
        foreach (analytics_cache_segments($fromTs, $toTs, $tz, $closedBefore) as $seg) {
            if ($seg[2]) { $groups[] = [$seg[0], $seg[1], $seg[3]]; continue; }
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last][2] === null) $groups[$last][1] = $seg[1];
            else $groups[] = [$seg[0], $seg[1], null];
        }
    } else {
        $groups[] = [(int)$fromTs, (int)$toTs, null];
    }
    $total = null;
    foreach ($groups as $g) {
        $part = null;
        // Mit Filtern zählt die ganze Sitzung: Auch die Minuten im Nachbarmonat (innerhalb des Zeitraums).
        $window = $filters ? [max((int)$fromTs, $g[0] - ANALYTICS_SESSION_EDGE), min((int)$toTs, $g[1] + ANALYTICS_SESSION_EDGE)] : [$g[0], $g[1]];
        // Gelesen wird auch der Vorlauf für die Besuche (siehe analytics_visit_warmup) und mit der
        // Lebenszeichen-Prüfung die Stunde davor und danach.
        $edge = $silent ? ANALYTICS_SESSION_EDGE : 0;
        $back = max(ANALYTICS_VISIT_LOOKBACK) + $edge;
        $files = $g[2] !== null ? analytics_stats_cache_files([min($window[0], $g[0]) - $back, max($window[1], $g[1]) + $edge]) : null;
        $key = $files ? analytics_stats_cache_key($g[0], $g[1], $tz, $filters, $goals, $window, $files) : '';
        if ($key !== '') $part = analytics_stats_cache_get($key, $files[1]);
        if ($part === null) {
            $part = analytics_stats_collect(analytics_filtered_events($g[0], $g[1], $filters, $goals, $tz, $window), $tz, $seriesMode, $goals, [$g[0], $g[1]]);
            if ($key !== '') analytics_stats_cache_put($key, $g[2], $part, $files[1]);
        }
        $total = $total === null ? $part : analytics_stats_merge($total, $part);
    }
    return $total ?? analytics_stats_empty();
}

// $seed: Andere Werte ergeben eine andere, aber stabile Beispielreihe (z. B. für den Vorzeitraum).
function analytics_demo_events($fromTs, $toTs, $seed = 23) {
    mt_srand((int)$seed);
    $pages = ['/', '/leistungen', '/preise', '/kontakt', '/blog', '/blog/analytics', '/about', '/demo'];
    $countries = [
        ['Germany', 'North Rhine-Westphalia', 'Cologne'],
        ['Germany', 'Berlin', 'Berlin'],
        ['Austria', 'Vienna', 'Vienna'],
        ['Switzerland', 'Zurich', 'Zurich'],
        ['Netherlands', 'North Holland', 'Amsterdam'],
        ['France', 'Ile-de-France', 'Paris'],
    ];
    $devices = ['Desktop', 'Mobil', 'Mobil', 'Desktop', 'Tablet'];
    $browsers = ['Safari', 'Chrome', 'Chrome', 'Firefox', 'Edge'];
    $oses = ['macOS', 'Windows', 'iOS / iPadOS', 'Android', 'Linux'];
    $sources = [
        ['Direkt', 'Direkt', ''],
        ['Google', 'Suche', 'google.com'],
        ['Instagram', 'Social', 'instagram.com'],
        ['LinkedIn', 'Social', 'linkedin.com'],
        ['Newsletter', 'Email', 'mail.example.com'],
        ['partner.de', 'Referral', 'partner.de'],
    ];
    $events = [];
    // Beispieldaten für die letzten 30 Tage, nie in der Zukunft. Den Vergleich mit dem Vorzeitraum
    // liefert api.php aus einer zweiten Reihe über dieselben Tage.
    $now = time();
    $toTs = min($toTs, $now);
    $start = max($fromTs, $now - 86400 * 30);
    for ($day = strtotime(gmdate('Y-m-d', $start) . ' 00:00:00 UTC'); $day <= $toTs; $day += 86400) {
        $sessions = mt_rand(12, 42);
        for ($i = 0; $i < $sessions; $i++) {
            $sid = analytics_hash('demo-session-' . $day . '-' . $i);
            $vid = analytics_hash('demo-visitor-' . mt_rand(1, 240));
            $geo = $countries[array_rand($countries)];
            $src = $sources[array_rand($sources)];
            $device = $devices[array_rand($devices)];
            $browser = $browsers[array_rand($browsers)];
            $os = $oses[array_rand($oses)];
            $pvCount = mt_rand(1, 4);
            $hour = mt_rand(7, 22);
            $minute = mt_rand(0, 59);
            for ($p = 0; $p < $pvCount; $p++) {
                $ts = $day + $hour * 3600 + $minute * 60 + $p * mt_rand(45, 160);
                if ($ts < $fromTs || $ts > $toTs) continue;
                $path = $pages[array_rand($pages)];
                $load = mt_rand(480, 2400);
                // Beispiel-Suchen ohne weitere Zufallszahlen, damit die übrigen Beispieldaten gleich bleiben.
                $demoTerms = ['preise', 'datenschutz', 'wordpress plugin', 'cookies', 'kontakt', 'export'];
                $demoSearch = ($path === '/blog' && $i % 2 === 0) ? $demoTerms[(intdiv($i, 2) + $p) % count($demoTerms)] : '';
                $events[] = [
                    'id' => 'demo-' . $ts . '-' . $i . '-' . $p,
                    'ts' => gmdate('c', $ts),
                    'site' => 'demo',
                    'type' => 'pageview',
                    'url' => 'https://example.com' . $path,
                    'path' => $path,
                    'title' => 'Demo',
                    'referrer' => $src[2] ? 'https://' . $src[2] . '/' : '',
                    'referrer_domain' => $src[2],
                    'source_type' => $src[1],
                    'source_name' => $src[0],
                    'utm' => ['source' => $src[0] === 'Newsletter' ? 'newsletter' : '', 'medium' => $src[0] === 'Newsletter' ? 'email' : '', 'campaign' => $src[0] === 'Newsletter' ? 'mai-kampagne' : '', 'term' => '', 'content' => ''],
                    'browser' => $browser,
                    'os' => $os,
                    'device' => $device,
                    'geo' => ['country' => $geo[0], 'region' => $geo[1], 'city' => $geo[2], 'lat' => null, 'lon' => null, 'timezone' => 'Europe/Berlin'],
                    'client' => ['language' => 'de-DE', 'timezone' => 'Europe/Berlin', 'screen' => $device === 'Mobil' ? '390x844' : '1440x900', 'viewport' => $device === 'Mobil' ? '390x740' : '1280x760', 'color_depth' => '24'],
                    'metrics' => ['duration' => null, 'scroll_depth' => null, 'load_time' => $load, 'fcp' => mt_rand(250, 1200), 'lcp' => mt_rand(800, 2600), 'cls' => mt_rand(0, 12) / 1000, 'inp' => mt_rand(40, 260)],
                    'event' => ['name' => '', 'category' => '', 'label' => '', 'value' => null],
                    'error' => ['message' => '', 'source' => '', 'line' => null, 'column' => null],
                    'session_hash' => $sid,
                    'visitor_hash' => $vid,
                    'ip_hash' => analytics_hash('demo-ip-' . mt_rand(1, 80)),
                    'search' => $demoSearch,
                    'ua_hash' => analytics_hash('demo-ua-' . $browser),
                    'returning' => mt_rand(0, 100) > 70,
                ];
                $events[] = array_merge($events[count($events)-1], [
                    'id' => 'demo-leave-' . $ts . '-' . $i . '-' . $p,
                    'ts' => gmdate('c', $ts + mt_rand(30, 300)),
                    'type' => 'pageleave',
                    'metrics' => ['duration' => mt_rand(18, 260), 'scroll_depth' => mt_rand(35, 100), 'load_time' => null, 'fcp' => null, 'lcp' => null, 'cls' => null, 'inp' => null],
                ]);
            }
            if (mt_rand(0, 100) > 82) {
                $ts = $day + $hour * 3600 + ($minute + 4) * 60;
                if ($ts < $fromTs || $ts > $toTs) continue;
                $demoEvents = [
                    ['event', ['name' => 'Kontaktformular', 'category' => 'Conversion', 'label' => '', 'value' => 1]],
                    ['event', ['name' => 'CTA Klick', 'category' => 'Conversion', 'label' => '', 'value' => 1]],
                    ['click', ['name' => 'Outbound: instagram.com', 'category' => 'Outbound-Klick', 'label' => 'https://instagram.com/example', 'value' => null]],
                    ['click', ['name' => 'Download: preisliste.pdf', 'category' => 'Download', 'label' => 'https://example.com/files/preisliste.pdf', 'value' => null]],
                    ['click', ['name' => 'E-Mail: hallo@example.com', 'category' => 'E-Mail', 'label' => 'mailto:hallo@example.com', 'value' => null]],
                    ['click', ['name' => 'Telefon: +4922112345', 'category' => 'Telefon', 'label' => 'tel:+4922112345', 'value' => null]],
                ];
                $demoEvent = $demoEvents[mt_rand(0, count($demoEvents) - 1)];
                $events[] = [
                    'id' => 'demo-event-' . $ts . '-' . $i,
                    'ts' => gmdate('c', $ts),
                    'site' => 'demo',
                    'type' => $demoEvent[0],
                    'url' => 'https://example.com/kontakt',
                    'path' => '/kontakt',
                    'title' => 'Kontakt',
                    'referrer' => '', 'referrer_domain' => '', 'source_type' => 'Direkt', 'source_name' => 'Direkt',
                    'utm' => ['source' => '', 'medium' => '', 'campaign' => '', 'term' => '', 'content' => ''],
                    'browser' => $browser, 'os' => $os, 'device' => $device,
                    'geo' => ['country' => $geo[0], 'region' => $geo[1], 'city' => $geo[2]],
                    'client' => ['language' => 'de-DE', 'timezone' => 'Europe/Berlin', 'screen' => '', 'viewport' => '', 'color_depth' => ''],
                    'metrics' => ['duration' => null, 'scroll_depth' => null, 'load_time' => null, 'fcp' => null, 'lcp' => null, 'cls' => null, 'inp' => null],
                    'event' => $demoEvent[1],
                    'error' => ['message' => '', 'source' => '', 'line' => null, 'column' => null],
                    'session_hash' => $sid, 'visitor_hash' => $vid, 'ip_hash' => analytics_hash('demo-ip'), 'ua_hash' => analytics_hash('demo-ua'), 'returning' => false,
                ];
            }
        }
    }
    // Ein paar Besuche aus den letzten Minuten, damit auch "Live" etwas zeigt.
    $live = [[40, '/preise', 0, 1, 'Mobil', 'Safari', 'iOS / iPadOS'], [95, '/', 1, 2, 'Desktop', 'Chrome', 'Windows'], [170, '/blog/analytics', 2, 0, 'Desktop', 'Firefox', 'macOS'], [255, '/kontakt', 3, 3, 'Mobil', 'Chrome', 'Android']];
    foreach ($live as $i => $l) {
        $ts = $now - $l[0];
        if ($ts < $fromTs || $ts > $toTs) continue;
        $geo = $countries[$l[2]]; $src = $sources[$l[3]];
        $events[] = [
            'id' => 'demo-live-' . $i, 'ts' => gmdate('c', $ts), 'site' => 'demo', 'type' => 'pageview',
            'url' => 'https://example.com' . $l[1], 'path' => $l[1], 'title' => 'Demo',
            'referrer' => $src[2] ? 'https://' . $src[2] . '/' : '', 'referrer_domain' => $src[2], 'source_type' => $src[1], 'source_name' => $src[0],
            'browser' => $l[5], 'os' => $l[6], 'device' => $l[4],
            'geo' => ['country' => $geo[0], 'region' => $geo[1], 'city' => $geo[2]],
            'metrics' => ['load_time' => 900 + $i * 210],
            'session_hash' => analytics_hash('demo-live-session-' . $i), 'visitor_hash' => analytics_hash('demo-visitor-' . ($i + 1)), 'returning' => false,
        ];
    }
    return $events;
}
// ---------- Update-Hinweis ----------
// Höchstens einmal am Tag (nach einem Fehler nach 6 Stunden) fragt der Server bei GitHub nach der neuesten
// Version. Das passiert nur für eingeloggte Seiten und nur, wenn UPDATE_CHECK nicht ausgeschaltet ist.
// Gesendet wird nur eine normale Anfrage ohne Daten der Installation; GitHub sieht dabei die IP des Servers.

const QUIETCOUNT_RELEASES_API = 'https://api.github.com/repos/chrishoppe/quietcount-analytics/releases/latest';
const QUIETCOUNT_REPO_URL = 'https://github.com/chrishoppe/quietcount-analytics';
const QUIETCOUNT_RELEASES_PAGE = 'https://github.com/chrishoppe/quietcount-analytics/releases';

function analytics_update_check_enabled() {
    return !defined('UPDATE_CHECK') || UPDATE_CHECK === true;
}

function analytics_update_cache_file() {
    return rtrim((string)analytics_config('DATA_DIR', __DIR__ . '/data'), '/\\') . '/update-check.json';
}

function analytics_update_http_get($url) {
    $timeout = 3;
    $headers = ['Accept: application/vnd.github+json', 'User-Agent: QuietCount-Update-Check'];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) curl_close($ch);
        return ($body !== false && $code === 200) ? (string)$body : null;
    }
    if (ini_get('allow_url_fopen')) {
        $context = stream_context_create(['http' => ['timeout' => $timeout, 'header' => implode("\r\n", $headers) . "\r\n", 'ignore_errors' => false]]);
        $body = @file_get_contents($url, false, $context);
        return $body !== false ? (string)$body : null;
    }
    return null;
}

// Wertet die GitHub-Antwort aus: Version, Release-Seite, ZIP-Download und bis zu drei Stichpunkte.
function analytics_update_parse_release($json) {
    $j = json_decode((string)$json, true);
    if (!is_array($j) || !empty($j['draft']) || !empty($j['prerelease'])) return null;
    $version = ltrim((string)($j['tag_name'] ?? ''), 'vV');
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) return null;
    $page = (string)($j['html_url'] ?? '');
    if (strpos($page, 'https://github.com/') !== 0) $page = QUIETCOUNT_RELEASES_PAGE;
    $download = '';
    $sha256 = '';
    foreach ((array)($j['assets'] ?? []) as $asset) {
        $name = (string)($asset['name'] ?? '');
        $url = (string)($asset['browser_download_url'] ?? '');
        if (preg_match('/^QuietCount-\d+\.\d+\.\d+\.zip$/', $name) && (strpos($url, 'https://github.com/') === 0 || defined('UPDATE_CHECK_URL'))) {
            $download = $url;
            $sha256 = preg_match('/^sha256:([a-f0-9]{64})$/', (string)($asset['digest'] ?? ''), $dm) ? $dm[1] : '';
            break;
        }
    }
    return ['version' => $version, 'page' => $page, 'download' => $download, 'sha256' => $sha256];
}

// Liefert den Stand der Prüfung: ['state' => 'off'|'unknown'|'current'|'available', 'release' => ...].
// $fetch = false nutzt nur den Zwischenspeicher (für Seiten, die nicht auf GitHub warten sollen).
// $force = true fragt sofort neu an (Knopf "Jetzt nach Updates suchen"), höchstens alle 30 Sekunden.
function analytics_update_status($fetch = true, $force = false) {
    if (!analytics_update_check_enabled()) return ['state' => 'off', 'release' => null, 'checked_at' => 0];
    $file = analytics_update_cache_file();
    $cache = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (!is_array($cache)) $cache = [];
    $checkedAt = (int)($cache['checked_at'] ?? 0);
    $ok = !empty($cache['ok']);
    $maxAge = $ok ? 86400 : 21600;
    if ($force) $maxAge = 30;
    if ($fetch && time() - $checkedAt >= $maxAge) {
        $body = analytics_update_http_get((string)analytics_config('UPDATE_CHECK_URL', QUIETCOUNT_RELEASES_API));
        $release = $body !== null ? analytics_update_parse_release($body) : null;
        $cache = ['checked_at' => time(), 'ok' => $release !== null, 'release' => $release ?: ($cache['release'] ?? null)];
        @file_put_contents($file, json_encode($cache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        $checkedAt = $cache['checked_at'];
    }
    $release = is_array($cache['release'] ?? null) ? $cache['release'] : null;
    if (!$release || empty($release['version'])) return ['state' => 'unknown', 'release' => null, 'checked_at' => $checkedAt];
    $newer = version_compare((string)$release['version'], QUIETCOUNT_VERSION, '>');
    return ['state' => $newer ? 'available' : 'current', 'release' => $release, 'checked_at' => $checkedAt];
}
// ---------- Update per Klick ----------
// Ablauf: ZIP von GitHub laden, Prüfsumme (SHA-256 aus der GitHub-Antwort) vergleichen, Inhalt prüfen und
// in einen Zwischenordner entpacken, die bisherigen Programmdateien sichern, dann Datei für Datei ersetzen.
// Schlägt etwas fehl, werden die gesicherten Dateien zurückgespielt. config.php, data/ und backup/ bleiben
// immer unangetastet.

function analytics_program_root() {
    return __DIR__;
}

function analytics_update_backup_dir() {
    return rtrim((string)analytics_config('BACKUP_DIR', __DIR__ . '/backup'), '/\\');
}

// Pfade (relativ zu analytics/), die ein Update nie anfasst.
function analytics_update_protected($rel) {
    $rel = str_replace('\\', '/', $rel);
    if ($rel === 'config.php' || strpos($rel, 'config.php.tmp') === 0) return true;
    foreach (['data/', 'backup/'] as $dir) {
        if ($rel === rtrim($dir, '/') || strpos($rel, $dir) === 0) return true;
    }
    return false;
}

// Alle Programmdateien der Installation (relativ), ohne Daten, Backups und Konfiguration.
function analytics_program_files() {
    $root = analytics_program_root();
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if (analytics_update_protected($rel)) continue;
        if ($f->isFile()) $files[] = $rel;
    }
    sort($files);
    return $files;
}

// Gründe, warum ein Update per Klick hier nicht geht (leer = möglich).
function analytics_self_update_problems() {
    $problems = [];
    if (!class_exists('ZipArchive')) $problems[] = 'Die PHP-Erweiterung ZipArchive fehlt.';
    if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) $problems[] = 'PHP kann keine Dateien aus dem Internet laden (weder cURL noch allow_url_fopen).';
    $backupDir = analytics_update_backup_dir();
    if (!is_dir($backupDir)) @mkdir($backupDir, 0755, true);
    if (!is_dir($backupDir) || !is_writable($backupDir)) $problems[] = 'Der Ordner analytics/backup ist nicht beschreibbar.';
    $root = analytics_program_root();
    $blocked = [];
    if (!is_writable($root)) $blocked[] = 'analytics/';
    $dirs = [];
    foreach (analytics_program_files() as $rel) {
        if (!is_writable($root . '/' . $rel)) $blocked[] = 'analytics/' . $rel;
        $dirs[dirname($rel)] = true;
        if (count($blocked) >= 3) break;
    }
    foreach (array_keys($dirs) as $dir) {
        if ($dir !== '.' && !is_writable($root . '/' . $dir)) $blocked[] = 'analytics/' . $dir . '/';
        if (count($blocked) >= 3) break;
    }
    if ($blocked) $problems[] = 'PHP darf die Programmdateien nicht überschreiben (z. B. ' . implode(', ', array_slice(array_unique($blocked), 0, 3)) . ').';
    return $problems;
}

// Die Download-Adresse muss ein QuietCount-ZIP aus dem offiziellen Repository sein. Nur mit
// UPDATE_CHECK_URL in config.php (für eigene Update-Server und die automatischen Tests) sind
// andere Adressen erlaubt.
function analytics_update_download_allowed($url, $version) {
    if (defined('UPDATE_CHECK_URL')) return (bool)preg_match('#^https?://#', $url);
    $v = preg_quote($version, '#');
    return (bool)preg_match('#^https://github\.com/chrishoppe/quietcount-analytics/releases/download/v' . $v . '/QuietCount-' . $v . '\.zip$#', $url);
}

function analytics_update_download($url, $target, &$error) {
    $max = 40 * 1024 * 1024;
    $fh = @fopen($target, 'wb');
    if (!$fh) { $error = 'Zwischendatei im Backup-Ordner konnte nicht angelegt werden.'; return false; }
    $ok = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_FILE, $fh);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        curl_setopt($ch, CURLOPT_USERAGENT, 'QuietCount-Updater');
        if (!defined('UPDATE_CHECK_URL') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }
        $ok = curl_exec($ch) !== false && (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
        if (!$ok) $error = 'Download fehlgeschlagen (' . (curl_error($ch) ?: 'HTTP ' . (int)curl_getinfo($ch, CURLINFO_HTTP_CODE)) . ').';
        if (PHP_VERSION_ID < 80000) curl_close($ch);
        fclose($fh);
    } else {
        fclose($fh);
        $context = stream_context_create(['http' => ['timeout' => 90, 'follow_location' => 1, 'max_redirects' => 5, 'header' => "User-Agent: QuietCount-Updater\r\n"]]);
        $data = @file_get_contents($url, false, $context, 0, $max + 1);
        $ok = $data !== false && @file_put_contents($target, $data) !== false;
        if (!$ok) $error = 'Download fehlgeschlagen.';
    }
    if ($ok && filesize($target) > $max) { $ok = false; $error = 'Die heruntergeladene Datei ist unerwartet groß.'; }
    if (!$ok) @unlink($target);
    return $ok;
}

function analytics_update_rmdir($dir) {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    @rmdir($dir);
}

// Schreibt eine Datei möglichst atomar: Erst daneben, dann umbenennen.
function analytics_update_put($target, $content) {
    $dir = dirname($target);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
    $tmp = $target . '.qc-new';
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) return false;
    if (!@rename($tmp, $target)) { @unlink($tmp); return false; }
    return true;
}

// Führt das Update aus. Gibt bei Erfolg ['version' => ..., 'rollback' => Ordnername] zurück, sonst null.
// Statuscode und Inhalt einer Adresse auf dem eigenen Server (für den Selbsttest vor einem Update).
// Rückgabe 0, wenn keine Antwort kam.
function analytics_http_status($url, &$body) {
    $body = '';
    $headers = ['User-Agent: QuietCount-Selbsttest'];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) curl_close($ch);
        if ($res === false) return 0;
        $body = (string)$res;
        return $code;
    }
    if (ini_get('allow_url_fopen')) {
        $context = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true, 'follow_location' => 0, 'header' => implode("\r\n", $headers) . "\r\n"]]);
        $res = @file_get_contents($url, false, $context);
        $head = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        if ($res === false || !$head || !preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$head[0], $m)) return 0;
        $body = (string)$res;
        return (int)$m[1];
    }
    return 0;
}

// Erlaubt der Server „Options“ in einer .htaccess? Die .htaccess von QuietCount schaltet damit MultiViews ab.
// Verbietet ein Hoster das, antwortet der ganze Ordner mit Fehler 500. Deshalb prüft das Update vorher in einem
// kurzlebigen Prüfordner. true: erlaubt, false: Fehler 500, null: kein klares Ergebnis (dann bleibt alles wie geliefert).
function analytics_htaccess_options_allowed() {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/', $host)) return null;
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    $name = 'qc-optionstest-' . bin2hex(random_bytes(6));
    $path = analytics_program_root() . '/' . $name;
    if (!@mkdir($path, 0755)) return null;
    $result = null;
    if (@file_put_contents($path . '/.htaccess', "Options -MultiViews\n") !== false && @file_put_contents($path . '/test.txt', 'ok') !== false) {
        $code = analytics_http_status((analytics_request_is_https() ? 'https' : 'http') . '://' . $host . $dir . '/' . $name . '/test.txt', $body);
        if ($code === 200 && trim($body) === 'ok') $result = true;
        elseif ($code === 500) $result = false;
    }
    @unlink($path . '/.htaccess');
    @unlink($path . '/test.txt');
    @rmdir($path);
    return $result;
}

// .htaccess ohne „Options“-Zeilen, für Server, die sie verbieten.
function analytics_htaccess_without_options($content) {
    return (string)preg_replace('/^[ \t]*Options\b[^\n]*$/m', '# (Options entfernt: Dieser Server erlaubt sie in der .htaccess nicht.)', (string)$content);
}

function analytics_self_update(array $release, &$error) {
    $error = '';
    $version = (string)($release['version'] ?? '');
    $url = (string)($release['download'] ?? '');
    $sha = strtolower((string)($release['sha256'] ?? ''));
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version) || !version_compare($version, QUIETCOUNT_VERSION, '>')) { $error = 'Keine neuere Version gefunden.'; return null; }
    if ($url === '' || !analytics_update_download_allowed($url, $version)) { $error = 'Die Download-Adresse ist nicht die offizielle QuietCount-Adresse.'; return null; }
    if (!preg_match('/^[a-f0-9]{64}$/', $sha)) { $error = 'Für dieses Release liefert GitHub keine Prüfsumme. Bitte von Hand aktualisieren.'; return null; }
    $problems = analytics_self_update_problems();
    if ($problems) { $error = implode(' ', $problems); return null; }

    @set_time_limit(180);
    @ignore_user_abort(true);
    $backupDir = analytics_update_backup_dir();
    $lock = @fopen($backupDir . '/update.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { $error = 'Es läuft bereits ein Update.'; return null; }

    $stamp = date('Y-m-d-His');
    $zipFile = $backupDir . '/update-' . $version . '-' . $stamp . '.zip';
    $result = null;
    try {
        if (!analytics_update_download($url, $zipFile, $error)) return null;
        if (!hash_equals($sha, (string)hash_file('sha256', $zipFile))) { $error = 'Die Prüfsumme der heruntergeladenen Datei stimmt nicht. Es wurde nichts geändert.'; return null; }

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) { $error = 'Das ZIP lässt sich nicht öffnen. Es wurde nichts geändert.'; return null; }
        $entries = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if ($name === '' || $name[0] === '/' || strpos($name, '\\') !== false || strpos($name, ':') !== false || preg_match('#(^|/)\.\.(/|$)#', $name)) {
                $zip->close(); $error = 'Das ZIP enthält ungültige Pfade. Es wurde nichts geändert.'; return null;
            }
            if (strpos($name, 'analytics/') !== 0 || substr($name, -1) === '/') continue;
            $rel = substr($name, strlen('analytics/'));
            if ($rel === '' || analytics_update_protected($rel)) continue;
            $stat = $zip->statIndex($i);
            $total += (int)($stat['size'] ?? 0);
            $entries[$rel] = $i;
        }
        $versionFile = isset($entries['version.php']) ? (string)$zip->getFromIndex($entries['version.php']) : '';
        if (!isset($entries['lib.php'], $entries['dashboard.php'], $entries['tracker.js']) || strpos($versionFile, "QUIETCOUNT_VERSION = '" . $version . "'") === false) {
            $zip->close(); $error = 'Das ZIP passt nicht zu QuietCount ' . $version . '. Es wurde nichts geändert.'; return null;
        }
        if ($total > 80 * 1024 * 1024) { $zip->close(); $error = 'Das ZIP ist unerwartet groß. Es wurde nichts geändert.'; return null; }

        // 1. Neue Dateien in einen Zwischenordner entpacken (noch nichts an der Installation geändert).
        $staging = $backupDir . '/update-staging-' . $stamp;
        foreach ($entries as $rel => $i) {
            $content = $zip->getFromIndex($i);
            if ($content === false || !analytics_update_put($staging . '/' . $rel, $content)) {
                $zip->close(); analytics_update_rmdir($staging); $error = 'Entpacken fehlgeschlagen. Es wurde nichts geändert.'; return null;
            }
        }
        $zip->close();

        // Verbietet der Server „Options“ in der .htaccess, die neue .htaccess ohne diese Zeile einspielen.
        if (isset($entries['.htaccess']) && analytics_htaccess_options_allowed() === false) {
            if (!analytics_update_put($staging . '/.htaccess', analytics_htaccess_without_options((string)file_get_contents($staging . '/.htaccess')))) {
                analytics_update_rmdir($staging); $error = 'Entpacken fehlgeschlagen. Es wurde nichts geändert.'; return null;
            }
        }

        // 2. Bisherige Programmdateien als ZIP sichern (kein ausführbarer Code im Backup-Ordner).
        $root = analytics_program_root();
        $rollbackName = 'rollback-' . QUIETCOUNT_VERSION . '-' . $stamp . '.zip';
        $rollback = $backupDir . '/' . $rollbackName;
        $rz = new ZipArchive();
        $saved = $rz->open($rollback, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;
        if ($saved) {
            foreach (analytics_program_files() as $rel) {
                if (strpos($rel, '.qc-new') !== false) continue;
                if (!$rz->addFile($root . '/' . $rel, 'analytics/' . $rel)) { $saved = false; break; }
            }
            $rz->addFromString('LIESMICH.txt', "Sicherung von QuietCount " . QUIETCOUNT_VERSION . " vor dem Update auf " . $version . " (" . $stamp . ").\nZum Zurückspielen den Ordner analytics aus diesem ZIP über die Installation kopieren; config.php, data/ und backup/ sind nicht enthalten.\n");
            $saved = $rz->close() && $saved;
        }
        $rz = new ZipArchive();
        if (!$saved || $rz->open($rollback) !== true) {
            analytics_update_rmdir($staging); @unlink($rollback); $error = 'Sicherung der bisherigen Version fehlgeschlagen. Es wurde nichts geändert.'; return null;
        }

        // 3. Dateien ersetzen; bei einem Fehler alles zurückspielen.
        $written = [];
        $created = [];
        $failed = '';
        foreach (array_keys($entries) as $rel) {
            $target = $root . '/' . $rel;
            $existed = is_file($target);
            if (!analytics_update_put($target, (string)file_get_contents($staging . '/' . $rel))) { $failed = $rel; break; }
            if ($existed) $written[] = $rel; else $created[] = $rel;
        }
        if ($failed !== '') {
            $restored = true;
            foreach ($written as $rel) {
                $orig = $rz->getFromName('analytics/' . $rel);
                if ($orig === false || !analytics_update_put($root . '/' . $rel, $orig)) $restored = false;
            }
            foreach ($created as $rel) @unlink($root . '/' . $rel);
            $rz->close();
            analytics_update_rmdir($staging);
            if ($restored) {
                @unlink($rollback);
                $error = 'analytics/' . $failed . ' konnte nicht ersetzt werden. Die bisherige Version wurde wiederhergestellt.';
            } else {
                $error = 'analytics/' . $failed . ' konnte nicht ersetzt werden, und nicht alle Dateien ließen sich zurückspielen. Die bisherige Version liegt vollständig in analytics/backup/' . $rollbackName . '.';
            }
            return null;
        }
        $rz->close();
        analytics_update_rmdir($staging);
        if (function_exists('opcache_reset')) @opcache_reset();
        @unlink(analytics_update_cache_file());

        // Nur die drei neuesten Sicherungen behalten.
        $old = glob($backupDir . '/rollback-*.zip') ?: [];
        usort($old, function ($a, $b) { return filemtime($b) - filemtime($a); });
        foreach (array_slice($old, 3) as $f) @unlink($f);
        $result = ['version' => $version, 'rollback' => $rollbackName];
    } finally {
        @unlink($zipFile);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return $result;
}
?>
