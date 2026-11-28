<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    http_response_code(403);
    exit("Administrator access is required.");
}

require_once "../config.php";

$paymentId = filter_var(
    is_scalar($_GET["payment_id"] ?? null) ? $_GET["payment_id"] : null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
if($paymentId === false){
    http_response_code(400);
    exit("Invalid payment receipt.");
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT receipt_path FROM gem_payments WHERE id = ? LIMIT 1"
);
if(!$stmt){
    error_log("Unable to prepare Gem receipt lookup: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load the payment receipt.");
}
$paymentId = (int) $paymentId;
mysqli_stmt_bind_param($stmt, "i", $paymentId);
if(!mysqli_stmt_execute($stmt)){
    error_log("Unable to load Gem payment receipt: " . mysqli_stmt_error($stmt));
    mysqli_stmt_close($stmt);
    http_response_code(500);
    exit("Unable to load the payment receipt.");
}
$receipt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$filename = basename((string) ($receipt["receipt_path"] ?? ""));
if(!preg_match('/\Agem_receipt_[a-f0-9]{32}\.(jpg|png|webp|pdf)\z/', $filename)){
    http_response_code(404);
    exit("Payment receipt not found.");
}

$receiptPath = __DIR__ . DIRECTORY_SEPARATOR
    . "uploads" . DIRECTORY_SEPARATOR
    . "gem-receipts" . DIRECTORY_SEPARATOR
    . $filename;
if(!is_file($receiptPath) || !is_readable($receiptPath)){
    http_response_code(404);
    exit("Payment receipt not found.");
}

$mimeTypes = [
    "jpg" => "image/jpeg",
    "png" => "image/png",
    "webp" => "image/webp",
    "pdf" => "application/pdf"
];
$extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
header("Content-Type: " . $mimeTypes[$extension]);
header("Content-Length: " . filesize($receiptPath));
header('Content-Disposition: inline; filename="' . $filename . '"');
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store, no-cache, must-revalidate");
header("Pragma: no-cache");
readfile($receiptPath);
