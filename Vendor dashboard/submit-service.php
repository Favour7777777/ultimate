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
if(!ultimateVendorListingCsrfIsValid($_POST["csrf_token"] ?? null)){
    http_response_code(400);
    exit("Invalid request token. Reload the page and try again.");
}

$categoryId = filter_var(
    ultimateVendorListingPostString("category_id"),
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
$subcategoryValue = ultimateVendorListingPostString("subcategory_id");
$subcategoryId = $subcategoryValue === ""
    ? null
    : filter_var($subcategoryValue, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$tier = ultimateVendorListingPostString("tier");
$serviceName = ultimateVendorListingPostString("service_name");
$description = ultimateVendorListingPostString("description");
$priceInput = ultimateVendorListingPostString("price");
$discountInput = ultimateVendorListingPostString("discount_price");
$duration = ultimateVendorListingPostString("duration");
$serviceType = ultimateVendorListingPostString("service_type");

$error = "";
if($categoryId === false || $subcategoryId === false || $subcategoryId === null){
    $error = "Select a valid category and subcategory.";
}elseif(!ultimateValidateListingCategory(
    $conn,
    (int) $categoryId,
    $subcategoryId === null ? null : (int) $subcategoryId,
    "service_subcategories"
)){
    $error = "The selected category or subcategory is invalid.";
}elseif(
    $serviceName === ""
    || strlen($serviceName) > 255
    || $description === ""
    || !in_array($tier, ["Essentials", "Royals"], true)
    || !is_numeric($priceInput)
    || (float) $priceInput < 0
    || (float) $priceInput > 9999999999.99
    || strlen($duration) > 100
    || !in_array($serviceType, ["Home Service", "Remote Service", "On-site Service"], true)
){
    $error = "Check the required service details and try again.";
}elseif(
    $discountInput !== ""
    && (
        !is_numeric($discountInput)
        || (float) $discountInput < 0
        || (float) $discountInput >= (float) $priceInput
        || (float) $discountInput > 9999999999.99
    )
){
    $error = "The discount price must be valid and lower than the original price.";
}

$discountPrice = $discountInput === "" ? null : (float) $discountInput;
$price = (float) $priceInput;
$subcategoryId = $subcategoryId === null ? null : (int) $subcategoryId;
$categoryId = $categoryId === false ? 0 : (int) $categoryId;
$vendorId = (int) $vendor["id"];
$duration = $duration === "" ? null : $duration;

$storedFiles = [];
$mainImage = null;
$demoVideo = null;
$galleryPaths = [];

if($error === ""){
    $mainImage = ultimateStoreVendorListingUpload(
        $_FILES["image"] ?? [],
        "service_image",
        true,
        $error,
        $storedFiles
    );
}

if($error === "" && isset($_FILES["demo_video"])){
    $demoVideo = ultimateStoreVendorListingUpload(
        $_FILES["demo_video"],
        "service_video",
        false,
        $error,
        $storedFiles
    );
}

if($error === "" && isset($_FILES["additional_images"])){
    $galleryPaths = ultimateStoreVendorListingGallery(
        $_FILES["additional_images"],
        "service_gallery",
        $error,
        $storedFiles
    );
}

if($error !== ""){
    ultimateCleanupVendorListingUploads($storedFiles);
    ultimateVendorListingFlash("error", $error);
    header("Location: services.php");
    exit();
}

if(!mysqli_begin_transaction($conn)){
    error_log("Unable to start service submission transaction: " . mysqli_error($conn));
    ultimateCleanupVendorListingUploads($storedFiles);
    ultimateVendorListingFlash("error", "The service could not be submitted. Please try again.");
    header("Location: services.php");
    exit();
}

$insertQuery = "
    INSERT INTO services (
        category_id,
        subcategory_id,
        vendor_id,
        tier,
        service_name,
        description,
        price,
        discount_price,
        duration,
        service_type,
        image,
        demo_video,
        status,
        approval_status,
        availability_status,
        last_availability_renewal,
        availability_renewal_due
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', 'Pending', 'Available', NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR))
";
$stmt = mysqli_prepare($conn, $insertQuery);

if(!$stmt){
    $error = mysqli_error($conn);
}else{
    mysqli_stmt_bind_param(
        $stmt,
        "iiisssddssss",
        $categoryId,
        $subcategoryId,
        $vendorId,
        $tier,
        $serviceName,
        $description,
        $price,
        $discountPrice,
        $duration,
        $serviceType,
        $mainImage,
        $demoVideo
    );

    if(!mysqli_stmt_execute($stmt)){
        $error = mysqli_stmt_error($stmt);
    }
}

if($error === ""){
    $serviceId = mysqli_insert_id($conn);
    if(!empty($galleryPaths)){
        $galleryStmt = mysqli_prepare(
            $conn,
            "INSERT INTO service_images (service_id, image_path, sort_order) VALUES (?, ?, ?)"
        );

        if(!$galleryStmt){
            $error = mysqli_error($conn);
        }else{
            foreach($galleryPaths as $sortOrder => $galleryPath){
                mysqli_stmt_bind_param($galleryStmt, "isi", $serviceId, $galleryPath, $sortOrder);
                if(!mysqli_stmt_execute($galleryStmt)){
                    $error = mysqli_stmt_error($galleryStmt);
                    break;
                }
            }
            mysqli_stmt_close($galleryStmt);
        }
    }
}

if($error === ""){
    $notificationId = ultimateCreateVendorListingReviewNotification(
        $conn,
        "service",
        $vendorId,
        (string) $vendor["store_name"],
        $serviceName
    );
    if($notificationId === null){
        $error = "Unable to notify the administrator about the service submission.";
    }
}

if(isset($stmt) && $stmt instanceof mysqli_stmt){
    mysqli_stmt_close($stmt);
}

if($error !== ""){
    mysqli_rollback($conn);
    error_log("Service submission failed: " . $error);
    ultimateCleanupVendorListingUploads($storedFiles);
    ultimateVendorListingFlash("error", "The service could not be submitted. Please try again.");
    header("Location: services.php");
    exit();
}

if(!mysqli_commit($conn)){
    $commitError = mysqli_error($conn);
    mysqli_rollback($conn);
    if(isset($notificationId) && $notificationId !== null){
        ultimateDeleteVendorListingReviewNotification($conn, $notificationId);
    }
    error_log("Service submission commit failed: " . $commitError);
    ultimateCleanupVendorListingUploads($storedFiles);
    ultimateVendorListingFlash("error", "The service could not be submitted. Please try again.");
    header("Location: services.php");
    exit();
}

ultimateVendorListingFlash(
    "success",
    "Service submitted. It will be published after administrator approval."
);
header("Location: services.php");
exit();
