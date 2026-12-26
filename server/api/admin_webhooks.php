<?php
// Admin-only: webhook set-up, test, pending orders and the event log.
ini_set('display_errors', '0');
require_once '../connection.php';
require_once '../paginate.php';
require_once '../accounts_lib.php';

api_require_admin($connection);
$action = $_GET['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];
$url    = rtrim($domain, '/') . '/server/api/sujan_webhook.php';

function wh_need_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) api_json(['success' => false, 'message' => 'Session expired. Refresh the page.'], 419);
}
function wh_table_ok(mysqli $c): bool { try { $r = $c->query("SHOW TABLES LIKE 'webhook_events'"); return (bool) ($r && $r->num_rows); } catch (Throwable $e) { return false; } }
function wh_secret_info(mysqli $c): array {
    $env = trim((string) ($_ENV['SUJAN_WEBHOOK_SECRET'] ?? ''));
    $eff = sj_webhook_secret($c);
    $mask = $eff === '' ? '' : (strlen($eff) > 8 ? substr($eff, 0, 3) . str_repeat('•', 8) . substr($eff, -2) : '••••••••');
    return ['configured' => $eff !== '', 'source' => $env !== '' ? 'env' : ($eff !== '' ? 'saved' : 'none'), 'masked' => $mask];
}

try {
    switch ($action) {

    case 'status': {
        $ok = wh_table_ok($connection);
        $recent = $ok ? db_all($connection, "SELECT result, COUNT(*) AS n FROM webhook_events WHERE received_at > NOW() - INTERVAL 7 DAY GROUP BY result") : [];
        $last   = $ok ? db_one($connection, "SELECT received_at, result FROM webhook_events ORDER BY id DESC") : null;
        $lastOk = $ok ? db_one($connection, "SELECT received_at FROM webhook_events WHERE result IN ('completed','already_completed','test') ORDER BY id DESC") : null;
        $pend   = db_count($connection, "SELECT COUNT(*) FROM account_orders WHERE status IN ('pending','review')");
        api_json(['success' => true, 'url' => $url, 'table_ok' => $ok, 'secret' => wh_secret_info($connection), 'sujan_key' => ($_ENV['SUJAN_API_KEY'] ?? '') !== '',
                  'results_7d' => array_column($recent, 'n', 'result'), 'last' => $last, 'last_good' => $lastOk['received_at'] ?? null, 'pending' => $pend]);
    }

    case 'save_secret': {
        wh_need_csrf();
        $secret = trim((string) ($in['secret'] ?? ''));
        if (strlen($secret) < 8 || strlen($secret) > 200) api_json(['success' => false, 'message' => 'Paste the full webhook secret from your Sujan dashboard (at least 8 characters).'], 422);
        fx_settings($connection, true);
        if (empty($GLOBALS['__fx_table_ok'])) api_json(['success' => false, 'message' => 'Run database/006_currency.sql first (it creates the settings table).'], 422);
        fx_set($connection, ['sujan_webhook_secret' => enc_data($secret)]);   // stored encrypted
        app_log('info', 'webhook', 'Webhook secret saved', ['admin' => $_SESSION['admin_'] ?? null]);
        api_json(['success' => true, 'message' => 'Secret saved.' . (!empty($_ENV['SUJAN_WEBHOOK_SECRET']) ? ' Note: SUJAN_WEBHOOK_SECRET in .env is set and takes priority.' : '')]);
    }

    case 'clear_secret': {
        wh_need_csrf();
        fx_set($connection, ['sujan_webhook_secret' => '']);
        api_json(['success' => true, 'message' => 'Saved secret removed.']);
    }

    case 'test': {   // sign a test event and POST it to this site's own webhook address
        wh_need_csrf();
        $secret = sj_webhook_secret($connection);
        if ($secret === '') api_json(['success' => false, 'message' => 'Save the webhook secret first.'], 422);
        $body = json_encode(['event' => 'order.test', 'data' => ['id' => 'TEST-' . bin2hex(random_bytes(3)), 'status' => 'completed']]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Webhook-Signature: ' . hash_hmac('sha256', $body, $secret)]]);
        $res = curl_exec($ch); $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        if ($res === false) api_json(['success' => false, 'message' => 'This server could not call its own webhook address (' . $err . '). The file is in place, but check that ' . $url . ' opens in a browser.'], 502);
        $j = json_decode((string) $res, true);
        $good = $http === 200 && ($j['result'] ?? '') === 'test_ok';
        api_json(['success' => $good, 'http' => $http, 'message' => $good ? 'The webhook address works: a signed test event was received and verified.' : 'The webhook address answered HTTP ' . $http . ': ' . substr((string) $res, 0, 200)]);
    }

    case 'pending_orders': {
        $rows = db_all($connection, "SELECT id, public_id, product_name, quantity, status, upstream_order_id, created_at, TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS minutes FROM account_orders WHERE status IN ('pending','review') ORDER BY id DESC LIMIT 20");
        api_json(['success' => true, 'data' => $rows]);
    }

    case 'sync_pending': {
        wh_need_csrf();
        $r = acc_sync_pending($connection, new SujanClient(), 30);
        api_json(['success' => true, 'message' => "Checked {$r['checked']} order(s): {$r['completed']} completed, {$r['failed']} failed and refunded, {$r['still_pending']} still pending at the supplier."] + $r);
    }

    case 'events': {
        if (!wh_table_ok($connection)) api_json(['success' => true, 'data' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'pages' => 1, 'table_ok' => false]);
        [$page, $per, $off] = page_args(25, 100);
        $res = api_arg('result'); $where = ''; $types = ''; $params = [];
        if ($res !== '') { $where = ' WHERE result = ?'; $types = 's'; $params = [$res]; }
        $total = db_count($connection, "SELECT COUNT(*) FROM webhook_events$where", $types, $params);
        $rows  = db_all($connection, "SELECT id, received_at, event, upstream_order_id, signature_ok, result, detail, ip, payload_head FROM webhook_events$where ORDER BY id DESC LIMIT ? OFFSET ?", $types . 'ii', array_merge($params, [$per, $off]));
        api_json(['success' => true, 'data' => $rows, 'table_ok' => true] + page_meta($total, $page, $per));
    }

    default: api_json(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    app_log_exception($e, 'webhook', ['action' => $action, 'stage' => 'admin api']);
    api_json(['success' => false, 'message' => 'Something went wrong.'], 500);
}
