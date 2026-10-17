
<?php

session_start();

header("Content-Type: application/json");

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


$category_id = filter_input(
    INPUT_POST,
    "category_id",
    FILTER_VALIDATE_INT
);

$product_name = trim($_POST["product_name"] ?? "");

$price = $_POST["price"] ?? "";

if (
    !$category_id ||
    $category_id <= 0 ||
    $product_name === "" ||
    $price === "" ||
    !is_numeric($price) ||
    (float) $price < 0
) {
    echo json_encode([
        "success" => false,
        "message" => "Enter the product name, category and a valid price."
    ]);

    exit();
}


$recommendedTier = recommendListingTier(
    $conn,
    $category_id,
    "Product",
    $product_name,
    "",
    (float) $price
);


echo json_encode([
    "success" => true,
    "recommended_tier" => $recommendedTier
]);
