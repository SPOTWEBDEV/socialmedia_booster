<?php
// Boost orders API.
//
// What changed from the previous version:
//  * Every action now requires a login. updateOrder / deleteOrder / fetchAllOrders are admin-only;
//    fetchUserOrders always uses the SIGNED-IN customer (a posted userId is ignored);
//    fetchSingleOrder is allowed for admins or the order's owner.
//  * Lists are paged (page, per_page; default 20, max 100) and searchable (q) on the server.
//  * Live provider status is fetched with ONE batched call per page (multiStatus) instead of one call per row.
//  * Errors are logged, not shown, so JSON stays valid.
error_reporting(E_ALL);
ini_set('display_errors', 0);

header('Content-Type: application/json');

require_once '../connection.php';
require_once '../paginate.php';
require_once '../controller/boosting.php';
require_once '../profit.php';

$api = new Api($api_key);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json(["success" => false, "message" => "Direct browser access denied. Send a POST request."], 405);
}

if (!isset($_POST['action'])) {
    api_json(["success" => false, "message" => "No action specified in request keys."], 400);
}

$action = $_POST['action'];

try {
    switch ($action) {

        case 'fetchAllOrders': {
            api_require_admin($connection);
            [$page, $per, $off] = page_args(20, 100);
            [$where, $types, $params] = order_filters(api_arg('q'), null);
            $total = db_count($connection, "SELECT COUNT(*) FROM user_orders JOIN users ON users.id = user_orders.user$where", $types, $params);
            $rows  = db_all($connection,
                "SELECT user_orders.*, users.fullname FROM user_orders JOIN users ON users.id = user_orders.user$where ORDER BY user_orders.id DESC LIMIT ? OFFSET ?",
                $types . 'ii', array_merge($params, [$per, $off]));
            $out = ["success" => true, "data" => attach_live_status($api, $rows)] + page_meta($total, $page, $per);
            if (api_arg('stats') === '1') {
                $g = profit_has_columns($connection, 'user_orders') ? ", COALESCE(SUM(gain_usd),0) AS gain_usd, COALESCE(SUM(gain_ngn),0) AS gain_ngn" : '';
                $out['stats'] = db_one($connection, "SELECT COUNT(*) AS total, COALESCE(SUM(CAST(order_price AS DECIMAL(14,2))),0) AS revenue$g FROM user_orders");
            }
            api_json($out);
        }

        case 'fetchUserOrders': {
            $uid = api_require_user();
            [$page, $per, $off] = page_args(20, 100);
            [$where, $types, $params] = order_filters(api_arg('q'), $uid);
            $total = db_count($connection, "SELECT COUNT(*) FROM user_orders JOIN users ON users.id = user_orders.user$where", $types, $params);
            $rows  = db_all($connection,
                "SELECT user_orders.*, users.fullname FROM user_orders JOIN users ON users.id = user_orders.user$where ORDER BY user_orders.id DESC LIMIT ? OFFSET ?",
                $types . 'ii', array_merge($params, [$per, $off]));
            $out = ["success" => true, "data" => strip_private_fields(attach_live_status($api, $rows))] + page_meta($total, $page, $per);
            if (api_arg('stats') === '1') {
                $out['stats'] = db_one($connection, "SELECT COUNT(*) AS total, COALESCE(SUM(CAST(order_price AS DECIMAL(14,4))),0) AS revenue FROM user_orders WHERE user = ?", 'i', [$uid]);
            }
            api_json($out);
        }

        case 'fetchSingleOrder': {
            if (!isset($_POST['id'])) api_json(["success" => false, "message" => "Missing Order ID"], 422);
            $order = db_one($connection, "SELECT * FROM user_orders WHERE id = ?", 'i', [(int) $_POST['id']]);
            if ($order && !api_is_admin($connection)) {
                if ((int) $order['user'] !== api_require_user()) api_json(["success" => false, "message" => "Not allowed."], 403);
            } elseif (!$order && !api_is_admin($connection)) {
                api_require_user();
            }
            if ($order && !api_is_admin($connection)) $order = strip_private_fields([$order])[0];
            api_json(["success" => true, "data" => $order]);
        }

        case 'updateOrder': {
            api_require_admin($connection);
            if (!isset($_POST['id'], $_POST['status'], $_POST['remains'])) {
                api_json(["success" => false, "message" => "Missing Update Parameters"], 422);
            }
            api_json(["success" => updateOrder($connection, (int) $_POST['id'], (string) $_POST['status'], (int) $_POST['remains'])]);
        }

        case 'deleteOrder': {
            api_require_admin($connection);
            if (!isset($_POST['id'])) api_json(["success" => false, "message" => "Missing Order ID"], 422);
            api_json(["success" => deleteOrder($connection, (int) $_POST['id'])]);
        }

        default:
            api_json(["success" => false, "message" => "Invalid action: " . $action], 400);
    }
} catch (Throwable $e) {
    app_log_exception($e, 'orders', ['action' => $action ?? null]);
    api_json(["success" => false, "message" => "Could not load orders. Please try again."], 500);
}


