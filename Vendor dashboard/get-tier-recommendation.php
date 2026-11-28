<?php

session_start();

header("Content-Type: application/json");

require_once "../config.php";
require_once "includes/listing-management.php";
require_once "../includes/classification-engine.php";

if($_SERVER["REQUEST_METHOD"] !== "POST"){
    http_response_code(405);
    header("Allow: POST");
    echo json_encode([
        "success" => false,
        "message" => "Method not allowed."
    ]);
    exit();
}

ultimateRequireApprovedVendor($conn);

$listingType = $_POST["listing_type"] ?? "";
$nameKey = $listingType === "product" ? "product_name" : "service_name";
$listingName = $_POST[$nameKey] ?? "";
$categoryId = filter_var(
    $_POST["category_id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
$priceInput = $_POST["price"] ?? "";

if(
    !in_array($listingType, ["product", "service"], true)
    || !is_string($listingName)
    || trim($listingName) === ""
    || strlen(trim($listingName)) > 255
    || $categoryId === false
    || !is_string($priceInput)
    || $priceInput === ""
    || !is_numeric($priceInput)
    || !is_finite((float) $priceInput)
    || (float) $priceInput < 0
){
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Enter the listing name, category and a valid price."
    ]);
    exit();
}

$recommendedTier = recommendListingTier(
    $conn,
    (int) $categoryId,
    ucfirst($listingType),
    trim($listingName),
    "",
    (float) $priceInput
);

echo json_encode([
    "success" => true,
    "recommended_tier" => $recommendedTier
]);
