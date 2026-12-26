<?php
// Account orders: how the site decides an order is completed, failed or still pending, and how it keeps that in step with the supplier.
// Used by the purchase, the My Orders pages, the supplier's webhook and the cron job, so they can never disagree.
require_once __DIR__ . '/sujan.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/marketplace.php';
require_once __DIR__ . '/profit.php';

/** The order object inside a supplier answer. The docs show {"data":{...}}; the object itself or {"data":{"order":{...}}} are tolerated too. */
function sj_order_data(array $resp): array {
    $d = $resp['data'] ?? $resp;
    if (is_array($d) && isset($d['order']) && is_array($d['order'])) $d = $d['order'];
    return is_array($d) ? $d : [];
}
function sj_status_of(array $d): string { return strtolower(trim((string) ($d['status'] ?? $d['state'] ?? $d['order_status'] ?? ''))); }
/** The delivered accounts (each with a `credential`), whichever name the list is under. */
function sj_items(array $d): array {
    foreach (['items', 'accounts', 'inventory', 'inventory_items'] as $k) if (!empty($d[$k]) && is_array($d[$k])) return array_values(array_filter($d[$k], 'is_array'));
    return [];
}
/**
 * Completed means: the supplier SAYS so in any usual wording and case ("completed", "COMPLETED", "delivered", "fulfilled"...),
 * OR it has handed over credentials (delivery is proof), OR it gave no status but its message says "completed".
 * The old check was an exact, case-sensitive "completed", so any other wording left the order pending forever.
 */
function sj_is_completed(array $d, array $resp = []): bool {
    $s = sj_status_of($d);
    if (in_array($s, ['completed', 'complete', 'success', 'succeeded', 'successful', 'delivered', 'fulfilled', 'done', 'paid'], true)) return true;
    foreach (sj_items($d) as $it) if (!empty($it['credential'])) return true;
    return $s === '' && stripos((string) ($resp['message'] ?? ''), 'completed') !== false;
}
function sj_is_failed(array $d): bool { return in_array(sj_status_of($d), ['failed', 'cancelled', 'canceled', 'refunded', 'rejected', 'declined', 'error'], true); }

