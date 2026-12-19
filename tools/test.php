<?php
// QuietCount – automatischer Testlauf vor jedem Release.
//
// Aufruf aus dem Projektordner:
//   php tools/test.php                  alle Tests
//   php tools/test.php --ohne-browser   ohne die Tracker-Tests im Browser
//   php tools/test.php --quelle=PFAD    einen anderen analytics-Ordner prüfen
//
// Der Test arbeitet auf einer Kopie von analytics/ in einem temporären Ordner, mit eigener
// Test-Konfiguration und festen Beispieldaten. config.php, data/ und backup/ des Projekts
// werden nicht gelesen und nicht verändert. Für die Tracker-Tests wird Google Chrome oder
// Chromium gesucht (oder per QUIETCOUNT_TEST_CHROME angegeben); ohne Browser werden sie übersprungen.

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$opts = getopt('', ['ohne-browser', 'quelle:', 'behalten']);
$projectDir = dirname(__DIR__);
$source = isset($opts['quelle']) ? rtrim((string)$opts['quelle'], '/\\') : $projectDir . '/analytics';
if (!is_file($source . '/lib.php')) {
    fwrite(STDERR, "Kein analytics-Ordner gefunden: $source\n");
    exit(2);
}

$T = new QcTest();
$started = microtime(true);
echo "QuietCount-Testlauf mit PHP " . PHP_VERSION . "\n";

// ---------------------------------------------------------------------------
// Testumgebung: Kopie von analytics/, Test-Konfiguration, Beispieldaten
// ---------------------------------------------------------------------------

$root = rtrim(sys_get_temp_dir(), '/\\') . '/quietcount-test-' . bin2hex(random_bytes(4));
$app = $root . '/analytics';
qc_copy_app($source, $app);
@mkdir($root . '/tools', 0755, true);
copy($projectDir . '/tools/dev-router.php', $root . '/tools/dev-router.php');
// Der Test-Server verschickt nie echte Mails: Sein Mailprogramm legt sie als Datei in $root/mails ab.
// mail() von PHP ist dort abgeschaltet, die Mails kommen also nachweislich über den direkten Weg an.
file_put_contents($root . '/tools/fake-sendmail.php', '<?php $d = __DIR__ . "/../mails"; @mkdir($d, 0755, true); file_put_contents($d . "/" . microtime(true) . "-" . mt_rand() . ".eml", "X-Args: " . implode(" ", array_slice($argv, 1)) . "\n" . stream_get_contents(STDIN)); exit(0);');
register_shutdown_function(function () use ($root, $opts) {
    QcServer::stopAll();
    if (isset($opts['behalten'])) {
        echo "Testordner behalten: $root\n";
    } else {
        qc_rmdir($root);
    }
});

$password = 'test-' . bin2hex(random_bytes(8));
$shareToken = bin2hex(random_bytes(16));
$goals = [
    ['name' => 'Anfrage', 'type' => 'page', 'value' => '/danke'],
    ['name' => 'Kontaktformular', 'type' => 'event', 'value' => 'kontaktformular'],
    ['name' => 'Anruf', 'type' => 'event', 'value' => 'Telefon: +49221123456'],
];
qc_write_config($app, [
    'SETUP_COMPLETED' => true,
    'DASHBOARD_PASSWORD' => '',
    'DASHBOARD_PASSWORD_HASH' => password_hash($password, PASSWORD_DEFAULT),
    'SECRET_SALT' => bin2hex(random_bytes(16)),
    'DATA_ROTATION' => 'monthly',
    'DATA_RETENTION_MONTHS' => 0,
    'IGNORE_BOTS' => false,
    'RESPECT_DO_NOT_TRACK' => true,
    'ENABLE_GEO_LOOKUP' => false,
    'DEMO_WHEN_EMPTY' => false,
    'UPDATE_CHECK' => false,
    'PROJECT_DOMAIN' => 'example.com',
    'DASHBOARD_TIMEZONE' => 'Europe/Berlin',
    'GOALS' => $goals,
    'SHARE_TOKEN' => $shareToken,
    'REPORT_ENABLED' => true,
    'REPORT_RECIPIENTS' => ['inhaber@example.com', 'Team@Example.org'],
    'REPORT_FROM' => '',
    'REPORT_DASHBOARD_URL' => 'https://example.com/analytics/dashboard',
]);

$seed = new QcSeed($app . '/data');
$seed->bulk();          // Januar bis April 2025, zufällig, aber immer gleich
$seed->handmade();      // Mai und Juni 2025, wenige Besuche mit bekannten Ergebnissen
$seed->write();

require $app . '/lib.php';
$tz = 'Europe/Berlin';
$goalList = analytics_goals();

function qc_range($from, $to, $tz = 'Europe/Berlin') {
    $zone = new DateTimeZone($tz);
    return [
        (new DateTimeImmutable($from . ' 00:00:00', $zone))->getTimestamp(),
        (new DateTimeImmutable($to . ' 23:59:59', $zone))->getTimestamp(),
    ];
}

// Ergebnis über den Zwischenspeicher, so wie api.php es berechnet.
function qc_stats($from, $to, $filters = [], $mode = 'day') {
    global $tz, $goalList;
    [$f, $t] = qc_range($from, $to);
    $o = analytics_stats_output(analytics_stats_for_range($f, $t, $tz, $mode, $filters, $goalList), $f, $t, false, $tz, $mode, $goalList);
    unset($o['generated_at']);
    return $o;
}

// Vergleichswert ohne Zwischenspeicher: Der ganze Zeitraum in einem Durchgang.
function qc_stats_direct($from, $to, $filters = [], $mode = 'day') {
    global $tz, $goalList;
    [$f, $t] = qc_range($from, $to);
    $st = analytics_stats_collect(analytics_filtered_events($f, $t, $filters, $goalList, $tz), $tz, $mode, $goalList, [$f, $t]);
    $o = analytics_stats_output($st, $f, $t, false, $tz, $mode, $goalList);
    unset($o['generated_at']);
    return $o;
}

function qc_top($o, $key) {
    $out = [];
    foreach ($o['tops'][$key] ?? [] as $row) $out[$row['label']] = $row['value'];
    return $out;
}

function qc_goal($o, $name) {
    foreach ($o['goals'] ?? [] as $g) if ($g['name'] === $name) return $g;
    return null;
}

// ---------------------------------------------------------------------------
$T->section('PHP-Dateien');
// ---------------------------------------------------------------------------

$lintErrors = [];
foreach (qc_php_files($app) as $file) {
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);
    if ($code !== 0) $lintErrors[] = substr($file, strlen($app) + 1) . ': ' . implode(' ', $out);
}
$T->ok(!$lintErrors, 'alle PHP-Dateien fehlerfrei', implode("\n", $lintErrors));

// ---------------------------------------------------------------------------
$T->section('Bekannte Besuche (Mai/Juni 2025)');
// ---------------------------------------------------------------------------

$mj = qc_stats('2025-05-01', '2025-06-30');
$T->eq($mj['kpis']['sessions'], 5, 'Sitzungen');
$T->eq($mj['kpis']['visitors'], 4, 'Besucher');
$T->eq($mj['kpis']['pageviews'], 10, 'Seitenaufrufe');
$T->eq($mj['kpis']['returning_visitors'], 1, 'wiederkehrende Besucher');
$T->eq($mj['kpis']['events'], 5, 'Events gesamt (1 Event + 4 Link-Klicks)');
$T->eq(qc_top($mj, 'events'), ['KONTAKTFORMULAR' => 1], 'Events & Klicks ohne Link-Klicks');
$T->eq(qc_top($mj, 'outbound'), ['partner.de' => 1], 'ausgehende Links');
$T->eq(qc_top($mj, 'downloads'), ['preisliste.pdf' => 1], 'Downloads');
$T->eq(qc_top($mj, 'contacts'), ['E-Mail: info@example.com' => 1, 'Telefon: +49221123456' => 1], 'E-Mail & Telefon (auch alte Klicks ohne Kategorie)');
$nf = [];
foreach ($mj['tops']['not_found'] as $row) $nf[$row['label']] = [$row['value'], $row['source']];
$T->eq($nf, ['/alter-link' => [1, 'altseite.de'], '/gibts-nicht' => [1, 'Intern: /blog']], 'nicht gefundene Seiten mit Herkunft');
$T->eq(qc_goal($mj, 'Anfrage')['conversions'] ?? null, 2, 'Ziel Seite /danke trifft auch /danke/');
$T->eq(qc_goal($mj, 'Kontaktformular')['conversions'] ?? null, 1, 'Ziel Event ohne Groß-/Kleinschreibung');
$T->eq(qc_goal($mj, 'Anruf')['conversions'] ?? null, 1, 'Ziel auf Link-Klick (Telefon)');
$T->eq(qc_goal($mj, 'Anfrage')['rate'] ?? null, 40.0, 'Conversion-Rate');
$T->eq(qc_goal($mj, 'Anfrage')['tied'] ?? null, 2, 'Beste Quelle: Gleichstand zweier Quellen (je 1 Abschluss) wird gezählt');
$T->eq(qc_goal($mj, 'Kontaktformular')['tied'] ?? null, 1, 'Beste Quelle: kein Gleichstand bei nur einer Quelle');
$ties = array_column(qc_goal($mj, 'Anfrage')['sources'] ?? [], 'conversions', 'label');
ksort($ties);
$T->eq($ties, ['Direkt' => 1, 'Social Media' => 1], 'Beste Quelle: beide gleichauf liegenden Quellen in der Liste');
$T->eq(array_slice(array_keys(qc_top($mj, 'pages')), 0, 3), ['/blog', '/preise', '/'], 'Top-Seiten, bei Gleichstand alphabetisch');

$T->section('Besuch über die Monatsgrenze');
$may = qc_stats('2025-05-01', '2025-05-31');
$jun = qc_stats('2025-06-01', '2025-06-30');
$T->eq($may['kpis']['sessions'], 4, 'Mai allein');
$T->eq($jun['kpis']['sessions'], 2, 'Juni allein');
$T->eq($mj['kpis']['sessions'], 5, 'Mai bis Juni zählt den Besuch einmal');
$T->eq(qc_stats_direct('2025-05-01', '2025-06-30')['kpis']['sessions'], 5, 'ohne Zwischenspeicher ebenso');

$T->section('Länder ausblenden');
$T->eq(analytics_clean_country_codes(['br', ' CN ', 'BR', 'Deutschland', '', 'x1', 'AT']), ['AT', 'BR', 'CN'], 'Ländercodes: Groß, ohne Doppelte, nur gültige, sortiert');
$exEvents = [
    ['geo' => ['country' => 'China', 'country_code' => 'CN'], 'path' => '/a'],
    ['geo' => ['country' => 'Brazil'], 'path' => '/b'],
    ['geo' => ['country' => 'Brasilien'], 'path' => '/c'],
    ['geo' => ['country' => 'Germany', 'country_code' => 'DE'], 'path' => '/d'],
    ['geo' => ['country' => 'Unbekannt'], 'path' => '/e'],
];
$T->eq(array_column(iterator_to_array(analytics_without_countries($exEvents, ['BR', 'CN']), false), 'path'), ['/d', '/e'], 'ausgeblendete Länder: Per Code, englischem oder deutschem Namen; Unbekannt bleibt');
$T->section('Letzte Besuche');
$visit = function ($o, $entry) { foreach ($o['recent'] as $v) if ($v['entry'] === $entry && $v['pageviews'] === 3) return $v; return null; };
$T->eq(array_map(function ($v) { return $v['entry']; }, $mj['recent']), ['/alter-link', '/preise', '/blog', '/blog', '/'], 'je Besuch eine Zeile, zuletzt aktiver zuerst');
$v4 = $visit($mj, '/preise');
$T->eq([$v4['start'] ?? null, $v4['time'] ?? null, $v4['exit'] ?? null, array_column($v4['steps'] ?? [], 'path'), $v4['goals'] ?? null],
    ['2025-05-31 23:50', '2025-06-01 00:12', '/danke', ['/preise', '/kontakt', '/danke'], ['Anfrage']], 'Besuch über die Monatsgrenze ist ein Besuch mit ganzem Weg');
$T->same(qc_stats_direct('2025-05-01', '2025-06-30')['recent'], $mj['recent'], 'ohne Zwischenspeicher dieselben Besuche');
$T->eq(array_column($mj['recent'][3]['steps'], 'event'), ['Link zu partner.de', 'Download: preisliste.pdf', 'KONTAKTFORMULAR'], 'Weg zeigt Links, Downloads und Formulare');
$T->eq(array_column($mj['recent'][0]['steps'], 'event'), ['E-Mail: info@example.com'], 'einfacher Klick auf eine E-Mail-Adresse erscheint mit Adresse');

// Langer Besuch: Höchstens 20 Schritte, auch wenn er über Mitternacht in zwei Teilen gerechnet wird.
$long = [];
$startLong = new DateTimeImmutable('2025-03-10 23:40:00', new DateTimeZone($tz));
for ($i = 0; $i < 25; $i++) $long[] = analytics_clean_stored_event(QcSeed::event('pageview', $startLong->modify('+' . $i . ' minutes')->format('Y-m-d H:i:s'), 'lang-1', 'lang-v1', '/seite-' . $i));
foreach ($long as &$ev) $ev['_t'] = strtotime($ev['ts']);
unset($ev);
$midnight = (new DateTimeImmutable('2025-03-11 00:00:00', new DateTimeZone($tz)))->getTimestamp();
$whole = analytics_stats_output(analytics_stats_collect($long, $tz, 'day', [], [$midnight - 86400, $midnight + 86399]), 0, 0, false, $tz);
$before = array_values(array_filter($long, function ($e) use ($midnight) { return $e['_t'] < $midnight; }));
$afterE = array_values(array_filter($long, function ($e) use ($midnight) { return $e['_t'] >= $midnight; }));
$joinedLong = analytics_stats_output(analytics_stats_merge(
    analytics_stats_collect($before, $tz, 'day', [], [$midnight - 86400, $midnight - 1]),
    analytics_stats_collect($afterE, $tz, 'day', [], [$midnight, $midnight + 86399])), 0, 0, false, $tz);
$lv = $whole['recent'][0] ?? [];
$T->eq([count($whole['recent']), $lv['pageviews'] ?? null, count($lv['steps'] ?? []), $lv['more'] ?? null, $lv['steps'][0]['path'] ?? null, $lv['entry'] ?? null, $lv['exit'] ?? null],
    [1, 25, 20, 5, '/seite-5', '/seite-0', '/seite-24'], 'langer Besuch: Die letzten 20 Schritte, die früheren gezählt');
$T->same($joinedLong['recent'], $whole['recent'], 'langer Besuch über Mitternacht: Zusammengefügt gleich');

// Viele Besuche: Höchstens 25; live nur mit Seitenaufruf in den letzten 5 Minuten.
$many = [];
for ($i = 0; $i < 40; $i++) {
    $e = analytics_clean_stored_event(QcSeed::event('pageview', '2025-03-12 10:00:00', 'viele-' . $i, 'viele-v' . $i, '/p' . $i));
    $e['_t'] = time() - 60 * ($i * 3 + 1);
    $many[] = $e;
}
usort($many, function ($a, $b) { return $a['_t'] <=> $b['_t']; });
$mo = analytics_build_stats($many, 0, 0, false, $tz);
$T->eq([count($mo['recent']), $mo['recent'][0]['entry'], array_column(array_slice($mo['recent'], 0, 3), 'live')], [25, '/p0', [true, true, false]], 'höchstens 25 Besuche, „live“ bis 5 Minuten');

$T->section('Filter');
$T->eq(qc_stats('2025-05-01', '2025-06-30', ['country' => 'Deutschland'])['kpis']['sessions'], 2, 'Land (Name wie im Dashboard)');
$T->eq(qc_stats('2025-05-01', '2025-06-30', ['page' => '/blog'])['kpis']['sessions'], 2, 'Seite');
$T->eq(qc_stats('2025-05-01', '2025-06-30', ['goal' => 'Anfrage'])['kpis']['sessions'], 2, 'Ziel');
$T->eq(qc_stats('2025-05-01', '2025-06-30', ['link' => 'Telefon: +49221123456'])['kpis']['sessions'], 1, 'Link');
$T->eq(qc_stats('2025-05-01', '2025-06-30', ['link' => 'partner.de', 'country' => 'Österreich'])['kpis']['sessions'], 1, 'zwei Filter zusammen');
$T->eq(qc_stats('2025-05-01', '2025-06-30', ['country' => 'Deutschland', 'device' => 'Desktop'])['kpis']['sessions'], 0, 'Filter ohne Treffer');
$T->eq([qc_top($mj, 'devices'), qc_stats('2025-05-01', '2025-06-30', ['device' => 'Mobil'])['kpis']['sessions']], [['Desktop' => 3, 'Mobil' => 2], 2], 'Gerät „Mobil“ auch bei der Schreibweise „Mobile“');
$T->eq(analytics_filters_from_request(['f_country' => ' Deutschland ', 'f_unbekannt' => 'x', 'f_page' => '', 'f_link' => ['x'], 'f_device' => 'Mobile']), ['country' => 'Deutschland', 'device' => 'Mobil'], 'Filter aus der Adresse: Nur bekannte, nicht leere Felder');

// ---------------------------------------------------------------------------
$T->section('Besuche ohne Lebenszeichen');
// ---------------------------------------------------------------------------

// Regel: Genau ein Seitenaufruf und sonst nichts (außer perf/error) zählt nach zwei Minuten nicht mehr.
$nowTs = time();
$mk = function ($type, $sid, $ago, $extra = []) use ($nowTs) {
    $e = QcSeed::event($type, date('Y-m-d H:i:s', $nowTs - $ago), $sid, $sid . '-v', '/x', $extra);
    $e['ts'] = gmdate('c', $nowTs - $ago);
    return $e;
};
$rule = [
    $mk('pageview', 'still', 600),
    $mk('pageview', 'leave', 600), $mk('pageleave', 'leave', 590, ['metrics' => ['duration' => 10]]),
    $mk('pageview', 'leave0', 600), $mk('pageleave', 'leave0', 600, ['metrics' => ['duration' => 0]]),
    $mk('pageview', 'beat', 600), $mk('heartbeat', 'beat', 560, ['metrics' => ['duration' => 30]]),
    $mk('pageview', 'zwei', 600), $mk('pageview', 'zwei', 590),
    $mk('pageview', 'klick', 600), $mk('click', 'klick', 595),
    $mk('pageview', 'perf', 600), $mk('perf', 'perf', 600), $mk('error', 'perf', 600),
    $mk('pageview', 'frisch', 30),
];
$silentIds = analytics_silent_session_ids($rule, $tz, $nowTs);
$names = [];
foreach (['still', 'leave', 'leave0', 'beat', 'zwei', 'klick', 'perf', 'frisch'] as $n) if (isset($silentIds[hash('sha256', 'session|' . $n)])) $names[] = $n;
$T->eq($names, ['still', 'leave0', 'perf'], 'ohne Lebenszeichen: Nur Aufruf, Verlassen unter einer Sekunde, nur Ladezeit/Fehler; frische Besuche zählen noch');

// Im Dashboard: August 2025 mit drei echten Besuchen, einem stillen aus Japan und einem echten über die Monatsgrenze.
$aug = [
    QcSeed::event('pageview', '2025-08-10 09:00:00', 'aug-still', 'aug-v1', '/', ['geo' => ['country' => 'Japan', 'country_code' => 'JP', 'city' => 'Tokio', 'region' => 'Tokio'], 'browser' => 'Chrome']),
    QcSeed::event('pageview', '2025-08-10 10:00:00', 'aug-leave', 'aug-v2', '/halle'),
    QcSeed::event('pageleave', '2025-08-10 10:00:25', 'aug-leave', 'aug-v2', '/halle', ['metrics' => ['duration' => 25]]),
    QcSeed::event('pageview', '2025-08-10 11:00:00', 'aug-beat', 'aug-v3', '/halle'),
    QcSeed::event('heartbeat', '2025-08-10 11:00:30', 'aug-beat', 'aug-v3', '/halle', ['metrics' => ['duration' => 30]]),
    QcSeed::event('pageview', '2025-08-31 23:59:50', 'aug-grenze', 'aug-v4', '/grenze'),
];
$aug[] = QcSeed::event('pageleave', '2025-09-01 00:00:30', 'aug-grenze', 'aug-v4', '/grenze', ['metrics' => ['duration' => 40]]);
$augFiles = [];
foreach ($aug as $e) {
    $f = analytics_events_file_for_ts(strtotime($e['ts']));
    $augFiles[$f] = ($augFiles[$f] ?? '') . json_encode($e) . "\n";
}
foreach ($augFiles as $f => $lines) file_put_contents($f, $lines);
clearstatcache();
analytics_ignore_silent_visits(true);
$augOn = qc_stats('2025-08-01', '2025-08-31');
$augOnWarm = qc_stats('2025-08-01', '2025-08-31');
$augDirect = qc_stats_direct('2025-08-01', '2025-08-31');
$T->eq([$augOn['kpis']['sessions'], $augOn['kpis']['pageviews'], array_key_exists('Japan', qc_top($augOn, 'countries')), count($augOn['recent'])], [3, 3, false, 3], 'eingeschaltet: Stiller Besuch fehlt in Besuchen, Aufrufen, Ländern und „Letzte Besuche“');
$T->same($augOnWarm, $augDirect, 'eingeschaltet: Zwischenspeicher rechnet wie ohne, auch über die Monatsgrenze');
$T->eq(qc_stats('2025-08-01', '2025-08-31', ['country' => 'Japan'])['kpis']['sessions'], 0, 'eingeschaltet: Auch mit Filter nicht zu finden');
$T->eq(qc_stats('2025-08-01', '2025-08-31', ['page' => '/grenze'])['kpis']['sessions'], 1, 'eingeschaltet: Lebenszeichen im Folgemonat zählt, auch mit Filter');
analytics_ignore_silent_visits(false);
$augOff = qc_stats('2025-08-01', '2025-08-31');
$T->eq([$augOff['kpis']['sessions'], array_key_exists('Japan', qc_top($augOff, 'countries'))], [4, true], 'ausgeschaltet: Alles wieder da, rückwirkend');
analytics_ignore_silent_visits(true);
foreach (array_keys($augFiles) as $f) unlink($f);
analytics_stats_cache_clear();
clearstatcache();

// ---------------------------------------------------------------------------
$T->section('Besuche zusammenfassen');
// ---------------------------------------------------------------------------

