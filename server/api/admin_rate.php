<?php
// Admin-only: exchange-rate status, settings and "fetch now". The rate itself is edited by hand on the admin dashboard form.
ini_set('display_errors', '0');
require_once '../connection.php';
require_once '../paginate.php';
require_once '../currency.php';

api_require_admin($connection);
$action = $_GET['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];

function rate_status(mysqli $c): array {
    $s = fx_settings($c, true);
    $r = $c->query('SELECT usd_to_naria_rate FROM admin WHERE id = 1');
    $fetched = (int) $s['fx_fetched_at'];
    return [
        'rate' => $r ? (float) ($r->fetch_row()[0] ?? 0) : 0, 'mode' => $s['fx_mode'], 'buffer' => (float) $s['fx_buffer'], 'round' => (float) $s['fx_round'],
        'raw' => $s['fx_raw'] === '' ? null : (float) $s['fx_raw'], 'source' => $s['fx_source'],
        'fetched_ago' => $fetched ? max(0, time() - $fetched) : null, 'error' => $s['fx_error'], 'table_ok' => !empty($GLOBALS['__fx_table_ok']),
    ];
}
function need_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) api_json(['success' => false, 'message' => 'Session expired. Refresh the page.'], 419);
}

try {
    switch ($action) {
    case 'status':
        api_json(['success' => true] + rate_status($connection));

    case 'save': {   // auto on/off, buffer, rounding
        need_csrf();
        $mode = ($in['mode'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
        $buf  = is_numeric($in['buffer'] ?? null) ? max(0, min(500, (float) $in['buffer'])) : 5;
        $rnd  = is_numeric($in['round'] ?? null)  ? max(0, min(100, (float) $in['round']))  : 5;
        fx_set($connection, ['fx_mode' => $mode, 'fx_buffer' => $buf, 'fx_round' => $rnd]);
        api_json(['success' => true, 'message' => 'Saved.'] + rate_status($connection));
    }

    case 'fetch': {  // fetch now, apply immediately
        need_csrf();
        $r = fx_refresh($connection, true);
        api_json(['success' => $r['ok'], 'message' => $r['message']] + rate_status($connection), $r['ok'] ? 200 : 502);
    }

    default: api_json(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    app_log_exception($e, 'currency', ['action' => $action ?? null]);
    api_json(['success' => false, 'message' => 'Something went wrong.'], 500);
}
