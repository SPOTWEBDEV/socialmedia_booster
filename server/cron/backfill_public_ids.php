<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../public_id.php';
foreach (['user_orders' => 'BST', 'account_orders' => 'ACC', 'virtual_numbers' => 'NUM'] as $t => $p)
    foreach ($connection->query("SELECT id FROM `$t` WHERE public_id IS NULL")->fetch_all(MYSQLI_ASSOC) as $r)
        public_id_assign($connection, $t, $p, (int) $r['id']);
echo "Done.\n";
