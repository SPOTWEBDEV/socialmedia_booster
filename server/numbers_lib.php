<?php
// Shared virtual-number logic (used by the customer API, the cron job and the admin API) so every path refunds the same way.
require_once __DIR__ . '/smsman.php';
require_once __DIR__ . '/marketplace.php';

/** Cached JSON helper (file cache in the system temp dir). */
function nl_cached(string $key, int $ttl, callable $fetch) {
    $file = sys_get_temp_dir() . '/by_sm_' . md5($key . ($_ENV['SMSMAN_API_KEY'] ?? '')) . '.json';
    if (is_file($file) && time() - filemtime($file) < $ttl) { $c = json_decode((string) file_get_contents($file), true); if ($c !== null) return $c; }
    $v = $fetch();
    @file_put_contents($file, json_encode($v), LOCK_EX);
    return $v;
}

/** Selling is only enabled once you tell us what unit SMS-Man prices are in (so we can never undercharge by mistake). */
function nl_enabled(): bool { return SmsManClient::configured() && is_numeric($_ENV['SMSMAN_USD_PER_UNIT'] ?? '') && (float) $_ENV['SMSMAN_USD_PER_UNIT'] > 0; }

/** Customer price in USD from SMS-Man's cost (markup, minimum price, then rounded up to a clean naira amount). */
function nl_price_usd(float $cost): float {
    $usd    = $cost * (float) ($_ENV['SMSMAN_USD_PER_UNIT'] ?? 0);
    $markup = is_numeric($_ENV['NUMBER_MARKUP_PERCENT'] ?? '') ? (float) $_ENV['NUMBER_MARKUP_PERCENT'] : 50.0;
    $floor  = is_numeric($_ENV['NUMBER_MIN_PRICE_USD'] ?? '') ? (float) $_ENV['NUMBER_MIN_PRICE_USD'] : 0.20;
    return price_usd_from_usd(max($floor, $usd * (1 + $markup / 100)));
}
function nl_wait_minutes(): int { return max(3, (int) ($_ENV['NUMBER_WAIT_MINUTES'] ?? 15)); }

/**
 * Close a waiting activation as cancelled/expired and refund the customer exactly once.
 * The conditional UPDATE is the lock: a double click or a cron/user race cannot refund twice.
 */
function nl_refund(mysqli $c, array $row, string $newStatus): bool {
    $st = $c->prepare("UPDATE virtual_numbers SET status = ?, finished_at = NOW() WHERE id = ? AND status = 'waiting'");
    $st->bind_param('si', $newStatus, $row['id']); $st->execute();
    if ($st->affected_rows !== 1) return false;
    wallet_credit($c, (int) $row['user_id'], (float) $row['price_usd']);
    return true;
}
/** Record a received code once, and tell SMS-Man the activation is complete. */
function nl_mark_received(mysqli $c, SmsManClient $sm, array $row, string $code): void {
    $st = $c->prepare("UPDATE virtual_numbers SET status = 'received', sms_code = ?, finished_at = NOW() WHERE id = ? AND status = 'waiting'");
    $st->bind_param('si', $code, $row['id']); $st->execute();
    try { $sm->setStatus((int) $row['request_id'], 'close'); } catch (Throwable $e) { error_log('smsman close failed: ' . $e->getMessage()); }
}
/**
 * Look at one waiting row: code arrived -> received; time is up with no code -> reject at SMS-Man and refund.
 * Returns the row's resulting status.
 */
function nl_refresh(mysqli $c, SmsManClient $sm, array $row): string {
    if ($row['status'] !== 'waiting') return $row['status'];
    try {
        $r = $sm->getSms((int) $row['request_id']);
        if ($r['code'] !== null) { nl_mark_received($c, $sm, $row, $r['code']); return 'received'; }
    } catch (SmsManException $e) {
        if (!$e->definite) return 'waiting';   // temporary problem: look again next time
        error_log('smsman get-sms #' . $row['id'] . ': ' . $e->getMessage());
    }
    if (strtotime($row['expires_at']) < time()) {
        try { $sm->setStatus((int) $row['request_id'], 'reject'); } catch (Throwable $e) { error_log('smsman reject failed: ' . $e->getMessage()); }
        return nl_refund($c, $row, 'expired') ? 'expired' : 'waiting';
    }
    return 'waiting';
}
