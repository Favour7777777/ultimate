<?php

function ultimateVendorListingEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function ultimateVendorListingPostString(string $key): string
{
    $value = $_POST[$key] ?? "";
    return is_string($value) ? trim($value) : "";
}

function ultimateRequireApprovedVendor(mysqli $conn): array
{
    $userId = filter_var(
        $_SESSION["user_id"] ?? null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($userId === false){
        header("Location: ../login.php?return_to=Vendor%20dashboard/dashboard.php");
        exit();
    }

    $userId = (int) $userId;
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, store_name, is_verified
         FROM vendors
         WHERE user_id = ? AND status = 'Approved'
         LIMIT 1"
    );

    if(!$stmt){
        error_log("Unable to prepare approved vendor lookup: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to load your vendor account.");
    }

    mysqli_stmt_bind_param($stmt, "i", $userId);
    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to load approved vendor: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        http_response_code(500);
        exit("Unable to load your vendor account.");
    }

    $vendor = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if(!$vendor){
        unset($_SESSION["vendor_id"]);
        header("Location: ../vendor-dashboard-entry.php");
        exit();
    }

    $_SESSION["vendor_id"] = (int) $vendor["id"];
    return $vendor;
}

function ultimateVendorListingCsrfToken(): string
{
    if(
        !isset($_SESSION["vendor_listing_csrf_token"])
        || !is_string($_SESSION["vendor_listing_csrf_token"])
    ){
        $_SESSION["vendor_listing_csrf_token"] = bin2hex(random_bytes(32));
    }

    return $_SESSION["vendor_listing_csrf_token"];
}

function ultimateVendorListingCsrfIsValid($token): bool
{
    return is_string($token)
        && isset($_SESSION["vendor_listing_csrf_token"])
        && is_string($_SESSION["vendor_listing_csrf_token"])
        && hash_equals($_SESSION["vendor_listing_csrf_token"], $token);
}

function ultimateVendorListingFlash(string $type, string $message): void
{
    $_SESSION["vendor_listing_flash"] = [
        "type" => $type,
        "message" => $message
    ];
}

function ultimateCreateVendorListingReviewNotification(
    mysqli $conn,
    string $listingType,
    int $vendorId,
    string $storeName,
    string $listingName
): ?int {
    $listingTypes = [
        "product" => "product",
        "service" => "service"
    ];
    if(!isset($listingTypes[$listingType])){
        error_log("Unable to create vendor listing notification for an invalid listing type.");
        return null;
    }

    $listingLabel = ucfirst($listingTypes[$listingType]);
    $notificationType = "vendor_listing";
    $notificationTitle = "New " . $listingTypes[$listingType] . " awaiting review";
    $notificationMessage = $storeName
        . " submitted " . $listingLabel
        . ' "' . $listingName . '" for approval.';
    $referenceType = "vendor_listing";
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO admin_notifications (
            type,
            title,
            message,
            reference_id,
            reference_type
        ) VALUES (?, ?, ?, ?, ?)"
    );
    if(!$stmt){
        error_log("Unable to prepare vendor listing notification: " . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param(
        $stmt,
        "sssis",
        $notificationType,
        $notificationTitle,
        $notificationMessage,
        $vendorId,
        $referenceType
    );
    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to create vendor listing notification: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return null;
    }

    mysqli_stmt_close($stmt);
    return (int) mysqli_insert_id($conn);
}

function ultimateDeleteVendorListingReviewNotification(mysqli $conn, int $notificationId): void
{
    $stmt = mysqli_prepare(
        $conn,
        "DELETE FROM admin_notifications
         WHERE id = ? AND type = 'vendor_listing' AND reference_type = 'vendor_listing'"
    );
    if(!$stmt){
        error_log("Unable to prepare failed vendor listing notification cleanup: " . mysqli_error($conn));
        return;
    }

    mysqli_stmt_bind_param($stmt, "i", $notificationId);
    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to clean up failed vendor listing notification: " . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);
}

function ultimateValidateListingCategory(
    mysqli $conn,
    int $categoryId,
    ?int $subcategoryId,
    string $subcategoryTable
): bool {
    if($categoryId < 1){
        return false;
    }

    $categoryStmt = mysqli_prepare($conn, "SELECT id FROM categories WHERE id = ?");
    if(!$categoryStmt){
        error_log("Unable to prepare listing category validation: " . mysqli_error($conn));
        return false;
    }

    mysqli_stmt_bind_param($categoryStmt, "i", $categoryId);
    if(!mysqli_stmt_execute($categoryStmt)){
        error_log("Unable to validate listing category: " . mysqli_stmt_error($categoryStmt));
        mysqli_stmt_close($categoryStmt);
        return false;
    }

    $categoryValid = mysqli_stmt_get_result($categoryStmt)->num_rows === 1;
    mysqli_stmt_close($categoryStmt);

    if(!$categoryValid || $subcategoryId === null){
        return false;
    }

    if(!in_array($subcategoryTable, ["product_subcategories", "service_subcategories"], true)){
        return false;
    }

    $subcategoryQuery = "SELECT id FROM " . $subcategoryTable . " WHERE id = ? AND category_id = ?";
    $subcategoryStmt = mysqli_prepare($conn, $subcategoryQuery);
    if(!$subcategoryStmt){
        error_log("Unable to prepare listing subcategory validation: " . mysqli_error($conn));
        return false;
    }

    mysqli_stmt_bind_param($subcategoryStmt, "ii", $subcategoryId, $categoryId);
    if(!mysqli_stmt_execute($subcategoryStmt)){
        error_log("Unable to validate listing subcategory: " . mysqli_stmt_error($subcategoryStmt));
        mysqli_stmt_close($subcategoryStmt);
        return false;
    }

    $subcategoryValid = mysqli_stmt_get_result($subcategoryStmt)->num_rows === 1;
    mysqli_stmt_close($subcategoryStmt);

    return $subcategoryValid;
}

