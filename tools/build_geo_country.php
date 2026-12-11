<?php
// Baut die lokale Laender-Datenbank fuer QuietCount aus der freien DB-IP-Liste
// "IP to Country Lite" (CSV, Lizenz CC BY 4.0, https://db-ip.com).
//
//   php tools/build_geo_country.php dbip-country-lite-2026-12.csv.gz
//
// Ergebnis:
//   analytics/geo/country.bin     sortierte IP-Bereiche mit Laendercode (binaer, per Binaersuche lesbar)
//   analytics/geo/countries.json  Laendercode -> englischer Name (Speicherung) und deutscher Name (Anzeige), Quelle und Stand
//
// Aufbau von country.bin:
//   "QCG1", uint32 BE Anzahl IPv4-Eintraege, uint32 BE Anzahl IPv6-Eintraege,
//   IPv4: je 4 Byte Bereichsanfang + 2 Byte Laendercode,
//   IPv6: je 8 Byte Bereichsanfang (/64-Praefix) + 2 Byte Laendercode.
//   Ein Eintrag gilt bis zum naechsten; Luecken stehen als "--" (unbekannt) drin.

declare(strict_types=1);

if ($argc < 2) {
    fwrite(STDERR, "Aufruf: php tools/build_geo_country.php <dbip-country-lite-YYYY-MM.csv[.gz]>\n");
    exit(1);
}
$source = $argv[1];
if (!is_file($source)) {
    fwrite(STDERR, "Datei nicht gefunden: $source\n");
    exit(1);
}
if (!class_exists('Locale')) {
    fwrite(STDERR, "Die PHP-Erweiterung intl wird fuer die Laendernamen benoetigt.\n");
    exit(1);
}

$outDir = dirname(__DIR__) . '/analytics/geo';
if (!is_dir($outDir) && !mkdir($outDir, 0755, true)) {
    fwrite(STDERR, "Ordner konnte nicht angelegt werden: $outDir\n");
    exit(1);
}

// Binaerstring um 1 erhoehen; liefert null bei Ueberlauf (Ende des Adressraums).
function inc_bin(string $b): ?string {
    for ($i = strlen($b) - 1; $i >= 0; $i--) {
        $c = ord($b[$i]);
        if ($c < 255) {
            $b[$i] = chr($c + 1);
            return $b;
        }
        $b[$i] = "\0";
    }
    return null;
}

$fh = substr($source, -3) === '.gz' ? gzopen($source, 'rb') : fopen($source, 'rb');
if (!$fh) {
    fwrite(STDERR, "Datei konnte nicht geoeffnet werden.\n");
    exit(1);
}
$read = substr($source, -3) === '.gz' ? 'gzgets' : 'fgets';

$ranges = [4 => [], 6 => []];
$codes = [];
while (($line = $read($fh)) !== false) {
    $cols = str_getcsv(trim($line), ',', '"', '');
    if (count($cols) < 3) continue;
    $start = @inet_pton(trim($cols[0]));
    $end = @inet_pton(trim($cols[1]));
    $cc = strtoupper(trim($cols[2]));
    if ($start === false || $end === false || strlen($start) !== strlen($end)) continue;
    if (!preg_match('/^[A-Z]{2}$/', $cc) || $cc === 'ZZ') $cc = '--';
    if (strlen($start) === 16) {
        $ranges[6][] = [substr($start, 0, 8), substr($end, 0, 8), $cc];
    } else {
        $ranges[4][] = [$start, $end, $cc];
    }
    if ($cc !== '--') $codes[$cc] = true;
}
substr($source, -3) === '.gz' ? gzclose($fh) : fclose($fh);

// Sortieren, Luecken als "--" fuellen, Nachbarn mit gleichem Land zusammenfassen.
function compact_ranges(array $list, int $width): array {
    usort($list, function ($a, $b) { return strcmp($a[0], $b[0]); });
    $out = [];
    $next = str_repeat("\0", $width); // erste noch nicht abgedeckte Adresse
    foreach ($list as $r) {
        [$start, $end, $cc] = $r;
        if ($next === null) break;
        if (strcmp($end, $next) < 0) continue;          // komplett schon abgedeckt
        if (strcmp($start, $next) < 0) $start = $next;  // Ueberlappung abschneiden
        if (strcmp($start, $next) > 0) {
            if (!$out || end($out)[1] !== '--') $out[] = [$next, '--'];
        }
        if (!$out || end($out)[1] !== $cc) $out[] = [$start, $cc];
        $next = inc_bin($end);
    }
    if ($next !== null && (!$out || end($out)[1] !== '--')) $out[] = [$next, '--'];
    if (!$out) $out[] = [str_repeat("\0", $width), '--'];
    return $out;
}

$v4 = compact_ranges($ranges[4], 4);
$v6 = compact_ranges($ranges[6], 8);

$bin = 'QCG1' . pack('N', count($v4)) . pack('N', count($v6));
foreach ($v4 as $r) $bin .= $r[0] . $r[1];
foreach ($v6 as $r) $bin .= $r[0] . $r[1];

$names = [];
$namesDe = [];
ksort($codes);
foreach (array_keys($codes) as $cc) {
    $name = Locale::getDisplayRegion('-' . $cc, 'en');
    $names[$cc] = ($name !== '' && $name !== $cc) ? $name : $cc;
    $de = Locale::getDisplayRegion('-' . $cc, 'de');
    $namesDe[$cc] = ($de !== '' && $de !== $cc) ? $de : $names[$cc];
}

preg_match('/(\d{4}-\d{2})/', basename($source), $m);
$meta = [
    'source' => 'IP to Country Lite by DB-IP',
    'url' => 'https://db-ip.com',
    'license' => 'CC BY 4.0',
    'version' => $m[1] ?? date('Y-m'),
    'countries' => $names,
    'countries_de' => $namesDe,
];

file_put_contents($outDir . '/country.bin', $bin);
file_put_contents($outDir . '/countries.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
if (!is_file($outDir . '/.htaccess')) {
    file_put_contents($outDir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
}

printf("IPv4: %d Bereiche, IPv6: %d Bereiche, %d Laender, %.1f MB\n", count($v4), count($v6), count($names), strlen($bin) / 1048576);
