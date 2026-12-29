<?php
/**
 * user_deposits.php
 * Returns one user's most recent deposits (max 50) for the admin user panel. Admin only.
 *
 * Expects POST: user_id
 * Returns JSON: { success: bool, data: [...] }
 */

include_once '../../server/connection.php';
include_once '../../server/auth/admin.php';

header('Content-Type: application/json');

$userId = $_POST['user_id'] ?? null;

if (!ctype_digit((string) $userId)) {
    echo json_encode(['success' => false, 'error' => 'Invalid user id.']);
    exit;
}

$userId = (int) $userId;

$stmt = mysqli_prepare($connection, "SELECT id, reference, method, amount, status, created_at FROM deposits WHERE user = ? ORDER BY created_at DESC LIMIT 50");
mysqli_stmt_bind_param($stmt, "i", $userId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$rows = [];
while ($row = mysqli_fetch_assoc($result)) {
    $rows[] = $row;
}

$log = [];
try {
    $q = mysqli_prepare($connection, "SELECT old_balance, new_balance, admin_id, created_at FROM balance_log WHERE user_id = ? ORDER BY id DESC LIMIT 20");
    mysqli_stmt_bind_param($q, "i", $userId);
    mysqli_stmt_execute($q);
    $log = mysqli_fetch_all(mysqli_stmt_get_result($q), MYSQLI_ASSOC);
} catch (Throwable $e) { /* no manual change recorded yet, so the table does not exist */ }

echo json_encode(['success' => true, 'data' => $rows, 'log' => $log]);

mysqli_stmt_close($stmt);
