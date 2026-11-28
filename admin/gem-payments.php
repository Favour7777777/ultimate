<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once "../config.php";

$currentPage = "gem-payments";
$pageTitle = "Promotional Gems";
$pageDescription = "Verify Gem package payments and credit vendor wallets";
$csrfToken = $_SESSION["gem_payment_csrf_token"] ?? null;
if(!is_string($csrfToken) || strlen($csrfToken) !== 64){
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION["gem_payment_csrf_token"] = $csrfToken;
}

$statusFilter = $_GET["status"] ?? "Pending";
if(!is_string($statusFilter) || !in_array($statusFilter, ["All", "Pending", "Approved", "Rejected"], true)){
    $statusFilter = "Pending";
}
$paymentIdFilter = null;
if(array_key_exists("payment_id", $_GET)){
    $paymentIdFilter = filter_var(
        is_scalar($_GET["payment_id"]) ? $_GET["payment_id"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($paymentIdFilter === false){
        http_response_code(400);
        exit("Invalid Gem payment request.");
    }
}

$flash = $_SESSION["gem_admin_flash"] ?? null;
unset($_SESSION["gem_admin_flash"]);

$paymentQuery = "
    SELECT
        gp.id,
        gp.vendor_id,
        gp.package_id,
        gp.package_name_snapshot,
        gp.gem_amount,
        gp.amount_ngn,
        gp.transaction_reference,
        gp.receipt_path,
        gp.status,
        gp.rejection_reason,
        gp.submitted_at,
        gp.reviewed_at,
        v.store_name,
        v.user_id,
        u.fullname,
        u.email,
        u.phone_number
    FROM gem_payments gp
    LEFT JOIN vendors v ON v.id = gp.vendor_id
    LEFT JOIN users u ON u.id = v.user_id
    WHERE (? = 'All' OR gp.status = ?)
      AND (? = 0 OR gp.id = ?)
    ORDER BY
        CASE WHEN gp.status = 'Pending' THEN 0 ELSE 1 END,
        gp.submitted_at DESC,
        gp.id DESC
    LIMIT 100
";
$paymentStmt = mysqli_prepare($conn, $paymentQuery);
if(!$paymentStmt){
    error_log("Unable to prepare Gem payment review list: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load Gem payment requests.");
}
$filterPaymentId = $paymentIdFilter === null ? 0 : (int) $paymentIdFilter;
mysqli_stmt_bind_param($paymentStmt, "ssii", $statusFilter, $statusFilter, $filterPaymentId, $filterPaymentId);
if(!mysqli_stmt_execute($paymentStmt)){
    error_log("Unable to load Gem payment requests: " . mysqli_stmt_error($paymentStmt));
    mysqli_stmt_close($paymentStmt);
    http_response_code(500);
    exit("Unable to load Gem payment requests.");
}
$payments = mysqli_fetch_all(mysqli_stmt_get_result($paymentStmt), MYSQLI_ASSOC);
mysqli_stmt_close($paymentStmt);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Promotional Gems | Ultimate Admin</title>
    <link rel="stylesheet" href="assets/css/admin.css">
    <link rel="stylesheet" href="assets/css/gem-payments.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php include "includes/sidebar.php"; ?>
<main class="admin-main">
    <?php include "includes/topbar.php"; ?>
    <section class="admin-content gem-admin-content">
        <?php if(is_array($flash) && isset($flash["message"])): ?>
            <div class="gem-admin-flash <?= ($flash["type"] ?? "") === "success" ? "is-success" : "is-error"; ?>" role="status">
                <?= htmlspecialchars((string) $flash["message"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <nav class="gem-admin-filters" aria-label="Filter Gem payment requests">
            <?php foreach(["Pending", "Approved", "Rejected", "All"] as $status): ?>
                <a class="<?= $statusFilter === $status ? "is-active" : ""; ?>" href="gem-payments.php?<?= htmlspecialchars(http_build_query(["status" => $status]), ENT_QUOTES, "UTF-8"); ?>"><?= htmlspecialchars($status, ENT_QUOTES, "UTF-8"); ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if(empty($payments)): ?>
            <div class="gem-admin-empty"><i class="fa-solid fa-gem"></i><h2>No requests found</h2><p>No Gem payment requests match this filter.</p></div>
        <?php else: ?>
            <div class="gem-admin-grid">
                <?php foreach($payments as $payment): ?>
                    <?php $paymentStatusClass = strtolower((string) $payment["status"]); ?>
                    <article class="gem-admin-card" id="payment-<?= (int) $payment["id"]; ?>">
                        <div class="gem-admin-card-header">
                            <div>
                                <span class="gem-admin-eyebrow">PAYMENT REQUEST #<?= (int) $payment["id"]; ?></span>
                                <h2><?= htmlspecialchars((string) ($payment["store_name"] ?? "Vendor account unavailable"), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); ?></h2>
                            </div>
                            <span class="gem-admin-status is-<?= htmlspecialchars($paymentStatusClass, ENT_QUOTES, "UTF-8"); ?>"><?= htmlspecialchars((string) $payment["status"], ENT_QUOTES, "UTF-8"); ?></span>
                        </div>
                        <div class="gem-admin-vendor">
                            <span><?= htmlspecialchars((string) ($payment["fullname"] ?? "Unknown user"), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); ?></span>
                            <span><?= htmlspecialchars((string) ($payment["email"] ?? "No email available"), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); ?></span>
                            <?php if(!empty($payment["phone_number"])): ?><span><?= htmlspecialchars((string) $payment["phone_number"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); ?></span><?php endif; ?>
                            <span>Vendor ID: <?= (int) $payment["vendor_id"]; ?></span>
                        </div>
                        <dl class="gem-admin-details">
                            <div><dt>Package</dt><dd><?= htmlspecialchars((string) $payment["package_name_snapshot"], ENT_QUOTES, "UTF-8"); ?></dd></div>
                            <div><dt>Gems</dt><dd><?= number_format((int) $payment["gem_amount"]); ?></dd></div>
                            <div><dt>Amount</dt><dd>₦<?= number_format((float) $payment["amount_ngn"], 2); ?></dd></div>
                            <div><dt>Transaction reference</dt><dd><?= htmlspecialchars((string) $payment["transaction_reference"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); ?></dd></div>
                            <div><dt>Submitted</dt><dd><?= htmlspecialchars(date("M j, Y · g:i A", strtotime((string) $payment["submitted_at"])), ENT_QUOTES, "UTF-8"); ?></dd></div>
                        </dl>
                        <a class="gem-admin-receipt" href="gem-payment-receipt.php?payment_id=<?= (int) $payment["id"]; ?>" target="_blank" rel="noopener">
                            <i class="fa-solid fa-file-invoice"></i> View payment receipt
                        </a>
                        <?php if($payment["status"] === "Rejected" && !empty($payment["rejection_reason"])): ?>
                            <div class="gem-admin-rejection"><strong>Rejection reason</strong><p><?= nl2br(htmlspecialchars((string) $payment["rejection_reason"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8")); ?></p></div>
                        <?php endif; ?>
                        <?php if($payment["status"] === "Pending"): ?>
                            <form class="gem-admin-review-form" action="gem-payment-action.php" method="POST">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8"); ?>">
                                <input type="hidden" name="payment_id" value="<?= (int) $payment["id"]; ?>">
                                <label>
                                    Rejection reason <span>(required only when rejecting)</span>
                                    <textarea name="rejection_reason" rows="3" maxlength="2000" placeholder="Explain what needs correction so the vendor can follow up"></textarea>
                                </label>
                                <div class="gem-admin-actions">
                                    <button type="submit" class="gem-admin-approve" name="decision" value="approve" data-confirm-payment="approve"><i class="fa-solid fa-check"></i> Confirm payment</button>
                                    <button type="submit" class="gem-admin-reject" name="decision" value="reject" data-confirm-payment="reject"><i class="fa-solid fa-xmark"></i> Reject payment</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>
<dialog class="gem-admin-modal" id="gem-admin-confirm-dialog" aria-labelledby="gem-admin-confirm-title">
    <h2 id="gem-admin-confirm-title">Confirm payment decision</h2>
    <p data-gem-admin-confirm-copy></p>
    <div class="gem-admin-modal-actions">
        <button type="button" class="gem-admin-modal-cancel" data-gem-admin-cancel>Go back</button>
        <button type="button" class="gem-admin-modal-confirm" data-gem-admin-confirm>Continue</button>
    </div>
</dialog>
<script src="assets/js/gem-payments.js"></script>
<script src="assets/js/admin.js"></script>
</body>
</html>
