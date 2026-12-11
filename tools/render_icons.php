<?php
// Zeichnet das App-Icon (ein "Q" als Ringdiagramm) mit GD in allen Größen (überabgetastet für weiche Kanten).
// Aufruf: php tools/render_icons.php analytics/assets   (benötigt PHP mit GD, z. B. aus MAMP)
// Nicht auf den Server hochladen; liegt bewusst außerhalb von analytics/.
$out = rtrim($argv[1], '/');

// Formen im 100er-Raster, identisch zu assets/app-icon.svg.
// circle: cx, cy, r | pie: cx, cy, r, Startwinkel, Endwinkel (0 = 3 Uhr, im Uhrzeigersinn) | line: x1, y1, x2, y2, Breite (runde Enden)
$full = [
    ['rrect', 0, 0, 100, 100, 22, '0b1f3a', 1.0],
    ['circle', 46, 46, 29, 'ffffff', 1.0],
    ['pie', 46, 46, 29, 270, 345, 'f5b941', 1.0],
    ['circle', 46, 46, 18, '0b1f3a', 1.0],
    ['line', 58, 63, 78, 77, 11, 'ffffff', 1.0],
];
// iOS rundet selbst ab und füllt Transparenz schwarz: volles Quadrat ohne Rundung.
$apple = $full;
$apple[0][5] = 0;
// Vereinfachte Fassung für 16/32 px: kräftigerer Ring, größeres Segment, weniger Rand.
$small = [
    ['rrect', 0, 0, 100, 100, 20, '0b1f3a', 1.0],
    ['circle', 46, 46, 32, 'ffffff', 1.0],
    ['pie', 46, 46, 32, 260, 350, 'f5b941', 1.0],
    ['circle', 46, 46, 17, '0b1f3a', 1.0],
    ['line', 59, 65, 81, 80, 15, 'ffffff', 1.0],
];

// Maskierbar (Android): volle Fläche ohne Rundung, Motiv auf 70 % verkleinert in die sichere Mitte,
// damit runde oder abgerundete Masken des Systems nichts vom "Q" abschneiden.
$maskable = [['rrect', 0, 0, 100, 100, 0, '0b1f3a', 1.0]];
foreach (array_slice($full, 1) as $s) {
    $k = 0.7;
    $m = function ($v) use ($k) { return 50 + ($v - 50) * $k; };
    if ($s[0] === 'circle') { $s[1] = $m($s[1]); $s[2] = $m($s[2]); $s[3] *= $k; }
    elseif ($s[0] === 'pie') { $s[1] = $m($s[1]); $s[2] = $m($s[2]); $s[3] *= $k; }
    elseif ($s[0] === 'line') { $s[1] = $m($s[1]); $s[2] = $m($s[2]); $s[3] = $m($s[3]); $s[4] = $m($s[4]); $s[5] *= $k; }
    $maskable[] = $s;
}

function color($img, $hex, $opacity) {
    $alpha = (int)round(127 * (1 - $opacity));
    return imagecolorallocatealpha($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), $alpha);
}

