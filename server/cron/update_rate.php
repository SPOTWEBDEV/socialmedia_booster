<?php
// Run once a day (any time; 3am is fine):  0 3 * * * php /path/to/booster/server/cron/update_rate.php
// Without cron the rate still refreshes by itself, on the first visit after 24 hours. This just makes it predictable.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../currency.php';

$s = fx_settings($connection, true);
if ($s['fx_mode'] !== 'auto') { echo "Auto-update is off (manual rate). Nothing to do.\n"; exit; }
$r = fx_refresh($connection, false);
echo ($r['ok'] ? 'OK: ' : 'FAILED: ') . $r['message'] . (isset($r['rate']) ? ' New rate: ' . $r['rate'] : '') . "\n";
