<?php
session_start();
require_once "config.php";

$product = null;
$productImages = [];
$productId = filter_var(
    $_GET["id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if($productId === false || $productId === null){
    http_response_code(404);
}else{
    $productQuery = "
        SELECT
            products.id,
            products.product_name,
            products.description,
            products.price,
            products.discount_price,
            products.stock_quantity,
            products.image,
            products.demo_video,
            products.product_condition,
            products.brand,
            products.specifications,
            products.tier,
            categories.title AS category_name
        FROM products
        INNER JOIN categories ON categories.id = products.category_id
        WHERE products.id = ?
            AND products.status = 'Active'
            AND (
                products.approval_status = 'Approved'
                OR (products.approval_status = 'Pending' AND products.vendor_id IS NULL)
            )
            AND products.availability_status = 'Available'
            AND (products.tier <> 'Royals' OR products.stock_quantity > 0)
        LIMIT 1
    ";
    $productStmt = mysqli_prepare($conn, $productQuery);

    if(!$productStmt){
        http_response_code(500);
        die("Unable to prepare the product details query.");
    }

    mysqli_stmt_bind_param($productStmt, "i", $productId);

    if(!mysqli_stmt_execute($productStmt)){
        mysqli_stmt_close($productStmt);
        http_response_code(500);
        die("Unable to load product details.");
    }

    $productResult = mysqli_stmt_get_result($productStmt);

    if(!$productResult){
        mysqli_stmt_close($productStmt);
        http_response_code(500);
        die("Unable to read product details.");
    }

    $product = mysqli_fetch_assoc($productResult);
    mysqli_stmt_close($productStmt);

    if(!$product){
        http_response_code(404);
    }else{
        $imagesQuery = "
            SELECT image_path
            FROM product_images
            WHERE product_id = ?
            ORDER BY sort_order ASC
        ";
        $imagesStmt = mysqli_prepare($conn, $imagesQuery);

        if(!$imagesStmt){
            http_response_code(500);
            die("Unable to prepare the product image query.");
        }

        mysqli_stmt_bind_param($imagesStmt, "i", $productId);

        if(!mysqli_stmt_execute($imagesStmt)){
            mysqli_stmt_close($imagesStmt);
            http_response_code(500);
            die("Unable to load product images.");
        }

        $imagesResult = mysqli_stmt_get_result($imagesStmt);

        if(!$imagesResult){
            mysqli_stmt_close($imagesStmt);
            http_response_code(500);
            die("Unable to read product images.");
        }

        $productImages = mysqli_fetch_all($imagesResult, MYSQLI_ASSOC);
        mysqli_stmt_close($imagesStmt);
    }
}

$pageTitle = $product
    ? $product["product_name"] . " | Ultimate"
    : "Product unavailable | Ultimate";
$mainImage = $product ? trim((string) $product["image"]) : "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8"); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="styles.css">
    <style>
        .product-details-page{
            width:min(1240px,100%);
            margin:0 auto;
            padding:125px 32px 90px;
            color:#f7f3fa;
        }
        .product-details-breadcrumb{
            display:flex;
            flex-wrap:wrap;
            gap:9px;
            align-items:center;
            margin-bottom:22px;
            color:#a99daf;
            font-size:13px;
        }
        .product-details-breadcrumb a{color:#c9a4ec;text-decoration:none}
        .product-details-breadcrumb a:hover{color:#fff}
        .product-details-layout{
            display:grid;
            grid-template-columns:minmax(0,1.08fr) minmax(0,.92fr);
            gap:clamp(28px,5vw,64px);
            align-items:start;
        }
        .product-gallery,.product-information,.reviews-placeholder{
            border:1px solid rgba(205,165,240,.13);
            border-radius:24px;
            background:linear-gradient(145deg,rgba(30,23,37,.97),rgba(15,13,18,.98));
            box-shadow:0 22px 60px rgba(0,0,0,.32),0 0 45px rgba(135,61,190,.08);
        }
        .product-gallery{padding:20px}
        .product-main-image{
            display:flex;
            align-items:center;
            justify-content:center;
            min-height:clamp(300px,45vw,560px);
            overflow:hidden;
            border-radius:17px;
            background:radial-gradient(ellipse at center,rgba(131,78,158,.17),rgba(10,9,12,.8) 70%);
        }
        .product-main-image img{
            display:block;
            width:100%;
            max-height:560px;
            aspect-ratio:1/1;
            object-fit:contain;
        }
        .product-main-image-empty{
            display:grid;
            min-height:340px;
            width:100%;
            place-items:center;
            color:#8d7b97;
            font-size:48px;
        }
        .product-thumbnails{
            display:flex;
            gap:12px;
            overflow-x:auto;
            padding:16px 2px 3px;
        }
        .product-thumbnail{
            flex:0 0 76px;
            width:76px;
            height:76px;
            padding:4px;
            overflow:hidden;
            border:1px solid rgba(255,255,255,.12);
            border-radius:12px;
            background:#17131b;
            cursor:pointer;
            transition:border-color .2s,box-shadow .2s;
        }
        .product-thumbnail:hover,.product-thumbnail.is-active{
            border-color:#bc78ef;
            box-shadow:0 0 0 2px rgba(176,104,224,.2);
        }
        .product-thumbnail img{width:100%;height:100%;object-fit:cover;border-radius:8px}
        .product-information{padding:clamp(24px,4vw,42px)}
        .product-eyebrow{
            display:flex;
            flex-wrap:wrap;
            gap:9px;
            margin-bottom:17px;
        }
        .product-pill{
            display:inline-flex;
            align-items:center;
            gap:7px;
            padding:7px 11px;
            border:1px solid rgba(201,160,226,.22);
            border-radius:30px;
            background:rgba(153,91,191,.1);
            color:#d8b7ed;
            font-size:11px;
            font-weight:600;
        }
        .product-information h1{
            margin:0 0 18px;
            color:#fff;
            font-size:clamp(27px,3.2vw,42px);
            line-height:1.2;
            letter-spacing:-.7px;
        }
        .product-detail-price{
            display:flex;
            flex-wrap:wrap;
            align-items:baseline;
            gap:13px;
            margin-bottom:25px;
        }
        .product-detail-price strong{color:#d09aff;font-size:clamp(28px,3.3vw,38px);font-weight:700}
        .product-detail-price del{color:#857b8c;font-size:17px}
        .product-detail-description{
            margin-bottom:27px;
            color:#c6bdca;
            font-size:15px;
            line-height:1.85;
            white-space:pre-line;
        }
        .product-facts{
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:12px;
            margin:0;
        }
        .product-fact{
            min-width:0;
            padding:15px;
            border:1px solid rgba(255,255,255,.07);
            border-radius:14px;
            background:rgba(255,255,255,.025);
        }
        .product-fact dt{
            margin-bottom:6px;
            color:#95899b;
            font-size:11px;
            letter-spacing:.6px;
            text-transform:uppercase;
        }
        .product-fact dd{
            margin:0;
            overflow-wrap:anywhere;
            color:#f2eaf7;
            font-size:14px;
            font-weight:500;
        }
        .product-specifications,.product-demo-video{margin-top:28px}
        .product-information h2{
            margin:0 0 12px;
            color:#fff;
            font-size:18px;
        }
        .product-specifications p{color:#c6bdca;font-size:14px;line-height:1.8;white-space:pre-line}
        .product-demo-video video{
            display:block;
            width:100%;
            max-height:360px;
            border-radius:14px;
            background:#000;
        }
        .reviews-placeholder{
            margin-top:36px;
            padding:30px;
            text-align:center;
        }
        .reviews-placeholder .review-stars{margin-bottom:12px;color:#c990f2;font-size:20px;letter-spacing:5px}
        .reviews-placeholder h2{margin:0 0 8px;color:#fff;font-size:21px}
        .reviews-placeholder p{margin:0;color:#a99daf;font-size:14px}
        .product-unavailable{
            max-width:680px;
            margin:70px auto;
            padding:54px 28px;
            border:1px solid rgba(205,165,240,.15);
            border-radius:24px;
            background:linear-gradient(145deg,#201829,#100e13);
            text-align:center;
            box-shadow:0 20px 60px rgba(0,0,0,.3);
        }
        .product-unavailable i{margin-bottom:18px;color:#b875e4;font-size:42px}
        .product-unavailable h1{margin:0 0 10px;color:#fff;font-size:28px}
        .product-unavailable p{margin:0 auto 24px;color:#b8adbf;line-height:1.7}
        .product-back-link{
            display:inline-flex;
            gap:9px;
            align-items:center;
            padding:12px 20px;
            border-radius:30px;
            background:linear-gradient(135deg,#7b35ad,#a45bd4);
            color:#fff;
            font-weight:600;
            text-decoration:none;
        }
        @media(max-width:850px){
            .product-details-page{padding:110px 22px 70px}
            .product-details-layout{grid-template-columns:minmax(0,1fr);gap:22px}
            .product-main-image{min-height:min(72vw,520px)}
        }
        @media(max-width:520px){
            .product-details-page{padding:100px 14px 50px}
            .product-gallery{padding:12px;border-radius:18px}
            .product-information{padding:23px 18px;border-radius:18px}
            .product-main-image{min-height:78vw}
            .product-thumbnail{flex-basis:64px;width:64px;height:64px}
            .product-facts{gap:9px}
            .product-fact{padding:12px}
            .reviews-placeholder{padding:24px 17px}
        }
    </style>
</head>
<body>
<?php include "includes/navbar.php"; ?>

<main class="product-details-page">
    <?php if(!$product): ?>
        <section class="product-unavailable" aria-labelledby="unavailable-title">
            <i class="fa-solid fa-box-open" aria-hidden="true"></i>
            <h1 id="unavailable-title">Product unavailable</h1>
            <p>This product may have been removed or is no longer available to the public.</p>
            <a class="product-back-link" href="view-products-categories.php">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                Browse products
            </a>
        </section>
    <?php else: ?>
        <nav class="product-details-breadcrumb" aria-label="Breadcrumb">
            <a href="index.php">Home</a>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            <a href="view-products-categories.php">Products</a>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            <span><?= htmlspecialchars($product["category_name"], ENT_QUOTES, "UTF-8"); ?></span>
        </nav>

        <section class="product-details-layout" aria-labelledby="product-title">
            <div class="product-gallery">
                <div class="product-main-image">
                    <?php if($mainImage !== ""): ?>
                        <img
                            id="product-main-image"
                            src="admin/<?= htmlspecialchars($mainImage, ENT_QUOTES, "UTF-8"); ?>"
                            alt="<?= htmlspecialchars($product["product_name"], ENT_QUOTES, "UTF-8"); ?>"
                        >
                    <?php else: ?>
                        <div class="product-main-image-empty" aria-label="No product image">
                            <i class="fa-regular fa-image" aria-hidden="true"></i>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if($mainImage !== "" || !empty($productImages)): ?>
                    <div class="product-thumbnails" aria-label="Product image gallery">
                        <?php if($mainImage !== ""): ?>
                            <button
                                class="product-thumbnail is-active"
                                type="button"
                                data-image="admin/<?= htmlspecialchars($mainImage, ENT_QUOTES, "UTF-8"); ?>"
                                data-alt="<?= htmlspecialchars($product["product_name"], ENT_QUOTES, "UTF-8"); ?>"
                                aria-label="Show main product image"
                                aria-pressed="true"
                            >
                                <img src="admin/<?= htmlspecialchars($mainImage, ENT_QUOTES, "UTF-8"); ?>" alt="">
                            </button>
                        <?php endif; ?>
                        <?php foreach($productImages as $index => $productImage): ?>
                            <button
                                class="product-thumbnail"
                                type="button"
                                data-image="admin/<?= htmlspecialchars($productImage["image_path"], ENT_QUOTES, "UTF-8"); ?>"
                                data-alt="<?= htmlspecialchars($product["product_name"] . " image " . ($index + 2), ENT_QUOTES, "UTF-8"); ?>"
                                aria-label="Show product image <?= $index + 2; ?>"
                                aria-pressed="false"
                            >
                                <img
                                    src="admin/<?= htmlspecialchars($productImage["image_path"], ENT_QUOTES, "UTF-8"); ?>"
                                    alt=""
                                    loading="lazy"
                                >
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="product-information">
                <div class="product-eyebrow">
                    <span class="product-pill"><?= htmlspecialchars($product["category_name"], ENT_QUOTES, "UTF-8"); ?></span>
                    <span class="product-pill"><?= htmlspecialchars($product["tier"], ENT_QUOTES, "UTF-8"); ?> tier</span>
                    <?php if(!empty($product["product_condition"])): ?>
                        <span class="product-pill"><?= htmlspecialchars($product["product_condition"], ENT_QUOTES, "UTF-8"); ?></span>
                    <?php endif; ?>
                </div>

                <h1 id="product-title"><?= htmlspecialchars($product["product_name"], ENT_QUOTES, "UTF-8"); ?></h1>

                <div class="product-detail-price">
                    <?php if((float)$product["discount_price"] > 0): ?>
                        <strong>$<?= number_format((float)$product["discount_price"], 2); ?></strong>
                        <del>$<?= number_format((float)$product["price"], 2); ?></del>
                    <?php else: ?>
                        <strong>$<?= number_format((float)$product["price"], 2); ?></strong>
                    <?php endif; ?>
                </div>

                <p class="product-detail-description"><?= htmlspecialchars($product["description"], ENT_QUOTES, "UTF-8"); ?></p>

                <dl class="product-facts">
                    <div class="product-fact">
                        <dt>Brand</dt>
                        <dd><?= !empty($product["brand"]) ? htmlspecialchars($product["brand"], ENT_QUOTES, "UTF-8") : "Not specified"; ?></dd>
                    </div>
                    <div class="product-fact">
                        <dt>Condition</dt>
                        <dd><?= !empty($product["product_condition"]) ? htmlspecialchars($product["product_condition"], ENT_QUOTES, "UTF-8") : "Not specified"; ?></dd>
                    </div>
                    <div class="product-fact">
                        <dt>Stock</dt>
                        <dd><?= (int)$product["stock_quantity"]; ?> available</dd>
                    </div>
                    <div class="product-fact">
                        <dt>Availability</dt>
                        <dd><?= (int)$product["stock_quantity"] > 0 ? "In stock" : "Out of stock"; ?></dd>
                    </div>
                </dl>

                <?php if(!empty($product["specifications"])): ?>
                    <section class="product-specifications" aria-labelledby="specifications-title">
                        <h2 id="specifications-title">Specifications</h2>
                        <p><?= htmlspecialchars($product["specifications"], ENT_QUOTES, "UTF-8"); ?></p>
                    </section>
                <?php endif; ?>

                <?php if(!empty($product["demo_video"])): ?>
                    <section class="product-demo-video" aria-labelledby="demo-video-title">
                        <h2 id="demo-video-title">Product demo</h2>
                        <video controls preload="metadata">
                            <source src="admin/<?= htmlspecialchars($product["demo_video"], ENT_QUOTES, "UTF-8"); ?>">
                            Your browser does not support video playback.
                        </video>
                    </section>
                <?php endif; ?>
            </div>
        </section>

        <section class="reviews-placeholder" aria-labelledby="reviews-title">
            <div class="review-stars" aria-hidden="true">
                <i class="fa-regular fa-star"></i>
                <i class="fa-regular fa-star"></i>
                <i class="fa-regular fa-star"></i>
                <i class="fa-regular fa-star"></i>
                <i class="fa-regular fa-star"></i>
            </div>
            <h2 id="reviews-title">Ratings &amp; reviews</h2>
            <p>Customer ratings and reviews will appear here.</p>
        </section>
    <?php endif; ?>
</main>

<?php include "includes/footer.php"; ?>
<script src="main.js"></script>
<script>
document.querySelectorAll(".product-thumbnail").forEach(function(thumbnail){
    thumbnail.addEventListener("click", function(){
        const mainImage = document.getElementById("product-main-image");
        if(!mainImage){
            return;
        }

        mainImage.src = thumbnail.dataset.image;
        mainImage.alt = thumbnail.dataset.alt || "";
        document.querySelectorAll(".product-thumbnail").forEach(function(item){
            const active = item === thumbnail;
            item.classList.toggle("is-active", active);
            item.setAttribute("aria-pressed", active ? "true" : "false");
        });
    });
});
</script>
</body>
</html>
