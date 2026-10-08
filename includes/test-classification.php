
<?php

require_once "../config.php";
require_once "classification-engine.php";

$category_id = 13;
$entity_type = "Price";
$entity_name = "";
$attribute = "";
$price = 60;

$recommendation = recommendListingTier(
    $conn,
    $category_id,
    $entity_type,
    $entity_name,
    $attribute,
    $price
);

echo "Recommended Tier: ";
echo $recommendation ?? "No clear recommendation";

