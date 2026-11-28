```php
<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once "../config.php";

$escape = static function(string $value): string {
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
};

if(!isset($_SESSION["admin_notification_csrf_token"])){
    $_SESSION["admin_notification_csrf_token"] = bin2hex(random_bytes(32));
}

$notificationCsrfToken = $_SESSION["admin_notification_csrf_token"];


/* =========================================
   PAGE INFORMATION
========================================= */

$currentPage = "notifications";

$pageTitle = "Notifications";

$pageDescription = "View and manage your Ultimate marketplace notifications";


/* =========================================
   CLOSE CONTACT MESSAGE
========================================= */

if(
    $_SERVER["REQUEST_METHOD"] === "POST"
    && ($_POST["action"] ?? "") === "close_contact_message"
){
    $submittedToken = $_POST["csrf_token"] ?? "";
    $notificationId = (int)($_POST["notification_id"] ?? 0);

    if(
        !is_string($submittedToken)
        || !hash_equals($notificationCsrfToken, $submittedToken)
        || $notificationId < 1
    ){
        http_response_code(400);
        exit("Invalid request. Please reload the notifications page and try again.");
    }

    $closeQuery = "
        DELETE FROM admin_notifications
        WHERE id = ?
          AND type = 'contact_message'
          AND reference_type = 'contact_message'
    ";
    $closeStmt = mysqli_prepare($conn, $closeQuery);

    if(!$closeStmt){
        die("Unable to close contact message: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($closeStmt, "i", $notificationId);
    if(!mysqli_stmt_execute($closeStmt)){
        $databaseError = mysqli_stmt_error($closeStmt);
        mysqli_stmt_close($closeStmt);
        die("Unable to close contact message: " . $databaseError);
    }

    mysqli_stmt_close($closeStmt);
    header("Location: admin-notifications.php");
    exit();
}


/* =========================================
   DELETE NOTIFICATION
========================================= */

if(isset($_GET["delete"])){

    $notificationId = (int) $_GET["delete"];

    if($notificationId > 0){

        $deleteQuery = "
            DELETE FROM admin_notifications
            WHERE id = ?
        ";

        $deleteStmt = mysqli_prepare(
            $conn,
            $deleteQuery
        );

        if($deleteStmt){

            mysqli_stmt_bind_param(
                $deleteStmt,
                "i",
                $notificationId
            );

            mysqli_stmt_execute($deleteStmt);

            mysqli_stmt_close($deleteStmt);
        }
    }

    header("Location: admin-notifications.php");
    exit();
}

if(isset($_GET["open_listing"])){
    $notificationId = filter_var(
        is_scalar($_GET["open_listing"]) ? $_GET["open_listing"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($notificationId === false){
        http_response_code(400);
        exit("Invalid listing notification.");
    }

    $notificationStmt = mysqli_prepare(
        $conn,
        "SELECT reference_id
         FROM admin_notifications
         WHERE id = ? AND type = 'vendor_listing' AND reference_type = 'vendor_listing'
         LIMIT 1"
    );
    if(!$notificationStmt){
        error_log("Unable to prepare vendor listing notification lookup: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to open the listing notification.");
    }

    mysqli_stmt_bind_param($notificationStmt, "i", $notificationId);
    if(!mysqli_stmt_execute($notificationStmt)){
        error_log("Unable to load vendor listing notification: " . mysqli_stmt_error($notificationStmt));
        mysqli_stmt_close($notificationStmt);
        http_response_code(500);
        exit("Unable to open the listing notification.");
    }
    $listingNotification = mysqli_fetch_assoc(mysqli_stmt_get_result($notificationStmt));
    mysqli_stmt_close($notificationStmt);

    $vendorId = filter_var(
        $listingNotification["reference_id"] ?? null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($vendorId === false){
        http_response_code(404);
        exit("Listing notification not found.");
    }

    $markReadStmt = mysqli_prepare(
        $conn,
        "UPDATE admin_notifications SET is_read = 1 WHERE id = ?"
    );
    if(!$markReadStmt){
        error_log("Unable to prepare listing notification update: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to open the listing notification.");
    }
    mysqli_stmt_bind_param($markReadStmt, "i", $notificationId);
    if(!mysqli_stmt_execute($markReadStmt)){
        error_log("Unable to mark listing notification as read: " . mysqli_stmt_error($markReadStmt));
        mysqli_stmt_close($markReadStmt);
        http_response_code(500);
        exit("Unable to open the listing notification.");
    }
    mysqli_stmt_close($markReadStmt);

    header(
        "Location: listing-reviews.php?vendor_id="
        . (int) $vendorId
        . "&approval_status=All"
    );
    exit();
}

if(isset($_GET["open_priority_promotion"])){
    $notificationId = filter_var(
        is_scalar($_GET["open_priority_promotion"]) ? $_GET["open_priority_promotion"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($notificationId === false){
        http_response_code(400);
        exit("Invalid priority promotion notification.");
    }

    $markPriorityReadStmt = mysqli_prepare(
        $conn,
        "UPDATE admin_notifications
         SET is_read = 1
         WHERE id = ? AND type = 'priority_promotion'"
    );
    if(!$markPriorityReadStmt){
        error_log("Unable to prepare priority promotion notification update: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to open the priority promotion notification.");
    }
    mysqli_stmt_bind_param($markPriorityReadStmt, "i", $notificationId);
    if(!mysqli_stmt_execute($markPriorityReadStmt)){
        error_log("Unable to mark priority promotion notification as read: " . mysqli_stmt_error($markPriorityReadStmt));
        mysqli_stmt_close($markPriorityReadStmt);
        http_response_code(500);
        exit("Unable to open the priority promotion notification.");
    }
    mysqli_stmt_close($markPriorityReadStmt);

    header("Location: listing-reviews.php?promotion_only=1");
    exit();
}

if(isset($_GET["open_gem_payment"])){
    $notificationId = filter_var(
        is_scalar($_GET["open_gem_payment"]) ? $_GET["open_gem_payment"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($notificationId === false){
        http_response_code(400);
        exit("Invalid Gem payment notification.");
    }

    $paymentNotificationStmt = mysqli_prepare(
        $conn,
        "SELECT reference_id
         FROM admin_notifications
         WHERE id = ? AND type = 'gem_payment' AND reference_type = 'gem_payment'
         LIMIT 1"
    );
    if(!$paymentNotificationStmt){
        error_log("Unable to prepare Gem payment notification lookup: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to open the Gem payment notification.");
    }
    mysqli_stmt_bind_param($paymentNotificationStmt, "i", $notificationId);
    if(!mysqli_stmt_execute($paymentNotificationStmt)){
        error_log("Unable to load Gem payment notification: " . mysqli_stmt_error($paymentNotificationStmt));
        mysqli_stmt_close($paymentNotificationStmt);
        http_response_code(500);
        exit("Unable to open the Gem payment notification.");
    }
    $paymentNotification = mysqli_fetch_assoc(mysqli_stmt_get_result($paymentNotificationStmt));
    mysqli_stmt_close($paymentNotificationStmt);
    $paymentId = filter_var(
        $paymentNotification["reference_id"] ?? null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if($paymentId === false){
        http_response_code(404);
        exit("Gem payment notification not found.");
    }

    $markPaymentReadStmt = mysqli_prepare(
        $conn,
        "UPDATE admin_notifications SET is_read = 1 WHERE id = ?"
    );
    if(!$markPaymentReadStmt){
        error_log("Unable to prepare Gem payment notification update: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to open the Gem payment notification.");
    }
    mysqli_stmt_bind_param($markPaymentReadStmt, "i", $notificationId);
    if(!mysqli_stmt_execute($markPaymentReadStmt)){
        error_log("Unable to mark Gem payment notification as read: " . mysqli_stmt_error($markPaymentReadStmt));
        mysqli_stmt_close($markPaymentReadStmt);
        http_response_code(500);
        exit("Unable to open the Gem payment notification.");
    }
    mysqli_stmt_close($markPaymentReadStmt);

    header("Location: gem-payments.php?status=All&payment_id=" . (int) $paymentId);
    exit();
}


/* =========================================
   GET CONTACT MESSAGE DETAILS
========================================= */

$contactMessage = null;
$contactMessageNotificationId = (int)($_GET["view"] ?? 0);

if($contactMessageNotificationId > 0){
    $contactMessageQuery = "
        SELECT
            n.id AS notification_id,
            cm.sender_name,
            cm.sender_email,
            cm.sender_phone,
            cm.subject,
            cm.message,
            cm.created_at
        FROM admin_notifications n
        INNER JOIN contact_messages cm
            ON cm.id = n.reference_id
        WHERE n.id = ?
          AND n.type = 'contact_message'
          AND n.reference_type = 'contact_message'
        LIMIT 1
    ";
    $contactMessageStmt = mysqli_prepare($conn, $contactMessageQuery);

    if(!$contactMessageStmt){
        die("Contact message database error: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param(
        $contactMessageStmt,
        "i",
        $contactMessageNotificationId
    );

    if(!mysqli_stmt_execute($contactMessageStmt)){
        $databaseError = mysqli_stmt_error($contactMessageStmt);
        mysqli_stmt_close($contactMessageStmt);
        die("Contact message database error: " . $databaseError);
    }

    $contactMessageResult = mysqli_stmt_get_result($contactMessageStmt);
    $contactMessage = mysqli_fetch_assoc($contactMessageResult) ?: null;
    mysqli_stmt_close($contactMessageStmt);

    if($contactMessage !== null){
        $markReadQuery = "
            UPDATE admin_notifications
            SET is_read = 1
            WHERE id = ?
        ";
        $markReadStmt = mysqli_prepare($conn, $markReadQuery);

        if(!$markReadStmt){
            die("Unable to update notification: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param(
            $markReadStmt,
            "i",
            $contactMessageNotificationId
        );

        if(!mysqli_stmt_execute($markReadStmt)){
            $databaseError = mysqli_stmt_error($markReadStmt);
            mysqli_stmt_close($markReadStmt);
            die("Unable to update notification: " . $databaseError);
        }

        mysqli_stmt_close($markReadStmt);
    }
}


/* =========================================
   GET ALL NOTIFICATIONS
========================================= */

$notificationQuery = "
    SELECT
        id,
        type,
        title,
        message,
        reference_id,
        reference_type,
        is_read,
        created_at
    FROM admin_notifications
    ORDER BY created_at DESC
";

$notificationResult = mysqli_query(
    $conn,
    $notificationQuery
);

if(!$notificationResult){

    die(
        "Notification database error: " .
        mysqli_error($conn)
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Notifications | Ultimate
    </title>


    <!-- GOOGLE FONT -->

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet"
    >


    <!-- FONT AWESOME -->

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
    >


    <!-- ADMIN CSS -->

    <link
        rel="stylesheet"
        href="assets/css/admin.css"
    >


    <style>

        /* =========================================
           NOTIFICATIONS PAGE
        ========================================= */

        .notifications-page{

            width:100%;

        }


        .notifications-heading{

            margin-bottom:25px;

        }


        .notifications-heading h2{

            margin:0;

            color:#ffffff;

            font-size:24px;

            font-weight:600;

        }


        .notifications-heading p{

            margin:8px 0 0;

            color:#888894;

            font-size:13px;

        }


        /* =========================================
           NOTIFICATION LIST
        ========================================= */

        .notifications-list{

            display:flex;

            flex-direction:column;

            gap:15px;

            width:100%;

        }


        /* =========================================
           NOTIFICATION
        ========================================= */

        .admin-notification{

            position:relative;

            display:flex;

            align-items:flex-start;

            gap:16px;

            width:100%;

            padding:20px;

            background:#121218;

            border:1px solid rgba(255,255,255,0.08);

            border-radius:16px;

            box-sizing:border-box;

        }


        .admin-notification.unread{

            border-color:rgba(168,85,247,0.35);

            background:

                linear-gradient(
                    90deg,
                    rgba(124,58,237,0.12),
                    #121218
                );

        }


        /* =========================================
           ICON
        ========================================= */

        .admin-notification-icon{

            width:48px;

            height:48px;

            flex-shrink:0;

            display:flex;

            align-items:center;

            justify-content:center;

            border-radius:13px;

            background:rgba(168,85,247,0.12);

            color:#a855f7;

            font-size:17px;

        }


        /* =========================================
           CONTENT
        ========================================= */

        .admin-notification-content{

            flex:1;

            min-width:0;

            padding-right:35px;

        }


        .admin-notification-title{

            display:flex;

            align-items:center;

            gap:9px;

            flex-wrap:wrap;

            margin:0;

            color:#ffffff;

            font-size:14px;

            font-weight:600;

        }


        .notification-badge{

            padding:4px 8px;

            border-radius:20px;

            background:rgba(168,85,247,0.12);

            color:#c8a8ff;

            font-size:8px;

            font-weight:600;

            letter-spacing:1px;

        }


        .admin-notification-message{

            margin:8px 0;

            color:#9999a5;

            font-size:12px;

            line-height:1.6;

        }


        .admin-notification-date{

            color:#666672;

            font-size:10px;

        }


        /* =========================================
           VIEW BUTTON
        ========================================= */

        .notification-view-button{

            display:inline-flex;

            align-items:center;

            gap:7px;

            margin-top:14px;

            padding:9px 13px;

            border-radius:9px;

            background:rgba(168,85,247,0.10);

            border:1px solid rgba(168,85,247,0.18);

            color:#c8a8ff;

            text-decoration:none;

            font-size:10px;

            font-weight:600;

        }


        .notification-view-button:hover{

            background:rgba(168,85,247,0.18);

            color:#ffffff;

        }


        /* =========================================
           DELETE BUTTON
        ========================================= */

        .notification-delete-button{

            position:absolute;

            top:18px;

            right:18px;

            width:30px;

            height:30px;

            display:flex;

            align-items:center;

            justify-content:center;

            border-radius:8px;

            background:rgba(255,255,255,0.04);

            color:#666672;

            text-decoration:none;

        }


        .notification-delete-button:hover{

            background:rgba(239,68,68,0.10);

            color:#f87171;

        }


        /* =========================================
           EMPTY STATE
        ========================================= */

        .notifications-empty{

            width:100%;

            padding:70px 20px;

            box-sizing:border-box;

            text-align:center;

            background:#121218;

            border:1px solid rgba(255,255,255,0.08);

            border-radius:18px;

        }


        .notifications-empty-icon{

            width:60px;

            height:60px;

            margin:0 auto 18px;

            display:flex;

            align-items:center;

            justify-content:center;

            border-radius:50%;

            background:rgba(168,85,247,0.10);

            color:#a855f7;

            font-size:23px;

        }


        .notifications-empty h3{

            margin:0 0 8px;

            color:#ffffff;

            font-size:17px;

        }


        .notifications-empty p{

            margin:0;

            color:#777783;

            font-size:12px;

        }


        /* =========================================
           MOBILE
        ========================================= */

        @media(max-width:600px){

            .admin-notification{

                padding:16px;

                gap:12px;

            }


            .admin-notification-icon{

                width:42px;

                height:42px;

                font-size:14px;

            }


            .admin-notification-title{

                font-size:13px;

            }


            .admin-notification-message{

                font-size:11px;

            }

        }

    </style>

</head>


<body>


    <!-- =========================================
         SIDEBAR
    ========================================= -->

    <?php include "includes/sidebar.php"; ?>


    <main class="admin-main">


        <!-- =========================================
             TOPBAR
        ========================================= -->

        <?php include "includes/topbar.php"; ?>


        <!-- =========================================
             NOTIFICATIONS CONTENT
        ========================================= -->

        <section class="admin-content">


            <div class="notifications-page">

                <?php if($contactMessageNotificationId > 0): ?>

                    <?php if($contactMessage !== null): ?>

                        <article class="admin-notification">
                            <div class="admin-notification-icon">
                                <i class="fa-regular fa-envelope"></i>
                            </div>

                            <div class="admin-notification-content">
                                <h2 class="admin-notification-title">
                                    <?= $escape($contactMessage["subject"]); ?>
                                </h2>

                                <p class="admin-notification-message">
                                    <strong>From:</strong>
                                    <?= $escape($contactMessage["sender_name"]); ?>
                                    &lt;<?= $escape($contactMessage["sender_email"]); ?>&gt;
                                </p>

                                <?php if($contactMessage["sender_phone"] !== ""): ?>
                                    <p class="admin-notification-message">
                                        <strong>Phone:</strong>
                                        <?= $escape($contactMessage["sender_phone"]); ?>
                                    </p>
                                <?php endif; ?>

                                <p class="admin-notification-message">
                                    <?= nl2br($escape($contactMessage["message"]), false); ?>
                                </p>

                                <span class="admin-notification-date">
                                    <?= date(
                                        "M d, Y • h:i A",
                                        strtotime($contactMessage["created_at"])
                                    ); ?>
                                </span>

                                <div>
                                    <a
                                        href="mailto:<?= $escape($contactMessage["sender_email"]); ?>?subject=<?= rawurlencode("Re: " . $contactMessage["subject"]); ?>"
                                        class="notification-view-button"
                                    >
                                        <i class="fa-solid fa-envelope"></i>
                                        Reply in email
                                    </a>

                                    <form method="post" action="admin-notifications.php" style="display:inline">
                                        <input
                                            type="hidden"
                                            name="action"
                                            value="close_contact_message"
                                        >
                                        <input
                                            type="hidden"
                                            name="notification_id"
                                            value="<?= (int)$contactMessage["notification_id"]; ?>"
                                        >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= $escape($notificationCsrfToken); ?>"
                                        >
                                        <button
                                            type="submit"
                                            class="notification-view-button"
                                        >
                                            <i class="fa-solid fa-xmark"></i>
                                            Close message
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>

                    <?php else: ?>

                        <p class="admin-notification-message">
                            This contact message is no longer available.
                        </p>

                    <?php endif; ?>

                <?php endif; ?>

                <div class="notifications-heading">

                    

                    <p>
                        Stay updated with activity across your Ultimate marketplace.
                    </p>

                </div>


                <?php if(mysqli_num_rows($notificationResult) > 0): ?>


                    <div class="notifications-list">


                        <?php while($notification = mysqli_fetch_assoc($notificationResult)): ?>


                            <article
                                class="admin-notification <?= ((int)$notification["is_read"] === 0) ? "unread" : ""; ?>"
                            >


                                <!-- ICON -->

                                <div class="admin-notification-icon">

                                    <?php if(
                                        $notification["type"] === "vendor_application"
                                    ): ?>

                                        <i class="fa-solid fa-store"></i>

                                    <?php elseif(
                                        $notification["type"] === "vendor_listing"
                                    ): ?>

                                        <i class="fa-solid fa-clipboard-check"></i>

                                    <?php elseif(
                                        $notification["type"] === "gem_payment"
                                    ): ?>

                                        <i class="fa-solid fa-gem"></i>

                                    <?php elseif(
                                        $notification["type"] === "priority_promotion"
                                    ): ?>

                                        <i class="fa-solid fa-bullhorn"></i>

                                    <?php elseif(
                                        $notification["type"] === "contact_message"
                                    ): ?>

                                        <i class="fa-regular fa-envelope"></i>

                                    <?php else: ?>

                                        <i class="fa-regular fa-bell"></i>

                                    <?php endif; ?>

                                </div>


                                <!-- CONTENT -->

                                <div class="admin-notification-content">


                                    <h3 class="admin-notification-title">

                                        <?= htmlspecialchars(
                                            $notification["title"]
                                        ); ?>


                                        <?php if(
                                            (int)$notification["is_read"] === 0
                                        ): ?>

                                            <span class="notification-badge">
                                                NEW
                                            </span>

                                        <?php endif; ?>

                                    </h3>


                                    <p class="admin-notification-message">

                                        <?= htmlspecialchars(
                                            $notification["message"]
                                        ); ?>

                                    </p>


                                    <span class="admin-notification-date">

                                        <?= date(
                                            "M d, Y • h:i A",
                                            strtotime(
                                                $notification["created_at"]
                                            )
                                        ); ?>

                                    </span>


                                    <?php if(
                                        $notification["type"] === "contact_message"
                                    ): ?>

                                        <br>

                                        <a
                                            href="admin-notifications.php?view=<?= (int)$notification["id"]; ?>"
                                            class="notification-view-button"
                                        >
                                            <i class="fa-solid fa-envelope-open-text"></i>
                                            View message
                                        </a>

                                    <?php elseif(
                                        $notification["type"] === "vendor_listing"
                                        && $notification["reference_type"] === "vendor_listing"
                                        && !empty($notification["reference_id"])
                                    ): ?>

                                        <br>

                                        <a
                                            href="admin-notifications.php?open_listing=<?= (int)$notification["id"]; ?>"
                                            class="notification-view-button"
                                        >
                                            <i class="fa-solid fa-arrow-right"></i>
                                            Review vendor listings
                                        </a>

                                    <?php elseif(
                                        $notification["type"] === "priority_promotion"
                                        && in_array($notification["reference_type"], ["product", "service"], true)
                                        && !empty($notification["reference_id"])
                                    ): ?>

                                        <br>

                                        <a
                                            href="admin-notifications.php?open_priority_promotion=<?= (int)$notification["id"]; ?>"
                                            class="notification-view-button"
                                        >
                                            <i class="fa-solid fa-bullhorn"></i>
                                            Review priority promotion
                                        </a>

                                    <?php elseif(
                                        $notification["type"] === "gem_payment"
                                        && $notification["reference_type"] === "gem_payment"
                                        && !empty($notification["reference_id"])
                                    ): ?>

                                        <br>

                                        <a
                                            href="admin-notifications.php?open_gem_payment=<?= (int)$notification["id"]; ?>"
                                            class="notification-view-button"
                                        >
                                            <i class="fa-solid fa-gem"></i>
                                            Verify Gem payment
                                        </a>

                                    <?php elseif(
                                        $notification["reference_type"] === "vendor"
                                        && !empty($notification["reference_id"])
                                    ): ?>

                                        <br>

                                        <a
                                            href="vendor-application.php?id=<?= (int)$notification["reference_id"]; ?>"
                                            class="notification-view-button"
                                        >

                                            <i class="fa-solid fa-arrow-right"></i>

                                            View Application

                                        </a>

                                    <?php endif; ?>


                                </div>


                                <!-- DELETE -->

                                <a
                                    href="admin-notifications.php?delete=<?= (int)$notification["id"]; ?>"
                                    class="notification-delete-button"
                                    title="Delete notification"
                                    onclick="return confirm('Delete this notification?');"
                                >

                                    <i class="fa-solid fa-xmark"></i>

                                </a>


                            </article>


                        <?php endwhile; ?>


                    </div>


                <?php else: ?>


                    <div class="notifications-empty">


                        <div class="notifications-empty-icon">

                            <i class="fa-regular fa-bell-slash"></i>

                        </div>


                        <h3>
                            No Notifications
                        </h3>


                        <p>
                            You don't have any notifications right now.
                        </p>


                    </div>


                <?php endif; ?>


            </div>


        </section>


        <!-- FOOTER -->

        <?php include "includes/footer.php"; ?>


    </main>


</body>

</html>
```
