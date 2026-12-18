<?php
require_once __DIR__ . '/lib.php';
// Kurzfassung für das WordPress-Plugin auf demselben Server (siehe analytics_summary_valid).
if (isset($_GET['summary'])) {
    if (!analytics_summary_valid($_SERVER['HTTP_X_QUIETCOUNT_SIGNATURE'] ?? '')) {
        analytics_json_response(['error' => 'not_authenticated'], 401);
    }
    analytics_json_response(analytics_summary());
}
// Wochenbericht über einen echten Cronjob (optional): Sendet nur, wenn ein Bericht fällig ist.
if (isset($_GET['report'])) {
    if (!analytics_report_cron_valid($_GET['key'] ?? '')) {
        analytics_json_response(['error' => 'not_authenticated'], 401);
    }
    $due = analytics_report_due() !== null;
    analytics_json_response(['due' => $due, 'sent' => $due && analytics_report_maybe_send()]);
}
// Angemeldet oder über einen gültigen Teilen-Link (nur lesen).
if (!analytics_is_logged_in() && !analytics_share_valid($_GET['share'] ?? '')) {
    analytics_json_response(['error' => 'not_authenticated'], 401);
}
analytics_apply_retention();

$tz = isset($_GET['tz']) && preg_match('/^[A-Za-z_\/]+$/', $_GET['tz']) ? $_GET['tz'] : analytics_config('DASHBOARD_TIMEZONE', 'UTC');
$zone = @timezone_open($tz) ?: timezone_open('UTC');

$defaultRange = (string) analytics_config('DASHBOARD_DEFAULT_DAYS', 7);
$days = $defaultRange === '24h' ? 1 : (int) $defaultRange;
$nowLocal = new DateTimeImmutable('now', $zone);
$defaultTo = $nowLocal->format('Y-m-d');
$defaultFrom = $nowLocal->modify('-' . max(0, $days - 1) . ' days')->format('Y-m-d');
$from = isset($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? $_GET['from'] : $defaultFrom;
$to = isset($_GET['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']) ? $_GET['to'] : $defaultTo;

$hasExplicitRange = isset($_GET['from']) || isset($_GET['to']);
$hours = isset($_GET['hours']) ? (int) $_GET['hours'] : ((!$hasExplicitRange && $defaultRange === '24h') ? 24 : 0);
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
    analytics_json_response(['error' => 'invalid_range'], 400);
}

@set_time_limit(120);

$singleDayRange = $hours !== 24 && $from === $to;
$seriesMode = ($hours === 24 || $singleDayRange) ? 'hour' : 'day';

$filters = analytics_filters_from_request($_GET);
$goals = analytics_goals();

// Events werden gestreamt statt komplett geladen; abgeschlossene Monate und Tage kommen aus dem Zwischenspeicher.
$stats = analytics_stats_output(analytics_stats_for_range($fromTs, $toTs, $tz, $seriesMode, $filters, $goals), $fromTs, $toTs, false, $tz, $seriesMode, $goals);
$demoStats = function ($seed) use ($fromTs, $toTs, $tz, $seriesMode, $filters, $goals) {
    $events = analytics_demo_events($fromTs, $toTs, $seed);
    // Ausgeblendete Länder gelten auch hier, damit man das Ausblenden mit Beispieldaten ausprobieren kann.
    $excluded = analytics_excluded_countries();
    if ($excluded) $events = iterator_to_array(analytics_without_countries($events, $excluded), false);
    usort($events, function ($a, $b) { return strcmp($a['ts'], $b['ts']); });
    if ($filters) $events = analytics_filter_by_sessions($events, analytics_filter_session_ids($events, $filters, $goals, $tz));
    return analytics_build_stats($events, $fromTs, $toTs, true, $tz, $seriesMode, $goals);
};
if ((int)$stats['kpis']['pageviews'] === 0 && analytics_config('DEMO_WHEN_EMPTY', true) && !analytics_has_real_events()) {
    $stats = $demoStats(23);
}
// Noch nie ein Besuch gespeichert (frische Installation ohne Demo-Daten): Das Dashboard zeigt dann eine Anleitung.
$stats['first_run'] = empty($stats['demo']) && (int)$stats['kpis']['pageviews'] === 0 && !analytics_has_real_events();
$stats['filters'] = (object)$filters;
$stats['excluded_countries'] = analytics_excluded_countries_info();
// Notizen nur für Angemeldete, nicht im Teilen-Link.
$stats['notes'] = analytics_is_logged_in() ? analytics_notes_between((new DateTimeImmutable('@' . $fromTs))->setTimezone($zone)->format('Y-m-d'), (new DateTimeImmutable('@' . $toTs))->setTimezone($zone)->format('Y-m-d')) : [];
$stats['notes_editable'] = analytics_is_logged_in();

// Vorzeitraum gleicher Länge direkt davor, für "+12 % gegenüber vorher" an den Kennzahlen.
// Ohne Daten im Vorzeitraum (z. B. kurz nach der Installation) gibt es keinen Vergleich.
$stats['previous'] = null;
{
    if ($hours === 24) {
        $prevToTs = $fromTs - 1;
        $prevFromTs = $prevToTs - 86399;
        $prevFrom = $prevTo = null;
    } else {
        $dayCount = (int)$fromDt->diff($toDt)->days + 1;
        $prevFromDt = $fromDt->modify('-' . $dayCount . ' days');
        $prevToDt = $fromDt->modify('-1 second');
        $prevFromTs = $prevFromDt->getTimestamp();
        $prevToTs = $prevToDt->getTimestamp();
        $prevFrom = $prevFromDt->format('Y-m-d');
        $prevTo = $prevToDt->format('Y-m-d');
    }
    if (!empty($stats['demo'])) {
        // Demo-Modus: Vergleichswerte aus einer zweiten Beispielreihe (anderer Zufallswert) über
        // denselben Zeitraum, denn Beispieldaten gibt es nur für die letzten Wochen.
        $prevStats = $demoStats(41);
    } else {
        $prevStats = analytics_stats_output(analytics_stats_for_range($prevFromTs, $prevToTs, $tz, $seriesMode, $filters, $goals), $prevFromTs, $prevToTs, false, $tz, $seriesMode, $goals);
    }
    if ((int)$prevStats['kpis']['pageviews'] > 0) {
        $keep = ['visitors', 'sessions', 'pageviews', 'avg_duration', 'bounce_rate', 'pages_per_session', 'avg_load_time', 'events', 'errors', 'avg_scroll_depth'];
        $stats['previous'] = [
            'from' => $prevFrom,
            'to' => $prevTo,
            'hours' => $hours === 24 ? 24 : 0,
            'kpis' => array_intersect_key($prevStats['kpis'], array_flip($keep)),
            'goals' => array_map(function ($g) { return $g['conversions']; }, $prevStats['goals']),
        ];
    }
    unset($prevStats);
}
analytics_json_response($stats);
?>
