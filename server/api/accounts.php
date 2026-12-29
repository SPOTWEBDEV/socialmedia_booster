<?php
// JSON API for the "Buy Accounts" feature. Session-authenticated, CSRF-protected.
ini_set('display_errors', '0');   // warnings must never be printed into the JSON (XAMPP has display_errors on by default)
require_once '../connection.php';
require_once '../marketplace.php';
require_once '../crypto.php';
require_once '../sujan.php';
require_once '../profit.php';
require_once '../public_id.php';
require_once '../accounts_lib.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$uid    = ($action === 'debug') ? 0 : require_user_json($connection);   // 'debug' is admin-only and checked inside
$in     = json_decode(file_get_contents('php://input'), true) ?: [];
$sujan  = new SujanClient();

/** Product list from the supplier. Cached 60s for browsing; $fresh = true skips the cache (used when money is about to move). */
function sj_products(SujanClient $sujan, bool $fresh = false): array {
    $cache = sys_get_temp_dir() . '/by_products.json';
    if (!$fresh && is_file($cache) && time() - filemtime($cache) < 60) { $raw = json_decode((string) file_get_contents($cache), true); if (is_array($raw)) return $raw; }
    $raw = $sujan->products();
    @file_put_contents($cache, json_encode($raw));
    return $raw;
}
function sj_find(array $raw, int $pid): ?array {
    foreach (($raw['data'] ?? []) as $p) if ((int) ($p['id'] ?? 0) === $pid) return $p;
    return null;
}
/** Unit price (supplier minor units). The product list already carries it; the /pricing endpoint is only a fallback. */
function sj_unit_minor(SujanClient $sujan, ?array $product, int $pid): int {
    $m = $product ? price_minor_of($product) : 0;
    if ($m > 0) return $m;
    try { return price_minor_of($sujan->pricing($pid)['data'] ?? []); } catch (SujanException $e) { return 0; }
}

