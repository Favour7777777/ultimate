<?php
require_once "config.php";

$vendorsQuery = "
    SELECT
        vendors.id,
        vendors.store_name,
        vendors.store_description,
        vendors.business_address,
        vendors.is_verified,
        vendors.created_at,
        categories.title AS category_name,
        users.profile_image
    FROM vendors
    INNER JOIN users
        ON vendors.user_id = users.id
    LEFT JOIN categories
        ON vendors.category_id = categories.id
    WHERE vendors.status = 'Approved'
    ORDER BY vendors.created_at DESC
";

$vendorsResult = mysqli_query($conn, $vendorsQuery);

if(!$vendorsResult){
    die("Failed to load vendors: " . mysqli_error($conn));
}

$vendors = [];
while($vendor = mysqli_fetch_assoc($vendorsResult)){
    $vendors[] = $vendor;
}

function escapeVendorText($value){
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Vendors | Ultimate</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="vendors.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
</head>
<body>
<?php include "includes/navbar.php"; ?>

<main class="vendors-directory">
    <header class="vendors-directory-header">
        <p class="vendors-directory-eyebrow">Ultimate Marketplace</p>
        <h1>Meet our vendors</h1>
        <p>Explore the businesses behind the products and services on Ultimate.</p>
    </header>

    <?php if(!empty($vendors)): ?>
        <section class="vendors-directory-grid" aria-label="All approved vendors">
            <?php foreach($vendors as $vendor): ?>
                <article class="vendor-directory-card">
                    <div class="vendor-directory-image">
                        <?php if(!empty($vendor["profile_image"])): ?>
                            <img
                                src="<?= escapeVendorText($vendor["profile_image"]); ?>"
                                alt="<?= escapeVendorText($vendor["store_name"]); ?> profile"
                            >
                        <?php else: ?>
                            <span class="vendor-directory-image-fallback" aria-hidden="true">
                                <i class="fa-solid fa-store"></i>
                            </span>
                        <?php endif; ?>

                        <?php if((int)$vendor["is_verified"] === 1): ?>
                            <span class="vendor-directory-verified">
                                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                Verified
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="vendor-directory-details">
                        <p class="vendor-directory-category">
                            <?= escapeVendorText($vendor["category_name"] ?? "Marketplace vendor"); ?>
                        </p>
                        <h2><?= escapeVendorText($vendor["store_name"]); ?></h2>
                        <?php if(!empty($vendor["business_address"])): ?>
                            <p class="vendor-directory-location">
                                <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                                <?= escapeVendorText($vendor["business_address"]); ?>
                            </p>
                        <?php endif; ?>
                        <?php if(!empty($vendor["store_description"])): ?>
                            <p class="vendor-directory-description">
                                <?= escapeVendorText($vendor["store_description"]); ?>
                            </p>
                        <?php endif; ?>

                        <a
                            class="vendor-directory-visit"
                            href="vendor-store.php?id=<?= (int)$vendor["id"]; ?>"
                            aria-label="Visit <?= escapeVendorText($vendor["store_name"]); ?>"
                        >
                            Visit vendor
                            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php else: ?>
        <section class="vendors-directory-empty">
            <i class="fa-solid fa-store-slash" aria-hidden="true"></i>
            <h2>No vendors to show yet</h2>
            <p>Approved vendors will appear here as they join the marketplace.</p>
            <a href="index.php">Back to home</a>
        </section>
    <?php endif; ?>
</main>

<?php include "includes/footer.php"; ?>
<script src="main.js"></script>
</body>
</html>
