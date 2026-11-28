<?php

session_start();

require_once "../config.php";
require_once "includes/gem-functions.php";

$vendor = ultimateRequireApprovedVendor($conn);
$currentPage = "products";
$csrfToken = ultimateVendorListingCsrfToken();
$gemCsrfToken = ultimateGemCsrfToken();
$flash = $_SESSION["vendor_listing_flash"] ?? null;
unset($_SESSION["vendor_listing_flash"]);

$categoryResult = mysqli_query($conn, "SELECT id, title FROM categories ORDER BY title ASC");
if(!$categoryResult){
    error_log("Unable to load product categories: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load product categories.");
}
$categories = mysqli_fetch_all($categoryResult, MYSQLI_ASSOC);

$subcategoryResult = mysqli_query(
    $conn,
    "SELECT id, category_id, name FROM product_subcategories ORDER BY name ASC"
);
if(!$subcategoryResult){
    error_log("Unable to load product subcategories: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load product subcategories.");
}
$subcategories = mysqli_fetch_all($subcategoryResult, MYSQLI_ASSOC);

$productStmt = mysqli_prepare(
    $conn,
    "SELECT id, product_name, tier, price, discount_price, image, status,
            approval_status, admin_review_comment, availability_status, created_at,
            is_priority_listing,
            (SELECT status FROM gem_listing_promotions lp
             WHERE lp.listing_type = 'product' AND lp.listing_id = products.id
             ORDER BY lp.id DESC LIMIT 1) AS promotion_status
     FROM products
     WHERE vendor_id = ?
     ORDER BY created_at DESC, id DESC"
);
if(!$productStmt){
    error_log("Unable to prepare vendor product list: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load your products.");
}

$vendorId = (int) $vendor["id"];
mysqli_stmt_bind_param($productStmt, "i", $vendorId);
if(!mysqli_stmt_execute($productStmt)){
    error_log("Unable to load vendor products: " . mysqli_stmt_error($productStmt));
    mysqli_stmt_close($productStmt);
    http_response_code(500);
    exit("Unable to load your products.");
}
$products = mysqli_fetch_all(mysqli_stmt_get_result($productStmt), MYSQLI_ASSOC);
mysqli_stmt_close($productStmt);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Products | Ultimate Vendor Center</title>
    <link rel="stylesheet" href="css/includes.css">
    <link rel="stylesheet" href="css/listings.css">
    <link rel="stylesheet" href="css/gems.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
