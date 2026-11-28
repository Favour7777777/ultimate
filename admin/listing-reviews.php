<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once "../config.php";

if(
    !isset($_SESSION["listing_review_csrf_token"])
    || !is_string($_SESSION["listing_review_csrf_token"])
){
    $_SESSION["listing_review_csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["listing_review_csrf_token"];
$promotionOnly = isset($_GET["promotion_only"]) && $_GET["promotion_only"] === "1";
$currentPage = $promotionOnly ? "priority-approvals" : "listing-reviews";
$pageTitle = $promotionOnly ? "Priority Approvals" : "Listing Reviews";
$flash = $_SESSION["admin_listing_review_flash"] ?? null;
unset($_SESSION["admin_listing_review_flash"]);

$vendorIdFilter = null;
if(array_key_exists("vendor_id", $_GET)){
    $vendorIdFilter = filter_var(
        is_scalar($_GET["vendor_id"]) ? $_GET["vendor_id"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($vendorIdFilter === false){
        http_response_code(400);
        exit("Invalid vendor filter.");
    }
    $vendorIdFilter = (int) $vendorIdFilter;
}

$statusFilter = $_GET["approval_status"] ?? ($vendorIdFilter === null ? "Pending" : "All");
if(
    !is_string($statusFilter)
    || !in_array($statusFilter, ["All", "Pending", "Approved", "Rejected"], true)
){
    http_response_code(400);
    exit("Invalid listing status filter.");
}
if(array_key_exists("promotion_only", $_GET) && !$promotionOnly){
    http_response_code(400);
    exit("Invalid priority promotion filter.");
}
if($promotionOnly){
    $statusFilter = "Pending";
}

$vendorName = null;
if($vendorIdFilter !== null){
    $vendorStmt = mysqli_prepare($conn, "SELECT store_name FROM vendors WHERE id = ? LIMIT 1");
    if(!$vendorStmt){
        error_log("Unable to prepare vendor listing review lookup: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to load vendor listings.");
    }
    mysqli_stmt_bind_param($vendorStmt, "i", $vendorIdFilter);
    if(!mysqli_stmt_execute($vendorStmt)){
        error_log("Unable to load vendor for listing review: " . mysqli_stmt_error($vendorStmt));
        mysqli_stmt_close($vendorStmt);
        http_response_code(500);
        exit("Unable to load vendor listings.");
    }
    $vendorRecord = mysqli_fetch_assoc(mysqli_stmt_get_result($vendorStmt));
    mysqli_stmt_close($vendorStmt);
    if(!$vendorRecord){
        http_response_code(404);
        exit("Vendor not found.");
    }
    $vendorName = (string) $vendorRecord["store_name"];
}

$pageDescription = $promotionOnly
    ? "Review priority promotion requests separately from listing approvals"
    : ($vendorName === null
    ? "Review vendor-submitted products and services"
    : "Review all products and services submitted by " . $vendorName);

$vendorFilterValue = $vendorIdFilter ?? 0;
$promotionOnlyValue = $promotionOnly ? 1 : 0;
$productQuery = "
    SELECT
        p.id,
        p.vendor_id,
        p.product_name AS listing_name,
        p.description,
        p.price,
        p.discount_price,
        p.stock_quantity,
        p.product_condition,
        p.tier,
        p.is_priority_listing,
        p.brand,
        p.specifications,
        p.image,
        p.demo_video,
        p.status,
        p.availability_status,
        p.approval_status,
        p.admin_review_comment,
        p.created_at,
        (SELECT lp.status FROM gem_listing_promotions lp
         WHERE lp.listing_type = 'product' AND lp.listing_id = p.id
         LIMIT 1) AS promotion_status,
        v.store_name,
        v.is_verified,
        c.title AS category_name,
        sc.name AS subcategory_name
    FROM products p
    INNER JOIN vendors v ON v.id = p.vendor_id
    INNER JOIN categories c ON c.id = p.category_id
    LEFT JOIN product_subcategories sc
        ON sc.id = p.subcategory_id AND sc.category_id = p.category_id
    WHERE p.vendor_id IS NOT NULL
      AND (? = 0 OR p.vendor_id = ?)
      AND (
        ? = 'All'
        OR p.approval_status = ?
        OR (? = 'Pending' AND EXISTS (
            SELECT 1 FROM gem_listing_promotions lp
            WHERE lp.listing_type = 'product'
              AND lp.listing_id = p.id
              AND lp.status = 'Pending'
        ))
      )
      AND (? = 0 OR EXISTS (
        SELECT 1 FROM gem_listing_promotions lp
        WHERE lp.listing_type = 'product'
          AND lp.listing_id = p.id
          AND lp.status = 'Pending'
      ))
    ORDER BY p.created_at ASC, p.id ASC
";
$productStmt = mysqli_prepare($conn, $productQuery);
if(!$productStmt){
    error_log("Unable to prepare vendor products for review: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load vendor products.");
}
mysqli_stmt_bind_param(
    $productStmt,
    "iisssi",
    $vendorFilterValue,
    $vendorFilterValue,
    $statusFilter,
    $statusFilter,
    $statusFilter,
    $promotionOnlyValue
);
if(!mysqli_stmt_execute($productStmt)){
    error_log("Unable to load vendor products for review: " . mysqli_stmt_error($productStmt));
    mysqli_stmt_close($productStmt);
    http_response_code(500);
    exit("Unable to load vendor products.");
}
$products = mysqli_fetch_all(mysqli_stmt_get_result($productStmt), MYSQLI_ASSOC);
mysqli_stmt_close($productStmt);

$serviceQuery = "
    SELECT
        s.id,
        s.vendor_id,
        s.service_name AS listing_name,
        s.description,
        s.price,
        s.discount_price,
        s.duration,
        s.tier,
        s.is_priority_listing,
        s.service_type,
        s.image,
        s.demo_video,
        s.status,
        s.availability_status,
        s.approval_status,
        s.admin_review_comment,
        s.created_at,
        (SELECT lp.status FROM gem_listing_promotions lp
         WHERE lp.listing_type = 'service' AND lp.listing_id = s.id
         LIMIT 1) AS promotion_status,
        v.store_name,
        v.is_verified,
        c.title AS category_name,
        sc.name AS subcategory_name
    FROM services s
    INNER JOIN vendors v ON v.id = s.vendor_id
    INNER JOIN categories c ON c.id = s.category_id
    LEFT JOIN service_subcategories sc
        ON sc.id = s.subcategory_id AND sc.category_id = s.category_id
    WHERE s.vendor_id IS NOT NULL
      AND (? = 0 OR s.vendor_id = ?)
      AND (
        ? = 'All'
        OR s.approval_status = ?
        OR (? = 'Pending' AND EXISTS (
            SELECT 1 FROM gem_listing_promotions lp
            WHERE lp.listing_type = 'service'
              AND lp.listing_id = s.id
              AND lp.status = 'Pending'
        ))
      )
      AND (? = 0 OR EXISTS (
        SELECT 1 FROM gem_listing_promotions lp
        WHERE lp.listing_type = 'service'
          AND lp.listing_id = s.id
          AND lp.status = 'Pending'
      ))
    ORDER BY s.created_at ASC, s.id ASC
";
$serviceStmt = mysqli_prepare($conn, $serviceQuery);
if(!$serviceStmt){
    error_log("Unable to prepare vendor services for review: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load vendor services.");
}
mysqli_stmt_bind_param(
    $serviceStmt,
    "iisssi",
    $vendorFilterValue,
    $vendorFilterValue,
    $statusFilter,
    $statusFilter,
    $statusFilter,
    $promotionOnlyValue
);
if(!mysqli_stmt_execute($serviceStmt)){
    error_log("Unable to load vendor services for review: " . mysqli_stmt_error($serviceStmt));
    mysqli_stmt_close($serviceStmt);
    http_response_code(500);
    exit("Unable to load vendor services.");
}
$services = mysqli_fetch_all(mysqli_stmt_get_result($serviceStmt), MYSQLI_ASSOC);
mysqli_stmt_close($serviceStmt);

$statusFilters = [
    "All" => "All listings",
    "Pending" => "Pending",
    "Approved" => "Approved",
    "Rejected" => "Rejected"
];

$loadGallery = static function(string $type, int $listingId) use ($conn): array {
    $table = $type === "product" ? "product_images" : "service_images";
    $foreignKey = $type === "product" ? "product_id" : "service_id";
    $query = "SELECT image_path FROM " . $table . " WHERE " . $foreignKey . " = ? ORDER BY sort_order ASC, id ASC";
    $stmt = mysqli_prepare($conn, $query);
    if(!$stmt){
        error_log("Unable to prepare listing gallery lookup: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to load listing images.");
    }

    mysqli_stmt_bind_param($stmt, "i", $listingId);
    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to load listing gallery: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        http_response_code(500);
        exit("Unable to load listing images.");
    }

    $images = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $images;
};

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8"); ?> | Ultimate Admin</title>
    <link rel="stylesheet" href="assets/css/admin.css">
    <link rel="stylesheet" href="assets/css/priority-listing.css">
    <link rel="stylesheet" href="assets/css/listing-reviews.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php include "includes/sidebar.php"; ?>
<main class="admin-main">
    <?php include "includes/topbar.php"; ?>
    <section class="admin-content listing-review-content">
        <?php if(is_array($flash) && isset($flash["message"])): ?>
            <div class="review-flash <?= ($flash["type"] ?? "") === "success" ? "is-success" : "is-error"; ?>" role="status">
                <?= htmlspecialchars((string) $flash["message"], ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <?php if($promotionOnly): ?>
            <a class="review-filter" href="listing-reviews.php">← Back to listing approvals</a>
        <?php else: ?>
            <nav class="review-filters" aria-label="Filter listings by approval status">
                <?php foreach($statusFilters as $statusValue => $statusLabel): ?>
                    <?php
                        $filterParameters = ["approval_status" => $statusValue];
                        if($vendorIdFilter !== null){
                            $filterParameters["vendor_id"] = $vendorIdFilter;
                        }
                    ?>
                    <a
                        class="review-filter <?= $statusFilter === $statusValue ? "is-active" : ""; ?>"
                        href="listing-reviews.php?<?= htmlspecialchars(http_build_query($filterParameters), ENT_QUOTES, "UTF-8"); ?>"
                        <?= $statusFilter === $statusValue ? 'aria-current="page"' : ""; ?>
                    ><?= htmlspecialchars($statusLabel, ENT_QUOTES, "UTF-8"); ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <section class="review-section">
            <div class="review-section-heading">
                <div>
                    <span class="review-eyebrow"><?= $promotionOnly ? "PRIORITY PROMOTIONS" : "PRODUCT MODERATION"; ?></span>
                    <h2><?= $promotionOnly ? "Product promotion requests" : ($statusFilter === "All" ? "Products" : htmlspecialchars($statusFilter, ENT_QUOTES, "UTF-8") . " products"); ?></h2>
                </div>
                <span class="review-count"><?= count($products); ?> listings</span>
            </div>

            <?php if(empty($products)): ?>
                <div class="review-empty"><?= $promotionOnly ? "No product promotion requests are awaiting approval." : "No vendor products match this status."; ?></div>
            <?php else: ?>
                <div class="review-grid">
                    <?php foreach($products as $product): ?>
                        <?php $gallery = $loadGallery("product", (int) $product["id"]); ?>
                        <article class="review-card">
                            <div class="review-media">
                                <?php if($product["image"] !== ""): ?>
                                    <img src="<?= htmlspecialchars((string) $product["image"], ENT_QUOTES, "UTF-8"); ?>" alt="">
                                <?php endif; ?>
                                <?php if(!empty($product["demo_video"])): ?>
                                    <a href="<?= htmlspecialchars((string) $product["demo_video"], ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener">View demo video</a>
                                <?php endif; ?>
                                <?php if(!empty($gallery)): ?>
                                    <div class="review-gallery">
                                        <?php foreach($gallery as $image): ?>
                                            <img src="<?= htmlspecialchars((string) $image["image_path"], ENT_QUOTES, "UTF-8"); ?>" alt="">
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="review-card-body">
                                <div class="review-card-title">
                                    <div>
                                        <span class="review-eyebrow">PRODUCT #<?= (int) $product["id"]; ?></span>
                                        <h3><?= htmlspecialchars((string) $product["listing_name"], ENT_QUOTES, "UTF-8"); ?></h3>
                                    </div>
                                    <div class="review-card-badges">
                                        <span class="review-approval-status status-<?= htmlspecialchars(strtolower((string) $product["approval_status"]), ENT_QUOTES, "UTF-8"); ?>">
                                            <?= htmlspecialchars((string) $product["approval_status"], ENT_QUOTES, "UTF-8"); ?>
                                        </span>
                                        <span class="review-tier"><?= htmlspecialchars((string) $product["tier"] ?? "", ENT_QUOTES, "UTF-8"); ?></span>
                                        <?php if((int) $product["is_priority_listing"] === 1): ?>
                                            <span class="priority-listing-badge"><i class="fa-solid fa-gem"></i> Priority</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="review-meta">
                                    <span><?= htmlspecialchars((string) $product["category_name"], ENT_QUOTES, "UTF-8"); ?><?= !empty($product["subcategory_name"]) ? " · " . htmlspecialchars((string) $product["subcategory_name"], ENT_QUOTES, "UTF-8") : ""; ?></span>
                                    <span>Vendor: <?= htmlspecialchars((string) $product["store_name"], ENT_QUOTES, "UTF-8"); ?>
                                        <?php if((int) $product["is_verified"] === 1): ?><b class="review-verified"><i class="fa-solid fa-circle-check"></i> Verified Seller</b><?php endif; ?>
                                    </span>
                                    <span>Submitted <?= htmlspecialchars(date("M j, Y", strtotime((string) $product["created_at"])), ENT_QUOTES, "UTF-8"); ?></span>
                                </div>
                                <p class="review-description"><?= nl2br(htmlspecialchars((string) $product["description"], ENT_QUOTES, "UTF-8")); ?></p>
                                <dl class="review-details">
                                    <div><dt>Price</dt><dd>₦<?= number_format((float) $product["price"], 2); ?></dd></div>
                                    <?php if($product["discount_price"] !== null): ?><div><dt>Discount</dt><dd>₦<?= number_format((float) $product["discount_price"], 2); ?></dd></div><?php endif; ?>
                                    <div><dt>Stock</dt><dd><?= (int) $product["stock_quantity"]; ?></dd></div>
                                    <div><dt>Condition</dt><dd><?= htmlspecialchars((string) $product["product_condition"], ENT_QUOTES, "UTF-8"); ?></dd></div>
                                    <?php if(!empty($product["brand"])): ?><div><dt>Brand</dt><dd><?= htmlspecialchars((string) $product["brand"], ENT_QUOTES, "UTF-8"); ?></dd></div><?php endif; ?>
                                    <div><dt>Tier</dt><dd><?= htmlspecialchars((string) $product["tier"], ENT_QUOTES, "UTF-8"); ?></dd></div>
                                    <div><dt>Publication</dt><dd><?= htmlspecialchars((string) $product["status"], ENT_QUOTES, "UTF-8"); ?></dd></div>
                                    <div><dt>Availability</dt><dd><?= htmlspecialchars((string) ($product["availability_status"] ?? "Unavailable"), ENT_QUOTES, "UTF-8"); ?></dd></div>
                                </dl>
                                <?php if(!empty($product["admin_review_comment"])): ?>
                                    <div class="review-admin-comment">
                                        <strong>Previous comment to vendor</strong>
                                        <p><?= nl2br(htmlspecialchars((string) $product["admin_review_comment"], ENT_QUOTES, "UTF-8")); ?></p>
                                    </div>
                                <?php endif; ?>
                                <?php if(!empty($product["specifications"])): ?>
                                    <details class="review-extra"><summary>Product specifications</summary><p><?= nl2br(htmlspecialchars((string) $product["specifications"], ENT_QUOTES, "UTF-8")); ?></p></details>
                                <?php endif; ?>
                                <?php
                                    $reviewType = "product";
                                    $reviewId = (int) $product["id"];
                                    if(!$promotionOnly && $product["approval_status"] === "Pending"){
                                        include __DIR__ . "/listing-review-actions.php";
                                    }
                                    if($promotionOnly && ($product["promotion_status"] ?? "") === "Pending"): ?>
                                        <form action="review-listing.php" method="POST" class="review-actions review-action-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8"); ?>">
                                            <input type="hidden" name="listing_type" value="product">
                                            <input type="hidden" name="listing_id" value="<?= (int) $product["id"]; ?>">
                                            <input type="hidden" name="return_approval_status" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, "UTF-8"); ?>">
                                            <input type="hidden" name="return_promotion_only" value="1">
                                            <?php if($vendorIdFilter !== null): ?>
                                                <input type="hidden" name="return_vendor_id" value="<?= (int) $vendorIdFilter; ?>">
                                            <?php endif; ?>
                                            <strong><i class="fa-solid fa-gem"></i> Priority promotion request</strong>
                                            <label class="review-comment-label">
                                                Comment for vendor <span>(optional)</span>
                                                <textarea name="admin_comment" maxlength="2000" rows="2" placeholder="Promotion review feedback"></textarea>
                                            </label>
                                            <button type="submit" class="review-action approve" name="decision" value="promotion_approve">
                                                <i class="fa-solid fa-check"></i> Approve &amp; Deduct 1 Gem
                                            </button>
                                            <button type="submit" class="review-action reject" name="decision" value="promotion_reject">
                                                <i class="fa-solid fa-xmark"></i> Reject Promotion
                                            </button>
                                        </form>
                                    <?php endif;
                                ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="review-section">
            <div class="review-section-heading">
                <div>
                    <span class="review-eyebrow"><?= $promotionOnly ? "PRIORITY PROMOTIONS" : "SERVICE MODERATION"; ?></span>
                    <h2><?= $promotionOnly ? "Service promotion requests" : ($statusFilter === "All" ? "Services" : htmlspecialchars($statusFilter, ENT_QUOTES, "UTF-8") . " services"); ?></h2>
                </div>
                <span class="review-count"><?= count($services); ?> listings</span>
            </div>

            <?php if(empty($services)): ?>
                <div class="review-empty"><?= $promotionOnly ? "No service promotion requests are awaiting approval." : "No vendor services match this status."; ?></div>
            <?php else: ?>
                <div class="review-grid">
                    <?php foreach($services as $service): ?>
                        <?php $gallery = $loadGallery("service", (int) $service["id"]); ?>
                        <article class="review-card">
                            <div class="review-media">
                                <?php if($service["image"] !== ""): ?>
                                    <img src="<?= htmlspecialchars((string) $service["image"], ENT_QUOTES, "UTF-8"); ?>" alt="">
                                <?php endif; ?>
                                <?php if(!empty($service["demo_video"])): ?>
                                    <a href="<?= htmlspecialchars((string) $service["demo_video"], ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener">View demo video</a>
                                <?php endif; ?>
                                <?php if(!empty($gallery)): ?>
                                    <div class="review-gallery">
                                        <?php foreach($gallery as $image): ?>
                                            <img src="<?= htmlspecialchars((string) $image["image_path"], ENT_QUOTES, "UTF-8"); ?>" alt="">
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="review-card-body">
                                <div class="review-card-title">
                                    <div>
                                        <span class="review-eyebrow">SERVICE #<?= (int) $service["id"]; ?></span>
                                        <h3><?= htmlspecialchars((string) $service["listing_name"], ENT_QUOTES, "UTF-8"); ?></h3>
                                    </div>
                                    <div class="review-card-badges">
                                        <span class="review-approval-status status-<?= htmlspecialchars(strtolower((string) $service["approval_status"]), ENT_QUOTES, "UTF-8"); ?>">
                                            <?= htmlspecialchars((string) $service["approval_status"], ENT_QUOTES, "UTF-8"); ?>
                                        </span>
                                        <span class="review-tier"><?= htmlspecialchars((string) $service["tier"] ?? "", ENT_QUOTES, "UTF-8"); ?></span>
                                        <?php if((int) $service["is_priority_listing"] === 1): ?>
                                            <span class="priority-listing-badge"><i class="fa-solid fa-gem"></i> Priority</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="review-meta">
                                    <span><?= htmlspecialchars((string) $service["category_name"], ENT_QUOTES, "UTF-8"); ?><?= !empty($service["subcategory_name"]) ? " · " . htmlspecialchars((string) $service["subcategory_name"], ENT_QUOTES, "UTF-8") : ""; ?></span>
                                    <span>Vendor: <?= htmlspecialchars((string) $service["store_name"], ENT_QUOTES, "UTF-8"); ?>
                                        <?php if((int) $service["is_verified"] === 1): ?><b class="review-verified"><i class="fa-solid fa-circle-check"></i> Verified Seller</b><?php endif; ?>
                                    </span>
                                    <span>Submitted <?= htmlspecialchars(date("M j, Y", strtotime((string) $service["created_at"])), ENT_QUOTES, "UTF-8"); ?></span>
                                </div>
                                <p class="review-description"><?= nl2br(htmlspecialchars((string) $service["description"], ENT_QUOTES, "UTF-8")); ?></p>
                                <dl class="review-details">
                                    <div><dt>Price</dt><dd>₦<?= number_format((float) $service["price"], 2); ?></dd></div>
                                    <?php if($service["discount_price"] !== null): ?><div><dt>Discount</dt><dd>₦<?= number_format((float) $service["discount_price"], 2); ?></dd></div><?php endif; ?>
                                    <?php if(!empty($service["duration"])): ?><div><dt>Duration</dt><dd><?= htmlspecialchars((string) $service["duration"], ENT_QUOTES, "UTF-8"); ?></dd></div><?php endif; ?>
                                    <div><dt>Service type</dt><dd><?= htmlspecialchars((string) $service["service_type"], ENT_QUOTES, "UTF-8"); ?></dd></div>
                                    <div><dt>Tier</dt><dd><?= htmlspecialchars((string) $service["tier"], ENT_QUOTES, "UTF-8"); ?></dd></div>
                                    <div><dt>Publication</dt><dd><?= htmlspecialchars((string) $service["status"], ENT_QUOTES, "UTF-8"); ?></dd></div>
                                    <div><dt>Availability</dt><dd><?= htmlspecialchars((string) ($service["availability_status"] ?? "Unavailable"), ENT_QUOTES, "UTF-8"); ?></dd></div>
                                </dl>
                                <?php if(!empty($service["admin_review_comment"])): ?>
                                    <div class="review-admin-comment">
                                        <strong>Previous comment to vendor</strong>
                                        <p><?= nl2br(htmlspecialchars((string) $service["admin_review_comment"], ENT_QUOTES, "UTF-8")); ?></p>
                                    </div>
                                <?php endif; ?>
                                <?php
                                    $reviewType = "service";
                                    $reviewId = (int) $service["id"];
                                    if(!$promotionOnly && $service["approval_status"] === "Pending"){
                                        include __DIR__ . "/listing-review-actions.php";
                                    }
                                    if($promotionOnly && ($service["promotion_status"] ?? "") === "Pending"): ?>
                                        <form action="review-listing.php" method="POST" class="review-actions review-action-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8"); ?>">
                                            <input type="hidden" name="listing_type" value="service">
                                            <input type="hidden" name="listing_id" value="<?= (int) $service["id"]; ?>">
                                            <input type="hidden" name="return_approval_status" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, "UTF-8"); ?>">
                                            <input type="hidden" name="return_promotion_only" value="1">
                                            <?php if($vendorIdFilter !== null): ?>
                                                <input type="hidden" name="return_vendor_id" value="<?= (int) $vendorIdFilter; ?>">
                                            <?php endif; ?>
                                            <strong><i class="fa-solid fa-gem"></i> Priority promotion request</strong>
                                            <label class="review-comment-label">
                                                Comment for vendor <span>(optional)</span>
                                                <textarea name="admin_comment" maxlength="2000" rows="2" placeholder="Promotion review feedback"></textarea>
                                            </label>
                                            <button type="submit" class="review-action approve" name="decision" value="promotion_approve">
                                                <i class="fa-solid fa-check"></i> Approve &amp; Deduct 1 Gem
                                            </button>
                                            <button type="submit" class="review-action reject" name="decision" value="promotion_reject">
                                                <i class="fa-solid fa-xmark"></i> Reject Promotion
                                            </button>
                                        </form>
                                    <?php endif;
                                ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </section>
    <?php include "includes/footer.php"; ?>
</main>
<script src="assets/js/admin.js"></script>
</body>
</html>