try {
    switch ($action) {

    case 'products': {
        $raw  = sj_products($sujan);
        $list = [];
        foreach (($raw['data'] ?? []) as $p) {
            $stock = flat_int($p['available_stock'] ?? $p['stock'] ?? 0);
            if ($stock < 1) continue;                         // sold out: hidden from customers
            $list[] = [
                'id'        => (int)($p['id'] ?? 0),
                'name'      => flat_text($p['name'] ?? null, 'Account'),
                'platform'  => flat_text($p['platform'] ?? ($p['category'] ?? null)),
                'stock'     => $stock,
                'price_usd' => usd_from_minor(price_minor_of($p)),
            ];
        }
        // Admin-only: ?debug=1 shows the first raw product next to how it was read.
        if (($_GET['debug'] ?? '') === '1' && !empty($_SESSION['admin_'])) json_out(['success' => true, 'raw_first' => ($raw['data'][0] ?? null), 'mapped_first' => ($list[0] ?? null)]);
        json_out(['success' => true, 'data' => $list, 'balance' => user_balance($connection, $uid)]);
    }

    case 'stock': {
        $pid  = (int)($_GET['product_id'] ?? 0);
        $prod = sj_find(sj_products($sujan), $pid);
        if (!$prod) json_out(['success' => false, 'message' => 'This product is no longer listed.'], 404);
        $unit = usd_from_minor(sj_unit_minor($sujan, $prod, $pid));
        $opts = []; $available = flat_int($prod['available_stock'] ?? $prod['stock'] ?? 0); $note = '';
        $cache = sys_get_temp_dir() . '/by_stock_' . $pid . '.json';
        $s = null;
        try { $s = $sujan->stock($pid); @file_put_contents($cache, json_encode($s), LOCK_EX); }
        catch (SujanException $e) {   // supplier slow or down: use a recent copy if there is one
            if (is_file($cache) && time() - filemtime($cache) < 600) $s = json_decode((string) file_get_contents($cache), true);
            if (!$s) $note = 'Account previews are unavailable right now. Try again, or buy by quantity.';
        }
        if ($s) {
            $available = flat_int($s['data']['available_stock'] ?? $available);
            foreach (($s['data']['options'] ?? []) as $o) {
                if (!isset($o['id'])) continue;
                $opts[] = ['id' => (int) $o['id'], 'public_data' => flat_text($o['public_data'] ?? ''), 'preview' => is_array($o['preview'] ?? null) ? $o['preview'] : []];
            }
        }
        json_out(['success' => true, 'available' => $available, 'unit_usd' => $unit, 'options' => $opts, 'note' => $note,
                  'description' => trim(strip_tags(flat_text($prod['description'] ?? '')))]);
    }

    case 'debug': {   // admin only: raw supplier answers for one product, to see exactly why a call fails
        if (empty($_SESSION['admin_'])) json_out(['success' => false, 'message' => 'Admin only.'], 403);
        $pid = (int)($_GET['product_id'] ?? 0);
        json_out(['success' => true, 'stock' => $sujan->probe("/products/$pid/stock"), 'pricing' => $sujan->probe("/products/$pid/pricing"), 'product' => $sujan->probe("/products/$pid")]);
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

        // Price and stock come from the supplier (a fresh list), never from the browser.
        $product = sj_find(sj_products($sujan, true), $pid);
        if (!$product) json_out(['success' => false, 'message' => 'This product is no longer available.'], 404);
        $left = flat_int($product['available_stock'] ?? $product['stock'] ?? 0);
        if ($left < $count) json_out(['success' => false, 'message' => $left < 1 ? 'Sorry, this just sold out.' : "Only $left left. Lower the quantity and try again."], 409);
        $cur = strtoupper(flat_text($product['currency'] ?? ($product['price']['currency'] ?? 'NGN'), 'NGN'));
        if ($cur !== 'NGN') json_out(['success' => false, 'message' => 'Unsupported supplier currency.'], 502);
        $unitMinor = sj_unit_minor($sujan, $product, $pid);
        if ($unitMinor <= 0) json_out(['success' => false, 'message' => 'Price unavailable. Please try again shortly.'], 502);
        $costMinor = $unitMinor * $count;
        $charge    = round(usd_from_minor($unitMinor) * $count, 4);   // per-unit price (already a clean naira amount) times quantity
        $name      = flat_text($product['name'] ?? null, 'Account');
        $platform  = flat_text($product['platform'] ?? ($product['category'] ?? null));

        if (!wallet_debit($connection, $uid, $charge)) json_out(['success' => false, 'message' => 'Insufficient balance. Fund your wallet first.'], 402);

        // Gain = what the customer pays minus what the supplier bills (naira), saved now in both currencies at today's rate.
        $rate = ngn_per_usd();
        $gain = profit_snapshot_ngn($charge, $costMinor / 100, $rate);
        if (profit_has_columns($connection, 'account_orders')) {
            $st = $connection->prepare("INSERT INTO account_orders (user_id, product_id, product_name, platform, quantity, cost_minor, price_usd, status, cost_usd, gain_usd, gain_ngn, rate_used) VALUES (?,?,?,?,?,?,?, 'pending', ?,?,?,?)");
            $st->bind_param('iissiiddddd', $uid, $pid, $name, $platform, $count, $costMinor, $charge, $gain['cost_usd'], $gain['gain_usd'], $gain['gain_ngn'], $gain['rate_used']);
        } else {   // migration 007 not run yet
            $st = $connection->prepare("INSERT INTO account_orders (user_id, product_id, product_name, platform, quantity, cost_minor, price_usd, status) VALUES (?,?,?,?,?,?,?, 'pending')");
            $st->bind_param('iissiid', $uid, $pid, $name, $platform, $count, $costMinor, $charge);
        }
        if (!$st->execute()) { wallet_credit($connection, $uid, $charge); json_out(['success' => false, 'message' => 'Could not save the order.'], 500); }
        $localId = $st->insert_id;
        public_id_assign($connection, 'account_orders', 'ACC', (int) $localId);

        try {
            $res = $sujan->order($payload);
            $d   = sj_order_data($res);
            $up  = (string) ($d['id'] ?? $d['order_id'] ?? '');
            $u = $connection->prepare('UPDATE account_orders SET upstream_order_id=? WHERE id=?');
            $u->bind_param('si', $up, $localId); $u->execute();
            $stat = acc_apply_remote($connection, acc_load($connection, $localId), $d, $sujan, $res);
            if ($stat === 'failed') json_out(['success' => false, 'message' => 'The supplier could not complete the order. You were refunded.'], 422);
            json_out(['success' => true, 'order_id' => $localId, 'public_id' => acc_load($connection, $localId)['public_id'] ?? null, 'status' => $stat]);
        } catch (SujanException $e) {
            if ($e->definite) {
                wallet_credit($connection, $uid, $charge);
                $connection->query("UPDATE account_orders SET status='failed' WHERE id=$localId");
                json_out(['success' => false, 'message' => $e->getMessage()], 422);
            }
            // Outcome unknown (timeout/5xx): keep the debit, flag for manual reconciliation. Do NOT auto-refund.
            $connection->query("UPDATE account_orders SET status='review' WHERE id=$localId");
            app_log('error', 'accounts', "Order $localId needs manual review: the supplier did not answer clearly, so the customer was NOT refunded", ['order' => $localId, 'user' => $uid, 'product' => $pid, 'quantity' => $count, 'charged_usd' => $charge, 'supplier_message' => $e->getMessage(), 'http' => $e->http, 'supplier_body' => $e->detail]);
            json_out(['success' => true, 'order_id' => $localId, 'public_id' => acc_load($connection, $localId)['public_id'] ?? null, 'status' => 'review',
                      'message' => 'Your order is being verified. It will appear in My Accounts shortly.']);
        }
    }

    case 'orders': {
        $p = $connection->prepare("SELECT * FROM account_orders WHERE user_id=? AND status IN ('pending','review') AND upstream_order_id<>'' ORDER BY id DESC LIMIT 3");
        $p->bind_param('i', $uid); $p->execute();
        foreach ($p->get_result()->fetch_all(MYSQLI_ASSOC) as $row) acc_sync_order($connection, $sujan, $row);
        $per  = 20;
        $page = max(1, (int)($_GET['page'] ?? 1));
        $off  = ($page - 1) * $per;
        $c = $connection->prepare('SELECT COUNT(*) FROM account_orders WHERE user_id = ?');
        $c->bind_param('i', $uid); $c->execute();
        $total = (int)$c->get_result()->fetch_row()[0];
        $st = $connection->prepare('SELECT id, public_id, product_name, platform, quantity, price_usd, status, created_at FROM account_orders WHERE user_id = ? ORDER BY id DESC LIMIT ? OFFSET ?');
        $st->bind_param('iii', $uid, $per, $off); $st->execute();
        json_out(['success' => true, 'data' => $st->get_result()->fetch_all(MYSQLI_ASSOC),
                  'total' => $total, 'page' => $page, 'per_page' => $per, 'pages' => max(1, (int)ceil($total / $per))]);
    }

    case 'order': {
        $ref = (string) ($_GET['id'] ?? '');
        if ($ref !== '' && !ctype_digit($ref)) {   // ACC-XXXXXXXX: find this customer's order
            $q = $connection->prepare('SELECT id FROM account_orders WHERE public_id = ? AND user_id = ?');
            $q->bind_param('si', $ref, $uid); $q->execute();
            $_GET['id'] = $q->get_result()->fetch_row()[0] ?? 0;
        }
        $id = (int)($_GET['id'] ?? 0);
        $st = $connection->prepare('SELECT * FROM account_orders WHERE id = ? AND user_id = ?');
        $st->bind_param('ii', $id, $uid); $st->execute();
        $o = $st->get_result()->fetch_assoc();
        if (!$o) json_out(['success' => false, 'message' => 'Order not found.'], 404);

        if (in_array($o['status'], ['pending', 'review'], true)) {
            acc_sync_order($connection, $sujan, $o);
            $o = acc_load($connection, $id);
        }
        $items = $o['status'] === 'completed' ? (json_decode(dec_data($o['items_enc']) ?? '[]', true) ?: []) : [];
        json_out(['success' => true, 'order' => [
            'id' => (int)$o['id'], 'public_id' => $o['public_id'], 'product_name' => $o['product_name'], 'platform' => $o['platform'],
            'status' => $o['status'], 'price_usd' => $o['price_usd'], 'created_at' => $o['created_at'],
            'items' => array_map(fn($i) => ['public_data' => $i['public_data'] ?? '', 'credential' => $i['credential'] ?? ''], $items),
        ]]);
    }

    default: json_out(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (SujanException $e) {
    app_log($e->definite ? 'warning' : 'error', 'accounts', 'Request to the supplier failed: ' . $e->getMessage(), ['action' => $action ?? null, 'http' => $e->http, 'supplier_body' => $e->detail]);
    $out = ['success' => false, 'message' => $e->definite ? $e->getMessage() : 'The accounts supplier is not responding right now. Please try again in a moment.'];
    if (!empty($_SESSION['admin_'])) {   // only admins see the raw answer
        $out['detail'] = ['http' => $e->http, 'supplier_message' => $e->getMessage(), 'body' => $e->detail];
        $out['admin_detail'] = 'Supplier answered HTTP ' . $e->http . ': "' . $e->getMessage() . '"';
    }
    json_out($out, 502);
} catch (Throwable $e) {
    app_log_exception($e, 'accounts', ['action' => $action ?? null]);
    json_out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
