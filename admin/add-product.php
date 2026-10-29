
<?php

session_start();

/* =========================================
   ADMIN PROTECTION
========================================= */

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

/* =========================================
   DATABASE CONNECTION
========================================= */

require_once "../config.php";
require_once "../includes/classification-engine.php";

/* =========================================
   PAGE INFORMATION
========================================= */

$currentPage = "products";
$pageTitle = "Add Product";
$pageDescription = "Add a new product to your Ultimate marketplace";

$success = false;
$error = "";
$recommendedTier = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $requestSize = (int) ($_SERVER["CONTENT_LENGTH"] ?? 0);
    $postMaxSize = trim((string) ini_get("post_max_size"));
    $postMaxSizeBytes = (int) $postMaxSize;
    $postMaxSizeUnit = strtolower(substr($postMaxSize, -1));

    if ($postMaxSizeUnit === "g") {
        $postMaxSizeBytes *= 1024 * 1024 * 1024;
    } elseif ($postMaxSizeUnit === "m") {
        $postMaxSizeBytes *= 1024 * 1024;
    } elseif ($postMaxSizeUnit === "k") {
        $postMaxSizeBytes *= 1024;
    }

    if (
        $requestSize > 0 &&
        $postMaxSizeBytes > 0 &&
        $requestSize > $postMaxSizeBytes &&
        empty($_POST) &&
        empty($_FILES)
    ) {
        $error = "The upload exceeds PHP's post_max_size limit (" .
            $postMaxSize .
            "). Increase post_max_size to at least 350M to upload a 250MB video and additional images.";
    }
}

/* =========================================
   FETCH ALL CATEGORIES
========================================= */

$categoryQuery = "
    SELECT id, title
    FROM categories
    ORDER BY title ASC
";

$categoryResult = mysqli_query($conn, $categoryQuery);

if (!$categoryResult) {
    $error = "Unable to load categories.";
}

$subcategoryQuery = "
    SELECT id, category_id, name
    FROM product_subcategories
    ORDER BY name ASC
";
$subcategoryResult = mysqli_query($conn, $subcategoryQuery);

if (!$subcategoryResult) {
    $error = "Unable to load product subcategories: " . mysqli_error($conn);
}

$subcategories = $subcategoryResult
    ? mysqli_fetch_all($subcategoryResult, MYSQLI_ASSOC)
    : [];

/* =========================================
   ADD PRODUCT
========================================= */

