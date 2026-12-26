<?php
// Sujan Logs Marketplace webhook receiver.
//
// Set this file's address as the Webhook URL in your Sujan dashboard:   https://YOUR-SITE/server/api/sujan_webhook.php
// and paste the webhook secret they give you into Admin > Webhooks (or SUJAN_WEBHOOK_SECRET in .env).
//
// When an order finishes, Sujan POSTs an `order.completed` event signed with HMAC-SHA256 of the raw body. A valid event
// completes the matching order straight away. Every call, accepted or not, is recorded under Admin > Webhooks.
// Opening this address in a browser (GET) just says the endpoint is alive.
ini_set('display_errors', '0');
require_once '../connection.php';
require_once '../accounts_lib.php';

header('Content-Type: application/json');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'POST') { echo json_encode(['ok' => true, 'message' => 'Sujan webhook endpoint is reachable. Sujan sends signed POST requests here.']); exit; }

$raw = (string) file_get_contents('php://input', false, null, 0, 262144);
$ip  = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

function wh_record(mysqli $c, ?string $event, ?string $up, bool $sigOk, string $result, string $detail, string $raw, string $ip): void {
    try {
        $head = substr(app_redact($raw), 0, 1500);   // credentials and secrets are masked before anything is stored
        $st = $c->prepare('INSERT INTO webhook_events (event, upstream_order_id, signature_ok, result, detail, ip, payload_head) VALUES (?,?,?,?,?,?,?)');
        $ok = $sigOk ? 1 : 0; $detail = substr($detail, 0, 255);
        $st->bind_param('ssissss', $event, $up, $ok, $result, $detail, $ip, $head); $st->execute();
    } catch (Throwable $e) { app_log_exception($e, 'webhook', ['stage' => 'record (is migration 008 run?)'], 'warning'); }
}
function wh_reply(int $code, array $body): void { http_response_code($code); echo json_encode($body); exit; }

try {
    $secret = sj_webhook_secret($connection);
    if ($secret === '') {
        app_log('warning', 'webhook', 'Webhook received but no webhook secret is configured', ['ip' => $ip, 'bytes' => strlen($raw)]);
        wh_record($connection, null, null, false, 'not_configured', 'No webhook secret saved. Add it in Admin > Webhooks.', $raw, $ip);
        wh_reply(503, ['received' => false, 'error' => 'webhook secret not configured']);
    }
    [$ok, $headerName] = sj_signature_ok($raw, $secret, $_SERVER);
    if (!$ok) {
        $seen = implode(', ', array_map(fn($k) => substr($k, 5), array_filter(array_keys($_SERVER), fn($k) => strpos($k, 'HTTP_') === 0 && preg_match('/SIGN|HMAC|HASH|SECRET|WEBHOOK|SUJAN|AUTH/i', $k))));
        app_log('warning', 'webhook', 'Webhook rejected: signature does not match', ['ip' => $ip, 'bytes' => strlen($raw), 'signature_like_headers' => $seen]);
        wh_record($connection, null, null, false, 'bad_signature', 'Signature did not match the saved secret. Signature-like headers seen: ' . ($seen ?: 'none'), $raw, $ip);
        wh_reply(401, ['received' => false, 'error' => 'invalid signature']);
    }

    $p = json_decode($raw, true);
    if (!is_array($p)) { wh_record($connection, null, null, true, 'error', 'Body is not JSON', $raw, $ip); wh_reply(400, ['received' => false, 'error' => 'invalid JSON']); }
    $event = (string) ($p['event'] ?? $p['type'] ?? '');
    $d     = sj_order_data($p);
    $up    = (string) ($d['id'] ?? $d['order_id'] ?? '');

    if ($event === 'order.test' || $event === 'webhook.test') {
        wh_record($connection, $event, $up, true, 'test', 'Signed test event accepted (signature header: ' . $headerName . ')', $raw, $ip);
        wh_reply(200, ['received' => true, 'result' => 'test_ok']);
    }
    if ($event !== '' && strpos($event, 'order') !== 0) { wh_record($connection, $event, $up, true, 'ignored', 'Not an order event', $raw, $ip); wh_reply(200, ['received' => true, 'result' => 'ignored']); }
    if ($up === '') { wh_record($connection, $event, null, true, 'error', 'No order id in the payload', $raw, $ip); wh_reply(400, ['received' => false, 'error' => 'no order id']); }

    $st = $connection->prepare('SELECT * FROM account_orders WHERE upstream_order_id = ? LIMIT 1');
    $st->bind_param('s', $up); $st->execute();
    $local = $st->get_result()->fetch_assoc();
    if (!$local) {   // can happen for a moment right after a purchase (our row is saved a split second later); the next page view / cron sync completes it
        app_log('info', 'webhook', "Webhook for supplier order $up matches no order yet", ['event' => $event]);
        wh_record($connection, $event, $up, true, 'unmatched', 'No order on this site has that supplier order id (yet). It will be picked up by the next sync if it is ours.', $raw, $ip);
        wh_reply(200, ['received' => true, 'result' => 'unmatched']);
    }
    $before = $local['status'];
    $after  = acc_apply_remote($connection, $local, $d, new SujanClient(), $p);
    $result = $before === 'completed' ? 'already_completed' : ($after === 'completed' ? 'completed' : ($after === 'failed' ? 'failed' : 'pending'));
    wh_record($connection, $event, $up, true, $result, "Order #{$local['id']} ({$local['public_id']}): $before -> $after", $raw, $ip);
    wh_reply(200, ['received' => true, 'result' => $result]);
} catch (Throwable $e) {
    app_log_exception($e, 'webhook', ['bytes' => strlen($raw)]);
    wh_record($connection, null, null, false, 'error', get_class($e) . ': ' . $e->getMessage(), $raw, $ip);
    wh_reply(500, ['received' => false, 'error' => 'server error']);   // a 5xx lets the supplier retry
}