// Ein Besuch ist alles, was ein Besucher ohne mehr als 30 Minuten Pause macht, auch über mehrere Tabs.
// Oktober/November 2025; jeder Seitenaufruf mit Verlassen nach 20 Sekunden als Lebenszeichen.
$okt = [];
$seen = function ($local, $sid, $vid, $path) use (&$okt) {
    $okt[] = QcSeed::event('pageview', $local, $sid, $vid, $path);
    $leave = (new DateTimeImmutable($local, new DateTimeZone('Europe/Berlin')))->modify('+20 seconds')->format('Y-m-d H:i:s');
    $okt[] = QcSeed::event('pageleave', $leave, $sid, $vid, $path, ['metrics' => ['duration' => 20]]);
};
// A: Zwei Tabs kurz nacheinander (Treffer aus der Suche zweimal geöffnet): Ein Besuch mit zwei Seiten.
$seen('2025-10-05 21:31:20', 'okt-a1', 'okt-v1', '/');
$seen('2025-10-05 21:32:00', 'okt-a2', 'okt-v1', '/zwei');
// B: Derselbe Besucher nach 44 Minuten Pause in neuem Tab: Zwei Besuche.
$seen('2025-10-06 09:00:00', 'okt-b1', 'okt-v2', '/b');
$seen('2025-10-06 09:45:00', 'okt-b2', 'okt-v2', '/b');
// C: Dieselbe Sitzungskennung über Stunden (Tracker ohne Speicher im Browser): Drei Besuche.
$seen('2025-10-07 09:16:00', 'okt-c', 'okt-v3', '/c');
$seen('2025-10-07 14:57:00', 'okt-c', 'okt-v3', '/c');
$seen('2025-10-07 17:14:00', 'okt-c', 'okt-v3', '/c');
// D: Netzwechsel im selben Tab (andere Besucherkennung, gleiche Sitzung): Ein Besuch.
$seen('2025-10-08 12:00:00', 'okt-d', 'okt-v4', '/d');
$seen('2025-10-08 12:10:00', 'okt-d', 'okt-v4b', '/d2');
// E: Zwei verschiedene Besucher zur selben Zeit: Zwei Besuche.
$seen('2025-10-09 15:00:00', 'okt-e1', 'okt-v5', '/e');
$seen('2025-10-09 15:00:05', 'okt-e2', 'okt-v6', '/e');
// F: Ferngesteuerter Browser, drei Aufrufe aus immer neuen Tabs ohne Lebenszeichen: Zählt nicht.
foreach (['okt-f1' => '10:00:00', 'okt-f2' => '10:02:00', 'okt-f3' => '10:04:00'] as $sid => $time) {
    $okt[] = QcSeed::event('pageview', '2025-10-10 ' . $time, $sid, 'okt-bot', '/f');
}
// G: Zwei Tabs über das Monatsende: Ein Besuch.
$seen('2025-10-31 23:50:00', 'okt-g1', 'okt-v7', '/g');
$seen('2025-11-01 00:05:00', 'okt-g2', 'okt-v7', '/g2');
// H: Langer Besuch über Mitternacht, alle 20 Minuten ein neuer Tab (20:00 bis 00:40): Ein Besuch.
$hStart = new DateTimeImmutable('2025-10-14 20:00:00', new DateTimeZone('Europe/Berlin'));
for ($i = 0; $i < 15; $i++) $seen($hStart->modify('+' . ($i * 20) . ' minutes')->format('Y-m-d H:i:s'), 'okt-h' . $i, 'okt-v8', '/h' . $i);
usort($okt, function ($x, $y) { return strcmp($x['ts'], $y['ts']); });
$oktFiles = [];
foreach ($okt as $e) {
    $f = analytics_events_file_for_ts(strtotime($e['ts']));
    $oktFiles[$f] = ($oktFiles[$f] ?? '') . json_encode($e) . "\n";
}
foreach ($oktFiles as $f => $lines) file_put_contents($f, $lines);
clearstatcache();
analytics_stats_cache_clear();

$oktOn = qc_stats('2025-10-01', '2025-10-31');
$T->eq([$oktOn['kpis']['sessions'], $oktOn['kpis']['pageviews'], $oktOn['kpis']['visitors']], [11, 27, 9],
    'Oktober: 11 Besuche aus 27 Aufrufen von 9 Besuchern');
$T->eq($oktOn['kpis']['bounce_rate'], round(8 / 11 * 100, 1), 'zwei Tabs kurz nacheinander sind kein Absprung');
$T->same(qc_stats('2025-10-01', '2025-10-31'), qc_stats_direct('2025-10-01', '2025-10-31'), 'Zwischenspeicher rechnet wie ohne');
$both = qc_stats('2025-10-01', '2025-11-30');
$T->eq([$both['kpis']['sessions'], $both['kpis']['pageviews']], [11, 28], 'zwei Tabs über das Monatsende bleiben ein Besuch');
$T->same($both, qc_stats_direct('2025-10-01', '2025-11-30'), 'über das Monatsende: Zwischenspeicher rechnet wie ohne');
// Angebrochener Monat: Jeder Tag wird einzeln gerechnet und gespeichert, der lange Besuch läuft über Mitternacht.
$part = qc_stats('2025-10-12', '2025-10-18');
$T->eq([$part['kpis']['sessions'], $part['kpis']['pageviews'], $part['recent'][0]['pageviews'] ?? null, $part['recent'][0]['entry'] ?? null, $part['recent'][0]['exit'] ?? null],
    [1, 15, 15, '/h0', '/h14'], 'langer Besuch über Mitternacht aus 15 Tabs ist ein Besuch');
$T->same(qc_stats('2025-10-12', '2025-10-18'), qc_stats_direct('2025-10-12', '2025-10-18'), 'langer Besuch: Tageweise gespeichert gleich wie in einem Durchgang');
$T->eq(qc_stats('2025-10-15', '2025-10-18')['kpis']['sessions'], 1, 'langer Besuch: Der Teil nach Mitternacht allein ist ein Besuch');
$zwei = qc_stats('2025-10-01', '2025-10-31', ['page' => '/zwei']);
$T->eq([$zwei['kpis']['sessions'], $zwei['kpis']['pageviews'], qc_top($zwei, 'entry_pages')], [1, 2, ['/' => 1]], 'Filter auf eine Seite zeigt den ganzen Besuch aus beiden Tabs');
$T->eq(qc_stats('2025-10-01', '2025-10-31', ['entry' => '/c'])['kpis']['sessions'], 3, 'gleiche Sitzungskennung nach langer Pause: Jeder Teil ein eigener Besuch');
$T->eq(qc_stats('2025-10-01', '2025-10-31', ['page' => '/d2'])['kpis']['pageviews'], 2, 'Netzwechsel im selben Tab bleibt ein Besuch');
$T->eq(qc_stats('2025-10-01', '2025-10-31', ['page' => '/f'])['kpis']['sessions'], 0, 'Aufrufe ohne Lebenszeichen aus mehreren Tabs zählen nicht');
analytics_ignore_silent_visits(false);
$oktOff = qc_stats('2025-10-01', '2025-10-31');
$T->eq([$oktOff['kpis']['sessions'], $oktOff['kpis']['pageviews']], [12, 30], 'Prüfung auf Lebenszeichen aus: Die drei Aufrufe sind ein Besuch');
analytics_ignore_silent_visits(true);
foreach (array_keys($oktFiles) as $f) unlink($f);
analytics_stats_cache_clear();
clearstatcache();

// ---------------------------------------------------------------------------
$T->section('Besucher-Kennung: Tageswechsel');
// ---------------------------------------------------------------------------

$dayAt = function ($utc, $zone) { return analytics_visitor_day(strtotime($utc . ' UTC'), $zone); };
$T->eq([$dayAt('2025-01-14 22:59:59', 'Europe/Berlin'), $dayAt('2025-01-14 23:00:00', 'Europe/Berlin'), $dayAt('2025-01-15 00:30:00', 'Europe/Berlin')],
    ['2025-01-14', '2025-01-15', '2025-01-15'], 'Winter: Wechsel um Mitternacht deutscher Zeit, nicht um 1 Uhr');
$T->eq([$dayAt('2025-07-14 21:59:59', 'Europe/Berlin'), $dayAt('2025-07-14 22:00:00', 'Europe/Berlin'), $dayAt('2025-07-15 01:30:00', 'Europe/Berlin')],
    ['2025-07-14', '2025-07-15', '2025-07-15'], 'Sommer: Wechsel um Mitternacht deutscher Zeit, nicht um 2 Uhr');
$T->eq([$dayAt('2025-07-14 23:59:59', 'UTC'), $dayAt('2025-07-14 23:59:59', 'Unsinn/Zone'), $dayAt('2025-07-15 03:59:59', 'America/New_York')],
    ['2025-07-14', '2025-07-14', '2025-07-14'], 'andere Zeitzonen; eine ungültige Zeitzone fällt auf Weltzeit zurück');
$serverBefore = $_SERVER;
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0';
$seedDay = analytics_normalize_event(['type' => 'pageview', 'site' => 'example.com', 'url' => 'https://example.com/']);
$_SERVER = $serverBefore;
$T->eq($seedDay['visitor_hash'] ?? null, analytics_hash('visitor|203.0.113.9|Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0|' . analytics_visitor_day(time(), 'Europe/Berlin')),
    'gespeicherte Besucher-Kennung nutzt den Tag der eingestellten Zeitzone');

// ---------------------------------------------------------------------------
$T->section('Dauer: Nur sichtbare Zeit');
// ---------------------------------------------------------------------------

// Die Zeit, in der der Tab im Hintergrund lag, zählt nicht zur Dauer eines Besuchs.
$durOf = function ($rows) use ($tz) {
    $events = [];
    foreach ($rows as $r) {
        $e = analytics_clean_stored_event(QcSeed::event($r[0], $r[1], 'dauer-1', 'dauer-v1', '/lesen', isset($r[2]) ? ['metrics' => ['duration' => $r[2]]] : []));
        $e['_t'] = strtotime($e['ts']);
        $events[] = $e;
    }
    $o = analytics_build_stats($events, 0, 0, false, $tz);
    return [(int)$o['kpis']['avg_duration'], $o['recent'][0]['duration'] ?? null];
};
$T->eq($durOf([
    ['pageview', '2025-03-03 14:57:27'], ['heartbeat', '2025-03-03 14:57:57', 30], ['pageleave', '2025-03-03 14:58:02', 35],
    ['pageleave', '2025-03-03 15:20:20', 3],
]), [38, 38], 'Tab nach 22 Minuten kurz hervorgeholt: 35 + 3 Sekunden, nicht 23 Minuten');
$T->eq($durOf([
    ['pageview', '2025-03-03 10:00:00'], ['pageleave', '2025-03-03 10:00:10', 10],
    ['heartbeat', '2025-03-03 10:10:40', 40], ['heartbeat', '2025-03-03 10:11:10', 70],
]), [80, 80], 'zurück im Tab ohne späteres Verlassen-Signal: Die gemeldete sichtbare Zeit zählt');
$T->eq($durOf([
    ['pageview', '2025-03-03 11:00:00'], ['click', '2025-03-03 11:10:00'], ['pageleave', '2025-03-03 11:10:30', 630],
]), [630, 630], 'durchgehend sichtbar: Die ganze Zeit zählt');
$T->eq($durOf([
    ['pageview', '2025-03-03 12:00:00'], ['pageview', '2025-03-03 12:04:00'], ['pageview', '2025-03-03 12:09:00'],
]), [540, 540], 'ohne Verlassen-Signale: Abstände zwischen den Seitenaufrufen zählen wie bisher');
// Über Mitternacht in zwei Teilen gerechnet: Gleiche Dauer wie in einem Durchgang.
$night = [];
foreach ([['pageview', '2025-03-10 23:50:00'], ['pageleave', '2025-03-10 23:50:20', 20], ['pageleave', '2025-03-11 00:05:10', 10], ['pageview', '2025-03-11 00:05:11'], ['pageleave', '2025-03-11 00:05:41', 30]] as $r) {
    $e = analytics_clean_stored_event(QcSeed::event($r[0], $r[1], 'dauer-2', 'dauer-v2', '/nacht', isset($r[2]) ? ['metrics' => ['duration' => $r[2]]] : []));
    $e['_t'] = strtotime($e['ts']);
    $night[] = $e;
}
$nightWhole = analytics_stats_output(analytics_stats_collect($night, $tz, 'day', [], [$midnight - 86400, $midnight + 86399]), 0, 0, false, $tz);
$nightJoined = analytics_stats_output(analytics_stats_merge(
    analytics_stats_collect(array_slice($night, 0, 2), $tz, 'day', [], [$midnight - 86400, $midnight - 1]),
    analytics_stats_collect(array_slice($night, 2), $tz, 'day', [], [$midnight, $midnight + 86399])), 0, 0, false, $tz);
$T->eq([$nightWhole['kpis']['sessions'], (int)$nightWhole['kpis']['avg_duration'], $nightWhole['recent'][0]['duration'] ?? null], [1, 60, 60], 'über Mitternacht mit Pause im Hintergrund: 20 + 10 + 30 Sekunden');
$T->eq([$nightJoined['kpis']['sessions'], (int)$nightJoined['kpis']['avg_duration'], $nightJoined['recent'][0]['duration'] ?? null], [1, 60, 60], 'über Mitternacht: In zwei Teilen gerechnet gleich');

// ---------------------------------------------------------------------------
$T->section('Zwischenspeicher: Gleiche Zahlen wie ohne');
// ---------------------------------------------------------------------------

$cases = [
    ['2025-01-01', '2025-04-30', []],
    ['2025-01-15', '2025-03-20', []],
    ['2025-02-01', '2025-02-28', []],
    ['2025-01-01', '2025-06-30', []],
    ['2025-01-01', '2025-04-30', ['country' => 'Deutschland']],
    ['2025-01-01', '2025-04-30', ['goal' => 'Anfrage']],
    ['2025-01-01', '2025-04-30', ['link' => 'partner.de']],
    ['2025-01-10', '2025-03-31', ['page' => '/preise', 'device' => 'Mobil']],
    ['2025-01-01', '2025-04-30', ['source' => 'Social Media']],
    ['2025-02-03', '2025-02-17', []],
    ['2025-03-28', '2025-04-03', []],
    ['2025-01-20', '2025-02-10', ['goal' => 'Kontaktformular']],
    ['2025-04-10', '2025-04-29', ['country' => 'Österreich', 'device' => 'Desktop']],
];
analytics_stats_cache_clear();
foreach ($cases as [$from, $to, $filters]) {
    $label = "$from bis $to" . ($filters ? ' mit ' . json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '');
    $direct = qc_stats_direct($from, $to, $filters);
    $cold = qc_stats($from, $to, $filters);
    $warm = qc_stats($from, $to, $filters);
    $T->same($cold, $direct, "$label: Erster Aufruf");
    $T->same($warm, $direct, "$label: Aus dem Zwischenspeicher");
}
$bulk = qc_stats_direct('2025-01-01', '2025-04-30');
$T->ok($bulk['kpis']['sessions'] > 1000 && $bulk['kpis']['pageviews'] > $bulk['kpis']['sessions'], 'Beispieldaten sind umfangreich genug', json_encode($bulk['kpis']));
$T->ok(count(glob(analytics_stats_cache_dir() . '/stats-*.json')) > 0, 'Zwischenspeicher wurde angelegt');

// Geänderte Monatsdatei: Der Monat wird neu gerechnet.
$before = qc_stats('2025-02-01', '2025-02-28');
$feb = $app . '/data/events-2025-02.ndjson';
$extra = QcSeed::event('pageview', '2025-02-14 12:00:00', 'neu-1', 'neu-v1', '/nachtrag');
$extraLeave = QcSeed::event('pageleave', '2025-02-14 12:00:20', 'neu-1', 'neu-v1', '/nachtrag', ['metrics' => ['duration' => 20]]);
file_put_contents($feb, json_encode($extra) . "\n" . json_encode($extraLeave) . "\n", FILE_APPEND);
clearstatcache();
touch($feb, time() + 5);
$after = qc_stats('2025-02-01', '2025-02-28');
$T->eq($after['kpis']['pageviews'], $before['kpis']['pageviews'] + 1, 'geänderte Monatsdatei wird neu gerechnet');

// Angebrochene Monate: Jeder abgeschlossene Tag wird einzeln gemerkt.
analytics_stats_cache_clear();
qc_stats('2025-02-10', '2025-03-05');
$segments = array_map(function ($f) { return json_decode((string)file_get_contents($f), true)['segment'] ?? ''; }, glob(analytics_stats_cache_dir() . '/stats-*.json') ?: []);
sort($segments);
$T->eq([count($segments), $segments[0] ?? null, $segments[18] ?? null, end($segments)], [24, '2025-02-10', '2025-02-28', '2025-03-05'], 'angebrochene Monate werden tageweise gemerkt');

// Laufender Monat: Neue Besuche heute lassen die gemerkten vergangenen Tage gültig.
$zone = new DateTimeZone($tz);
$now = new DateTimeImmutable('now', $zone);
$dayOld = $now->modify('-2 days');
$fileFor = function ($local) use ($zone) { return analytics_events_file_for_ts((new DateTimeImmutable($local, $zone))->getTimestamp()); };
$oldLocal = $dayOld->format('Y-m-d') . ' 12:00:00';
file_put_contents($fileFor($oldLocal), json_encode(QcSeed::event('pageview', $oldLocal, 'lauf-1', 'lauf-v1', '/vorgestern')) . "\n" . json_encode(QcSeed::event('heartbeat', $dayOld->format('Y-m-d') . ' 12:00:30', 'lauf-1', 'lauf-v1', '/vorgestern', ['metrics' => ['duration' => 30]])) . "\n", FILE_APPEND);
clearstatcache();
analytics_stats_cache_clear();
$first = qc_stats($dayOld->format('Y-m-d'), $now->format('Y-m-d'));
$cacheCount = count(glob(analytics_stats_cache_dir() . '/stats-*.json'));
$nowLocal = $now->modify('-3 minutes')->format('Y-m-d H:i:s');
$nowLeave = $now->modify('-2 minutes')->format('Y-m-d H:i:s');
file_put_contents($fileFor($nowLocal), json_encode(QcSeed::event('pageview', $nowLocal, 'lauf-2', 'lauf-v2', '/heute')) . "\n" . json_encode(QcSeed::event('pageleave', $nowLeave, 'lauf-2', 'lauf-v2', '/heute', ['metrics' => ['duration' => 60]])) . "\n", FILE_APPEND);
clearstatcache();
$second = qc_stats($dayOld->format('Y-m-d'), $now->format('Y-m-d'));
$T->eq([$cacheCount, $second['kpis']['pageviews'] - $first['kpis']['pageviews'], count(glob(analytics_stats_cache_dir() . '/stats-*.json'))], [2, 1, 2], 'neuer Besuch heute: Vergangene Tage bleiben gemerkt, heute wird frisch gezählt');
$T->same($second, qc_stats_direct($dayOld->format('Y-m-d'), $now->format('Y-m-d')), 'laufender Monat: Gleiche Zahlen wie ohne Zwischenspeicher');

// Gemerkter Abschnitt mit laufender Monatsdatei: Gilt, solange sie nicht kleiner geworden ist.
analytics_stats_cache_put('pruefung', 'x', ['pageviews' => 7], ['events-2099-01.ndjson' => 100]);
$T->eq([
    analytics_stats_cache_get('pruefung', ['events-2099-01.ndjson' => 100])['pageviews'] ?? null,
    analytics_stats_cache_get('pruefung', ['events-2099-01.ndjson' => 250])['pageviews'] ?? null,
    analytics_stats_cache_get('pruefung', ['events-2099-01.ndjson' => 40]),
    analytics_stats_cache_get('pruefung', []),
], [7, 7, null, null], 'laufende Monatsdatei: Gewachsen gilt, kleiner oder fehlend nicht');
analytics_stats_cache_clear();

