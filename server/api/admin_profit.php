<?php
// Admin-only: the profit settings for accounts and numbers (boosting's "Site order price" is saved by the existing dashboard form).
ini_set('display_errors', '0');
require_once '../connection.php';
require_once '../paginate.php';
require_once '../currency.php';

api_require_admin($connection);
$action = $_GET['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];

function profit_current(mysqli $c): array {
    $r = $c->query('SELECT sitePrice FROM admin WHERE id = 1');
    return [
        'rate'                => ngn_per_usd(),
        'boost_per_1000_usd'  => $r ? (float) ($r->fetch_row()[0] ?? 0) : 0.0,
        'accounts_pct'        => gain_setting('gain_accounts_pct', 'ACCOUNT_MARKUP_PERCENT', 30),
        'numbers_pct'         => gain_setting('gain_numbers_pct', 'NUMBER_MARKUP_PERCENT', 50),
        'numbers_min_usd'     => gain_setting('gain_numbers_min_usd', 'NUMBER_MIN_PRICE_USD', 0.20),
        'saved'               => ['accounts_pct' => app_setting('gain_accounts_pct') !== null, 'numbers_pct' => app_setting('gain_numbers_pct') !== null, 'numbers_min_usd' => app_setting('gain_numbers_min_usd') !== null],
        'table_ok'            => !empty($GLOBALS['__fx_table_ok']),
    ];
}
try {
    switch ($action) {
    case 'get':
        fx_settings($connection, true);
        api_json(['success' => true] + profit_current($connection));

    case 'save': {
        if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) api_json(['success' => false, 'message' => 'Session expired. Refresh the page.'], 419);
        fx_settings($connection, true);
        if (empty($GLOBALS['__fx_table_ok'])) api_json(['success' => false, 'message' => 'Run database/006_currency.sql first.'], 422);
        $fields = ['accounts_pct' => ['gain_accounts_pct', 0, 500], 'numbers_pct' => ['gain_numbers_pct', 0, 500], 'numbers_min_usd' => ['gain_numbers_min_usd', 0, 100]];
        $save = [];
        foreach ($fields as $k => [$key, $min, $max]) {
            if (!isset($in[$k]) || $in[$k] === '') continue;
            if (!is_numeric($in[$k]) || (float) $in[$k] < $min || (float) $in[$k] > $max) api_json(['success' => false, 'message' => "Enter a number between $min and $max for " . str_replace('_', ' ', $k) . '.'], 422);
            $save[$key] = (float) $in[$k];
        }
        if ($save) fx_set($connection, $save);
        app_log('info', 'admin', 'Profit settings changed', ['admin' => $_SESSION['admin_'] ?? null, 'new' => $save]);
        api_json(['success' => true, 'message' => 'Saved. New prices use these from now on; existing orders keep the gain they were sold with.']);
    }
    default: api_json(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    app_log_exception($e, 'admin', ['action' => $action]);
    api_json(['success' => false, 'message' => 'Something went wrong.'], 500);
}
