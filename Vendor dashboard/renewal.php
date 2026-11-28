
<?php

session_start();
require_once "../config.php";
require_once "includes/listing-management.php";

$vendor = ultimateRequireApprovedVendor($conn);
$currentPage = "renewal";
$vendor_id = (int) $vendor["id"];
$csrfToken = ultimateVendorListingCsrfToken();
$renewalFlash = $_SESSION["vendor_renewal_flash"] ?? null;
unset($_SESSION["vendor_renewal_flash"]);


/* =========================
   FETCH VENDOR PRODUCTS
========================= */

$products = [];

if($vendor_id){

    $productQuery = "
        SELECT 
            id,
            product_name,
            tier,
            price,
            image,
            status,
            approval_status,
            last_availability_renewal,
            availability_renewal_due,
            availability_status
        FROM products
        WHERE vendor_id = ?
        ORDER BY created_at DESC
    ";

    $stmt = mysqli_prepare($conn, $productQuery);
    if(!$stmt){
        error_log("Unable to prepare vendor renewal product list: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to load your products.");
    }

    mysqli_stmt_bind_param($stmt, "i", $vendor_id);

    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to load vendor renewal products: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        http_response_code(500);
        exit("Unable to load your products.");
    }

    $productResult = mysqli_stmt_get_result($stmt);

    while($row = mysqli_fetch_assoc($productResult)){
        $products[] = $row;
    }

    mysqli_stmt_close($stmt);
}


/* =========================
   FETCH VENDOR SERVICES
========================= */

$services = [];

