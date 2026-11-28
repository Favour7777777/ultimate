<?php
if(session_status() === PHP_SESSION_NONE){
    session_start();
}
if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/news-functions.php";

if(empty($_SESSION["news_csrf_token"])){
    $_SESSION["news_csrf_token"] = bin2hex(random_bytes(32));
}
$newsCsrfToken = $_SESSION["news_csrf_token"];

function ultimateNewsCheckCsrf(string $submitted, string $expected): bool
{
    return $submitted !== "" && hash_equals($expected, $submitted);
}

function ultimateNewsAdminError(string $message): void
{
    error_log("Ultimate news admin: " . $message);
}
