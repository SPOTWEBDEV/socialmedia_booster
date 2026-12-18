<?php
// Run every minute:  * * * * * php /path/to/booster/server/cron/expire_numbers.php
// Numbers whose wait time is over: keep the code if one arrived, otherwise cancel at SMS-Man and refund the customer.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../paginate.php';
require_once __DIR__ . '/../numbers_lib.php';

if (!SmsManClient::configured()) exit;
$sm   = new SmsManClient();
$rows = db_all($connection, "SELECT id, user_id, request_id, price_usd, status, expires_at, 1 AS is_expired FROM virtual_numbers WHERE status = 'waiting' AND expires_at < NOW() ORDER BY expires_at ASC LIMIT 100");
foreach ($rows as $r) {
    try { nl_refresh($connection, $sm, $r); } catch (Throwable $e) { app_log_exception($e, 'numbers', ['stage' => 'cron expire', 'number_id' => $r['id']]); }
}
