<?php

session_start();

require_once "../config.php";
require_once "includes/gem-functions.php";

if($_SERVER["REQUEST_METHOD"] !== "POST"){
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

$vendor = ultimateRequireApprovedVendor($conn);
$vendorId = (int) $vendor["id"];
$packageId = filter_var(
    is_scalar($_POST["package_id"] ?? null) ? $_POST["package_id"] : null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
$transactionReference = $_POST["transaction_reference"] ?? "";
$submissionKey = $_POST["submission_key"] ?? "";

if(
    !ultimateGemCsrfIsValid($_POST["csrf_token"] ?? null)
    || $packageId === false
    || !is_string($transactionReference)
    || !is_string($submissionKey)
    || !preg_match('/\A[a-f0-9]{64}\z/', $submissionKey)
){
    http_response_code(400);
    exit("Invalid payment submission. Reload the selected package and try again.");
}

$transactionReference = trim($transactionReference);
$referenceLength = function_exists("mb_strlen")
    ? mb_strlen($transactionReference, "UTF-8")
    : strlen($transactionReference);
if($transactionReference === "" || $referenceLength > 191){
    ultimateGemFlash("error", "Enter a payment reference no longer than 191 characters.");
    header("Location: gem-checkout.php?package_id=" . (int) $packageId . "#payment-form");
    exit();
}

$packageStmt = mysqli_prepare(
    $conn,
    "SELECT id, name, gem_amount, price_ngn
     FROM gem_packages
     WHERE id = ? AND is_active = 1
     LIMIT 1"
);
if(!$packageStmt){
    error_log("Unable to prepare selected Gem package validation: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to validate the selected Gem package.");
}
$packageId = (int) $packageId;
mysqli_stmt_bind_param($packageStmt, "i", $packageId);
if(!mysqli_stmt_execute($packageStmt)){
    error_log("Unable to validate selected Gem package: " . mysqli_stmt_error($packageStmt));
    mysqli_stmt_close($packageStmt);
    http_response_code(500);
    exit("Unable to validate the selected Gem package.");
}
$package = mysqli_fetch_assoc(mysqli_stmt_get_result($packageStmt));
mysqli_stmt_close($packageStmt);
if(!$package){
    http_response_code(400);
    exit("The selected Gem package is no longer available.");
}

$receipt = $_FILES["receipt"] ?? null;
if(
    !is_array($receipt)
    || ($receipt["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    || !is_string($receipt["tmp_name"] ?? null)
    || !is_uploaded_file($receipt["tmp_name"])
){
    ultimateGemFlash("error", "Upload your payment receipt as a JPG, PNG, WEBP, or PDF file.");
    header("Location: gem-checkout.php?package_id=" . $packageId . "#payment-form");
    exit();
}

$receiptSize = (int) ($receipt["size"] ?? 0);
if($receiptSize < 1 || $receiptSize > 5 * 1024 * 1024){
    ultimateGemFlash("error", "The receipt must be no larger than 5 MB.");
    header("Location: gem-checkout.php?package_id=" . $packageId . "#payment-form");
    exit();
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($receipt["tmp_name"]);
$extensionByMime = [
    "image/jpeg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp",
    "application/pdf" => "pdf"
];
if(!is_string($mimeType) || !isset($extensionByMime[$mimeType])){
    ultimateGemFlash("error", "Only JPG, PNG, WEBP, and PDF receipts are accepted.");
    header("Location: gem-checkout.php?package_id=" . $packageId . "#payment-form");
    exit();
}
if(strpos($mimeType, "image/") === 0 && !getimagesize($receipt["tmp_name"])){
    ultimateGemFlash("error", "The uploaded receipt is not a valid image.");
    header("Location: gem-checkout.php?package_id=" . $packageId . "#payment-form");
    exit();
}

$receiptDirectory = __DIR__ . DIRECTORY_SEPARATOR
    . ".." . DIRECTORY_SEPARATOR
    . "admin" . DIRECTORY_SEPARATOR
    . "uploads" . DIRECTORY_SEPARATOR
    . "gem-receipts";
if(
    !is_dir($receiptDirectory)
    && !mkdir($receiptDirectory, 0755, true)
    && !is_dir($receiptDirectory)
){
    error_log("Unable to create the Gem receipt upload directory.");
    http_response_code(500);
    exit("The receipt could not be saved. Please try again later.");
}

$receiptFilename = "gem_receipt_" . bin2hex(random_bytes(16)) . "." . $extensionByMime[$mimeType];
$receiptDiskPath = $receiptDirectory . DIRECTORY_SEPARATOR . $receiptFilename;
$receiptDatabasePath = "gem-receipts/" . $receiptFilename;
$cleanupReceipt = static function() use ($receiptDiskPath): void {
    if(is_file($receiptDiskPath) && !unlink($receiptDiskPath)){
        error_log("Unable to remove a Gem payment receipt after submission failure.");
    }
};
if(!move_uploaded_file($receipt["tmp_name"], $receiptDiskPath)){
    error_log("Unable to save uploaded Gem payment receipt.");
    http_response_code(500);
    exit("The receipt could not be saved. Please try again.");
}

if(!mysqli_begin_transaction($conn)){
    $cleanupReceipt();
    error_log("Unable to start Gem payment transaction: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to submit the payment for verification.");
}

$paymentStmt = mysqli_prepare(
    $conn,
    "INSERT INTO gem_payments (
        vendor_id,
        package_id,
        package_name_snapshot,
        gem_amount,
        amount_ngn,
        transaction_reference,
        submission_key,
        receipt_path
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
);
if(!$paymentStmt){
    mysqli_rollback($conn);
    $cleanupReceipt();
    error_log("Unable to prepare Gem payment record: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to submit the payment for verification.");
}

$packageName = (string) $package["name"];
$gemAmount = (int) $package["gem_amount"];
$amountNgn = (string) $package["price_ngn"];
mysqli_stmt_bind_param(
    $paymentStmt,
    "iisidsss",
    $vendorId,
    $packageId,
    $packageName,
    $gemAmount,
    $amountNgn,
    $transactionReference,
    $submissionKey,
    $receiptDatabasePath
);
$inserted = mysqli_stmt_execute($paymentStmt);
$paymentId = $inserted ? (int) mysqli_insert_id($conn) : 0;
if(!$inserted){
    $databaseError = mysqli_stmt_error($paymentStmt);
    mysqli_stmt_close($paymentStmt);
    mysqli_rollback($conn);
    $cleanupReceipt();
    if(strpos($databaseError, "Duplicate entry") !== false){
        ultimateGemFlash("error", "This payment reference or submission has already been received.");
        header("Location: gem-checkout.php?package_id=" . $packageId);
        exit();
    }
    error_log("Unable to create Gem payment record: " . $databaseError);
    http_response_code(500);
    exit("Unable to submit the payment for verification.");
}
mysqli_stmt_close($paymentStmt);

$notificationId = ultimateCreateGemPaymentAdminNotification(
    $conn,
    $paymentId,
    (string) $vendor["store_name"],
    $gemAmount,
    $amountNgn
);
if($notificationId === null){
    mysqli_rollback($conn);
    $cleanupReceipt();
    http_response_code(500);
    exit("Your payment could not be submitted for administrator verification.");
}

if(!mysqli_commit($conn)){
    $commitError = mysqli_error($conn);
    mysqli_rollback($conn);
    ultimateDeleteGemPaymentAdminNotification($conn, $notificationId);
    if(is_file($receiptDiskPath) && !unlink($receiptDiskPath)){
        error_log("Unable to remove a Gem receipt after payment commit failure.");
    }
    error_log("Unable to commit Gem payment submission: " . $commitError);
    http_response_code(500);
    exit("Your payment could not be submitted for administrator verification.");
}

ultimateGemFlash(
    "success",
    "Payment request submitted. Your wallet will be credited only after administrator verification."
);
header("Location: gem-wallet.php");
exit();
