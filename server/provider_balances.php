<?php
// Wallet balances at the three upstream providers, for the admin dashboard.
// Each lookup is cached for 60 seconds and has a short timeout, so a slow provider can never slow the dashboard down.
require_once __DIR__ . '/sujan.php';
require_once __DIR__ . '/twilio.php';

function _bal_cached(string $key, callable $fetch, int $ttl = 60): array {
    $file = sys_get_temp_dir() . '/by_bal_' . md5($key . ($_ENV['APP_URL'] ?? '')) . '.json';
    if (is_file($file) && time() - filemtime($file) < $ttl) {
        $c = json_decode((string) file_get_contents($file), true);
        if (is_array($c)) return $c;
    }
    try { $r = ['ok' => true] + $fetch(); }
    catch (Throwable $e) { error_log('provider balance ' . $key . ': ' . $e->getMessage()); $r = ['ok' => false]; }
    if ($r['ok']) @file_put_contents($file, json_encode($r), LOCK_EX);   // never cache failures
    return $r;
}
function _bal_fmt(array $r): string {
    if (!$r['ok']) return '—';
    $sym = ['USD' => '$', 'NGN' => '₦', 'EUR' => '€', 'GBP' => '£'][strtoupper($r['currency'])] ?? (strtoupper($r['currency']) . ' ');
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
    $phone = ($_ENV['TWILIO_ACCOUNT_SID'] ?? '') === '' ? ['ok' => false] : _bal_cached('twilio', function () {
        $b = (new TwilioClient())->balance();
        return ['amount' => $b['balance'], 'currency' => $b['currency']];
    });
    return [
        ['label' => 'Boosting balance',        'value' => _bal_fmt($boost), 'ok' => $boost['ok'], 'icon' => 'bi-rocket-takeoff', 'color' => 'blue',   'hint' => 'Boosting provider'],
        ['label' => 'Social accounts balance', 'value' => _bal_fmt($acct),  'ok' => $acct['ok'],  'icon' => 'bi-person-badge',   'color' => 'violet', 'hint' => 'Accounts supplier'],
        ['label' => 'Virtual numbers balance', 'value' => _bal_fmt($phone), 'ok' => $phone['ok'], 'icon' => 'bi-phone',          'color' => 'emerald','hint' => 'Twilio'],
    ];
}
