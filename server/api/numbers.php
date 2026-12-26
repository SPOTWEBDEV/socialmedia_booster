<?php
// JSON API for Virtual Numbers (SMS-Man). Session-authenticated, CSRF-protected.
ini_set('display_errors', '0');
require_once '../connection.php';
require_once '../marketplace.php';
require_once '../paginate.php';
require_once '../numbers_lib.php';
require_once '../profit.php';
require_once '../public_id.php';

$action = $_GET['action'] ?? '';
$uid    = ($action === 'debug') ? 0 : require_user_json($connection);   // 'debug' is admin-only and checked inside
$in     = json_decode(file_get_contents('php://input'), true) ?: [];
$sm     = new SmsManClient();

function nl_friendly(SmsManException $e): string {
    $code = strtolower((string) $e->errorCode); $msg = strtolower($e->getMessage());
    if ($code === 'wrong_token' || preg_match('/balance|money|fund|token/', $code) || strpos($msg, 'token') !== false || strpos($msg, 'balance') !== false || strpos($msg, 'money') !== false || strpos($msg, 'fund') !== false) {
        app_log('error', 'numbers', 'SMS-Man account problem (our key or balance): ' . $e->getMessage(), ['error_code' => $e->errorCode]);   // never shown to customers
        return 'Virtual numbers are temporarily unavailable. Please try again later.';
    }
    if (strpos($code . $msg, 'no_numbers') !== false || strpos($msg, 'no numbers') !== false || strpos($msg, 'not available') !== false)
        return 'No numbers are available for this service right now. Try another country.';
    return $e->definite ? ($e->getMessage() ?: 'The provider refused this request.') : 'The number provider is slow right now. Please try again.';
}
function nl_row_out(array $r): array {
    return ['public_id' => $r['public_id'], 'id' => (int) $r['id'], 'phone_number' => $r['phone_number'], 'country_name' => $r['country_name'], 'service_name' => $r['service_name'],
            'price_usd' => $r['price_usd'], 'status' => $r['status'], 'sms_code' => $r['sms_code'], 'created_at' => $r['created_at'],
            'seconds_left' => (int) ($r['seconds_left'] ?? 0)];
}
const NL_COLS = "public_id, id, user_id, request_id, phone_number, country_name, service_name, price_usd, status, sms_code, expires_at, created_at, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), expires_at)) AS seconds_left, (expires_at <= NOW()) AS is_expired";