</head>
<body>
<div class="vendor-layout">
    <?php include "includes/sidebar.php"; ?>
    <main class="vendor-main">
        <?php include "includes/topbar.php"; ?>
        <section class="vendor-listings-content">
            <header class="listing-page-header">
                <div>
                    <span class="listing-eyebrow">MARKETPLACE CATALOGUE</span>
                    <h2>My Products</h2>
                    <p>Submit a product for review and track its publication and availability status.</p>
                </div>
                <?php if((int) $vendor["is_verified"] === 1): ?>
                    <span class="listing-verified"><i class="fa-solid fa-circle-check"></i> Verified Seller</span>
                <?php endif; ?>
            </header>

            <?php if(is_array($flash) && isset($flash["message"])): ?>
                <div class="listing-flash <?= ($flash["type"] ?? "") === "success" ? "is-success" : "is-error"; ?>" role="status">
                    <?= ultimateVendorListingEscape($flash["message"]); ?>
                </div>
            <?php endif; ?>
            <?php ultimateGemRenderFlash(); ?>

            <section class="listing-panel">
                <div class="listing-panel-heading">
                    <div>
                        <span class="listing-eyebrow">NEW LISTING</span>
                        <h3>Product details</h3>
                    </div>
                    <span class="listing-review-note"><i class="fa-regular fa-clock"></i> Admin approval required</span>
                </div>

                <form action="submit-product.php" method="POST" enctype="multipart/form-data" class="listing-form" data-tier-recommendation="product">
                    <input type="hidden" name="csrf_token" value="<?= ultimateVendorListingEscape($csrfToken); ?>">

                    <label class="listing-field">
                        <span>Product name</span>
                        <input type="text" name="product_name" maxlength="255" required>
                    </label>

                    <label class="listing-field">
                        <span>Category</span>
                        <select id="product-category" name="category_id" required>
                            <option value="">Select a category</option>
                            <?php foreach($categories as $category): ?>
                                <option value="<?= (int) $category["id"]; ?>"><?= ultimateVendorListingEscape($category["title"]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="listing-field">
                        <span>Subcategory</span>
                        <select id="product-subcategory" name="subcategory_id" data-subcategory-for="product-category" aria-describedby="product-subcategory-status" required>
                            <option value="">Select a category first</option>
                            <?php foreach($subcategories as $subcategory): ?>
                                <option value="<?= (int) $subcategory["id"]; ?>" data-category-id="<?= (int) $subcategory["category_id"]; ?>">
                                    <?= ultimateVendorListingEscape($subcategory["name"]); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small id="product-subcategory-status" data-subcategory-status role="status">Choose a category to see its subcategories.</small>
                    </label>

                    <label class="listing-field">
                        <span>Marketplace tier</span>
                        <select name="tier" required>
                            <option value="">Select a tier</option>
                            <option value="Essentials">Essentials</option>
                            <option value="Royals">Royals</option>
                        </select>
                    </label>

                    <div class="listing-tier-recommendation listing-field-wide" data-tier-recommendation-card hidden aria-live="polite">
                        <div class="listing-tier-recommendation-icon">
                            <i class="fa-solid fa-wand-magic-sparkles"></i>
                        </div>
                        <div class="listing-tier-recommendation-content">
                            <span class="listing-tier-recommendation-label">ULTIMATE CLASSIFICATION ENGINE</span>
                            <h4 data-tier-recommendation-title>Checking recommendation...</h4>
                            <p data-tier-recommendation-message>Your recommendation will appear here.</p>
                        </div>
                    </div>

                    <label class="listing-field">
                        <span>Price</span>
                        <input type="number" name="price" min="0" max="9999999999.99" step="0.01" required>
                    </label>

                    <label class="listing-field">
                        <span>Discount price <small>Optional</small></span>
                        <input type="number" name="discount_price" min="0" max="9999999999.99" step="0.01">
                    </label>

                    <label class="listing-field">
                        <span>Stock quantity</span>
                        <input type="number" name="stock_quantity" min="0" step="1" value="0" required>
                    </label>

                    <label class="listing-field">
                        <span>Condition</span>
                        <select name="product_condition" required>
                            <option value="New">New</option>
                            <option value="Used">Used</option>
                        </select>
                    </label>

                    <label class="listing-field">
                        <span>Brand <small>Optional</small></span>
                        <input type="text" name="brand" maxlength="100">
                    </label>

                    <label class="listing-field listing-field-wide">
                        <span>Description</span>
                        <textarea name="description" rows="5" required></textarea>
                    </label>

                    <label class="listing-field listing-field-wide">
                        <span>Specifications <small>Optional</small></span>
                        <textarea name="specifications" rows="4"></textarea>
                    </label>

                    <label class="listing-field">
                        <span>Main image <small>Required · JPG, PNG, WEBP, GIF · 5 MB max</small></span>
                        <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" required>
                    </label>

                    <label class="listing-field">
                        <span>Gallery images <small>Optional · 5 MB each</small></span>
                        <input type="file" name="additional_images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
                    </label>

                    <label class="listing-field listing-field-wide">
                        <span>Demo video <small>Optional · MP4, WEBM, MOV · 50 MB max</small></span>
                        <input type="file" name="demo_video" accept="video/mp4,video/webm,video/quicktime">
                    </label>

                    <div class="listing-form-footer listing-field-wide">
                        <p>New listings are active and available but remain unpublished until an administrator approves them. This applies to all vendors.</p>
                        <button type="submit" class="listing-submit"><i class="fa-solid fa-paper-plane"></i> Submit product</button>
                    </div>
                </form>
            </section>

            <section class="listing-panel">
                <div class="listing-panel-heading">
                    <div>
                        <span class="listing-eyebrow">YOUR CATALOGUE</span>
                        <h3>Submitted products</h3>
                    </div>
                    <span class="listing-count"><?= count($products); ?> total</span>
                </div>

                <?php if(empty($products)): ?>
                    <div class="listing-empty">
                        <i class="fa-solid fa-box-open"></i>
                        <h4>No products submitted yet</h4>
                        <p>Your submitted products and review statuses will appear here.</p>
                    </div>
                <?php else: ?>
                    <div class="vendor-listing-grid">
                        <?php foreach($products as $product): ?>
                            <article class="vendor-listing-card">
                                <img class="vendor-listing-image" src="../admin/<?= ultimateVendorListingEscape($product["image"]); ?>" alt="">
                                <div class="vendor-listing-copy">
                                    <div class="vendor-listing-title">
                                        <h4><?= ultimateVendorListingEscape($product["product_name"]); ?></h4>
                                        <span class="listing-tier"><?= ultimateVendorListingEscape($product["tier"]); ?></span>
                                    </div>
                                    <?php if((int) $product["is_priority_listing"] === 1): ?>
                                        <span class="gem-priority-tag"><i class="fa-solid fa-gem"></i> Priority Listing</span>
                                    <?php endif; ?>
                                    <p class="vendor-listing-price">₦<?= number_format((float) $product["price"], 2); ?></p>
                                    <div class="listing-statuses">
                                        <span class="listing-status status-<?= strtolower(ultimateVendorListingEscape($product["approval_status"] ?? "pending")); ?>">
                                            Review: <?= ultimateVendorListingEscape($product["approval_status"] ?? "Pending"); ?>
                                        </span>
                                        <span class="listing-status status-<?= strtolower(ultimateVendorListingEscape($product["status"])); ?>">
                                            Publication: <?= ultimateVendorListingEscape($product["status"]); ?>
                                        </span>
                                        <span class="listing-status status-<?= strtolower(ultimateVendorListingEscape($product["availability_status"] ?? "unavailable")); ?>">
                                            Availability: <?= ultimateVendorListingEscape($product["availability_status"] ?? "Unavailable"); ?>
                                        </span>
                                    </div>
                                    <?php if(!empty($product["admin_review_comment"])): ?>
                                        <div class="listing-review-comment">
                                            <strong>Admin comment</strong>
                                            <p><?= nl2br(ultimateVendorListingEscape($product["admin_review_comment"])); ?></p>
                                        </div>
                                    <?php endif; ?>
                                    <?php if(
                                        $product["approval_status"] === "Approved"
                                        && $product["status"] === "Active"
                                        && $product["availability_status"] === "Available"
                                    ): ?>
                                        <a class="listing-public-link" href="../product-details.php?id=<?= (int) $product["id"]; ?>">View published product <i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                                    <?php endif; ?>
                                    <?php if(
                                        (int) $product["is_priority_listing"] !== 1
                                        && ($product["promotion_status"] ?? "") !== "Pending"
                                        && $product["status"] === "Active"
                                        && in_array($product["approval_status"], ["Pending", "Approved"], true)
                                    ): ?>
                                        <form class="gem-promotion-form" action="promote-listing.php" method="POST" data-gem-confirmation data-confirmation-message="Submit this product for Priority Listing approval? No Gem will be deducted until an admin approves it.">
                                            <input type="hidden" name="csrf_token" value="<?= ultimateGemEscape($gemCsrfToken); ?>">
                                            <input type="hidden" name="listing_type" value="product">
                                            <input type="hidden" name="listing_id" value="<?= (int) $product["id"]; ?>">
                                            <button class="gem-primary-button" type="submit"><i class="fa-solid fa-gem"></i> Request Priority Promotion · 1 Gem</button>
                                        </form>
                                    <?php elseif(($product["promotion_status"] ?? "") === "Pending"): ?>
                                        <span class="listing-status status-pending"><i class="fa-solid fa-clock"></i> Promotion Pending Admin Approval</span>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </section>
        <?php include "includes/footer.php"; ?>
    </main>
</div>
<dialog class="gem-modal" id="gem-confirmation-dialog" aria-labelledby="gem-confirmation-title">
    <h3 id="gem-confirmation-title">Confirm listing promotion</h3>
    <p data-gem-confirmation-copy></p>
    <div class="gem-modal-actions">
        <button class="gem-secondary-button" type="button" data-gem-cancel>Cancel</button>
        <button class="gem-primary-button" type="button" data-gem-confirm>Promote</button>
    </div>
</dialog>
<script src="js/listings.js"></script>
<script src="js/gems.js"></script>
</body>
</html>
