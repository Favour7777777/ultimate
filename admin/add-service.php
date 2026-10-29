
<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once "../config.php";

$currentPage = "services";

$pageTitle = "Add Service";
$pageDescription = "Add a new service to your Ultimate marketplace";


// ==========================================
// FETCH CATEGORIES
// ==========================================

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


// ==========================================
// FETCH SERVICE TYPE ENUM VALUES
// ==========================================

$serviceTypeQuery = "
    SHOW COLUMNS FROM services LIKE 'service_type'
";

$serviceTypeResult = mysqli_query($conn, $serviceTypeQuery);

if(!$serviceTypeResult){
    die("Failed to load service types: " . mysqli_error($conn));
}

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


// ==========================================
// FORM VARIABLES
// ==========================================

$categoryId = "";
$tier = "";
$serviceName = "";
$description = "";
$price = "";
$discountPrice = "";
$duration = "";
$serviceType = "";
$status = "Active";

$errorMessage = "";
$showSuccessModal = false;
$demoVideoPath = null;
$additionalImages = [];
$galleryInsertError = "";
$insertServiceGallery = static function($serviceId, $images) use ($conn, &$galleryInsertError){
    if(empty($images)){
        return true;
    }

    $query = "
        INSERT INTO service_images (service_id, image_path, sort_order)
        VALUES (?, ?, ?)
    ";
    $stmt = mysqli_prepare($conn, $query);

    if(!$stmt){
        $galleryInsertError = mysqli_error($conn);
        return false;
    }

    foreach($images as $sortOrder => $image){
        mysqli_stmt_bind_param(
            $stmt,
            "isi",
            $serviceId,
            $image["path"],
            $sortOrder
        );

        if(!mysqli_stmt_execute($stmt)){
            $galleryInsertError = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            return false;
        }
    }

    mysqli_stmt_close($stmt);
    return true;
};

$cleanupServiceUploads = static function($imagePath, $videoPath, $galleryImages){
    foreach(array_filter([$imagePath, $videoPath]) as $path){
        $fullPath = __DIR__ . "/" . $path;
        if(file_exists($fullPath)){
            unlink($fullPath);
        }
    }

    foreach($galleryImages as $galleryImage){
        if(file_exists($galleryImage["full_path"])){
            unlink($galleryImage["full_path"]);
        }
    }
};
$persistServiceWithGallery = static function($stmt, $images) use ($conn, $insertServiceGallery, &$galleryInsertError){
    if(!mysqli_begin_transaction($conn)){
        return "Failed to start service database transaction: " . mysqli_error($conn);
    }

    if(!mysqli_stmt_execute($stmt)){
        $error = mysqli_stmt_error($stmt);
        mysqli_rollback($conn);
        return "Failed to add service: " . $error;
    }

    $serviceId = mysqli_insert_id($conn);
    if(!$insertServiceGallery($serviceId, $images)){
        mysqli_rollback($conn);
        return "Failed to save additional service images: " . $galleryInsertError;
    }

    if(!mysqli_commit($conn)){
        $error = mysqli_error($conn);
        mysqli_rollback($conn);
        return "Failed to commit service and image records: " . $error;
    }

    return null;
};

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $requestSize = (int) ($_SERVER["CONTENT_LENGTH"] ?? 0);
    $postMaxSize = trim((string) ini_get("post_max_size"));
    $postMaxSizeBytes = (int) $postMaxSize;
    $postMaxSizeUnit = strtolower(substr($postMaxSize, -1));

    if($postMaxSizeUnit === "g"){
        $postMaxSizeBytes *= 1024 * 1024 * 1024;
    }elseif($postMaxSizeUnit === "m"){
        $postMaxSizeBytes *= 1024 * 1024;
    }elseif($postMaxSizeUnit === "k"){
        $postMaxSizeBytes *= 1024;
    }

    if(
        $requestSize > 0 &&
        $postMaxSizeBytes > 0 &&
        $requestSize > $postMaxSizeBytes &&
        empty($_POST) &&
        empty($_FILES)
    ){
        $errorMessage = "The upload exceeds PHP's post_max_size limit (" .
            $postMaxSize .
            "). Increase post_max_size to at least 60M to upload a 50MB video.";
    }
}