// Schlankes Speicherformat: Dieselben Events ohne leere Felder ergeben genau dieselben Zahlen.
$lean = [];
foreach ($cases as [$from, $to, $filters]) $lean[] = qc_stats_direct($from, $to, $filters);
$originals = [];
foreach (glob($app . '/data/events-*.ndjson') as $f) {
    $originals[$f] = file_get_contents($f);
    $out = '';
    foreach (explode("\n", trim($originals[$f])) as $l) {
        $out .= json_encode(analytics_compact_event(json_decode($l, true)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
    file_put_contents($f, $out);
}
clearstatcache();
analytics_stats_cache_clear();
$leanSame = [];
foreach ($cases as $i => [$from, $to, $filters]) $leanSame[] = qc_stats_direct($from, $to, $filters) == $lean[$i] && qc_stats($from, $to, $filters) == $lean[$i];
$leanSize = array_sum(array_map('filesize', array_keys($originals)));
$fullSize = array_sum(array_map('strlen', $originals));
$T->ok(!in_array(false, $leanSame, true), 'schlankes Speicherformat: Gleiche Zahlen wie mit allen Feldern', json_encode($leanSame));
$T->ok($leanSize < $fullSize * 0.85, 'schlankes Speicherformat: Deutlich kleiner', $leanSize . ' statt ' . $fullSize . ' Bytes');
foreach ($originals as $f => $content) file_put_contents($f, $content);
clearstatcache();
analytics_stats_cache_clear();
$T->eq(analytics_compact_event(['a' => '', 'b' => null, 'c' => false, 'd' => 0, 'e' => 0.0, 'f' => ['x' => '', 'y' => []], 'g' => ['z' => 'w'], 'h' => '0']), ['d' => 0, 'e' => 0.0, 'g' => ['z' => 'w'], 'h' => '0'], 'leere Felder fallen weg, Zahlen und "0" bleiben');

// Große Monatsdatei: Der Leser springt an den Anfang des Zeitraums und hört nach seinem Ende auf.
// Ergebnis muss genau dem vollständigen Durchlesen entsprechen, auch bei leicht verspäteten Zeilen.
$bigFile = $app . '/data/events-2024-06.ndjson';
$bigLines = [];
$bigStart = (new DateTimeImmutable('2024-06-01 00:00:00', new DateTimeZone('UTC')))->getTimestamp();
for ($i = 0; $i < 4000; $i++) {
    $t = $bigStart + $i * 640 + ($i % 7 === 3 ? -900 : 0);
    $e = QcSeed::event('pageview', '2024-01-01 00:00:00', 'gross-' . $i, 'gv-' . $i, '/seite-' . ($i % 50));
    $e['ts'] = gmdate('c', $t);
    $e['title'] = str_repeat('Titel ', 40);
    $bigLines[] = json_encode($e);
}
file_put_contents($bigFile, implode("\n", $bigLines) . "\n");
$brute = function ($from, $to) use ($bigLines) {
    $n = 0;
    foreach ($bigLines as $l) { $t = strtotime(json_decode($l, true)['ts']); if ($t >= $from && $t <= $to) $n++; }
    return $n;
};
$seekOk = [];
foreach ([['2024-06-01', '2024-06-01'], ['2024-06-09', '2024-06-09'], ['2024-06-15', '2024-06-20'], ['2024-06-29', '2024-06-30'], ['2024-05-31', '2024-07-01']] as [$a, $b]) {
    $from = (new DateTimeImmutable($a . ' 00:00:00', new DateTimeZone('UTC')))->getTimestamp();
    $to = (new DateTimeImmutable($b . ' 23:59:59', new DateTimeZone('UTC')))->getTimestamp();
    $seekOk[] = iterator_count(analytics_iter_events($from, $to)) === $brute($from, $to);
}
$T->ok(filesize($bigFile) > ANALYTICS_SEEK_MIN_BYTES && !in_array(false, $seekOk, true), 'große Monatsdatei: Springen liefert dieselben Events wie vollständiges Lesen', json_encode($seekOk));
unlink($bigFile);
clearstatcache();

// ---------------------------------------------------------------------------
$T->section('Einzelne Regeln');
// ---------------------------------------------------------------------------

$page = function ($v) { return ['name' => 'x', 'type' => 'page', 'value' => $v]; };
$event = function ($v) { return ['name' => 'x', 'type' => 'event', 'value' => $v]; };
$goalCases = [
    [$page('/danke'), 'page', '/danke', true],
    [$page('/danke'), 'page', '/danke/', true],
    [$page('/danke/'), 'page', '/danke', true],
    [$page('/danke'), 'page', '/danke-schoen', false],
    [$page('/shop/*'), 'page', '/shop/artikel', true],
    [$page('/shop/*'), 'page', '/shopping', false],
    [$page('/'), 'page', '/', true],
    [$page('/'), 'page', '/preise', false],
    [$event('Kontaktformular'), 'event', 'kontaktformular', true],
    [$event('Kontaktformular'), 'event', 'Kontaktformular senden', false],
    [$event('/danke'), 'page', '/danke', false],
];
$bad = [];
foreach ($goalCases as [$g, $type, $value, $want]) {
    if (analytics_goal_matches($g, $type, $value) !== $want) $bad[] = "{$g['type']} {$g['value']} gegen $type $value";
}
$T->ok(!$bad, 'Ziele: Seiten, Unterseiten mit *, Schrägstrich am Ende, Events', implode("\n", $bad));

$li = function ($type, $cat, $name, $label) {
    $r = analytics_link_info(['type' => $type, 'event' => ['category' => $cat, 'name' => $name, 'label' => $label]]);
    return $r ? $r['kind'] . ' ' . $r['name'] : null;
};
$T->eq([
    $li('click', 'E-Mail', 'E-Mail: info@example.com', 'mailto:info@example.com'),
    $li('click', '', 'Klick: Mail', 'mailto:Info%40Example.com?subject=Hallo'),
    $li('click', '', 'Klick: Anrufen', 'tel:+49 221 / 123456'),
    $li('click', 'Download', 'Download: Katalog 2025.pdf', 'https://example.com/get'),
    $li('click', '', 'Klick: PDF', 'https://example.com/files/preise.pdf?v=2'),
    $li('click', 'Outbound-Klick', 'Outbound: partner.de', 'https://www.partner.de/x'),
    $li('click', '', 'Outbound: www.Partner.de', ''),
    $li('click', 'Klick', 'Klick: Menü', '/kontakt'),
    $li('pageview', '', '', 'mailto:x@example.com'),
], [
    'contacts E-Mail: info@example.com',
    'contacts E-Mail: info@example.com',
    'contacts Telefon: +49221123456',
    'downloads Katalog 2025.pdf',
    'downloads preise.pdf',
    'outbound partner.de',
    'outbound partner.de',
    null,
    null,
], 'Links: E-Mail, Telefon, Downloads, ausgehend, auch Klicks ohne Kategorie');

$T->eq([
    analytics_not_found_source(['url' => 'https://www.example.com/x', 'referrer' => 'https://example.com/blog']),
    analytics_not_found_source(['url' => 'https://example.com/x', 'referrer' => 'https://www.altseite.de/link']),
    analytics_not_found_source(['url' => 'https://example.com/x', 'referrer' => '']),
], ['Intern: /blog', 'altseite.de', 'Direkt / unbekannt'], '404: Herkunft intern, andere Website, direkt');

$T->eq(analytics_top(['/b' => 2, '/a' => 2, '/c' => 5, '/d' => 1], 3), [
    ['label' => '/c', 'value' => 5], ['label' => '/a', 'value' => 2], ['label' => '/b', 'value' => 2],
], 'Ranglisten: Bei Gleichstand alphabetisch');

$T->ok(analytics_share_valid($shareToken) && !analytics_share_valid($shareToken . 'x') && !analytics_share_valid('') && !analytics_share_valid(strtoupper($shareToken) . '!'), 'Teilen-Link: Nur der richtige Schlüssel gilt');

$ua = function ($s) { return analytics_detect_browser($s); };
$T->eq([
    $ua('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) FxiOS/133.0 Mobile/15E148 Safari/605.1.15'),
    $ua('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 EdgiOS/131.0.2903.68 Mobile/15E148 Safari/604.1'),
    $ua('Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 EdgA/131.0.0.0'),
    $ua('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0'),
    $ua('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
    $ua('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15'),
    $ua('Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'),
], ['Firefox', 'Edge', 'Edge', 'Edge', 'Chrome', 'Safari', 'Firefox'], 'Browser-Erkennung, auch Firefox und Edge auf dem Smartphone');

$T->eq([analytics_event_label('Form Submit'), analytics_event_label('formsubmit'), analytics_event_label('Formular gesendet'),
    analytics_goal_matches($event('Form Submit'), 'event', 'Formular gesendet'), analytics_goal_matches($event('formular gesendet'), 'event', 'Formular gesendet')],
    ['Formular gesendet', 'Formular gesendet', 'Formular gesendet', true, true], 'Formular ohne Namen heißt „Formular gesendet“, Ziele treffen beide Schreibweisen');

$srv0 = $_SERVER;
$origin = function ($host, $domain, $https) {
    $_SERVER['HTTP_HOST'] = $host; $_SERVER['HTTPS'] = $https ? 'on' : ''; unset($_SERVER['SERVER_PORT'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
    return quietcount_site_origin($domain);
};
$T->eq([$origin('example.com', 'example.com', true), $origin('www.example.com', 'example.com', false), $origin('localhost:8010', 'example.com', false), $origin('zahlen.example.org', 'https://Example.com/', false)],
    ['https://example.com', 'http://example.com', 'https://example.com', 'https://example.com'], 'Opt-out-Links: https, nur auf derselben Domain ohne https dann http');
$_SERVER = $srv0;
$tzOpts = quietcount_timezone_options('America/New_York');
$T->eq([substr_count($tzOpts, ' selected'), strpos($tzOpts, '<option value="America/New_York" selected>') !== false, substr_count($tzOpts, 'value="Europe/Berlin"'), substr_count(quietcount_timezone_options('Unsinn/Ort'), '<option value="Europe/Berlin" selected>'), substr_count($tzOpts, '<option') > 300],
    [1, true, 1, 1, true], 'Zeitzonen: Alle wählbar, die üblichen zuerst, genau eine ausgewählt');
$demoLive = analytics_build_stats((function () { $e = analytics_demo_events(time() - 86400 * 7, time(), 23); usort($e, function ($a, $b) { return strcmp($a['ts'], $b['ts']); }); return $e; })(), time() - 86400 * 7, time(), true, 'Europe/Berlin', 'day', []);
$T->ok(($demoLive['kpis']['live'] ?? 0) >= 4, 'Beispieldaten zeigen Live-Besucher');

$srv = $_SERVER;
$src = function ($script, $host, $domain, $https = false) {
    $_SERVER['SCRIPT_NAME'] = $script; $_SERVER['HTTP_HOST'] = $host; $_SERVER['HTTPS'] = $https ? 'on' : ''; unset($_SERVER['SERVER_PORT'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
    return quietcount_tracker_src($domain, '9.9.9');
};
$T->eq([
    $src('/analytics/integration.php', 'example.com', 'example.com'),
    $src('/analytics/integration.php', 'www.example.com', 'https://example.com/'),
    $src('/statistik/zahlen/integration.php', 'example.com', 'example.com'),
    $src('/analytics/integration.php', 'zahlen.example.org', 'example.com', true),
    $src('/analytics/setup.php', 'localhost:8010', ''),
    $src('/analytics/integration.php', 'evil"><script>', 'example.com'),
], [
    '/analytics/tracker.js?v=9.9.9',
    '/analytics/tracker.js?v=9.9.9',
    '/statistik/zahlen/tracker.js?v=9.9.9',
    'https://zahlen.example.org/analytics/tracker.js?v=9.9.9',
    '/analytics/tracker.js?v=9.9.9',
    '/analytics/tracker.js?v=9.9.9',
], 'Tracking-Code: Pfad folgt dem Ordner, andere Domain bekommt die volle Adresse');
$_SERVER = $srv;

$T->eq([analytics_access_probe(), trim((string)@file_get_contents($app . '/data/zugriffstest.txt'))], ['data/zugriffstest.txt', ANALYTICS_ACCESS_PROBE], 'Zugriffstest: Testdatei im Datenordner angelegt');

// Suche auf der Website: Begriff aus der Adresse, bereinigt und ohne persönliche Angaben.
$T->eq([
    analytics_search_term_from_params(['s' => "  Bücher \t  Köln "]),
    analytics_search_term_from_params(['Q' => 'Preise']),
    analytics_search_term_from_params(['suche' => 'Max.Muster@example.com Anfrage']),
    analytics_search_term_from_params(['q' => 'ruf 0221 / 123 45-67 an']),
    analytics_search_term_from_params(['q' => 'plz 50667']),
    analytics_search_term_from_params(['s' => '', 'query' => 'zweiter']),
    analytics_search_term_from_params(['page' => '2', 'id' => 'x']),
    analytics_search_term_from_params(['s' => ['a', 'b']]),
    analytics_search_term_from_params(['search' => str_repeat('a', 100)]),
], ['bücher köln', 'preise', '[E-Mail] anfrage', 'ruf [Nummer] an', 'plz 50667', 'zweiter', '', '', str_repeat('a', 80) . '…'],
    'Suche: Begriff aus ?s=, ?q=, ?suche= …, klein, ohne E-Mail-Adressen und lange Nummern, gekürzt');
$searchEvents = [
    QcSeed::event('pageview', '2024-04-02 10:00:00', 'su-1', 'suv-1', '/', ['search' => 'preise']),
    QcSeed::event('pageview', '2024-04-02 10:01:00', 'su-1', 'suv-1', '/page/2/', ['search' => 'preise']),
    QcSeed::event('pageview', '2024-04-02 10:02:00', 'su-1', 'suv-1', '/', ['search' => 'kontakt']),
    QcSeed::event('pageview', '2024-04-02 10:03:00', 'su-1', 'suv-1', '/kontakt'),
    QcSeed::event('pageview', '2024-04-02 11:00:00', 'su-2', 'suv-2', '/?s=Preise&utm_source=x'),
    QcSeed::event('pageview', '2024-04-02 11:01:00', 'su-2', 'suv-2', '/preise'),
    QcSeed::event('pageview', '2024-04-02 12:00:00', 'su-3', 'suv-3', '/blog'),
];
$T->eq(array_map(function ($n) { $d = analytics_geo_display_country($n); return $d['code'] . ' ' . $d['name']; }, ['Hong Kong', 'Viet Nam', 'Czechia', 'Türkiye', 'Russian Federation', 'Germany']),
    ['HK Hongkong', 'VN Vietnam', 'CZ Tschechien', 'TR Türkei', 'RU Russland', 'DE Deutschland'], 'Länder: Schreibweisen des Städte-Dienstes bekommen Code, Flagge und deutschen Namen');
$cityEvents = [];
for ($ci = 1; $ci <= 30; $ci++) $cityEvents[] = QcSeed::event('pageview', '2024-04-02 ' . sprintf('%02d', 8 + intdiv($ci, 4)) . ':' . sprintf('%02d', ($ci % 4) * 10) . ':00', 'ci-' . $ci, 'civ-' . $ci, '/', ['geo' => ['country' => 'Germany', 'region' => '', 'city' => 'Stadt ' . $ci]]);
$cityTop = analytics_build_stats($cityEvents, strtotime('2024-04-02 00:00:00 Europe/Berlin'), strtotime('2024-04-02 00:00:00 Europe/Berlin') + 86399, false, 'Europe/Berlin', 'hour')['tops']['cities'] ?? [];
$countryEvents = [];
$countryNames = ['Germany', 'Austria', 'Switzerland', 'France', 'Italy', 'Spain', 'Netherlands', 'Belgium', 'Poland', 'Denmark', 'Sweden', 'Norway', 'Finland', 'Portugal', 'Ireland', 'Greece', 'Czechia', 'Hungary', 'Romania', 'Croatia', 'Slovenia', 'Slovakia', 'Bulgaria', 'Estonia', 'Latvia', 'Lithuania', 'Luxembourg', 'Malta', 'Iceland', 'Japan'];
foreach ($countryNames as $ci => $cn) $countryEvents[] = QcSeed::event('pageview', '2024-04-02 ' . sprintf('%02d', 8 + intdiv($ci, 4)) . ':' . sprintf('%02d', ($ci % 4) * 10) . ':00', 'co-' . $ci, 'cov-' . $ci, '/', ['geo' => ['country' => $cn, 'region' => '', 'city' => '']]);
$countryTop = analytics_build_stats($countryEvents, strtotime('2024-04-02 00:00:00 Europe/Berlin'), strtotime('2024-04-02 00:00:00 Europe/Berlin') + 86399, false, 'Europe/Berlin', 'hour')['tops']['countries'] ?? [];
$T->eq(count($cityTop), 25, 'Städte: Bis zu 25 Städte für „Mehr anzeigen“, die Karte zeigt zuerst acht');
$techEvents = [];
for ($ti = 1; $ti <= 30; $ti++) $techEvents[] = QcSeed::event('pageview', '2024-04-02 ' . sprintf('%02d', 8 + intdiv($ti, 4)) . ':' . sprintf('%02d', ($ti % 4) * 10) . ':00', 'te-' . $ti, 'tev-' . $ti, '/', ['browser' => 'Browser ' . $ti, 'os' => 'System ' . $ti, 'client' => ['language' => 'x' . $ti]]);
$techTops = analytics_build_stats($techEvents, strtotime('2024-04-02 00:00:00 Europe/Berlin'), strtotime('2024-04-02 00:00:00 Europe/Berlin') + 86399, false, 'Europe/Berlin', 'hour')['tops'];
$T->eq([count($techTops['browsers'] ?? []), count($techTops['os'] ?? []), count($techTops['languages'] ?? [])], [25, 25, 25], 'Publikum: Browser, Betriebssysteme und Sprachen liefern bis zu 25 für „Mehr anzeigen“');
$T->eq([count($countryTop), isset($countryTop[0]['code'])], [25, true], 'Länder: Bis zu 25 Länder mit Ländercode (für Flagge und Auge), die Karte zeigt zuerst acht');
$listEvents = [];
for ($li = 1; $li <= 30; $li++) {
    $lt = '2024-04-02 ' . sprintf('%02d', 8 + intdiv($li, 4)) . ':' . sprintf('%02d', ($li % 4) * 10) . ':00';
    $listEvents[] = QcSeed::event('pageview', $lt, 'li-' . $li, 'liv-' . $li, '/seite-' . $li, ['search' => 'begriff ' . $li]);
    $listEvents[] = QcSeed::event('pageview', $lt, 'lf-' . $li, 'lfv-' . $li, '/fehlt-' . $li, ['event' => ['name' => '404', 'category' => '404']]);
}
$listTops = analytics_build_stats($listEvents, strtotime('2024-04-02 00:00:00 Europe/Berlin'), strtotime('2024-04-02 00:00:00 Europe/Berlin') + 86399, false, 'Europe/Berlin', 'hour')['tops'];
$T->eq(array_map(function ($k) use ($listTops) { return count($listTops[$k] ?? []); }, ['pages', 'entry_pages', 'exit_pages', 'not_found', 'searches']), [25, 25, 25, 25, 25],
    'Inhalte: Seiten, Einstieg, Ausstieg, 404 und Suche liefern bis zu 25 für „Mehr anzeigen“, die Karten zeigen zuerst acht');
$mktEvents = [];
for ($li = 1; $li <= 30; $li++) {
    $lt = '2024-04-03 ' . sprintf('%02d', 8 + intdiv($li, 4)) . ':' . sprintf('%02d', ($li % 4) * 10) . ':00';
    $mktEvents[] = QcSeed::event('pageview', $lt, 'mk-' . $li, 'mkv-' . $li, '/', ['referrer' => 'https://quelle-' . $li . '.de/', 'referrer_domain' => 'quelle-' . $li . '.de', 'source_type' => 'Referral', 'source_name' => 'quelle-' . $li . '.de',
        'utm' => ['source' => 'quelle' . $li, 'medium' => 'medium' . $li, 'campaign' => 'kampagne' . $li, 'term' => '', 'content' => '']]);
    $mktEvents[] = QcSeed::event('click', $lt, 'mk-' . $li, 'mkv-' . $li, '/', ['event' => ['name' => 'Knopf ' . $li, 'category' => '', 'label' => '', 'value' => null]]);
    $mktEvents[] = QcSeed::event('error', $lt, 'mk-' . $li, 'mkv-' . $li, '/', ['error' => ['message' => 'Fehler ' . $li, 'source' => '', 'line' => null, 'column' => null]]);
}
$mktTops = analytics_build_stats($mktEvents, strtotime('2024-04-03 00:00:00 Europe/Berlin'), strtotime('2024-04-03 00:00:00 Europe/Berlin') + 86399, false, 'Europe/Berlin', 'hour')['tops'];
$T->eq(array_map(function ($k) use ($mktTops) { return count($mktTops[$k] ?? []); }, ['referrers', 'utm_sources', 'utm_mediums', 'utm_campaigns', 'events', 'errors']), [25, 25, 25, 25, 25, 25],
    'Marketing und Events: Referrer, UTM, Kampagnen, Events und Fehler liefern bis zu 25 für „Mehr anzeigen“');
$searchFrom = strtotime('2024-04-02 00:00:00 Europe/Berlin');
$searchStats = analytics_build_stats($searchEvents, $searchFrom, $searchFrom + 86399, false, 'Europe/Berlin', 'hour');
$T->eq([qc_top($searchStats, 'searches'), $searchStats['tops']['search_total'] ?? null], [['preise' => 2, 'kontakt' => 1], 3], 'Suche: Je Besuch einmal gezählt, auch ältere Einträge mit gespeichertem Query-String');
$T->eq([analytics_strip_search_from_path('/?s=preise'), analytics_strip_search_from_path('/suche?Q=x&seite=2#treffer'), analytics_strip_search_from_path('/blog?kategorie=news'), analytics_strip_search_from_path('/')],
    ['/', '/suche?seite=2#treffer', '/blog?kategorie=news', '/'], 'Suche: Suchparameter fallen aus der Seitenadresse, andere bleiben');
$T->eq([qc_top($searchStats, 'pages')['/'] ?? null, isset(qc_top($searchStats, 'pages')['/?s=Preise'])], [3, false], 'Suche: Suchadressen stehen nicht als eigene Seiten in den Listen');
$searchIds = analytics_filter_session_ids($searchEvents, ['search' => 'preise'], [], 'Europe/Berlin');
$T->eq(array_keys($searchIds), [hash('sha256', 'session|su-1'), hash('sha256', 'session|su-2')], 'Suche: Filter per Klick findet die Besuche mit dieser Suche, nicht die ohne');
$T->eq([analytics_geo_display_country('Hong Kong', 'HK')['name'], analytics_geo_display_country('Sonderverwaltungszone Hongkong')['code'], analytics_geo_display_city('Hong Kong'), analytics_geo_display_country('Macao', 'MO')['name']],
    ['Hongkong', 'HK', 'Hongkong', 'Macau'], 'Orte: Hongkong und Macau mit kurzem Namen');

// ---------------------------------------------------------------------------
$T->section('Wochenbericht');
// ---------------------------------------------------------------------------

$berlin = function ($local) { return (new DateTimeImmutable($local, new DateTimeZone('Europe/Berlin')))->getTimestamp(); };
$cur = function ($local, $zone = 'Europe/Berlin') { $r = analytics_report_current((new DateTimeImmutable($local, new DateTimeZone($zone)))->getTimestamp(), $zone); return [$r['week'], $r['from_date'], $r['to_date']]; };
$T->eq([$cur('2026-12-14 07:59'), $cur('2026-12-14 08:00'), $cur('2026-12-20 23:59'), $cur('2026-12-21 08:00')],
    [['2026-W49', '2026-11-30', '2026-12-06'], ['2026-W50', '2026-12-07', '2026-12-13'], ['2026-W50', '2026-12-07', '2026-12-13'], ['2026-W51', '2026-12-14', '2026-12-20']],
    'Termin: Montag ab 8 Uhr, Bericht über Montag bis Sonntag der Vorwoche');
$spring = analytics_report_current($berlin('2025-03-31 09:00'));
$autumn = analytics_report_current($berlin('2025-10-27 09:00'));
$T->eq([($spring['to'] + 1 - $spring['from']) / 3600, ($autumn['to'] + 1 - $autumn['from']) / 3600, date('c', $spring['due']), date('c', $spring['next'])],
    [167, 169, date('c', $berlin('2025-03-31 08:00')), date('c', $berlin('2025-04-07 08:00'))], 'Zeitumstellung: Woche mit 167 und 169 Stunden, Termin bleibt 8 Uhr Ortszeit');
$ny = analytics_report_current((new DateTimeImmutable('2026-12-14 08:30', new DateTimeZone('America/New_York')))->getTimestamp(), 'America/New_York');
$T->eq([$cur('2026-01-05 09:00'), analytics_report_period_label(analytics_report_range('2025-12-29', 'Europe/Berlin')), analytics_report_period_label(analytics_report_range('2025-03-24', 'Europe/Berlin')),
    analytics_report_period_label(analytics_report_range('2025-03-31', 'Europe/Berlin')), $ny['week']],
    [['2026-W01', '2025-12-29', '2026-01-04'], '29. Dezember 2025 – 4. Januar 2026', '24.–30. März 2025', '31. März – 6. April 2025', '2026-W50'], 'Jahreswechsel, Monatswechsel und andere Zeitzone');

$T->eq([analytics_report_clean_address(' Name@Example.COM '), analytics_report_clean_address("a@example.com\r\nBcc: x@example.org"), analytics_report_clean_address('a b@example.com'),
    analytics_report_clean_address('a@localhost'), analytics_report_clean_address('-f@example.com'), analytics_report_clean_address('a@example.com;rm'), analytics_report_parse_recipients("a@example.com, B@example.com;\nkaputt, a@example.com")],
    ['name@example.com', '', '', '', '', '', [['a@example.com', 'b@example.com'], ['kaputt']]], 'Adressen: Streng geprüft, keine Zeilenumbrüche, doppelte fallen weg');
$T->eq([analytics_report_recipients(), analytics_report_from(), analytics_report_enabled()], [['inhaber@example.com', 'team@example.org'], 'quietcount@example.com', true], 'Empfänger und Absender aus config.php');

$label = analytics_report_label("www.evil.com/login\u{202E}x\x07" . str_repeat('a', 80));
$T->ok(strpos($label, "www.\u{200B}evil.\u{200B}com") === 0 && strpos($label, "\u{202E}") === false && strpos($label, "\x07") === false
    && preg_match('/…$/u', $label) && preg_match_all('/./us', str_replace("\u{200B}", '', $label)) === 60, 'Einträge in der Mail: Keine Links, keine Steuerzeichen, gekürzt');

// Zahlen wie im Dashboard: Woche 24.–30. März 2025 (mit Zeitumstellung) und die Woche davor.
$rep = analytics_report_data(analytics_report_range('2025-03-24', 'Europe/Berlin'));
$dash = qc_stats('2025-03-24', '2025-03-30');
$dashPrev = qc_stats('2025-03-17', '2025-03-23');
$T->eq([$rep['kpis'], $rep['previous'], array_column($rep['days'], 'visitors'), array_column($rep['pages'], 'value', 'label'), array_column($rep['referrers'], 'value', 'label'), array_column($rep['goals'], 'conversions'), $rep['dashboard_url']],
    [array_intersect_key($dash['kpis'], array_flip(['visitors', 'sessions', 'pageviews'])), array_intersect_key($dashPrev['kpis'], array_flip(['visitors', 'sessions', 'pageviews'])),
     array_column($dash['series'], 'visitors'), array_slice(qc_top($dash, 'pages'), 0, 5, true), array_slice(qc_top($dash, 'referrers'), 0, 5, true), array_column($dash['goals'], 'conversions'), 'https://example.com/analytics/dashboard'],
    'Bericht rechnet wie das Dashboard: Kennzahlen, Vorwoche, Tage, Top-Seiten, Herkunft, Ziele');
$T->ok($rep['kpis']['visitors'] > 0 && count($rep['days']) === 7 && !$rep['test'], 'Bericht hat Zahlen und sieben Tage');

$evil = $rep;
$evil['pages'] = [['label' => '<script>alert(1)</script>', 'value' => 3], ['label' => '"><a href="https://evil.example">x</a>', 'value' => 2]];
$evil['referrers'] = [['label' => 'evil.example/login', 'value' => 1]];
$evil['goals'] = [['name' => 'Ziel <b>fett</b>', 'conversions' => 1, 'rate' => 1.5, 'previous' => null]];
$html = analytics_report_html($evil);
$text = analytics_report_text($evil);
$T->ok(strpos($html, '<script') === false && strpos($html, '&lt;script&gt;') !== false && substr_count($html, '<a ') === 1 && strpos($html, 'href="https://example.com/analytics/dashboard"') !== false
    && strpos($html, 'evil.example">') === false && strpos($text, "evil.\u{200B}example") !== false, 'Mail: Eingeschleustes bleibt Text, einziger Link ist „Dashboard öffnen“');
$noPrev = $rep;
$noPrev['previous'] = null;
$T->eq([analytics_report_subject($rep), analytics_report_subject($noPrev), analytics_report_subject(['test' => true] + $rep)],
    ['example.com: Dein Wochenbericht', 'example.com: Dein Wochenbericht', 'Testmail – example.com: Dein Wochenbericht'],
    'Betreff „Domain: Dein Wochenbericht“, die Testmail mit „Testmail –“ davor');
$T->eq([analytics_report_delta(112, 100), analytics_report_delta(97, 100), analytics_report_delta(5, 0), analytics_report_delta_text(-3), analytics_report_delta_text(0), analytics_report_num(1284)],
    [12, -3, null, '−3 %', '±0 %', '1.284'], 'Veränderung und Zahlen im deutschen Format');
$msg = analytics_report_message($rep);
$T->ok(strpos($msg['headers'], 'From: QuietCount <quietcount@example.com>') === 0 && strpos($msg['headers'], 'Auto-Submitted: auto-generated') !== false
    && implode('', array_map(function ($w) { return base64_decode(substr($w, 10, -2)); }, explode(' ', $msg['subject']))) === analytics_report_subject($rep) && strpos($msg['body'], 'text/plain; charset=UTF-8') !== false && strpos($msg['body'], 'text/html; charset=UTF-8') !== false
    && max(array_map('strlen', explode(' ', $msg['subject']))) <= 75, 'Mail: Absender, Text- und HTML-Teil, Betreff in UTF-8 kodiert');
// Logo im Kopf: Hängt als Bild in der Mail (cid), das HTML verweist genau darauf; ohne Logo gibt es kein <img>.
$logoCid = preg_match('/^Content-ID: <([^>]+)>\r$/m', $msg['body'], $lm) ? $lm[1] : '';
$logoB64 = preg_match('/Content-ID: <[^>]+>\r\nContent-Disposition: inline; filename="quietcount.png"\r\n\r\n([A-Za-z0-9+\/=\r\n]+?)--qcr-/', $msg['body'], $bm) ? $bm[1] : '';
$htmlQp = preg_match('/Content-Type: text\/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n(.*?)\r\n--qcr-/s', $msg['body'], $hm) ? quoted_printable_decode($hm[1]) : '';
$T->ok($logoCid !== '' && strpos($msg['body'], 'Content-Type: multipart/related; type="text/html"') !== false && strpos($htmlQp, 'src="cid:' . $logoCid . '"') !== false
    && base64_decode(str_replace("\r\n", '', $logoB64)) === file_get_contents(dirname(__DIR__) . '/analytics/assets/mail-logo.png') && analytics_report_logo() !== ''
    && strpos(analytics_report_html($rep), '<img') === false, 'Mail: Logo als eingebettetes Bild im Kopf, ohne Logo kein Bild');
// Kopf: Marke und rechts die Woche (oder „Testmail“), darunter Zeitraum und Website je in eigener Zeile.
// Umbrechen darf er nur an sinnvollen Stellen, die Domain üblicher Länge gar nicht.
$headWeek = analytics_report_html(['range' => analytics_report_range('2026-12-07', 'Europe/Berlin')] + $rep);
$headYear = analytics_report_html(['range' => analytics_report_range('2026-12-28', 'Europe/Berlin'), 'site' => 'eine-ziemlich-lange-domain-fuer-diesen-test.example.com'] + $rep);
$headTest = analytics_report_html(['test' => true] + $rep);
$siteLine = function ($site) { return 'Wochenbericht für <span style="white-space:nowrap;">' . htmlspecialchars(analytics_report_label($site, 80)) . '</span></td>'; };
$T->eq([strpos($headWeek, '>7.–13. Dezember&nbsp;2026</td>') !== false, strpos($headWeek, '>KW&nbsp;50</td>') !== false, strpos($headWeek, $siteLine('example.com')) !== false,
        strpos($headYear, '>28.&nbsp;Dezember&nbsp;2026&nbsp;– 3.&nbsp;Januar&nbsp;2027</td>') !== false, strpos($headYear, '>KW&nbsp;53</td>') !== false, strpos($headYear, 'white-space:nowrap;">eine-') === false,
        strpos($headTest, '>Testmail</td>') !== false, strpos($headTest, $siteLine('example.com')) !== false, strpos($headTest, '>KW&nbsp;') === false],
    [true, true, true, true, true, true, true, true, true], 'Mail: Kopf mit Zeitraum, Woche und Website, Umbruch nur an sinnvollen Stellen');

// Versand mit umgeleitetem Mailer: Jede Woche einmal, je Empfänger eine Mail, zweiter Versuch nach Fehler.
$mails = [];
$mailOk = true;
$GLOBALS['analytics_report_mailer'] = function ($to, $subject, $body, $headers, $from) use (&$mails, &$mailOk) { $mails[] = [$to, $from]; return $mailOk; };
@unlink(analytics_report_state_file());
$t0 = $berlin('2025-03-31 09:00');
$first = analytics_report_maybe_send($t0);
$again = analytics_report_maybe_send($t0 + 600);
$state = analytics_report_state();
$T->eq([$first, $again, $mails, $state['status'] ?? null, $state['week'] ?? null, $state['last_sent_to'] ?? null],
    [true, false, [['inhaber@example.com', 'quietcount@example.com'], ['team@example.org', 'quietcount@example.com']], 'sent', '2025-W13', 2], 'Fälliger Bericht geht einmal an jeden Empfänger, kein zweites Mal');
$mails = [];
$T->eq([analytics_report_due($berlin('2025-04-07 07:59')), analytics_report_due($berlin('2025-04-07 08:00'))['week'] ?? null, analytics_report_status($berlin('2025-04-07 07:59'))['next']],
    [null, '2025-W14', $berlin('2025-04-07 08:00')], 'Nächster Bericht erst am folgenden Montag ab 8 Uhr');
$mailOk = false;
$t1 = $berlin('2025-04-07 08:05');
$fail1 = analytics_report_maybe_send($t1);
$soon = analytics_report_due($t1 + 1800);
$fail2 = analytics_report_maybe_send($t1 + 3600);
$later = analytics_report_due($t1 + 86400);
$st = analytics_report_status($t1 + 3600);
$T->eq([$fail1, $soon, $fail2, $later, count($mails), analytics_report_state()['status'] ?? null, $st['error'], $st['failed'], analytics_report_due($berlin('2025-04-14 08:00'))['week'] ?? null],
    [false, null, false, null, 4, 'failed', 'Der Server hat die Mail nicht angenommen.', true, '2025-W15'], 'Fehler: Zweiter Versuch nach einer Stunde, danach Pause bis zur nächsten Woche');
$mailOk = true;
$mails = [];
$lock = fopen(rtrim((string)analytics_config('DATA_DIR'), '/\\') . '/report.lock', 'c');
flock($lock, LOCK_EX);
$locked = analytics_report_maybe_send($berlin('2025-04-14 08:00'));
flock($lock, LOCK_UN);
fclose($lock);
$T->eq([$locked, $mails], [false, []], 'Läuft schon ein Versand, sendet ein zweiter Aufruf nichts');
// Lässt sich der Merker nicht speichern (Speicherplatz voll, Ordner schreibgeschützt), geht nichts raus: Sonst
// käme der Bericht bei jedem Aufruf erneut. Hier liegt an der Stelle der Merker-Datei ein Ordner.
$stateFile = analytics_report_state_file();
@unlink($stateFile);
mkdir($stateFile);
touch($stateFile . '/belegt');
$blocked = [analytics_report_maybe_send($berlin('2025-04-14 08:00')), analytics_report_maybe_send($berlin('2025-04-14 08:01')), analytics_report_maybe_send($berlin('2025-04-14 09:30'))];
$blockedTest = analytics_report_send_test(['inhaber@example.com'], $berlin('2025-04-14 10:00'));
$blockedMails = $mails;
unlink($stateFile . '/belegt');
rmdir($stateFile);
$leftovers = glob($stateFile . '.*.tmp') ?: [];
$afterwards = analytics_report_maybe_send($berlin('2025-04-14 10:05'));
$T->eq([$blocked, $blockedTest['sent'], $blockedTest['error'] !== '', $blockedMails, $leftovers, $afterwards, count($mails), analytics_report_state()['status'] ?? null],
    [[false, false, false], 0, true, [], [], true, 2, 'sent'], 'Ohne speicherbaren Merker wird nichts verschickt, danach genau einmal');
$mails = [];
@unlink(analytics_report_state_file());
analytics_report_mark_started($berlin('2025-04-16 10:00'));
$T->eq([analytics_report_due($berlin('2025-04-16 10:05')), analytics_report_due($berlin('2025-04-21 08:00'))['week'] ?? null], [null, '2025-W16'],
    'Beim Einschalten keine Mail für die laufende Woche, der erste Bericht kommt am nächsten Montag');
$mails = [];
$test1 = analytics_report_send_test(['inhaber@example.com'], $berlin('2025-04-16 10:00'), ['from' => 'neu@example.com', 'dashboard_url' => 'https://example.com/neu']);
$test2 = analytics_report_send_test(['inhaber@example.com'], $berlin('2025-04-16 10:00') + 30);
$T->eq([$test1['sent'], $test2['sent'], $test2['error'] !== '', $mails], [1, 0, true, [['inhaber@example.com', 'neu@example.com']]], 'Testmail mit den gerade eingegebenen Werten, höchstens eine pro Minute');
unset($GLOBALS['analytics_report_mailer']);
@unlink(analytics_report_state_file());
// Direkter Weg zum Mailprogramm des Servers: gleiche Bytes wie mail() von PHP, Ergebnis nach Exit-Code.
$pipeFile = $root . '/pipe-test.eml';
file_put_contents($root . '/tools/pipe-sendmail.php', '<?php file_put_contents($argv[1], "X-Args: " . implode(" ", array_slice($argv, 3)) . "\n" . stream_get_contents(STDIN)); exit((int)$argv[2]);');
$pipeCmd = function ($code) use ($root, $pipeFile) { return escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/pipe-sendmail.php') . ' ' . escapeshellarg($pipeFile) . ' ' . (int)$code; };
$pipeHeaders = "From: QuietCount <von@example.com>\r\nX-Test: 1";
$pipeOk = analytics_report_pipe('an@example.com', 'Betreff', "Zeile 1\r\nZeile 2", $pipeHeaders, 'von@example.com', $pipeCmd(0));
$pipeWith = (string)@file_get_contents($pipeFile);
$pipeLater = analytics_report_pipe('an@example.com', 'Betreff', 'Text', $pipeHeaders, '', $pipeCmd(75));
$pipeWithout = (string)@file_get_contents($pipeFile);
$pipeNo = analytics_report_pipe('an@example.com', 'Betreff', 'Text', $pipeHeaders, 'von@example.com', $pipeCmd(1));
$T->eq([$pipeOk, $pipeWith, $pipeLater, strtok($pipeWithout, "\n"), $pipeNo, analytics_report_pipe('an@example.com', 'Betreff', 'Text', '', '', '')],
    [true, "X-Args: -fvon@example.com\nTo: an@example.com\r\nSubject: Betreff\r\n" . $pipeHeaders . "\r\n\r\nZeile 1\r\nZeile 2\r\n", true, 'X-Args: ', false, null],
    'Mail geht direkt an das Mailprogramm des Servers: gleiche Bytes wie mail(), Absender als -f, abgelehnt heißt nicht verschickt');
@unlink($pipeFile);
$T->eq([analytics_report_cron_valid(analytics_report_cron_key()), analytics_report_cron_valid('falsch'), analytics_report_cron_valid(''), strlen(analytics_report_cron_key())], [true, false, false, 32], 'Cron-Adresse nur mit geheimem Schlüssel');

// ---------------------------------------------------------------------------
$T->section('Über HTTP (Server mit ' . basename(PHP_BINARY) . ')');
// ---------------------------------------------------------------------------

@unlink(analytics_report_state_file());
$server = QcServer::start($root);
$base = $server->base . '/analytics';
$q = 'from=2025-05-01&to=2025-06-30&tz=Europe/Berlin';
$anon = new QcHttp();
$user = new QcHttp();

$r = $anon->get("$base/api.php?$q");
$T->eq($r->code, 401, 'API ohne Anmeldung gesperrt');
$r = $user->post("$base/dashboard", ['password' => 'falsch']);
$T->eq($r->code, 200, 'falsches Passwort: Keine Anmeldung');
$r = $user->post("$base/dashboard", ['password' => $password]);
$T->eq($r->code, 302, 'Anmeldung mit richtigem Passwort');
$r = $user->get("$base/api.php?$q");
$api = json_decode($r->body, true);
$T->eq([$r->code, $api['kpis']['sessions'] ?? null, $api['demo'] ?? null], [200, 5, false], 'API liefert die bekannten Zahlen');
$T->eq(isset($api['previous']['kpis']) && isset($api['previous']['goals']), true, 'API liefert den Vorzeitraum mit Zielen');
$T->eq($api['first_run'] ?? null, false, 'mit gespeicherten Besuchen keine Erst-Anleitung');
$r = $user->get("$base/api.php?$q&f_country=Deutschland&f_unbekannt=1");
$T->eq(json_decode($r->body, true)['kpis']['sessions'] ?? null, 2, 'API mit Filter');
$r = $user->get("$base/api.php?from=2025-05-31&to=2025-05-31&tz=Europe/Berlin");
$T->eq([$r->code, json_decode($r->body, true)['series_granularity'] ?? null], [200, 'hour'], 'API für einen einzelnen Tag (nach Stunden)');

$T->eq($anon->get("$base/api.php?$q&share=$shareToken")->code, 200, 'Teilen-Link öffnet die Zahlen');
$T->eq($anon->get("$base/api.php?$q&share={$shareToken}0")->code, 401, 'falscher Teilen-Link gesperrt');
$T->eq($anon->get("$base/export.php?$q&share=$shareToken")->code, 401, 'Teilen-Link: Kein Export');
$T->eq($anon->post("$base/backup.php?share=$shareToken", [])->code, 401, 'Teilen-Link: Kein Backup');
$r = $anon->get("$base/integration?share=$shareToken");
$T->ok($r->code === 302 || $r->code === 401 || ($r->code === 200 && strpos($r->body, 'name="password"') !== false), 'Teilen-Link: Keine Einstellungen', "HTTP {$r->code}");
$r = $anon->get("$base/dashboard?share=$shareToken");
$T->ok($r->code === 200 && strpos($r->body, '"readOnly":true') !== false && strpos($r->body, 'id="exportCsv"') === false && strpos($r->body, 'href="integration"') === false, 'Teilen-Link: Dashboard nur zum Lesen');
$T->ok(stripos($r->head, 'X-Frame-Options') === false && stripos($r->head, 'X-Robots-Tag: noindex') !== false, 'Teilen-Link: Ansicht lässt sich einbetten, bleibt aber aus Suchmaschinen heraus');
$T->ok(stripos($anon->get("$base/dashboard")->head, 'X-Frame-Options: SAMEORIGIN') !== false, 'Anmeldeseite lässt sich nicht in fremde Seiten einbetten');

$all = $user->get("$base/export.php?$q");
$de = $user->get("$base/export.php?$q&f_country=Deutschland");
$rowsAll = count(array_filter(explode("\n", trim($all->body))));
$rowsDe = count(array_filter(explode("\n", trim($de->body))));
$T->eq($rowsAll - 1, $seed->countBetween('2025-05-01', '2025-06-30'), 'CSV-Export enthält alle Ereignisse');
$T->ok($rowsDe > 1 && $rowsDe < $rowsAll, 'CSV-Export übernimmt die Filter', "$rowsDe von $rowsAll Zeilen");

// Export ohne technische Signale: Keine Herzschläge und Messwerte, Ladezeit in der Zeile des Seitenaufrufs.
$techFile = $app . '/data/events-2024-03.ndjson';
$tech = [
    QcSeed::event('pageview', '2024-03-05 10:00:00', 'tech-1', 'tv-1', '/start'),
    QcSeed::event('perf', '2024-03-05 10:00:02', 'tech-1', 'tv-1', '/start', ['metrics' => ['load_time' => 812]]),
    QcSeed::event('heartbeat', '2024-03-05 10:00:30', 'tech-1', 'tv-1', '/start', ['metrics' => ['duration' => 30]]),
    QcSeed::event('pageleave', '2024-03-05 10:00:45', 'tech-1', 'tv-1', '/start', ['metrics' => ['duration' => 45, 'scroll_depth' => 80]]),
    QcSeed::event('pageview', '2024-03-05 10:00:46', 'tech-1', 'tv-1', '/preise'),
    QcSeed::event('click', '2024-03-05 10:01:10', 'tech-1', 'tv-1', '/preise', ['event' => ['name' => 'outbound']]),
    QcSeed::event('pageview', '2024-03-05 10:09:00', 'tech-1', 'tv-1', '/kontakt'),
    QcSeed::event('perf', '2024-03-05 10:09:01', 'tech-1', 'tv-1', '/kontakt', ['metrics' => ['load_time' => 640]]),
];
file_put_contents($techFile, implode("\n", array_map('json_encode', $tech)) . "\n");
$csv = array_map(function ($l) { return str_getcsv($l, ';', '"', '\\'); }, array_filter(explode("\n", trim($user->get("$base/export.php?from=2024-03-05&to=2024-03-05&tz=Europe/Berlin")->body))));
$T->eq(array_map(function ($r) { return [$r[1], $r[2], $r[19]]; }, array_slice($csv, 1)), [
    ['pageview', '/start', '812'],
    ['pageleave', '/start', ''],
    ['pageview', '/preise', ''],
    ['click', '/preise', ''],
    ['pageview', '/kontakt', '640'],
], 'CSV-Export ohne Herzschläge und Messwerte, Ladezeit beim Seitenaufruf');
unlink($techFile);
clearstatcache();

$T->eq($anon->get("$base/data/events-2025-05.ndjson")->code, 403, 'Datenordner von außen gesperrt');
$T->eq($anon->get("$base/data/zugriffstest.txt")->code, 403, 'Zugriffstest: Testdatei von außen gesperrt');
$page = $user->get("$base/integration")->body;
$T->ok(strpos($page, 'id="accessWarning"') !== false && strpos($page, '"data\/zugriffstest.txt"') !== false && strpos($user->get("$base/dashboard")->body, 'id="accessWarning"') !== false
    && strpos($anon->get("$base/dashboard?share=$shareToken")->body, 'accessWarning') === false, 'Zugriffstest: Warnhinweis in Dashboard und Integration vorbereitet, nicht im Teilen-Link');

$T->eq([$anon->postJson("$base/collect.php", QcSeed::payload('/dnt-kopf', 'DNT'), ['DNT: 1'])->code, $anon->postJson("$base/collect.php", QcSeed::payload('/gpc-kopf', 'GPC'), ['Sec-GPC: 1'])->code,
    strpos((string)@file_get_contents(analytics_events_file_for_ts(time())), '-kopf') === false], [204, 204, true], 'Do-Not-Track und Global Privacy Control: Aufruf wird nicht gespeichert');

$pv = QcSeed::payload('/http-test', 'HTTP-Test');
$r = $anon->postJson("$base/collect.php", $pv);
$T->eq($r->code, 204, 'Tracker-Endpunkt nimmt Aufrufe an');
// Wochenbericht ohne Cronjob: Der erste gespeicherte Aufruf nach dem Termin verschickt ihn (Test-Server: Mails als Datei).
clearstatcache();
$serverMails = array_map('file_get_contents', glob($root . '/mails/*.eml') ?: []);
$repState = analytics_report_state();
$T->eq([count($serverMails), $repState['status'] ?? null, $repState['week'] ?? null, count(array_filter($serverMails, function ($m) { return preg_match('/^To: (inhaber@example\.com|team@example\.org)\r?$/m', $m) === 1; })),
    count(array_filter($serverMails, function ($m) { return strpos($m, 'X-Args: -fquietcount@example.com') === 0 && strpos($m, 'Auto-Submitted: auto-generated') !== false; }))],
    [2, 'sent', analytics_report_current()['week'], 2, 2], 'Wochenbericht: Der erste Tracker-Aufruf nach dem Termin verschickt ihn, an jeden Empfänger einzeln');
$anon->postJson("$base/collect.php", QcSeed::payload('/http-test-2', 'HTTP-Test'));
clearstatcache();
$cronBad = $anon->get("$base/api.php?report=1&key=falsch");
$cronOk = $anon->get("$base/api.php?report=1&key=" . analytics_report_cron_key());
$T->eq([count(glob($root . '/mails/*.eml') ?: []), $cronBad->code, $cronOk->code, json_decode($cronOk->body, true)], [2, 401, 200, ['due' => false, 'sent' => false]],
    'Wochenbericht: Weitere Aufrufe senden nichts, Cron-Adresse nur mit Schlüssel und ohne doppelten Versand');
$T->ok(strpos((string)@file_get_contents(analytics_events_file_for_ts(time())), '/http-test') !== false, 'Aufruf landet in der Monatsdatei');
$httpLine = '';
foreach (explode("\n", (string)@file_get_contents(analytics_events_file_for_ts(time()))) as $l) if (strpos($l, '/http-test') !== false) $httpLine = $l;
$T->ok($httpLine !== '' && strpos($httpLine, '""') === false && strpos($httpLine, 'null') === false && strpos($httpLine, '"ts":"') !== false, 'neue Events werden ohne leere Felder gespeichert', $httpLine);
$stored = array_values(array_filter(array_map('json_decode', file(analytics_events_file_for_ts(time()))), function ($e) { return $e && ($e->path ?? '') === '/http-test'; }));
$T->eq([count($stored), isset($stored[0]->ip_hash), isset($stored[0]->ua_hash), !empty($stored[0]->visitor_hash)], [1, false, false, true], 'keine dauerhaften Prüfsummen von IP und Browser gespeichert');
$T->eq($anon->postJson("$base/collect.php", 'kein json')->code >= 400, true, 'ungültige Daten werden abgelehnt');
$T->eq([analytics_site_allowed('example.com', []), analytics_site_allowed('example.com', ['www.example.com']), analytics_site_allowed('WWW.Example.com', ['example.com']),
    analytics_site_allowed('shop.example.com', ['example.com']), analytics_site_allowed('andere.de', ['example.com', 'website'])],
    [true, true, true, false, false], 'Site-ID: Leere Liste erlaubt alle, „www.“ und Schreibweise egal, fremde Kennung abgelehnt');

// Bot-Filter: Für diese Prüfungen werden Bots ignoriert (Standard), sonst sind sie im Test erlaubt.
$configBefore = file_get_contents($app . '/config.php');
qc_set_consts($app . '/config.php', ['IGNORE_BOTS' => true]);
$monitor = new QcHttp('Mozilla/5.0 (compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)');
$anon->postJson("$base/collect.php", QcSeed::payload('/bot-mensch', 'Mensch'));
$anon->postJson("$base/collect.php", QcSeed::payload('/bot-automat', 'Automat') + ['automated' => true]);
$monitor->postJson("$base/collect.php", QcSeed::payload('/bot-monitor', 'Monitor'));
$stored = (string)@file_get_contents(analytics_events_file_for_ts(time()));
$T->eq([strpos($stored, '/bot-mensch') !== false, strpos($stored, '/bot-automat') !== false, strpos($stored, '/bot-monitor') !== false], [true, false, false], 'Bots: Mensch gezählt, ferngesteuerter Browser und Uptime-Monitor nicht');
file_put_contents($app . '/config.php', $configBefore);

$r = $user->post("$base/integration", ['action' => 'goal_add', 'csrf' => 'falsch', 'goal_name' => 'Böse', 'goal_type' => 'page', 'goal_value' => '/x']);
clearstatcache();
$T->eq(file_get_contents($app . '/config.php'), $configBefore, 'Ziel ohne gültige Sicherheitsprüfung wird nicht gespeichert');
$page = $user->get("$base/integration");
preg_match('/name="csrf" value="([a-f0-9]+)"/', $page->body, $m);
$r = $user->post("$base/integration", ['action' => 'goal_add', 'csrf' => $m[1] ?? '', 'goal_name' => "Test \"'</script>", 'goal_type' => 'page', 'goal_value' => "/x'); echo 1; //"]);
clearstatcache();
$lint = [];
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($app . '/config.php') . ' 2>&1', $lint, $lintCode);
$T->ok($lintCode === 0 && file_get_contents($app . '/config.php') !== $configBefore, 'Ziel mit Sonderzeichen gespeichert, config.php bleibt gültig', implode(' ', $lint));
$page = $user->get("$base/integration");
$T->ok(strpos($page->body, "</script>\"") === false && strpos($page->body, 'Test &quot;') !== false, 'Ziel-Name wird geschützt angezeigt');
file_put_contents($app . '/config.php', $configBefore);

// Länder ausblenden: Aus dem Dashboard (ajax) und über die Integrationsseite, wirkt sofort und rückwirkend.
$dash = $user->get("$base/dashboard")->body;
preg_match('/"csrf":"([a-f0-9]+)"/', $dash, $m);
$dashCsrf = $m[1] ?? '';
$T->ok($dashCsrf !== '' && strpos($anon->get("$base/dashboard?share=$shareToken")->body, '"csrf":""') !== false, 'Dashboard kennt die Sicherheitsprüfung zum Ausblenden, der Teilen-Link nicht');
$r = $user->post("$base/integration", ['action' => 'exclude_add', 'country' => 'NL', 'csrf' => 'falsch', 'ajax' => '1']);
clearstatcache();
$T->eq([$r->code, json_decode($r->body, true)['ok'] ?? null, file_get_contents($app . '/config.php') === $configBefore], [400, false, true], 'Ausblenden ohne gültige Sicherheitsprüfung: Nichts gespeichert');
$r = $anon->post("$base/integration", ['action' => 'exclude_add', 'country' => 'NL', 'csrf' => $dashCsrf, 'ajax' => '1']);
clearstatcache();
$T->eq(file_get_contents($app . '/config.php') === $configBefore, true, 'Ausblenden ohne Anmeldung: Nichts gespeichert');
$r = $user->post("$base/integration", ['action' => 'exclude_add', 'country' => 'nl', 'csrf' => $dashCsrf, 'ajax' => '1']);
clearstatcache();
$out = json_decode($r->body, true);
$lint = [];
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($app . '/config.php') . ' 2>&1', $lint, $lintCode);
$T->eq([$r->code, $out['ok'] ?? null, $out['excluded_countries'] ?? null, $lintCode, strpos((string)file_get_contents($app . '/config.php'), "const EXCLUDED_COUNTRIES = array (\n  0 => 'NL',\n);") !== false],
    [200, true, [['code' => 'NL', 'name' => 'Niederlande']], 0, true], 'Land aus dem Dashboard ausblenden: gespeichert, config.php gültig');
$api = json_decode($user->get("$base/api.php?$q")->body, true);
$T->eq([$api['kpis']['sessions'] ?? null, array_key_exists('Niederlande', qc_top($api, 'countries')), $api['excluded_countries'] ?? null, isset($api['previous'])],
    [4, false, [['code' => 'NL', 'name' => 'Niederlande']], true], 'ausgeblendetes Land zählt nicht mehr mit, sofort und rückwirkend');
$T->eq(json_decode($anon->get("$base/api.php?$q&share=$shareToken")->body, true)['kpis']['sessions'] ?? null, 4, 'Teilen-Link rechnet ebenfalls ohne');
$csvRows = count(array_filter(explode("\n", trim($user->get("$base/export.php?$q")->body))));
$T->eq($csvRows - 1, $seed->countBetween('2025-05-01', '2025-06-30') - 2, 'CSV-Export ohne ausgeblendetes Land');
$stored = '';
foreach (glob($app . '/data/events-2025-06.ndjson') ?: [] as $df) $stored .= file_get_contents($df);
$T->ok(strpos($stored, 'Netherlands') !== false || strpos($stored, '"NL"') !== false, 'Besuche aus dem ausgeblendeten Land bleiben gespeichert');
$page = $user->get("$base/integration")->body;
$T->ok(strpos($page, 'id="ausschluesse"') !== false && strpos($page, 'value="exclude_remove"') !== false && strpos($page, '<option value="DE">Deutschland (') !== false && strpos($page, '<option value="NL"') === false, 'Integration: Land als Chip, Auswahl mit Ländern aus den Daten, ohne das ausgeblendete');
$r = $user->post("$base/integration", ['action' => 'exclude_add', 'country' => 'ZZ', 'csrf' => $dashCsrf, 'ajax' => '1']);
$T->eq($r->code, 400, 'unbekannter Ländercode wird abgelehnt');
$r = $user->post("$base/integration", ['action' => 'exclude_remove', 'country' => 'NL', 'csrf' => $dashCsrf]);
clearstatcache();
$api = json_decode($user->get("$base/api.php?$q")->body, true);
$T->eq([$r->code, $api['kpis']['sessions'] ?? null, $api['excluded_countries'] ?? null], [302, 5, []], 'Land wieder mitzählen: Alles wieder da');
file_put_contents($app . '/config.php', $configBefore);
clearstatcache();

// Einstellungen speichern: Tracking-Code, eigener Datenordner, Zahl der Config-Backups.
// Der Tracking-Code hat Umbruchstellen (<wbr>) nach jedem Schrägstrich; beim Kopieren fallen sie weg.
$page = str_replace('<wbr>', '', $user->get("$base/integration")->body);
$T->ok(strpos($page, 'src=&quot;' . $server->base . '/analytics/tracker.js?v=') !== false && strpos($page, 'data-respect-dnt=') === false, 'Tracking-Code: Volle Adresse, wenn QuietCount nicht auf der Projekt-Domain läuft');
$customData = $root . '/eigene-daten';
@mkdir($customData, 0755, true);
foreach (glob($app . '/data/*') ?: [] as $df) if (is_file($df)) copy($df, $customData . '/' . basename($df));
qc_set_consts($app . '/config.php', ['RESPECT_DO_NOT_TRACK' => false]);
file_put_contents($app . '/config.php', str_replace("const DATA_DIR = __DIR__ . '/data';", 'const DATA_DIR = ' . var_export($customData, true) . ';', file_get_contents($app . '/config.php'), $dirSet));
for ($i = 0; $i < 12; $i++) file_put_contents($app . '/backup/config-backup-2020-01-' . sprintf('%02d', $i + 1) . '-000000.php', "<?php\n");
$page = $user->get("$base/integration");
preg_match('/name="csrf" value="([a-f0-9]+)"/', $page->body, $m);
$T->ok(strpos($page->body, 'data-respect-dnt=&quot;0&quot;') !== false, 'Tracking-Code: data-respect-dnt="0", wenn Do-Not-Track abgeschaltet ist');
$T->ok(strpos($page->body, 'name="ignore_silent" checked') !== false, 'Integration: „Besuche ohne Lebenszeichen nicht zählen“ ist ab Werk an');
$T->ok(strpos($page->body, 'name="site_search" checked') !== false, 'Integration: „Suchbegriffe erfassen“ ist ab Werk an');
$dashSearch = $user->get("$base/dashboard")->body;
$T->ok(strpos($dashSearch, 'id="searchTable"') !== false && strpos($dashSearch, '<div class="grid grid-2">') !== false, 'Dashboard: Mit eingeschalteter Suche stehen 404- und Suchkarte nebeneinander');
$T->eq(array_map(function ($id) use ($dashSearch) { return strpos($dashSearch, 'id="' . $id . '" class="card-action"') !== false; }, ['countryMore', 'cityMore', 'browserMore', 'osMore', 'languageMore', 'pageMore', 'entryMore', 'exitMore', 'notFoundMore', 'searchMore', 'referrerMore', 'utmSourceMore', 'utmMediumMore', 'utmCampaignMore', 'eventMore', 'errorMore', 'outboundMore', 'downloadMore', 'contactMore']), array_fill(0, 19, true), 'Dashboard: Alle Listen von Ländern bis „E-Mail & Telefon“ haben „Mehr anzeigen“');
$T->ok(strpos($page->body, '<details class="settings-advanced">') !== false && strpos($page->body, 'name="track_query"') > strpos($page->body, 'class="settings-advanced"'), 'Integration: Anker, Query-Strings und Subdomains liegen zugeklappt unter „Erweitert“');
$r = $user->post("$base/integration", ['action' => 'save_config', 'csrf' => $m[1] ?? '', 'project_domain' => 'example.com', 'timezone' => 'Europe/Berlin', 'default_days' => '30', 'retention' => '0']);
clearstatcache();
$saved = (string)file_get_contents($app . '/config.php');
$T->ok(strpos($saved, 'const IGNORE_SILENT_VISITS = false;') !== false, 'Einstellungen speichern: Häkchen „Besuche ohne Lebenszeichen nicht zählen“ abwählbar');
$T->ok(strpos($saved, 'const SITE_SEARCH = false;') !== false, 'Einstellungen speichern: Häkchen „Suchbegriffe erfassen“ abwählbar');
$dashNoSearch = $user->get("$base/dashboard")->body;
$T->eq([strpos($dashNoSearch, 'id="searchTable"') !== false, strpos($dashNoSearch, 'id="notFoundTable"') !== false, strpos($dashNoSearch, '<div class="grid">') !== false], [false, true, true], 'Dashboard: Ist die Suche aus, fehlt die Suchkarte und die 404-Karte nutzt die volle Breite');
$T->eq([$dirSet, strpos($saved, 'const DATA_DIR = ' . var_export($customData, true) . ';') !== false, strpos($saved, "const BACKUP_DIR = __DIR__ . '/backup';") !== false, strpos($saved, 'const RESPECT_DO_NOT_TRACK = false;') !== false, strpos($saved, 'const DASHBOARD_DEFAULT_DAYS = 30;') !== false],
    [1, true, true, true, true], 'Einstellungen speichern: Eigener Datenordner und von Hand gesetzte Werte bleiben erhalten');
$T->eq(count(glob($app . '/backup/config-backup-*.php') ?: []), 10, 'nur die zehn neuesten Config-Backups bleiben');
foreach (glob($app . '/backup/config-backup-*.php') ?: [] as $bf) unlink($bf);
file_put_contents($app . '/config.php', $configBefore);
qc_rmdir($customData);
clearstatcache();

// Suche: Der Tracker schickt die volle Adresse; gespeichert wird nur der Begriff, nicht die Parameter.
$anon->postJson("$base/collect.php", ['url' => 'https://example.com/?s=B%C3%BCcherschrank+K%C3%B6ln&fbclid=abc', 'path' => '/'] + QcSeed::payload('/', 'Suche'));
$searchLine = '';
foreach (explode("\n", (string)@file_get_contents(analytics_events_file_for_ts(time()))) as $l) if (strpos($l, '"title":"Suche"') !== false) $searchLine = $l;
$searchStored = json_decode($searchLine, true) ?: [];
$T->eq([$searchStored['search'] ?? null, $searchStored['url'] ?? null, strpos($searchLine, 'fbclid') === false], ['bücherschrank köln', 'https://example.com/', true], 'Suche: Nur der Begriff wird gespeichert, die Adresse ohne Parameter');
$todayQ = 'from=' . date('Y-m-d') . '&to=' . date('Y-m-d') . '&tz=Europe/Berlin';
$T->eq(qc_top(json_decode($user->get("$base/api.php?$todayQ")->body, true), 'searches')['bücherschrank köln'] ?? null, 1, 'Suche: Dashboard zeigt den Begriff');

// Notizen im Traffic-Verlauf: Nur angemeldet und mit Sicherheitsprüfung, nicht im Teilen-Link.
$notesFile = $app . '/data/notes.json';
$r = $user->post("$base/integration", ['action' => 'note_add', 'date' => '2025-05-10', 'text' => 'Böse', 'csrf' => 'falsch', 'ajax' => '1']);
$r2 = $anon->post("$base/integration", ['action' => 'note_add', 'date' => '2025-05-10', 'text' => 'Böse', 'csrf' => $dashCsrf, 'ajax' => '1']);
clearstatcache();
$T->eq([$r->code, file_exists($notesFile)], [400, false], 'Notiz ohne gültige Sicherheitsprüfung oder Anmeldung: Nichts gespeichert');
$r = $user->post("$base/integration", ['action' => 'note_add', 'date' => '2025-05-10', 'text' => "  Newsletter <b>verschickt</b>\n ", 'csrf' => $dashCsrf, 'ajax' => '1']);
$added = json_decode($r->body, true);
$bad = [
    json_decode($user->post("$base/integration", ['action' => 'note_add', 'date' => '2025-02-30', 'text' => 'x', 'csrf' => $dashCsrf, 'ajax' => '1'])->body, true)['ok'] ?? null,
    json_decode($user->post("$base/integration", ['action' => 'note_add', 'date' => '2025-05-11', 'text' => '   ', 'csrf' => $dashCsrf, 'ajax' => '1'])->body, true)['ok'] ?? null,
];
$T->eq([$r->code, $added['note']['date'] ?? null, $added['note']['text'] ?? null, $bad], [200, '2025-05-10', 'Newsletter <b>verschickt</b>', [false, false]], 'Notiz anlegen: Gespeichert; ungültiges Datum und leerer Text abgelehnt');
$api = json_decode($user->get("$base/api.php?$q")->body, true);
$shareApi = json_decode($anon->get("$base/api.php?$q&share=$shareToken")->body, true);
$outside = json_decode($user->get("$base/api.php?from=2025-06-01&to=2025-06-30&tz=Europe/Berlin")->body, true);
$T->eq([count($api['notes'] ?? []), $api['notes_editable'] ?? null, $shareApi['notes'] ?? null, $shareApi['notes_editable'] ?? null, $outside['notes'] ?? null], [1, true, [], false, []], 'Notizen: Im Zeitraum für Angemeldete, nicht im Teilen-Link, nicht außerhalb des Zeitraums');
$T->eq($anon->get("$base/data/notes.json")->code, 403, 'Notizen von außen gesperrt');
$r = $user->post("$base/integration", ['action' => 'note_delete', 'id' => $added['note']['id'] ?? '', 'csrf' => $dashCsrf, 'ajax' => '1']);
$again = $user->post("$base/integration", ['action' => 'note_delete', 'id' => $added['note']['id'] ?? '', 'csrf' => $dashCsrf, 'ajax' => '1']);
$T->eq([$r->code, $again->code, json_decode($user->get("$base/api.php?$q")->body, true)['notes'] ?? null], [200, 400, []], 'Notiz löschen');
@unlink($notesFile);

// Datenschutztext folgt den Einstellungen.
$privacyOf = function ($body) { preg_match_all('~data-plain="([^"]*)"~', $body, $m); return array_map(function ($t) { return html_entity_decode($t, ENT_QUOTES, 'UTF-8'); }, $m[1]); };
[$plain, $plainReturning] = $privacyOf($user->get("$base/integration")->body) + [null, null];
$T->eq([strpos($plain, 'nicht an Dritte übermittelt') !== false, strpos($plain, 'ipwho') === false, strpos($plain, 'localStorage) eine zufällige Kennung') === false, strpos($plainReturning, 'localStorage) eine zufällige Kennung') !== false, strpos($plain, '/?rum=disable') !== false],
    [true, true, true, true, true], 'Datenschutztext: Ohne Städte keine Weitergabe, Kennung im localStorage nur bei wiederkehrenden Besuchern');
$configBefore = file_get_contents($app . '/config.php');
qc_set_consts($app . '/config.php', ['ENABLE_GEO_LOOKUP' => true, 'DATA_RETENTION_MONTHS' => 25]);
$advPage = $user->get("$base/integration")->body;
$T->ok(strpos($advPage, '<details class="settings-advanced">') !== false, 'Integration: „Erweitert“ bleibt zu, solange dort alles auf Standard steht');
qc_set_consts($app . '/config.php', ['TRACK_QUERY_STRING' => true]);
$T->ok(strpos($user->get("$base/integration")->body, '<details class="settings-advanced" open>') !== false, 'Integration: „Erweitert“ ist aufgeklappt, wenn dort etwas vom Standard abweicht');
qc_set_consts($app . '/config.php', ['TRACK_QUERY_STRING' => false]);
[$plain] = $privacyOf($user->get("$base/integration")->body);
$T->eq([strpos($plain, 'an den Dienst ipwho.is übermittelt') !== false, strpos($plain, 'nach 25 Monaten automatisch gelöscht') !== false, strpos($plain, 'nicht an Dritte übermittelt') === false], [true, true, true], 'Datenschutztext: Städte-Dienst und Aufbewahrungsfrist aus den Einstellungen');
file_put_contents($app . '/config.php', $configBefore);

foreach (['dashboard', 'integration', 'hilfe', 'setup'] as $p) {
    $T->eq($user->get("$base/$p")->code, 200, "Seite $p");
}
$r = $user->get("$base/dashboard.php");
$T->ok($r->code === 200 && strpos($r->body, 'id="exportCsv"') !== false, 'dashboard.php lädt direkt (keine Umleitung), als Notausgang');

// Selbsttest vor dem Update: Erlaubt der Server „Options“ in der .htaccess?
$serverBefore = $_SERVER;
$_SERVER['HTTP_HOST'] = parse_url($server->base, PHP_URL_HOST) . ':' . parse_url($server->base, PHP_URL_PORT);
$_SERVER['SCRIPT_NAME'] = '/analytics/integration.php';
unset($_SERVER['HTTPS'], $_SERVER['SERVER_PORT'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
$allowed = analytics_htaccess_options_allowed();
touch($root . '/.qc-keine-options');
$forbidden = analytics_htaccess_options_allowed();
unlink($root . '/.qc-keine-options');
$_SERVER = $serverBefore;
$T->eq([$allowed, $forbidden, glob($app . '/qc-optionstest-*')], [true, false, []], 'Selbsttest erkennt, ob „Options“ erlaubt ist, und räumt den Prüfordner wieder weg');
$shipped = (string)file_get_contents($app . '/.htaccess');
$stripped = analytics_htaccess_without_options($shipped);
$T->ok(preg_match('/^Options -MultiViews$/m', $shipped) === 1 && preg_match('/^\s*Options\b/m', $stripped) === 0
    && strpos($stripped, 'RewriteRule ^(dashboard|integration|setup|hilfe)$ $1.php [L]') !== false, 'Ohne „Options“: Nur diese Zeile fällt weg, die übrigen Regeln bleiben');
$T->ok(preg_match('/^Options -MultiViews$/m', (string)file_get_contents($projectDir . '/analytics/.htaccess')) === 1, '.htaccess schaltet MultiViews ab (sonst 404 für Adressen ohne .php bei manchen Hostern)');

// Jede Karte und Kennzahl im Dashboard muss auf der Hilfe-Seite erklärt sein.
$dashHtml = $user->get("$base/dashboard")->body;
$helpText = html_entity_decode(strip_tags($user->get("$base/hilfe")->body), ENT_QUOTES, 'UTF-8');
preg_match_all('~class="(?:card-title|metric-label)">(?:<span[^>]*></span>)?([^<]+)<~', $dashHtml, $m);
// Geschützte Leerzeichen (z. B. „Ø&nbsp;Dauer“) zählen wie normale.
$names = array_unique(array_map(function ($t) { return trim(str_replace("\u{00A0}", ' ', html_entity_decode($t, ENT_QUOTES, 'UTF-8'))); }, $m[1]));
$missing = array_values(array_filter($names, function ($t) use ($helpText) { return strpos($helpText, $t) === false; }));
$T->eq([count($names) > 30, $missing], [true, []], 'Hilfe erklärt alle ' . count($names) . ' Karten und Kennzahlen des Dashboards');

// Kampagnen-Links und Ziel-Vorlagen auf der Integrationsseite, Verweis aus den leeren UTM-Karten.
$intPage = $user->get("$base/integration")->body;
$T->ok(strpos($intPage, 'id="kampagnen"') !== false && strpos($intPage, 'id="cmpUrl"') !== false
    && substr_count($intPage, 'data-source="') === 4 && substr_count($intPage, 'data-type="') === 4
    && strpos($intPage, 'data-domain="example.com"') !== false, 'Integration: Kampagnen-Links mit vier Vorlagen, Ziele mit vier Vorlagen');
$dashUser = $user->get("$base/dashboard")->body;
$dashShare = $anon->get("$base/dashboard?share=$shareToken")->body;
$T->ok(strpos($dashUser, '"campaignUrl":"integration#kampagnen"') !== false && strpos($dashUser, 'Kampagnen-Link erstellen') !== false
    && strpos($dashShare, '"readOnly":true') !== false, 'Dashboard: Leere UTM-Karten verweisen auf die Kampagnen-Links, im Teilen-Link ohne Verweis');

// Wochenbericht auf der Integrationsseite: Karte, ungültige Adresse, Testmail speichert vorher.
preg_match('/name="csrf" value="([a-f0-9]+)"/', $intPage, $m);
$repCsrf = $m[1] ?? '';
$T->ok(strpos($intPage, 'id="bericht"') !== false && strpos($intPage, 'value="inhaber@example.com, team@example.org"') !== false
    && strpos($intPage, 'api.php?report=1&amp;key=' . analytics_report_cron_key()) !== false && strpos($intPage, '<nav class="page-toc"') !== false && strpos($intPage, 'href="#teilen"') !== false,
    'Integration: Abschnitte mit Sprungmarken, Karte „Wochenbericht“ mit Empfängern und Cron-Adresse');
$cfgBefore = file_get_contents($app . '/config.php');
$r = $user->post("$base/integration", ['action' => 'report_save', 'csrf' => $repCsrf, 'report_enabled' => '1', 'report_recipients' => "chefin@example.com\nkaputt@", 'report_from' => '']);
clearstatcache();
$T->ok($r->code === 200 && strpos($r->body, 'Keine gültige Adresse: kaputt@.') !== false && file_get_contents($app . '/config.php') === $cfgBefore, 'Wochenbericht: Ungültige Adresse wird gemeldet, nichts gespeichert');
$mailsBefore = glob($root . '/mails/*.eml') ?: [];
$r = $user->post("$base/integration", ['action' => 'report_test', 'csrf' => $repCsrf, 'report_enabled' => '1', 'report_recipients' => 'chefin@example.com', 'report_from' => 'bericht@example.com']);
$after = $user->get("$base/integration")->body;
clearstatcache();
$newMails = array_values(array_diff(glob($root . '/mails/*.eml') ?: [], $mailsBefore));
$newMail = $newMails ? (string)file_get_contents($newMails[0]) : '';
$cfg = (string)file_get_contents($app . '/config.php');
$T->ok($r->code === 302 && strpos($after, 'Testmail gesendet an chefin@example.com.') !== false && count($newMails) === 1
    && strpos($newMail, 'From: QuietCount <bericht@example.com>') !== false && strpos($newMail, 'X-Args: -fbericht@example.com') === 0 && preg_match('/^To: chefin@example\.com\r?$/m', $newMail) === 1
    && strpos($cfg, "const REPORT_FROM = 'bericht@example.com';") !== false && strpos($cfg, "0 => 'chefin@example.com',") !== false && strpos($cfg, "const REPORT_DASHBOARD_URL = '" . $server->base . "/analytics/dashboard") !== false,
    'Wochenbericht: Testmail speichert vorher und geht mit dem neuen Absender an die neue Adresse');
// „Erweitert“ in der Karte ist beim Laden zu, auch mit gespeichertem Absender; auf ist es nur, wenn dort gerade eine Eingabe abgelehnt wurde.
$r = $user->post("$base/integration", ['action' => 'report_save', 'csrf' => $repCsrf, 'report_enabled' => '1', 'report_recipients' => 'chefin@example.com', 'report_from' => 'kein absender']);
$T->eq([strpos($intPage, '<details class="settings-advanced report-advanced">') !== false,
        strpos($after, 'name="report_from"') !== false && strpos($after, 'value="bericht@example.com"') !== false, strpos($after, '<details class="settings-advanced report-advanced">') !== false,
        $r->code, strpos($r->body, 'Bitte eine gültige Absender-Adresse eintragen') !== false, strpos($r->body, '<details class="settings-advanced report-advanced" open>') !== false],
    [true, true, true, 200, true, true], 'Wochenbericht: „Erweitert“ bleibt beim Laden zu, auch mit eigenem Absender, und klappt nur bei abgelehntem Absender auf');
file_put_contents($app . '/config.php', $cfgBefore);

// Blaue Hinweise statt Browser-Hinweis: auf allen Seiten mit Seitenleiste, auch im Teilen-Link.
$helpPage = $user->get("$base/hilfe")->body;
$tipPages = ['Dashboard' => $dashUser, 'Teilen-Link' => $dashShare, 'Integration' => $intPage, 'Hilfe' => $helpPage];
$withoutTips = array_keys(array_filter($tipPages, function ($html) { return strpos($html, "tip.className = 'qc-tip'") === false; }));
$T->eq([$withoutTips, strpos($dashUser, 'data-tip-action="Klicken zum Wechseln"') !== false, strpos($dashUser, 'title="Darstellung wechseln"')],
    [[], true, false], 'Hinweise: Blaues Badge auf Dashboard, Teilen-Link, Integration und Hilfe, Darstellung ohne Browser-Hinweis');

// Gefahrenzone: Eine leere Monatsdatei (frische Installation) zählt nicht als Monat mit Daten.
$sumDir = rtrim((string)analytics_config('DATA_DIR', $app . '/data'), '/\\');
$emptyMonth = $sumDir . '/events-2099-01.ndjson';
$before = analytics_stats_summary()['months'];
touch($emptyMonth);
clearstatcache();
$withEmpty = analytics_stats_summary()['months'];
unlink($emptyMonth);
clearstatcache();
$T->eq($withEmpty, $before, 'Gefahrenzone: Leere Monatsdatei zählt nicht als Monat mit Daten');

// ---------------------------------------------------------------------------
$T->section('Tracker im Browser');
// ---------------------------------------------------------------------------

$chrome = isset($opts['ohne-browser']) ? null : qc_find_chrome();
if (!$chrome) {
    $T->skip(isset($opts['ohne-browser']) ? 'mit --ohne-browser abgeschaltet' : 'kein Chrome/Chromium gefunden (QUIETCOUNT_TEST_CHROME setzen)');
} else {
    qc_tracker_pages($root . '/t');
    $runs = [
        'links' => '/t/links.html',
        'nf-titel' => '/t/nf-titel.html',
        'nf-attribut' => '/t/nf-attribut.html',
        'nf-aus' => '/t/nf-aus.html',
        'normal' => '/t/normal.html',
        'skip-anker' => '/t/skip-anker.html#box#qc-skip',
        'skip-anker2' => '/t/skip-anker2.html#qc-skip#box',
        'skip-und' => '/t/skip-und.html#box&qc-skip',
        'skip-app' => '/t/skip-app.html#box&qc-skip',
        'skip' => '/t/skip.html#qc-skip',
        'kein-skip' => '/t/kein-skip.html#qc-skipper',
        'dnt' => '/t/dnt.html',
        'dnt-aus' => '/t/dnt-aus.html',
        'gpc' => '/t/gpc.html',
        'formular' => '/t/formular.html',
        'rum-aus' => '/t/rum.html?rum=disable&x=1#box',
        'rum-an' => '/t/rum.html?x=1&rum=enable',
        'lesen' => '/t/lesen.html',
        'still' => '/t/still.html',
        'weg' => '/t/weg.html',
    ];
    $dom = [];
    foreach ($runs as $name => $path) $dom[$name] = qc_chrome_dom($chrome, $server->base . $path, $root . '/chrome-' . $name);
    usleep(300000);
    $ev = qc_tracked_events($app . '/data', '/t/');
    $byPage = function ($file) use (&$ev) {
        return array_values(array_filter($ev, function ($e) use ($file) { return strpos((string)$e['path'], '/t/' . $file) === 0; }));
    };
    $pvs = function ($file) use ($byPage) {
        return array_values(array_filter($byPage($file), function ($e) { return $e['type'] === 'pageview'; }));
    };
    $T->eq(count($pvs('links.html')), 1, 'Seitenaufruf wird gezählt');
    $clicks = [];
    foreach ($byPage('links.html') as $e) {
        if ($e['type'] === 'click') $clicks[$e['event']['name']] = [$e['event']['category'], $e['event']['label']];
    }
    ksort($clicks);
    $T->eq($clicks, [
        'Download: Katalog 2025.pdf' => ['Download', $server->base . '/get'],
        'Download: preisliste.pdf' => ['Download', $server->base . '/files/preisliste.pdf'],
        'E-Mail: info@example.com' => ['E-Mail', 'mailto:info@example.com'],
        'Klick: /kontakt' => ['Klick', '/kontakt'],
        'Outbound: partner.de' => ['Outbound-Klick', 'https://www.partner.de/seite'],
        'Telefon: +49221123456' => ['Telefon', 'tel:+49221123456'],
    ], 'Klicks: E-Mail, Telefon, Downloads, ausgehend ohne Parameter, interner Link');
    $nfFlag = function ($file) use ($pvs) {
        $p = $pvs($file);
        return count($p) === 1 ? (($p[0]['event']['category'] ?? '') === '404') : 'Aufrufe: ' . count($p);
    };
    $T->eq($nfFlag('nf-titel.html'), true, '404 am Seitentitel erkannt');
    $T->eq($nfFlag('nf-attribut.html'), true, '404 über data-not-found');
    $T->eq($nfFlag('nf-aus.html'), false, 'data-not-found="false" verhindert 404');
    $T->eq($nfFlag('normal.html'), false, 'normale Seite ist keine 404');
    $scrollOf = function ($dom) { return preg_match('/data-scroll="([^"]*)"/', $dom, $m) ? $m[1] : 'kein Ergebnis'; };
    foreach (['skip-anker' => '#box', 'skip-anker2' => '#box', 'skip-und' => '#box', 'skip' => ''] as $name => $hash) {
        $T->eq([count($byPage($name . '.html')), qc_dom_hash($dom[$name]), $scrollOf($dom[$name])], [0, $hash, $hash !== '' ? 'unten' : 'oben'], "#qc-skip: $runs[$name] nicht gezählt, Anker bleibt" . ($hash !== '' ? ', Seite springt zum Anker' : ''));
    }
    $T->eq([count($byPage('skip-app.html')), qc_dom_hash($dom['skip-app']), preg_match('/data-app="([^"]*)"/', $dom['skip-app'], $m) ? html_entity_decode($m[1]) : 'kein Ergebnis'], [0, '#box', '#box'],
        '#qc-skip: Seite, die den Anker vor dem Tracker liest, bekommt den bereinigten Anker per hashchange');
    $T->eq(count($pvs('kein-skip.html')), 1, '#qc-skipper ist keine Markierung und wird gezählt');
    $urlOf = function ($dom) { return preg_match('/data-url="([^"]*)"/', $dom, $m) ? html_entity_decode($m[1]) : 'kein Ergebnis'; };
    $rumPv = array_map(function ($e) { return $e['path']; }, $pvs('rum.html'));
    $T->eq([$urlOf($dom['rum-aus']), $urlOf($dom['rum-an']), $rumPv], ['/t/rum.html?x=1#box', '/t/rum.html?x=1', ['/t/rum.html']],
        '?rum=disable und ?rum=enable verschwinden aus der Adresszeile; gezählt wird nur der Aufruf nach dem Einschalten', json_encode($rumPv));
    $formEvents = [];
    foreach ($byPage('formular.html') as $e) if ($e['type'] === 'click' || $e['type'] === 'formsubmit') $formEvents[] = $e['type'] . ' ' . $e['event']['name'];
    sort($formEvents);
    $T->eq($formEvents, ['click Anfrage-Knopf', 'click Klick: Leer senden', 'formsubmit anfrage', 'formsubmit kontakt'],
        'Formular: Absenden zählt einmal (ohne Klick auf den Knopf); Klick zählt, wenn nichts gesendet wird oder der Knopf einen eigenen Namen hat');
    $T->eq([count($byPage('dnt.html')), count($byPage('gpc.html')), count($pvs('dnt-aus.html'))], [0, 0, 1], 'Do-Not-Track und Global Privacy Control im Browser: Nicht gezählt, mit data-respect-dnt="0" schon');

    // Langes Lesen: Zahl der Signale je Art, Zahl der Sitzungen und die gemeldete Dauer beim Verlassen.
    $shape = function ($file) use ($byPage) {
        $n = ['pageview' => 0, 'heartbeat' => 0, 'pageleave' => 0];
        $sids = [];
        $left = null;
        foreach ($byPage($file) as $e) {
            if (!isset($n[$e['type']])) continue;
            $n[$e['type']]++;
            $sids[$e['session_hash']] = 1;
            if ($e['type'] === 'pageleave') $left = (int)round(($e['metrics']['duration'] ?? 0) / 60);
        }
        return [$n['pageview'], $n['heartbeat'], $n['pageleave'], count($sids), $left];
    };
    $T->eq($shape('lesen.html'), [1, 20, 1, 1, 80], 'langes Lesen mit Scrollen: Herzschlag läuft 80 Minuten weiter, ein Besuch, Dauer 80 Minuten');
    $T->eq($shape('still.html'), [2, 8, 1, 2, 4], 'offen gelassene Seite: Herzschlag endet nach 30 Minuten; Bedienung nach über einer Stunde beginnt einen neuen Besuch');
    $T->eq($shape('weg.html'), [1, 7, 0, 1, null], 'offen gelassene Seite nach über einer Stunde geschlossen: Kein Verlassen-Signal ohne Besuch');

    // Ferngesteuerter Browser (navigator.webdriver): Mit normalem Browser-Kennzeichen, Bots werden ignoriert.
    $configBefore = file_get_contents($app . '/config.php');
    qc_set_consts($app . '/config.php', ['IGNORE_BOTS' => true]);
    $normalUa = '--user-agent=Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';
    qc_chrome_dom($chrome, $server->base . '/t/mensch.html', $root . '/chrome-mensch', [$normalUa]);
    qc_chrome_dom($chrome, $server->base . '/t/automat.html', $root . '/chrome-automat', [$normalUa, '--enable-automation']);
    file_put_contents($app . '/config.php', $configBefore);
    usleep(300000);
    $ev = qc_tracked_events($app . '/data', '/t/');
    $T->eq([count($pvs('mensch.html')), count($pvs('automat.html'))], [1, 0], 'ferngesteuerter Browser wird nicht gezählt, normaler schon');
}

// ---------------------------------------------------------------------------
$T->section('Darstellung: Automatisch, Hell, Dunkel');
// ---------------------------------------------------------------------------

$r = (new QcHttp())->get($server->base . '/analytics/dashboard');
$T->ok(strpos($r->body, 'window.qcTheme=') !== false && strpos($r->body, '"quietcount_theme"') !== false
    && strpos($r->body, 'window.qcTheme=') < strpos($r->body, '<style>'), 'Anmeldeseite übernimmt die gewählte Darstellung, bevor das CSS greift');
if (!$chrome) {
    $T->skip(isset($opts['ohne-browser']) ? 'mit --ohne-browser abgeschaltet' : 'kein Chrome/Chromium gefunden');
} else {
    // Testseite mit dem echten CSS, Kopf-Skript und Knopf. Sie klickt den Knopf n-mal, lädt sich neu
    // und meldet dann, was nach dem Neuladen gilt (also was sich der Browser gemerkt hat).
    file_put_contents($root . '/t/theme.php', '<?php require __DIR__ . \'/../analytics/pages.php\'; ?><!doctype html><html lang="de"><head><meta charset="utf-8">'
        . '<meta name="theme-color" content="#0b1f3a" media="(prefers-color-scheme: light)"><meta name="theme-color" content="#0a1729" media="(prefers-color-scheme: dark)">'
        . '<?php echo quietcount_theme_head(); ?><script>window.qcStart = document.documentElement.getAttribute("data-theme") || "";</script>'
        . '<style><?php echo file_get_contents(__DIR__ . \'/../analytics/assets/dashboard.css\'); ?></style></head><body>'
        . '<aside class="sidebar"><nav class="nav nav-secondary"><?php echo quietcount_theme_toggle(); ?></nav></aside><pre id="out"></pre><script>'
        . 'var q = new URLSearchParams(location.search), b = document.querySelector("[data-theme-toggle]");'
        . 'if (!q.get("neu")) { for (var i = 0; i < +(q.get("klicks") || 0); i++) b.click(); location.replace("?neu=1"); } else {'
        . 'var m = document.querySelector("meta[name=theme-color]");'
        . 'document.getElementById("out").textContent = "ERGEBNIS" + JSON.stringify([qcStart, getComputedStyle(document.documentElement).getPropertyValue("--bg").trim(), b.querySelector(".theme-state").textContent + " | " + b.getAttribute("aria-label"), localStorage.getItem("quietcount_theme"), m.getAttribute("content"), m.getAttribute("media")]) + "ENDE"; }'
        . '</script></body></html>');
    $theme = function ($klicks, $dark) use ($chrome, $server, $root) {
        $dom = qc_chrome_dom($chrome, $server->base . '/t/theme.php?klicks=' . $klicks, $root . '/chrome-theme-' . $klicks . ($dark ? 'd' : 'h'), ['--blink-settings=preferredColorScheme=' . ($dark ? '0' : '1')]);
        return preg_match('/ERGEBNIS(.*?)ENDE/s', html_entity_decode($dom), $m) ? json_decode($m[1], true) : $dom;
    };
    $T->eq($theme(0, false), ['', '#f4f5f8', 'Auto | Darstellung: Automatisch. Klicken zum Wechseln.', null, '#0b1f3a', '(prefers-color-scheme: light)'], 'ohne Wahl: Automatisch, helles System bleibt hell');
    $T->eq($theme(0, true), ['', '#0c121c', 'Auto | Darstellung: Automatisch. Klicken zum Wechseln.', null, '#0b1f3a', '(prefers-color-scheme: light)'], 'ohne Wahl: Automatisch, dunkles System wird dunkel');
    $T->eq($theme(2, false), ['dark', '#0c121c', 'Dunkel | Darstellung: Dunkel. Klicken zum Wechseln.', 'dark', '#0a1729', 'all'], 'fest „Dunkel“ bei hellem System, bleibt nach dem Neuladen');
    $T->eq($theme(1, true), ['light', '#f4f5f8', 'Hell | Darstellung: Hell. Klicken zum Wechseln.', 'light', '#0b1f3a', 'all'], 'fest „Hell“ bei dunklem System, bleibt nach dem Neuladen');
    $T->eq($theme(3, true), ['', '#0c121c', 'Auto | Darstellung: Automatisch. Klicken zum Wechseln.', null, '#0b1f3a', '(prefers-color-scheme: light)'], 'dritter Klick: Zurück auf Automatisch, nichts mehr gespeichert');
}

$T->eq($server->problems(), [], 'Server-Log ohne Warnungen und Fehler');
$server->stop();

// ---------------------------------------------------------------------------
$T->section('Neuinstallation');
// ---------------------------------------------------------------------------

$newRoot = $root . '/neu';
qc_copy_app($source, $newRoot . '/analytics');
@mkdir($newRoot . '/tools', 0755, true);
copy($projectDir . '/tools/dev-router.php', $newRoot . '/tools/dev-router.php');
$newServer = QcServer::start($newRoot);
$newBase = $newServer->base . '/analytics';
$fresh = new QcHttp();
$r = $fresh->get("$newBase/dashboard");
$T->eq([$r->code, strpos($r->body, 'Jetzt einrichten') !== false, strpos($r->body, 'name="password"') !== false], [200, true, false], 'frische Installation führt zum Setup statt zum Login');
$newPassword = bin2hex(random_bytes(8));
$r = $fresh->post("$newBase/setup", ['project_domain' => 'https://Neu.example.com/', 'password' => $newPassword, 'timezone' => 'Europe/Berlin', 'track_hash' => '1']);
$T->eq([$r->code, strpos($r->body, 'Fast geschafft') !== false, strpos($r->body, 'data-site=&quot;neu.example.com&quot;') !== false], [200, true, true], 'Setup speichert und zeigt den Tracking-Code');
$r = $fresh->get("$newBase/api.php?from=2026-01-01&to=2026-01-07&tz=Europe/Berlin");
$api = json_decode($r->body, true);
$T->eq([$r->code, $api['demo'] ?? null, $api['first_run'] ?? null], [200, false, true], 'nach dem Setup gleich angemeldet, ohne Demo-Daten mit Erst-Anleitung');
$newConfig = $newRoot . '/analytics/config.php';
$newConfigBefore = file_get_contents($newConfig);
$weekQ = 'from=' . date('Y-m-d', time() - 6 * 86400) . '&to=' . date('Y-m-d') . '&tz=Europe/Berlin';
qc_set_consts($newConfig, ['DEMO_WHEN_EMPTY' => true]);
$demoAll = json_decode($fresh->get("$newBase/api.php?$weekQ")->body, true);
qc_set_consts($newConfig, ['EXCLUDED_COUNTRIES' => ['FR']]);
$demoEx = json_decode($fresh->get("$newBase/api.php?$weekQ")->body, true);
$T->eq([$demoAll['demo'] ?? null, array_key_exists('Frankreich', qc_top($demoAll, 'countries')), $demoEx['demo'] ?? null, array_key_exists('Frankreich', qc_top($demoEx, 'countries')), $demoEx['excluded_countries'] ?? null, ($demoEx['kpis']['sessions'] ?? 0) < ($demoAll['kpis']['sessions'] ?? 0)],
    [true, true, true, false, [['code' => 'FR', 'name' => 'Frankreich']], true], 'Beispieldaten: Ausgeblendetes Land fehlt dort ebenfalls');
file_put_contents($newConfig, $newConfigBefore);
$r = (new QcHttp())->post("$newBase/setup", ['project_domain' => 'boese.example.com', 'password' => 'xxxxxxxxxx', 'timezone' => 'UTC']);
$T->eq([strpos($r->body, 'gesperrt') !== false, strpos((string)file_get_contents($newRoot . '/analytics/config.php'), 'neu.example.com') !== false], [true, true], 'zweites Setup ist gesperrt, Konfiguration bleibt');
$r = (new QcHttp())->post("$newBase/dashboard", ['password' => $newPassword]);
$T->eq($r->code, 302, 'Anmeldung mit dem Passwort aus dem Setup');
$T->eq($newServer->problems(), [], 'Server-Log der Neuinstallation ohne Warnungen und Fehler');
$newServer->stop();

// ---------------------------------------------------------------------------
$T->section('WordPress-Plugin');
// ---------------------------------------------------------------------------

// Das Plugin läuft hier ohne WordPress: Die wenigen WordPress-Funktionen, die es braucht, sind unten als
// einfache Nachbauten definiert (qc_wp_*). Geprüft wird die Installation von QuietCount aus dem Plugin.
if (!class_exists('ZipArchive')) {
    $T->skip('PHP ohne ZIP-Erweiterung');
} else {
    // Eigener Ordner ohne Nachbarn: Das Plugin sucht QuietCount auch eine Ebene über WordPress.
    $wpRoot = $root . '/wp/site';
    @mkdir($wpRoot . '/tools', 0755, true);
    copy($projectDir . '/tools/dev-router.php', $wpRoot . '/tools/dev-router.php');
    $wpServer = QcServer::start($wpRoot);
    define('ABSPATH', $wpRoot . '/');
    define('MINUTE_IN_SECONDS', 60);
    define('HOUR_IN_SECONDS', 3600);
    $GLOBALS['qc_wp'] = ['home' => $wpServer->base, 'options' => [], 'transients' => [], 'release' => '', 'zip' => '', 'calls' => []];
    require $projectDir . '/wordpress/quietcount/quietcount.php';

    // Release-ZIP wie auf GitHub: README und der Ordner analytics.
    $zipSrc = $root . '/zip-src';
    qc_copy_app($source, $zipSrc);
    $makeZip = function ($file, $extra = []) use ($zipSrc) {
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('README.md', "QuietCount\n");
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($zipSrc, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) $zip->addFile($f->getPathname(), 'analytics/' . str_replace('\\', '/', substr($f->getPathname(), strlen($zipSrc) + 1)));
        foreach ($extra as $name => $content) $zip->addFromString($name, $content);
        $zip->close();
        return $file;
    };
    $goodZip = $makeZip($root . '/QuietCount.zip');
    $evilZip = $makeZip($root . '/QuietCount-boese.zip', ['analytics/../boese.php' => '<?php // gehört nicht hierher']);
    $releaseJson = function ($zipFile, $digest = null) {
        return json_encode(['tag_name' => 'v' . QUIETCOUNT_VERSION, 'html_url' => 'https://github.com/chrishoppe/quietcount-analytics/releases/tag/v' . QUIETCOUNT_VERSION, 'assets' => [
            ['name' => 'QuietCount-WordPress-' . QUIETCOUNT_VERSION . '.zip', 'browser_download_url' => 'https://github.com/x/plugin.zip', 'digest' => 'sha256:' . str_repeat('a', 64)],
            ['name' => 'QuietCount-' . QUIETCOUNT_VERSION . '.zip', 'browser_download_url' => 'https://github.com/x/app.zip', 'digest' => 'sha256:' . ($digest ?? hash_file('sha256', $zipFile))],
        ]]);
    };
    $leftovers = function () use ($wpRoot) { return array_values(array_diff(scandir($wpRoot), ['.', '..', 'tools', 'server.out'])); };

    $rel = quietcount_wp_parse_release($releaseJson($goodZip), 'QuietCount-%s.zip');
    $T->eq([$rel['package'] ?? null, $rel['sha256'] ?? null, quietcount_wp_parse_release($releaseJson($goodZip))['package'] ?? null],
        ['https://github.com/x/app.zip', hash_file('sha256', $goodZip), 'https://github.com/x/plugin.zip'], 'Release: Programm-ZIP und Plugin-ZIP werden getrennt gefunden');

    ob_start(); quietcount_wp_render_page(); $pageSetup = ob_get_clean();
    $T->ok(strpos($pageSetup, 'QuietCount installieren') !== false && strpos($pageSetup, 'name="quietcount_password"') !== false && strpos($pageSetup, 'Ordner: <code>/analytics</code>') !== false
        && strpos($pageSetup, 'Europe/Vienna') !== false, 'Seite ohne Installation: Einrichten in einem Schritt mit Domain, Zeitzone und Ordner', preg_replace('/\s+/', ' ', strip_tags(substr($pageSetup, (int)strpos($pageSetup, '<div class="wrap')))));

    $wpPassword = "Geh'eim\\ \"\$1 wörd";
    $GLOBALS['qc_wp']['zip'] = $goodZip;
    $GLOBALS['qc_wp']['release'] = $releaseJson($goodZip);
    $T->eq([quietcount_wp_install('kurz')['ok'], $leftovers()], [false, []], 'Passwort unter 8 Zeichen: Keine Installation');
    $GLOBALS['qc_wp']['release'] = $releaseJson($goodZip, str_repeat('0', 64));
    $r = quietcount_wp_install($wpPassword);
    $T->eq([$r['ok'], strpos($r['text'], 'Prüfsumme') !== false, $leftovers()], [false, true, []], 'falsche Prüfsumme: Abbruch, nichts bleibt zurück', $r['text']);
    $GLOBALS['qc_wp']['zip'] = $evilZip;
    $GLOBALS['qc_wp']['release'] = $releaseJson($evilZip);
    $r = quietcount_wp_install($wpPassword);
    $T->eq([$r['ok'], strpos($r['text'], 'unerwartete Pfade') !== false, $leftovers(), is_file($root . '/boese.php')], [false, true, [], false], 'ZIP mit Pfad nach außen: Abbruch, nichts bleibt zurück');
    $GLOBALS['qc_wp']['release'] = '';
    $r = quietcount_wp_install($wpPassword);
    $T->eq([$r['ok'], strpos($r['text'], 'GitHub') !== false, $leftovers()], [false, true, []], 'GitHub nicht erreichbar: Verständliche Meldung');

    mkdir($wpRoot . '/analytics');
    $T->eq(quietcount_wp_install_check()['name'] ?? null, 'quietcount', 'Ordner analytics schon vergeben: Ausweichen auf quietcount');
    rmdir($wpRoot . '/analytics');

    $GLOBALS['qc_wp']['options'][QUIETCOUNT_WP_OPTION] = ['url' => '', 'site_id' => 'mein-blog', 'skip_logged_in' => 1];
    $GLOBALS['qc_wp']['zip'] = $goodZip;
    $GLOBALS['qc_wp']['release'] = $releaseJson($goodZip);
    $r = quietcount_wp_install($wpPassword);
    $wpApp = $wpRoot . '/analytics';
    $T->eq([$r['ok'], $leftovers(), is_file($wpApp . '/config.php'), is_file($wpApp . '/setup.php'), is_file($wpApp . '/data/.htaccess'), is_file($wpRoot . '/README.md')],
        [true, ['analytics'], true, false, true, false], 'Installation: Ordner analytics mit Konfiguration, ohne setup.php, sonst nichts', $r['text']);
    putenv('QC_WP_PW=' . $wpPassword);
    $cfg = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require $argv[1]; echo json_encode([SETUP_COMPLETED, PROJECT_DOMAIN, DASHBOARD_TIMEZONE, DASHBOARD_PASSWORD, password_verify(getenv("QC_WP_PW"), DASHBOARD_PASSWORD_HASH), strlen(SECRET_SALT) >= 32, DEMO_WHEN_EMPTY, DATA_RETENTION_MONTHS]);') . ' ' . escapeshellarg($wpApp . '/config.php')), true);
    putenv('QC_WP_PW');
    $T->eq($cfg, [true, parse_url($wpServer->base, PHP_URL_HOST) . ':' . parse_url($wpServer->base, PHP_URL_PORT), 'Europe/Vienna', '', true, true, true, 13],
        'Konfiguration: Domain und Zeitzone aus WordPress, Passwort mit Sonderzeichen als Prüfsumme, eigener Schlüssel, Rest wie in der Vorlage');
    $T->eq($GLOBALS['qc_wp']['options'][QUIETCOUNT_WP_OPTION] ?? null, ['url' => $wpServer->base . '/analytics/', 'site_id' => 'mein-blog', 'skip_logged_in' => 1], 'Plugin-Einstellungen: Adresse eingetragen, Site-ID und Haken bleiben');
    $r = quietcount_wp_install($wpPassword);
    $T->eq([$r['ok'], strpos($r['text'], 'schon installiert') !== false], [false, true], 'zweite Installation wird abgelehnt');

    $wpBase = $wpServer->base . '/analytics';
    $wpHttp = new QcHttp();
    $T->eq([$wpHttp->post("$wpBase/dashboard", ['password' => $wpPassword])->code, (new QcHttp())->post("$wpBase/dashboard", ['password' => 'falsches-passwort'])->code], [302, 200], 'Anmeldung am Dashboard mit dem Passwort aus dem Plugin');
    $secret = quietcount_wp_local_secret($wpApp);
    $sum = function ($sig) use ($wpBase) { return (new QcHttp())->postJson("$wpBase/api.php?summary=1", '{}', $sig === null ? [] : ['X-QuietCount-Signature: ' . $sig]); };
    $okSum = $sum(quietcount_wp_summary_signature($secret, time()));
    $T->eq([$sum(null)->code, $sum(quietcount_wp_summary_signature('falscher-schluessel-0000', time()))->code, $sum(quietcount_wp_summary_signature($secret, time() - 3600))->code, $okSum->code],
        [401, 401, 401, 200], 'Kurzabfrage: Nur mit gültiger, frischer Signatur');
    $T->eq(quietcount_wp_parse_summary($okSum->body) !== null ? array_slice(quietcount_wp_parse_summary($okSum->body), 0, 4) : null, ['visitors' => 0, 'visits' => 0, 'pageviews' => 0, 'last_visit' => null], 'Kurzabfrage: Zahlen von heute, noch ohne Besuch');
    $T->eq((new QcHttp())->get("$wpBase/api.php?from=2026-01-01&to=2026-01-07")->code, 401, 'die Signatur öffnet nicht das Dashboard: Ohne Anmeldung keine Auswertung');
    $visitor = new QcHttp('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36');
    $hit = function ($type, $extra = []) use ($visitor, $wpBase) {
        return $visitor->postJson("$wpBase/collect.php", array_merge(['type' => $type, 'site' => 'mein-blog', 'url' => 'https://example.com/hallo', 'path' => '/hallo', 'session_id' => 'wp-besuch-1', 'client' => ['language' => 'de']], $extra))->code;
    };
    $T->eq([$hit('pageview'), $hit('pageleave', ['metrics' => ['duration' => 12]])], [204, 204], 'Tracker-Aufrufe werden angenommen');
    delete_transient('quietcount_summary');
    ob_start(); quietcount_wp_render_page(); $pageDone = ob_get_clean();
    $T->ok(strpos($pageDone, 'Dashboard öffnen') !== false && strpos($pageDone, 'Installiert') !== false && strpos($pageDone, 'Version ' . QUIETCOUNT_VERSION) !== false
        && strpos($pageDone, 'Zählung aktiv') !== false && preg_match('#Besuche heute</span><b>1</b>#', $pageDone) && strpos($pageDone, 'QuietCount installieren') === false,
        'Seite nach der Installation: Status, Dashboard-Knopf und die Zahlen von heute', preg_replace('/\s+/', ' ', strip_tags(substr($pageDone, (int)strpos($pageDone, 'qcwp-head')))));
    $T->eq($wpServer->problems(), [], 'Server-Log der Plugin-Installation ohne Warnungen und Fehler');
    $wpServer->stop();
}

// ---------------------------------------------------------------------------
$T->section('Aufräumen');
// ---------------------------------------------------------------------------

$out = [];
$script = 'chdir($argv[1]); require "lib.php"; $z = new DateTimeZone("Europe/Berlin");'
    . ' analytics_stats_for_range((new DateTime("2025-01-01", $z))->getTimestamp(), (new DateTime("2025-04-30 23:59:59", $z))->getTimestamp(), "Europe/Berlin", "day", [], []);'
    . ' $before = count(glob(analytics_stats_cache_dir() . "/stats-*.json")); analytics_apply_retention(true);'
    . ' echo $before > 0 ? "ja" : "nein", " ", count(glob(analytics_stats_cache_dir() . "/stats-*.json")), " ", count(glob("data/events-2025-*.ndjson"));';
$retApp = $root . '/retention/analytics';
qc_copy_app($app, $retApp, true);
qc_set_consts($retApp . '/config.php', ['DATA_RETENTION_MONTHS' => 6]);
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' ' . escapeshellarg($retApp) . ' 2>&1', $out);
$T->eq(trim(implode('', $out)), 'ja 0 0', 'Aufbewahrungsfrist löscht alte Monate und leert den Zwischenspeicher');
// Städte-Dienst: Liefert er einen Ort, kommt auch das Land aus seiner Antwort (keine Abfrage ins Netz, Antworten im Geo-Cache).
$geoApp = $root . '/geo/analytics';
qc_copy_app($app, $geoApp, true);
qc_set_consts($geoApp . '/config.php', ['ENABLE_GEO_LOOKUP' => true]);
$script = 'chdir($argv[1]); require "lib.php";'
    . ' $file = analytics_config("GEO_CACHE_FILE", analytics_config("DATA_DIR") . "/geo_cache.json");'
    . ' $put = function ($ip, $v) { return [analytics_hash("geo|de|" . $ip) => ["expires" => time() + 3600, "value" => $v + ["lat" => null, "lon" => null, "timezone" => ""]]]; };'
    . ' file_put_contents($file, json_encode($put("8.8.8.8", ["country" => "Deutschland", "country_code" => "DE", "region" => "Nordrhein-Westfalen", "city" => "Köln"])'
    . ' + $put("193.0.0.1", ["country" => "Deutschland", "country_code" => "", "region" => "Baden-Württemberg", "city" => "Stuttgart"])'
    . ' + $put("1.1.1.1", ["country" => "Deutschland", "country_code" => "DE", "region" => "", "city" => "Unbekannt"])));'
    . ' $out = []; foreach (["8.8.8.8", "193.0.0.1", "1.1.1.1"] as $ip) { $g = analytics_geo_lookup($ip); $out[] = $g["city"] . ", " . $g["country"] . " (" . $g["country_code"] . ")"; }'
    . ' echo json_encode($out, JSON_UNESCAPED_UNICODE);';
$out = [];
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' ' . escapeshellarg($geoApp) . ' 2>&1', $out);
$T->eq(json_decode(implode('', $out), true), ['Köln, Germany (DE)', 'Stuttgart, Germany (DE)', 'Unbekannt, Australia (AU)'], 'Städte-Dienst: Stadt und Land kommen aus derselben Antwort', implode('', $out));

$failed = [];
analytics_delete_stats($failed);
$T->eq([$failed, count(glob(analytics_stats_cache_dir() . '/stats-*.json')), count(glob($app . '/data/events-*.ndjson'))], [[], 0, 0], '„Statistiken löschen“ leert alles');

$T->finish(microtime(true) - $started);

// ===========================================================================
// Hilfsfunktionen
// ===========================================================================

class QcTest {
    private $passed = 0;
    private $failed = [];
    private $skipped = 0;
    private $section = '';

    function section($name) { $this->section = $name; echo "\n$name\n"; }

    function ok($cond, $label, $detail = '') {
        if ($cond) {
            $this->passed++;
            echo "  ok    $label\n";
            return;
        }
        $this->failed[] = $this->section . ': ' . $label;
        echo "  FEHLER $label\n";
        if ($detail !== '') echo '         ' . str_replace("\n", "\n         ", $detail) . "\n";
    }

    function eq($actual, $expected, $label) {
        $this->ok($actual === $expected, $label, 'erwartet: ' . qc_show($expected) . "\nerhalten: " . qc_show($actual));
    }

    // Wie eq, nennt bei Abweichung aber nur die ersten unterschiedlichen Stellen.
    function same($actual, $expected, $label) {
        $diff = [];
        qc_diff($expected, $actual, '', $diff);
        $this->ok(!$diff, $label, implode("\n", array_slice($diff, 0, 5)));
    }

    function skip($why) { $this->skipped++; echo "  --    übersprungen: $why\n"; }

    function finish($seconds) {
        $total = $this->passed + count($this->failed);
        echo "\n" . str_repeat('-', 60) . "\n";
        if ($this->failed) {
            echo count($this->failed) . " von $total Tests fehlgeschlagen:\n";
            foreach ($this->failed as $f) echo "  - $f\n";
        } else {
            echo "Alle $total Tests bestanden";
            if ($this->skipped) echo " ($this->skipped Bereich übersprungen)";
            echo ".\n";
        }
        printf("Dauer: %.1f s\n", $seconds);
        exit($this->failed ? 1 : 0);
    }
}

function qc_show($v) {
    $s = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return strlen($s) > 600 ? substr($s, 0, 600) . ' …' : $s;
}

function qc_diff($a, $b, $path, &$out) {
    if (is_array($a) && is_array($b)) {
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
            if (!array_key_exists($k, $a)) { $out[] = "$path.$k: Zusätzlich " . qc_show($b[$k]); continue; }
            if (!array_key_exists($k, $b)) { $out[] = "$path.$k: Fehlt (erwartet " . qc_show($a[$k]) . ')'; continue; }
            qc_diff($a[$k], $b[$k], "$path.$k", $out);
        }
        return;
    }
    if ($a !== $b) $out[] = "$path: Erwartet " . qc_show($a) . ', erhalten ' . qc_show($b);
}

// Kopiert analytics/ ohne config.php und ohne Inhalte von data/ und backup/.
// Mit $withData werden config.php und data/ mitkopiert (für Tests auf einer zweiten Kopie).
function qc_copy_app($from, $to, $withData = false) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    @mkdir($to, 0755, true);
    foreach ($it as $file) {
        $rel = substr($file->getPathname(), strlen($from) + 1);
        $rel = str_replace('\\', '/', $rel);
        if (!$withData) {
            if ($rel === 'config.php') continue;
            if (preg_match('#^(data|backup)/(.+)$#', $rel, $m) && !in_array($m[2], ['.htaccess', '.gitkeep'], true)) continue;
        } elseif (preg_match('#^(data/cache|backup)/#', $rel)) {
            continue;
        }
        if ($file->isDir()) @mkdir("$to/$rel", 0755, true);
        else copy($file->getPathname(), "$to/$rel");
    }
}

function qc_rmdir($dir) {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
}

function qc_php_files($dir) {
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if (substr($f->getFilename(), -4) === '.php') $out[] = $f->getPathname();
    sort($out);
    return $out;
}

function qc_write_config($app, $values) {
    copy($app . '/config.example.php', $app . '/config.php');
    qc_set_consts($app . '/config.php', $values);
}

// Ersetzt "const NAME = ...;" in einer Konfiguration durch den angegebenen Wert.
function qc_set_consts($file, $values) {
    $src = file_get_contents($file);
    foreach ($values as $name => $value) {
        $code = var_export($value, true);
        $pattern = '/^const ' . preg_quote($name, '/') . ' = .*?;([ \t]*\/\/[^\n]*)?$/ms';
        if (preg_match($pattern, $src)) {
            $src = preg_replace_callback($pattern, function () use ($name, $code) { return "const $name = $code;"; }, $src, 1);
        } else {
            $src .= "\nconst $name = $code;\n";
        }
    }
    file_put_contents($file, $src);
}

class QcSeed {
    private $dir;
    private $events = [];

    function __construct($dir) { $this->dir = $dir; }

    // Ein gespeichertes Ereignis im Format von collect.php. $local: Ortszeit Berlin.
    static function event($type, $local, $sid, $vid, $path, $extra = []) {
        $ts = (new DateTimeImmutable($local, new DateTimeZone('Europe/Berlin')))->setTimezone(new DateTimeZone('UTC'));
        $e = [
            'id' => 't-' . substr(sha1($sid . $local . $path . $type . json_encode($extra)), 0, 16),
            'ts' => $ts->format('c'),
            'site' => 'example.com',
            'type' => $type,
            'url' => 'https://example.com' . $path,
            'path' => $path,
            'title' => 'Testseite',
            'referrer' => '',
            'referrer_domain' => '',
            'source_type' => 'Direkt',
            'source_name' => 'Direkt',
            'utm' => ['source' => '', 'medium' => '', 'campaign' => '', 'term' => '', 'content' => ''],
            'browser' => 'Firefox',
            'os' => 'Linux',
            'device' => 'Desktop',
            'geo' => ['country' => 'Deutschland', 'region' => 'Berlin', 'city' => 'Berlin', 'lat' => null, 'lon' => null, 'timezone' => 'Europe/Berlin'],
            'client' => ['language' => 'de-DE', 'timezone' => 'Europe/Berlin', 'screen' => '1440x900', 'viewport' => '1280x760', 'color_depth' => '24'],
            'metrics' => ['duration' => null, 'scroll_depth' => null, 'load_time' => null, 'fcp' => null, 'lcp' => null, 'cls' => null, 'inp' => null],
            'event' => ['name' => '', 'category' => '', 'label' => '', 'value' => null],
            'error' => ['message' => '', 'source' => '', 'line' => null, 'column' => null],
            'session_hash' => hash('sha256', 'session|' . $sid),
            'visitor_hash' => substr(hash('sha256', 'visitor|' . $vid), 0, 11),
            'ip_hash' => hash('sha256', 'ip|' . $vid),
            'ua_hash' => hash('sha256', 'ua|' . $vid),
            'returning' => false,
        ];
        return array_replace_recursive($e, $extra);
    }

    // Daten, wie der Tracker sie an collect.php schickt.
    static function payload($path, $title) {
        return [
            'site' => 'example.com', 'type' => 'pageview', 'url' => 'https://example.com' . $path, 'path' => $path, 'title' => $title,
            'referrer' => '', 'session_id' => 'http-test-session', 'visitor_id' => 'http-test-visitor',
            'client' => ['language' => 'de-DE', 'timezone' => 'Europe/Berlin', 'screen' => '1440x900', 'viewport' => '1280x760'],
        ];
    }

    function add($type, $local, $sid, $vid, $path, $extra = []) {
        $this->events[] = self::event($type, $local, $sid, $vid, $path, $extra);
    }

    static function source($kind) {
        $map = [
            'direkt' => [],
            'google' => ['referrer' => 'https://www.google.com/', 'referrer_domain' => 'google.com', 'source_type' => 'Suche', 'source_name' => 'Google'],
            'instagram' => ['referrer' => 'https://instagram.com/', 'referrer_domain' => 'instagram.com', 'source_type' => 'Social', 'source_name' => 'Instagram'],
            'newsletter' => ['referrer' => 'https://mail.example.com/', 'referrer_domain' => 'mail.example.com', 'source_type' => 'Email', 'source_name' => 'Newsletter',
                'utm' => ['source' => 'newsletter', 'medium' => 'email', 'campaign' => 'fruehling', 'term' => '', 'content' => '']],
            'partner' => ['referrer' => 'https://partner.de/', 'referrer_domain' => 'partner.de', 'source_type' => 'Referral', 'source_name' => 'partner.de'],
        ];
        return $map[$kind];
    }

    static function place($country) {
        $map = [
            'Germany' => ['Germany', 'North Rhine-Westphalia', 'Cologne'],
            'Austria' => ['Austria', 'Vienna', 'Vienna'],
            'Switzerland' => ['Switzerland', 'Zurich', 'Zurich'],
            'Netherlands' => ['Netherlands', 'North Holland', 'Amsterdam'],
        ];
        [$c, $r, $city] = $map[$country];
        return ['geo' => ['country' => $c, 'region' => $r, 'city' => $city]];
    }

    static function click($cat, $name, $label) {
        return ['event' => ['category' => $cat, 'name' => $name, 'label' => $label, 'value' => null]];
    }

    // Januar bis 29. April 2025 (Besuche über Mitternacht enden noch im April): Zufällige, aber bei jedem Lauf gleiche Besuche, auch über Monatsgrenzen.
    function bulk() {
        mt_srand(4711);
        $pages = ['/', '/preise', '/kontakt', '/blog', '/blog/analytics', '/about', '/shop/artikel-1', '/shop/artikel-2'];
        $sources = ['direkt', 'google', 'instagram', 'newsletter', 'partner'];
        $countries = ['Germany', 'Germany', 'Austria', 'Switzerland', 'Netherlands'];
        $devices = [['Desktop', 'Firefox', 'Linux'], ['Mobile', 'Safari', 'iOS / iPadOS'], ['Mobile', 'Chrome', 'Android'], ['Desktop', 'Chrome', 'Windows'], ['Tablet', 'Safari', 'iOS / iPadOS']];
        $links = [
            ['Telefon', 'Telefon: +49221123456', 'tel:+49221123456'],
            ['E-Mail', 'E-Mail: info@example.com', 'mailto:info@example.com'],
            ['Download', 'Download: preisliste.pdf', 'https://example.com/files/preisliste.pdf'],
            ['Outbound-Klick', 'Outbound: partner.de', 'https://partner.de/angebot'],
            ['Klick', 'Klick: Menü', '/kontakt'],
        ];
        $start = new DateTimeImmutable('2025-01-01 00:00:00', new DateTimeZone('Europe/Berlin'));
        $n = 0;
        for ($d = 0; $d < 119; $d++) {
            $day = $start->modify("+$d days");
            $sessions = mt_rand(8, 16);
            for ($i = 0; $i < $sessions; $i++) {
                $n++;
                $sid = "bulk-$n";
                $vid = 'bulk-v' . mt_rand(1, 400);
                // Einige Besuche beginnen kurz vor Mitternacht, damit manche über ein Monatsende laufen.
                $t = $i === 0 ? $day->setTime(23, 40 + mt_rand(0, 15)) : $day->setTime(mt_rand(7, 22), mt_rand(0, 59));
                $base = array_replace_recursive(self::source($sources[mt_rand(0, 4)]), self::place($countries[mt_rand(0, 4)]));
                [$dev, $br, $os] = $devices[mt_rand(0, 4)];
                $base += ['device' => $dev, 'browser' => $br, 'os' => $os];
                $views = mt_rand(1, 5);
                for ($v = 0; $v < $views; $v++) {
                    $path = $pages[mt_rand(0, count($pages) - 1)];
                    $extra = $v === 0 ? $base : array_diff_key($base, ['referrer' => 1, 'referrer_domain' => 1, 'source_type' => 1, 'source_name' => 1, 'utm' => 1]) + ['source_type' => 'Intern', 'source_name' => 'Intern'];
                    $extra['metrics'] = ['load_time' => mt_rand(300, 3000), 'scroll_depth' => mt_rand(10, 100), 'duration' => mt_rand(5, 300)];
                    if (mt_rand(1, 40) === 1) {
                        $extra['event'] = ['name' => '404', 'category' => '404', 'label' => '', 'value' => null];
                        $extra['referrer'] = 'https://example.com/blog';
                        $path = '/alt/' . mt_rand(1, 3);
                    }
                    $this->add('pageview', $t->format('Y-m-d H:i:s'), $sid, $vid, $path, $extra);
                    if (mt_rand(1, 6) === 1) {
                        $l = $links[mt_rand(0, count($links) - 1)];
                        $this->add('click', $t->modify('+20 seconds')->format('Y-m-d H:i:s'), $sid, $vid, $path, $base + self::click($l[0], $l[1], $l[2]));
                    }
                    $t = $t->modify('+' . mt_rand(1, 9) . ' minutes');
                }
                if (mt_rand(1, 12) === 1) $this->add('pageview', $t->format('Y-m-d H:i:s'), $sid, $vid, mt_rand(0, 1) ? '/danke' : '/danke/', $base);
                if (mt_rand(1, 15) === 1) $this->add('event', $t->modify('+30 seconds')->format('Y-m-d H:i:s'), $sid, $vid, '/kontakt', $base + self::click('Form', 'Kontaktformular', '/kontakt'));
            }
        }
    }

    // Mai und Juni 2025: Fünf Besuche, deren Ergebnis feststeht.
    function handmade() {
        $de = self::place('Germany') + ['device' => 'Mobile', 'browser' => 'Safari', 'os' => 'iOS / iPadOS'];
        // S1: Instagram, Deutschland; /preise, /danke/ (Ziel Anfrage), Anruf (Ziel Anruf)
        $s1 = self::source('instagram') + $de;
        $this->add('pageview', '2025-05-10 10:00:00', 's1', 'v1', '/', $s1);
        $this->add('pageview', '2025-05-10 10:01:00', 's1', 'v1', '/preise', $s1);
        $this->add('pageview', '2025-05-10 10:03:00', 's1', 'v1', '/danke/', $s1);
        $this->add('click', '2025-05-10 10:04:00', 's1', 'v1', '/danke/', $s1 + self::click('Telefon', 'Telefon: +49221123456', 'tel:+49221123456'));
        // S2: Direkt, Österreich; Blog, Klick nach draußen, Download, Formular in Großbuchstaben
        $s2 = self::place('Austria');
        $this->add('pageview', '2025-05-11 12:00:00', 's2', 'v2', '/blog', $s2);
        $this->add('click', '2025-05-11 12:01:00', 's2', 'v2', '/blog', $s2 + self::click('Outbound-Klick', 'Outbound: partner.de', 'https://partner.de/x'));
        $this->add('click', '2025-05-11 12:02:00', 's2', 'v2', '/blog', $s2 + self::click('Download', 'Download: preisliste.pdf', 'https://example.com/files/preisliste.pdf'));
        $this->add('event', '2025-05-11 12:03:00', 's2', 'v2', '/blog', $s2 + self::click('Form', 'KONTAKTFORMULAR', '/blog'));
        // S3: Besucher aus S1 kommt über Google wieder; landet auf einer 404 über einen internen Link
        $s3 = self::source('google') + $de + ['returning' => true];
        $this->add('pageview', '2025-05-12 09:00:00', 's3', 'v1', '/blog', $s3);
        $this->add('pageview', '2025-05-12 09:01:00', 's3', 'v1', '/gibts-nicht', ['referrer' => 'https://example.com/blog', 'event' => ['name' => '404', 'category' => '404']] + $de);
        // S4: Schweiz, über Mitternacht vom 31. Mai in den 1. Juni, endet auf /danke
        $s4 = self::place('Switzerland');
        $this->add('pageview', '2025-05-31 23:50:00', 's4', 'v3', '/preise', $s4);
        $this->add('pageview', '2025-06-01 00:10:00', 's4', 'v3', '/kontakt', $s4);
        $this->add('pageview', '2025-06-01 00:12:00', 's4', 'v3', '/danke', $s4);
        // S5: Niederlande; 404 über eine andere Website; alter Mail-Klick ohne Kategorie
        $s5 = self::place('Netherlands');
        $this->add('pageview', '2025-06-03 15:00:00', 's5', 'v4', '/alter-link', ['referrer' => 'https://www.altseite.de/link', 'referrer_domain' => 'altseite.de', 'source_type' => 'Referral', 'source_name' => 'altseite.de', 'event' => ['name' => '404', 'category' => '404']] + $s5);
        $this->add('click', '2025-06-03 15:01:00', 's5', 'v4', '/alter-link', $s5 + self::click('', 'Klick: Mail', 'mailto:Info@Example.com?subject=Hallo'));
    }

    function write() {
        usort($this->events, function ($a, $b) { return strcmp($a['ts'], $b['ts']); });
        $files = [];
        foreach ($this->events as $e) {
            $files['events-' . gmdate('Y-m', strtotime($e['ts'])) . '.ndjson'][] = json_encode($e, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        foreach ($files as $name => $lines) file_put_contents($this->dir . '/' . $name, implode("\n", $lines) . "\n");
    }

    function countBetween($from, $to) {
        [$f, $t] = qc_range($from, $to);
        $n = 0;
        foreach ($this->events as $e) {
            $ts = strtotime($e['ts']);
            if ($ts >= $f && $ts <= $t) $n++;
        }
        return $n;
    }
}

class QcHttp {
    private $cookies = [];
    private $ua;

    function __construct($ua = 'Mozilla/5.0 (X11; Linux x86_64) QuietCountTest/1.0') { $this->ua = $ua; }

    function get($url) { return $this->request('GET', $url, null, null); }
    function post($url, $fields) { return $this->request('POST', $url, http_build_query($fields), 'application/x-www-form-urlencoded'); }
    function postJson($url, $data, $extra = []) { return $this->request('POST', $url, is_string($data) ? $data : json_encode($data), 'application/json', $extra); }

    private function request($method, $url, $body, $type, $extra = []) {
        $headers = array_merge(['User-Agent: ' . $this->ua, 'Origin: http://example.com'], $extra);
        if ($this->cookies) $headers[] = 'Cookie: ' . implode('; ', array_map(function ($k, $v) { return "$k=$v"; }, array_keys($this->cookies), $this->cookies));
        if ($type) $headers[] = "Content-Type: $type";
        $ctx = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body ?? '',
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30,
        ]]);
        $res = @file_get_contents($url, false, $ctx);
        $head = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        $code = 0;
        foreach ($head as $h) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $code = (int)$m[1];
            if (preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i', $h, $m)) {
                if ($m[2] === '' || $m[2] === 'deleted') unset($this->cookies[$m[1]]);
                else $this->cookies[$m[1]] = $m[2];
            }
        }
        return (object)['code' => $code, 'body' => (string)$res, 'head' => implode("\n", $head)];
    }
}

class QcServer {
    public $base;
    private $proc;
    private $log;
    private static $all = [];

    static function start($root) {
        $s = new self();
        $port = 0;
        for ($i = 0; $i < 20 && !$port; $i++) {
            $try = mt_rand(20000, 40000);
            $sock = @stream_socket_server("tcp://127.0.0.1:$try");
            if ($sock) { fclose($sock); $port = $try; }
        }
        $s->base = "http://127.0.0.1:$port";
        $s->log = $root . '/server.log';
        // Ohne OPcache: Die Tests ändern config.php im laufenden Betrieb, ein Zwischenspeicher würde den alten Stand liefern.
        $cmd = [PHP_BINARY, '-d', 'opcache.enable=0', '-d', 'error_reporting=E_ALL', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $s->log,
            '-d', 'sendmail_path=' . PHP_BINARY . ' ' . $root . '/tools/fake-sendmail.php', '-d', 'disable_functions=mail',
            '-S', "127.0.0.1:$port", '-t', $root, $root . '/tools/dev-router.php'];
        $cmdline = 'exec ' . implode(' ', array_map('escapeshellarg', $cmd));
        $s->proc = proc_open($cmdline, [0 => ['pipe', 'r'], 1 => ['file', $root . '/server.out', 'a'], 2 => ['file', $root . '/server.out', 'a']], $pipes);
        self::$all[] = $s;
        for ($i = 0; $i < 50; $i++) {
            $c = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
            if ($c) { fclose($c); break; }
            usleep(100000);
        }
        return $s;
    }

    function problems() {
        $log = (string)@file_get_contents($this->log);
        preg_match_all('/^.*(Warning|Notice|Deprecated|Fatal error|Parse error).*$/mi', $log, $m);
        return array_values(array_unique($m[0]));
    }

    function stop() {
        if ($this->proc) {
            $st = proc_get_status($this->proc);
            if (!empty($st['pid'])) {
                // php -S startet sich unter sh; den Prozess samt Kindern beenden.
                @exec('pkill -P ' . (int)$st['pid'] . ' 2>/dev/null');
            }
            @proc_terminate($this->proc);
            @proc_close($this->proc);
            $this->proc = null;
        }
    }

    static function stopAll() { foreach (self::$all as $s) $s->stop(); }
}

function qc_find_chrome() {
    $env = getenv('QUIETCOUNT_TEST_CHROME');
    if ($env && is_file($env)) return $env;
    foreach (['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/Applications/Chromium.app/Contents/MacOS/Chromium'] as $p) {
        if (is_file($p)) return $p;
    }
    foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'] as $bin) {
        $p = trim((string)@shell_exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null'));
        if ($p !== '') return $p;
    }
    return null;
}

// Öffnet eine Seite im Browser ohne Fenster und gibt den DOM nach dem Laden zurück.
function qc_chrome_dom($chrome, $url, $profile, $extra = []) {
    $cmd = array_merge([$chrome, '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--disable-extensions',
        '--user-data-dir=' . $profile, '--virtual-time-budget=4000', '--dump-dom'], $extra,
        // Zusätzliche Schalter für den Browser, z. B. --no-sandbox in einer Testumgebung ohne Benutzerrechte dafür.
        preg_split('/\s+/', trim((string)getenv('QUIETCOUNT_TEST_CHROME_ARGS')), -1, PREG_SPLIT_NO_EMPTY), [$url]);
    $out = (string)shell_exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>/dev/null');
    qc_rmdir($profile);
    return $out;
}

function qc_dom_hash($dom) {
    return preg_match('/data-hash="([^"]*)"/', $dom, $m) ? html_entity_decode($m[1]) : 'kein Ergebnis';
}

function qc_tracked_events($dataDir, $prefix) {
    $out = [];
    foreach (glob($dataDir . '/events-*.ndjson') ?: [] as $f) {
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $e = json_decode($line, true);
            if (is_array($e) && strpos((string)($e['path'] ?? ''), $prefix) === 0) $out[] = $e;
        }
    }
    return $out;
}

// Testseiten für den Tracker. Klicks werden per Skript ausgelöst; die Seite selbst wird dabei nicht verlassen.
function qc_tracker_pages($dir) {
    @mkdir($dir, 0755, true);
    $tracker = '<script defer src="/analytics/tracker.js" data-site="example.com"%s></script>';
    $report = '<script>window.addEventListener("load",function(){setTimeout(function(){document.body.setAttribute("data-hash",location.hash);document.body.setAttribute("data-scroll",window.scrollY>500?"unten":"oben");},300);});</script>';
    $page = function ($title, $attr, $body) use ($tracker, $report) {
        return "<!doctype html><html><head><meta charset=\"utf-8\"><title>$title</title>" . sprintf($tracker, $attr) . "</head><body>$body$report</body></html>";
    };
    $links = '<a data-t href="mailto:Info@Example.com?subject=Hallo">Mail</a>'
        . '<a data-t href="tel:+49 221 / 123456">Anrufen</a>'
        . '<a data-t href="/files/preisliste.pdf?v=2">PDF</a>'
        . '<a data-t href="/get?id=5" download="Katalog 2025.pdf">Katalog</a>'
        . '<a data-t href="https://www.partner.de/seite?utm_source=test">Partner</a>'
        . '<a data-t href="/kontakt">Kontakt</a>'
        . '<script>window.addEventListener("click",function(e){e.preventDefault();});'
        . 'window.addEventListener("load",function(){setTimeout(function(){document.querySelectorAll("a[data-t]").forEach(function(a){a.click();});},200);});</script>';
    file_put_contents("$dir/links.html", $page('Startseite', '', $links));
    file_put_contents("$dir/nf-titel.html", $page('Seite nicht gefunden – Test', '', '<p>404</p>'));
    file_put_contents("$dir/nf-attribut.html", $page('Hoppla', ' data-not-found', '<p>Fehler</p>'));
    file_put_contents("$dir/nf-aus.html", $page('Seite nicht gefunden', ' data-not-found="false"', '<p>Eine Seite über das Finden</p>'));
    file_put_contents("$dir/normal.html", $page('Über uns', '', '<p>Hallo</p>'));
    file_put_contents("$dir/mensch.html", $page('Mensch', '', '<p>Hallo</p>'));
    file_put_contents("$dir/automat.html", $page('Automat', '', '<p>Hallo</p>'));
    foreach (['skip-anker', 'skip-anker2', 'skip-und', 'skip', 'kein-skip'] as $name) {
        file_put_contents("$dir/$name.html", $page('Skip-Test', '', '<div id="box" style="margin-top:2000px">Box</div>'));
    }
    $dnt = '<script>Object.defineProperty(Navigator.prototype, "doNotTrack", {get: function () { return "1"; }});</script>';
    file_put_contents("$dir/dnt.html", $page('DNT', '', '<p>Hallo</p>' . $dnt));
    file_put_contents("$dir/dnt-aus.html", $page('DNT aus', ' data-respect-dnt="0"', '<p>Hallo</p>' . $dnt));
    file_put_contents("$dir/rum.html", $page('Opt-out', '', '<div id="box">Box</div><script>window.addEventListener("load",function(){setTimeout(function(){document.body.setAttribute("data-url",location.pathname+location.search+location.hash);},300);});</script>'));
    // Drei Formulare: Normal gesendet; Pflichtfeld leer (wird nicht gesendet); Knopf mit eigenem Namen.
    file_put_contents("$dir/formular.html", $page('Formular', '', '<form id="kontakt"><input name="a" value="x"><button id="b1">Senden</button></form>'
        . '<form id="leer"><input name="b" required><button id="b2">Leer senden</button></form>'
        . '<form id="anfrage"><input name="c" value="x"><button id="b3" data-track-event="Anfrage-Knopf">Anfragen</button></form>'
        . '<script>document.addEventListener("submit",function(e){e.preventDefault();});'
        . 'window.addEventListener("load",function(){setTimeout(function(){["b1","b2","b3"].forEach(function(id,i){setTimeout(function(){document.getElementById(id).click();},i*150);});},200);});</script>'));
    // Uhr zum Vorspulen: Date.now() lässt sich verstellen, der 30-Sekunden-Takt des Herzschlags wird von Hand
    // ausgelöst. qcGo(Minuten) spult in Schritten von vier Minuten vor und lässt nach jedem Schritt den Takt laufen.
    $clock = '<script>var qcOff=0,qcReal=Date.now.bind(Date),qcBeats=[],qcSet=window.setInterval;Date.now=function(){return qcReal()+qcOff;};'
        . 'window.setInterval=function(fn,ms){if(ms===30000){qcBeats.push(fn);return 0;}return qcSet.apply(window,arguments);};'
        . 'function qcGo(min,each){for(var i=4;i<=min;i+=4){qcOff+=240000;if(each)each(i);qcBeats.forEach(function(f){f();});}}'
        . 'function qcUse(){window.dispatchEvent(new Event("wheel"));}'
        . 'function qcRun(fn){window.addEventListener("load",function(){setTimeout(fn,300);});}</script>';
    // 80 Minuten lesen, alle 12 Minuten scrollen, dann die Seite schließen.
    file_put_contents("$dir/lesen.html", $page('Lesen', '', '<p>Langer Text</p>' . $clock
        . '<script>qcRun(function(){qcGo(80,function(m){if(m%12===0)qcUse();});window.dispatchEvent(new Event("pagehide"));});</script>'));
    // 80 Minuten offen, nie bedient, dann wieder scrollen und vier Minuten später schließen.
    file_put_contents("$dir/still.html", $page('Still', '', '<p>Offen gelassen</p>' . $clock
        . '<script>qcRun(function(){qcGo(80);qcUse();qcGo(4);window.dispatchEvent(new Event("pagehide"));});</script>'));
    // 80 Minuten offen, nie bedient, dann geschlossen.
    file_put_contents("$dir/weg.html", $page('Weg', '', '<p>Offen gelassen</p>' . $clock
        . '<script>qcRun(function(){qcGo(80);window.dispatchEvent(new Event("pagehide"));});</script>'));
    file_put_contents("$dir/gpc.html", $page('GPC', '', '<p>Hallo</p><script>Object.defineProperty(Navigator.prototype, "globalPrivacyControl", {get: function () { return true; }});</script>'));
    // Wie eine Web-App mit Ankern als Adressen: Liest den Anker sofort (vor dem Tracker) und bei hashchange.
    file_put_contents("$dir/skip-app.html", $page('Skip-App', '', '<div id="box" style="margin-top:2000px">Box</div>'
        . '<script>var seen = [location.hash]; window.addEventListener("hashchange", function () { seen.push(location.hash); });'
        . 'window.addEventListener("load", function () { setTimeout(function () { document.body.setAttribute("data-app", seen[seen.length - 1]); }, 300); });</script>'));
}

// ---------------------------------------------------------------------------
// Nachbauten der WordPress-Funktionen, die das Plugin benutzt (nur für den Bereich „WordPress-Plugin“).
// ---------------------------------------------------------------------------
function add_action($hook, $fn, $prio = 10, $args = 1) { $GLOBALS['qc_wp_hooks'][$hook][] = $fn; }
function add_filter($hook, $fn, $prio = 10, $args = 1) { $GLOBALS['qc_wp_hooks'][$hook][] = $fn; }
function plugin_basename($file) { return 'quietcount/' . basename($file); }
function plugins_url($path, $file) { return $GLOBALS['qc_wp']['home'] . '/wp-content/plugins/quietcount/' . $path; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function home_url($path = '') { return $GLOBALS['qc_wp']['home'] . $path; }
function site_url($path = '') { return $GLOBALS['qc_wp']['home'] . $path; }
function admin_url($path = '') { return $GLOBALS['qc_wp']['home'] . '/wp-admin/' . $path; }
function trailingslashit($s) { return rtrim($s, '/\\') . '/'; }
function get_option($name, $default = false) { return $GLOBALS['qc_wp']['options'][$name] ?? $default; }
function update_option($name, $value) { $GLOBALS['qc_wp']['options'][$name] = $value; return true; }
function get_transient($key) { return $GLOBALS['qc_wp']['transients'][$key] ?? false; }
function set_transient($key, $value, $ttl = 0) { $GLOBALS['qc_wp']['transients'][$key] = $value; return true; }
function delete_transient($key) { unset($GLOBALS['qc_wp']['transients'][$key]); return true; }
function get_site_transient($key) { return get_transient('site_' . $key); }
function set_site_transient($key, $value, $ttl = 0) { return set_transient('site_' . $key, $value); }
function wp_timezone_string() { return 'Europe/Vienna'; }
function is_wp_error($x) { return false; }
// Anfragen an GitHub beantwortet der Test selbst; alles andere geht wirklich an den Testserver.
function wp_remote_get($url, $args = []) {
    $GLOBALS['qc_wp']['calls'][] = $url;
    if (strpos($url, 'https://api.github.com/') === 0) {
        return ['code' => $GLOBALS['qc_wp']['release'] === '' ? 503 : 200, 'body' => $GLOBALS['qc_wp']['release']];
    }
    $headers = [];
    foreach ((array)($args['headers'] ?? []) as $k => $v) $headers[] = "$k: $v";
    $body = @file_get_contents($url, false, stream_context_create(['http' => ['header' => implode("\r\n", $headers), 'ignore_errors' => true, 'timeout' => 10]]));
    $head = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    return ['code' => preg_match('#^HTTP/\S+ (\d+)#', (string)($head[0] ?? ''), $m) ? (int)$m[1] : 0, 'body' => (string)$body];
}
function wp_remote_head($url, $args = []) { return wp_remote_get($url, $args); }
function wp_remote_retrieve_response_code($res) { return $res['code']; }
function wp_remote_retrieve_body($res) { return $res['body']; }
function download_url($url, $timeout = 300) {
    $tmp = tempnam(sys_get_temp_dir(), 'qcwp');
    copy($GLOBALS['qc_wp']['zip'], $tmp);
    return $tmp;
}
function current_user_can($cap) { return true; }
function get_current_user_id() { return 1; }
function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function esc_url($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function settings_errors() {}
function settings_fields($group) { echo '<input type="hidden" name="option_page" value="' . esc_attr($group) . '">'; }
function submit_button($text) { echo '<button type="submit">' . esc_html($text) . '</button>'; }
function wp_nonce_field($action) { echo '<input type="hidden" name="_wpnonce" value="test">'; }
function checked($on) { if ($on) echo 'checked'; }
function human_time_diff($from, $to) { return max(1, (int)round(($to - $from) / 60)) . ' Min.'; }
function number_format_i18n($n) { return number_format((float)$n, 0, ',', '.'); }
