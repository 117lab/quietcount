<?php
require_once __DIR__ . '/lib.php';
analytics_require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    analytics_json_response(['error' => 'method_not_allowed'], 405);
}

$error = '';
$backup = analytics_create_backup($error);
if ($backup === null) {
    analytics_json_response(['error' => $error], 500);
}
if ($backup['files'] === 0) {
    analytics_json_response(['error' => 'no_data_files_found'], 400);
}

analytics_json_response([
    'success' => true,
    'file' => $backup['file'],
    'files' => $backup['files'],
    'size' => $backup['size'],
]);
?>
