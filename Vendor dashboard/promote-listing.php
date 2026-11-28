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
$listingType = $_POST["listing_type"] ?? "";
$listingId = filter_var(
    is_scalar($_POST["listing_id"] ?? null) ? $_POST["listing_id"] : null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
$table = is_string($listingType)
    ? ([
        "product" => "products",
        "service" => "services"
    ][$listingType] ?? null)
    : null;

if(
    !ultimateGemCsrfIsValid($_POST["csrf_token"] ?? null)
    || $table === null
    || $listingId === false
){
    http_response_code(400);
    exit("Invalid listing promotion request.");
}
$listingId = (int) $listingId;
$listingPage = $listingType === "product" ? "products.php" : "services.php";

if(!mysqli_begin_transaction($conn)){
    error_log("Unable to begin Gem listing promotion: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to promote this listing.");
}

$listingStmt = mysqli_prepare(
    $conn,
    "SELECT id, " . ($listingType === "product" ? "product_name" : "service_name") . " AS listing_name,
            status, approval_status, is_priority_listing
     FROM " . $table . "
     WHERE id = ? AND vendor_id = ?
     FOR UPDATE"
);
if(!$listingStmt){
    mysqli_rollback($conn);
    error_log("Unable to prepare listing ownership check for promotion: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to promote this listing.");
}
mysqli_stmt_bind_param($listingStmt, "ii", $listingId, $vendorId);
if(!mysqli_stmt_execute($listingStmt)){
    mysqli_stmt_close($listingStmt);
    mysqli_rollback($conn);
    error_log("Unable to load listing for promotion: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to promote this listing.");
}
$listing = mysqli_fetch_assoc(mysqli_stmt_get_result($listingStmt));
mysqli_stmt_close($listingStmt);

if(!$listing){
    mysqli_rollback($conn);
    http_response_code(404);
    exit("Listing not found.");
}
if((int) $listing["is_priority_listing"] === 1){
    mysqli_rollback($conn);
    ultimateGemFlash("success", "This listing is already a Priority Listing. No additional Gem was charged.");
    header("Location: " . $listingPage);
    exit();
}
if(
    $listing["status"] !== "Active"
    || !in_array($listing["approval_status"], ["Pending", "Approved"], true)
){
    mysqli_rollback($conn);
    ultimateGemFlash("error", "Only active listings that are pending or approved can be promoted.");
    header("Location: " . $listingPage);
    exit();
}

$promotionStmt = mysqli_prepare(
    $conn,
    "INSERT INTO gem_listing_promotions (
        vendor_id, listing_type, listing_id, status, rejection_reason, reviewed_by, reviewed_at
     ) VALUES (?, ?, ?, 'Pending', NULL, NULL, NULL)
     ON DUPLICATE KEY UPDATE
        vendor_id = IF(status = 'Rejected', VALUES(vendor_id), vendor_id),
        status = IF(status = 'Rejected', 'Pending', status),
        rejection_reason = IF(status = 'Rejected', NULL, rejection_reason),
        reviewed_by = IF(status = 'Rejected', NULL, reviewed_by),
        reviewed_at = IF(status = 'Rejected', NULL, reviewed_at),
        submitted_at = IF(status = 'Rejected', CURRENT_TIMESTAMP, submitted_at)"
);
if(!$promotionStmt){
    mysqli_rollback($conn);
    error_log("Unable to prepare Priority Listing promotion request: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to submit this listing promotion.");
}
mysqli_stmt_bind_param($promotionStmt, "isi", $vendorId, $listingType, $listingId);
if(!mysqli_stmt_execute($promotionStmt)){
    mysqli_stmt_close($promotionStmt);
    mysqli_rollback($conn);
    error_log("Unable to submit Priority Listing promotion request: " . mysqli_error($conn));
    http_response_code(409);
    exit("This listing promotion could not be submitted.");
}
$promotionChanged = mysqli_stmt_affected_rows($promotionStmt);
mysqli_stmt_close($promotionStmt);
if($promotionChanged === 0){
    mysqli_rollback($conn);
    ultimateGemFlash("success", "This listing already has a promotion request awaiting admin review.");
    header("Location: " . $listingPage);
    exit();
}

if(!ultimateCreatePriorityPromotionAdminNotification(
    $conn,
    $listingType,
    $listingId,
    (string) $listing["listing_name"]
)){
    mysqli_rollback($conn);
    http_response_code(500);
    exit("Unable to notify the admin about this promotion request.");
}

if(!mysqli_commit($conn)){
    error_log("Unable to commit Gem listing promotion: " . mysqli_error($conn));
    mysqli_rollback($conn);
    http_response_code(500);
    exit("Unable to complete the listing promotion.");
}

ultimateGemFlash(
    "success",
    "Promotion submitted for admin approval. No Gem was deducted."
);
header("Location: " . $listingPage);
exit();