/** WHERE clause for the order lists. $userId = null for the admin list. */
function order_filters(string $q, ?int $userId): array
{
    $where = []; $types = ''; $params = [];
    if ($userId !== null) { $where[] = 'user_orders.user = ?'; $types .= 'i'; $params[] = $userId; }
    if ($q !== '') {
        $like = like_arg($q);
        $clause = 'user_orders.order_id LIKE ? OR user_orders.order_name LIKE ? OR user_orders.social_url LIKE ? OR user_orders.public_id LIKE ?';
        $types .= 'ssss'; array_push($params, $like, $like, $like, $like);
        if ($userId === null) { $clause .= ' OR users.fullname LIKE ?'; $types .= 's'; $params[] = $like; }
        if (ctype_digit($q))  { $clause .= ' OR user_orders.id = ?';    $types .= 'i'; $params[] = (int) $q; }
        $where[] = "($clause)";
    }
    return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $types, $params];
}

/** One provider call for the whole page, then the same field mapping as before. */
/** Margin fields that only the admin may see. Removed from everything a customer can fetch. */
function strip_private_fields(array $rows): array
{
    foreach ($rows as &$r) unset($r['sub_price'], $r['cost_usd'], $r['gain_usd'], $r['gain_ngn'], $r['rate_used'], $r['gain_estimated']);
    return $rows;
}

function attach_live_status(Api $api, array $rows): array
{
    $ids = [];
    foreach ($rows as $r) if (!empty($r['order_id'])) $ids[] = (string) $r['order_id'];
    $ids = array_values(array_unique($ids));

    $map = [];
    if ($ids) {
        try {
            $res = (array) $api->multiStatus($ids);
            if (count($ids) === 1 && isset($res['status'])) $res = [$ids[0] => $res];   // some panels answer a single id flat
            foreach ($res as $oid => $st) $map[(string) $oid] = (array) $st;
        } catch (Throwable $e) {
            app_log_exception($e, 'boosting', ['stage' => 'multiStatus', 'order_ids' => array_slice($ids, 0, 50)], 'warning');
        }
    }

    foreach ($rows as &$row) {
        $s = $map[(string) ($row['order_id'] ?? '')] ?? [];
        if (isset($s['error'])) $s = [];
        $row['status']          = $s['status'] ?? "Unknown";
        $row['charge_api']      = $s['charge'] ?? "N/A";
        $row['start_count_api'] = $s['start_count'] ?? "N/A";
        $row['remains_api']     = $s['remains'] ?? "N/A";
        $row['currency_api']    = $s['currency'] ?? ($row['currency'] ?? 'USD');
    }
    return $rows;
}

/* ✅ Update order */
function updateOrder($connection, $id, $status, $remains)
{
    try {
        $stmt = $connection->prepare("UPDATE user_orders SET status = ?, remains = ? WHERE id = ?");
        $stmt->bind_param("sii", $status, $remains, $id);
        return $stmt->execute();
    } catch (Throwable $e) {
        app_log_exception($e, 'orders', ['stage' => 'updateOrder', 'order' => $id]);
        return false;
    }
}

/* ✅ Delete order (Admin only) */
function deleteOrder($connection, $id)
{
    $stmt = $connection->prepare("DELETE FROM user_orders WHERE id = ?");
    $stmt->bind_param("i", $id);
    return $stmt->execute();
}
