<?php
// JSON API for Virtual Numbers (SMS-Man). Session-authenticated, CSRF-protected.
ini_set('display_errors', '0');
require_once '../connection.php';
require_once '../marketplace.php';
require_once '../paginate.php';
require_once '../numbers_lib.php';

$uid    = require_user_json($connection);
$action = $_GET['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];
$sm     = new SmsManClient();

function nl_friendly(SmsManException $e): string {
    switch ($e->errorCode) {
        case 'no_numbers':    return 'No numbers are available for this service right now. Try another country.';
        case 'balance_empty': case 'wrong_token': error_log('SMS-Man account problem: ' . $e->getMessage());
                              return 'Virtual numbers are temporarily unavailable. Please try again later.';
        default:              return $e->definite ? $e->getMessage() : 'The number provider is slow right now. Please try again.';
    }
}
function nl_row_out(array $r): array {
    return ['id' => (int) $r['id'], 'phone_number' => $r['phone_number'], 'country_name' => $r['country_name'], 'service_name' => $r['service_name'],
            'price_usd' => $r['price_usd'], 'status' => $r['status'], 'sms_code' => $r['sms_code'], 'created_at' => $r['created_at'],
            'seconds_left' => (int) ($r['seconds_left'] ?? 0)];
}
const NL_COLS = "id, user_id, request_id, phone_number, country_name, service_name, price_usd, status, sms_code, expires_at, created_at, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), expires_at)) AS seconds_left";

try {
    switch ($action) {

    case 'config':
        json_out(['success' => true, 'enabled' => nl_enabled(), 'wait_minutes' => nl_wait_minutes(), 'balance' => user_balance($connection, $uid)]);

    case 'countries': {
        $list = nl_cached('countries', 3600, fn() => $sm->countries());
        usort($list, fn($a, $b) => strcasecmp($a['title'], $b['title']));
        json_out(['success' => true, 'data' => $list]);
    }

    case 'services': {
        if (!nl_enabled()) json_out(['success' => false, 'message' => 'Virtual numbers are not available right now.'], 503);
        $cid  = (int) ($_GET['country_id'] ?? -1);
        $known = array_column(nl_cached('countries', 3600, fn() => $sm->countries()), 'id');
        if (!in_array($cid, $known, true)) json_out(['success' => false, 'message' => 'Choose a country.'], 422);
        $apps   = array_column(nl_cached('apps', 3600, fn() => $sm->applications()), 'name', 'id');
        $prices = nl_cached('prices_' . $cid, 120, fn() => $sm->prices($cid));
        $out = [];
        foreach ($prices as $aid => $p) {
            if ($p['count'] < 1 || $p['cost'] <= 0 || !isset($apps[$aid])) continue;
            $out[] = ['id' => (int) $aid, 'name' => $apps[$aid], 'count' => (int) $p['count'], 'price_usd' => nl_price_usd((float) $p['cost'])];
        }
        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        json_out(['success' => true, 'data' => $out]);
    }

    case 'buy': {
        csrf_check();
        if (!nl_enabled()) json_out(['success' => false, 'message' => 'Virtual numbers are not available right now.'], 503);
        $cid = (int) ($in['country_id'] ?? -1); $aid = (int) ($in['application_id'] ?? 0);
        if ($aid <= 0) json_out(['success' => false, 'message' => 'Choose a service.'], 422);

        $cap = (int) env_num('NUMBER_MAX_ACTIVE', 5);
        if (db_count($connection, "SELECT COUNT(*) FROM virtual_numbers WHERE user_id = ? AND status = 'waiting'", 'i', [$uid]) >= $cap)
            json_out(['success' => false, 'message' => "You already have $cap numbers waiting for a code. Finish or cancel one first."], 422);

        // Always price from a fresh supplier quote, never from the browser.
        try { $quote = $sm->prices($cid)[$aid] ?? null; } catch (SmsManException $e) { json_out(['success' => false, 'message' => nl_friendly($e)], 502); }
        if (!$quote || $quote['count'] < 1) json_out(['success' => false, 'message' => 'Out of stock for this service. Try another country.'], 422);
        $price = nl_price_usd((float) $quote['cost']);

        $countryName = ''; foreach (nl_cached('countries', 3600, fn() => $sm->countries()) as $c) if ($c['id'] === $cid) $countryName = $c['title'];
        $serviceName = ''; foreach (nl_cached('apps', 3600, fn() => $sm->applications()) as $a) if ($a['id'] === $aid) $serviceName = $a['name'];

        if (!wallet_debit($connection, $uid, $price)) json_out(['success' => false, 'message' => 'Insufficient balance. Fund your wallet first.'], 402);

        try { $n = $sm->getNumber($cid, $aid); }
        catch (SmsManException $e) {
            wallet_credit($connection, $uid, $price);   // refund on a refusal AND on an unknown outcome (a stray number costs us cents; a charge with no number costs trust)
            if (!$e->definite) error_log('smsman get-number outcome unknown, customer refunded: ' . $e->getMessage());
            json_out(['success' => false, 'message' => nl_friendly($e)], $e->definite ? 422 : 502);
        }

        $exp = date('Y-m-d H:i:s', time() + nl_wait_minutes() * 60);
        $st = $connection->prepare('INSERT INTO virtual_numbers (user_id, request_id, phone_number, country_id, country_name, application_id, service_name, cost_raw, price_usd, expires_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $cost = (float) $quote['cost'];
        $st->bind_param('iisisisdds', $uid, $n['request_id'], $n['number'], $cid, $countryName, $aid, $serviceName, $cost, $price, $exp);
        if (!$st->execute()) {
            try { $sm->setStatus($n['request_id'], 'reject'); } catch (Throwable $e) { error_log('cleanup reject failed: ' . $e->getMessage()); }
            wallet_credit($connection, $uid, $price);
            json_out(['success' => false, 'message' => 'Could not save the order. You were not charged.'], 500);
        }
        json_out(['success' => true, 'id' => $st->insert_id]);
    }

    case 'mine': {
        [$page, $per, $off] = page_args(10, 50);
        $total = db_count($connection, 'SELECT COUNT(*) FROM virtual_numbers WHERE user_id = ?', 'i', [$uid]);
        $rows  = db_all($connection, 'SELECT ' . NL_COLS . " FROM virtual_numbers WHERE user_id = ? ORDER BY (status = 'waiting') DESC, id DESC LIMIT ? OFFSET ?", 'iii', [$uid, $per, $off]);
        json_out(['success' => true, 'data' => array_map('nl_row_out', $rows)] + page_meta($total, $page, $per));
    }

    case 'check': {   // the page calls this every few seconds for a waiting number
        $id  = (int) ($_GET['id'] ?? 0);
        $row = db_one($connection, 'SELECT ' . NL_COLS . ' FROM virtual_numbers WHERE id = ? AND user_id = ?', 'ii', [$id, $uid]);
        if (!$row) json_out(['success' => false, 'message' => 'Not found.'], 404);
        nl_refresh($connection, $sm, $row);
        $row = db_one($connection, 'SELECT ' . NL_COLS . ' FROM virtual_numbers WHERE id = ?', 'i', [$id]);
        json_out(['success' => true, 'data' => nl_row_out($row)]);
    }

    case 'cancel': {
        csrf_check();
        $id  = (int) ($in['id'] ?? 0);
        $row = db_one($connection, 'SELECT ' . NL_COLS . ' FROM virtual_numbers WHERE id = ? AND user_id = ?', 'ii', [$id, $uid]);
        if (!$row || $row['status'] !== 'waiting') json_out(['success' => false, 'message' => 'This number is no longer waiting.'], 422);
        // If the code arrived a moment ago, keep it (and the charge) rather than refund a used number.
        try { $r = $sm->getSms((int) $row['request_id']); if ($r['code'] !== null) { nl_mark_received($connection, $sm, $row, $r['code']); json_out(['success' => false, 'message' => 'Your code has just arrived, so this number can no longer be cancelled.', 'status' => 'received'], 422); } }
        catch (SmsManException $e) { /* no code yet: carry on */ }
        try { $sm->setStatus((int) $row['request_id'], 'reject'); }
        catch (SmsManException $e) { json_out(['success' => false, 'message' => $e->definite ? ($e->getMessage() ?: 'The provider could not cancel this number yet. Try again in a minute.') : 'The provider is slow right now. Try again in a minute.'], 422); }
        nl_refund($connection, $row, 'cancelled');
        json_out(['success' => true]);
    }

    default: json_out(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    error_log('numbers api: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
