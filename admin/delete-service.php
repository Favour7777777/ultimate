
<?php

session_start();


// MAKE SURE ADMIN IS LOGGED IN

if(!isset($_SESSION["admin_id"])){

    header("Location: login.php");
    exit();

}


require_once "../config.php";


// CHECK SERVICE ID

if(!isset($_GET["id"]) || !is_numeric($_GET["id"])){

    header("Location: services.php");
    exit();

}


$serviceId = (int) $_GET["id"];


// GET SERVICE IMAGE BEFORE DELETING

$selectQuery = "
    SELECT image, demo_video
    FROM services
    WHERE id = ?
";


$stmt = mysqli_prepare($conn, $selectQuery);


if(!$stmt){

    die("Database error: " . mysqli_error($conn));

}


mysqli_stmt_bind_param(
    $stmt,
    "i",
    $serviceId
);


mysqli_stmt_execute($stmt);


$result = mysqli_stmt_get_result($stmt);

$service = mysqli_fetch_assoc($result);


mysqli_stmt_close($stmt);


// SERVICE DOES NOT EXIST

if(!$service){

    header("Location: services.php");
    exit();

}

$gallerySelectQuery = "
    SELECT image_path
    FROM service_images
    WHERE service_id = ?
";
$gallerySelectStmt = mysqli_prepare($conn, $gallerySelectQuery);

if(!$gallerySelectStmt){
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($gallerySelectStmt, "i", $serviceId);
if(!mysqli_stmt_execute($gallerySelectStmt)){
    $galleryError = mysqli_stmt_error($gallerySelectStmt);
    mysqli_stmt_close($gallerySelectStmt);
    die("Failed to load additional service images: " . $galleryError);
}
$galleryResult = mysqli_stmt_get_result($gallerySelectStmt);
$serviceImages = mysqli_fetch_all($galleryResult, MYSQLI_ASSOC);
mysqli_stmt_close($gallerySelectStmt);


// DELETE SERVICE FROM DATABASE

$deleteQuery = "
    DELETE FROM services
    WHERE id = ?
";


$stmt = mysqli_prepare($conn, $deleteQuery);


if(!$stmt){

    die("Database error: " . mysqli_error($conn));

}


mysqli_stmt_bind_param($stmt, "i", $serviceId);

if(!mysqli_begin_transaction($conn)){
    mysqli_stmt_close($stmt);
    die("Failed to start service deletion: " . mysqli_error($conn));
}

$deleteGalleryQuery = "
    DELETE FROM service_images
    WHERE service_id = ?
";
$deleteGalleryStmt = mysqli_prepare($conn, $deleteGalleryQuery);

if(!$deleteGalleryStmt){
    mysqli_rollback($conn);
    mysqli_stmt_close($stmt);
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($deleteGalleryStmt, "i", $serviceId);
if(!mysqli_stmt_execute($deleteGalleryStmt)){
    $galleryError = mysqli_stmt_error($deleteGalleryStmt);
    mysqli_stmt_close($deleteGalleryStmt);
    mysqli_rollback($conn);
    mysqli_stmt_close($stmt);
    die("Failed to delete additional service image records: " . $galleryError);
}
mysqli_stmt_close($deleteGalleryStmt);

if(!mysqli_stmt_execute($stmt)){
    $deleteError = mysqli_stmt_error($stmt);
    mysqli_rollback($conn);
    mysqli_stmt_close($stmt);
    die("Failed to delete service: " . $deleteError);
}

if(!mysqli_commit($conn)){
    $deleteError = mysqli_error($conn);
    mysqli_rollback($conn);
    mysqli_stmt_close($stmt);
    die("Failed to commit service deletion: " . $deleteError);
}


mysqli_stmt_close($stmt);


    // DELETE SERVICE IMAGE

    if(!empty($service["image"])){

        $imagePath = __DIR__ . "/" . $service["image"];


        if(file_exists($imagePath)){

            unlink($imagePath);

        }

    }

    if(!empty($service["demo_video"])){

        $videoPath = __DIR__ . "/" . $service["demo_video"];

        if(file_exists($videoPath)){

            unlink($videoPath);

        }

    }

    foreach($serviceImages as $serviceImage){
        if(!empty($serviceImage["image_path"])){
            $galleryImagePath = __DIR__ . "/" . $serviceImage["image_path"];
            if(file_exists($galleryImagePath)){
                unlink($galleryImagePath);
            }
        }
    }

    // RETURN TO SERVICES PAGE

    header("Location: services.php");
    exit();


?>
