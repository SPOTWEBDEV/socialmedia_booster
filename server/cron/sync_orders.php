<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../accounts_lib.php';
print_r(acc_sync_pending($connection, new SujanClient(), 30));
