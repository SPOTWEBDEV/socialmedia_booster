<?php
// Payment accounts for the admin Payment page. Admin only, capped at 100 rows.
require '../connection.php';
require '../paginate.php';

api_require_admin($connection);

$payment_account = db_all($connection, "SELECT * FROM payment_account ORDER BY id DESC LIMIT 100");

echo json_encode([
    "success" => true,
    "data" => $payment_account
]);
