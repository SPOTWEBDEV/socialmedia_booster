<?php
ini_set('display_errors', '0');   // keep PHP warnings out of the JSON
// Paged user list for the admin Users and Email Campaign pages.
// POST/GET: page, per_page (max 100), q, status, stats=1 (include totals)
// Security: admin only, and only the columns the pages need (never password / otp).
require '../connection.php';
require '../paginate.php';

api_require_admin($connection);
[$page, $per, $off] = page_args(25, 100);
$q      = api_arg('q');
$status = api_arg('status');

$where = []; $types = ''; $params = [];
if ($q !== '') {
    $like = like_arg($q);
    if (ctype_digit($q)) { $where[] = '(fullname LIKE ? OR email LIKE ? OR id = ?)'; $types .= 'ssi'; array_push($params, $like, $like, (int) $q); }
    else                 { $where[] = '(fullname LIKE ? OR email LIKE ?)';          $types .= 'ss';  array_push($params, $like, $like); }
}
if (in_array($status, ['active', 'inactive', 'warning', 'suspended'], true)) { $where[] = 'status = ?'; $types .= 's'; $params[] = $status; }
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = db_count($connection, "SELECT COUNT(*) FROM users$w", $types, $params);
$rows  = db_all($connection,
    "SELECT id, fullname, email, balance, status, status_message, created_at FROM users$w ORDER BY id DESC LIMIT ? OFFSET ?",
    $types . 'ii', array_merge($params, [$per, $off]));

$out = ['success' => true, 'data' => $rows] + page_meta($total, $page, $per);
if (api_arg('stats') === '1') {
    $out['stats'] = db_one($connection,
        "SELECT COUNT(*) AS total, COALESCE(SUM(status='active'),0) AS active, COALESCE(SUM(status IN ('suspended','inactive')),0) AS suspended,
                COALESCE(SUM(CAST(balance AS DECIMAL(14,2))),0) AS balance FROM users");
}
api_json($out);
