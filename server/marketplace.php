<?php
// Shared helpers for the accounts + virtual numbers features.
function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
function env_num(string $key, float $default): float {
    $v = $_ENV[$key] ?? '';
    return is_numeric($v) ? (float)$v : $default;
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
/** NGN per 1 USD. Uses the rate you already set in Admin Dashboard > settings (admin.usd_to_naria_rate); .env NGN_PER_USD is only a fallback. */
function ngn_per_usd(): float {
    static $rate = null;
    if ($rate !== null) return $rate;
    global $connection;
    try {
        $r = $connection->query('SELECT usd_to_naria_rate FROM admin WHERE usd_to_naria_rate > 0 ORDER BY id ASC LIMIT 1');
        $v = $r ? (float)($r->fetch_row()[0] ?? 0) : 0;
    } catch (Throwable $e) { $v = 0; }
    return $rate = $v > 0 ? $v : max(env_num('NGN_PER_USD', 1600), 1);
}
/** Supplier prices are NGN minor units (kobo). Convert to the wallet's USD, add your markup. */
function usd_from_minor(int $minor): float {
    $markup = env_num('ACCOUNT_MARKUP_PERCENT', 30);
    return max(0.01, round(($minor / 100 / ngn_per_usd()) * (1 + $markup / 100), 2));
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
