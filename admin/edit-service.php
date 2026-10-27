
<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once "../config.php";

$currentPage = "services";

$pageTitle = "Edit Service";
$pageDescription = "Update service information";


// GET SERVICE ID
if(!isset($_GET["id"]) || !is_numeric($_GET["id"])){
    header("Location: services.php");
    exit();
}

$serviceId = (int) $_GET["id"];


// FETCH SERVICE
$serviceQuery = "
    SELECT *
    FROM services
    WHERE id = ?
";

$stmt = mysqli_prepare($conn, $serviceQuery);

if(!$stmt){
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "i", $serviceId);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$service = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);


if(!$service){
    header("Location: services.php");
    exit();
}

$serviceImagesQuery = "
    SELECT id, image_path, sort_order
    FROM service_images
    WHERE service_id = ?
    ORDER BY sort_order ASC, id ASC
";
$serviceImagesStmt = mysqli_prepare($conn, $serviceImagesQuery);

if(!$serviceImagesStmt){
    die("Failed to prepare service image query: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($serviceImagesStmt, "i", $serviceId);
if(!mysqli_stmt_execute($serviceImagesStmt)){
    die("Failed to load service images: " . mysqli_stmt_error($serviceImagesStmt));
}
$serviceImagesResult = mysqli_stmt_get_result($serviceImagesStmt);
$serviceImages = mysqli_fetch_all($serviceImagesResult, MYSQLI_ASSOC);
mysqli_stmt_close($serviceImagesStmt);


// FETCH CATEGORIES
$categoryQuery = "
    SELECT id, title
    FROM categories
    ORDER BY title ASC
";

$categoryResult = mysqli_query($conn, $categoryQuery);

if(!$categoryResult){
    die("Failed to load categories: " . mysqli_error($conn));
}
$categories = mysqli_fetch_all($categoryResult, MYSQLI_ASSOC);

$subcategoryResult = mysqli_query(
    $conn,
    "SELECT id, category_id, name FROM service_subcategories ORDER BY name ASC"
);
if(!$subcategoryResult){
    die("Failed to load service subcategories: " . mysqli_error($conn));
}
$subcategories = mysqli_fetch_all($subcategoryResult, MYSQLI_ASSOC);


// FETCH SERVICE TYPE ENUM VALUES
$serviceTypeQuery = "
    SHOW COLUMNS FROM services LIKE 'service_type'
";

$serviceTypeResult = mysqli_query($conn, $serviceTypeQuery);

$serviceTypeColumn = mysqli_fetch_assoc($serviceTypeResult);

$serviceTypes = [];

if($serviceTypeColumn){

    preg_match_all(
        "/'([^']*)'/",
        $serviceTypeColumn["Type"],
        $matches
    );

    $serviceTypes = $matches[1];
}

$errors = [];
$success = false;
$serviceGalleryError = "";
$applyServiceGalleryChanges = static function(
    $serviceId,
    $removeIds,
    $newImages,
    $existingImages,
    &$removedImages,
    &$errorMessage
) use ($conn){
    $imagesById = [];
    foreach($existingImages as $image){
        $imagesById[(int) $image["id"]] = $image;
    }

    if(!empty($removeIds)){
        $deleteQuery = "
            DELETE FROM service_images
            WHERE id = ? AND service_id = ?
        ";
        $deleteStmt = mysqli_prepare($conn, $deleteQuery);

        if(!$deleteStmt){
            $errorMessage = mysqli_error($conn);
            return false;
        }

        foreach($removeIds as $imageId){
            if(!isset($imagesById[$imageId])){
                continue;
            }

            mysqli_stmt_bind_param($deleteStmt, "ii", $imageId, $serviceId);
            if(!mysqli_stmt_execute($deleteStmt)){
                $errorMessage = mysqli_stmt_error($deleteStmt);
                mysqli_stmt_close($deleteStmt);
                return false;
            }

            $removedImages[] = $imagesById[$imageId];
        }

        mysqli_stmt_close($deleteStmt);
    }

    if(!empty($newImages)){
        $sortOrder = 0;
        foreach($existingImages as $image){
            $sortOrder = max($sortOrder, (int) $image["sort_order"] + 1);
        }

        $insertQuery = "
            INSERT INTO service_images (service_id, image_path, sort_order)
            VALUES (?, ?, ?)
        ";
        $insertStmt = mysqli_prepare($conn, $insertQuery);

        if(!$insertStmt){
            $errorMessage = mysqli_error($conn);
            return false;
        }

        foreach($newImages as $image){
            mysqli_stmt_bind_param(
                $insertStmt,
                "isi",
                $serviceId,
                $image["path"],
                $sortOrder
            );

            if(!mysqli_stmt_execute($insertStmt)){
                $errorMessage = mysqli_stmt_error($insertStmt);
                mysqli_stmt_close($insertStmt);
                return false;
            }

            $sortOrder++;
        }

        mysqli_stmt_close($insertStmt);
    }

    return true;
};

// FORM PROCESSING
if(isset($_POST["update_service"])){

    $categoryInput = filter_var(
        is_scalar($_POST["category_id"] ?? null) ? $_POST["category_id"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    $categoryId = $categoryInput === false ? 0 : (int) $categoryInput;
    $subcategoryInput = filter_var(
        is_scalar($_POST["subcategory_id"] ?? null) ? $_POST["subcategory_id"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    $subcategoryId = $subcategoryInput === false ? 0 : (int) $subcategoryInput;
    $tier = $_POST["tier"] ?? "";
    $serviceName = trim($_POST["service_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $price = $_POST["price"] ?? "";
    $discountPrice = $_POST["discount_price"] ?? "";
    $duration = trim($_POST["duration"] ?? "");
    $serviceType = $_POST["service_type"] ?? "";
    $status = $_POST["status"] ?? "";

    // VALIDATION

    $subcategoryExists = false;
    if($categoryId > 0 && $subcategoryId > 0){
        $subcategoryStmt = mysqli_prepare(
            $conn,
            "SELECT id FROM service_subcategories WHERE id = ? AND category_id = ?"
        );

        if(!$subcategoryStmt){
            $errors[] = "Unable to validate the service subcategory: " . mysqli_error($conn);
        }else{
            mysqli_stmt_bind_param($subcategoryStmt, "ii", $subcategoryId, $categoryId);
            if(!mysqli_stmt_execute($subcategoryStmt)){
                $errors[] = "Unable to validate the service subcategory: " .
                    mysqli_stmt_error($subcategoryStmt);
            }else{
                $subcategoryExists = mysqli_stmt_get_result($subcategoryStmt)->num_rows === 1;
            }
            mysqli_stmt_close($subcategoryStmt);
        }
    }

    if($categoryId <= 0){
        $errors[] = "Please select a valid category.";
    }

    if(!$subcategoryExists){
        $errors[] = "Please select a valid service subcategory for the selected category.";
    }

    if(!in_array($tier, ["Essentials", "Royals"], true)){
        $errors[] = "Please select a valid service tier.";
    }

    if($serviceName === ""){
        $errors[] = "Service name is required.";
    }

    if($description === ""){
        $errors[] = "Service description is required.";
    }

    if($price === "" || !is_numeric($price) || $price < 0){
        $errors[] = "Please enter a valid price.";
    }

    if($discountPrice !== ""){

        if(!is_numeric($discountPrice) || $discountPrice < 0){
            $errors[] = "Please enter a valid discount price.";

        }elseif($discountPrice >= $price){
            $errors[] = "Discount price must be lower than the original price.";
        }
    }

    if(!in_array($serviceType, $serviceTypes)){
        $errors[] = "Please select a valid service type.";
    }

    if(!in_array($status, ["Active", "Inactive"])){
        $errors[] = "Please select a valid status.";
    }


    // IMAGE HANDLING

    $newImageUploaded = false;
    $newImagePath = $service["image"];
    $newDemoVideo = $service["demo_video"] ?? null;
    $newDemoVideoUploaded = false;
    $newAdditionalImages = [];
    $removedAdditionalImages = [];
    $postedRemoveImageIds = $_POST["remove_gallery_images"] ?? [];
    if(!is_array($postedRemoveImageIds)){
        $postedRemoveImageIds = [];
    }
    $removeImageIds = array_values(array_unique(array_filter(
        array_map("intval", $postedRemoveImageIds),
        static function($imageId){
            return $imageId > 0;
        }
    )));
    $cleanupNewAdditionalImages = static function() use (&$newAdditionalImages){
        foreach($newAdditionalImages as $additionalImage){
            if(file_exists($additionalImage["full_path"])){
                unlink($additionalImage["full_path"]);
            }
        }
        $newAdditionalImages = [];
    };


    if(isset($_FILES["image"]) && $_FILES["image"]["error"] !== UPLOAD_ERR_NO_FILE){

        if($_FILES["image"]["error"] !== UPLOAD_ERR_OK){

            $errors[] = "There was a problem uploading the image.";

        }else{

            $imageTmp = $_FILES["image"]["tmp_name"];
            $imageName = $_FILES["image"]["name"];
            $imageSize = $_FILES["image"]["size"];


            // Check image
            $imageInfo = getimagesize($imageTmp);

            if($imageInfo === false){

                $errors[] = "Uploaded file must be a valid image.";

            }else{

                $allowedTypes = [
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp",
                    "image/gif" => "gif"
                ];

                $mimeType = $imageInfo["mime"];


                if(!isset($allowedTypes[$mimeType])){

                    $errors[] = "Only JPG, PNG, WEBP and GIF images are allowed.";

                }elseif($imageSize > 5 * 1024 * 1024){

                    $errors[] = "Image size must not exceed 5MB.";

                }else{

                    $uploadDirectory = __DIR__ . "/uploads/services/";

                    if(!is_dir($uploadDirectory)){
                        mkdir($uploadDirectory, 0777, true);
                    }


                    $extension = $allowedTypes[$mimeType];

                    $newFileName =
                        "service_" .
                        time() .
                        "_" .
                        uniqid() .
                        "." .
                        $extension;


                    $newFullPath = $uploadDirectory . $newFileName;

                    $newImagePath = "uploads/services/" . $newFileName;


                    if(!move_uploaded_file($imageTmp, $newFullPath)){

                        $errors[] = "Failed to save the uploaded image.";

                    }else{

                        $newImageUploaded = true;
                    }
                }
            }
        }
    }

    // ADDITIONAL SERVICE IMAGES

    if(
        empty($errors) &&
        isset($_FILES["additional_images"]) &&
        is_array($_FILES["additional_images"]["name"])
    ){
        $additionalImageDirectory = __DIR__ . "/uploads/services/additional/";
        $additionalImageRelativeDirectory = "uploads/services/additional/";
        $allowedAdditionalTypes = [
            "image/jpeg" => "jpg",
            "image/png" => "png",
            "image/webp" => "webp",
            "image/gif" => "gif"
        ];

        if(
            !is_dir($additionalImageDirectory) &&
            !mkdir($additionalImageDirectory, 0755, true)
        ){
            $errors[] = "Failed to create the additional service image directory.";
        }else{
            foreach($_FILES["additional_images"]["name"] as $index => $fileName){
                $uploadError = $_FILES["additional_images"]["error"][$index];

                if($uploadError === UPLOAD_ERR_NO_FILE){
                    continue;
                }

                if($uploadError !== UPLOAD_ERR_OK){
                    $errors[] = "An additional service image failed to upload (upload error " .
                        $uploadError .
                        ").";
                    break;
                }

                $temporaryPath = $_FILES["additional_images"]["tmp_name"][$index];
                $fileSize = (int) $_FILES["additional_images"]["size"][$index];
                $imageInfo = getimagesize($temporaryPath);

                if($fileSize > 5 * 1024 * 1024){
                    $errors[] = "Each additional service image must not exceed 5MB.";
                    break;
                }

                if($imageInfo === false || !isset($allowedAdditionalTypes[$imageInfo["mime"]])){
                    $errors[] = "Additional images must be valid JPG, PNG, WEBP or GIF files.";
                    break;
                }

                $imageName = "service_gallery_" .
                    bin2hex(random_bytes(16)) .
                    "." .
                    $allowedAdditionalTypes[$imageInfo["mime"]];
                $imageFullPath = $additionalImageDirectory . $imageName;

                if(!move_uploaded_file($temporaryPath, $imageFullPath)){
                    $errors[] = "Failed to save an additional service image.";
                    break;
                }

                $newAdditionalImages[] = [
                    "path" => $additionalImageRelativeDirectory . $imageName,
                    "full_path" => $imageFullPath
                ];
            }
        }
    }


    // SERVICE DEMO VIDEO

    if(isset($_POST["remove_demo_video"])){
        $newDemoVideo = null;
    }

    if(isset($_FILES["demo_video"]) && $_FILES["demo_video"]["error"] !== UPLOAD_ERR_NO_FILE){
        if($_FILES["demo_video"]["error"] !== UPLOAD_ERR_OK){
            $errors[] = "The demo video upload failed. Please try again.";
        }elseif($_FILES["demo_video"]["size"] > 50 * 1024 * 1024){
            $errors[] = "The demo video must not exceed 50MB.";
        }else{
            $videoMimeTypes = [
                "video/mp4" => "mp4",
                "video/webm" => "webm",
                "video/quicktime" => "mov"
            ];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $videoMime = $finfo->file($_FILES["demo_video"]["tmp_name"]);

            if(!isset($videoMimeTypes[$videoMime])){
                $errors[] = "Only MP4, WEBM and MOV videos are allowed.";
            }else{
                $videoDirectory = __DIR__ . "/uploads/services/videos/";

                if(!is_dir($videoDirectory) && !mkdir($videoDirectory, 0755, true)){
                    $errors[] = "Failed to create the demo video upload directory.";
                }else{
                    $videoName = "demo_" . bin2hex(random_bytes(16)) . "." . $videoMimeTypes[$videoMime];
                    $videoFullPath = $videoDirectory . $videoName;
                    $newDemoVideo = "uploads/services/videos/" . $videoName;

                    if(move_uploaded_file($_FILES["demo_video"]["tmp_name"], $videoFullPath)){
                        $newDemoVideoUploaded = true;
                    }else{
                        $newDemoVideo = $service["demo_video"] ?? null;
                        $errors[] = "Failed to save the demo video.";
                    }
                }
            }
        }
    }

    if(!empty($errors)){
        if($newImageUploaded){
            $failedImagePath = __DIR__ . "/" . $newImagePath;
            if(file_exists($failedImagePath)){
                unlink($failedImagePath);
            }
        }
        if($newDemoVideoUploaded){
            $failedVideoPath = __DIR__ . "/" . $newDemoVideo;
            if(file_exists($failedVideoPath)){
                unlink($failedVideoPath);
            }
            $newDemoVideo = $service["demo_video"] ?? null;
            $newDemoVideoUploaded = false;
        }
        $cleanupNewAdditionalImages();
    }


    // UPDATE DATABASE

    if(empty($errors)){

        if($discountPrice === ""){

            $updateQuery = "
                UPDATE services
                SET
                    category_id = ?,
                    subcategory_id = ?,
                    tier = ?,
                    service_name = ?,
                    description = ?,
                    price = ?,
                    discount_price = NULL,
                    duration = ?,
                    service_type = ?,
                    image = ?,
                    demo_video = ?,
                    status = ?
                WHERE id = ?
            ";

            $stmt = mysqli_prepare($conn, $updateQuery);

            if(!$stmt){
                if($newImageUploaded){
                    $failedImagePath = __DIR__ . "/" . $newImagePath;
                    if(file_exists($failedImagePath)){
                        unlink($failedImagePath);
                    }
                }
                if($newDemoVideoUploaded){
                    $failedVideoPath = __DIR__ . "/" . $newDemoVideo;
                    if(file_exists($failedVideoPath)){
                        unlink($failedVideoPath);
                    }
                }
                $cleanupNewAdditionalImages();
                die("Database error: " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $stmt,
                "iisssdsssssi",
                $categoryId,
                $subcategoryId,
                $tier,
                $serviceName,
                $description,
                $price,
                $duration,
                $serviceType,
                $newImagePath,
                $newDemoVideo,
                $status,
                $serviceId
            );

        }else{

            $updateQuery = "
                UPDATE services
                SET
                    category_id = ?,
                    subcategory_id = ?,
                    tier = ?,
                    service_name = ?,
                    description = ?,
                    price = ?,
                    discount_price = ?,
                    duration = ?,
                    service_type = ?,
                    image = ?,
                    demo_video = ?,
                    status = ?
                WHERE id = ?
            ";

            $stmt = mysqli_prepare($conn, $updateQuery);

            if(!$stmt){
                if($newImageUploaded){
                    $failedImagePath = __DIR__ . "/" . $newImagePath;
                    if(file_exists($failedImagePath)){
                        unlink($failedImagePath);
                    }
                }
                if($newDemoVideoUploaded){
                    $failedVideoPath = __DIR__ . "/" . $newDemoVideo;
                    if(file_exists($failedVideoPath)){
                        unlink($failedVideoPath);
                    }
                }
                $cleanupNewAdditionalImages();
                die("Database error: " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $stmt,
                "iisssddsssssi",
                $categoryId,
                $subcategoryId,
                $tier,
                $serviceName,
                $description,
                $price,
                $discountPrice,
                $duration,
                $serviceType,
                $newImagePath,
                $newDemoVideo,
                $status,
                $serviceId
            );
        }


        if(!mysqli_begin_transaction($conn)){
            $errors[] = "Failed to start service update transaction: " . mysqli_error($conn);
            mysqli_stmt_close($stmt);
            if($newImageUploaded){
                $failedImagePath = __DIR__ . "/" . $newImagePath;
                if(file_exists($failedImagePath)){
                    unlink($failedImagePath);
                }
            }
            if($newDemoVideoUploaded){
                $failedVideoPath = __DIR__ . "/" . $newDemoVideo;
                if(file_exists($failedVideoPath)){
                    unlink($failedVideoPath);
                }
            }
            $cleanupNewAdditionalImages();
        }elseif(!mysqli_stmt_execute($stmt)){
            $errors[] = "Failed to update service: " . mysqli_stmt_error($stmt);
            mysqli_rollback($conn);
            mysqli_stmt_close($stmt);
            if($newImageUploaded){
                $failedImagePath = __DIR__ . "/" . $newImagePath;
                if(file_exists($failedImagePath)){
                    unlink($failedImagePath);
                }
            }
            if($newDemoVideoUploaded){
                $failedVideoPath = __DIR__ . "/" . $newDemoVideo;
                if(file_exists($failedVideoPath)){
                    unlink($failedVideoPath);
                }
            }
            $cleanupNewAdditionalImages();
        }else{
            mysqli_stmt_close($stmt);
            $gallerySucceeded = $applyServiceGalleryChanges(
                $serviceId,
                $removeImageIds,
                $newAdditionalImages,
                $serviceImages,
                $removedAdditionalImages,
                $serviceGalleryError
            );

            if($gallerySucceeded && mysqli_commit($conn)){
                if($newImageUploaded && !empty($service["image"])){
                    $oldImagePath = __DIR__ . "/" . $service["image"];
                    if(file_exists($oldImagePath)){
                        unlink($oldImagePath);
                    }
                }

                if(
                    $newDemoVideo !== ($service["demo_video"] ?? null) &&
                    !empty($service["demo_video"])
                ){
                    $oldVideoPath = __DIR__ . "/" . $service["demo_video"];
                    if(file_exists($oldVideoPath)){
                        unlink($oldVideoPath);
                    }
                }

                foreach($removedAdditionalImages as $removedImage){
                    $removedPath = __DIR__ . "/" . $removedImage["image_path"];
                    if(file_exists($removedPath)){
                        unlink($removedPath);
                    }
                }

                $service["image"] = $newImagePath;
                $service["demo_video"] = $newDemoVideo;
                $success = true;

                $serviceImagesStmt = mysqli_prepare($conn, $serviceImagesQuery);
                if(!$serviceImagesStmt){
                    die("Failed to reload service images: " . mysqli_error($conn));
                }
                mysqli_stmt_bind_param($serviceImagesStmt, "i", $serviceId);
                if(!mysqli_stmt_execute($serviceImagesStmt)){
                    die("Failed to reload service images: " . mysqli_stmt_error($serviceImagesStmt));
                }
                $serviceImagesResult = mysqli_stmt_get_result($serviceImagesStmt);
                $serviceImages = mysqli_fetch_all($serviceImagesResult, MYSQLI_ASSOC);
                mysqli_stmt_close($serviceImagesStmt);
            }else{
                if($gallerySucceeded){
                    $serviceGalleryError = mysqli_error($conn);
                }
                mysqli_rollback($conn);
                $errors[] = "Failed to save service images: " . $serviceGalleryError;

                $cleanupNewAdditionalImages();

                if($newImageUploaded){
                    $failedImagePath = __DIR__ . "/" . $newImagePath;
                    if(file_exists($failedImagePath)){
                        unlink($failedImagePath);
                    }
                }

                if($newDemoVideoUploaded){
                    $failedVideoPath = __DIR__ . "/" . $newDemoVideo;
                    if(file_exists($failedVideoPath)){
                        unlink($failedVideoPath);
                    }
                }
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

    <title><?= htmlspecialchars($pageTitle); ?></title>

    <link rel="preconnect"
          href="https://fonts.googleapis.com">

    <link rel="preconnect"
          href="https://fonts.gstatic.com"
          crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <link rel="stylesheet"
          href="assets/css/admin.css">


<style>

.edit-service-wrapper{
    max-width:1000px;
    margin:0 auto;
}

.edit-service-card{
    background:rgba(255,255,255,0.04);
    border:1px solid rgba(255,255,255,0.08);
    backdrop-filter:blur(18px);
    -webkit-backdrop-filter:blur(18px);
    border-radius:22px;
    padding:30px;
    box-shadow:0 20px 50px rgba(0,0,0,0.25);
}

.form-grid{
    display:grid;
    grid-template-columns:repeat(2, 1fr);
    gap:22px;
}

.form-group{
    display:flex;
    flex-direction:column;
}

.form-group.full{
    grid-column:1 / -1;
}

.form-group label{
    margin-bottom:8px;
    font-size:14px;
    font-weight:500;
    color:#ddd;
}

.form-group input,
.form-group select,
.form-group textarea{
    width:100%;
    padding:14px 16px;
    border-radius:12px;
    border:1px solid rgba(255,255,255,0.1);
    background:rgba(255,255,255,0.05);
    color:#fff;
    outline:none;
    font-family:Poppins,sans-serif;
    transition:0.3s;
    box-sizing:border-box;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus{
    border-color:#8b5cf6;
    box-shadow:0 0 0 3px rgba(139,92,246,0.12);
}

.form-group select option{
    background:#171717;
    color:#fff;
}

.form-group textarea{
    min-height:140px;
    resize:vertical;
}

.current-image{
    margin-top:10px;
}

.current-image img{
    width:150px;
    height:110px;
    object-fit:cover;
    border-radius:14px;
    border:1px solid rgba(255,255,255,0.1);
}

.image-note{
    margin-top:8px;
    font-size:12px;
    color:#999;
}

.form-actions{
    display:flex;
    justify-content:flex-end;
    gap:12px;
    margin-top:28px;
    padding-top:25px;
    border-top:1px solid rgba(255,255,255,0.08);
}

.btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    padding:13px 22px;
    border-radius:12px;
    text-decoration:none;
    border:none;
    cursor:pointer;
    font-family:Poppins,sans-serif;
    font-size:14px;
    font-weight:600;
    transition:0.3s;
}

.btn-cancel{
    background:rgba(255,255,255,0.06);
    color:#ddd;
    border:1px solid rgba(255,255,255,0.08);
}

.btn-cancel:hover{
    background:rgba(255,255,255,0.1);
}

.btn-save{
    background:linear-gradient(135deg,#7c3aed,#a855f7);
    color:#fff;
    box-shadow:0 10px 25px rgba(124,58,237,0.25);
}

.btn-save:hover{
    transform:translateY(-2px);
    box-shadow:0 15px 30px rgba(124,58,237,0.35);
}

.error-box{
    background:rgba(239,68,68,0.1);
    border:1px solid rgba(239,68,68,0.3);
    color:#fca5a5;
    padding:15px 18px;
    border-radius:12px;
    margin-bottom:22px;
}

.error-box ul{
    margin:0;
    padding-left:20px;
}

.success-modal{
    position:fixed;
    inset:0;
    background:rgba(0,0,0,0.75);
    backdrop-filter:blur(8px);
    display:flex;
    align-items:center;
    justify-content:center;
    z-index:9999;
}

.success-modal-box{
    width:min(420px,90%);
    background:#171717;
    border:1px solid rgba(168,85,247,0.3);
    border-radius:22px;
    padding:35px;
    text-align:center;
    box-shadow:0 30px 80px rgba(0,0,0,0.5);
}

.success-icon{
    width:65px;
    height:65px;
    margin:0 auto 18px;
    border-radius:50%;
    display:flex;
    align-items:center;
    justify-content:center;
    background:rgba(168,85,247,0.12);
    color:#c084fc;
    font-size:28px;
}

.success-modal-box h3{
    margin-bottom:10px;
}

.success-modal-box p{
    color:#aaa;
    font-size:14px;
    margin-bottom:25px;
}

.modal-actions{
    display:flex;
    gap:10px;
    justify-content:center;
    flex-wrap:wrap;
}

@media(max-width:768px){

    .edit-service-card{
        padding:20px;
    }

    .form-grid{
        grid-template-columns:1fr;
    }

    .form-group.full{
        grid-column:auto;
    }

    .form-actions{
        flex-direction:column;
    }

    .form-actions .btn{
        width:100%;
    }

}

</style>

</head>


<body>


<?php include "includes/sidebar.php"; ?>


<main class="admin-main">

    <?php include "includes/topbar.php"; ?>


    <section class="admin-content">

        <div class="edit-service-wrapper">


            <!-- <div class="admin-page-header">

                <div>

                    <h1>
                        Edit Service
                    </h1>

                    <p>
                        Update the information for this service.
                    </p>

                </div> -->

            </div>


            <?php if(!empty($errors)): ?>

                <div class="error-box">

                    <ul>

                        <?php foreach($errors as $error): ?>

                            <li>
                                <?= htmlspecialchars($error); ?>
                            </li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>


            <div class="edit-service-card">

                <form method="POST"
                      enctype="multipart/form-data">


                    <div class="form-grid">


                        <!-- CATEGORY -->

                        <div class="form-group">

                            <label>
                                Category
                            </label>

                            <select name="category_id" id="category_id" required>

                                <option value="">
                                    Select Category
                                </option>

                                <?php foreach($categories as $category): ?>

                                    <option
                                        value="<?= $category['id']; ?>"
                                        <?= (($categoryId ?? $service['category_id']) == $category['id']) ? 'selected' : ''; ?>
                                    >

                                        <?= htmlspecialchars($category['title']); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Service Subcategory <span>*</span></label>

                            <select
                                name="subcategory_id"
                                id="subcategory_id"
                                required
                                disabled
                            >
                                <option value="">Select a main category first</option>
                                <?php foreach($subcategories as $subcategory): ?>
                                    <option
                                        value="<?= (int) $subcategory["id"]; ?>"
                                        data-category-id="<?= (int) $subcategory["category_id"]; ?>"
                                        <?= (int) ($subcategoryId ?? ($service["subcategory_id"] ?? 0)) === (int) $subcategory["id"] ? "selected" : ""; ?>
                                        hidden
                                        disabled
                                    ><?= htmlspecialchars($subcategory["name"]); ?></option>
                                <?php endforeach; ?>
                            </select>

                        </div>


                        <!-- TIER -->

                        <div class="form-group">

                            <label>Tier</label>

                            <select name="tier" required>

                                <option value="">Select Tier</option>

                                <option value="Essentials" <?= (($tier ?? $service['tier']) === 'Essentials') ? 'selected' : ''; ?>>Essentials</option>

                                <option value="Royals" <?= (($tier ?? $service['tier']) === 'Royals') ? 'selected' : ''; ?>>Royals</option>

                            </select>

                        </div>


                        <!-- SERVICE NAME -->

                        <div class="form-group">

                            <label>
                                Service Name
                            </label>

                            <input
                                type="text"
                                name="service_name"
                                value="<?= htmlspecialchars($service['service_name']); ?>"
                                required
                            >

                        </div>


                        <!-- PRICE -->

                        <div class="form-group">

                            <label>
                                Price
                            </label>

                            <input
                                type="number"
                                name="price"
                                step="0.01"
                                min="0"
                                value="<?= htmlspecialchars($service['price']); ?>"
                                required
                            >

                        </div>


                        <!-- DISCOUNT PRICE -->

                        <div class="form-group">

                            <label>
                                Discount Price
                                <small>(Optional)</small>
                            </label>

                            <input
                                type="number"
                                name="discount_price"
                                step="0.01"
                                min="0"
                                value="<?= htmlspecialchars($service['discount_price'] ?? ''); ?>"
                            >

                        </div>


                        <!-- DURATION -->

                        <div class="form-group">

                            <label>
                                Duration
                                <small>(Optional)</small>
                            </label>

                            <input
                                type="text"
                                name="duration"
                                value="<?= htmlspecialchars($service['duration'] ?? ''); ?>"
                                placeholder="e.g. 2 hours"
                            >

                        </div>


                        <!-- SERVICE TYPE -->

                        <div class="form-group">

                            <label>
                                Service Type
                            </label>

                            <select name="service_type" required>

                                <option value="">
                                    Select Service Type
                                </option>

                                <?php foreach($serviceTypes as $type): ?>

                                    <option
                                        value="<?= htmlspecialchars($type); ?>"
                                        <?= ($service['service_type'] === $type) ? 'selected' : ''; ?>
                                    >

                                        <?= htmlspecialchars($type); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- STATUS -->

                        <div class="form-group">

                            <label>
                                Status
                            </label>

                            <select name="status" required>

                                <option
                                    value="Active"
                                    <?= ($service['status'] === 'Active') ? 'selected' : ''; ?>
                                >
                                    Active
                                </option>

                                <option
                                    value="Inactive"
                                    <?= ($service['status'] === 'Inactive') ? 'selected' : ''; ?>
                                >
                                    Inactive
                                </option>

                            </select>

                        </div>


                        <!-- SERVICE DEMO VIDEO -->

                        <div class="form-group full">

                            <label>
                                Service Demo Video
                            </label>

                            <?php if(!empty($service["demo_video"])): ?>

                                <div class="image-note">Current service demo video</div>

                                <video
                                    controls
                                    preload="metadata"
                                    style="display:block;max-width:100%;width:420px;max-height:280px;margin:8px 0 12px;background:#000;border-radius:8px;"
                                >
                                    <source src="<?= htmlspecialchars($service["demo_video"]); ?>">
                                    Your browser does not support video playback.
                                </video>

                                <label style="display:flex;align-items:center;gap:8px;margin-bottom:12px;">
                                    <input type="checkbox" name="remove_demo_video" value="1" style="width:auto;">
                                    Remove current video
                                </label>

                            <?php else: ?>

                                <div class="image-note">No demo video uploaded.</div>

                            <?php endif; ?>

                            <input
                                type="file"
                                name="demo_video"
                                accept="video/mp4,video/webm,video/quicktime"
                            >

                            <div class="image-note">
                                Upload a video to add or replace it. MP4, WEBM or MOV, maximum 50MB.
                            </div>

                        </div>


                        <!-- IMAGE -->

                        <div class="form-group">

                            <label>
                                Replace Image
                                <small>(Optional)</small>
                            </label>

                            <input
                                type="file"
                                name="image"
                                accept="image/jpeg,image/png,image/webp,image/gif"
                            >

                            <div class="image-note">
                                Leave this empty to keep the current image.
                            </div>

                        </div>


                        <!-- ADDITIONAL SERVICE IMAGES -->

                        <div class="form-group full">

                            <label>
                                Additional Service Images
                            </label>

                            <?php if(!empty($serviceImages)): ?>

                                <div class="current-image" style="display:flex;flex-wrap:wrap;gap:16px;">

                                    <?php foreach($serviceImages as $serviceImage): ?>

                                        <div style="max-width:170px;">

                                            <img
                                                src="<?= htmlspecialchars($serviceImage["image_path"]); ?>"
                                                alt="Additional service image"
                                                style="width:150px;height:110px;object-fit:cover;border-radius:10px;"
                                            >

                                            <label style="display:flex;align-items:center;gap:8px;margin-top:8px;">
                                                <input
                                                    type="checkbox"
                                                    name="remove_gallery_images[]"
                                                    value="<?= (int) $serviceImage["id"]; ?>"
                                                    style="width:auto;"
                                                >
                                                Remove this image
                                            </label>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php else: ?>

                                <div class="image-note">No additional service images uploaded.</div>

                            <?php endif; ?>

                            <input
                                type="file"
                                name="additional_images[]"
                                accept="image/jpeg,image/png,image/webp,image/gif"
                                multiple
                            >

                            <div class="image-note">
                                Select additional JPG, PNG, WEBP or GIF images to add. Maximum 5MB each.
                                Leave empty to keep existing images.
                            </div>

                        </div>


                        <!-- DESCRIPTION -->

                        <div class="form-group full">

                            <label>
                                Description
                            </label>

                            <textarea
                                name="description"
                                required
                            ><?= htmlspecialchars($service['description']); ?></textarea>

                        </div>


                        <!-- CURRENT IMAGE -->

                        <div class="form-group full">

                            <label>
                                Current Image
                            </label>

                            <div class="current-image">

                                <img
                                    src="<?= htmlspecialchars($service['image']); ?>"
                                    alt="<?= htmlspecialchars($service['service_name']); ?>"
                                >

                            </div>

                        </div>


                    </div>


                    <div class="form-actions">

                        <a
                            href="services.php"
                            class="btn btn-cancel"
                        >
                            <i class="fa-solid fa-arrow-left"></i>
                            Cancel
                        </a>


                        <button
                            type="submit"
                            name="update_service"
                            class="btn btn-save"
                        >
                            <i class="fa-solid fa-floppy-disk"></i>
                            Update Service
                        </button>

                    </div>


                </form>

            </div>


        </div>

    </section>


    <?php include "includes/footer.php"; ?>

</main>

<script>
document.addEventListener("DOMContentLoaded", function(){
    const categoryInput = document.getElementById("category_id");
    const subcategoryInput = document.getElementById("subcategory_id");

    if(!categoryInput || !subcategoryInput){
        return;
    }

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
});
</script>

<?php if(isset($success) && $success): ?>

    <div class="success-modal"
         id="successModal">

        <div class="success-modal-box">

            <div class="success-icon">

                <i class="fa-solid fa-check"></i>

            </div>

            <h3>
                Service Updated
            </h3>

            <p>
                The service has been successfully updated.
            </p>


            <div class="modal-actions">

                <a
                    href="services.php"
                    class="btn btn-save"
                >
                    View Services
                </a>

                <button
                    type="button"
                    class="btn btn-cancel"
                    onclick="closeSuccessModal()"
                >
                    Continue Editing
                </button>

            </div>

        </div>

    </div>

<?php endif; ?>


<script>

function closeSuccessModal(){

    const modal = document.getElementById("successModal");

    if(modal){
        modal.remove();
    }

}

</script>


</body>

</html>
