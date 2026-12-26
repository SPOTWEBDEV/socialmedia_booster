<?php
// Wallet balances at the three upstream providers, for the admin dashboard.
// Each lookup is cached for 60 seconds and has a short timeout, so a slow provider can never slow the dashboard down.
require_once __DIR__ . '/sujan.php';
require_once __DIR__ . '/smsman.php';

function _bal_cached(string $key, callable $fetch, int $ttl = 60): array {
    $file = sys_get_temp_dir() . '/by_bal_' . md5($key . ($_ENV['APP_URL'] ?? '')) . '.json';
    if (is_file($file) && time() - filemtime($file) < $ttl) {
        $c = json_decode((string) file_get_contents($file), true);
        if (is_array($c)) return $c;
    }
    try { $r = ['ok' => true] + $fetch(); }
    catch (Throwable $e) { app_log_exception($e, 'balances', ['provider' => $key], 'warning'); $r = ['ok' => false]; }
    if ($r['ok']) @file_put_contents($file, json_encode($r), LOCK_EX);   // never cache failures
    return $r;
}
function _bal_fmt(array $r): string {
    if (!$r['ok']) return '—';
    $cur = strtoupper((string) $r['currency']);
    $sym = ['USD' => '$', 'NGN' => '₦', 'EUR' => '€', 'GBP' => '£'][$cur] ?? ($cur === '' ? '' : $cur . ' ');
    return $sym . number_format((float) $r['amount'], 2);
}
/** @return array<int,array{label:string,value:string,ok:bool,icon:string,color:string,hint:string}> */
function provider_balances($boostApi): array {
    $boost = _bal_cached('boost', function () use ($boostApi) {
        $b = $boostApi->balance();
        return ['amount' => (float) ($b->balance ?? 0), 'currency' => (string) ($b->currency ?? 'USD')];
    });
    $acct = ($_ENV['SUJAN_API_KEY'] ?? '') === '' ? ['ok' => false] : _bal_cached('sujan', function () {
        $r = (new SujanClient())->balance(); $d = $r['data'] ?? $r;
        $amt = isset($d['balance_minor']) ? $d['balance_minor'] / 100 : ($d['balance'] ?? $d['available_balance'] ?? null);
        if ($amt === null) throw new RuntimeException('Unrecognised /balance response');
        return ['amount' => (float) $amt, 'currency' => (string) ($d['currency'] ?? 'NGN')];
    });
    $phone = !SmsManClient::configured() ? ['ok' => false] : _bal_cached('smsman', function () {
        // The SMS-Man docs do not state the balance currency. It is shown in the same unit as their prices, converted with
        // SMSMAN_USD_PER_UNIT; until that is set the raw figure is shown with no currency symbol.
        $raw  = (new SmsManClient())->balance();
        $unit = is_numeric($_ENV['SMSMAN_USD_PER_UNIT'] ?? '') ? (float) $_ENV['SMSMAN_USD_PER_UNIT'] : 0.0;
        return $unit > 0 ? ['amount' => $raw * $unit, 'currency' => 'USD'] : ['amount' => $raw, 'currency' => ''];
    });
    return [
        ['label' => 'Boosting balance',        'value' => _bal_fmt($boost), 'ok' => $boost['ok'], 'icon' => 'bi-rocket-takeoff', 'color' => 'blue',    'hint' => 'Boosting provider', 'low' => $boost['ok'] && (float) $boost['amount'] <= 0],
        ['label' => 'Social accounts balance', 'value' => _bal_fmt($acct),  'ok' => $acct['ok'],  'icon' => 'bi-person-badge',   'color' => 'violet',  'hint' => 'Accounts supplier', 'low' => $acct['ok'] && (float) $acct['amount'] <= 0],
        ['label' => 'Virtual numbers balance', 'value' => _bal_fmt($phone), 'ok' => $phone['ok'], 'icon' => 'bi-phone',          'color' => 'emerald', 'hint' => 'SMS-Man', 'low' => $phone['ok'] && (float) $phone['amount'] < (float) ($_ENV['SMSMAN_MIN_BALANCE_USD'] ?? 10),
         'alert' => 'Below $' . ($_ENV['SMSMAN_MIN_BALANCE_USD'] ?? 10) . ': SMS-Man purchases will not work. Top up now.'],
    ];
}