function acc_load(mysqli $c, int $id): ?array {
    $st = $c->prepare('SELECT * FROM account_orders WHERE id = ?'); $st->bind_param('i', $id); $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

/** The supplier explicitly failed/cancelled it: close the order and give the customer their money back, exactly once. */
function acc_fail_refund(mysqli $c, array $local, string $why): bool {
    $u = $c->prepare("UPDATE account_orders SET status = 'failed' WHERE id = ? AND status IN ('pending','review')");
    $u->bind_param('i', $local['id']); $u->execute();
    if ($u->affected_rows !== 1) return false;     // already settled by someone else (a retried webhook, a second page view)
    wallet_credit($c, (int) $local['user_id'], (float) $local['price_usd']);
    app_log('warning', 'accounts', "Order {$local['id']} was failed by the supplier, customer refunded: $why", ['user' => $local['user_id'], 'refund_usd' => $local['price_usd'], 'upstream' => $local['upstream_order_id'] ?? null]);
    return true;
}

/**
 * Apply what the supplier says about one order to our row. Safe to call any number of times (webhook retries, page refreshes, cron).
 * @return string 'completed' | 'failed' | 'pending'  (the order's status afterwards)
 */
function acc_apply_remote(mysqli $c, array $local, array $remote, ?SujanClient $sj = null, array $resp = []): string {
    if (!in_array($local['status'], ['pending', 'review'], true)) return $local['status'];   // already settled: never change it again
    if (sj_is_failed($remote)) { acc_fail_refund($c, $local, 'supplier status "' . sj_status_of($remote) . '"'); return 'failed'; }
    if (!sj_is_completed($remote, $resp)) return 'pending';

    $items = sj_items($remote);
    if (!$items && $sj && ($local['upstream_order_id'] ?? '') !== '') {      // "completed" but no credentials in this message: ask the supplier for the full order
        try { $remote = sj_order_data($sj->getOrder((string) $local['upstream_order_id'], 10)); $items = sj_items($remote); } catch (SujanException $e) { /* handled below */ }
    }
    if (!$items) {   // never mark it delivered without anything to deliver
        app_log('error', 'accounts', "Order {$local['id']}: the supplier says completed but sent no accounts", ['order' => $local['id'], 'upstream' => $local['upstream_order_id'] ?? null, 'remote_status' => sj_status_of($remote)]);
        return 'pending';
    }
    $actual = (isset($remote['total_amount_minor']) && is_numeric($remote['total_amount_minor'])) ? (int) $remote['total_amount_minor'] : (int) $local['cost_minor'];
    $enc    = enc_data(json_encode($items));
    $up     = (string) ($remote['id'] ?? $local['upstream_order_id'] ?? '');
    $u = $c->prepare("UPDATE account_orders SET status = 'completed', items_enc = ?, cost_minor = ?, upstream_order_id = IF(upstream_order_id IS NULL OR upstream_order_id = '', ?, upstream_order_id) WHERE id = ? AND status IN ('pending','review')");
    $u->bind_param('sisi', $enc, $actual, $up, $local['id']); $u->execute();
    if ($u->affected_rows !== 1) return 'completed';                                          // another request completed it first
    if ($actual !== (int) $local['cost_minor']) {                                            // supplier billed a different amount: the gain follows the real bill, at the purchase-day rate
        app_log('warning', 'accounts', 'Supplier charged a different amount than quoted', ['order' => $local['id'], 'expected_minor' => $local['cost_minor'], 'charged_minor' => $actual]);
        if (profit_has_columns($c, 'account_orders')) {
            $g = profit_snapshot_ngn((float) $local['price_usd'], $actual / 100, ((float) ($local['rate_used'] ?? 0)) ?: null);
            $ug = $c->prepare('UPDATE account_orders SET cost_usd = ?, gain_usd = ?, gain_ngn = ? WHERE id = ?');
            $ug->bind_param('dddi', $g['cost_usd'], $g['gain_usd'], $g['gain_ngn'], $local['id']); $ug->execute();
        }
    }
    app_log('info', 'accounts', "Order {$local['id']} completed", ['order' => $local['id'], 'user' => $local['user_id'], 'upstream' => $up, 'accounts' => count($items)]);
    return 'completed';
}

/** Ask the supplier about one pending order and apply the answer. Never throws: if the supplier cannot be reached the order simply stays as it is. */
function acc_sync_order(mysqli $c, SujanClient $sj, array $local, int $timeout = 10): string {
    if (!in_array($local['status'], ['pending', 'review'], true) || ($local['upstream_order_id'] ?? '') === '') return $local['status'];
    try { $remote = sj_order_data($sj->getOrder((string) $local['upstream_order_id'], $timeout)); }
    catch (SujanException $e) { return $local['status']; }                // already logged by the client; try again next time
    return acc_apply_remote($c, $local, $remote, $sj);
}

/** Sync the oldest pending orders (cron, or the admin "Check now" button). @return array{checked:int,completed:int,failed:int,still_pending:int} */
function acc_sync_pending(mysqli $c, SujanClient $sj, int $limit = 30): array {
    $res = $c->query("SELECT * FROM account_orders WHERE status = 'pending' AND upstream_order_id IS NOT NULL AND upstream_order_id <> '' AND created_at > NOW() - INTERVAL 7 DAY ORDER BY id ASC LIMIT " . (int) $limit);
    $out = ['checked' => 0, 'completed' => 0, 'failed' => 0, 'still_pending' => 0];
    while ($row = $res->fetch_assoc()) {
        $out['checked']++;
        $r = acc_sync_order($c, $sj, $row);
        if ($r === 'completed') $out['completed']++; elseif ($r === 'failed') $out['failed']++; else $out['still_pending']++;
    }
    return $out;
}

/* ---------------------------------------------------------------- webhook support ---------------------------------------------------------------- */
function sj_webhook_secret(mysqli $c): string {
    $e = trim((string) ($_ENV['SUJAN_WEBHOOK_SECRET'] ?? ''));
    if ($e !== '') return $e;
    try { $r = $c->query("SELECT v FROM app_settings WHERE k = 'sujan_webhook_secret'"); $v = $r ? ($r->fetch_row()[0] ?? '') : ''; return $v !== '' ? (string) dec_data($v) : ''; }
    catch (Throwable $ex) { return ''; }
}
/**
 * The docs say "verify the signature using HMAC-SHA256 with your webhook secret" but not which header carries it, so every
 * request header is compared with the expected digest (hex, optionally prefixed "sha256="). @return array{0:bool,1:?string} [valid, header name]
 */
function sj_signature_ok(string $raw, string $secret, array $server): array {
    $calc = hash_hmac('sha256', $raw, $secret);
    foreach ($server as $k => $v) {
        if (strpos((string) $k, 'HTTP_') !== 0 || !is_string($v)) continue;
        $val = strtolower(trim($v));
        if (strpos($val, 'sha256=') === 0) $val = substr($val, 7);
        if ($val !== '' && hash_equals($calc, $val)) return [true, substr((string) $k, 5)];
    }
    return [false, null];
}
