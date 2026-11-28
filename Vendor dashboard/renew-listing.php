<?php

session_start();
require_once "../config.php";
require_once "includes/listing-management.php";

if($_SERVER["REQUEST_METHOD"] !== "POST"){
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

$vendor = ultimateRequireApprovedVendor($conn);
$vendorId = (int) $vendor["id"];
if(!ultimateVendorListingCsrfIsValid($_POST["csrf_token"] ?? null)){
    http_response_code(400);
    exit("Invalid request token. Reload the page and try again.");
}

$type = ultimateVendorListingPostString("type");
$listingId = filter_var(
    ultimateVendorListingPostString("listing_id"),
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
$tables = [
    "product" => "products",
    "service" => "services"
];

if(!isset($tables[$type]) || $listingId === false){
    $_SESSION["vendor_renewal_flash"] = [
        "type" => "error",
        "message" => "Select a valid approved listing to renew."
    ];
    header("Location: renewal.php");
    exit();
}

$table = $tables[$type];
$query = "
    UPDATE " . $table . "
    SET
        last_availability_renewal = NOW(),
        availability_renewal_due = DATE_ADD(NOW(), INTERVAL 24 HOUR),
        availability_renewal_reminder_sent_at = NULL,
        availability_renewal_email_sent_at = NULL,
        availability_status = 'Available'
    WHERE
        id = ?
        AND vendor_id = ?
        AND approval_status = 'Approved'
        AND availability_status IN ('Available', 'Unavailable')
        AND last_availability_renewal IS NOT NULL
        AND availability_renewal_due IS NOT NULL
        AND availability_renewal_due <= NOW()
";
$stmt = mysqli_prepare($conn, $query);
if(!$stmt){
    error_log("Unable to prepare vendor listing renewal: " . mysqli_error($conn));
    http_response_code(500);
    exit("Unable to renew this listing.");
}

mysqli_stmt_bind_param($stmt, "ii", $listingId, $vendorId);
if(!mysqli_stmt_execute($stmt)){
    error_log("Unable to renew vendor listing: " . mysqli_stmt_error($stmt));
    mysqli_stmt_close($stmt);
    http_response_code(500);
    exit("Unable to renew this listing.");
}
$renewed = mysqli_stmt_affected_rows($stmt) === 1;
mysqli_stmt_close($stmt);

$_SESSION["vendor_renewal_flash"] = [
    "type" => $renewed ? "success" : "error",
    "message" => $renewed
        ? "Listing renewed. Its next 24-hour countdown has started."
        : "This listing can only be renewed after its first 24-hour countdown and while approved."
];

header("Location: renewal.php");
exit();