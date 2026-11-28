<?php
if(session_status() === PHP_SESSION_NONE){
    session_start();
}
if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/blog-functions.php";

if(empty($_SESSION["blog_csrf_token"])){
    $_SESSION["blog_csrf_token"] = bin2hex(random_bytes(32));
}
$blogCsrfToken = $_SESSION["blog_csrf_token"];

function ultimateBlogCheckCsrf(string $submitted, string $expected): bool
{
    return $submitted !== "" && hash_equals($expected, $submitted);
}

function ultimateBlogAdminError(string $message): void
{
    error_log("Ultimate blog admin: " . $message);
}
