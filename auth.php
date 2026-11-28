<?php

session_start();

require_once "config.php";
require_once __DIR__ . "/includes/remember-me.php";

/*
=========================================
    USER ALREADY LOGGED IN?
=========================================
*/

if(isset($_SESSION["user_id"])){
    return;
}

/*
=========================================
    CHECK PERSISTENT LOGIN COOKIE
=========================================
*/

if(restoreRememberedUser($conn)){
    return;
}

/*
=========================================
    NOT LOGGED IN
=========================================
*/

$currentPage = $_SERVER["REQUEST_URI"];

header(
    "Location: login.php?return_to=" .
    urlencode($currentPage)
);

exit;

?>