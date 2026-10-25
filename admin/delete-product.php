
<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once "../config.php";


/*
|--------------------------------------------------------------------------
| Check Product ID
|--------------------------------------------------------------------------
*/

if(!isset($_GET["id"]) || !is_numeric($_GET["id"])){
    header("Location: products.php");
    exit();
}

$productId = (int) $_GET["id"];


/*
|--------------------------------------------------------------------------
| Find Product
|--------------------------------------------------------------------------
| We first get the image name so we can remove the
| physical image file after deleting the database record.
|--------------------------------------------------------------------------
*/

$selectQuery = "
    SELECT image, demo_video
    FROM products
    WHERE id = ?
";

$stmt = mysqli_prepare($conn, $selectQuery);

if(!$stmt){
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "i", $productId);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$product = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if(!$product){
    header("Location: products.php");
    exit();
}

$gallerySelectQuery = "
    SELECT image_path
    FROM product_images
    WHERE product_id = ?
";
$gallerySelectStmt = mysqli_prepare($conn, $gallerySelectQuery);

if(!$gallerySelectStmt){
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($gallerySelectStmt, "i", $productId);
$gallerySelectSucceeded = mysqli_stmt_execute($gallerySelectStmt);
if(!$gallerySelectSucceeded){
    $gallerySelectError = mysqli_stmt_error($gallerySelectStmt);
    mysqli_stmt_close($gallerySelectStmt);
    die("Failed to load additional product images: " . $gallerySelectError);
}
$galleryResult = mysqli_stmt_get_result($gallerySelectStmt);
$productImages = mysqli_fetch_all($galleryResult, MYSQLI_ASSOC);
mysqli_stmt_close($gallerySelectStmt);


/*
|--------------------------------------------------------------------------
| Delete Product From Database
|--------------------------------------------------------------------------
*/

$deleteQuery = "
    DELETE FROM products
    WHERE id = ?
";

$stmt = mysqli_prepare($conn, $deleteQuery);

if(!$stmt){
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "i", $productId);

if(!mysqli_begin_transaction($conn)){
    mysqli_stmt_close($stmt);
    die("Failed to start product deletion: " . mysqli_error($conn));
}

$deleteGalleryQuery = "
    DELETE FROM product_images
    WHERE product_id = ?
";
$deleteGalleryStmt = mysqli_prepare($conn, $deleteGalleryQuery);

if(!$deleteGalleryStmt){
    mysqli_rollback($conn);
    mysqli_stmt_close($stmt);
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($deleteGalleryStmt, "i", $productId);

if(!mysqli_stmt_execute($deleteGalleryStmt)){
    $galleryDeleteError = mysqli_stmt_error($deleteGalleryStmt);
    mysqli_stmt_close($deleteGalleryStmt);
    mysqli_rollback($conn);
    mysqli_stmt_close($stmt);
    die("Failed to delete additional product images: " . $galleryDeleteError);
}

mysqli_stmt_close($deleteGalleryStmt);

if(!mysqli_stmt_execute($stmt)){
    $deleteError = mysqli_stmt_error($stmt);
    mysqli_rollback($conn);
    mysqli_stmt_close($stmt);
    die("Failed to delete product: " . $deleteError);
}

if(!mysqli_commit($conn)){
    $deleteError = mysqli_error($conn);
    mysqli_rollback($conn);
    mysqli_stmt_close($stmt);
    die("Failed to commit product deletion: " . $deleteError);
}

/*
    |--------------------------------------------------------------------------
    | Delete Product Image
    |--------------------------------------------------------------------------
    */

    if(!empty($product["image"])){

        $imagePath = __DIR__ . "/" . $product["image"];

        if(file_exists($imagePath)){
            unlink($imagePath);
        }
    }

    if(!empty($product["demo_video"])){

        $videoPath = __DIR__ . "/" . $product["demo_video"];

        if(file_exists($videoPath)){
            unlink($videoPath);
        }
    }

    foreach($productImages as $productImage){
        if(!empty($productImage["image_path"])){
            $galleryImagePath = __DIR__ . "/" . $productImage["image_path"];

            if(file_exists($galleryImagePath)){
                unlink($galleryImagePath);
            }
        }
    }

    mysqli_stmt_close($stmt);

    /*
    |--------------------------------------------------------------------------
    | Return To Products Page
    |--------------------------------------------------------------------------
    */

    header("Location: products.php");
    exit();

?>
