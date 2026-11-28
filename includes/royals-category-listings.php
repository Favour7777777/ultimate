<?php

if(
    ($_GET["tier"] ?? "") !== "Royals" ||
    !isset($_GET["category_id"])
){
    return;
}

$royalsCategoryId = (int)$_GET["category_id"];

if($royalsCategoryId <= 0){
    http_response_code(404);
    exit("Invalid Royals category.");
}

require_once __DIR__ . "/../config.php";

$categoryQuery = "
    SELECT
        id,
        title,
        page_link
    FROM categories
    WHERE id = ?
    LIMIT 1
";

$categoryStmt = mysqli_prepare($conn, $categoryQuery);

if(!$categoryStmt){
    die("Failed to prepare Royals category query: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($categoryStmt, "i", $royalsCategoryId);

if(!mysqli_stmt_execute($categoryStmt)){
    die("Failed to load Royals category: " . mysqli_stmt_error($categoryStmt));
}

$categoryResult = mysqli_stmt_get_result($categoryStmt);
$royalsCategory = $categoryResult
    ? mysqli_fetch_assoc($categoryResult)
    : null;

mysqli_stmt_close($categoryStmt);

if(!$royalsCategory){
    http_response_code(404);
    exit("Royals category not found.");
}

$projectRoot = realpath(__DIR__ . "/..");
$configuredPath = parse_url($royalsCategory["page_link"], PHP_URL_PATH);
$categoryPage = $projectRoot !== false && $configuredPath
    ? realpath(
        $projectRoot
        . DIRECTORY_SEPARATOR
        . str_replace("/", DIRECTORY_SEPARATOR, $configuredPath)
    )
    : false;
$currentPage = realpath($_SERVER["SCRIPT_FILENAME"] ?? "");

if(
    $categoryPage === false ||
    $currentPage === false ||
    strtolower($categoryPage) !== strtolower($currentPage)
){
    http_response_code(404);
    exit("Royals category does not match this website.");
}

$productQuery = "
    SELECT
        id,
        product_name,
        description,
        price,
        discount_price,
        image,
        is_priority_listing
    FROM products
    WHERE category_id = ?
        AND tier = 'Royals'
        AND status = 'Active'
        AND approval_status = 'Approved'
        AND availability_status = 'Available'
        AND stock_quantity > 0
    ORDER BY is_priority_listing DESC, created_at DESC
";

$productStmt = mysqli_prepare($conn, $productQuery);

if(!$productStmt){
    die("Failed to prepare Royals products query: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($productStmt, "i", $royalsCategoryId);

if(!mysqli_stmt_execute($productStmt)){
    die("Failed to load Royals products: " . mysqli_stmt_error($productStmt));
}

$productResult = mysqli_stmt_get_result($productStmt);

if(!$productResult){
    die("Failed to read Royals products: " . mysqli_stmt_error($productStmt));
}

$serviceQuery = "
    SELECT
        service_name,
        description,
        price,
        discount_price,
        duration,
        image,
        is_priority_listing
    FROM services
    WHERE category_id = ?
        AND tier = 'Royals'
        AND status = 'Active'
        AND approval_status = 'Approved'
        AND availability_status = 'Available'
    ORDER BY is_priority_listing DESC, created_at DESC
";

$serviceStmt = mysqli_prepare($conn, $serviceQuery);

if(!$serviceStmt){
    die("Failed to prepare Royals services query: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($serviceStmt, "i", $royalsCategoryId);

if(!mysqli_stmt_execute($serviceStmt)){
    die("Failed to load Royals services: " . mysqli_stmt_error($serviceStmt));
}

$serviceResult = mysqli_stmt_get_result($serviceStmt);

if(!$serviceResult){
    die("Failed to read Royals services: " . mysqli_stmt_error($serviceStmt));
}

?>

<link rel="stylesheet" href="../Royals/royals-listings.css">

<section class="royals-listings" aria-labelledby="royals-listings-title">
    <div class="royals-listings-heading">
        <span>ROYALS COLLECTION</span>
        <h2 id="royals-listings-title">
            <?= htmlspecialchars($royalsCategory["title"], ENT_QUOTES, "UTF-8"); ?>
            <span>Royals</span>
        </h2>
        <p>Approved, available products and services selected for the Royals tier.</p>
    </div>

    <section class="royals-listings-group" aria-labelledby="royals-products-title">
        <div class="royals-listings-group-heading">
            <h3 id="royals-products-title">Products</h3>
            <span><?= (int)mysqli_num_rows($productResult); ?> available</span>
        </div>

        <?php if(mysqli_num_rows($productResult) > 0): ?>
            <div class="royals-listings-grid">
                <?php while($product = mysqli_fetch_assoc($productResult)): ?>
                    <a
                        class="royals-listing-card"
                        href="../product-details.php?id=<?= (int)$product["id"]; ?>"
                    >
                        <?php if(!empty($product["image"])): ?>
                            <img
                                src="../admin/<?= htmlspecialchars($product["image"], ENT_QUOTES, "UTF-8"); ?>"
                                alt="<?= htmlspecialchars($product["product_name"], ENT_QUOTES, "UTF-8"); ?>"
                                loading="lazy"
                            >
                        <?php endif; ?>
                        <div class="royals-listing-content">
                            <?php if((int) $product["is_priority_listing"] === 1): ?>
                                <span class="gem-priority-badge"><i class="fa-solid fa-gem"></i> Priority Listing</span>
                            <?php endif; ?>
                            <h4><?= htmlspecialchars($product["product_name"], ENT_QUOTES, "UTF-8"); ?></h4>
                            <p><?= htmlspecialchars($product["description"], ENT_QUOTES, "UTF-8"); ?></p>
                            <strong>
                                <?php if((float)$product["discount_price"] > 0): ?>
                                    ₦<?= number_format((float)$product["discount_price"], 2); ?>
                                    <del>₦<?= number_format((float)$product["price"], 2); ?></del>
                                <?php else: ?>
                                    ₦<?= number_format((float)$product["price"], 2); ?>
                                <?php endif; ?>
                            </strong>
                        </div>
                    </a>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <p class="royals-listings-empty">No approved, available Royals products in this category yet.</p>
        <?php endif; ?>
    </section>

    <section class="royals-listings-group" aria-labelledby="royals-services-title">
        <div class="royals-listings-group-heading">
            <h3 id="royals-services-title">Services</h3>
            <span><?= (int)mysqli_num_rows($serviceResult); ?> available</span>
        </div>

        <?php if(mysqli_num_rows($serviceResult) > 0): ?>
            <div class="royals-listings-grid">
                <?php while($service = mysqli_fetch_assoc($serviceResult)): ?>
                    <article class="royals-listing-card">
                        <?php if(!empty($service["image"])): ?>
                            <img
                                src="../admin/<?= htmlspecialchars($service["image"], ENT_QUOTES, "UTF-8"); ?>"
                                alt="<?= htmlspecialchars($service["service_name"], ENT_QUOTES, "UTF-8"); ?>"
                                loading="lazy"
                            >
                        <?php endif; ?>
                        <div class="royals-listing-content">
                            <?php if((int) $service["is_priority_listing"] === 1): ?>
                                <span class="gem-priority-badge"><i class="fa-solid fa-gem"></i> Priority Listing</span>
                            <?php endif; ?>
                            <h4><?= htmlspecialchars($service["service_name"], ENT_QUOTES, "UTF-8"); ?></h4>
                            <p><?= htmlspecialchars($service["description"], ENT_QUOTES, "UTF-8"); ?></p>
                            <strong>
                                <?php if((float)$service["discount_price"] > 0): ?>
                                    ₦<?= number_format((float)$service["discount_price"], 2); ?>
                                    <del>₦<?= number_format((float)$service["price"], 2); ?></del>
                                <?php else: ?>
                                    ₦<?= number_format((float)$service["price"], 2); ?>
                                <?php endif; ?>
                                <?php if(!empty($service["duration"])): ?>
                                    <small><?= htmlspecialchars($service["duration"], ENT_QUOTES, "UTF-8"); ?></small>
                                <?php endif; ?>
                            </strong>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <p class="royals-listings-empty">No approved, available Royals services in this category yet.</p>
        <?php endif; ?>
    </section>
</section>

<?php
mysqli_stmt_close($productStmt);
mysqli_stmt_close($serviceStmt);
?>