function render($shapes, $size) {
    $k = max(4, intdiv(2048, $size));
    $S = $size * $k;
    $u = $S / 100;
    $img = imagecreatetruecolor($S, $S);
    imagesavealpha($img, true);
    imagealphablending($img, false);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagealphablending($img, true);
    foreach ($shapes as $s) {
        if ($s[0] === 'pie') {
            [, $cx, $cy, $r, $from, $to, $hex, $op] = $s;
            $d = (int)round(2 * $r * $u);
            imagefilledarc($img, (int)round($cx * $u), (int)round($cy * $u), $d, $d, $from, $to, color($img, $hex, $op), IMG_ARC_PIE);
            continue;
        }
        if ($s[0] === 'line') {
            [, $x1, $y1, $x2, $y2, $w, $hex, $op] = $s;
            $c = color($img, $hex, $op);
            $len = hypot($x2 - $x1, $y2 - $y1);
            $nx = -($y2 - $y1) / $len * $w / 2; $ny = ($x2 - $x1) / $len * $w / 2;
            $pts = [($x1 + $nx) * $u, ($y1 + $ny) * $u, ($x2 + $nx) * $u, ($y2 + $ny) * $u, ($x2 - $nx) * $u, ($y2 - $ny) * $u, ($x1 - $nx) * $u, ($y1 - $ny) * $u];
            imagefilledpolygon($img, array_map('intval', array_map('round', $pts)), $c);
            $d = (int)round($w * $u);
            imagefilledellipse($img, (int)round($x1 * $u), (int)round($y1 * $u), $d, $d, $c);
            imagefilledellipse($img, (int)round($x2 * $u), (int)round($y2 * $u), $d, $d, $c);
            continue;
        }
        if ($s[0] === 'circle') {
            [, $cx, $cy, $r, $hex, $op] = $s;
            imagefilledellipse($img, (int)round($cx * $u), (int)round($cy * $u), (int)round(2 * $r * $u), (int)round(2 * $r * $u), color($img, $hex, $op));
            continue;
        }
        [, $x, $y, $w, $h, $r, $hex, $op] = $s;
        $c = color($img, $hex, $op);
        $x1 = $x * $u; $y1 = $y * $u; $x2 = ($x + $w) * $u - 1; $y2 = ($y + $h) * $u - 1; $rr = $r * $u;
        // Abgerundetes Rechteck: zwei Rechtecke + vier Viertelkreise (deckend, daher keine Doppel-Überlagerung nötig).
        imagefilledrectangle($img, (int)round($x1 + $rr), (int)round($y1), (int)round($x2 - $rr), (int)round($y2), $c);
        imagefilledrectangle($img, (int)round($x1), (int)round($y1 + $rr), (int)round($x1 + $rr) - 1, (int)round($y2 - $rr), $c);
        imagefilledrectangle($img, (int)round($x2 - $rr) + 1, (int)round($y1 + $rr), (int)round($x2), (int)round($y2 - $rr), $c);
        $d = (int)round(2 * $rr);
        imagefilledarc($img, (int)round($x1 + $rr), (int)round($y1 + $rr), $d, $d, 180, 270, $c, IMG_ARC_PIE);
        imagefilledarc($img, (int)round($x2 - $rr), (int)round($y1 + $rr), $d, $d, 270, 360, $c, IMG_ARC_PIE);
        imagefilledarc($img, (int)round($x1 + $rr), (int)round($y2 - $rr), $d, $d, 90, 180, $c, IMG_ARC_PIE);
        imagefilledarc($img, (int)round($x2 - $rr), (int)round($y2 - $rr), $d, $d, 0, 90, $c, IMG_ARC_PIE);
    }
    $dst = imagecreatetruecolor($size, $size);
    imagesavealpha($dst, true);
    imagealphablending($dst, false);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $size, $size, $S, $S);
    return $dst;
}

function png_bytes($img) {
    ob_start();
    imagepng($img, null, 9);
    return ob_get_clean();
}

$targets = [
    'app-icon-16.png' => 16, 'favicon-16x16.png' => 16,
    'app-icon-32.png' => 32, 'favicon-32x32.png' => 32,
    'app-icon-48.png' => 48, 'app-icon-64.png' => 64, 'app-icon-96.png' => 96,
    'app-icon-180.png' => 180,
    'app-icon-192.png' => 192, 'app-icon-512.png' => 512, 'app-icon.png' => 512,
];
$png = [];
foreach ($targets as $name => $size) {
    if (!isset($png[$size])) $png[$size] = png_bytes(render($size <= 32 ? $small : $full, $size));
    file_put_contents("$out/$name", $png[$size]);
    echo "$name ($size px, " . strlen($png[$size]) . " Bytes)\n";
}

file_put_contents("$out/apple-touch-icon.png", png_bytes(render($apple, 180)));
echo "apple-touch-icon.png (180 px, ohne Rundung)\n";

foreach ([192, 512] as $size) {
    file_put_contents("$out/app-icon-maskable-$size.png", png_bytes(render($maskable, $size)));
    echo "app-icon-maskable-$size.png ($size px, maskierbar)\n";
}

// favicon.ico mit 16, 32 und 48 px (PNG-komprimierte Einträge, von allen aktuellen Browsern unterstützt).
$sizes = [16, 32, 48];
$ico = pack('vvv', 0, 1, count($sizes));
$offset = 6 + 16 * count($sizes);
$data = '';
foreach ($sizes as $s) {
    $bytes = $png[$s];
    $ico .= pack('CCCCvvVV', $s, $s, 0, 0, 1, 32, strlen($bytes), $offset);
    $offset += strlen($bytes);
    $data .= $bytes;
}
file_put_contents("$out/favicon.ico", $ico . $data);
echo "favicon.ico (16/32/48 px, " . strlen($ico . $data) . " Bytes)\n";
