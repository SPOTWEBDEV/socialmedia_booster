<?php
// Gain (profit) snapshots.
//
//   gain = what the customer paid  -  what the supplier charged us
//
// The gain is worked out ONCE, when the order is placed, and saved in BOTH currencies together with the exchange rate used.
// It is never recalculated, so a later change in the rate cannot change an old order's naira or dollar gain.
require_once __DIR__ . '/currency.php';

/** True when migration 007 has been run for this table (so purchase code can fall back safely before that). */
function profit_has_columns(mysqli $c, string $table): bool {
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    try { $r = $c->query("SHOW COLUMNS FROM `$table` LIKE 'gain_ngn'"); return $cache[$table] = ($r && $r->num_rows > 0); }
    catch (Throwable $e) { return $cache[$table] = false; }
}

/**
 * Dollar-based orders (boosting, virtual numbers): cost and price are known in USD, the naira gain is the dollar gain at today's rate.
 * @return array{cost_usd:float,gain_usd:float,gain_ngn:float,rate_used:float}
 */
function profit_snapshot(float $priceUsd, float $costUsd, ?float $rate = null): array {
    $rate    = $rate ?: ngn_per_usd();
    $gainUsd = round($priceUsd - $costUsd, 4);
    return ['cost_usd' => round($costUsd, 4), 'gain_usd' => $gainUsd, 'gain_ngn' => round($gainUsd * $rate, 2), 'rate_used' => round($rate, 2)];
}

/**
 * Naira-based orders (accounts): the supplier bills in naira, so the naira gain is exact (the price is a clean naira amount);
 * the dollar figures are derived once at the purchase rate.
 */
function profit_snapshot_ngn(float $priceUsd, float $costNgn, ?float $rate = null): array {
    $rate     = $rate ?: ngn_per_usd();
    $priceNgn = round($priceUsd * $rate);              // prices are multiples of N10, so this recovers the exact naira price
    $gainNgn  = round($priceNgn - $costNgn, 2);
    return ['cost_usd' => round($costNgn / $rate, 4), 'gain_usd' => round($gainNgn / $rate, 4), 'gain_ngn' => $gainNgn, 'rate_used' => round($rate, 2)];
}

/**
 * The provider's real price per 1,000 for a service, looked up on the SERVER from the provider's service list (cached 5 minutes).
 * The order form also sends a price, but a browser can send anything, so that value is never used for charging.
 * Returns null if the price cannot be confirmed (provider down, service no longer listed); the order is then refused.
 * @param object $api  the provider client (needs ->services())
 */
function provider_rate_for($api, int $serviceId): ?float {
    $file = sys_get_temp_dir() . '/by_rates_' . md5((string) ($GLOBALS['api_key'] ?? '')) . '.json';
    $map  = (is_file($file) && time() - filemtime($file) < 300) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($map)) {
        try {
            $list = $api->services(); $map = [];
            foreach ((array) $list as $svc) {
                $svc = (array) $svc;
                if (isset($svc['service'], $svc['rate']) && is_numeric($svc['rate'])) $map[(int) $svc['service']] = (float) $svc['rate'];
            }
        } catch (Throwable $e) { app_log_exception($e, 'boosting', ['stage' => 'price lookup', 'service' => $serviceId], 'warning'); return null; }
        if (!$map) { app_log('warning', 'boosting', 'The provider returned no services while confirming a price', ['service' => $serviceId, 'answer' => substr((string) json_encode($list ?? null), 0, 300)]); return null; }
        @file_put_contents($file, json_encode($map), LOCK_EX);
    }
    return $map[$serviceId] ?? null;
}
