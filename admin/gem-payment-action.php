<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once "../config.php";

if($_SERVER["REQUEST_METHOD"] !== "POST"){
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

$submittedToken = $_POST["csrf_token"] ?? null;
$sessionToken = $_SESSION["gem_payment_csrf_token"] ?? null;
$paymentId = filter_var(
    is_scalar($_POST["payment_id"] ?? null) ? $_POST["payment_id"] : null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
$decision = $_POST["decision"] ?? "";
$rejectionReason = $_POST["rejection_reason"] ?? "";

if(
    !is_string($submittedToken)
    || !is_string($sessionToken)
    || !hash_equals($sessionToken, $submittedToken)
    || $paymentId === false
    || !is_string($decision)
    || !in_array($decision, ["approve", "reject"], true)
    || !is_string($rejectionReason)
){
    http_response_code(400);
    exit("Invalid Gem payment decision.");
}

$rejectionReason = trim($rejectionReason);
$reasonLength = function_exists("mb_strlen")
    ? mb_strlen($rejectionReason, "UTF-8")
    : strlen($rejectionReason);
if($reasonLength > 2000 || ($decision === "reject" && $rejectionReason === "")){
    $_SESSION["gem_admin_flash"] = [
        "type" => "error",
        "message" => "Enter a rejection reason of no more than 2,000 characters."
    ];
    header("Location: gem-payments.php?status=Pending#payment-" . (int) $paymentId);
    exit();
}

$paymentId = (int) $paymentId;
$adminId = filter_var(
    $_SESSION["admin_id"],
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
if($adminId === false){
    http_response_code(403);
    exit("Administrator account is invalid.");
}
$adminId = (int) $adminId;

if(!mysqli_begin_transaction($conn)){
    error_log("Unable to begin Gem payment decision: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to update the Gem payment.");
}

$paymentStmt = mysqli_prepare(
    $conn,
    "SELECT vendor_id, gem_amount, package_name_snapshot, amount_ngn, status
     FROM gem_payments
     WHERE id = ?
     FOR UPDATE"
);
if(!$paymentStmt){
    mysqli_rollback($conn);
    error_log("Unable to prepare Gem payment lock: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to update the Gem payment.");
}
mysqli_stmt_bind_param($paymentStmt, "i", $paymentId);
if(!mysqli_stmt_execute($paymentStmt)){
    mysqli_stmt_close($paymentStmt);
    mysqli_rollback($conn);
    error_log("Unable to lock Gem payment: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to update the Gem payment.");
}
$payment = mysqli_fetch_assoc(mysqli_stmt_get_result($paymentStmt));
mysqli_stmt_close($paymentStmt);

if(!$payment || $payment["status"] !== "Pending"){
    mysqli_rollback($conn);
    $_SESSION["gem_admin_flash"] = [
        "type" => "error",
        "message" => "This payment is unavailable or has already been reviewed."
    ];
    header("Location: gem-payments.php?status=Pending");
    exit();
}

$vendorId = (int) $payment["vendor_id"];
$gemAmount = (int) $payment["gem_amount"];
$vendorCheckStmt = mysqli_prepare(
    $conn,
    "SELECT id FROM vendors WHERE id = ? LIMIT 1"
);
if(!$vendorCheckStmt){
    mysqli_rollback($conn);
    error_log("Unable to prepare Gem payment vendor validation: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to validate the vendor account.");
}
mysqli_stmt_bind_param($vendorCheckStmt, "i", $vendorId);
if(!mysqli_stmt_execute($vendorCheckStmt)){
    mysqli_stmt_close($vendorCheckStmt);
    mysqli_rollback($conn);
    error_log("Unable to validate Gem payment vendor: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to validate the vendor account.");
}
$vendorExists = mysqli_fetch_assoc(mysqli_stmt_get_result($vendorCheckStmt));
mysqli_stmt_close($vendorCheckStmt);
if(!$vendorExists){
    mysqli_rollback($conn);
    $_SESSION["gem_admin_flash"] = [
        "type" => "error",
        "message" => "The vendor account for this payment no longer exists. No wallet was credited."
    ];
    header("Location: gem-payments.php?status=Pending#payment-" . $paymentId);
    exit();
}

$newStatus = $decision === "approve" ? "Approved" : "Rejected";
$reasonToStore = $decision === "reject" ? $rejectionReason : null;
$notificationTitle = $decision === "approve"
    ? "Promotional Gems credited"
    : "Gem payment not approved";
$notificationMessage = $decision === "approve"
    ? number_format($gemAmount) . " Gems from your "
        . $payment["package_name_snapshot"] . " package have been credited to your wallet."
    : "Your payment for the " . $payment["package_name_snapshot"]
        . " package was rejected. Reason: " . $rejectionReason;

if($decision === "approve"){
    $createWalletStmt = mysqli_prepare(
        $conn,
        "INSERT INTO gem_wallets (vendor_id, balance)
         VALUES (?, 0)
         ON DUPLICATE KEY UPDATE vendor_id = VALUES(vendor_id)"
    );
    if(!$createWalletStmt){
        mysqli_rollback($conn);
        error_log("Unable to prepare Gem wallet creation: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to credit the vendor Gem wallet.");
    }
    mysqli_stmt_bind_param($createWalletStmt, "i", $vendorId);
    if(!mysqli_stmt_execute($createWalletStmt)){
        mysqli_stmt_close($createWalletStmt);
        mysqli_rollback($conn);
        error_log("Unable to create Gem wallet: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to credit the vendor Gem wallet.");
    }
    mysqli_stmt_close($createWalletStmt);

    $walletStmt = mysqli_prepare(
        $conn,
        "SELECT balance FROM gem_wallets WHERE vendor_id = ? FOR UPDATE"
    );
    if(!$walletStmt){
        mysqli_rollback($conn);
        error_log("Unable to prepare Gem wallet lock: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to credit the vendor Gem wallet.");
    }
    mysqli_stmt_bind_param($walletStmt, "i", $vendorId);
    if(!mysqli_stmt_execute($walletStmt)){
        mysqli_stmt_close($walletStmt);
        mysqli_rollback($conn);
        error_log("Unable to lock Gem wallet: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to credit the vendor Gem wallet.");
    }
    $wallet = mysqli_fetch_assoc(mysqli_stmt_get_result($walletStmt));
    mysqli_stmt_close($walletStmt);
    if(!$wallet || (int) $wallet["balance"] > 4294967295 - $gemAmount){
        mysqli_rollback($conn);
        $_SESSION["gem_admin_flash"] = [
            "type" => "error",
            "message" => "The Gem balance limit would be exceeded. The payment remains pending."
        ];
        header("Location: gem-payments.php?status=Pending#payment-" . $paymentId);
        exit();
    }

    $creditStmt = mysqli_prepare(
        $conn,
        "UPDATE gem_wallets SET balance = balance + ? WHERE vendor_id = ?"
    );
    if(!$creditStmt){
        mysqli_rollback($conn);
        error_log("Unable to prepare Gem wallet credit: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to credit the vendor Gem wallet.");
    }
    mysqli_stmt_bind_param($creditStmt, "ii", $gemAmount, $vendorId);
    if(!mysqli_stmt_execute($creditStmt) || mysqli_stmt_affected_rows($creditStmt) !== 1){
        mysqli_stmt_close($creditStmt);
        mysqli_rollback($conn);
        error_log("Unable to credit Gem wallet: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to credit the vendor Gem wallet.");
    }
    mysqli_stmt_close($creditStmt);

    $ledgerStmt = mysqli_prepare(
        $conn,
        "INSERT INTO gem_transactions (
            vendor_id, payment_id, transaction_type, gems_delta, description
        ) VALUES (?, ?, 'purchase', ?, ?)"
    );
    if(!$ledgerStmt){
        mysqli_rollback($conn);
        error_log("Unable to prepare Gem purchase ledger entry: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to record the Gem wallet credit.");
    }
    $description = $payment["package_name_snapshot"] . " package purchase";
    mysqli_stmt_bind_param($ledgerStmt, "iiis", $vendorId, $paymentId, $gemAmount, $description);
    if(!mysqli_stmt_execute($ledgerStmt)){
        mysqli_stmt_close($ledgerStmt);
        mysqli_rollback($conn);
        error_log("Unable to record Gem purchase ledger entry: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to record the Gem wallet credit.");
    }
    mysqli_stmt_close($ledgerStmt);
}

$updatePaymentStmt = mysqli_prepare(
    $conn,
    "UPDATE gem_payments
     SET status = ?, rejection_reason = ?, reviewed_by = ?, reviewed_at = NOW()
     WHERE id = ? AND status = 'Pending'"
);
if(!$updatePaymentStmt){
    mysqli_rollback($conn);
    error_log("Unable to prepare Gem payment status update: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to save the Gem payment decision.");
}
mysqli_stmt_bind_param(
    $updatePaymentStmt,
    "ssii",
    $newStatus,
    $reasonToStore,
    $adminId,
    $paymentId
);
if(!mysqli_stmt_execute($updatePaymentStmt) || mysqli_stmt_affected_rows($updatePaymentStmt) !== 1){
    mysqli_stmt_close($updatePaymentStmt);
    mysqli_rollback($conn);
    error_log("Unable to save Gem payment status: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to save the Gem payment decision.");
}
mysqli_stmt_close($updatePaymentStmt);

$vendorNoticeStmt = mysqli_prepare(
    $conn,
    "INSERT INTO gem_vendor_notifications (vendor_id, payment_id, title, message)
     VALUES (?, ?, ?, ?)"
);
if(!$vendorNoticeStmt){
    mysqli_rollback($conn);
    error_log("Unable to prepare vendor Gem decision notification: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to notify the vendor about this payment decision.");
}
mysqli_stmt_bind_param($vendorNoticeStmt, "iiss", $vendorId, $paymentId, $notificationTitle, $notificationMessage);
if(!mysqli_stmt_execute($vendorNoticeStmt)){
    mysqli_stmt_close($vendorNoticeStmt);
    mysqli_rollback($conn);
    error_log("Unable to create vendor Gem decision notification: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to notify the vendor about this payment decision.");
}
mysqli_stmt_close($vendorNoticeStmt);

if(!mysqli_commit($conn)){
    error_log("Unable to commit Gem payment decision: " . mysqli_error($conn));
    mysqli_rollback($conn);
    http_response_code(500);
    exit("Unable to save the Gem payment decision.");
}

$_SESSION["gem_admin_flash"] = [
    "type" => "success",
    "message" => $decision === "approve"
        ? "Payment approved and " . number_format($gemAmount) . " Gems credited."
        : "Payment rejected. The vendor has been notified."
];
header("Location: gem-payments.php?status=" . urlencode($newStatus));
exit();