// ==========================================
// HANDLE FORM SUBMISSION
// ==========================================

if(isset($_POST["add_service"])){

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
    $status = $_POST["status"] ?? "Active";

    $subcategoryExists = false;
    $subcategoryValidationError = "";
    if($categoryId > 0 && $subcategoryId > 0){
        $subcategoryStmt = mysqli_prepare(
            $conn,
            "SELECT id FROM service_subcategories WHERE id = ? AND category_id = ?"
        );

        if(!$subcategoryStmt){
            $subcategoryValidationError = "Unable to validate the service subcategory: " .
                mysqli_error($conn);
        }else{
            mysqli_stmt_bind_param($subcategoryStmt, "ii", $subcategoryId, $categoryId);
            if(!mysqli_stmt_execute($subcategoryStmt)){
                $subcategoryValidationError = "Unable to validate the service subcategory: " .
                    mysqli_stmt_error($subcategoryStmt);
            }else{
                $subcategoryExists = mysqli_stmt_get_result($subcategoryStmt)->num_rows === 1;
            }
            mysqli_stmt_close($subcategoryStmt);
        }
    }

    // ======================================
    // VALIDATION
    // ======================================

    if($subcategoryValidationError !== ""){
        $errorMessage = $subcategoryValidationError;
    }elseif(
        empty($categoryId) ||
        empty($serviceName) ||
        empty($description) ||
        $price === "" ||
        empty($serviceType)
    ){

        $errorMessage = "Please fill in all required fields.";

    }elseif(!is_numeric($categoryId)){

        $errorMessage = "Invalid category selected.";

    }elseif(!$subcategoryExists){

        $errorMessage = "Select a valid service subcategory for the selected category.";

    }elseif(!in_array($tier, ["Essentials", "Royals"], true)){

        $errorMessage = "Please select a valid service tier.";

    }elseif(!is_numeric($price) || $price < 0){

        $errorMessage = "Please enter a valid price.";

    }elseif(
        $discountPrice !== "" &&
        (!is_numeric($discountPrice) || $discountPrice < 0)
    ){

        $errorMessage = "Please enter a valid discount price.";

    }elseif(
        $discountPrice !== "" &&
        $discountPrice >= $price
    ){

        $errorMessage = "Discount price must be lower than the original price.";

    }elseif(!in_array($serviceType, $serviceTypes, true)){

        $errorMessage = "Invalid service type selected.";

    }elseif(!in_array($status, ["Active", "Inactive"], true)){

        $errorMessage = "Invalid service status.";

    }elseif(!isset($_FILES["image"]) || $_FILES["image"]["error"] === UPLOAD_ERR_NO_FILE){

        $errorMessage = "Please upload a service image.";

    }else{


        // ==================================
        // IMAGE UPLOAD
        // ==================================

        $uploadDirectory = __DIR__ . "/uploads/services/";

        if(!is_dir($uploadDirectory)){
            mkdir($uploadDirectory, 0777, true);
        }

        $image = $_FILES["image"];

        $allowedTypes = [
            "image/jpeg",
            "image/png",
            "image/webp",
            "image/gif"
        ];

        $maxFileSize = 5 * 1024 * 1024;


        if($image["error"] !== UPLOAD_ERR_OK){

            $errorMessage = "There was an error uploading the image.";

        }elseif($image["size"] > $maxFileSize){

            $errorMessage = "Image size must not exceed 5MB.";

        }else{

            $imageInfo = getimagesize($image["tmp_name"]);

            if($imageInfo === false){

                $errorMessage = "The uploaded file is not a valid image.";

            }elseif(!in_array($imageInfo["mime"], $allowedTypes, true)){

                $errorMessage = "Only JPG, PNG, WEBP and GIF images are allowed.";

            }else{


                // ==============================
                // CREATE UNIQUE IMAGE NAME
                // ==============================

                $extension = strtolower(
                    pathinfo($image["name"], PATHINFO_EXTENSION)
                );

                $fileName =
                    "service_" .
                    time() .
                    "_" .
                    uniqid() .
                    "." .
                    $extension;

                $targetPath = $uploadDirectory . $fileName;

                $databaseImagePath = "uploads/services/" . $fileName;


                if(!move_uploaded_file($image["tmp_name"], $targetPath)){

                    $errorMessage = "Failed to upload the service image.";

                }else{

                    // OPTIONAL ADDITIONAL SERVICE IMAGES
                    if(
                        isset($_FILES["additional_images"]) &&
                        is_array($_FILES["additional_images"]["name"])
                    ){
                        $additionalImageDirectory = __DIR__ . "/uploads/services/additional/";
                        $additionalImageRelativeDirectory = "uploads/services/additional/";
                        $additionalImageTypes = [
                            "image/jpeg" => "jpg",
                            "image/png" => "png",
                            "image/webp" => "webp",
                            "image/gif" => "gif"
                        ];

                        if(
                            !is_dir($additionalImageDirectory) &&
                            !mkdir($additionalImageDirectory, 0755, true)
                        ){
                            $errorMessage = "Failed to create the additional service image directory.";
                        }else{
                            foreach($_FILES["additional_images"]["name"] as $index => $additionalName){
                                $uploadError = $_FILES["additional_images"]["error"][$index];

                                if($uploadError === UPLOAD_ERR_NO_FILE){
                                    continue;
                                }

                                if($uploadError !== UPLOAD_ERR_OK){
                                    $errorMessage = "An additional service image failed to upload (upload error " .
                                        $uploadError .
                                        ").";
                                    break;
                                }

                                $temporaryPath = $_FILES["additional_images"]["tmp_name"][$index];
                                $fileSize = (int) $_FILES["additional_images"]["size"][$index];
                                $additionalImageInfo = getimagesize($temporaryPath);

                                if($fileSize > $maxFileSize){
                                    $errorMessage = "Each additional service image must not exceed 5MB.";
                                    break;
                                }

                                if(
                                    $additionalImageInfo === false ||
                                    !isset($additionalImageTypes[$additionalImageInfo["mime"]])
                                ){
                                    $errorMessage = "Additional images must be valid JPG, PNG, WEBP or GIF files.";
                                    break;
                                }

                                $additionalFileName = "service_gallery_" .
                                    bin2hex(random_bytes(16)) .
                                    "." .
                                    $additionalImageTypes[$additionalImageInfo["mime"]];
                                $additionalFullPath = $additionalImageDirectory . $additionalFileName;

                                if(!move_uploaded_file($temporaryPath, $additionalFullPath)){
                                    $errorMessage = "Failed to save an additional service image.";
                                    break;
                                }

                                $additionalImages[] = [
                                    "path" => $additionalImageRelativeDirectory . $additionalFileName,
                                    "full_path" => $additionalFullPath
                                ];
                            }
                        }
                    }

                    // ==================================
                    // OPTIONAL SERVICE VIDEO UPLOAD
                    // ==================================

                    if(
                        isset($_FILES["demo_video"]) &&
                        $_FILES["demo_video"]["error"] !== UPLOAD_ERR_NO_FILE
                    ){
                        if($_FILES["demo_video"]["error"] !== UPLOAD_ERR_OK){
                            switch($_FILES["demo_video"]["error"]){
                                case UPLOAD_ERR_INI_SIZE:
                                    $errorMessage = "The demo video exceeds PHP's upload_max_filesize limit (" .
                                        ini_get("upload_max_filesize") .
                                        "). Increase upload_max_filesize to 50M and post_max_size to at least 60M.";
                                    break;
                                case UPLOAD_ERR_FORM_SIZE:
                                    $errorMessage = "The demo video exceeds the form's maximum upload size.";
                                    break;
                                case UPLOAD_ERR_PARTIAL:
                                    $errorMessage = "The demo video was only partially uploaded. Please try again.";
                                    break;
                                case UPLOAD_ERR_NO_TMP_DIR:
                                case UPLOAD_ERR_CANT_WRITE:
                                    $errorMessage = "The server could not save the uploaded demo video. Check the PHP temporary and upload directories.";
                                    break;
                                case UPLOAD_ERR_EXTENSION:
                                    $errorMessage = "A PHP extension stopped the demo video upload.";
                                    break;
                                default:
                                    $errorMessage = "The demo video upload failed (upload error " .
                                        $_FILES["demo_video"]["error"] .
                                        ").";
                                    break;
                            }
                        }elseif($_FILES["demo_video"]["size"] > 50 * 1024 * 1024){
                            $errorMessage = "The demo video must not exceed 50MB.";
                        }else{
                            $videoMimeTypes = [
                                "video/mp4" => "mp4",
                                "video/webm" => "webm",
                                "video/quicktime" => "mov"
                            ];
                            $finfo = new finfo(FILEINFO_MIME_TYPE);
                            $videoMime = $finfo->file($_FILES["demo_video"]["tmp_name"]);

                            if(!isset($videoMimeTypes[$videoMime])){
                                $errorMessage = "Only MP4, WEBM and MOV videos are allowed.";
                            }else{
                                $videoDirectory = __DIR__ . "/uploads/services/videos/";
                                if(!is_dir($videoDirectory) && !mkdir($videoDirectory, 0755, true)){
                                    $errorMessage = "Failed to create the demo video upload directory.";
                                }else{
                                    $videoName = "demo_" . bin2hex(random_bytes(16)) . "." . $videoMimeTypes[$videoMime];
                                    $videoFullPath = $videoDirectory . $videoName;

                                    if(move_uploaded_file($_FILES["demo_video"]["tmp_name"], $videoFullPath)){
                                        $demoVideoPath = "uploads/services/videos/" . $videoName;
                                    }else{
                                        $errorMessage = "Failed to save the demo video.";
                                    }
                                }
                            }
                        }
                    }

                    if($errorMessage !== ""){
                        $cleanupServiceUploads($databaseImagePath, $demoVideoPath, $additionalImages);
                    }else{

                    // INSERT SERVICE INTO DATABASE
                    // ==================================

                    if($discountPrice === ""){

                        $insertQuery = "
                            INSERT INTO services
                            (
                                category_id,
                                subcategory_id,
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
                                approval_status
                            )
                            VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, 'Approved')
                        ";

                        $stmt = mysqli_prepare($conn, $insertQuery);

                        if(!$stmt){

                            $cleanupServiceUploads($databaseImagePath, $demoVideoPath, $additionalImages);

                            $errorMessage =
                                "Database error: " .
                                mysqli_error($conn);

                        }else{

                            mysqli_stmt_bind_param(
                                $stmt,
                                "iisssdsssss",
                                $categoryId,
                                $subcategoryId,
                                $tier,
                                $serviceName,
                                $description,
                                $price,
                                $duration,
                                $serviceType,
                                $databaseImagePath,
                                $demoVideoPath,
                                $status
                            );

                            $saveError = $persistServiceWithGallery($stmt, $additionalImages);
                            if($saveError === null){
                                $showSuccessModal = true;

                                $categoryId = "";
                                $subcategoryId = "";
                                $serviceName = "";
                                $description = "";
                                $price = "";
                                $discountPrice = "";
                                $duration = "";
                                $tier = "";
                                $serviceType = "";
                                $status = "Active";
                            }else{
                                $errorMessage = $saveError;
                                $cleanupServiceUploads($databaseImagePath, $demoVideoPath, $additionalImages);
                            }

                            mysqli_stmt_close($stmt);
                        }

                    }else{


                        // ==================================
                        // INSERT WITH DISCOUNT PRICE
                        // ==================================

                        $insertQuery = "
                            INSERT INTO services
                            (
                                category_id,
                                subcategory_id,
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
                                approval_status
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved')
                        ";

                        $stmt = mysqli_prepare($conn, $insertQuery);

                        if(!$stmt){

                            $cleanupServiceUploads($databaseImagePath, $demoVideoPath, $additionalImages);

                            $errorMessage =
                                "Database error: " .
                                mysqli_error($conn);

                        }else{

                            mysqli_stmt_bind_param(
                                $stmt,
                                "iisssddsssss",
                                $categoryId,
                                $subcategoryId,
                                $tier,
                                $serviceName,
                                $description,
                                $price,
                                $discountPrice,
                                $duration,
                                $serviceType,
                                $databaseImagePath,
                                $demoVideoPath,
                                $status
                            );

                            $saveError = $persistServiceWithGallery($stmt, $additionalImages);
                            if($saveError === null){
                                $showSuccessModal = true;

                                $categoryId = "";
                                $serviceName = "";
                                $description = "";
                                $price = "";
                                $discountPrice = "";
                                $duration = "";
                                $serviceType = "";
                                $status = "Active";
                            }else{
                                $errorMessage = $saveError;
                                $cleanupServiceUploads($databaseImagePath, $demoVideoPath, $additionalImages);
                            }

                            mysqli_stmt_close($stmt);
                        }
                    }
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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title><?= htmlspecialchars($pageTitle); ?></title>

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
    >

    <link
        rel="stylesheet"
        href="assets/css/admin.css"
    >

    <style>

        .service-form-wrapper{
            max-width:1100px;
            margin:0 auto;
        }

        .service-form-card{
            background:rgba(255,255,255,0.035);
            border:1px solid rgba(255,255,255,0.08);
            border-radius:24px;
            padding:35px;
            backdrop-filter:blur(18px);
            box-shadow:0 20px 60px rgba(0,0,0,0.25);
        }

        .form-grid{
            display:grid;
            grid-template-columns:repeat(2, 1fr);
            gap:24px;
        }

        .form-group{
            display:flex;
            flex-direction:column;
            gap:9px;
        }

        .form-group.full{
            grid-column:1 / -1;
        }

        .form-group label{
            font-size:14px;
            font-weight:500;
            color:#ddd;
        }

        .form-group label span{
            color:#a855f7;
        }

        .form-group input,
        .form-group select,
        .form-group textarea{
            width:100%;
            padding:14px 16px;
            border-radius:12px;
            border:1px solid rgba(255,255,255,0.10);
            background:rgba(255,255,255,0.045);
            color:#fff;
            font-family:'Poppins', sans-serif;
            font-size:14px;
            outline:none;
            transition:0.3s ease;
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
            min-height:150px;
            resize:vertical;
        }

        .form-hint{
            font-size:12px;
            color:#888;
        }

        .image-upload{
            border:1px dashed rgba(168,85,247,0.45);
            border-radius:16px;
            padding:25px;
            background:rgba(168,85,247,0.035);
        }

        .image-upload input{
            border:none;
            background:transparent;
            padding:5px 0;
        }

        .form-actions{
            display:flex;
            justify-content:flex-end;
            gap:14px;
            margin-top:30px;
            padding-top:25px;
            border-top:1px solid rgba(255,255,255,0.07);
        }

        .cancel-btn,
        .submit-btn{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            gap:8px;
            padding:13px 22px;
            border-radius:12px;
            text-decoration:none;
            font-family:'Poppins', sans-serif;
            font-size:14px;
            font-weight:500;
            cursor:pointer;
            transition:0.3s ease;
        }

        .cancel-btn{
            color:#ddd;
            background:rgba(255,255,255,0.06);
            border:1px solid rgba(255,255,255,0.08);
        }

        .cancel-btn:hover{
            background:rgba(255,255,255,0.10);
        }

        .submit-btn{
            color:#fff;
            background:linear-gradient(135deg,#7c3aed,#a855f7);
            border:none;
            box-shadow:0 10px 25px rgba(124,58,237,0.25);
        }

        .submit-btn:hover{
            transform:translateY(-2px);
            box-shadow:0 15px 30px rgba(124,58,237,0.35);
        }

        .error-message{
            margin-bottom:25px;
            padding:15px 18px;
            border-radius:12px;
            background:rgba(239,68,68,0.10);
            border:1px solid rgba(239,68,68,0.25);
            color:#fca5a5;
            font-size:14px;
        }

        /* SUCCESS MODAL */

        .success-modal{
            position:fixed;
            inset:0;
            background:rgba(0,0,0,0.72);
            backdrop-filter:blur(8px);
            display:flex;
            align-items:center;
            justify-content:center;
            padding:20px;
            z-index:9999;
        }

        .success-modal-box{
            width:100%;
            max-width:460px;
            padding:35px;
            text-align:center;
            border-radius:24px;
            background:#151515;
            border:1px solid rgba(168,85,247,0.25);
            box-shadow:0 30px 80px rgba(0,0,0,0.5);
        }

        .success-icon{
            width:70px;
            height:70px;
            margin:0 auto 20px;
            border-radius:50%;
            display:flex;
            align-items:center;
            justify-content:center;
            background:rgba(34,197,94,0.12);
            color:#4ade80;
            font-size:30px;
        }

        .success-modal-box h2{
            margin-bottom:10px;
            color:#fff;
        }

        .success-modal-box p{
            color:#999;
            font-size:14px;
            line-height:1.7;
            margin-bottom:25px;
        }

        .success-actions{
            display:flex;
            gap:12px;
            justify-content:center;
            flex-wrap:wrap;
        }

        .success-actions a{
            text-decoration:none;
            padding:12px 18px;
            border-radius:10px;
            font-size:13px;
            font-weight:500;
        }

        .view-services-btn{
            background:linear-gradient(135deg,#7c3aed,#a855f7);
            color:#fff;
        }

        .add-another-btn{
            background:rgba(255,255,255,0.06);
            color:#ddd;
            border:1px solid rgba(255,255,255,0.08);
        }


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

            background: linear-gradient(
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
            color: #a855f7;
            font-size: 9px;
            font-weight: 600;
            letter-spacing: 1.5px;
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

        /* MOBILE */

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



        /* TABLET */

        @media(max-width:900px){

            .form-grid{
                grid-template-columns:1fr;
            }

            .form-group.full{
                grid-column:auto;
            }

        }


        /* MOBILE */

        @media(max-width:600px){

            .service-form-card{
                padding:22px;
                border-radius:18px;
            }

            .form-actions{
                flex-direction:column;
            }

            .cancel-btn,
            .submit-btn{
                width:100%;
            }

            .success-modal-box{
                padding:28px 20px;
            }

            .success-actions{
                flex-direction:column;
            }

            .success-actions a{
                width:100%;
                box-sizing:border-box;
            }

        }

    </style>

</head>

<body>

    <?php include "includes/sidebar.php"; ?>


    <main class="admin-main">

        <?php include "includes/topbar.php"; ?>


        <section class="admin-content">

            <div class="service-form-wrapper">

                <!-- <div class="admin-page-header">

                    <div>

                        <h1>Add Service</h1>

                        <p>
                            Add a new service to your Ultimate marketplace.
                        </p>

                    </div> -->

                </div>


                <?php if(!empty($errorMessage)): ?>

                    <div class="error-message">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <?= htmlspecialchars($errorMessage); ?>
                    </div>

                <?php endif; ?>


                <div class="service-form-card">

                    <form
                        method="POST"
                        enctype="multipart/form-data"
                    >

                        <div class="form-grid">


                            <!-- CATEGORY -->

                            <div class="form-group">

                                <label>
                                    Category <span>*</span>
                                </label>

                                <select
                                    name="category_id"
                                    required
                                >

                                    <option value="">
                                        Select Category
                                    </option>

                                    <?php foreach($categories as $category): ?>

                                        <option
                                            value="<?= $category['id']; ?>"
                                            <?= ($categoryId == $category['id']) ? 'selected' : ''; ?>
                                        >
                                            <?= htmlspecialchars($category['title']); ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="form-group">

                                <label>
                                    Service Subcategory <span>*</span>
                                </label>

                                <select
                                    name="subcategory_id"
                                    required
                                    disabled
                                >
                                    <option value="">Select a main category first</option>
                                    <?php foreach($subcategories as $subcategory): ?>
                                        <option
                                            value="<?= (int) $subcategory["id"]; ?>"
                                            data-category-id="<?= (int) $subcategory["category_id"]; ?>"
                                            <?= (int) ($subcategoryId ?? 0) === (int) $subcategory["id"] ? "selected" : ""; ?>
                                            hidden
                                            disabled
                                        >
                                            <?= htmlspecialchars($subcategory["name"]); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                            </div>


                            <!-- TIER -->

                            <div class="form-group">

                                <label>
                                    Tier <span>*</span>
                                </label>

                                <select name="tier" required>

                                    <option value="">Select Tier</option>

                                    <option value="Essentials" <?= $tier === "Essentials" ? "selected" : ""; ?>>Essentials</option>

                                    <option value="Royals" <?= $tier === "Royals" ? "selected" : ""; ?>>Royals</option>

                                </select>

                            </div>


                            <!-- SERVICE NAME -->

                            <div class="form-group">

                                <label>
                                    Service Name <span>*</span>
                                </label>

                                <input
                                    type="text"
                                    name="service_name"
                                    placeholder="Enter service name"
                                    value="<?= htmlspecialchars($serviceName); ?>"
                                    required
                                >

                            </div>


                            <!-- PRICE -->

                            <div class="form-group">

                                <label>
                                    Price <span>*</span>
                                </label>

                                <input
                                    type="number"
                                    name="price"
                                    placeholder="0.00"
                                    min="0"
                                    step="0.01"
                                    value="<?= htmlspecialchars($price); ?>"
                                    required
                                >

                            </div>


                            <!-- DISCOUNT PRICE -->

                            <div class="form-group">

                                <label>
                                    Discount Price
                                </label>

                                <input
                                    type="number"
                                    name="discount_price"
                                    placeholder="Optional"
                                    min="0"
                                    step="0.01"
                                    value="<?= htmlspecialchars($discountPrice); ?>"
                                >

                                <span class="form-hint">
                                    Leave empty if the service has no discount.
                                </span>

                            </div>


                            <!-- DURATION -->

                            <div class="form-group">

                                <label>
                                    Duration
                                </label>

                                <input
                                    type="text"
                                    name="duration"
                                    placeholder="e.g. 2 hours"
                                    value="<?= htmlspecialchars($duration); ?>"
                                >

                                <span class="form-hint">
                                    Example: 30 minutes, 2 hours, 3 days.
                                </span>

                            </div>


                            <!-- SERVICE TYPE -->

                            <div class="form-group">

                                <label>
                                    Service Type <span>*</span>
                                </label>

                                <select
                                    name="service_type"
                                    required
                                >

                                    <option value="">
                                        Select Service Type
                                    </option>

                                    <?php foreach($serviceTypes as $type): ?>

                                        <option
                                            value="<?= htmlspecialchars($type); ?>"
                                            <?= ($serviceType === $type) ? 'selected' : ''; ?>
                                        >
                                            <?= htmlspecialchars($type); ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>


                            <!-- STATUS -->

                            <div class="form-group">

                                <label>
                                    Status <span>*</span>
                                </label>

                                <select
                                    name="status"
                                    required
                                >

                                    <option
                                        value="Active"
                                        <?= ($status === "Active") ? "selected" : ""; ?>
                                    >
                                        Active
                                    </option>

                                    <option
                                        value="Inactive"
                                        <?= ($status === "Inactive") ? "selected" : ""; ?>
                                    >
                                        Inactive
                                    </option>

                                </select>

                                <span class="form-hint">
                                    Inactive services remain in the database
                                    but won't appear to customers.
                                </span>

                            </div>


                            <!-- IMAGE -->

                            <div class="form-group">

                                <label>
                                    Service Image <span>*</span>
                                </label>

                                <div class="image-upload">

                                    <input
                                        type="file"
                                        name="image"
                                        accept="image/jpeg,image/png,image/webp,image/gif"
                                        required
                                    >

                                    <span class="form-hint">
                                        JPG, PNG, WEBP or GIF. Maximum 5MB.
                                    </span>

                                </div>

                            </div>


                            <!-- ADDITIONAL SERVICE IMAGES -->

                            <div class="form-group">

                                <label>
                                    Additional Service Images
                                </label>

                                <div class="image-upload">

                                    <input
                                        type="file"
                                        name="additional_images[]"
                                        accept="image/jpeg,image/png,image/webp,image/gif"
                                        multiple
                                    >

                                    <span class="form-hint">
                                        Optional. JPG, PNG, WEBP or GIF. Maximum 5MB each.
                                    </span>

                                </div>

                            </div>


                            <!-- OPTIONAL DEMO VIDEO -->

                            <div class="form-group">

                                <label>
                                    Service Demo Video
                                </label>

                                <div class="image-upload">

                                    <input
                                        type="file"
                                        name="demo_video"
                                        accept="video/mp4,video/webm,video/quicktime"
                                    >

                                    <span class="form-hint">
                                        MP4, WEBM or MOV. Optional, maximum 50MB.
                                    </span>

                                </div>

                            </div>


                            <!-- DESCRIPTION -->

                            <div class="form-group full">

                                <label>
                                    Description <span>*</span>
                                </label>

                                <textarea
                                    name="description"
                                    placeholder="Describe the service..."
                                    required
                                ><?= htmlspecialchars($description); ?></textarea>

                            </div>


                        </div>


                        
                    <!-- ULTIMATE CLASSIFICATION RECOMMENDATION -->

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



                        <!-- ACTIONS -->

                        <div class="form-actions">

                            <a
                                href="services.php"
                                class="cancel-btn"
                            >
                                <i class="fa-solid fa-arrow-left"></i>
                                Cancel
                            </a>


                            <button
                                type="submit"
                                name="add_service"
                                class="submit-btn"
                            >
                                <i class="fa-solid fa-plus"></i>
                                Add Service
                            </button>

                        </div>

                    </form>

                </div>

            </div>

        </section>


        <?php include "includes/footer.php"; ?>

    </main>


    <!-- SUCCESS MODAL -->

    <?php if($showSuccessModal): ?>

        <div class="success-modal">

            <div class="success-modal-box">

                <div class="success-icon">

                    <i class="fa-solid fa-check"></i>

                </div>

                <h2>Service Added Successfully!</h2>

                <p>
                    Your service has been added to the Ultimate marketplace.
                </p>

                <div class="success-actions">

                    <a
                        href="services.php"
                        class="view-services-btn"
                    >
                        View Services
                    </a>

                    <a
                        href="add-service.php"
                        class="add-another-btn"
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
    const nameInput = form?.querySelector('[name="service_name"]');
    const priceInput = form?.querySelector('[name="price"]');

    const card = document.getElementById("tierRecommendation");
    const title = document.getElementById("recommendedTierTitle");
    const message = document.getElementById("recommendedTierMessage");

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

    if (!form || !categoryInput || !nameInput || !priceInput || !card) {
        return;
    }

    let timer;
    let controller;

    async function updateRecommendation() {

        // Wait until every required field is valid.
        if (!form.checkValidity()) {
            card.hidden = true;
            return;
        }

        const categoryId = categoryInput.value;
        const serviceName = nameInput.value.trim();
        const price = priceInput.value;

        if (
            !categoryId ||
            !serviceName ||
            price === "" ||
            !Number.isFinite(Number(price)) ||
            Number(price) < 0
        ) {
            card.hidden = true;
            return;
        }

        if (controller) {
            controller.abort();
        }

        controller = new AbortController();

        const data = new FormData();

        data.append("category_id", categoryId);
        data.append("service_name", serviceName);
        data.append("price", price);

        card.hidden = false;

        title.textContent = "Checking recommendation...";

        message.textContent =
            "Comparing your service with Ultimate's active classification rules.";

        try {

            const response = await fetch(
                "get-service-tier.php",
                {
                    method: "POST",
                    body: data,
                    signal: controller.signal
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.message || "Recommendation failed."
                );
            }

            if (result.recommended_tier) {

                title.textContent =
                    "Recommended Tier: " + result.recommended_tier;

                message.textContent =
                    "This is a recommendation only. You remain in control and can choose either tier.";

            } else {

                title.textContent = "No Clear Recommendation Yet";

                message.textContent =
                    "The current rules do not clearly favor either tier. Please choose your tier manually.";

            }

        } catch (error) {

            if (error.name === "AbortError") {
                return;
            }

            title.textContent = "Recommendation Unavailable";

            message.textContent =
                "We couldn't calculate a recommendation. You can still select your tier manually.";

        }
    }

    function scheduleRecommendation() {
        clearTimeout(timer);
        timer = setTimeout(updateRecommendation, 350);
    }

    form.addEventListener("input", scheduleRecommendation);
    form.addEventListener("change", scheduleRecommendation);

});
</script>


</body>

</html>
