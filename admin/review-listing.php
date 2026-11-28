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

$csrfToken = $_SESSION["listing_review_csrf_token"] ?? null;
$submittedToken = $_POST["csrf_token"] ?? null;
if(
    !is_string($csrfToken)
    || !is_string($submittedToken)
    || !hash_equals($csrfToken, $submittedToken)
){
    http_response_code(400);
    exit("Invalid request token. Reload the review page and try again.");
}

$type = is_string($_POST["listing_type"] ?? null) ? $_POST["listing_type"] : "";
$decision = is_string($_POST["decision"] ?? null) ? $_POST["decision"] : "";
$listingId = filter_var(
    is_scalar($_POST["listing_id"] ?? null) ? $_POST["listing_id"] : null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

$table = [
    "product" => "products",
    "service" => "services"
][$type] ?? null;
$isPromotionDecision = in_array($decision, ["promotion_approve", "promotion_reject"], true);
$approvalStatus = [
    "approve" => "Approved",
    "reject" => "Rejected"
][$decision] ?? null;
$adminComment = $_POST["admin_comment"] ?? "";
if(!is_string($adminComment)){
    http_response_code(400);
    exit("Invalid listing review comment.");
}
$adminComment = trim($adminComment);
$commentLength = function_exists("mb_strlen")
    ? mb_strlen($adminComment, "UTF-8")
    : strlen($adminComment);

if(
    $table === null
    || (!$isPromotionDecision && $approvalStatus === null)
    || $listingId === false
    || $commentLength > 2000
){
    http_response_code(400);
    exit("Invalid listing review request.");
}

if($isPromotionDecision){
    if(!mysqli_begin_transaction($conn)){
        error_log("Unable to begin promotion review: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to review the promotion.");
    }

    $promotionStmt = mysqli_prepare(
        $conn,
        "SELECT id, vendor_id
         FROM gem_listing_promotions
         WHERE listing_type = ? AND listing_id = ? AND status = 'Pending'
         FOR UPDATE"
    );
    if(!$promotionStmt){
        mysqli_rollback($conn);
        error_log("Unable to prepare promotion review lookup: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to review the promotion.");
    }
    mysqli_stmt_bind_param($promotionStmt, "si", $type, $listingId);
    if(!mysqli_stmt_execute($promotionStmt)){
        mysqli_stmt_close($promotionStmt);
        mysqli_rollback($conn);
        http_response_code(500);
        exit("Unable to review the promotion.");
    }
    $promotion = mysqli_fetch_assoc(mysqli_stmt_get_result($promotionStmt));
    mysqli_stmt_close($promotionStmt);
    if(!$promotion){
        mysqli_rollback($conn);
        $_SESSION["admin_listing_review_flash"] = [
            "type" => "error",
            "message" => "That promotion is no longer waiting for review."
        ];
    }else{
        $vendorId = (int) $promotion["vendor_id"];
        $promotionId = (int) $promotion["id"];

        if($decision === "promotion_reject"){
            $rejectionReason = $adminComment === "" ? null : $adminComment;
            $rejectStmt = mysqli_prepare(
                $conn,
                "UPDATE gem_listing_promotions
                 SET status = 'Rejected', rejection_reason = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ? AND status = 'Pending'"
            );
            if(!$rejectStmt){
                mysqli_rollback($conn);
                error_log("Unable to prepare priority promotion rejection: " . mysqli_error($conn));
                http_response_code(500);
                exit("Unable to reject the priority promotion.");
            }
            $adminId = (int) $_SESSION["admin_id"];
            mysqli_stmt_bind_param($rejectStmt, "sii", $rejectionReason, $adminId, $promotionId);
            $rejected = mysqli_stmt_execute($rejectStmt) && mysqli_stmt_affected_rows($rejectStmt) === 1;
            mysqli_stmt_close($rejectStmt);

            if(!$rejected){
                mysqli_rollback($conn);
                http_response_code(409);
                exit("That promotion could not be rejected.");
            }
            $markReadStmt = mysqli_prepare(
                $conn,
                "UPDATE admin_notifications
                 SET is_read = 1
                 WHERE type = 'priority_promotion' AND reference_id = ? AND reference_type = ?"
            );
            if(!$markReadStmt){
                mysqli_rollback($conn);
                error_log("Unable to prepare priority promotion notification update: " . mysqli_error($conn));
                http_response_code(500);
                exit("Unable to update the priority promotion notification.");
            }
            mysqli_stmt_bind_param($markReadStmt, "is", $listingId, $type);
            if(!mysqli_stmt_execute($markReadStmt)){
                mysqli_stmt_close($markReadStmt);
                mysqli_rollback($conn);
                error_log("Unable to update priority promotion notification: " . mysqli_error($conn));
                http_response_code(500);
                exit("Unable to update the priority promotion notification.");
            }
            mysqli_stmt_close($markReadStmt);
            if(!mysqli_commit($conn)){
                mysqli_rollback($conn);
                http_response_code(500);
                exit("Unable to complete the priority promotion rejection.");
            }
            $_SESSION["admin_listing_review_flash"] = [
                "type" => "success",
                "message" => "Priority promotion rejected. No Gem was deducted."
            ];
        }else{
            $listingStmt = mysqli_prepare(
                $conn,
                "SELECT id, is_priority_listing FROM " . $table . "
                 WHERE id = ? AND vendor_id = ? FOR UPDATE"
            );
            if(!$listingStmt){
                mysqli_rollback($conn);
                error_log("Unable to prepare listing lookup for promotion approval: " . mysqli_error($conn));
                http_response_code(500);
                exit("Unable to load the listing for promotion approval.");
            }
            mysqli_stmt_bind_param($listingStmt, "ii", $listingId, $vendorId);
            if(!mysqli_stmt_execute($listingStmt)){
                mysqli_stmt_close($listingStmt);
                mysqli_rollback($conn);
                http_response_code(500);
                exit("Unable to load the listing for promotion approval.");
            }
            $listing = mysqli_fetch_assoc(mysqli_stmt_get_result($listingStmt));
            mysqli_stmt_close($listingStmt);

            $walletStmt = mysqli_prepare(
                $conn,
                "SELECT balance FROM gem_wallets WHERE vendor_id = ? FOR UPDATE"
            );
            if(!$walletStmt){
                mysqli_rollback($conn);
                error_log("Unable to prepare Gem wallet check for promotion approval: " . mysqli_error($conn));
                http_response_code(500);
                exit("Unable to check the vendor's Gem balance.");
            }
            mysqli_stmt_bind_param($walletStmt, "i", $vendorId);
            if(!mysqli_stmt_execute($walletStmt)){
                mysqli_stmt_close($walletStmt);
                mysqli_rollback($conn);
                error_log("Unable to check Gem wallet for promotion approval: " . mysqli_error($conn));
                http_response_code(500);
                exit("Unable to check the vendor's Gem balance.");
            }
            $wallet = mysqli_fetch_assoc(mysqli_stmt_get_result($walletStmt));
            mysqli_stmt_close($walletStmt);

            if(!$listing || (int) $listing["is_priority_listing"] === 1){
                mysqli_rollback($conn);
                $_SESSION["admin_listing_review_flash"] = [
                    "type" => "error",
                    "message" => "That listing is unavailable or already priority sponsored."
                ];
            }elseif(!$wallet || (int) $wallet["balance"] < 1){
                mysqli_rollback($conn);
                $_SESSION["admin_listing_review_flash"] = [
                    "type" => "error",
                    "message" => "Promotion not approved because the vendor has no Promotional Gems."
                ];
            }else{
                $deductStmt = mysqli_prepare(
                    $conn,
                    "UPDATE gem_wallets SET balance = balance - 1
                     WHERE vendor_id = ? AND balance >= 1"
                );
                if(!$deductStmt){
                    mysqli_rollback($conn);
                    error_log("Unable to prepare Gem deduction for promotion approval: " . mysqli_error($conn));
                    http_response_code(500);
                    exit("Unable to deduct a Gem for this promotion.");
                }
                mysqli_stmt_bind_param($deductStmt, "i", $vendorId);
                $deducted = mysqli_stmt_execute($deductStmt) && mysqli_stmt_affected_rows($deductStmt) === 1;
                mysqli_stmt_close($deductStmt);

                $approveListingStmt = mysqli_prepare(
                    $conn,
                    "UPDATE " . $table . "
                     SET is_priority_listing = 1, priority_promoted_at = NOW()
                     WHERE id = ? AND vendor_id = ? AND is_priority_listing = 0"
                );
                if(!$approveListingStmt){
                    mysqli_rollback($conn);
                    error_log("Unable to prepare priority listing activation: " . mysqli_error($conn));
                    http_response_code(500);
                    exit("Unable to activate the priority listing.");
                }
                mysqli_stmt_bind_param($approveListingStmt, "ii", $listingId, $vendorId);
                $listingUpdated = mysqli_stmt_execute($approveListingStmt) && mysqli_stmt_affected_rows($approveListingStmt) === 1;
                mysqli_stmt_close($approveListingStmt);

                $adminId = (int) $_SESSION["admin_id"];
                $approvePromotionStmt = mysqli_prepare(
                    $conn,
                    "UPDATE gem_listing_promotions
                     SET status = 'Approved', rejection_reason = NULL, reviewed_by = ?, reviewed_at = NOW()
                     WHERE id = ? AND status = 'Pending'"
                );
                if(!$approvePromotionStmt){
                    mysqli_rollback($conn);
                    error_log("Unable to prepare priority promotion approval: " . mysqli_error($conn));
                    http_response_code(500);
                    exit("Unable to approve the priority promotion.");
                }
                mysqli_stmt_bind_param($approvePromotionStmt, "ii", $adminId, $promotionId);
                $promotionUpdated = mysqli_stmt_execute($approvePromotionStmt) && mysqli_stmt_affected_rows($approvePromotionStmt) === 1;
                mysqli_stmt_close($approvePromotionStmt);

                $gemsDelta = -1;
                $description = "Approved priority promotion for " . $type . " #" . $listingId;
                $ledgerStmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO gem_transactions (
                        vendor_id, transaction_type, listing_type, listing_id, gems_delta, description
                     ) VALUES (?, 'promotion', ?, ?, ?, ?)"
                );
                if(!$ledgerStmt){
                    mysqli_rollback($conn);
                    error_log("Unable to prepare Gem promotion ledger entry: " . mysqli_error($conn));
                    http_response_code(500);
                    exit("Unable to record the promotion Gem deduction.");
                }
                mysqli_stmt_bind_param($ledgerStmt, "isiis", $vendorId, $type, $listingId, $gemsDelta, $description);
                $ledgerAdded = mysqli_stmt_execute($ledgerStmt);
                mysqli_stmt_close($ledgerStmt);

                if(!$deducted || !$listingUpdated || !$promotionUpdated || !$ledgerAdded){
                    mysqli_rollback($conn);
                    http_response_code(409);
                    exit("The priority promotion approval could not be completed.");
                }
                $vendorNotificationTitle = "Priority promotion approved";
                $vendorNotificationMessage = "Your priority promotion request for your "
                    . $type . " listing (#" . $listingId
                    . ") was approved. The listing is now sponsored, and one Gem was deducted.";
                $vendorNoticeStmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO gem_vendor_notifications (
                        vendor_id, payment_id, title, message
                    ) VALUES (?, NULL, ?, ?)"
                );
                if(!$vendorNoticeStmt){
                    mysqli_rollback($conn);
                    error_log("Unable to prepare priority promotion vendor notification: " . mysqli_error($conn));
                    http_response_code(500);
                    exit("Unable to notify the vendor about the approved priority promotion.");
                }
                mysqli_stmt_bind_param(
                    $vendorNoticeStmt,
                    "iss",
                    $vendorId,
                    $vendorNotificationTitle,
                    $vendorNotificationMessage
                );
                if(!mysqli_stmt_execute($vendorNoticeStmt)){
                    $notificationError = mysqli_stmt_error($vendorNoticeStmt);
                    mysqli_stmt_close($vendorNoticeStmt);
                    mysqli_rollback($conn);
                    error_log("Unable to create priority promotion vendor notification: " . $notificationError);
                    http_response_code(500);
                    exit("Unable to notify the vendor about the approved priority promotion.");
                }
                mysqli_stmt_close($vendorNoticeStmt);

                $markReadStmt = mysqli_prepare(
                    $conn,
                    "UPDATE admin_notifications
                     SET is_read = 1
                     WHERE type = 'priority_promotion' AND reference_id = ? AND reference_type = ?"
                );
                if(!$markReadStmt){
                    mysqli_rollback($conn);
                    error_log("Unable to prepare priority promotion notification update: " . mysqli_error($conn));
                    http_response_code(500);
                    exit("Unable to update the priority promotion notification.");
                }
                mysqli_stmt_bind_param($markReadStmt, "is", $listingId, $type);
                if(!mysqli_stmt_execute($markReadStmt)){
                    mysqli_stmt_close($markReadStmt);
                    mysqli_rollback($conn);
                    error_log("Unable to update priority promotion notification: " . mysqli_error($conn));
                    http_response_code(500);
                    exit("Unable to update the priority promotion notification.");
                }
                mysqli_stmt_close($markReadStmt);
                if(!mysqli_commit($conn)){
                    mysqli_rollback($conn);
                    http_response_code(500);
                    exit("Unable to complete the priority promotion approval.");
                }
                $_SESSION["admin_listing_review_flash"] = [
                    "type" => "success",
                    "message" => "Priority promotion approved. One Gem was deducted and the sponsored tag is active."
                ];
            }
        }
    }

    $returnStatus = $_POST["return_approval_status"] ?? "Pending";
    if(
        !is_string($returnStatus)
        || !in_array($returnStatus, ["All", "Pending", "Approved", "Rejected"], true)
    ){
        $returnStatus = "Pending";
    }

    $returnParameters = ["approval_status" => $returnStatus];
    if(($_POST["return_promotion_only"] ?? null) === "1"){
        $returnParameters["promotion_only"] = 1;
    }
    $returnVendorId = filter_var(
        is_scalar($_POST["return_vendor_id"] ?? null) ? $_POST["return_vendor_id"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($returnVendorId !== false){
        $returnParameters["vendor_id"] = (int) $returnVendorId;
    }

    header("Location: listing-reviews.php?" . http_build_query($returnParameters));
    exit();
}

$stmt = mysqli_prepare(
    $conn,
    "UPDATE " . $table . "
     SET approval_status = ?, admin_review_comment = ?
     WHERE id = ? AND vendor_id IS NOT NULL AND approval_status = 'Pending'"
);
if(!$stmt){
    error_log("Unable to prepare listing review update: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to update listing review.");
}

$listingId = (int) $listingId;
$commentToSave = $adminComment === "" ? null : $adminComment;
mysqli_stmt_bind_param($stmt, "ssi", $approvalStatus, $commentToSave, $listingId);
if(!mysqli_stmt_execute($stmt)){
    error_log("Unable to update listing review: " . mysqli_stmt_error($stmt));
    mysqli_stmt_close($stmt);
    http_response_code(500);
    exit("Unable to update listing review.");
}

$updated = mysqli_stmt_affected_rows($stmt) === 1;
mysqli_stmt_close($stmt);

if(!$updated){
    $_SESSION["admin_listing_review_flash"] = [
        "type" => "error",
        "message" => "That listing is no longer waiting for review."
    ];
}else{
    $_SESSION["admin_listing_review_flash"] = [
        "type" => "success",
        "message" => "Listing " . strtolower($approvalStatus) . ". Publication and availability statuses were not changed."
    ];
}

$returnStatus = $_POST["return_approval_status"] ?? "Pending";
if(
    !is_string($returnStatus)
    || !in_array($returnStatus, ["All", "Pending", "Approved", "Rejected"], true)
){
    $returnStatus = "Pending";
}

$returnParameters = ["approval_status" => $returnStatus];
$returnVendorId = filter_var(
    is_scalar($_POST["return_vendor_id"] ?? null) ? $_POST["return_vendor_id"] : null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
if($returnVendorId !== false){
    $returnParameters["vendor_id"] = (int) $returnVendorId;
}

header("Location: listing-reviews.php?" . http_build_query($returnParameters));
exit();
