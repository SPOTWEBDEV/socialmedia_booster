<?php
ini_set('display_errors', '0');   // keep PHP warnings out of the JSON
// Paged deposit list.
//   action=admin : every deposit with the customer's name/email. Admin only.
//   action=user  : the signed-in customer's own deposits. The user id comes from the SESSION (a posted userId is ignored).
// Params: page, per_page (max 100), q, status, stats=1 (admin only)
require '../connection.php';
require '../paginate.php';

$action = $_POST['action'] ?? '';
[$page, $per, $off] = page_args(25, 100);
$q      = api_arg('q');
$status = api_arg('status');
$validStatus = in_array($status, ['pending', 'approved', 'declined'], true);

if ($action === 'admin') {
    api_require_admin($connection);
    $where = []; $types = ''; $params = [];
    if ($q !== '') {
        $like = like_arg($q);
        if (ctype_digit($q)) { $where[] = '(users.fullname LIKE ? OR users.email LIKE ? OR deposits.reference LIKE ? OR deposits.id = ?)'; $types .= 'sssi'; array_push($params, $like, $like, $like, (int) $q); }
        else                 { $where[] = '(users.fullname LIKE ? OR users.email LIKE ? OR deposits.reference LIKE ?)';                      $types .= 'sss';  array_push($params, $like, $like, $like); }
    }
    if ($validStatus) { $where[] = 'deposits.status = ?'; $types .= 's'; $params[] = $status; }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $from  = ' FROM deposits JOIN users ON users.id = deposits.user';
    $total = db_count($connection, "SELECT COUNT(*)$from$w", $types, $params);
    $rows  = db_all($connection, "SELECT deposits.*, users.fullname, users.email$from$w ORDER BY deposits.id DESC LIMIT ? OFFSET ?",
                    $types . 'ii', array_merge($params, [$per, $off]));
    $out = ['success' => true, 'data' => $rows] + page_meta($total, $page, $per);
    if (api_arg('stats') === '1') {
        $out['stats'] = db_one($connection,
            "SELECT COUNT(*) AS total, COALESCE(SUM(status='pending'),0) AS pending, COALESCE(SUM(status='approved'),0) AS approved,
                    COALESCE(SUM(status='declined'),0) AS declined FROM deposits");
    }
    api_json($out);
}

if ($action === 'user') {
    $uid = api_require_user();
    $where = ['user = ?']; $types = 'i'; $params = [$uid];
    if ($q !== '') { $like = like_arg($q); $where[] = '(reference LIKE ? OR method LIKE ?)'; $types .= 'ss'; array_push($params, $like, $like); }
    if ($validStatus) { $where[] = 'status = ?'; $types .= 's'; $params[] = $status; }
    $w = ' WHERE ' . implode(' AND ', $where);

    $total = db_count($connection, "SELECT COUNT(*) FROM deposits$w", $types, $params);
    $rows  = db_all($connection, "SELECT * FROM deposits$w ORDER BY id DESC LIMIT ? OFFSET ?", $types . 'ii', array_merge($params, [$per, $off]));
    api_json(['success' => true, 'data' => $rows] + page_meta($total, $page, $per));
}

api_json(['success' => false, 'message' => 'Invalid action.'], 400);