if (isset($_POST["add_product"])) {

    $categoryInput = filter_var(
        is_scalar($_POST["category_id"] ?? null)
            ? $_POST["category_id"]
            : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    $category_id = $categoryInput === false ? 0 : (int) $categoryInput;
    $subcategory_id = filter_var(
        is_scalar($_POST["subcategory_id"] ?? null)
            ? $_POST["subcategory_id"]
            : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    $subcategory_id = $subcategory_id === false ? 0 : (int) $subcategory_id;

    $tier = $_POST["tier"] ?? "";

    $product_name = trim($_POST["product_name"]);

    $description = trim($_POST["description"]);

    $price = (float) $_POST["price"];

    

    $discount_price = !empty($_POST["discount_price"])
        ? (float) $_POST["discount_price"]
        : null;

    $stock_quantity = (int) $_POST["stock_quantity"];

    $product_condition = $_POST["product_condition"];

    $brand = trim($_POST["brand"]);

    $specifications = trim($_POST["specifications"]);

    $status = $_POST["status"];

    $subcategoryExists = false;
    $subcategoryValidationError = "";
    if($category_id > 0 && $subcategory_id > 0){
        $subcategoryStmt = mysqli_prepare(
            $conn,
            "SELECT id FROM product_subcategories WHERE id = ? AND category_id = ?"
        );

        if(!$subcategoryStmt){
            $subcategoryValidationError = "Unable to validate the product subcategory: " .
                mysqli_error($conn);
        }else{
            mysqli_stmt_bind_param($subcategoryStmt, "ii", $subcategory_id, $category_id);
            if(!mysqli_stmt_execute($subcategoryStmt)){
                $subcategoryValidationError = "Unable to validate the product subcategory: " .
                    mysqli_stmt_error($subcategoryStmt);
            }else{
                $subcategoryExists = mysqli_stmt_get_result($subcategoryStmt)->num_rows === 1;
            }
            mysqli_stmt_close($subcategoryStmt);
        }
    }

    /* =========================================
       BASIC VALIDATION
    ========================================= */

    if($subcategoryValidationError !== ""){
        $error = $subcategoryValidationError;
    } elseif (
        empty($product_name) ||
        empty($description) ||
        $category_id <= 0
    ) {

        $error = "Please fill in all required fields.";

    } elseif (!$subcategoryExists) {

        $error = "Select a valid product subcategory for the selected category.";

    } elseif ($price < 0) {

        $error = "Price cannot be negative.";

    } elseif ($discount_price !== null && $discount_price >= $price) {

        $error = "Discount price must be lower than the original price.";

    } elseif ($stock_quantity < 0) {

        $error = "Stock quantity cannot be negative.";

    } elseif (!in_array($tier, ["Essentials", "Royals"], true)) {

        $error = "Please select a valid product tier.";

    } elseif (
        !in_array($product_condition, ["New", "Used"])
    ) {

        $error = "Invalid product condition.";

    } elseif (
        !in_array($status, ["Active", "Inactive"])
    ) {

        $error = "Invalid product status.";

    } else {

        /* =========================================
           IMAGE UPLOAD
        ========================================= */

        $image = "";
        $additionalImages = [];

        if (
            isset($_FILES["image"]) &&
            $_FILES["image"]["error"] === UPLOAD_ERR_OK
        ) {

            $uploadFolder = "uploads/products/";

            /* Create folder if it doesn't exist */

            if (!is_dir($uploadFolder)) {

                mkdir($uploadFolder, 0777, true);

            }


            /* Check that uploaded file is actually an image */

            $imageInfo = getimagesize($_FILES["image"]["tmp_name"]);

            if ($imageInfo === false) {

                $error = "The uploaded file is not a valid image.";

            } else {

                /* Allowed image types */

                $allowedTypes = [
                    "image/jpeg" => "jpg",
                    "image/png"  => "png",
                    "image/webp" => "webp",
                    "image/gif"  => "gif"
                ];

                $mimeType = $imageInfo["mime"];

                if (!isset($allowedTypes[$mimeType])) {

                    $error = "Only JPG, PNG, WEBP and GIF images are allowed.";

                } else {

                    /* Maximum file size: 5MB */

                    if ($_FILES["image"]["size"] > 5 * 1024 * 1024) {

                        $error = "Image size must not exceed 5MB.";

                    } else {

                        /*
                         * Generate a unique filename
                         * so two products cannot accidentally
                         * overwrite each other's images.
                         */

                        $extension = $allowedTypes[$mimeType];

                        $newFileName =
                            "product_" .
                            time() .
                            "_" .
                            uniqid() .
                            "." .
                            $extension;

                        $destination =
                            $uploadFolder .
                            $newFileName;


                        if (
                            move_uploaded_file(
                                $_FILES["image"]["tmp_name"],
                                $destination
                            )
                        ) {

                            $image = $destination;

                        } else {

                            $error = "Failed to upload the product image.";

                        }
                    }
                }
            }

        } else {

            $error = "Please select a product image.";

        }

        /* =========================================
           ADDITIONAL PRODUCT IMAGE UPLOADS
        ========================================= */

        if (
            empty($error) &&
            isset($_FILES["additional_images"]) &&
            is_array($_FILES["additional_images"]["name"])
        ) {
            $additionalImageFolder = __DIR__ . "/uploads/products/additional/";
            $additionalImageRelativeFolder = "uploads/products/additional/";

            if (
                !is_dir($additionalImageFolder) &&
                !mkdir($additionalImageFolder, 0755, true)
            ) {
                $error = "Failed to create the additional product image upload directory.";
            } else {
                $allowedAdditionalImageTypes = [
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp",
                    "image/gif" => "gif"
                ];

                foreach ($_FILES["additional_images"]["name"] as $index => $fileName) {
                    $uploadError = $_FILES["additional_images"]["error"][$index];

                    if ($uploadError === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    if ($uploadError !== UPLOAD_ERR_OK) {
                        $error = "An additional product image failed to upload (upload error " .
                            $uploadError .
                            ").";
                        break;
                    }

                    $temporaryPath = $_FILES["additional_images"]["tmp_name"][$index];
                    $fileSize = (int) $_FILES["additional_images"]["size"][$index];

                    if ($fileSize > 5 * 1024 * 1024) {
                        $error = "Each additional product image must not exceed 5MB.";
                        break;
                    }

                    $imageInfo = getimagesize($temporaryPath);

                    if ($imageInfo === false) {
                        $error = "An additional uploaded file is not a valid image.";
                        break;
                    }

                    $mimeType = $imageInfo["mime"];

                    if (!isset($allowedAdditionalImageTypes[$mimeType])) {
                        $error = "Additional images must be JPG, PNG, WEBP or GIF files.";
                        break;
                    }

                    $additionalImageName = "product_gallery_" .
                        bin2hex(random_bytes(16)) .
                        "." .
                        $allowedAdditionalImageTypes[$mimeType];
                    $additionalImageFullPath = $additionalImageFolder . $additionalImageName;

                    if (!move_uploaded_file($temporaryPath, $additionalImageFullPath)) {
                        $error = "Failed to save an additional product image.";
                        break;
                    }

                    $additionalImages[] = [
                        "path" => $additionalImageRelativeFolder . $additionalImageName,
                        "full_path" => $additionalImageFullPath
                    ];
                }
            }
        }


/* =========================================
   OPTIONAL DEMO VIDEO UPLOAD
========================================= */

        $demo_video = null;

        if (
            isset($_FILES["demo_video"]) &&
            $_FILES["demo_video"]["error"] !== UPLOAD_ERR_NO_FILE &&
            empty($error)
        ) {

            if ($_FILES["demo_video"]["error"] !== UPLOAD_ERR_OK) {

                switch ($_FILES["demo_video"]["error"]) {
                    case UPLOAD_ERR_INI_SIZE:
                        $error = "The demo video exceeds PHP's upload_max_filesize limit (" .
                            ini_get("upload_max_filesize") .
                            "). Increase upload_max_filesize to 250M and post_max_size to at least 350M, then restart Apache.";
                        break;
                    case UPLOAD_ERR_FORM_SIZE:
                        $error = "The demo video exceeds the form's maximum upload size.";
                        break;
                    case UPLOAD_ERR_PARTIAL:
                        $error = "The demo video was only partially uploaded. Please try again.";
                        break;
                    case UPLOAD_ERR_NO_TMP_DIR:
                    case UPLOAD_ERR_CANT_WRITE:
                        $error = "The server could not save the uploaded demo video. Check the PHP temporary and upload directories.";
                        break;
                    case UPLOAD_ERR_EXTENSION:
                        $error = "A PHP extension stopped the demo video upload.";
                        break;
                    default:
                        $error = "The demo video upload failed (upload error " .
                            $_FILES["demo_video"]["error"] .
                            ").";
                        break;
                }

            } elseif (
                $_FILES["demo_video"]["size"] > 250 * 1024 * 1024
            ) {

                $error = "The demo video must not exceed 250MB.";

            } else {

                $videoMimeTypes = [
                    "video/mp4"       => "mp4",
                    "video/webm"      => "webm",
                    "video/quicktime" => "mov"
                ];

                $finfo = new finfo(FILEINFO_MIME_TYPE);

                $videoMime = $finfo->file(
                    $_FILES["demo_video"]["tmp_name"]
                );

                if (!isset($videoMimeTypes[$videoMime])) {

                    $error = "Only MP4, WEBM and MOV videos are allowed.";

                } else {

                    $videoFolder = "uploads/products/videos/";

                    if (!is_dir($videoFolder)) {
                        mkdir($videoFolder, 0755, true);
                    }

                    $videoName = "demo_" . bin2hex(random_bytes(16))
                        . "." . $videoMimeTypes[$videoMime];

                    $videoDestination = $videoFolder . $videoName;

                    if (
                        move_uploaded_file(
                            $_FILES["demo_video"]["tmp_name"],
                            $videoDestination
                        )
                    ) {

                        $demo_video = $videoDestination;

                    } else {

                        $error = "Failed to save the demo video.";

                    }
                }
            }
        }

        if (!empty($error) && !empty($image) && file_exists($image)) {
            unlink($image);
        }

        if (!empty($error)) {
            foreach ($additionalImages as $additionalImage) {
                if (file_exists($additionalImage["full_path"])) {
                    unlink($additionalImage["full_path"]);
                }
            }
        }


        /* =========================================
           INSERT INTO DATABASE
        ========================================= */




        if (empty($error)) {

            /*
             * If there is a discount price,
             * use a normal placeholder.
             */

            if ($discount_price !== null) {

                $sql = "
                    INSERT INTO products (
                        category_id,
                        subcategory_id,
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
                        approval_status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved')
                ";

                $stmt = mysqli_prepare($conn, $sql);

                mysqli_stmt_bind_param(
                    $stmt,
                    "iisssddissssss",
                    $category_id,
                    $subcategory_id,
                    $tier,
                    $product_name,
                    $description,
                    $price,
                    $discount_price,
                    $stock_quantity,
                    $product_condition,
                    $brand,
                    $specifications,
                    $image,
                    $demo_video,
                    $status
                );

            } else {

                /*
                 * No discount price:
                 * store NULL in the database.
                 */

                $sql = "
                    INSERT INTO products (
                        category_id,
                        subcategory_id,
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
                        approval_status
                    )
                    VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved')
                ";

                $stmt = mysqli_prepare($conn, $sql);

                mysqli_stmt_bind_param(
                    $stmt,
                    "iisssdissssss",
                    $category_id,
                    $subcategory_id,
                    $tier,
                    $product_name,
                    $description,
                    $price,
                    $stock_quantity,
                    $product_condition,
                    $brand,
                    $specifications,
                    $image,
                    $demo_video,
                    $status
                );
            }


            /* =========================================
               EXECUTE INSERT
            ========================================= */

            if (!$stmt) {
                $error = "Failed to prepare product insert: " . mysqli_error($conn);
            } elseif (!mysqli_begin_transaction($conn)) {
                $error = "Failed to start the product database transaction: " . mysqli_error($conn);
            } else {
                if (!mysqli_stmt_execute($stmt)) {
                    $error = "Failed to add product: " . mysqli_stmt_error($stmt);
                    mysqli_rollback($conn);
                } else {
                    $productId = mysqli_insert_id($conn);
                    $galleryInsertSucceeded = true;

                    if (!empty($additionalImages)) {
                        $gallerySql = "
                            INSERT INTO product_images (product_id, image_path, sort_order)
                            VALUES (?, ?, ?)
                        ";
                        $galleryStmt = mysqli_prepare($conn, $gallerySql);

                        if (!$galleryStmt) {
                            $error = "Failed to prepare additional product image records: " .
                                mysqli_error($conn);
                            $galleryInsertSucceeded = false;
                        } else {
                            foreach ($additionalImages as $sortOrder => $additionalImage) {
                                mysqli_stmt_bind_param(
                                    $galleryStmt,
                                    "isi",
                                    $productId,
                                    $additionalImage["path"],
                                    $sortOrder
                                );

                                if (!mysqli_stmt_execute($galleryStmt)) {
                                    $error = "Failed to save an additional product image record: " .
                                        mysqli_stmt_error($galleryStmt);
                                    $galleryInsertSucceeded = false;
                                    break;
                                }
                            }

                            mysqli_stmt_close($galleryStmt);
                        }
                    }

                    if ($galleryInsertSucceeded && mysqli_commit($conn)) {
                        $success = true;
                    } else {
                        if ($galleryInsertSucceeded) {
                            $error = "Failed to commit the product and image records: " .
                                mysqli_error($conn);
                        }
                        mysqli_rollback($conn);
                    }
                }
            }

            if (!$success) {
                if (!empty($image) && file_exists($image)) {
                    unlink($image);
                }

                if (!empty($demo_video) && file_exists($demo_video)) {
                    unlink($demo_video);
                }

                foreach ($additionalImages as $additionalImage) {
                    if (file_exists($additionalImage["full_path"])) {
                        unlink($additionalImage["full_path"]);
                    }
                }
            }

            if ($stmt) {
                mysqli_stmt_close($stmt);
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Add Product | Ultimate Admin</title>


    <!-- GOOGLE FONT -->

    <link rel="preconnect"
          href="https://fonts.googleapis.com">

    <link rel="preconnect"
          href="https://fonts.gstatic.com"
          crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
          rel="stylesheet">


    <!-- FONT AWESOME -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">


    <!-- ADMIN CSS -->

    <link rel="stylesheet"
          href="assets/css/admin.css">


    <style>

        /* =========================================
           PAGE
        ========================================= */

        .admin-content {
            padding: 35px;
        }


        /* =========================================
           PAGE HEADER
        ========================================= */

        .product-page-header {

            display: flex;

            justify-content: space-between;

            align-items: center;

            gap: 20px;

            margin-bottom: 25px;
        }


        .product-page-header h2 {

            color: #ffffff;

            font-size: 23px;

            font-weight: 600;

            margin: 0;
        }


        .product-page-header p {

            color: #918697;

            font-size: 11px;

            margin-top: 6px;
        }


        .back-products {

            display: inline-flex;

            align-items: center;

            gap: 8px;

            padding: 11px 17px;

            background: #19141f;

            border: 1px solid rgba(255,255,255,.07);

            border-radius: 10px;

            color: #d9d0df;

            text-decoration: none;

            font-size: 10px;

            transition: .25s;
        }


        .back-products:hover {

            border-color: rgba(155,101,211,.5);

            color: #ffffff;

            transform: translateY(-2px);
        }


        /* =========================================
           FORM CONTAINER
        ========================================= */

        .product-form-card {

            background: linear-gradient(
                145deg,
                #1b1621,
                #100d13
            );

            border: 1px solid rgba(255,255,255,.07);

            border-radius: 20px;

            padding: 30px;

            box-shadow:
                0 20px 60px rgba(0,0,0,.20);
        }


        /* =========================================
           FORM GRID
        ========================================= */

        .product-form-grid {

            display: grid;

            grid-template-columns: repeat(2, 1fr);

            gap: 22px;
        }


        .product-field {

            display: flex;

            flex-direction: column;

            gap: 8px;
        }


        .product-field.full {

            grid-column: 1 / -1;
        }


        .product-field label {

            color: #cfc5d5;

            font-size: 11px;

            font-weight: 500;
        }


        .required-star {

            color: #a96ddd;

            margin-left: 3px;
        }


        /* =========================================
           INPUTS
        ========================================= */

        .product-field input,
        .product-field select,
        .product-field textarea {

            width: 100%;

            box-sizing: border-box;

            padding: 14px 15px;

            background: #0f0c12;

            border: 1px solid rgba(255,255,255,.08);

            border-radius: 11px;

            color: #ffffff;

            outline: none;

            font-family: Poppins, sans-serif;

            font-size: 11px;

            transition: .25s;
        }


        .product-field input::placeholder,
        .product-field textarea::placeholder {

            color: #625a67;
        }


        .product-field input:focus,
        .product-field select:focus,
        .product-field textarea:focus {

            border-color: #9b65d3;

            box-shadow:
                0 0 0 3px rgba(155,101,211,.10);
        }


        .product-field textarea {

            min-height: 125px;

            resize: vertical;
        }


        .product-field select option {

            background: #17131d;

            color: #ffffff;
        }


        /* =========================================
           FILE INPUT
        ========================================= */

        .product-field input[type="file"] {

            padding: 11px;

            cursor: pointer;
        }


        .image-help {

            color: #716877;

            font-size: 9px;

            margin-top: -2px;
        }


        /* =========================================
           SAVE BUTTON
        ========================================= */

        .product-submit-area {

            margin-top: 30px;

            padding-top: 25px;

            border-top: 1px solid rgba(255,255,255,.06);

            display: flex;

            justify-content: flex-end;
        }


        .save-product-btn {

            border: none;

            padding: 14px 24px;

            border-radius: 11px;

            background:
                linear-gradient(
                    135deg,
                    #9b65d3,
                    #602d86
                );

            color: #ffffff;

            font-family: Poppins, sans-serif;

            font-size: 11px;

            font-weight: 600;

            cursor: pointer;

            display: flex;

            align-items: center;

            gap: 9px;

            transition: .25s;
        }


        .save-product-btn:hover {

            transform: translateY(-2px);

            box-shadow:
                0 12px 30px rgba(104,47,137,.35);
        }


        /* =========================================
           ERROR MESSAGE
        ========================================= */

        .error-message {

            margin-bottom: 20px;

            padding: 14px 16px;

            border-radius: 11px;

            background: rgba(180,40,60,.10);

            border: 1px solid rgba(220,70,90,.20);

            color: #ff9eac;

            font-size: 10px;

            display: flex;

            align-items: center;

            gap: 10px;
        }


        /* =========================================
           SUCCESS MODAL
        ========================================= */

        .success-overlay {

            position: fixed;

            inset: 0;

            background: rgba(0,0,0,.75);

            backdrop-filter: blur(10px);

            -webkit-backdrop-filter: blur(10px);

            display: flex;

            align-items: center;

            justify-content: center;

            z-index: 9999;

            padding: 20px;
        }


        .success-modal {

            width: 100%;

            max-width: 420px;

            background:
                linear-gradient(
                    145deg,
                    #21192a,
                    #100c14
                );

            border: 1px solid rgba(255,255,255,.09);

            border-radius: 22px;

            padding: 35px 30px;

            text-align: center;

            box-shadow:
                0 30px 80px rgba(0,0,0,.55);

            animation: modalAppear .3s ease;
        }


        @keyframes modalAppear {

            from {

                opacity: 0;

                transform: translateY(20px) scale(.96);

            }

            to {

                opacity: 1;

                transform: translateY(0) scale(1);

            }
        }


        .success-icon {

            width: 70px;

            height: 70px;

            margin: 0 auto 18px;

            border-radius: 50%;

            display: flex;

            align-items: center;

            justify-content: center;

            background: rgba(92,214,137,.10);

            border: 1px solid rgba(92,214,137,.20);

            color: #6ee7a0;

            font-size: 30px;
        }


        .success-modal h3 {

            color: #ffffff;

            font-size: 18px;

            margin: 0 0 10px;
        }


        .success-modal p {

            color: #94899b;

            font-size: 10px;

            line-height: 1.7;

            margin-bottom: 25px;
        }


        .modal-actions {

            display: flex;

            gap: 10px;
        }


        .modal-btn {

            flex: 1;

            padding: 12px;

            border-radius: 10px;

            text-decoration: none;

            font-size: 10px;

            transition: .25s;
        }


        .modal-primary {

            background: #8f5bc5;

            color: #ffffff;
        }


        .modal-secondary {

            background: #29222f;

            color: #d8cfdd;

            border: 1px solid rgba(255,255,255,.06);
        }


        .modal-btn:hover {

            transform: translateY(-2px);
        }


        .tier-recommendation {

            margin-top: 10px;

            display: flex;
            align-items: center;
            gap: 10px;

            padding: 11px 14px;

            border-radius: 11px;

            background:
                linear-gradient(
                    135deg,
                    rgba(168, 85, 247, 0.10),
                    rgba(124, 58, 237, 0.04)
                );

            border: 1px solid rgba(168, 85, 247, 0.18);

            color: #aaaab6;

            font-size: 11px;

            box-shadow:
                0 8px 25px rgba(0, 0, 0, 0.12);

            animation: tierRecommendationIn 0.3s ease;
        }


        .tier-recommendation i {

            color: #a855f7;

            font-size: 13px;

            filter:
                drop-shadow(
                    0 0 6px rgba(168, 85, 247, 0.45)
                );
        }


        .tier-recommendation strong {

            margin-left: 3px;

            color: #d8b4fe;

            font-weight: 600;
        }


        
        @keyframes tierRecommendationIn {
            from {
                opacity: 0;
                transform: translateY(-4px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }






        /* =========================================
           RESPONSIVE
        ========================================= */

        @media (max-width: 900px) {

            .admin-content {

                padding: 25px;
            }

        }


        @media (max-width: 700px) {

            .admin-content {

                padding: 20px;
            }


            .product-page-header {

                flex-direction: column;

                align-items: flex-start;
            }


            .product-form-card {

                padding: 20px;
            }


            .product-form-grid {

                grid-template-columns: 1fr;
            }


            .product-field.full {

                grid-column: auto;
            }


            .product-submit-area {

                justify-content: stretch;
            }


            .save-product-btn {

                width: 100%;

                justify-content: center;
            }


            .modal-actions {

                flex-direction: column;
            }

        }


        @media (max-width: 450px) {

            .admin-content {

                padding: 15px;
            }


            .product-form-card {

                padding: 16px;
            }


            .product-page-header h2 {

                font-size: 20px;
            }

        }

        
/* =========================================
   CLASSIFICATION RECOMMENDATION CARD
========================================= */

            .tier-recommendation[hidden] {
                display: none !important;
            }

            .tier-recommendation {
                display: flex;
                align-items: center;
                gap: 16px;

                margin-top: 24px;
                padding: 20px;

                border-radius: 16px;

                background:
                    linear-gradient(
                        135deg,
                        rgba(168, 85, 247, 0.12),
                        rgba(124, 58, 237, 0.04)
                    );

                border: 1px solid rgba(168, 85, 247, 0.22);

                box-shadow:
                    0 12px 35px rgba(0, 0, 0, 0.18),
                    0 0 25px rgba(168, 85, 247, 0.04);

                animation: tierRecommendationIn 0.3s ease;
            }

            .tier-recommendation-icon {
                width: 48px;
                height: 48px;

                flex-shrink: 0;

                display: flex;
                align-items: center;
                justify-content: center;

                border-radius: 14px;

                background: rgba(168, 85, 247, 0.13);

                border: 1px solid rgba(168, 85, 247, 0.18);

                color: #c084fc;

                font-size: 19px;
            }

            .tier-recommendation-content {
                min-width: 0;

                display: flex;
                flex-direction: column;
                gap: 6px;
            }

            .tier-recommendation-label {
                font-size: 9px;
                font-weight: 600;

                letter-spacing: 1.5px;

                color: #a855f7;
            }

            #recommendedTierTitle {
                margin: 0;

                color: #e9d5ff;

                font-size: 16px;
                font-weight: 600;
            }

            #recommendedTierMessage {
                margin: 0;

                color: #a1a1aa;

                font-size: 11px;
                line-height: 1.7;
            }

            /* =========================================
            MOBILE
            ========================================= */

            @media (max-width: 600px) {
                .tier-recommendation {
                    align-items: flex-start;
                    gap: 12px;
                    padding: 16px;
                }

                .tier-recommendation-icon {
                    width: 40px;
                    height: 40px;
                    font-size: 16px;
                }

                #recommendedTierTitle {
                    font-size: 14px;
                }

                #recommendedTierMessage {
                    font-size: 10px;
                }
            }


    </style>

</head>


<body>


<?php include "includes/sidebar.php"; ?>


<main class="admin-main">


    <?php include "includes/topbar.php"; ?>


    <section class="admin-content">


        <!-- =====================================
             PAGE HEADER
        ====================================== -->

        <div class="product-page-header">

            <!-- <div>

                <h2>Add New Product</h2>

                <p>
                    Add a product to any category in the Ultimate marketplace.
                </p>

            </div> -->


            <a href="products.php"
               class="back-products">

                <i class="fa-solid fa-arrow-left"></i>

                Back to Products

            </a>

        </div>


        <!-- =====================================
             ERROR MESSAGE
        ====================================== -->

        <?php if (!empty($error)): ?>

            <div class="error-message">

                <i class="fa-solid fa-circle-exclamation"></i>

                <?= htmlspecialchars($error); ?>

            </div>

        <?php endif; ?>


        <!-- =====================================
             PRODUCT FORM
        ====================================== -->

        <div class="product-form-card">


            <form method="POST"
                  enctype="multipart/form-data">


                <div class="product-form-grid">


                    <!-- PRODUCT NAME -->

                    <div class="product-field full">

                        <label>

                            Product Name

                            <span class="required-star">*</span>

                        </label>

                        <input
                            type="text"
                            name="product_name"
                            placeholder="Enter product name"
                            required
                        >

                    </div>


                    <!-- CATEGORY -->

                    <div class="product-field">

                        <label>

                            Category

                            <span class="required-star">*</span>

                        </label>

                        <select
                            name="category_id"
                            required
                        >

                            <option value="">
                                Select Category
                            </option>


                            <?php if ($categoryResult): ?>

                                <?php while ($category = mysqli_fetch_assoc($categoryResult)): ?>

                                    <option
                                        value="<?= $category["id"]; ?>"
                                    >

                                        <?= htmlspecialchars($category["title"]); ?>

                                    </option>

                                <?php endwhile; ?>

                            <?php endif; ?>

                        </select>

                    </div>

                    <div class="product-field">

                        <label>

                            Product Subcategory

                            <span class="required-star">*</span>

                        </label>

                        <select
                            name="subcategory_id"
                            required
                            disabled
                        >

                            <option value="">
                                Select a main category first
                            </option>

                            <?php foreach($subcategories as $subcategory): ?>

                                <option
                                    value="<?= (int) $subcategory["id"]; ?>"
                                    data-category-id="<?= (int) $subcategory["category_id"]; ?>"
                                    hidden
                                    disabled
                                >
                                    <?= htmlspecialchars($subcategory["name"]); ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- TIER -->

                    <div class="product-field">

                        <label>

                            Tier

                            <span class="required-star">*</span>

                        </label>

                        <select name="tier" required>

                            <option value="">Select Tier</option>

                            <option value="Essentials" <?= ($tier ?? "") === "Essentials" ? "selected" : ""; ?>>Essentials</option>

                            <option value="Royals" <?= ($tier ?? "") === "Royals" ? "selected" : ""; ?>>Royals</option>

                        </select>

                        

                    </div>


                    <!-- BRAND -->

                    <div class="product-field">

                        <label>

                            Brand

                        </label>

                        <input
                            type="text"
                            name="brand"
                            placeholder="e.g. Apple, Nike, Samsung"
                        >

                    </div>


                    <!-- PRICE -->

                    <div class="product-field">

                        <label>

                            Price

                            <span class="required-star">*</span>

                        </label>

                        <input
                            type="number"
                            name="price"
                            step="0.01"
                            min="0"
                            placeholder="0.00"
                            required
                        >

                    </div>


                    <!-- DISCOUNT PRICE -->

                    <div class="product-field">

                        <label>

                            Discount Price

                        </label>

                        <input
                            type="number"
                            name="discount_price"
                            step="0.01"
                            min="0"
                            placeholder="Optional"
                        >

                    </div>


                    <!-- STOCK -->

                    <div class="product-field">

                        <label>

                            Stock Quantity

                            <span class="required-star">*</span>

                        </label>

                        <input
                            type="number"
                            name="stock_quantity"
                            min="0"
                            value="0"
                            required
                        >

                    </div>


                    <!-- CONDITION -->

                    <div class="product-field">

                        <label>

                            Product Condition

                        </label>

                        <select name="product_condition">

                            <option value="New">
                                New
                            </option>

                            <option value="Used">
                                Used
                            </option>

                        </select>

                    </div>


                    <!-- STATUS -->

                    <div class="product-field">

                        <label>

                            Product Status

                        </label>

                        <select name="status">

                            <option value="Active">
                                Active
                            </option>

                            <option value="Inactive">
                                Inactive
                            </option>

                        </select>

                    </div>


                    <!-- IMAGE -->

                    <div class="product-field">

                        <label>

                            Product Image

                            <span class="required-star">*</span>

                        </label>

                        <input
                            type="file"
                            name="image"
                            accept="image/jpeg,image/png,image/webp,image/gif"
                            required
                        >

                        <span class="image-help">

                            JPG, PNG, WEBP or GIF — maximum 5MB.

                        </span>

                    </div>

                    <!-- ADDITIONAL PRODUCT IMAGES -->

                    <div class="product-field">

                        <label>
                            Additional Product Images
                            <span style="color:#777;">(Optional)</span>
                        </label>

                        <input
                            type="file"
                            name="additional_images[]"
                            accept="image/jpeg,image/png,image/webp,image/gif"
                            multiple
                        >

                        <span class="image-help">
                            JPG, PNG, WEBP or GIF — maximum 5MB each.
                        </span>

                    </div>


                    <!-- PRODUCT DEMO VIDEO -->

                    <div class="product-field">

                        <label>
                            Product Demo Video
                            <span style="color:#777;">(Optional)</span>
                        </label>

                        <input
                            type="file"
                            name="demo_video"
                            accept="video/mp4,video/webm,video/quicktime"
                        >

                        <span class="image-help">
                            MP4, WEBM or MOV — optional product demonstration video, maximum 250MB.
                        </span>

                    </div>



                    <!-- DESCRIPTION -->

                    <div class="product-field full">

                        <label>

                            Product Description

                            <span class="required-star">*</span>

                        </label>

                        <textarea
                            name="description"
                            placeholder="Describe the product..."
                            required
                        ></textarea>

                    </div>


                    <!-- SPECIFICATIONS -->

                    <div class="product-field full">

                        <label>

                            Specifications

                        </label>

                        <textarea
                            name="specifications"
                            placeholder="Example:&#10;RAM: 16GB&#10;Storage: 512GB SSD&#10;Color: Black&#10;Screen: 15.6 inches"
                        ></textarea>

                    </div>


                </div>


                                
                <!-- =================================
                    CLASSIFICATION RECOMMENDATION
                ================================== -->

                <div
                    id="tierRecommendation"
                    class="tier-recommendation"
                    hidden
                    aria-live="polite"
                >
                    <div class="tier-recommendation-icon">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                    </div>

                    <div class="tier-recommendation-content">
                        <span class="tier-recommendation-label">
                            ULTIMATE CLASSIFICATION ENGINE
                        </span>

                        <h4 id="recommendedTierTitle">
                            Checking recommendation...
                        </h4>

                        <p id="recommendedTierMessage">
                            Your recommendation will appear here.
                        </p>
                    </div>
                </div>



                <!-- =================================
                     SUBMIT
                ================================== -->

                <div class="product-submit-area">

                    <button
                        type="submit"
                        name="add_product"
                        class="save-product-btn"
                    >

                        <i class="fa-solid fa-plus"></i>

                        Add Product

                    </button>

                </div>


            </form>


        </div>


    </section>


    <?php include "includes/footer.php"; ?>


</main>


<!-- =========================================
     SUCCESS MODAL
========================================= -->

<?php if ($success): ?>

    <div class="success-overlay">

        <div class="success-modal">


            <div class="success-icon">

                <i class="fa-solid fa-check"></i>

            </div>


            <h3>
                Product Added Successfully
            </h3>


            <p>

                Your product has been saved to the Ultimate
                marketplace database.

            </p>


            <div class="modal-actions">


                <a
                    href="products.php"
                    class="modal-btn modal-primary"
                >

                    View Products

                </a>


                <a
                    href="add-product.php"
                    class="modal-btn modal-secondary"
                >

                    Add Another

                </a>


            </div>


        </div>

    </div>

<?php endif; ?>



<script>
document.addEventListener("DOMContentLoaded", function () {

    const form = document.querySelector(
        'form[method="POST"][enctype="multipart/form-data"]'
    );

    const categoryInput = form?.querySelector('[name="category_id"]');
    const subcategoryInput = form?.querySelector('[name="subcategory_id"]');
    const nameInput = form?.querySelector('[name="product_name"]');
    const priceInput = form?.querySelector('[name="price"]');

    const recommendationCard = document.getElementById(
        "tierRecommendation"
    );

    const recommendationTitle = document.getElementById(
        "recommendedTierTitle"
    );

    const recommendationMessage = document.getElementById(
        "recommendedTierMessage"
    );

    if(categoryInput && subcategoryInput){
        function updateSubcategoryOptions(resetSelection){
            const categoryId = categoryInput.value;
            let selectedOptionAvailable = false;

            Array.from(subcategoryInput.options).forEach(function(option){
                if(!option.dataset.categoryId){
                    return;
                }

                const matchesCategory = categoryId !== "" &&
                    option.dataset.categoryId === categoryId;
                option.hidden = !matchesCategory;
                option.disabled = !matchesCategory;
                if(matchesCategory && option.selected){
                    selectedOptionAvailable = true;
                }
            });

            subcategoryInput.disabled = categoryId === "";
            if(resetSelection || !selectedOptionAvailable){
                subcategoryInput.value = "";
            }
        }

        categoryInput.addEventListener("change", function(){
            updateSubcategoryOptions(true);
        });
        updateSubcategoryOptions(false);
    }

    if (
        !form ||
        !categoryInput ||
        !nameInput ||
        !priceInput ||
        !recommendationCard
    ) {
        return;
    }

    let debounceTimer;
    let requestController;

    async function updateRecommendation() {

        /*
         * Wait until all required form fields are valid.
         * The admin can still change the tier afterward.
         */
        if (!form.checkValidity()) {
            recommendationCard.hidden = true;
            return;
        }

        const categoryId = categoryInput.value;
        const productName = nameInput.value.trim();
        const price = priceInput.value;

        if (
            !categoryId ||
            !productName ||
            price === "" ||
            !Number.isFinite(Number(price)) ||
            Number(price) < 0
        ) {
            recommendationCard.hidden = true;
            return;
        }

        if (requestController) {
            requestController.abort();
        }

        requestController = new AbortController();

        const formData = new FormData();

        formData.append("category_id", categoryId);
        formData.append("product_name", productName);
        formData.append("price", price);

        recommendationCard.hidden = false;

        recommendationTitle.textContent =
            "Checking recommendation...";

        recommendationMessage.textContent =
            "Comparing your product with Ultimate's active classification rules.";

        try {

            const response = await fetch(
                "get-product-tier.php",
                {
                    method: "POST",
                    body: formData,
                    signal: requestController.signal
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.message || "Recommendation failed."
                );
            }

            if (result.recommended_tier) {

                recommendationTitle.textContent =
                    "Recommended Tier: " + result.recommended_tier;

                recommendationMessage.textContent =
                    "This is the engine's recommendation only. You remain in control and can select either tier.";

            } else {

                recommendationTitle.textContent =
                    "No Clear Recommendation Yet";

                recommendationMessage.textContent =
                    "The current classification rules do not favor either tier clearly. Please choose your tier manually.";

            }

        } catch (error) {

            if (error.name === "AbortError") {
                return;
            }

            recommendationTitle.textContent =
                "Recommendation Unavailable";

            recommendationMessage.textContent =
                "The recommendation could not be calculated. You can still choose your tier manually.";

        }
    }

    function scheduleRecommendation() {

        clearTimeout(debounceTimer);

        debounceTimer = setTimeout(
            updateRecommendation,
            350
        );
    }

    /*
     * Recheck when the admin changes or completes fields.
     */
    form.addEventListener("input", scheduleRecommendation);

    form.addEventListener("change", scheduleRecommendation);

});
</script>



</body>

</html>