try {
    switch ($action) {

    case 'config':
        json_out(['success' => true, 'enabled' => nl_enabled(), 'wait_minutes' => nl_wait_minutes(), 'balance' => user_balance($connection, $uid)]);

    case 'countries': {
        $list = nl_cached('countries', 3600, fn() => $sm->countries());
        usort($list, fn($a, $b) => strcasecmp($a['title'], $b['title']));
        json_out(['success' => true, 'data' => $list]);
    }

    case 'catalog': {   // every service, no country needed (SMS-Man's services list is global)
        $apps    = nl_cached('apps', 3600, fn() => $sm->applications());
        $learned = nl_name_store();
        if (array_filter($apps, fn($a) => $a['name'] === '' && !isset($learned[$a['id']]))) {   // names missing: price rows carry them, so learn from one country
            try {
                $ids = array_column(nl_cached('countries', 3600, fn() => $sm->countries()), 'id');
                $cid = in_array(5, $ids, true) ? 5 : ($ids[0] ?? null);
                if ($cid !== null) {
                    $pr = nl_cached('prices_' . $cid, 300, fn() => $sm->prices($cid));
                    $learned = nl_name_store(array_filter(array_map(fn($p) => $p['name'] ?? '', $pr)));
                }
            } catch (Throwable $e) { app_log_exception($e, 'numbers', ['stage' => 'learn service names'], 'warning'); }
        }
        $list = array_map(fn($a) => ['id' => $a['id'], 'name' => nl_service_name($a, $learned)], $apps);
        $pin  = ['telegram', 'whatsapp', 'facebook', 'instagram', 'google', 'gmail', 'twitter', 'tiktok', 'discord', 'snapchat', 'amazon', 'microsoft', 'linkedin', 'paypal', 'netflix', 'openai', 'uber'];
        $rank = function (string $n) use ($pin) { $l = strtolower($n); foreach ($pin as $i => $p) if (strpos($l, $p) !== false) return $i; return 999; };
        usort($list, fn($a, $b) => ($rank($a['name']) <=> $rank($b['name'])) ?: strcasecmp($a['name'], $b['name']));
        json_out(['success' => true, 'data' => $list]);
    }

    case 'debug': {   // admin only: what SMS-Man really returns, and how it was read
        if (empty($_SESSION['admin_'])) json_out(['success' => false, 'message' => 'Admin only.'], 403);
        $cid = (int) ($_GET['country_id'] ?? 1);
        $pr  = $sm->probe('get-prices', ['country_id' => $cid]);
        $parsed = SmsManClient::parsePrices($pr['json'], $cid);
        json_out(['success' => true, 'enabled' => nl_enabled(), 'country_id' => $cid,
                  'countries_count' => count($sm->countries()), 'applications_count' => count($sm->applications()),
                  'prices' => ['http' => $pr['http'], 'bytes' => $pr['bytes'], 'curl_error' => $pr['curl_error'], 'body_head' => $pr['head']],
                  'parsed_count' => count($parsed), 'parsed_sample' => array_slice($parsed, 0, 5, true),
                  'applications_head' => $sm->probe('applications')['head'], 'countries_head' => $sm->probe('countries')['head'],
                  'limits' => $sm->probe('limits', ['country_id' => $cid])['head']]);
    }

    case 'services': {
        if (!nl_enabled()) json_out(['success' => false, 'message' => 'Virtual numbers are not available right now.'], 503);
        $cid  = (int) ($_GET['country_id'] ?? -1);
        $known = array_column(nl_cached('countries', 3600, fn() => $sm->countries()), 'id');
        if (!in_array($cid, $known, true)) json_out(['success' => false, 'message' => 'Choose a country.'], 422);
        $appList = nl_cached('apps', 3600, fn() => $sm->applications());
        $apps    = array_column($appList, 'name', 'id');
        $prices  = nl_cached('prices_' . $cid, 300, fn() => $sm->prices($cid));
        $learned = nl_name_store(array_filter(array_map(fn($p) => $p['name'] ?? '', $prices)));   // remember names the price rows carry
        $out = [];
        foreach ($prices as $aid => $p) {
            if ($p['count'] < 1 || $p['cost'] <= 0) continue;
            $nm = $p['name'] ?? (($apps[$aid] ?? '') !== '' ? $apps[$aid] : ($learned[$aid] ?? ('Service #' . $aid)));
            $out[] = ['id' => (int) $aid, 'name' => $nm, 'count' => (int) $p['count'], 'price_usd' => nl_price_usd((float) $p['cost'])];
        }
        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        $resp = ['success' => true, 'data' => $out, 'priced_total' => count($prices)];
        if (!$out && !empty($_SESSION['admin_'])) {   // admin sees why the list is empty, right on the page
            $pr = $sm->probe('get-prices', ['country_id' => $cid]);
            $resp['admin_debug'] = ['http' => $pr['http'], 'bytes' => $pr['bytes'], 'read_ok' => count(SmsManClient::parsePrices($pr['json'], $cid)), 'apps_known' => count($appList), 'body_head' => substr($pr['head'], 0, 400)];
        }
        json_out($resp);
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
        $serviceName = $quote['name'] ?? '';
        if ($serviceName === '') foreach (nl_cached('apps', 3600, fn() => $sm->applications()) as $a) if ($a['id'] === $aid) $serviceName = nl_service_name($a, nl_name_store());

        if (!wallet_debit($connection, $uid, $price)) json_out(['success' => false, 'message' => 'Insufficient balance. Fund your wallet first.'], 402);

        try { $n = $sm->getNumber($cid, $aid); }
        catch (SmsManException $e) {
            wallet_credit($connection, $uid, $price);   // refund on a refusal AND on an unknown outcome (a stray number costs us cents; a charge with no number costs trust)
            // Ask SMS-Man for OUR balance right now, so the log (and the admin) can see whether it simply ran out.
            $supplierBalance = null; try { $supplierBalance = $sm->balance(); } catch (Throwable $ignored) {}
            app_log($e->definite ? 'warning' : 'error', 'numbers', ($e->definite ? 'SMS-Man refused get-number, customer refunded: ' : 'get-number outcome unknown, customer refunded: ') . $e->getMessage(),
                ['user' => $uid, 'country_id' => $cid, 'application_id' => $aid, 'price_usd' => $price, 'error_code' => $e->errorCode, 'smsman_cost' => $quote['cost'], 'smsman_balance_now' => $supplierBalance, 'http' => $e->http, 'raw_answer' => $e->detail]);
            $out = ['success' => false, 'message' => nl_friendly($e)];
            if (!empty($_SESSION['admin_'])) {   // only an admin sees the real reason; customers get the plain message above
                $out['admin_detail'] = 'SMS-Man said: "' . $e->getMessage() . '"' . ($e->errorCode ? ' (code ' . $e->errorCode . ')' : '') . ($e->http ? ' [HTTP ' . $e->http . ']' : '') . ($e->detail !== '' && $e->detail !== $e->getMessage() ? ' Raw answer: ' . substr($e->detail, 0, 300) . '.' : '') . ' Our SMS-Man balance right now: ' . ($supplierBalance === null ? 'unknown' : number_format($supplierBalance, 2)) . '. This number costs: ' . $quote['cost'] . '.';
            }
            json_out($out, $e->definite ? 422 : 502);
        }

        // expires_at is set with the DATABASE clock (and compared with it everywhere). PHP and MySQL can run in different
        // timezones on XAMPP, and mixing the two would make countdowns wrong or expire numbers instantly.
        $mins = nl_wait_minutes();
        $cost = (float) $quote['cost'];
        // Gain = what the customer paid minus what SMS-Man bills us (their price converted to dollars), saved now in both currencies.
        $gain = profit_snapshot($price, $cost * (float) ($_ENV['SMSMAN_USD_PER_UNIT'] ?? 0));
        if (profit_has_columns($connection, 'virtual_numbers')) {
            $st = $connection->prepare('INSERT INTO virtual_numbers (user_id, request_id, phone_number, country_id, country_name, application_id, service_name, cost_raw, price_usd, expires_at, cost_usd, gain_usd, gain_ngn, rate_used) VALUES (?,?,?,?,?,?,?,?,?, DATE_ADD(NOW(), INTERVAL ? MINUTE), ?,?,?,?)');
            $st->bind_param('iisisisddidddd', $uid, $n['request_id'], $n['number'], $cid, $countryName, $aid, $serviceName, $cost, $price, $mins, $gain['cost_usd'], $gain['gain_usd'], $gain['gain_ngn'], $gain['rate_used']);
        } else {   // migration 007 not run yet
            $st = $connection->prepare('INSERT INTO virtual_numbers (user_id, request_id, phone_number, country_id, country_name, application_id, service_name, cost_raw, price_usd, expires_at) VALUES (?,?,?,?,?,?,?,?,?, DATE_ADD(NOW(), INTERVAL ? MINUTE))');
            $st->bind_param('iisisisddi', $uid, $n['request_id'], $n['number'], $cid, $countryName, $aid, $serviceName, $cost, $price, $mins);
        }
        if (!$st->execute()) {
            app_log('critical', 'numbers', 'Could not save a purchased number; rejecting it at SMS-Man and refunding', ['mysql_error' => $st->error, 'request_id' => $n['request_id'], 'user' => $uid, 'price_usd' => $price]);
            try { $sm->setStatus($n['request_id'], 'reject'); } catch (Throwable $e) { app_log_exception($e, 'numbers', ['stage' => 'cleanup reject', 'request_id' => $n['request_id']]); }
            wallet_credit($connection, $uid, $price);
            json_out(['success' => false, 'message' => 'Could not save the order. You were not charged.'], 500);
        }
        public_id_assign($connection, 'virtual_numbers', 'NUM', (int) $st->insert_id);
        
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
    app_log_exception($e, 'numbers', ['action' => $action ?? null]);
    json_out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