function ultimateStoreVendorListingUpload(
    array $file,
    string $uploadKind,
    bool $required,
    string &$error,
    array &$storedFiles
): ?string {
    $config = [
        "product_image" => [
            "folder" => "products",
            "prefix" => "vendor_product_",
            "kind" => "image"
        ],
        "product_video" => [
            "folder" => "products/videos",
            "prefix" => "vendor_product_demo_",
            "kind" => "video"
        ],
        "product_gallery" => [
            "folder" => "products",
            "prefix" => "vendor_product_gallery_",
            "kind" => "image"
        ],
        "service_image" => [
            "folder" => "services",
            "prefix" => "vendor_service_",
            "kind" => "image"
        ],
        "service_video" => [
            "folder" => "services/videos",
            "prefix" => "vendor_service_demo_",
            "kind" => "video"
        ],
        "service_gallery" => [
            "folder" => "services",
            "prefix" => "vendor_service_gallery_",
            "kind" => "image"
        ]
    ];

    if(!isset($config[$uploadKind])){
        $error = "Invalid upload type.";
        return null;
    }

    if(($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE){
        if($required){
            $error = "Please upload a main listing image.";
        }
        return null;
    }

    if(($file["error"] ?? null) !== UPLOAD_ERR_OK){
        $error = "A listing file could not be uploaded. Please try again.";
        return null;
    }

    $temporaryPath = $file["tmp_name"] ?? "";
    if(!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)){
        $error = "The uploaded file could not be verified.";
        return null;
    }

    $uploadConfig = $config[$uploadKind];
    $extensionByMime = $uploadConfig["kind"] === "image"
        ? [
            "image/jpeg" => "jpg",
            "image/png" => "png",
            "image/webp" => "webp",
            "image/gif" => "gif"
        ]
        : [
            "video/mp4" => "mp4",
            "video/webm" => "webm",
            "video/quicktime" => "mov"
        ];
    $maximumBytes = $uploadConfig["kind"] === "image"
        ? 5 * 1024 * 1024
        : 50 * 1024 * 1024;
    $fileSize = (int) ($file["size"] ?? 0);

    if($fileSize < 1 || $fileSize > $maximumBytes){
        $error = $uploadConfig["kind"] === "image"
            ? "Listing images must be no larger than 5 MB."
            : "Demo videos must be no larger than 50 MB.";
        return null;
    }

    if($uploadConfig["kind"] === "image"){
        $imageInfo = getimagesize($temporaryPath);
        $mimeType = is_array($imageInfo) ? ($imageInfo["mime"] ?? "") : "";
    }else{
        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($temporaryPath);
    }

    if(!is_string($mimeType) || !isset($extensionByMime[$mimeType])){
        $error = $uploadConfig["kind"] === "image"
            ? "Only JPG, PNG, WEBP, and GIF images are allowed."
            : "Only MP4, WEBM, and MOV demo videos are allowed.";
        return null;
    }

    $relativeFolder = "uploads/" . $uploadConfig["folder"];
    $uploadDirectory = dirname(__DIR__, 2)
        . DIRECTORY_SEPARATOR . "admin"
        . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $relativeFolder)
        . DIRECTORY_SEPARATOR;

    if(
        !is_dir($uploadDirectory)
        && !mkdir($uploadDirectory, 0755, true)
        && !is_dir($uploadDirectory)
    ){
        $error = "The upload directory could not be created.";
        return null;
    }

    $fileName = $uploadConfig["prefix"]
        . bin2hex(random_bytes(16))
        . "."
        . $extensionByMime[$mimeType];
    $destination = $uploadDirectory . $fileName;

    if(!move_uploaded_file($temporaryPath, $destination)){
        $error = "The uploaded file could not be saved.";
        return null;
    }

    $storedFiles[] = $destination;
    return $relativeFolder . "/" . $fileName;
}

function ultimateStoreVendorListingGallery(
    $files,
    string $uploadKind,
    string &$error,
    array &$storedFiles
): array {
    if(
        !is_array($files)
        || !isset($files["name"], $files["type"], $files["tmp_name"], $files["error"], $files["size"])
        || !is_array($files["name"])
        || !is_array($files["type"])
        || !is_array($files["tmp_name"])
        || !is_array($files["error"])
        || !is_array($files["size"])
        || count($files["name"]) !== count($files["type"])
        || count($files["name"]) !== count($files["tmp_name"])
        || count($files["name"]) !== count($files["error"])
        || count($files["name"]) !== count($files["size"])
    ){
        $error = "The image gallery upload is invalid.";
        return [];
    }

    $paths = [];
    foreach(array_keys($files["name"]) as $index){
        $file = [
            "name" => $files["name"][$index] ?? "",
            "type" => $files["type"][$index] ?? "",
            "tmp_name" => $files["tmp_name"][$index] ?? "",
            "error" => $files["error"][$index] ?? UPLOAD_ERR_NO_FILE,
            "size" => $files["size"][$index] ?? 0
        ];

        if($file["error"] === UPLOAD_ERR_NO_FILE){
            continue;
        }

        $path = ultimateStoreVendorListingUpload(
            $file,
            $uploadKind,
            false,
            $error,
            $storedFiles
        );

        if($path === null){
            return [];
        }

        $paths[] = $path;
    }

    return $paths;
}

function ultimateCleanupVendorListingUploads(array $storedFiles): void
{
    foreach($storedFiles as $path){
        if(is_string($path) && is_file($path) && !unlink($path)){
            error_log("Unable to remove a failed vendor listing upload.");
        }
    }
}
