<?php
$url = $domain . 'admin/login/';

if (isset($_SESSION['admin_']) && $_SESSION['admin_'] != "") {
    $id = (int) $_SESSION['admin_'];
    $select = mysqli_query($connection, "SELECT * FROM `admin` WHERE `id`=$id LIMIT 1");
    if (mysqli_num_rows($select)) {
    } else {
        echo "<script>window.open('$url', '_self');</script>";
        exit;   // stop here: without this, every admin page and API kept running for signed-out visitors
    }
} else {
    echo "<script>window.open('$url', '_self');</script>";
    exit;
}



if (isset($_GET['logout']) && $_GET['logout'] == 'true' && isset($_SESSION['admin_'])) {
    session_destroy();
    echo "<script>window.open('$url', '_self');</script>";
    exit;
}
