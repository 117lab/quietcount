<?php
require_once __DIR__ . '/lib.php';
analytics_auth_start();
if (!analytics_is_logged_in()) {
    http_response_code(401);
    echo 'Not authenticated';
    exit;
}

$tz = isset($_GET['tz']) && preg_match('/^[A-Za-z_\/]+$/', $_GET['tz']) ? $_GET['tz'] : analytics_config('DASHBOARD_TIMEZONE', 'UTC');
$zone = @timezone_open($tz) ?: timezone_open('UTC');
$nowLocal = new DateTimeImmutable('now', $zone);
$from = isset($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? $_GET['from'] : $nowLocal->modify('-29 days')->format('Y-m-d');
$to = isset($_GET['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']) ? $_GET['to'] : $nowLocal->format('Y-m-d');
$hours = isset($_GET['hours']) ? (int) $_GET['hours'] : 0;

if ($hours === 24) {
    $toTs = time();
    $fromTs = $toTs - 86400;
} else {
    $fromDt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $from . ' 00:00:00', $zone);
    $toDt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $to . ' 23:59:59', $zone);
    $fromTs = $fromDt ? $fromDt->getTimestamp() : false;
    $toTs = $toDt ? $toDt->getTimestamp() : false;
}
if ($fromTs === false || $toTs === false || $fromTs > $toTs) {
    http_response_code(400);
    echo 'Invalid date range';
    exit;
}

@set_time_limit(300);
// Aktive Filter aus dem Dashboard gelten auch für den Export.
$filters = analytics_filters_from_request($_GET);
if (@timezone_open($tz)) date_default_timezone_set($tz);
$events = analytics_filtered_events($fromTs, $toTs, $filters, analytics_goals(), $tz);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="analytics-export-' . $from . '-bis-' . $to . '.csv"');
$out = fopen('php://output', 'w');
// Kennung für UTF-8 am Dateianfang, damit Excel Umlaute richtig anzeigt.
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Zeit', 'Typ', 'Seite', 'Titel', 'Quelle', 'Referrer Domain', 'Land', 'Region', 'Stadt', 'Device', 'Browser', 'OS', 'Sprache', 'Screen', 'UTM Source', 'UTM Medium', 'UTM Campaign', 'Dauer Sekunden', 'Scroll Prozent', 'Load ms', 'Event Name', 'Error', 'Suche'], ';', '"', '\\');
$safe = function ($v) {
    $v = is_scalar($v) ? (string)$v : '';
    if ($v !== '' && preg_match('/^[=+\-@]/', $v)) $v = "'" . $v;
    return $v;
};
// Technische Signale (Herzschläge alle 30 Sekunden, Messwerte) machen den Großteil der Zeilen aus
// und stehen nicht für eine Handlung. Sie werden nicht ausgegeben; die Ladezeit aus den Messwerten
// landet in der Zeile des zugehörigen Seitenaufrufs. Dafür warten Zeilen kurz in einer Schlange.
const EXPORT_PERF_WAIT = 120;
const EXPORT_LOAD_COL = 19;
$queue = [];
$seq = 0;
$waiting = [];
$flush = function ($beforeTs) use (&$queue, &$waiting, $out) {
    while ($queue) {
        $k = array_key_first($queue);
        if ($beforeTs !== null && $queue[$k]['t'] >= $beforeTs) break;
        fputcsv($out, $queue[$k]['row'], ';', '"', '\\');
        if (($waiting[$queue[$k]['sid']] ?? null) === $k) unset($waiting[$queue[$k]['sid']]);
        unset($queue[$k]);
    }
};
foreach ($events as $e) {
    $type = $e['type'] ?? '';
    if ($type === 'heartbeat') continue;
    $t = (int)($e['_t'] ?? 0);
    $sid = (string)($e['_sid'] ?? ($e['session_hash'] ?? ''));
    if ($type === 'perf') {
        $load = $e['metrics']['load_time'] ?? null;
        $i = $waiting[$sid] ?? null;
        if ($i !== null && isset($queue[$i]) && is_numeric($load) && ($queue[$i]['path'] === ($e['path'] ?? ''))) {
            $queue[$i]['row'][EXPORT_LOAD_COL] = $safe($load);
            unset($waiting[$sid]);
        }
        continue;
    }
    $rawPath = (string)($e['path'] ?? '');
    $e = analytics_clean_stored_event($e);
    $row = [
        // Uhrzeit in der Zeitzone des Dashboards, in einer Schreibweise, die Excel als Datum erkennt.
        $t > 0 ? date('Y-m-d H:i:s', $t) : $safe($e['ts'] ?? ''),
        $safe($type),
        $safe($e['path'] ?? ''),
        $safe($e['title'] ?? ''),
        $safe($e['source_name'] ?? ''),
        $safe($e['referrer_domain'] ?? ''),
        $safe($e['geo']['country'] ?? ''),
        $safe($e['geo']['region'] ?? ''),
        $safe($e['geo']['city'] ?? ''),
        $safe($e['device'] ?? ''),
        $safe($e['browser'] ?? ''),
        $safe($e['os'] ?? ''),
        $safe($e['client']['language'] ?? ''),
        $safe($e['client']['screen'] ?? ''),
        $safe($e['utm']['source'] ?? ''),
        $safe($e['utm']['medium'] ?? ''),
        $safe($e['utm']['campaign'] ?? ''),
        $safe($e['metrics']['duration'] ?? ''),
        $safe($e['metrics']['scroll_depth'] ?? ''),
        $safe($e['metrics']['load_time'] ?? ''),
        $safe($e['event']['name'] ?? ''),
        $safe($e['error']['message'] ?? ''),
        $safe($type === 'pageview' && analytics_site_search_enabled() ? analytics_event_search_term(array_merge($e, ['path' => $rawPath])) : ''),
    ];
    $queue[++$seq] = ['t' => $t, 'row' => $row, 'sid' => $sid, 'path' => $rawPath];
    if ($type === 'pageview' && $sid !== '' && $row[EXPORT_LOAD_COL] === '') $waiting[$sid] = $seq;
    $flush($t - EXPORT_PERF_WAIT);
}
$flush(null);
fclose($out);
exit;
?>
