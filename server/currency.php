<?php
// Currency core.
//  * Money is STORED in USD (wallet balances, prices, deposits). Customers see USD or NGN depending on their setting.
//  * The USD->NGN rate lives in admin.usd_to_naria_rate (the field you already edit on the admin dashboard), so deposits,
//    prices and displays all use one number.
//  * Once a day the rate is fetched from an exchange-rate API, a margin is added (buffer + rounding up), and it is saved.
//    If every source fails, the existing rate simply stays. An admin can edit it by hand, which pauses the daily update.

require_once __DIR__ . '/logger.php';

if (!function_exists('env_num')) {
    function env_num(string $key, float $default): float {
        $v = $_ENV[$key] ?? '';
        return is_numeric($v) ? (float) $v : $default;
    }
}

/* ------------------------------------------------------------------ settings store ------------------------------------------------------------------ */
function fx_defaults(): array {
    return ['fx_mode' => 'auto', 'fx_buffer' => '5', 'fx_round' => '5', 'fx_raw' => '', 'fx_source' => '',
            'fx_fetched_at' => '0', 'fx_attempt_at' => '0', 'fx_error' => ''];
}
/** All fx_* settings (defaults filled in). Sets $GLOBALS['__fx_table_ok'] so callers can tell if the migration has been run. */
function fx_settings($c = null, bool $fresh = false): array {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $c = $c ?: ($GLOBALS['connection'] ?? null);
    $out = fx_defaults(); $GLOBALS['__fx_table_ok'] = false;
    if ($c) {
        try {
            $r = $c->query("SELECT k, v FROM app_settings WHERE k LIKE 'fx\\_%'");
            if ($r) { $GLOBALS['__fx_table_ok'] = true; while ($row = $r->fetch_assoc()) $out[$row['k']] = (string) $row['v']; }
        } catch (Throwable $e) { /* table missing: defaults */ }
    }
    return $cache = $out;
}
function fx_set(mysqli $c, array $kv): void {
    $st = $c->prepare('INSERT INTO app_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($kv as $k => $v) { $v = (string) $v; $st->bind_param('ss', $k, $v); $st->execute(); }
    fx_settings($c, true);
}

/* ------------------------------------------------------------------ the rate ------------------------------------------------------------------ */
/** NGN per 1 USD. Triggers the (rare) daily refresh when it is due. */
function ngn_per_usd(): float {
    static $rate = null;
    if ($rate !== null) return $rate;
    global $connection;
    $v = 0.0;
    try { $r = $connection->query('SELECT usd_to_naria_rate FROM admin WHERE usd_to_naria_rate > 0 ORDER BY id ASC LIMIT 1'); $v = $r ? (float) ($r->fetch_row()[0] ?? 0) : 0.0; }
    catch (Throwable $e) { $v = 0.0; }
    if ($v <= 0) $v = max(env_num('NGN_PER_USD', 1600), 1);
    $rate = $v;
    $new = fx_maybe_refresh($connection);
    if ($new !== null && $new > 0) $rate = $new;
    return $rate;
}

function fx_apply_margin(float $raw, float $buffer, float $step): float {
    $v = $raw + $buffer;
    if ($step > 0) $v = ceil(round($v / $step, 6)) * $step;   // round UP to the next multiple, e.g. 1345 + 5 -> 1350
    return round($v, 2);
}

/** @return array{rate:float,source:string} raw (unadjusted) USD->NGN from the first source that answers sanely. Throws if all fail. */
function fx_fetch_raw(): array {
    $pick = fn($j) => $j['usd']['ngn'] ?? null;
    $sources = [
        ['open.er-api.com',            'https://open.er-api.com/v6/latest/USD', fn($j) => (($j['result'] ?? '') === 'success') ? ($j['rates']['NGN'] ?? null) : null],
        ['currency-api (jsDelivr)',    'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/usd.json', $pick],
        ['currency-api (pages.dev)',   'https://latest.currency-api.pages.dev/v1/currencies/usd.json', $pick],
    ];
    $errors = [];
    foreach ($sources as [$name, $url, $extract]) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $res = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        if ($res === false || $code !== 200) { $errors[] = "$name: " . ($err ?: "HTTP $code"); app_log('warning', 'currency', "Exchange source failed: $name", ['url' => $url, 'http' => $code, 'curl_error' => $err, 'body' => substr((string) $res, 0, 500)]); continue; }
        $j = json_decode($res, true);
        $v = is_array($j) ? $extract($j) : null;
        if (!is_numeric($v) || (float) $v < 100 || (float) $v > 50000) { $errors[] = "$name: unusable answer"; app_log('warning', 'currency', "Exchange source gave an unusable rate: $name", ['url' => $url, 'value' => is_scalar($v) ? $v : gettype($v), 'body' => substr($res, 0, 500)]); continue; }   // sanity range: ignore garbage
        return ['rate' => (float) $v, 'source' => $name];
    }
    throw new RuntimeException(implode('; ', $errors));
}

/**
 * Fetch, add the margin, save. Never throws. $force = admin pressed "Fetch now" (skips the 24h and the 30%-jump checks).
 * @return array{ok:bool,message:string,rate?:float,raw?:float,source?:string}
 */
