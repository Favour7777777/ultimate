<?php

session_start();

require_once "../config.php";
require_once "includes/listing-management.php";

if($_SERVER["REQUEST_METHOD"] !== "POST"){
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

$vendor = ultimateRequireApprovedVendor($conn);
$submittedToken = $_POST["csrf_token"] ?? null;
$sessionToken = $_SESSION["vendor_support_csrf_token"] ?? null;
if(
    !is_string($submittedToken)
    || !is_string($sessionToken)
    || !hash_equals($sessionToken, $submittedToken)
){
    http_response_code(400);
    exit("Invalid request token. Reload the page and try again.");
}

$redirectWithFlash = static function(string $type, string $message): void {
    $_SESSION["vendor_support_flash"] = [
        "type" => $type,
        "message" => $message
    ];
    header("Location: dashboard.php#vendor-support");
    exit();
};

$subject = $_POST["subject"] ?? "";
$message = $_POST["message"] ?? "";
if(!is_string($subject) || !is_string($message)){
    $redirectWithFlash("error", "Enter a subject and message before sending.");
}

$subject = trim(strip_tags($subject));
$subject = preg_replace('/[\r\n\t]+/u', " ", $subject) ?? "";
$message = trim(strip_tags($message));
$message = str_replace(["\r\n", "\r"], "\n", $message);
$message = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', "", $message) ?? "";
$subjectLength = function_exists("mb_strlen")
    ? mb_strlen($subject, "UTF-8")
    : strlen($subject);
$messageLength = function_exists("mb_strlen")
    ? mb_strlen($message, "UTF-8")
    : strlen($message);

if(
    $subject === ""
    || $subjectLength > 150
    || $message === ""
    || $messageLength > 5000
    || preg_match('//u', $subject) !== 1
    || preg_match('//u', $message) !== 1
){
    $redirectWithFlash(
        "error",
        "Please provide a valid subject and a message of no more than 5,000 characters."
    );
}

$contactStmt = mysqli_prepare(
    $conn,
    "SELECT u.email AS reply_email, v.phone_number
     FROM vendors v
     INNER JOIN users u ON u.id = v.user_id
     WHERE v.id = ? AND v.status = 'Approved'
     LIMIT 1"
);
if(!$contactStmt){
    error_log("Unable to prepare vendor support contact lookup: " . mysqli_error($conn));
    $redirectWithFlash("error", "Your message could not be sent. Please try again.");
}

$vendorId = (int) $vendor["id"];
mysqli_stmt_bind_param($contactStmt, "i", $vendorId);
if(!mysqli_stmt_execute($contactStmt)){
    error_log("Unable to load vendor support contact: " . mysqli_stmt_error($contactStmt));
    mysqli_stmt_close($contactStmt);
    $redirectWithFlash("error", "Your message could not be sent. Please try again.");
}
$contactDetails = mysqli_fetch_assoc(mysqli_stmt_get_result($contactStmt));
mysqli_stmt_close($contactStmt);

$replyEmail = is_array($contactDetails) ? (string) ($contactDetails["reply_email"] ?? "") : "";
if(
    $replyEmail === ""
    || strlen($replyEmail) > 254
    || filter_var($replyEmail, FILTER_VALIDATE_EMAIL) === false
){
    $redirectWithFlash(
        "error",
        "Add a valid email address to your account before contacting Ultimate."
    );
}

if(!mysqli_set_charset($conn, "utf8mb4")){
    error_log("Unable to set vendor support message connection charset: " . mysqli_error($conn));
    $redirectWithFlash("error", "Your message could not be sent. Please try again.");
}

if(!mysqli_begin_transaction($conn)){
    error_log("Unable to start vendor support message transaction: " . mysqli_error($conn));
    $redirectWithFlash("error", "Your message could not be sent. Please try again.");
}

$error = "";
$contactMessageId = 0;
$notificationId = 0;
$senderName = function_exists("mb_substr")
    ? mb_substr((string) $vendor["store_name"], 0, 120, "UTF-8")
    : substr((string) $vendor["store_name"], 0, 120);
$senderPhone = (string) ($contactDetails["phone_number"] ?? "");

$messageStmt = mysqli_prepare(
    $conn,
    "INSERT INTO contact_messages (
        sender_name,
        sender_email,
        sender_phone,
        subject,
        message
    ) VALUES (?, ?, ?, ?, ?)"
);
if(!$messageStmt){
    $error = mysqli_error($conn);
}else{
    mysqli_stmt_bind_param(
        $messageStmt,
        "sssss",
        $senderName,
        $replyEmail,
        $senderPhone,
        $subject,
        $message
    );
    if(!mysqli_stmt_execute($messageStmt)){
        $error = mysqli_stmt_error($messageStmt);
    }else{
        $contactMessageId = (int) mysqli_insert_id($conn);
    }
    mysqli_stmt_close($messageStmt);
}

if($error === ""){
    $notificationType = "contact_message";
    $notificationTitle = "New vendor support message";
    $notificationMessage = $senderName . " sent a vendor support message.";
    $notificationReferenceType = "contact_message";
    $notificationStmt = mysqli_prepare(
        $conn,
        "INSERT INTO admin_notifications (
            type,
            title,
            message,
            reference_id,
            reference_type
        ) VALUES (?, ?, ?, ?, ?)"
    );
    if(!$notificationStmt){
        $error = mysqli_error($conn);
    }else{
        mysqli_stmt_bind_param(
            $notificationStmt,
            "sssis",
            $notificationType,
            $notificationTitle,
            $notificationMessage,
            $contactMessageId,
            $notificationReferenceType
        );
        if(!mysqli_stmt_execute($notificationStmt)){
            $error = mysqli_stmt_error($notificationStmt);
        }else{
            $notificationId = (int) mysqli_insert_id($conn);
        }
        mysqli_stmt_close($notificationStmt);
    }
}

if($error === "" && !mysqli_commit($conn)){
    $error = mysqli_error($conn);
}

if($error !== ""){
    mysqli_rollback($conn);
    if($notificationId > 0){
        $cleanupStmt = mysqli_prepare(
            $conn,
            "DELETE FROM admin_notifications
             WHERE id = ? AND type = 'contact_message' AND reference_type = 'contact_message'"
        );
        if(!$cleanupStmt){
            error_log("Unable to prepare vendor support notification cleanup: " . mysqli_error($conn));
        }else{
            mysqli_stmt_bind_param($cleanupStmt, "i", $notificationId);
            if(!mysqli_stmt_execute($cleanupStmt)){
                error_log("Unable to clean up vendor support notification: " . mysqli_stmt_error($cleanupStmt));
            }
            mysqli_stmt_close($cleanupStmt);
        }
    }
    error_log("Vendor support message submission failed: " . $error);
    $redirectWithFlash("error", "Your message could not be sent. Please try again.");
}

$redirectWithFlash(
    "success",
    "Your message has been sent. Ultimate will reply to " . $replyEmail . "."
);
