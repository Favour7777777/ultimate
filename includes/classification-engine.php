
<?php

/*
|--------------------------------------------------------------------------
| ULTIMATE CLASSIFICATION ENGINE
|--------------------------------------------------------------------------
| Reads Ultimate's classification knowledge and recommends
| Essentials or Royals based on matching rules.
|--------------------------------------------------------------------------
*/


function recommendListingTier(
    $conn,
    $category_id,
    $entity_type = "",
    $entity_name = "",
    $attribute = "",
    $price = null
){

    $scores = [
        "Essentials" => 0,
        "Royals" => 0
    ];


    /*
    |--------------------------------------------------------------------------
    | FIND CLASSIFICATION KNOWLEDGE
    |--------------------------------------------------------------------------
    */

    $query = "
        SELECT
            entity_type,
            entity_name,
            attribute,
            min_price,
            max_price,
            recommended_tier
        FROM ultimate_classification_knowledge
        WHERE category_id = ?
        AND status = 'Active'
    ";


    $stmt = mysqli_prepare($conn, $query);

    mysqli_stmt_bind_param(
        $stmt,
        "i",
        $category_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);


    /*
    |--------------------------------------------------------------------------
    | CHECK EACH RULE
    |--------------------------------------------------------------------------
    */

    while($rule = mysqli_fetch_assoc($result)){


        /* =========================
           EXACT ENTITY
        ========================= */

        if(
            $entity_name !== "" &&
            $rule["entity_name"] !== null &&
            strcasecmp(
                trim($entity_name),
                trim($rule["entity_name"])
            ) === 0
        ){

            $scores[
                $rule["recommended_tier"]
            ] += 5;

        }


        /* =========================
           ATTRIBUTE
        ========================= */

        if(
            $attribute !== "" &&
            $rule["attribute"] !== null &&
            strcasecmp(
                trim($attribute),
                trim($rule["attribute"])
            ) === 0
        ){

            $scores[
                $rule["recommended_tier"]
            ] += 3;

        }


        /* =========================
           PRICE RANGE
        ========================= */

        if(
            $price !== null &&
            $rule["min_price"] !== null &&
            $rule["max_price"] !== null &&
            $price >= $rule["min_price"] &&
            $price <= $rule["max_price"]
        ){

            $scores[
                $rule["recommended_tier"]
            ] += 1;

        }

    }


    mysqli_stmt_close($stmt);


    /*
    |--------------------------------------------------------------------------
    | FINAL RECOMMENDATION
    |--------------------------------------------------------------------------
    */

    if($scores["Royals"] > $scores["Essentials"]){

        return "Royals";

    }


    if($scores["Essentials"] > $scores["Royals"]){

        return "Essentials";

    }


    /*
    |--------------------------------------------------------------------------
    | NO CLEAR MATCH / TIE
    |--------------------------------------------------------------------------
    */

    return null;

}

