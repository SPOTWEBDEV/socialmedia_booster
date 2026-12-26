<?php
$url = $domain . 'auth/';

function formatNumber($number)
{
    return number_format($number, 2, '.', ',');
}

// FIX: Cast null to an empty string using ?? ''
function sanitize($value, $default = 'None') {
    return empty(trim($value ?? '')) ? $default : $value;
}

// Defaults first: these are read further down (and by pages) even when the lookup below finds nothing.
$email = ''; $fullname = ''; $status = ''; $status_message = ''; $balance = 0; $display_currency = 'NGN';

if (isset($_SESSION['user_id']) && $_SESSION['user_id'] != "") {
    $id = $_SESSION['user_id'];
    $select = mysqli_query($connection, "SELECT * FROM `users` WHERE `id`=$id");
    if (mysqli_num_rows($select)) {
        while ($row = mysqli_fetch_assoc($select)) {
            $email           = sanitize($row['email']);
            $fullname         = sanitize($row['fullname']);
            $status           = sanitize($row['status']);
            $status_message   = sanitize($row['status_message'], '');
            $balance = $row['balance'];
            $display_currency = (($row['display_currency'] ?? 'NGN') === 'USD') ? 'USD' : 'NGN';   // column added by 006_currency.sql
        }
    } else {
        echo "<script>window.open('$url', '_self');</script>";
        exit; // Good practice to stop script execution after redirect
    }
} else {
    echo "<script>window.open('$url', '_self');</script>";
    exit;
}

if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    session_destroy();
    echo "<script>window.open('$url', '_self');</script>";
    exit;
}

if ($status === 'suspended' && !empty($status_message)) {
    echo "<script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                icon: 'error',
                title: 'Account Suspended',
                html: `" . addslashes($status_message) . "`,
                confirmButtonText: 'OK',
                allowOutsideClick: false,
                allowEscapeKey: false
            });
        });
    </script>";
}