function fx_refresh(mysqli $c, bool $force = false): array {
    $lock = @fopen(sys_get_temp_dir() . '/by_fx.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return ['ok' => false, 'message' => 'Another update is already running.'];
    try {
        $s = fx_settings($c, true);
        if (!$GLOBALS['__fx_table_ok']) return ['ok' => false, 'message' => 'Run database/006_currency.sql first.'];
        if (!$force && time() - (int) $s['fx_fetched_at'] < 86400) return ['ok' => true, 'message' => 'Already up to date.'];
        fx_set($c, ['fx_attempt_at' => time()]);

        try { $raw = fx_fetch_raw(); }
        catch (Throwable $e) {
            fx_set($c, ['fx_error' => $e->getMessage()]);
            app_log('error', 'currency', 'Rate update failed, keeping the current rate: ' . $e->getMessage(), ['forced' => $force]);
            return ['ok' => false, 'message' => 'Could not fetch a new rate, so the current rate stays. (' . $e->getMessage() . ')'];
        }
        $final = fx_apply_margin($raw['rate'], (float) $s['fx_buffer'], (float) $s['fx_round']);

        $r   = $c->query('SELECT usd_to_naria_rate FROM admin WHERE id = 1');
        $old = $r ? (float) ($r->fetch_row()[0] ?? 0) : 0.0;
        if (!$force && $old > 0 && abs($final - $old) / $old > 0.30) {
            $msg = sprintf('Fetched rate %s differs from the current %s by more than 30%%, so it was not applied. Check it and set it by hand if it is right.', number_format($final, 2), number_format($old, 2));
            fx_set($c, ['fx_error' => $msg, 'fx_raw' => $raw['rate'], 'fx_source' => $raw['source']]);
            return ['ok' => false, 'message' => $msg];
        }
        $st = $c->prepare('UPDATE admin SET usd_to_naria_rate = ? WHERE id = 1');
        $v = number_format($final, 2, '.', '');
        $st->bind_param('s', $v); $st->execute();
        fx_set($c, ['fx_raw' => $raw['rate'], 'fx_source' => $raw['source'], 'fx_fetched_at' => time(), 'fx_error' => '']);
        app_log('info', 'currency', sprintf('Rate updated: fetched %s + %s buffer, rounded to %s', $raw['rate'], $s['fx_buffer'], number_format($final, 2)), ['source' => $raw['source'], 'old_rate' => $old, 'new_rate' => $final, 'forced' => $force]);
        return ['ok' => true, 'message' => 'Rate updated.', 'rate' => $final, 'raw' => $raw['rate'], 'source' => $raw['source']];
    } catch (Throwable $e) {
        app_log_exception($e, 'currency', ['stage' => 'fx_refresh']);
        return ['ok' => false, 'message' => 'Rate update failed. The current rate stays.'];
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}
/** Lazy daily refresh, used when no cron is set up. At most one attempt per hour; returns the new rate if it changed. */
function fx_maybe_refresh(mysqli $c): ?float {
    try {
        $s = fx_settings($c);
        if (empty($GLOBALS['__fx_table_ok']) || $s['fx_mode'] !== 'auto') return null;
        $now = time();
        if ($now - (int) $s['fx_fetched_at'] < 86400 || $now - (int) $s['fx_attempt_at'] < 3600) return null;
        $r = fx_refresh($c, false);
        return !empty($r['rate']) ? (float) $r['rate'] : null;
    } catch (Throwable $e) { return null; }
}

/* ------------------------------------------------------------------ profit settings ------------------------------------------------------------------ */
/** A saved gain_* setting (Admin Dashboard), or null if none was saved. */
function app_setting(string $key): ?string {
    static $all = null;
    if ($all === null) {
        $all = []; global $connection;
        try { $r = $connection->query("SELECT k, v FROM app_settings WHERE k LIKE 'gain\\_%'"); if ($r) while ($row = $r->fetch_assoc()) $all[$row['k']] = (string) $row['v']; }
        catch (Throwable $e) { /* table missing: .env is used */ }
    }
    return $all[$key] ?? null;
}
/** Saved value if there is one, otherwise the .env value, otherwise the default. */
function gain_setting(string $key, string $envKey, float $default): float {
    $v = app_setting($key);
    return ($v !== null && is_numeric($v)) ? (float) $v : env_num($envKey, $default);
}

/* ------------------------------------------------------------------ pricing helpers ------------------------------------------------------------------ */
/** Turn a naira price into the USD amount we store, rounded UP to a clean naira step so customers see round numbers (e.g. N9,100). */
function price_usd_from_ngn(float $ngn, int $step = 10): float {
    $ngn = max($step, ceil(round($ngn / $step, 6)) * $step);
    return round($ngn / ngn_per_usd(), 4);
}
function price_usd_from_usd(float $usd, int $step = 10): float { return price_usd_from_ngn($usd * ngn_per_usd(), $step); }

/* ------------------------------------------------------------------ display helpers ------------------------------------------------------------------ */
function currency_code(): string { return (($GLOBALS['display_currency'] ?? 'NGN') === 'USD') ? 'USD' : 'NGN'; }
function fmt_money_usd(float $usd, ?string $code = null): string {
    $code = $code ?? currency_code();
    if ($code === 'NGN') { $n = $usd * ngn_per_usd(); return '₦' . number_format($n, abs($n) < 100 ? 2 : 0); }
    return '$' . number_format($usd, 2);
}
function currency_context(): array {
    $code = currency_code();
    return ['code' => $code, 'symbol' => $code === 'NGN' ? '₦' : '$', 'rate' => ngn_per_usd()];
}
