<?php

session_start();

require_once "../config.php";
require_once "includes/gem-functions.php";

$vendor = ultimateRequireApprovedVendor($conn);
$currentPage = "gem-packages";
$vendorId = (int) $vendor["id"];
$balance = ultimateGemWalletBalance($conn, $vendorId);

$result = mysqli_query(
    $conn,
    "SELECT id, package_key, name, gem_amount, price_ngn, reference_usd
     FROM gem_packages
     WHERE is_active = 1
     ORDER BY sort_order ASC, id ASC"
);
if(!$result){
    error_log("Unable to load Promotional Gems packages: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load Gem packages.");
}
$packages = mysqli_fetch_all($result, MYSQLI_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Promotional Gems | Ultimate Vendor Center</title>
    <link rel="stylesheet" href="css/includes.css">
    <link rel="stylesheet" href="css/gems.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
</head>
<body>
<div class="vendor-layout">
    <?php include "includes/sidebar.php"; ?>
    <main class="vendor-main">
        <?php include "includes/topbar.php"; ?>
        <section class="gems-page">
            <?php ultimateGemRenderFlash(); ?>
            <header class="gems-hero">
                <div>
                    <span class="gem-eyebrow">PROMOTIONAL GEMS</span>
                    <h2>Give your listings priority</h2>
                    <p>Purchase Promotional Gems to highlight eligible product and service listings. Every promotion uses one Gem.</p>
                </div>
                <span class="gem-balance-pill"><i class="fa-solid fa-gem"></i> <?= number_format($balance); ?> Gems</span>
            </header>

            <?php if(empty($packages)): ?>
                <div class="gem-empty"><i class="fa-solid fa-gem"></i>Gem packages are temporarily unavailable. Please check back soon.</div>
            <?php else: ?>
                <div class="gem-package-grid">
                    <?php foreach($packages as $index => $package): ?>
                        <article class="gem-package-card <?= $package["package_key"] === "growth" ? "is-featured" : ""; ?>">
                            <span class="gem-package-name"><?= ultimateGemEscape($package["name"]); ?> package</span>
                            <div class="gem-package-amount">
                                <?= number_format((int) $package["gem_amount"]); ?>
                                <small>Gems</small>
                            </div>
                            <p class="gem-package-description">
                                <?= $package["package_key"] === "starter"
                                    ? "A simple way to put a listing in the spotlight."
                                    : ($package["package_key"] === "growth"
                                        ? "Extra Gems to help more of your catalogue stand out."
                                        : "The largest package for vendors ready to promote more listings."); ?>
                            </p>
                            <div class="gem-package-price">
                                ₦<?= number_format((float) $package["price_ngn"], 2); ?>
                                <small>Approximately $<?= number_format((float) $package["reference_usd"], 2); ?> · reference only</small>
                            </div>
                            <ul class="gem-package-features">
                                <li><i class="fa-solid fa-check"></i> Priority placement for eligible listings</li>
                                <li><i class="fa-solid fa-check"></i> One Gem per listing promotion</li>
                            </ul>
                            <a class="gem-primary-button" href="gem-checkout.php?package_id=<?= (int) $package["id"]; ?>">
                                <i class="fa-solid fa-gem"></i> Purchase package
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="gem-panel">
                <span class="gem-eyebrow">PAYMENT &amp; VERIFICATION</span>
                <h3>Pay in naira, then submit your receipt</h3>
                <p class="gem-panel-copy">Naira is the payable currency. Dollar values are estimates for reference only. Gems are added to your wallet only after an administrator verifies the payment.</p>
                <div class="gem-form-actions gem-actions-spaced">
                    <a class="gem-secondary-button" href="gem-wallet.php"><i class="fa-solid fa-wallet"></i> Open Gem wallet</a>
                    <a class="gem-secondary-button" href="gem-transactions.php"><i class="fa-solid fa-clock-rotate-left"></i> Transaction history</a>
                </div>
            </div>
        </section>
        <?php include "includes/footer.php"; ?>
    </main>
</div>
<script src="js/gems.js"></script>
</body>
</html>
