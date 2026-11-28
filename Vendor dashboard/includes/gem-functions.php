<?php

require_once __DIR__ . "/listing-management.php";

function ultimateGemEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function ultimateGemCsrfToken(): string
{
    if(
        !isset($_SESSION["gem_csrf_token"])
        || !is_string($_SESSION["gem_csrf_token"])
    ){
        $_SESSION["gem_csrf_token"] = bin2hex(random_bytes(32));
    }

    return $_SESSION["gem_csrf_token"];
}

function ultimateGemCsrfIsValid($token): bool
{
    return is_string($token)
        && isset($_SESSION["gem_csrf_token"])
        && is_string($_SESSION["gem_csrf_token"])
        && hash_equals($_SESSION["gem_csrf_token"], $token);
}

function ultimateGemFlash(string $type, string $message): void
{
    $_SESSION["gem_flash"] = [
        "type" => $type,
        "message" => $message
    ];
}

function ultimateGemRenderFlash(): void
{
    $flash = $_SESSION["gem_flash"] ?? null;
    unset($_SESSION["gem_flash"]);

    if(!is_array($flash) || !isset($flash["message"])){
        return;
    }

    $type = ($flash["type"] ?? "") === "success" ? "is-success" : "is-error";
    echo '<div class="gem-flash ' . $type . '" role="status">';
    echo '<span class="gem-flash-icon"><i class="fa-solid fa-gem" aria-hidden="true"></i></span>';
    echo '<span>' . ultimateGemEscape($flash["message"]) . '</span>';
    echo '</div>';
}

function ultimateGemWalletBalance(mysqli $conn, int $vendorId): int
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT balance FROM gem_wallets WHERE vendor_id = ? LIMIT 1"
    );
    if(!$stmt){
        error_log("Unable to prepare Promotional Gems wallet lookup: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to load your Promotional Gems wallet.");
    }

    mysqli_stmt_bind_param($stmt, "i", $vendorId);
    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to load Promotional Gems wallet: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        http_response_code(500);
        exit("Unable to load your Promotional Gems wallet.");
    }

    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return (int) ($row["balance"] ?? 0);
}

function ultimateCreateGemPaymentAdminNotification(
    mysqli $conn,
    int $paymentId,
    string $storeName,
    int $gemAmount,
    string $amount
): ?int {
    $type = "gem_payment";
    $title = "New Promotional Gems payment";
    $message = $storeName . " submitted a payment for "
        . $gemAmount . " Gems (₦" . number_format((float) $amount, 2) . ").";
    $referenceType = "gem_payment";

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO admin_notifications (
            type, title, message, reference_id, reference_type
        ) VALUES (?, ?, ?, ?, ?)"
    );
    if(!$stmt){
        error_log("Unable to prepare Gem payment admin notification: " . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param(
        $stmt,
        "sssis",
        $type,
        $title,
        $message,
        $paymentId,
        $referenceType
    );
    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to create Gem payment admin notification: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return null;
    }

    $notificationId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    return $notificationId;
}

function ultimateCreatePriorityPromotionAdminNotification(
    mysqli $conn,
    string $listingType,
    int $listingId,
    string $listingName
): bool {
    $type = "priority_promotion";
    $title = "Priority promotion awaiting approval";
    $message = ucfirst($listingType) . ' "' . $listingName . '" was submitted for sponsored placement.';

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO admin_notifications (
            type, title, message, reference_id, reference_type
        ) VALUES (?, ?, ?, ?, ?)"
    );
    if(!$stmt){
        error_log("Unable to prepare priority promotion notification: " . mysqli_error($conn));
        return false;
    }

    mysqli_stmt_bind_param($stmt, "sssis", $type, $title, $message, $listingId, $listingType);
    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to create priority promotion notification: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return false;
    }

    mysqli_stmt_close($stmt);
    return true;
}

function ultimateDeleteGemPaymentAdminNotification(mysqli $conn, int $notificationId): void
{
    $stmt = mysqli_prepare(
        $conn,
        "DELETE FROM admin_notifications
         WHERE id = ? AND type = 'gem_payment' AND reference_type = 'gem_payment'"
    );
    if(!$stmt){
        error_log("Unable to prepare Gem payment notification cleanup: " . mysqli_error($conn));
        return;
    }

    mysqli_stmt_bind_param($stmt, "i", $notificationId);
    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to clean up Gem payment notification: " . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);
}
