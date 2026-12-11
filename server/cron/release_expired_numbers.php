<?php
// Run every 5 minutes:  */5 * * * * php /path/to/booster/server/cron/release_expired_numbers.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../twilio.php';

$tw  = new TwilioClient();
$res = $connection->query("SELECT id, twilio_sid FROM virtual_numbers WHERE status='active' AND expires_at < NOW() LIMIT 50");
while ($n = $res->fetch_assoc()) {
    try {
        if ($tw->release($n['twilio_sid'])) $connection->query("UPDATE virtual_numbers SET status='expired' WHERE id=" . (int)$n['id']);
    } catch (Throwable $e) { error_log('release failed for ' . $n['id'] . ': ' . $e->getMessage()); }
}
