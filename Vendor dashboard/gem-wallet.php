<?php

session_start();

require_once "../config.php";
require_once "includes/gem-functions.php";

$vendor = ultimateRequireApprovedVendor($conn);
$currentPage = "gem-wallet";
$vendorId = (int) $vendor["id"];
$balance = ultimateGemWalletBalance($conn, $vendorId);

$paymentsStmt = mysqli_prepare(
    $conn,
    "SELECT id, package_name_snapshot, gem_amount, amount_ngn, status,
            rejection_reason, submitted_at
     FROM gem_payments
     WHERE vendor_id = ?
     ORDER BY submitted_at DESC, id DESC
     LIMIT 5"
);
if(!$paymentsStmt){
    error_log("Unable to prepare vendor Gem payment history: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load Gem payment history.");
}
mysqli_stmt_bind_param($paymentsStmt, "i", $vendorId);
if(!mysqli_stmt_execute($paymentsStmt)){
    error_log("Unable to load vendor Gem payment history: " . mysqli_stmt_error($paymentsStmt));
    mysqli_stmt_close($paymentsStmt);
    http_response_code(500);
    exit("Unable to load Gem payment history.");
}
$payments = mysqli_fetch_all(mysqli_stmt_get_result($paymentsStmt), MYSQLI_ASSOC);
mysqli_stmt_close($paymentsStmt);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gem Wallet | Ultimate Vendor Center</title>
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
                    <span class="gem-eyebrow">YOUR PROMOTIONAL GEMS</span>
                    <h2>Gem wallet</h2>
                    <p>Use Gems to promote eligible products and services. Pending payment requests are not included in your balance.</p>
                </div>
                <span class="gem-balance-pill"><i class="fa-solid fa-gem"></i> <?= number_format($balance); ?> Gems available</span>
            </header>

            <section class="gem-panel">
                <div class="gem-panel-header">
                    <div>
                        <span class="gem-eyebrow">WALLET BALANCE</span>
                        <h3><?= number_format($balance); ?> Promotional Gems</h3>
                        <p class="gem-panel-copy">Only administrator-approved purchases and completed listing promotions appear in wallet history.</p>
                    </div>
                    <div class="gem-form-actions">
                        <a class="gem-primary-button" href="gem-packages.php"><i class="fa-solid fa-plus"></i> Purchase Gems</a>
                        <a class="gem-secondary-button" href="gem-transactions.php"><i class="fa-solid fa-clock-rotate-left"></i> Transaction history</a>
                    </div>
                </div>
            </section>

            <section class="gem-panel">
                <div class="gem-panel-header">
                    <div>
                        <span class="gem-eyebrow">PAYMENT STATUS</span>
                        <h3>Recent Gem package requests</h3>
                    </div>
                    <a class="gem-secondary-button" href="gem-notifications.php"><i class="fa-regular fa-bell"></i> Payment updates</a>
                </div>
                <?php if(empty($payments)): ?>
                    <div class="gem-empty"><i class="fa-regular fa-credit-card"></i>No Gem payment requests yet.</div>
                <?php else: ?>
                    <div class="gem-table-wrap">
                        <table class="gem-table">
                            <thead><tr><th>Request</th><th>Package</th><th>Amount</th><th>Status</th><th>Submitted</th></tr></thead>
                            <tbody>
                            <?php foreach($payments as $payment): ?>
                                <?php $statusClass = strtolower((string) $payment["status"]); ?>
                                <tr>
                                    <td>#<?= (int) $payment["id"]; ?></td>
                                    <td><?= ultimateGemEscape($payment["package_name_snapshot"]); ?> · <?= number_format((int) $payment["gem_amount"]); ?> Gems</td>
                                    <td>₦<?= number_format((float) $payment["amount_ngn"], 2); ?></td>
                                    <td><span class="gem-status is-<?= ultimateGemEscape($statusClass); ?>"><?= ultimateGemEscape($payment["status"]); ?></span>
                                        <?php if($payment["status"] === "Rejected" && !empty($payment["rejection_reason"])): ?>
                                            <div class="gem-small-note"><?= ultimateGemEscape($payment["rejection_reason"]); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= ultimateGemEscape(date("M j, Y · g:i A", strtotime((string) $payment["submitted_at"]))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </section>
        <?php include "includes/footer.php"; ?>
    </main>
</div>
<script src="js/gems.js"></script>
</body>
</html>
