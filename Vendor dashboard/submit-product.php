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
$productName = ultimateVendorListingPostString("product_name");
$description = ultimateVendorListingPostString("description");
$priceInput = ultimateVendorListingPostString("price");
$discountInput = ultimateVendorListingPostString("discount_price");
$stockInput = filter_var(
    ultimateVendorListingPostString("stock_quantity"),
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 0]]
);
$condition = ultimateVendorListingPostString("product_condition");
$brand = ultimateVendorListingPostString("brand");
$specifications = ultimateVendorListingPostString("specifications");

$error = "";
if($categoryId === false || $subcategoryId === false || $subcategoryId === null){
    $error = "Select a valid category and subcategory.";
}elseif(!ultimateValidateListingCategory(
    $conn,
    (int) $categoryId,
    $subcategoryId === null ? null : (int) $subcategoryId,
    "product_subcategories"
)){
    $error = "The selected category or subcategory is invalid.";
}elseif(
    $productName === ""
    || strlen($productName) > 255
    || $description === ""
    || !in_array($tier, ["Essentials", "Royals"], true)
    || !is_numeric($priceInput)
    || (float) $priceInput < 0
    || (float) $priceInput > 9999999999.99
    || $stockInput === false
    || !in_array($condition, ["New", "Used"], true)
    || strlen($brand) > 100
){
    $error = "Check the required product details and try again.";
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
$stockQuantity = $stockInput === false ? 0 : (int) $stockInput;
$subcategoryId = $subcategoryId === null ? null : (int) $subcategoryId;
$categoryId = $categoryId === false ? 0 : (int) $categoryId;
$vendorId = (int) $vendor["id"];
$condition = $condition === "" ? "New" : $condition;
$brand = $brand === "" ? null : $brand;
$specifications = $specifications === "" ? null : $specifications;

$storedFiles = [];
$mainImage = null;
$demoVideo = null;
$galleryPaths = [];

if($error === ""){
    $mainImage = ultimateStoreVendorListingUpload(
        $_FILES["image"] ?? [],
        "product_image",
        true,
        $error,
        $storedFiles
    );
}

if($error === "" && isset($_FILES["demo_video"])){
    $demoVideo = ultimateStoreVendorListingUpload(
        $_FILES["demo_video"],
        "product_video",
        false,
        $error,
        $storedFiles
    );
}

if($error === "" && isset($_FILES["additional_images"])){
    $galleryPaths = ultimateStoreVendorListingGallery(
        $_FILES["additional_images"],
        "product_gallery",
        $error,
        $storedFiles
    );
}

if($error !== ""){
    ultimateCleanupVendorListingUploads($storedFiles);
    ultimateVendorListingFlash("error", $error);
    header("Location: products.php");
    exit();
}

if(!mysqli_begin_transaction($conn)){
    error_log("Unable to start product submission transaction: " . mysqli_error($conn));
    ultimateCleanupVendorListingUploads($storedFiles);
    ultimateVendorListingFlash("error", "The product could not be submitted. Please try again.");
    header("Location: products.php");
    exit();
}

$insertQuery = "
    INSERT INTO products (
        category_id,
        subcategory_id,
        vendor_id,
        tier,
        product_name,
        description,
        price,
        discount_price,
        stock_quantity,
        product_condition,
        brand,
        specifications,
        image,
        demo_video,
        status,
        approval_status,
        availability_status,
        last_availability_renewal,
        availability_renewal_due
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', 'Pending', 'Available', NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR))
";
$stmt = mysqli_prepare($conn, $insertQuery);

if(!$stmt){
    $error = mysqli_error($conn);
}else{
    mysqli_stmt_bind_param(
        $stmt,
        "iiisssddisssss",
        $categoryId,
        $subcategoryId,
        $vendorId,
        $tier,
        $productName,
        $description,
        $price,
        $discountPrice,
        $stockQuantity,
        $condition,
        $brand,
        $specifications,
        $mainImage,
        $demoVideo
    );

    if(!mysqli_stmt_execute($stmt)){
        $error = mysqli_stmt_error($stmt);
    }
}

if($error === ""){
    $productId = mysqli_insert_id($conn);
    if(!empty($galleryPaths)){
        $galleryStmt = mysqli_prepare(
            $conn,
            "INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)"
        );

        if(!$galleryStmt){
            $error = mysqli_error($conn);
        }else{
            foreach($galleryPaths as $sortOrder => $galleryPath){
                mysqli_stmt_bind_param($galleryStmt, "isi", $productId, $galleryPath, $sortOrder);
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
        "product",
        $vendorId,
        (string) $vendor["store_name"],
        $productName
    );
    if($notificationId === null){
        $error = "Unable to notify the administrator about the product submission.";
    }
}

if(isset($stmt) && $stmt instanceof mysqli_stmt){
    mysqli_stmt_close($stmt);
}

if($error !== ""){
    mysqli_rollback($conn);
    error_log("Product submission failed: " . $error);
    ultimateCleanupVendorListingUploads($storedFiles);
    ultimateVendorListingFlash("error", "The product could not be submitted. Please try again.");
    header("Location: products.php");
    exit();
}

if(!mysqli_commit($conn)){
    $commitError = mysqli_error($conn);
    mysqli_rollback($conn);
    if(isset($notificationId) && $notificationId !== null){
        ultimateDeleteVendorListingReviewNotification($conn, $notificationId);
    }
    error_log("Product submission commit failed: " . $commitError);
    ultimateCleanupVendorListingUploads($storedFiles);
    ultimateVendorListingFlash("error", "The product could not be submitted. Please try again.");
    header("Location: products.php");
    exit();
}

ultimateVendorListingFlash(
    "success",
    "Product submitted. It will be published after administrator approval."
);
header("Location: products.php");
exit();
