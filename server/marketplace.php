<?php
// Shared helpers for the accounts + virtual numbers features.
require_once __DIR__ . '/currency.php';   // env_num(), ngn_per_usd(), price helpers, display helpers
function json_out(array $data, int $code = 200): void {
    if (($data['success'] ?? true) === false && !isset($data['ref'])) $data['ref'] = app_request_id();   // lets a customer report be matched to its log entry
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }
}
function csrf_check(): void {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $sent)) json_out(['success' => false, 'message' => 'Session expired. Refresh the page.'], 419);
}
/** Returns the signed-in, active user's id or ends the request with JSON. */
function require_user_json(mysqli $c): int {
    if (empty($_SESSION['user_id'])) json_out(['success' => false, 'message' => 'Please sign in.'], 401);
    $id = (int)$_SESSION['user_id'];
    $st = $c->prepare('SELECT status FROM users WHERE id = ?');
    $st->bind_param('i', $id); $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row || $row['status'] !== 'active') json_out(['success' => false, 'message' => 'Your account cannot place orders right now.'], 403);
    return $id;
}
/** Supplier prices are NGN minor units (kobo). Customer price = cost + markup, rounded up to a clean naira amount, stored as USD. */
function usd_from_minor(int $minor): float {
    $markup = gain_setting('gain_accounts_pct', 'ACCOUNT_MARKUP_PERCENT', 30);
    return price_usd_from_ngn(($minor / 100) * (1 + $markup / 100));
}
function user_balance(mysqli $c, int $uid): float {
    $st = $c->prepare('SELECT balance FROM users WHERE id = ?');
    $st->bind_param('i', $uid); $st->execute();
    return (float)($st->get_result()->fetch_assoc()['balance'] ?? 0);
}
/** Atomic debit: succeeds only if the balance covers it, so double-clicks can't overspend. */
function wallet_debit(mysqli $c, int $uid, float $amt): bool {
    $st = $c->prepare('UPDATE users SET balance = CAST(balance AS DECIMAL(14,4)) - ? WHERE id = ? AND CAST(balance AS DECIMAL(14,4)) >= ?');
    $st->bind_param('did', $amt, $uid, $amt); $st->execute();
    return $st->affected_rows === 1;
}
function wallet_credit(mysqli $c, int $uid, float $amt): void {
    $st = $c->prepare('UPDATE users SET balance = CAST(balance AS DECIMAL(14,4)) + ? WHERE id = ?');
    $st->bind_param('di', $amt, $uid); $st->execute();
}

/** Admin-only JSON gate (same session key as server/auth/admin.php). */
function require_admin_json(mysqli $c): int {
    if (empty($_SESSION['admin_'])) json_out(['success' => false, 'message' => 'Admin sign-in required.'], 401);
    $id = (int)$_SESSION['admin_'];
    $st = $c->prepare('SELECT id FROM admin WHERE id = ?');
    $st->bind_param('i', $id); $st->execute();
    if (!$st->get_result()->fetch_assoc()) json_out(['success' => false, 'message' => 'Admin sign-in required.'], 401);
    return $id;
}

/** Supplier fields are not always plain text (e.g. platform may be {"id":3,"name":"Facebook"}). Always return a string. */
function flat_text($v, string $default = ''): string {
    if (is_array($v)) {
        foreach (['name', 'title', 'label', 'slug', 'platform'] as $k) if (isset($v[$k]) && is_scalar($v[$k])) return (string) $v[$k];
        foreach ($v as $x) if (is_scalar($x)) return (string) $x;
        return $default;
    }
    return is_scalar($v) && (string) $v !== '' ? (string) $v : $default;
}
function flat_int($v): int {
    if (is_array($v)) foreach (['available', 'count', 'stock', 'quantity', 'total'] as $k) if (isset($v[$k]) && is_numeric($v[$k])) return (int) $v[$k];
    return is_numeric($v) ? (int) $v : 0;
}
/** Unit price in minor units from whichever shape the supplier uses. */
function price_minor_of(array $p): int {
    foreach ([$p['price_minor'] ?? null, $p['pricing']['price_minor'] ?? null, $p['price']['minor'] ?? null, $p['price']['price_minor'] ?? null, $p['unit_price_minor'] ?? null] as $c) {
        if (is_numeric($c)) return (int) $c;
    }
    return 0;
}
