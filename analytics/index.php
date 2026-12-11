<?php
// Ordneraufruf /analytics/ führt zum Dashboard.
// Rückfall für Server, auf denen die Weiterleitung in der .htaccess nicht greift
// (z. B. ohne mod_rewrite oder mit anderer Behandlung von Ordneraufrufen).
require __DIR__ . '/pages.php';

$query = isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '';
header('Location: ' . quietcount_page_url('dashboard', $query), true, 302);
exit;
