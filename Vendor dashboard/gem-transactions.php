<?php

session_start();

require_once "../config.php";
require_once "includes/gem-functions.php";

$vendor = ultimateRequireApprovedVendor($conn);
$currentPage = "gem-transactions";
$vendorId = (int) $vendor["id"];
$balance = ultimateGemWalletBalance($conn, $vendorId);
$perPage = 20;
$page = filter_var(
    is_scalar($_GET["page"] ?? null) ? $_GET["page"] : 1,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
if($page === false){
    $page = 1;
}

$countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM gem_transactions WHERE vendor_id = ?");
if(!$countStmt){
    error_log("Unable to prepare Gem transaction count: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load Gem transaction history.");
}
mysqli_stmt_bind_param($countStmt, "i", $vendorId);
if(!mysqli_stmt_execute($countStmt)){
    error_log("Unable to count Gem transactions: " . mysqli_stmt_error($countStmt));
    mysqli_stmt_close($countStmt);
    http_response_code(500);
    exit("Unable to load Gem transaction history.");
}
$countRow = mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt));
mysqli_stmt_close($countStmt);
$totalRows = (int) ($countRow["total"] ?? 0);
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min((int) $page, $totalPages);
$offset = ($page - 1) * $perPage;

$transactionsStmt = mysqli_prepare(
    $conn,
    "SELECT id, payment_id, transaction_type, listing_type, listing_id,
            gems_delta, status, description, created_at
     FROM gem_transactions
     WHERE vendor_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT ? OFFSET ?"
);
if(!$transactionsStmt){
    error_log("Unable to prepare Gem transaction history: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load Gem transaction history.");
}
mysqli_stmt_bind_param($transactionsStmt, "iii", $vendorId, $perPage, $offset);
if(!mysqli_stmt_execute($transactionsStmt)){
    error_log("Unable to load Gem transactions: " . mysqli_stmt_error($transactionsStmt));
    mysqli_stmt_close($transactionsStmt);
    http_response_code(500);
    exit("Unable to load Gem transaction history.");
}
$transactions = mysqli_fetch_all(mysqli_stmt_get_result($transactionsStmt), MYSQLI_ASSOC);
mysqli_stmt_close($transactionsStmt);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gem Transactions | Ultimate Vendor Center</title>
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
            <header class="gems-hero">
                <div>
                    <span class="gem-eyebrow">PROMOTIONAL GEMS LEDGER</span>
                    <h2>Transaction history</h2>
                    <p>Completed Gem credits and listing promotion deductions for your account.</p>
                </div>
                <span class="gem-balance-pill"><i class="fa-solid fa-gem"></i> <?= number_format($balance); ?> Gems</span>
            </header>
            <section class="gem-panel">
                <div class="gem-panel-header">
                    <div><span class="gem-eyebrow">WALLET ACTIVITY</span><h3><?= number_format($totalRows); ?> transactions</h3></div>
                    <a class="gem-primary-button" href="gem-packages.php"><i class="fa-solid fa-plus"></i> Buy Gems</a>
                </div>
                <?php if(empty($transactions)): ?>
                    <div class="gem-empty"><i class="fa-solid fa-clock-rotate-left"></i>No completed Gem transactions yet.</div>
                <?php else: ?>
                    <div class="gem-table-wrap">
                        <table class="gem-table">
                            <thead><tr><th>Date</th><th>Description</th><th>Type</th><th>Gems</th><th>Status</th><th>Reference</th></tr></thead>
                            <tbody>
                            <?php foreach($transactions as $transaction): ?>
                                <?php
                                    $reference = !empty($transaction["payment_id"])
                                        ? "Payment #" . (int) $transaction["payment_id"]
                                        : (!empty($transaction["listing_id"])
                                            ? ucfirst((string) $transaction["listing_type"]) . " #" . (int) $transaction["listing_id"]
                                            : "—");
                                    $transactionType = ucfirst(str_replace("_", " ", (string) $transaction["transaction_type"]));
                                ?>
                                <tr>
                                    <td><?= ultimateGemEscape(date("M j, Y · g:i A", strtotime((string) $transaction["created_at"]))); ?></td>
                                    <td><?= ultimateGemEscape($transaction["description"]); ?></td>
                                    <td><?= ultimateGemEscape($transactionType); ?></td>
                                    <td><?= ((int) $transaction["gems_delta"] > 0 ? "+" : ""); ?><?= (int) $transaction["gems_delta"]; ?></td>
                                    <td><span class="gem-status is-completed"><?= ultimateGemEscape($transaction["status"]); ?></span></td>
                                    <td><?= ultimateGemEscape($reference); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if($totalPages > 1): ?>
                        <nav class="gem-pagination" aria-label="Gem transaction pages">
                            <?php if($page > 1): ?><a href="?page=<?= $page - 1; ?>" aria-label="Previous page">&laquo;</a><?php endif; ?>
                            <?php for($pageNumber = max(1, $page - 2); $pageNumber <= min($totalPages, $page + 2); $pageNumber++): ?>
                                <?php if($pageNumber === $page): ?>
                                    <span class="is-current" aria-current="page"><?= $pageNumber; ?></span>
                                <?php else: ?>
                                    <a href="?page=<?= $pageNumber; ?>"><?= $pageNumber; ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            <?php if($page < $totalPages): ?><a href="?page=<?= $page + 1; ?>" aria-label="Next page">&raquo;</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </section>
        <?php include "includes/footer.php"; ?>
    </main>
</div>
<script src="js/gems.js"></script>
</body>
</html>