if($vendor_id){

    $serviceQuery = "
        SELECT 
            id,
            service_name,
            tier,
            price,
            image,
            status,
            approval_status,
            last_availability_renewal,
            availability_renewal_due,
            availability_status
        FROM services
        WHERE vendor_id = ?
        ORDER BY created_at DESC
    ";

    $stmt = mysqli_prepare($conn, $serviceQuery);
    if(!$stmt){
        error_log("Unable to prepare vendor renewal service list: " . mysqli_error($conn));
        http_response_code(500);
        exit("Unable to load your services.");
    }

    mysqli_stmt_bind_param($stmt, "i", $vendor_id);

    if(!mysqli_stmt_execute($stmt)){
        error_log("Unable to load vendor renewal services: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        http_response_code(500);
        exit("Unable to load your services.");
    }

    $serviceResult = mysqli_stmt_get_result($stmt);

    while($row = mysqli_fetch_assoc($serviceResult)){
        $services[] = $row;
    }

    mysqli_stmt_close($stmt);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Renewals | Ultimate Vendor Center</title>

    <link rel="stylesheet" href="css/includes.css">

    <link rel="stylesheet" href="css/renewal.css">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

</head>

<body>

<?php include "includes/sidebar.php"; ?>


<main class="vendor-main">

    <?php include "includes/topbar.php"; ?>


    <div class="renewal-content">


        <!-- PAGE HEADER -->

        <div class="renewal-header">

            <div>

                <span class="renewal-eyebrow">
                    AVAILABILITY MANAGEMENT
                </span>

                <h2>Listing Renewals</h2>

                <p>
                    Renewal opens after the first 24 hours. Listings that are
                    not renewed within 48 hours are temporarily removed from
                    public marketplace listings until renewed.
                </p>

            </div>

        </div>

            <?php if(is_array($renewalFlash) && isset($renewalFlash["message"])): ?>
                <div class="renewal-flash <?= ($renewalFlash["type"] ?? "") === "success" ? "is-success" : "is-error"; ?>" role="status">
                    <?= htmlspecialchars((string) $renewalFlash["message"], ENT_QUOTES, "UTF-8"); ?>
                </div>
            <?php endif; ?>


        <!-- =================================
             PRODUCTS RENEWAL
        ================================== -->

        <section class="renewal-section">


            <div class="section-heading">

                <div class="section-heading-icon">
                    <i class="fa-solid fa-box"></i>
                </div>

                <div>

                    <h3>Products Renewal</h3>

                    <p>
                        Manage availability for your marketplace products.
                    </p>

                </div>

            </div>



            <?php if(empty($products)): ?>


                <div class="renewal-empty">

                    <div class="empty-icon">
                        <i class="fa-solid fa-box-open"></i>
                    </div>

                    <h4>No Current Products</h4>

                    <p>
                        You currently have no products to renew.
                    </p>

                    <a href="products.php" class="renewal-action">

                        <i class="fa-solid fa-plus"></i>

                        Add Product

                    </a>

                </div>


            <?php else: ?>


                <div class="renewal-list">


                    <?php foreach($products as $product): ?>

                        <?php
                        $productRenewalDue = !empty($product["availability_renewal_due"])
                            ? strtotime((string) $product["availability_renewal_due"])
                            : false;
                        $productRenewalStarted = !empty($product["last_availability_renewal"])
                            ? strtotime((string) $product["last_availability_renewal"])
                            : false;
                        $productRenewalOpen = $productRenewalDue !== false
                            && $productRenewalDue <= time();
                        ?>

                        <article class="renewal-card">


                            <div class="renewal-card-image">

                                <img
                                    src="../<?= htmlspecialchars($product['image']); ?>"
                                    alt="<?= htmlspecialchars($product['product_name']); ?>"
                                >

                            </div>



                            <div class="renewal-card-info">

                                <h4>
                                    <?= htmlspecialchars($product['product_name']); ?>
                                </h4>

                                <span class="tier-badge">
                                    <?= htmlspecialchars($product['tier']); ?>
                                </span>

                                <span class="renewal-price">

                                    ₦<?= number_format($product['price'], 2); ?>

                                </span>


                                <?php if($product['approval_status'] === 'Pending'): ?>


                                    <span class="renewal-status pending">

                                        <i class="fa-solid fa-clock"></i>

                                        Pending Approval

                                    </span>


                                <?php elseif($product['approval_status'] === 'Rejected'): ?>


                                    <span class="renewal-status rejected">

                                        <i class="fa-solid fa-circle-xmark"></i>

                                        Rejected

                                    </span>


                                <?php elseif($product['availability_status'] === 'Unavailable'): ?>


                                    <span class="renewal-status unavailable">

                                        <i class="fa-solid fa-ban"></i>

                                        Unavailable

                                    </span>


                                <?php elseif($productRenewalOpen): ?>

                                    <span class="renewal-status awaiting">
                                        <i class="fa-solid fa-rotate"></i>
                                        Renewal due
                                    </span>

                                <?php elseif(empty($product['last_availability_renewal'])): ?>


                                    <span class="renewal-status awaiting">

                                        <i class="fa-solid fa-rotate"></i>

                                        Renewal Required

                                    </span>


                                <?php else: ?>


                                    <span class="renewal-status available">

                                        <i class="fa-solid fa-circle-check"></i>

                                        Available

                                    </span>


                                <?php endif; ?>

                                <?php if(
                                    $product['approval_status'] === 'Approved' &&
                                    $productRenewalDue !== false &&
                                    $productRenewalStarted !== false
                                ): ?>

                                    <div class="renewal-countdown"
                                        data-renewal-available-at="<?= (int) $productRenewalDue * 1000; ?>"
                                        data-takedown-at="<?= ((int) $productRenewalStarted + 48 * 60 * 60) * 1000; ?>">

                                        <i class="fa-regular fa-clock"></i>

                                        <span>
                                            <span data-countdown-message>Renewal available in</span>
                                            <strong class="countdown-time">--:--:--</strong>
                                        </span>

                                    </div>

                                <?php endif; ?>

                            </div>



                            <div class="renewal-card-action">


                                <?php if(
                                    $product['approval_status'] === 'Approved' &&
                                    $productRenewalDue !== false &&
                                    $productRenewalStarted !== false
                                ): ?>


                                    <form
                                        action="renew-listing.php"
                                        method="POST"
                                        data-renew-form
                                        <?= $productRenewalOpen ? "" : "hidden"; ?>
                                    >

                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8"); ?>">
                                        <input
                                            type="hidden"
                                            name="type"
                                            value="product"
                                        >

                                        <input
                                            type="hidden"
                                            name="listing_id"
                                            value="<?= $product['id']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="renew-btn"
                                        >

                                            <i class="fa-solid fa-rotate"></i>

                                            Renew

                                        </button>

                                    </form>

                                <?php elseif($product['approval_status'] === 'Approved'): ?>

                                    <span class="action-note">Renewal timer is not available yet</span>


                                <?php elseif($product['approval_status'] === 'Pending'): ?>


                                    <span class="action-note">
                                        Awaiting admin approval
                                    </span>


                                <?php elseif($product['approval_status'] === 'Rejected'): ?>


                                    <span class="action-note">
                                        Review required
                                    </span>


                                <?php endif; ?>


                            </div>


                        </article>


                    <?php endforeach; ?>


                </div>


            <?php endif; ?>


        </section>




        <!-- =================================
             SERVICES RENEWAL
        ================================== -->

        <section class="renewal-section">


            <div class="section-heading">

                <div class="section-heading-icon">
                    <i class="fa-solid fa-briefcase"></i>
                </div>

                <div>

                    <h3>Services Renewal</h3>

                    <p>
                        Manage availability for your marketplace services.
                    </p>

                </div>

            </div>



            <?php if(empty($services)): ?>


                <div class="renewal-empty">

                    <div class="empty-icon">
                        <i class="fa-solid fa-briefcase"></i>
                    </div>

                    <h4>No Current Services</h4>

                    <p>
                        You currently have no services to renew.
                    </p>

                    <a href="services.php" class="renewal-action">

                        <i class="fa-solid fa-plus"></i>

                        Add Service

                    </a>

                </div>


            <?php else: ?>


                <div class="renewal-list">


                    <?php foreach($services as $service): ?>

                        <?php
                        $serviceRenewalDue = !empty($service["availability_renewal_due"])
                            ? strtotime((string) $service["availability_renewal_due"])
                            : false;
                        $serviceRenewalStarted = !empty($service["last_availability_renewal"])
                            ? strtotime((string) $service["last_availability_renewal"])
                            : false;
                        $serviceRenewalOpen = $serviceRenewalDue !== false
                            && $serviceRenewalDue <= time();
                        ?>

                        <article class="renewal-card">


                            <div class="renewal-card-image">

                                <img
                                    src="../<?= htmlspecialchars($service['image']); ?>"
                                    alt="<?= htmlspecialchars($service['service_name']); ?>"
                                >

                            </div>



                            <div class="renewal-card-info">

                                <h4>
                                    <?= htmlspecialchars($service['service_name']); ?>
                                </h4>

                                <span class="tier-badge">
                                    <?= htmlspecialchars($service['tier']); ?>
                                </span>

                                <span class="renewal-price">

                                    ₦<?= number_format($service['price'], 2); ?>

                                </span>


                                <?php if($service['approval_status'] === 'Pending'): ?>


                                    <span class="renewal-status pending">

                                        <i class="fa-solid fa-clock"></i>

                                        Pending Approval

                                    </span>


                                <?php elseif($service['approval_status'] === 'Rejected'): ?>


                                    <span class="renewal-status rejected">

                                        <i class="fa-solid fa-circle-xmark"></i>

                                        Rejected

                                    </span>


                                <?php elseif($service['availability_status'] === 'Unavailable'): ?>


                                    <span class="renewal-status unavailable">

                                        <i class="fa-solid fa-ban"></i>

                                        Unavailable

                                    </span>


                                <?php elseif($serviceRenewalOpen): ?>

                                    <span class="renewal-status awaiting">
                                        <i class="fa-solid fa-rotate"></i>
                                        Renewal due
                                    </span>

                                <?php elseif(empty($service['last_availability_renewal'])): ?>


                                    <span class="renewal-status awaiting">

                                        <i class="fa-solid fa-rotate"></i>

                                        Renewal Required

                                    </span>


                                <?php else: ?>


                                    <span class="renewal-status available">

                                        <i class="fa-solid fa-circle-check"></i>

                                        Available

                                    </span>


                                <?php endif; ?>

                                <?php if(
                                    $service['approval_status'] === 'Approved' &&
                                    $serviceRenewalDue !== false &&
                                    $serviceRenewalStarted !== false
                                ): ?>

                                    <div class="renewal-countdown"
                                        data-renewal-available-at="<?= (int) $serviceRenewalDue * 1000; ?>"
                                        data-takedown-at="<?= ((int) $serviceRenewalStarted + 48 * 60 * 60) * 1000; ?>">

                                        <i class="fa-regular fa-clock"></i>

                                        <span>
                                            <span data-countdown-message>Renewal available in</span>
                                            <strong class="countdown-time">--:--:--</strong>
                                        </span>

                                    </div>

                                <?php endif; ?>


                            </div>



                            <div class="renewal-card-action">


                                <?php if(
                                    $service['approval_status'] === 'Approved' &&
                                    $serviceRenewalDue !== false &&
                                    $serviceRenewalStarted !== false
                                ): ?>


                                    <form
                                        action="renew-listing.php"
                                        method="POST"
                                        data-renew-form
                                        <?= $serviceRenewalOpen ? "" : "hidden"; ?>
                                    >

                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8"); ?>">
                                        <input
                                            type="hidden"
                                            name="type"
                                            value="service"
                                        >

                                        <input
                                            type="hidden"
                                            name="listing_id"
                                            value="<?= $service['id']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="renew-btn"
                                        >

                                            <i class="fa-solid fa-rotate"></i>

                                            Renew

                                        </button>

                                    </form>

                                <?php elseif($service['approval_status'] === 'Approved'): ?>

                                    <span class="action-note">Renewal timer is not available yet</span>


                                <?php elseif($service['approval_status'] === 'Pending'): ?>


                                    <span class="action-note">
                                        Awaiting admin approval
                                    </span>


                                <?php elseif($service['approval_status'] === 'Rejected'): ?>


                                    <span class="action-note">
                                        Review required
                                    </span>


                                <?php endif; ?>


                            </div>


                        </article>


                    <?php endforeach; ?>


                </div>


            <?php endif; ?>


        </section>


    </div>


    <?php include "includes/footer.php"; ?>


</main>


<script src="js/renewal.js"></script>

</body>

</html>

