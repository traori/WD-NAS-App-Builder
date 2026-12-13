<?php
// Read-only management endpoint. Never runs original vendor controller as root.
require __DIR__.'/manage_helpers.php';
manage_require_admin('clamav-ex4100');
header('Cache-Control: no-store');
$action = $_GET['action'] ?? 'status';
if ($action !== 'status') {
    manage_fail(400, 'Unsupported action');
}
$app = dirname(__DIR__);
$bin = $app.'/binaries/bin/clamscan';
$apps = dirname($app);
$db = $apps.'/_clamav-ex4100/db';
function wdclam_vdb(string $file): string {
    if (!is_file($file)) return '';
    $h = @file_get_contents($file, false, null, 0, 512);
    if (!is_string($h) || strpos($h, 'ClamAV-VDB:') !== 0) return '';
    $parts = explode(':', $h);
    return isset($parts[2]) ? preg_replace('/[^0-9]/', '', $parts[2]) : '';
}
$revs = [];
foreach (['main.cvd', 'daily.cvd', 'daily.cld', 'bytecode.cvd'] as $name) {
    $v = wdclam_vdb($db.'/'.$name);
    if ($v !== '') $revs[] = $name.' #'.$v;
}
manage_json([
  'engine' => is_file($bin) ? 'Candidate ARMv7 1.5.5 (untested)' : 'Not installed',
  'database' => count($revs) ? implode(' · ', $revs) : 'No independent database yet',
  'validated' => false,
  'message' => 'Separate candidate installation. Original WD service and UI are unchanged.',
]);
