<?php
// JSON API for the "Buy Accounts" feature. Session-authenticated, CSRF-protected.
require_once '../connection.php';
require_once '../marketplace.php';
require_once '../crypto.php';
require_once '../sujan.php';

$uid    = require_user_json($connection);
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];
$sujan  = new SujanClient();

try {
    switch ($action) {

    case 'products': {
        // 60s file cache so page loads don't hammer the supplier.
        $cache = sys_get_temp_dir() . '/by_products.json';
        if (is_file($cache) && time() - filemtime($cache) < 60) { $raw = json_decode(file_get_contents($cache), true); }
        else { $raw = $sujan->products(); file_put_contents($cache, json_encode($raw)); }
        $list = [];
        foreach (($raw['data'] ?? []) as $p) {
            $list[] = [
                'id'        => (int)$p['id'],
                'name'      => (string)($p['name'] ?? 'Account'),
                'platform'  => (string)($p['platform'] ?? ''),
                'stock'     => (int)($p['available_stock'] ?? $p['stock'] ?? 0),
                'price_usd' => usd_from_minor((int)($p['price_minor'] ?? 0)),
            ];
        }
        json_out(['success' => true, 'data' => $list, 'balance' => user_balance($connection, $uid)]);
    }

    case 'stock': {
        $pid = (int)($_GET['product_id'] ?? 0);
        $s = $sujan->stock($pid);
        $p = $sujan->pricing($pid);
        $unit = usd_from_minor((int)($p['data']['price_minor'] ?? 0));
        $opts = array_map(fn($o) => ['id' => (int)$o['id'], 'public_data' => (string)($o['public_data'] ?? ''), 'preview' => $o['preview'] ?? []],
                          $s['data']['options'] ?? []);
        json_out(['success' => true, 'available' => (int)($s['data']['available_stock'] ?? 0), 'unit_usd' => $unit, 'options' => $opts]);
    }

    case 'buy': {
        csrf_check();
        $pid = (int)($in['product_id'] ?? 0);
        $ids = array_values(array_unique(array_filter(array_map('intval', $in['inventory_item_ids'] ?? []))));
        $qty = (int)($in['quantity'] ?? 0);
        if ($pid <= 0) json_out(['success' => false, 'message' => 'Pick a product.'], 422);
        if ($ids) { $payload = ['product_id' => $pid, 'inventory_item_ids' => $ids]; $count = count($ids); }
        else      { if ($qty < 1 || $qty > 10) json_out(['success' => false, 'message' => 'Quantity must be 1–10.'], 422);
                    $payload = ['product_id' => $pid, 'quantity' => $qty]; $count = $qty; }
        if ($count > 10) json_out(['success' => false, 'message' => 'Max 10 accounts per order.'], 422);

        // Price comes from the supplier, never from the browser.
        $pr = $sujan->pricing($pid)['data'] ?? [];
        if (strtoupper($pr['currency'] ?? 'NGN') !== 'NGN') json_out(['success' => false, 'message' => 'Unsupported supplier currency.'], 502);
        $unitMinor = (int)($pr['price_minor'] ?? 0);
        if ($unitMinor <= 0) json_out(['success' => false, 'message' => 'Price unavailable. Try again shortly.'], 502);
        $costMinor = $unitMinor * $count;
        $charge    = usd_from_minor($costMinor);

        $prod = $sujan->products();
        $name = 'Account'; $platform = '';
        foreach (($prod['data'] ?? []) as $p) if ((int)$p['id'] === $pid) { $name = $p['name'] ?? $name; $platform = $p['platform'] ?? ''; }

        if (!wallet_debit($connection, $uid, $charge)) json_out(['success' => false, 'message' => 'Insufficient balance. Fund your wallet first.'], 402);

        $st = $connection->prepare("INSERT INTO account_orders (user_id, product_id, product_name, platform, quantity, cost_minor, price_usd, status) VALUES (?,?,?,?,?,?,?, 'pending')");
        $st->bind_param('iissiid', $uid, $pid, $name, $platform, $count, $costMinor, $charge);
        if (!$st->execute()) { wallet_credit($connection, $uid, $charge); json_out(['success' => false, 'message' => 'Could not save the order.'], 500); }
        $localId = $st->insert_id;

        try {
            $res  = $sujan->order($payload);
            $d    = $res['data'] ?? [];
            $stat = ($d['status'] ?? '') === 'completed' ? 'completed' : 'pending';
            $enc  = enc_data(json_encode($d['items'] ?? []));
            $up   = (string)($d['id'] ?? '');
            $actual = (int)($d['total_amount_minor'] ?? $costMinor);
            if ($actual !== $costMinor) error_log("Order $localId: expected $costMinor minor, supplier charged $actual");
            $u = $connection->prepare('UPDATE account_orders SET upstream_order_id=?, status=?, items_enc=?, cost_minor=? WHERE id=?');
            $u->bind_param('sssii', $up, $stat, $enc, $actual, $localId); $u->execute();
            json_out(['success' => true, 'order_id' => $localId, 'status' => $stat]);
        } catch (SujanException $e) {
            if ($e->definite) {
                wallet_credit($connection, $uid, $charge);
                $connection->query("UPDATE account_orders SET status='failed' WHERE id=$localId");
                json_out(['success' => false, 'message' => $e->getMessage()], 422);
            }
            // Outcome unknown (timeout/5xx): keep the debit, flag for manual reconciliation. Do NOT auto-refund.
            $connection->query("UPDATE account_orders SET status='review' WHERE id=$localId");
            error_log("Order $localId needs review: " . $e->getMessage());
            json_out(['success' => true, 'order_id' => $localId, 'status' => 'review',
                      'message' => 'Your order is being verified. It will appear in My Accounts shortly.']);
        }
    }

    case 'orders': {
        $per  = 20;
        $page = max(1, (int)($_GET['page'] ?? 1));
        $off  = ($page - 1) * $per;
        $c = $connection->prepare('SELECT COUNT(*) FROM account_orders WHERE user_id = ?');
        $c->bind_param('i', $uid); $c->execute();
        $total = (int)$c->get_result()->fetch_row()[0];
        $st = $connection->prepare('SELECT id, product_name, platform, quantity, price_usd, status, created_at FROM account_orders WHERE user_id = ? ORDER BY id DESC LIMIT ? OFFSET ?');
        $st->bind_param('iii', $uid, $per, $off); $st->execute();
        json_out(['success' => true, 'data' => $st->get_result()->fetch_all(MYSQLI_ASSOC),
                  'total' => $total, 'page' => $page, 'per_page' => $per, 'pages' => max(1, (int)ceil($total / $per))]);
    }

    case 'order': {
        $id = (int)($_GET['id'] ?? 0);
        $st = $connection->prepare('SELECT * FROM account_orders WHERE id = ? AND user_id = ?');
        $st->bind_param('ii', $id, $uid); $st->execute();
        $o = $st->get_result()->fetch_assoc();
        if (!$o) json_out(['success' => false, 'message' => 'Order not found.'], 404);

        if (in_array($o['status'], ['pending', 'review'], true) && $o['upstream_order_id']) {
            $d = $sujan->getOrder($o['upstream_order_id'])['data'] ?? [];
            if (($d['status'] ?? '') === 'completed') {
                $enc = enc_data(json_encode($d['items'] ?? []));
                $u = $connection->prepare("UPDATE account_orders SET status='completed', items_enc=? WHERE id=?");
                $u->bind_param('si', $enc, $id); $u->execute();
                $o['status'] = 'completed'; $o['items_enc'] = $enc;
            }
        }
        $items = $o['status'] === 'completed' ? (json_decode(dec_data($o['items_enc']) ?? '[]', true) ?: []) : [];
        json_out(['success' => true, 'order' => [
            'id' => (int)$o['id'], 'product_name' => $o['product_name'], 'platform' => $o['platform'],
            'status' => $o['status'], 'price_usd' => $o['price_usd'], 'created_at' => $o['created_at'],
            'items' => array_map(fn($i) => ['public_data' => $i['public_data'] ?? '', 'credential' => $i['credential'] ?? ''], $items),
        ]]);
    }

    default: json_out(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (SujanException $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 502);
} catch (Throwable $e) {
    error_log('accounts api: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
