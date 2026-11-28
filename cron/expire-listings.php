<?php

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../mail/mailer.php";

function processListingRenewalReminders(
    mysqli $conn,
    string $table,
    string $nameColumn,
    string $listingType
): void {
    $candidateQuery = "
        SELECT
            listing.id,
            listing.vendor_id,
            listing." . $nameColumn . " AS listing_name,
            listing.last_availability_renewal,
            listing.availability_renewal_due,
            listing.availability_renewal_reminder_sent_at,
            listing.availability_renewal_email_sent_at,
            vendor.store_name,
            account.email
        FROM " . $table . " AS listing
        INNER JOIN vendors AS vendor ON vendor.id = listing.vendor_id
        LEFT JOIN users AS account ON account.id = vendor.user_id
        WHERE listing.approval_status = 'Approved'
          AND listing.availability_status = 'Available'
          AND listing.last_availability_renewal IS NOT NULL
          AND listing.availability_renewal_due <= NOW()
          AND listing.availability_renewal_due > DATE_SUB(NOW(), INTERVAL 24 HOUR)
          AND (
              listing.availability_renewal_reminder_sent_at IS NULL
              OR listing.availability_renewal_email_sent_at IS NULL
          )
    ";
    $candidateResult = mysqli_query($conn, $candidateQuery);
    if(!$candidateResult){
        error_log("Unable to load " . $listingType . " renewal reminders: " . mysqli_error($conn));
        return;
    }

    $candidates = mysqli_fetch_all($candidateResult, MYSQLI_ASSOC);
    mysqli_free_result($candidateResult);

    foreach($candidates as $candidate){
        $listingId = (int) $candidate["id"];
        $vendorId = (int) $candidate["vendor_id"];
        $listingName = (string) $candidate["listing_name"];
        $lastRenewal = (string) $candidate["last_availability_renewal"];
        $renewalDue = (string) $candidate["availability_renewal_due"];

        if(empty($candidate["availability_renewal_reminder_sent_at"])){
            if(!mysqli_begin_transaction($conn)){
                error_log("Unable to begin " . $listingType . " renewal reminder transaction: " . mysqli_error($conn));
                continue;
            }

            $claimStmt = mysqli_prepare(
                $conn,
                "UPDATE " . $table . "
                 SET availability_renewal_reminder_sent_at = NOW()
                 WHERE id = ?
                   AND approval_status = 'Approved'
                   AND availability_status = 'Available'
                   AND availability_renewal_reminder_sent_at IS NULL
                   AND availability_renewal_due <= NOW()
                   AND availability_renewal_due > DATE_SUB(NOW(), INTERVAL 24 HOUR)"
            );
            if(!$claimStmt){
                mysqli_rollback($conn);
                error_log("Unable to prepare " . $listingType . " renewal reminder: " . mysqli_error($conn));
                continue;
            }

            mysqli_stmt_bind_param($claimStmt, "i", $listingId);
            if(!mysqli_stmt_execute($claimStmt)){
                $claimError = mysqli_stmt_error($claimStmt);
                mysqli_stmt_close($claimStmt);
                mysqli_rollback($conn);
                error_log("Unable to claim " . $listingType . " renewal reminder: " . $claimError);
                continue;
            }
            $claimed = mysqli_stmt_affected_rows($claimStmt) === 1;
            mysqli_stmt_close($claimStmt);

            if(!$claimed){
                mysqli_rollback($conn);
                continue;
            }

            $title = ucfirst($listingType) . " renewal due";
            $message = 'Please renew your ' . $listingType . ' listing, "' . $listingName
                . '", in the next 24 hours or it will be taken down temporarily from the marketplace public listings.';
            $notificationStmt = mysqli_prepare(
                $conn,
                "INSERT INTO gem_vendor_notifications (vendor_id, payment_id, title, message)
                 VALUES (?, NULL, ?, ?)"
            );
            if(!$notificationStmt){
                mysqli_rollback($conn);
                error_log("Unable to prepare vendor " . $listingType . " renewal notification: " . mysqli_error($conn));
                continue;
            }

            mysqli_stmt_bind_param($notificationStmt, "iss", $vendorId, $title, $message);
            if(!mysqli_stmt_execute($notificationStmt)){
                $notificationError = mysqli_stmt_error($notificationStmt);
                mysqli_stmt_close($notificationStmt);
                mysqli_rollback($conn);
                error_log("Unable to create vendor " . $listingType . " renewal notification: " . $notificationError);
                continue;
            }
            mysqli_stmt_close($notificationStmt);

            if(!mysqli_commit($conn)){
                mysqli_rollback($conn);
                error_log("Unable to commit vendor " . $listingType . " renewal notification: " . mysqli_error($conn));
                continue;
            }
        }

        if(!empty($candidate["availability_renewal_email_sent_at"])){
            continue;
        }

        $emailCheckStmt = mysqli_prepare(
            $conn,
            "SELECT id
             FROM " . $table . "
             WHERE id = ?
               AND approval_status = 'Approved'
               AND availability_status = 'Available'
               AND last_availability_renewal = ?
               AND availability_renewal_due = ?
               AND availability_renewal_reminder_sent_at IS NOT NULL
               AND availability_renewal_email_sent_at IS NULL
               AND availability_renewal_due > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             LIMIT 1"
        );
        if(!$emailCheckStmt){
            error_log("Unable to prepare " . $listingType . " renewal email check: " . mysqli_error($conn));
            continue;
        }

        mysqli_stmt_bind_param($emailCheckStmt, "iss", $listingId, $lastRenewal, $renewalDue);
        if(!mysqli_stmt_execute($emailCheckStmt)){
            error_log("Unable to check " . $listingType . " renewal email status: " . mysqli_stmt_error($emailCheckStmt));
            mysqli_stmt_close($emailCheckStmt);
            continue;
        }
        $emailStillDue = mysqli_fetch_assoc(mysqli_stmt_get_result($emailCheckStmt));
        mysqli_stmt_close($emailCheckStmt);
        if(!$emailStillDue){
            continue;
        }

        $email = (string) ($candidate["email"] ?? "");
        if($email === "" || filter_var($email, FILTER_VALIDATE_EMAIL) === false){
            error_log("Unable to send " . $listingType . " renewal reminder: vendor email is missing or invalid.");
            continue;
        }

        $storeName = (string) ($candidate["store_name"] ?? "Vendor");
        $safeStoreName = htmlspecialchars($storeName, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
        $safeListingName = htmlspecialchars($listingName, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
        $subject = "Action required: renew your " . $listingType . " listing within 24 hours";
        $body = "<p>Hello " . $safeStoreName . ",</p>"
            . "<p>Please renew your " . $listingType . " listing, <strong>\"" . $safeListingName
            . "\"</strong>, in the next 24 hours or it will be taken down temporarily from the marketplace public listings.</p>"
            . "<p>After the 24-hour renewal window, the listing will be temporarily removed until you renew it. "
            . "Sign in to your Ultimate Vendor Center and open the Renewal page to renew.</p>";

        if(!sendUltimateMail($email, $storeName, $subject, $body)){
            error_log("Unable to deliver " . $listingType . " renewal reminder email for listing #" . $listingId . ".");
            continue;
        }

        $emailSentStmt = mysqli_prepare(
            $conn,
            "UPDATE " . $table . "
             SET availability_renewal_email_sent_at = NOW()
             WHERE id = ?
               AND last_availability_renewal = ?
               AND availability_renewal_due = ?
               AND availability_renewal_email_sent_at IS NULL"
        );
        if(!$emailSentStmt){
            error_log("Unable to prepare " . $listingType . " renewal email tracking: " . mysqli_error($conn));
            continue;
        }

        mysqli_stmt_bind_param($emailSentStmt, "iss", $listingId, $lastRenewal, $renewalDue);
        if(!mysqli_stmt_execute($emailSentStmt)){
            error_log("Unable to record " . $listingType . " renewal email delivery: " . mysqli_stmt_error($emailSentStmt));
        }
        mysqli_stmt_close($emailSentStmt);
    }
}

processListingRenewalReminders($conn, "products", "product_name", "product");
processListingRenewalReminders($conn, "services", "service_name", "service");

foreach(["products", "services"] as $table){
    $expireQuery = "
        UPDATE " . $table . "
        SET availability_status = 'Unavailable'
        WHERE approval_status = 'Approved'
          AND availability_status = 'Available'
          AND last_availability_renewal IS NOT NULL
          AND availability_renewal_due IS NOT NULL
          AND last_availability_renewal <= DATE_SUB(NOW(), INTERVAL 48 HOUR)
    ";
    if(!mysqli_query($conn, $expireQuery)){
        error_log("Unable to temporarily remove expired " . $table . " listings: " . mysqli_error($conn));
    }
}
