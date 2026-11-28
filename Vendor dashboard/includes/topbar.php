<?php
$gemUnreadCount = 0;
$topbarVendorId = filter_var(
    $vendor["id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
if($topbarVendorId !== false){
    $gemNoticeStmt = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS unread_count
         FROM gem_vendor_notifications
         WHERE vendor_id = ? AND is_read = 0"
    );
    if(!$gemNoticeStmt){
        error_log("Unable to prepare vendor notification count: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to load vendor notifications.");
    }
    $topbarVendorId = (int) $topbarVendorId;
    mysqli_stmt_bind_param($gemNoticeStmt, "i", $topbarVendorId);
    if(!mysqli_stmt_execute($gemNoticeStmt)){
        error_log("Unable to load vendor notification count: " . mysqli_stmt_error($gemNoticeStmt));
        mysqli_stmt_close($gemNoticeStmt);
        http_response_code(500);
        exit("Unable to load vendor notifications.");
    }
    $gemNoticeCountRow = mysqli_fetch_assoc(mysqli_stmt_get_result($gemNoticeStmt));
    mysqli_stmt_close($gemNoticeStmt);
    $gemUnreadCount = (int) ($gemNoticeCountRow["unread_count"] ?? 0);
}
?>
<header class="vendor-topbar">

    <!-- MOBILE MENU BUTTON -->
    <button class="mobile-menu-btn" id="mobileMenuBtn">
        <i class="fa-solid fa-bars"></i>
    </button>


    <!-- PAGE TITLE -->
    <div class="topbar-title">

        <span class="topbar-eyebrow">
            ULTIMATE VENDOR CENTER
        </span>

        <h1>
            <?= ucfirst($currentPage ?? 'Dashboard'); ?>
        </h1>

    </div>


    <!-- TOPBAR RIGHT -->
    <div class="topbar-right">


        <!-- NOTIFICATIONS -->
        <a
            class="topbar-icon-btn notification-btn"
            href="gem-notifications.php"
            aria-label="Notifications<?= $gemUnreadCount > 0 ? ' (' . $gemUnreadCount . ' unread)' : ''; ?>"
        >

            <i class="fa-regular fa-bell"></i>

            <?php if($gemUnreadCount > 0): ?>
                <span class="gem-notification-count"><?= $gemUnreadCount > 99 ? "99+" : $gemUnreadCount; ?></span>
            <?php endif; ?>

        </a>


        <!-- VENDOR PROFILE -->
        <div class="topbar-profile">

            <div class="topbar-avatar">
                <i class="fa-solid fa-store"></i>
            </div>


            <div class="topbar-profile-info">

                <strong>
                    Vendor Store
                </strong>

                <span>
                    Vendor Account
                </span>

            </div>


            <i class="fa-solid fa-chevron-down profile-arrow"></i>

        </div>

    </div>

</header>