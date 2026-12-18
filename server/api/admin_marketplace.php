<?php
ini_set('display_errors', '0');   // keep PHP warnings out of the JSON
// Admin-only JSON API: account orders + virtual number requests. Used by admin/order/.
require_once '../connection.php';
require_once '../marketplace.php';
require_once '../crypto.php';
require_once '../sujan.php';
require_once '../numbers_lib.php';
require_once '../profit.php';
require_once '../paginate.php';

require_admin_json($connection);
$action = $_GET['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];
$rate   = ngn_per_usd();

try {
    switch ($action) {

    case 'accounts': {
        [$page, $per, $off] = page_args(25, 100);
        $q = api_arg('q'); $status = api_arg('status');
        $where = []; $types = ''; $params = [];
        if ($q !== '') {
            $like = like_arg($q);
            $c = 'a.product_name LIKE ? OR a.upstream_order_id LIKE ? OR u.fullname LIKE ? OR u.email LIKE ?'; $types .= 'ssss'; array_push($params, $like, $like, $like, $like);
            if (ctype_digit($q)) { $c .= ' OR a.id = ?'; $types .= 'i'; $params[] = (int) $q; }
            $where[] = "($c)";
        }
        if (in_array($status, ['pending', 'completed', 'failed', 'review'], true)) { $where[] = 'a.status = ?'; $types .= 's'; $params[] = $status; }
        $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from  = ' FROM account_orders a LEFT JOIN users u ON u.id = a.user_id';
        $total = db_count($connection, "SELECT COUNT(*)$from$w", $types, $params);
        $hasG  = profit_has_columns($connection, 'account_orders');   // stored gain exists once migration 007 has run
        $gcols = $hasG ? ', a.cost_usd, a.gain_usd, a.gain_ngn, a.rate_used, a.gain_estimated' : '';
        $rows  = db_all($connection, "SELECT a.id, a.user_id, a.product_name, a.platform, a.quantity, a.cost_minor, a.price_usd, a.status, a.upstream_order_id, a.created_at$gcols, u.fullname, u.email$from$w ORDER BY a.id DESC LIMIT ? OFFSET ?",
                        $types . 'ii', array_merge($params, [$per, $off]));
        if (!$hasG) foreach ($rows as &$r) $r['cost_usd'] = round($r['cost_minor'] / 100 / $rate, 2);   // before migration 007 only an estimate at today's rate is possible
        $out = ['success' => true, 'data' => $rows] + page_meta($total, $page, $per);
        if (api_arg('stats') === '1') {
            // Totals come from the STORED per-order figures (never re-converted), counting completed orders only.
            $g = $hasG ? ", COALESCE(SUM(IF(status='completed',cost_usd,0)),0) AS cost_usd, COALESCE(SUM(IF(status='completed',gain_usd,0)),0) AS gain_usd, COALESCE(SUM(IF(status='completed',gain_ngn,0)),0) AS gain_ngn" : ", COALESCE(SUM(IF(status='completed',cost_minor,0)),0) AS cost_minor";
            $st = db_one($connection, "SELECT COALESCE(SUM(status='completed'),0) AS orders, COALESCE(SUM(IF(status='completed',price_usd,0)),0) AS revenue, COALESCE(SUM(status='review'),0) AS review$g FROM account_orders");
            if (!$hasG) { $st['cost_usd'] = round($st['cost_minor'] / 100 / $rate, 2); unset($st['cost_minor']); }
            $out['stats'] = $st;
        }
        json_out($out);
    }

    case 'account': {   // detail WITHOUT credentials; admins don't need customers' logins to support them
        $id = (int)($_GET['id'] ?? 0);
        $st = $connection->prepare('SELECT a.*, u.fullname, u.email FROM account_orders a LEFT JOIN users u ON u.id = a.user_id WHERE a.id = ?');
        $st->bind_param('i', $id); $st->execute();
        $o = $st->get_result()->fetch_assoc();
        if (!$o) json_out(['success' => false, 'message' => 'Order not found.'], 404);
        $items = json_decode(dec_data($o['items_enc']) ?? '[]', true) ?: [];
        unset($o['items_enc']);
        $o['cost_usd'] = round($o['cost_minor'] / 100 / $rate, 2);
        $o['items'] = array_map(fn($i) => ['public_data' => $i['public_data'] ?? ''], $items);
        json_out(['success' => true, 'order' => $o]);
    }

    case 'sync_account': {
        csrf_check();
        $id = (int)($in['id'] ?? 0);
        $st = $connection->prepare('SELECT upstream_order_id, status FROM account_orders WHERE id = ?');
        $st->bind_param('i', $id); $st->execute();
        $o = $st->get_result()->fetch_assoc();
        if (!$o || !$o['upstream_order_id']) json_out(['success' => false, 'message' => 'No supplier order id to check. Verify on the supplier dashboard.'], 422);
        $d = (new SujanClient())->getOrder($o['upstream_order_id'])['data'] ?? [];
        if (($d['status'] ?? '') === 'completed' && in_array($o['status'], ['pending', 'review'], true)) {
            $enc = enc_data(json_encode($d['items'] ?? []));
            $u = $connection->prepare("UPDATE account_orders SET status='completed', items_enc=? WHERE id=? AND status IN ('pending','review')");
            $u->bind_param('si', $enc, $id); $u->execute();
        }
        json_out(['success' => true, 'supplier_status' => $d['status'] ?? 'unknown']);
    }

    case 'refund_account': {
        csrf_check();
        $id = (int)($in['id'] ?? 0);
        $st = $connection->prepare('SELECT user_id, price_usd FROM account_orders WHERE id = ?');
        $st->bind_param('i', $id); $st->execute();
        $o = $st->get_result()->fetch_assoc();
        if (!$o) json_out(['success' => false, 'message' => 'Order not found.'], 404);
        // Conditional update makes a double-click impossible to refund twice.
        $u = $connection->prepare("UPDATE account_orders SET status='failed' WHERE id=? AND status IN ('pending','review')");
        $u->bind_param('i', $id); $u->execute();
        if ($u->affected_rows !== 1) json_out(['success' => false, 'message' => 'Only pending or review orders can be refunded.'], 422);
        wallet_credit($connection, (int)$o['user_id'], (float)$o['price_usd']);
        json_out(['success' => true]);
    }

    case 'numbers': {
        [$page, $per, $off] = page_args(25, 100);
        $q = api_arg('q'); $status = api_arg('status');
        $where = []; $types = ''; $params = [];
        if ($q !== '') {
            $like = like_arg($q);
            $c = 'v.phone_number LIKE ? OR v.service_name LIKE ? OR v.country_name LIKE ? OR u.fullname LIKE ? OR u.email LIKE ?'; $types .= 'sssss'; array_push($params, $like, $like, $like, $like, $like);
            if (ctype_digit($q)) { $c .= ' OR v.id = ?'; $types .= 'i'; $params[] = (int) $q; }
            $where[] = "($c)";
        }
        if (in_array($status, ['waiting', 'received', 'cancelled', 'expired'], true)) { $where[] = 'v.status = ?'; $types .= 's'; $params[] = $status; }
        $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from  = ' FROM virtual_numbers v LEFT JOIN users u ON u.id = v.user_id';
        $total = db_count($connection, "SELECT COUNT(*)$from$w", $types, $params);
        // The SMS code itself is deliberately not returned to admins; they only see whether one arrived.
        $hasG  = profit_has_columns($connection, 'virtual_numbers');
        $gcols = $hasG ? ', v.cost_usd, v.gain_usd, v.gain_ngn, v.rate_used, v.gain_estimated' : '';
        $rows  = db_all($connection, "SELECT v.id, v.user_id, v.phone_number, v.country_name, v.service_name, v.cost_raw, v.price_usd, v.status, (v.sms_code IS NOT NULL) AS got_code,
                                             v.expires_at, v.created_at$gcols, u.fullname, u.email$from$w ORDER BY v.id DESC LIMIT ? OFFSET ?",
                        $types . 'ii', array_merge($params, [$per, $off]));
        $out = ['success' => true, 'data' => $rows] + page_meta($total, $page, $per);
        if (api_arg('stats') === '1') {
            // A number only earns its gain once the code was delivered; cancelled and expired ones are refunded and earn nothing.
            $g = $hasG ? ", COALESCE(SUM(IF(status='received',gain_usd,0)),0) AS gain_usd, COALESCE(SUM(IF(status='received',gain_ngn,0)),0) AS gain_ngn" : '';
            $out['stats'] = db_one($connection, "SELECT COUNT(*) AS total, COALESCE(SUM(status='waiting'),0) AS active,
                                                        COALESCE(SUM(IF(status='received',price_usd,0)),0) AS revenue,
                                                        COALESCE(SUM(status='received'),0) AS sms$g FROM virtual_numbers");
        }
        json_out($out);
    }

    case 'cancel_number': {   // admin cancel: ask SMS-Man to cancel, then refund the customer once
        csrf_check();
        $id  = (int) ($in['id'] ?? 0);
        $row = db_one($connection, "SELECT id, user_id, request_id, price_usd, status, expires_at FROM virtual_numbers WHERE id = ?", 'i', [$id]);
        if (!$row || $row['status'] !== 'waiting') json_out(['success' => false, 'message' => 'Only numbers still waiting can be cancelled.'], 404);
        $sm = new SmsManClient();
        try { $r = $sm->getSms((int) $row['request_id']); if ($r['code'] !== null) { nl_mark_received($connection, $sm, $row, $r['code']); json_out(['success' => false, 'message' => 'A code already arrived, so it was marked received instead.'], 422); } }
        catch (SmsManException $e) { /* no code */ }
        try { $sm->setStatus((int) $row['request_id'], 'reject'); } catch (SmsManException $e) { json_out(['success' => false, 'message' => 'SMS-Man refused to cancel: ' . $e->getMessage()], 422); }
        nl_refund($connection, $row, 'cancelled');
        json_out(['success' => true]);
    }

    default: json_out(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (SujanException $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 502);
} catch (Throwable $e) {
    app_log_exception($e, 'admin', ['action' => $action ?? null]);
    json_out(['success' => false, 'message' => 'Something went wrong.'], 500);
}
