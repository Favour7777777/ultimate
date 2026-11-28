<?php

session_start();

require_once "../config.php";
require_once "includes/gem-functions.php";

$vendor = ultimateRequireApprovedVendor($conn);
$currentPage = "gem-packages";
$packageId = filter_var(
    is_scalar($_GET["package_id"] ?? null) ? $_GET["package_id"] : null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if($packageId === false){
    http_response_code(400);
    exit("Select a valid Gem package.");
}

$packageStmt = mysqli_prepare(
    $conn,
    "SELECT id, package_key, name, gem_amount, price_ngn, reference_usd
     FROM gem_packages
     WHERE id = ? AND is_active = 1
     LIMIT 1"
);
if(!$packageStmt){
    error_log("Unable to prepare Gem package checkout: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load the selected Gem package.");
}

$packageId = (int) $packageId;
mysqli_stmt_bind_param($packageStmt, "i", $packageId);
if(!mysqli_stmt_execute($packageStmt)){
    error_log("Unable to load Gem package checkout: " . mysqli_stmt_error($packageStmt));
    mysqli_stmt_close($packageStmt);
    http_response_code(500);
    exit("Unable to load the selected Gem package.");
}
$package = mysqli_fetch_assoc(mysqli_stmt_get_result($packageStmt));
mysqli_stmt_close($packageStmt);

if(!$package){
    http_response_code(404);
    exit("The selected Gem package is unavailable.");
}

$submissionKey = bin2hex(random_bytes(32));
$csrfToken = ultimateGemCsrfToken();
$balance = ultimateGemWalletBalance($conn, (int) $vendor["id"]);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gem Package Payment | Ultimate Vendor Center</title>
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
                    <span class="gem-eyebrow">SECURE MANUAL PAYMENT</span>
                    <h2><?= ultimateGemEscape($package["name"]); ?> Gem package</h2>
                    <p>Transfer the exact naira amount below to the Ultimate OPay account. Submit the transaction reference and receipt for administrator verification.</p>
                </div>
                <span class="gem-balance-pill"><i class="fa-solid fa-gem"></i> <?= number_format($balance); ?> Gems</span>
            </header>

            <section class="gem-panel">
                <div class="gem-panel-header">
                    <div>
                        <span class="gem-eyebrow">PACKAGE SUMMARY</span>
                        <h3>Your selected package</h3>
                    </div>
                    <a class="gem-secondary-button" href="gem-packages.php">Change package</a>
                </div>
                <div class="gem-summary-grid">
                    <div class="gem-summary-item"><span>Package</span><strong><?= ultimateGemEscape($package["name"]); ?></strong></div>
                    <div class="gem-summary-item"><span>Gems</span><strong><?= number_format((int) $package["gem_amount"]); ?></strong></div>
                    <div class="gem-summary-item"><span>Amount payable</span><strong>₦<?= number_format((float) $package["price_ngn"], 2); ?></strong></div>
                </div>
                <p class="gem-small-note">Approx. $<?= number_format((float) $package["reference_usd"], 2); ?> reference value only; this does not change the naira amount due.</p>

                <div class="gem-transfer-details" aria-label="OPay transfer instructions">
                    <div class="gem-transfer-detail"><span>Bank / platform</span><strong>OPay</strong></div>
                    <div class="gem-transfer-detail"><span>Account number</span><strong>9068687656</strong></div>
                    <div class="gem-transfer-detail"><span>Account name</span><strong>Favour Oyinyechi Raymond</strong></div>
                </div>
                <p class="gem-small-note">Your wallet will not be credited until an administrator confirms your payment.</p>
                <a class="gem-primary-button" href="#payment-form"><i class="fa-solid fa-arrow-down"></i> Make payment &amp; submit receipt</a>
            </section>

            <section class="gem-panel" id="payment-form">
                <div class="gem-panel-header">
                    <div>
                        <span class="gem-eyebrow">PAYMENT RECEIPT</span>
                        <h3>Submit for verification</h3>
                    </div>
                </div>
                <form id="gem-payment-form" class="gem-form" action="submit-gem-payment.php" method="POST" enctype="multipart/form-data" data-gem-confirmation data-confirmation-message="Submit this payment for administrator verification? Your Gem balance will remain unchanged until it is approved.">
                    <input type="hidden" name="csrf_token" value="<?= ultimateGemEscape($csrfToken); ?>">
                    <input type="hidden" name="submission_key" value="<?= ultimateGemEscape($submissionKey); ?>">
                    <input type="hidden" name="package_id" value="<?= (int) $package["id"]; ?>">
                    <div class="gem-summary-grid">
                        <div class="gem-summary-item"><span>Confirm package</span><strong><?= ultimateGemEscape($package["name"]); ?></strong></div>
                        <div class="gem-summary-item"><span>Gems requested</span><strong><?= number_format((int) $package["gem_amount"]); ?></strong></div>
                        <div class="gem-summary-item"><span>Amount paid</span><strong>₦<?= number_format((float) $package["price_ngn"], 2); ?></strong></div>
                    </div>
                    <label class="gem-form-field">
                        Payment reference / transaction details
                        <input type="text" name="transaction_reference" maxlength="191" autocomplete="off" required>
                    </label>
                    <label class="gem-form-field">
                        Payment receipt <span class="gem-small-note">JPG, PNG, WEBP, or PDF · 5 MB maximum</span>
                        <input type="file" name="receipt" accept="image/jpeg,image/png,image/webp,application/pdf" required>
                    </label>
                    <div class="gem-form-actions">
                        <button class="gem-primary-button" type="submit"><i class="fa-solid fa-paper-plane"></i> Submit payment for review</button>
                        <a class="gem-secondary-button" href="gem-wallet.php">Cancel</a>
                    </div>
                </form>
            </section>
        </section>
        <?php include "includes/footer.php"; ?>
    </main>
</div>
<dialog class="gem-modal" id="gem-confirmation-dialog" aria-labelledby="gem-confirmation-title">
    <h3 id="gem-confirmation-title">Confirm payment submission</h3>
    <p data-gem-confirmation-copy></p>
    <div class="gem-modal-actions">
        <button class="gem-secondary-button" type="button" data-gem-cancel>Go back</button>
        <button class="gem-primary-button" type="button" data-gem-confirm>Submit</button>
    </div>
</dialog>
<script src="js/gems.js"></script>
</body>
</html>
