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

if(!mysqli_set_charset($conn, "utf8mb4")){
    error_log("Ultimate support admin: unable to set database character set: " . mysqli_error($conn));
    http_response_code(500);
    exit("The support management system is temporarily unavailable.");
}

if(empty($_SESSION["support_admin_csrf_token"])){
    $_SESSION["support_admin_csrf_token"] = bin2hex(random_bytes(32));
}
$supportCsrfToken = $_SESSION["support_admin_csrf_token"];

$supportCategories = [
    "Accounts", "Payments", "Vendors", "Products", "Services",
    "Orders", "Security", "General", "Other"
];
$supportSources = ["Chatbot", "Email", "Contact Form", "Care Line", "Other"];
$supportReviewStatuses = ["New", "Reviewed", "Added to FAQ", "Resolved"];
$faqStatuses = ["Draft", "Published", "Archived"];

function ultimateSupportEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function ultimateSupportLength(string $value): int
{
    return function_exists("mb_strlen") ? mb_strlen($value, "UTF-8") : strlen($value);
}

function ultimateSupportFail(string $context, string $error): void
{
    error_log("Ultimate support admin: " . $context . ": " . $error);
    http_response_code(500);
    exit("The requested support data could not be processed. Please try again later.");
}

function ultimateSupportValidCsrf($submitted, string $expected): bool
{
    return is_string($submitted) && $submitted !== "" && hash_equals($expected, $submitted);
}
