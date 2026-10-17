
<?php

session_start();

header("Content-Type: application/json");


/* =========================
   ADMIN AUTHENTICATION
========================= */

if (!isset($_SESSION["admin_id"])) {

    http_response_code(401);

    echo json_encode([
        "success" => false,
        "message" => "Admin authentication required."
    ]);

    exit();
}


require_once "../config.php";
require_once "../includes/classification-engine.php";


/* =========================
   RECEIVE SERVICE DETAILS
========================= */

$category_id = filter_input(
    INPUT_POST,
    "category_id",
    FILTER_VALIDATE_INT
);

$service_name = trim(
    $_POST["service_name"] ?? ""
);

$price = $_POST["price"] ?? "";


/* =========================
   VALIDATE INPUT
========================= */

if (
    !$category_id ||
    $category_id <= 0 ||
    $service_name === "" ||
    $price === "" ||
    !is_numeric($price) ||
    !is_finite((float) $price) ||
    (float) $price < 0
) {

    echo json_encode([
        "success" => false,
        "message" => "Enter the service name, category and a valid price."
    ]);

    exit();
}


/* =========================
   GET TIER RECOMMENDATION
========================= */

$recommendedTier = recommendListingTier(
    $conn,
    $category_id,
    "Service",
    $service_name,
    "",
    (float) $price
);


/* =========================
   RETURN JSON
========================= */

echo json_encode([
    "success" => true,
    "recommended_tier" => $recommendedTier
]);

exit();
