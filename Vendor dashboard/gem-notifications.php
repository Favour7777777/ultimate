<?php

session_start();

require_once "../config.php";
require_once "includes/gem-functions.php";

$vendor = ultimateRequireApprovedVendor($conn);
$currentPage = "gem-notifications";
$vendorId = (int) $vendor["id"];
$csrfToken = ultimateGemCsrfToken();
$notificationFlash = null;

if($_SERVER["REQUEST_METHOD"] === "POST"){
    if(
        !ultimateGemCsrfIsValid($_POST["csrf_token"] ?? null)
        || ($_POST["action"] ?? "") !== "mark_all_read"
    ){
        http_response_code(400);
        exit("Invalid request. Reload your notifications and try again.");
    }

    $markReadStmt = mysqli_prepare(
        $conn,
        "UPDATE gem_vendor_notifications
         SET is_read = 1
         WHERE vendor_id = ? AND is_read = 0"
    );
    if(!$markReadStmt){
        error_log("Unable to prepare Gem notification update: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to update your Gem notifications.");
    }
    mysqli_stmt_bind_param($markReadStmt, "i", $vendorId);
    if(!mysqli_stmt_execute($markReadStmt)){
        error_log("Unable to update Gem notifications: " . mysqli_stmt_error($markReadStmt));
        mysqli_stmt_close($markReadStmt);
        http_response_code(500);
        exit("Unable to update your Gem notifications.");
    }
    mysqli_stmt_close($markReadStmt);
    header("Location: gem-notifications.php");
    exit();
}

$notificationsStmt = mysqli_prepare(
    $conn,
    "SELECT id, payment_id, title, message, is_read, created_at
     FROM gem_vendor_notifications
     WHERE vendor_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 50"
);
if(!$notificationsStmt){
    error_log("Unable to prepare vendor Gem notifications: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to load your Gem notifications.");
}
mysqli_stmt_bind_param($notificationsStmt, "i", $vendorId);
if(!mysqli_stmt_execute($notificationsStmt)){
    error_log("Unable to load vendor Gem notifications: " . mysqli_stmt_error($notificationsStmt));
    mysqli_stmt_close($notificationsStmt);
    http_response_code(500);
    exit("Unable to load your Gem notifications.");
}
$notifications = mysqli_fetch_all(mysqli_stmt_get_result($notificationsStmt), MYSQLI_ASSOC);
mysqli_stmt_close($notificationsStmt);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gem Updates | Ultimate Vendor Center</title>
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
                <div><span class="gem-eyebrow">ACCOUNT UPDATES</span><h2>Notifications</h2><p>Updates about your listings, priority promotions, and Promotional Gems wallet.</p></div>
                <a class="gem-secondary-button" href="gem-wallet.php"><i class="fa-solid fa-wallet"></i> View wallet</a>
            </header>
            <section class="gem-panel">
                <div class="gem-panel-header">
                    <div><span class="gem-eyebrow">YOUR ACCOUNT</span><h3>Recent updates</h3></div>
                    <?php if(!empty($notifications)): ?>
                        <form method="POST" action="gem-notifications.php">
                            <input type="hidden" name="csrf_token" value="<?= ultimateGemEscape($csrfToken); ?>">
                            <input type="hidden" name="action" value="mark_all_read">
                            <button class="gem-secondary-button" type="submit">Mark all as read</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if(empty($notifications)): ?>
                    <div class="gem-empty"><i class="fa-regular fa-bell"></i>You don't have any notifications yet.</div>
                <?php else: ?>
                    <div class="gem-notification-list">
                        <?php foreach($notifications as $notification): ?>
                            <article class="gem-notification-card">
                                <div class="gem-panel-header gem-notification-header">
                                    <div>
                                        <span class="gem-eyebrow"><?= (int) $notification["is_read"] === 0 ? "NEW UPDATE" : "UPDATE"; ?></span>
                                        <h3><?= ultimateGemEscape($notification["title"]); ?></h3>
                                    </div>
                                    <?php if(!empty($notification["payment_id"])): ?>
                                        <a class="gem-secondary-button" href="gem-wallet.php">Payment #<?= (int) $notification["payment_id"]; ?></a>
                                    <?php endif; ?>
                                </div>
                                <p class="gem-panel-copy"><?= nl2br(ultimateGemEscape($notification["message"])); ?></p>
                                <span class="gem-small-note"><?= ultimateGemEscape(date("M j, Y · g:i A", strtotime((string) $notification["created_at"]))); ?></span>
                            </article>
                        <?php endforeach; ?>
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
