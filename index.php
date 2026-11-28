
<?php
session_start();

require "config.php";

$categoryQuery = "SELECT id, title, description, icon, image, page_link
                  FROM categories
                  ORDER BY created_at DESC
                  LIMIT 7";

$categoryResult = mysqli_query($conn, $categoryQuery);


?>

<?php

$handpickedProductsQuery = "
    SELECT
        products.id,
        products.product_name AS listing_name,
        products.price,
        products.discount_price,
        products.tier,
        products.is_priority_listing,
        products.image,
        categories.title AS category_name,
        product_subcategories.name AS subcategory_name,
        vendors.is_verified
    FROM products

    INNER JOIN categories
        ON products.category_id = categories.id

    LEFT JOIN product_subcategories
        ON product_subcategories.id = products.subcategory_id
        AND product_subcategories.category_id = products.category_id

    LEFT JOIN vendors
        ON vendors.id = products.vendor_id

    WHERE products.status = 'Active'
        AND (
            products.approval_status = 'Approved'
            OR (products.approval_status = 'Pending' AND products.vendor_id IS NULL)
        )
        AND products.availability_status = 'Available'
        AND (products.tier <> 'Royals' OR products.stock_quantity > 0)

    ORDER BY products.is_priority_listing DESC, RAND()

    LIMIT 6
";

$handpickedProductsStmt = mysqli_prepare($conn, $handpickedProductsQuery);

if(!$handpickedProductsStmt){
    die("Failed to prepare handpicked products: " . mysqli_error($conn));
}

if(!mysqli_stmt_execute($handpickedProductsStmt)){
    die("Failed to load handpicked products: " . mysqli_stmt_error($handpickedProductsStmt));
}

$handpickedProductsResult = mysqli_stmt_get_result($handpickedProductsStmt);

if(!$handpickedProductsResult){
    die("Failed to read handpicked products: " . mysqli_stmt_error($handpickedProductsStmt));
}

$handpickedProducts = [];
while($product = mysqli_fetch_assoc($handpickedProductsResult)){
    $product["listing_type"] = "Product";
    $handpickedProducts[] = $product;
}
mysqli_stmt_close($handpickedProductsStmt);

$handpickedServicesQuery = "
    SELECT
        services.id,
        services.service_name AS listing_name,
        services.price,
        services.discount_price,
        services.tier,
        services.is_priority_listing,
        services.image,
        categories.title AS category_name,
        service_subcategories.name AS subcategory_name,
        vendors.is_verified
    FROM services

    INNER JOIN categories
        ON services.category_id = categories.id

    LEFT JOIN service_subcategories
        ON service_subcategories.id = services.subcategory_id
        AND service_subcategories.category_id = services.category_id

    LEFT JOIN vendors
        ON vendors.id = services.vendor_id

    WHERE services.status = 'Active'
        AND (
            services.approval_status = 'Approved'
            OR (services.approval_status = 'Pending' AND services.vendor_id IS NULL)
        )
        AND services.availability_status = 'Available'

    ORDER BY services.is_priority_listing DESC, RAND()

    LIMIT 6
";

$handpickedServicesStmt = mysqli_prepare($conn, $handpickedServicesQuery);

if(!$handpickedServicesStmt){
    die("Failed to prepare handpicked services: " . mysqli_error($conn));
}

if(!mysqli_stmt_execute($handpickedServicesStmt)){
    die("Failed to load handpicked services: " . mysqli_stmt_error($handpickedServicesStmt));
}

$handpickedServicesResult = mysqli_stmt_get_result($handpickedServicesStmt);

if(!$handpickedServicesResult){
    die("Failed to read handpicked services: " . mysqli_stmt_error($handpickedServicesStmt));
}

$handpickedServices = [];
while($service = mysqli_fetch_assoc($handpickedServicesResult)){
    $service["listing_type"] = "Service";
    $handpickedServices[] = $service;
}
mysqli_stmt_close($handpickedServicesStmt);

shuffle($handpickedProducts);
shuffle($handpickedServices);
$handpickedListings = array_merge(
    array_splice($handpickedProducts, 0, 3),
    array_splice($handpickedServices, 0, 3)
);
$remainingHandpickedListings = array_merge($handpickedProducts, $handpickedServices);
shuffle($remainingHandpickedListings);
$handpickedListings = array_merge(
    $handpickedListings,
    array_slice($remainingHandpickedListings, 0, 6 - count($handpickedListings))
);
shuffle($handpickedListings);
usort(
    $handpickedListings,
    static function(array $left, array $right): int {
        return (int) ($right["is_priority_listing"] ?? 0)
            <=> (int) ($left["is_priority_listing"] ?? 0);
    }
);

$servicesQuery = "
    SELECT
        services.id,
        services.category_id,
        services.subcategory_id,
        services.service_name,
        services.description,
        services.price,
        services.discount_price,
        services.tier,
        services.duration,
        services.service_type,
        services.image,
        services.is_priority_listing,
        categories.title AS category_name
    FROM services
    INNER JOIN categories
        ON services.category_id = categories.id
    WHERE services.status = 'Active'
        AND (
            services.approval_status = 'Approved'
            OR (services.approval_status = 'Pending' AND services.vendor_id IS NULL)
        )
        AND services.availability_status = 'Available'
    ORDER BY services.is_priority_listing DESC, RAND()
    LIMIT 6
";

$servicesResult = mysqli_query($conn, $servicesQuery);

if(!$servicesResult){
    die("Failed to load services: " . mysqli_error($conn));
}

?>

<?php

require_once "config.php";

/* =========================================
   FETCH APPROVED REVIEWS
========================================= */

$testimonialQuery = "
    SELECT
        reviews.*,
        users.fullname
    FROM reviews

    INNER JOIN users
        ON reviews.user_id = users.id

    WHERE reviews.status = 'Approved'

    ORDER BY reviews.created_at DESC

    LIMIT 3
";

$testimonialResult = mysqli_query($conn, $testimonialQuery);

$vendorActionLink = "become-vendor.php";

if(isset($_SESSION["user_id"])){

    $user_id = (int) $_SESSION["user_id"];

    $vendorActionQuery = "
        SELECT id
        FROM vendors
        WHERE user_id = ?
        LIMIT 1
    ";

    $vendorActionStmt = mysqli_prepare($conn, $vendorActionQuery);

    if($vendorActionStmt){

        mysqli_stmt_bind_param($vendorActionStmt, "i", $user_id);
        mysqli_stmt_execute($vendorActionStmt);

        $vendorActionResult = mysqli_stmt_get_result($vendorActionStmt);

        if($vendorActionResult && mysqli_fetch_assoc($vendorActionResult)){
            $vendorActionLink = "vendor-dashboard-entry.php";
        }

        mysqli_stmt_close($vendorActionStmt);
    }
}

?>





<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Marketplace</title>

<link rel="stylesheet" href="styles.css">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">

</head>

<body>

<?php
include "includes/navbar.php";
?>

<!-- HERO -->

<section class="hero">

<div class="overlay"></div>


<!-- HERO CONTENT -->

<div class="hero-content">

<h1>

Everything You Need.<br>
One Marketplace.

</h1>

<p>

Products • Services • Rentals • Digital Solutions

</p>

<div class="search-box">

<i class="fa-solid fa-magnifying-glass"></i>

<input
type="text"
id="searchInput">

</div>

</div>

</section>

<!-- ==========================================
CHOOSE YOUR EXPERIENCE
========================================== -->

<section class="experience">

    <div class="experience-heading">

        <h2>Choose Your Experience</h2>

        <p>
            Find the shopping experience that suits your lifestyle and budget.
        </p>

    </div>

    <div class="experience-grid">

        <!-- Royals -->
         <div class="card-overlay"></div>
        <div class="experience-card royals">

            <div class="experience-content">

                <div class="experience-icon">

                    <i class="fa-solid fa-crown"></i>

                </div>

                <h3>Royals</h3>

                <p>

                    Luxury products, premium services,
                    exclusive brands and VIP experiences
                    designed for those who expect the very best.

                </p>

                <a href="coming-soon.php" class="experience-btn">

                    <span>Explore Royals</span>

                </a>

            </div>

        </div>

        <!-- Essentials -->

        <div class="experience-card essentials">

            <div class="card-overlay"></div>

            <div class="experience-content">

                <div class="experience-icon">

                    <i class="fa-solid fa-star"></i>

                </div>

                <h3>Essentials</h3>

                <p>

                    Affordable quality products,
                    trusted services and everyday
                    marketplace deals for everyone.

                </p>

                <a href="coming-soon.php" class="experience-btn">

                   <span> Explore Essentials</span>

                </a>

            </div>

        </div>

    </div>

</section>

<!--========================================
        EXPLORE EVERYTHING SECTION
=========================================-->

<section class="explore-section">

    <div class="explore-header">

        <h2>Explore Everything</h2>

        <p>
            From products to professional services, discover everything in one place.
        </p>

    </div>

    <div class="categories-grid">

        
        <?php while($category = mysqli_fetch_assoc($categoryResult)): ?>

    <a href="<?= htmlspecialchars($category['page_link'], ENT_QUOTES, 'UTF-8'); ?>" class="category-card">

        <img 
            src="admin/<?= htmlspecialchars($category['image']); ?>" 
            alt="<?= htmlspecialchars($category['title']); ?>"
        >

        <div class="category-overlay">

            <div class="category-icon">
                <i class="<?= htmlspecialchars($category['icon']); ?>"></i>
            </div>

            <h3><?= htmlspecialchars($category['title']); ?></h3>

        </div>

    </a>

<?php endwhile; ?>


    </div>

    <div class="view-all-container">

        <a href="view-categories.php" class="view-all-btn">
            View All Categories
        </a>

    </div>

</section>

<!--========================================
        HANDPICKED FOR YOU SECTION
=========================================-->

<section class="handpicked-section">

    <div class="handpicked-header">

        <h2>Handpicked for You</h2>

        <p>
            Discover our most popular products and services, carefully selected for you.
        </p>

    </div>


    <div class="handpicked-grid">

        <?php if(count($handpickedListings) > 0): ?>

            <?php foreach($handpickedListings as $listing): ?>

                <a
                    class="product-card"
                    href="<?= $listing['listing_type'] === 'Product' ? 'product-details.php' : 'service-details.php'; ?>?id=<?= (int)$listing['id']; ?>"
                >

                    <div class="product-image">

                        <img
                            src="admin/<?= htmlspecialchars($listing['image'], ENT_QUOTES, 'UTF-8'); ?>"
                            alt="<?= htmlspecialchars($listing['listing_name'], ENT_QUOTES, 'UTF-8'); ?>"
                            loading="lazy"
                        >

                        <span class="category-badge">
                            <?= htmlspecialchars($listing['category_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <?php if(!empty($listing['tier'])): ?>
                            <span class="tier-badge tier-badge-overlay">
                                <?= htmlspecialchars($listing['tier'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        <?php endif; ?>
                        <?php if((int) ($listing["is_priority_listing"] ?? 0) === 1): ?>
                            <span class="gem-priority-badge gem-priority-overlay"><i class="fa-solid fa-gem"></i> Priority Listing</span>
                        <?php endif; ?>

                    </div>


                    <div class="product-content">

                        <h3>
                            <?= htmlspecialchars($listing['listing_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </h3>

                        <div class="handpicked-labels">
                            <span class="handpicked-label">
                                <?= htmlspecialchars($listing['listing_type'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <?php if(!empty($listing['subcategory_name'])): ?>
                                <span class="handpicked-label">
                                    <?= htmlspecialchars($listing['subcategory_name'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            <?php endif; ?>
                            <?php if((int)($listing['is_verified'] ?? 0) === 1): ?>
                                <span class="handpicked-label">
                                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                    Verified Seller
                                </span>
                            <?php endif; ?>
                            <?php if((float)$listing['discount_price'] > 0): ?>
                                <span class="handpicked-label">
                                    Discount
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="price">

                            <?php if((float)$listing['discount_price'] > 0): ?>

                                <span>
                                    $<?= number_format((float)$listing['discount_price'], 2); ?>
                                </span>

                                <del>
                                    $<?= number_format((float)$listing['price'], 2); ?>
                                </del>

                            <?php else: ?>

                                $<?= number_format((float)$listing['price'], 2); ?>

                            <?php endif; ?>

                        </div>


                        <span class="details-btn">
                            View Details
                        </span>

                    </div>

                </a>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="handpicked-empty">
                <p>
                    No approved products or services are currently available.
                </p>
            </div>

        <?php endif; ?>


        <!-- View All -->

        <div class="view-all-container">

            <a
                href="view-products-categories.php"
                class="view-all-btn"
            >
                View All Products Categories
            </a>

        </div>

    </div>

</section>

<!--=========================================
        SERVICES YOU CAN BOOK
==========================================-->
<!--=========================================
        SERVICES YOU CAN BOOK
==========================================-->

<section class="services-section">

    <div class="services-header">

        <h2>Services You Can Book</h2>

        <p>
            Hire trusted professionals for every need.
        </p>

    </div>

    <div class="services-slider-wrapper">

        <button class="slider-btn prev-btn">
            <i class="fa-solid fa-chevron-left"></i>
        </button>

        <div class="services-slider">

            <?php if(mysqli_num_rows($servicesResult) > 0): ?>

                <?php while($service = mysqli_fetch_assoc($servicesResult)): ?>

                    <div class="service-card">

                        <img
                            src="admin/<?= htmlspecialchars($service['image']); ?>"
                            alt="<?= htmlspecialchars($service['service_name']); ?>"
                        >

                        <span class="tier-badge tier-badge-overlay">
                            <?= htmlspecialchars($service['tier']); ?>
                        </span>
                        <?php if((int) ($service["is_priority_listing"] ?? 0) === 1): ?>
                            <span class="gem-priority-badge gem-priority-overlay"><i class="fa-solid fa-gem"></i> Priority Listing</span>
                        <?php endif; ?>

                        <div class="service-overlay">

                            <div class="service-icon">
                                <i class="fa-solid fa-briefcase"></i>
                            </div>

                            <h3>
                                <?= htmlspecialchars($service['service_name']); ?>
                            </h3>

                            <span class="service-price">

                                <?php if(!empty($service['discount_price'])): ?>

                                    Starting from
                                    $<?= number_format($service['discount_price'], 2); ?>

                                <?php else: ?>

                                    Starting from
                                    $<?= number_format($service['price'], 2); ?>

                                <?php endif; ?>

                            </span>

                            <a
                                href="Services-webpage/index.php?<?= !empty($service['subcategory_id']) ? 'subcategory_id=' . (int)$service['subcategory_id'] : 'category_id=' . (int)$service['category_id']; ?>"
                                class="book-btn"
                            >
                                Book Now
                            </a>

                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="no-services">
                    <p>No services are currently available.</p>
                </div>

            <?php endif; ?>

        </div>

        <button class="slider-btn next-btn">
            <i class="fa-solid fa-chevron-right"></i>
        </button>

    </div>

</section>

<!--=========================================
        WHY CHOOSE ULTIMATE
==========================================-->

<section class="why-section">

    <div class="why-header">

        <h2>Why Choose Ultimate</h2>

        <p>
            We are committed to providing a secure, reliable and exceptional marketplace experience.
        </p>

    </div>

    <div class="why-grid">

        <!-- Card 1 -->

        <div class="why-card">

            <div class="why-icon">

                <i class="fa-solid fa-badge-check"></i>

            </div>

            <h3>Verified Sellers</h3>

            <p>
                Shop with confidence knowing every verified seller has been carefully reviewed for authenticity and quality service.
            </p>

        </div>

        <!-- Card 2 -->

        <div class="why-card">

            <div class="why-icon">

                <i class="fa-solid fa-truck-fast"></i>

            </div>

            <h3>Fast & Secure Delivery</h3>

            <p>
                Enjoy reliable delivery services with real-time tracking, ensuring your orders arrive safely and on time.
            </p>

        </div>

        <!-- Card 3 -->

        <div class="why-card">

            <div class="why-icon">

                <i class="fa-solid fa-shield-halved"></i>

            </div>

            <h3>Safe Payments</h3>

            <p>
                Every transaction is protected with secure payment technology to keep your personal and financial information safe.
            </p>

        </div>

        <!-- Card 4 -->

        <div class="why-card">

            <div class="why-icon">

                <i class="fa-solid fa-headset"></i>

            </div>

            <h3>24/7 Customer Support</h3>

            <p>
                Our friendly support team is always available to help you with bookings, purchases and marketplace enquiries.
            </p>

        </div>

    </div>

</section>

<!--=========================================
        WHAT OUR CUSTOMERS SAY
==========================================-->

<section class="testimonial-section">

    <div class="testimonial-header">

        <h2>What Our Customers Say</h2>

        <p>
            See why thousands of customers trust Ultimate.
        </p>

    </div>

    <div class="testimonial-wrapper">

        <!-- Previous -->

        <button class="testimonial-btn prev-testimonial">

            <i class="fa-solid fa-chevron-left"></i>

        </button>

        <!-- Slider -->

        <div class="testimonial-slider">

            <?php if(mysqli_num_rows($testimonialResult) > 0): ?>

    <?php while($testimonial = mysqli_fetch_assoc($testimonialResult)): ?>

        <div class="testimonial-card">

            <!-- CUSTOMER IMAGE -->
            <div class="customer-image">

                <img
                    src="images/customer1.jpg"
                    alt="<?= htmlspecialchars($testimonial["fullname"]); ?>"
                >

            </div>


            <!-- CUSTOMER NAME -->
            <h3>
                <?= htmlspecialchars($testimonial["fullname"]); ?>
            </h3>


            <!-- RATING -->
            <div class="stars">

                <?php for($i = 1; $i <= 5; $i++): ?>

                    <?php if($i <= $testimonial["rating"]): ?>

                        <i class="fa-solid fa-star"></i>

                    <?php else: ?>

                        <i class="fa-regular fa-star"></i>

                    <?php endif; ?>

                <?php endfor; ?>

            </div>


            <!-- CUSTOMER REVIEW -->
            <p>
                <?= nl2br(
                    htmlspecialchars($testimonial["review"])
                ); ?>
            </p>


            <!-- ADMIN REPLY -->
            <?php if(!empty($testimonial["admin_reply"])): ?>

                <div class="testimonial-admin-reply">

                    <strong>
                        <i class="fa-solid fa-reply"></i>
                        Ultimate's Reply
                    </strong>

                    <p>
                        <?= nl2br(
                            htmlspecialchars($testimonial["admin_reply"])
                        ); ?>
                    </p>

                </div>

            <?php endif; ?>


            <!-- VERIFIED CUSTOMER -->
            <span class="customer-city">
                Verified Ultimate Customer
            </span>

        </div>

    <?php endwhile; ?>

<?php else: ?>

    <div class="testimonial-empty">

        <i class="fa-regular fa-comment-dots"></i>

        <h3>No Reviews Yet</h3>

        <p>
            Be the first customer to share your experience with Ultimate.
        </p>

    </div>

<?php endif; ?>

        </div>

        <!-- Next -->

        <button class="testimonial-btn next-testimonial">

            <i class="fa-solid fa-chevron-right"></i>

        </button>

    </div>

</section>

<?php

$vendors = [];

$vendorQuery = "
    SELECT
        vendors.id,
        vendors.store_name,
        vendors.store_description,
        vendors.business_address,
        vendors.status,
        vendors.is_verified,
        vendors.created_at,

        categories.title AS category_name,

        users.profile_image

    FROM vendors

    INNER JOIN users
        ON vendors.user_id = users.id

    INNER JOIN categories
        ON vendors.category_id = categories.id

    WHERE vendors.status = 'Approved'

    AND vendors.is_verified = 1
    

    ORDER BY vendors.created_at DESC

    LIMIT 5
";

$result = mysqli_query($conn, $vendorQuery);

if($result){

    while($row = mysqli_fetch_assoc($result)){

        $vendors[] = $row;

    }

}

$spotlight = $vendors[0] ?? null;

?>

 <!-- FUTURE VERIFIED VENDORS:
     AND vendors.is_verified = 1
     -->


<!-- ==========================================
        FEATURED VENDORS
=========================================== -->

<section class="vendors-section">

    <div class="vendors-header">

        <h2>Featured Vendors</h2>

        <p>
            Meet our trusted marketplace partners delivering exceptional products and services every day.
        </p>

    </div>

    <?php if(!empty($vendors)): ?>

    <div class="vendors-showcase">


        <!-- LEFT SPOTLIGHT -->

        <div class="vendor-spotlight">

            <img
                src="<?= !empty($spotlight["profile_image"]) ? htmlspecialchars($spotlight["profile_image"]) : 'images/vendor-placeholder.jpg'; ?>"
                class="spotlight-bg"
                id="spotlightImage"
                alt="Vendor Background"
            >

            <div class="spotlight-overlay">

                <div class="verified-badge">

                    <i class="fa-solid fa-circle-check"></i>

                    Verified vendor

                </div>

                <div class="spotlight-content">


                    <div class="vendor-logo">

                        <img
                            src="<?= !empty($spotlight["profile_image"]) ? htmlspecialchars($spotlight["profile_image"]) : 'images/vendor-placeholder.jpg'; ?>"
                            id="spotlightLogo"
                            alt="Vendor Logo"
                        >

                    </div>


                    <h3 id="spotlightTitle">

                        <?= htmlspecialchars($spotlight["store_name"]); ?>

                    </h3>


                    <div class="spotlight-rating">

                        <i class="fa-solid fa-star"></i>

                        <span>Approved Vendor</span>

                    </div>


                    <div class="vendor-stats">

                        <div>

                            <h4 id="productsCount">

                                <?= htmlspecialchars($spotlight["category_name"]); ?>

                            </h4>

                            <span>Category</span>

                        </div>

                        <div>

                            <h4 id="followersCount">

                                Approved

                            </h4>

                            <span>Status</span>

                        </div>

                        <div>

                            <h4 id="cityName">

                                <?= htmlspecialchars($spotlight["business_address"]); ?>

                            </h4>

                            <span>Location</span>

                        </div>

                    </div>


                    <a href="vendor-store.php?id=<?= $spotlight["id"]; ?>" class="visit-store-btn">

                        Visit Store

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

            </div>

        </div>



        <!-- RIGHT LIST -->

        <div class="vendor-list">

            <?php foreach($vendors as $index => $vendor): ?>

            <div
                class="vendor-item <?= $index === 0 ? 'active' : ''; ?>"

                data-image="<?= !empty($vendor["profile_image"]) ? htmlspecialchars($vendor["profile_image"]) : 'images/vendor-placeholder.jpg'; ?>"

                data-logo="<?= !empty($vendor["profile_image"]) ? htmlspecialchars($vendor["profile_image"]) : 'images/vendor-placeholder.jpg'; ?>"

                data-title="<?= htmlspecialchars($vendor["store_name"]); ?>"

                data-products="<?= htmlspecialchars($vendor["category_name"]); ?>"

                data-followers="Approved"

                data-city="<?= htmlspecialchars($vendor["business_address"]); ?>"
            >

                <img
                    src="<?= !empty($vendor["profile_image"]) ? htmlspecialchars($vendor["profile_image"]) : 'images/vendor-placeholder.jpg'; ?>"
                    alt="<?= htmlspecialchars($vendor["store_name"]); ?>"
                >

                <div>

                    <h4>

                        <?= htmlspecialchars($vendor["store_name"]); ?>

                    </h4>

                    <span>

                        <?= htmlspecialchars($vendor["category_name"]); ?>

                    </span>

                </div>

            </div>

            <?php endforeach; ?>


            <a href="vendors.php" class="view-vendors-btn">

                View More Vendors

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        </div>

    </div>

    <?php else: ?>

    <div class="vendors-empty">

        <i class="fa-solid fa-store-slash"></i>

        <h3>No Featured Vendors Yet</h3>

        <p>
            Approved vendors will automatically appear here once their applications are approved.
        </p>

    </div>

    <?php endif; ?>

</section>
<!--=========================================
        TRENDING RIGHT NOW
==========================================-->

<section class="trending-section">

    <div class="trending-header">

        <h2>Trending Right Now</h2>

        <p>
            Discover the hottest products and services everyone is talking about today.
        </p>

    </div>

    <div class="trending-masonry">

        <!-- CARD 1 -->

        <article class="trend-card tall">

            <img src="images/nikeairmax.png" alt="Nike Sneakers">

            <div class="trend-overlay">

                <div class="trend-top">

                    <span class="trend-badge">

                        🔥 Trending

                    </span>

                    <button class="wishlist-btn">

                        <i class="fa-regular fa-heart"></i>

                    </button>

                </div>

                <div class="trend-content">

                    <span class="trend-category">

                        Fashion

                    </span>

                    <h3>Nike Air Max 2026</h3>

                    <div class="trend-rating">

                        ★★★★★

                        <span>(214)</span>

                    </div>

                    <h4>$189</h4>

                    <p>Nike Official Store</p>

                    <a href="#" class="quick-view">

                        Quick View

                    </a>

                </div>

            </div>

        </article>

        <!-- CARD 2 -->

        <article class="trend-card medium">

            <img src="images/macbook.jpg" alt="MacBook">

            <div class="trend-overlay">

                <div class="trend-top">

                    <span class="trend-badge">

                        🔥 Trending

                    </span>

                    <button class="wishlist-btn">

                        <i class="fa-regular fa-heart"></i>

                    </button>

                </div>

                <div class="trend-content">

                    <span class="trend-category">

                        Tech

                    </span>

                    <h3>MacBook Pro M6</h3>

                    <div class="trend-rating">

                        ★★★★★

                        <span>(180)</span>

                    </div>

                    <h4>$2,499</h4>

                    <p>Apple Store</p>

                    <a href="#" class="quick-view">

                        Quick View

                    </a>

                </div>

            </div>

        </article>

        <!-- CARD 3 -->

        <article class="trend-card wide">

            <img src="images/mercedes.jpg" alt="Mercedes">

            <div class="trend-overlay">

                <div class="trend-top">

                    <span class="trend-badge">

                        🔥 Trending

                    </span>

                    <button class="wishlist-btn">

                        <i class="fa-regular fa-heart"></i>

                    </button>

                </div>

                <div class="trend-content">

                    <span class="trend-category">

                        Vehicles

                    </span>

                    <h3>Mercedes G-Wagon 2026</h3>

                    <div class="trend-rating">

                        ★★★★★

                        <span>(75)</span>

                    </div>

                    <h4>$185,000</h4>

                    <p>Luxury Auto Hub</p>

                    <a href="#" class="quick-view">

                        Quick View

                    </a>

                </div>

            </div>

        </article>

        <!-- CARD 4 -->

        <article class="trend-card small">

            <img src="images/oudperfume.jpg" alt="Perfume">

            <div class="trend-overlay">

                <div class="trend-top">

                    <span class="trend-badge">

                        🔥 Trending

                    </span>

                    <button class="wishlist-btn">

                        <i class="fa-regular fa-heart"></i>

                    </button>

                </div>

                <div class="trend-content">

                    <span class="trend-category">

                        Beauty

                    </span>

                    <h3>Luxury Oud Perfume</h3>

                    <div class="trend-rating">

                        ★★★★★

                        <span>(143)</span>

                    </div>

                    <h4>$95</h4>

                    <p>Elite Fragrance</p>

                    <a href="#" class="quick-view">

                        Quick View

                    </a>

                </div>

            </div>

        </article>

        <!-- CARD 5 -->

        <article class="trend-card tall">

            <img src="images/luxury apartment.jpg" alt="Apartment">

            <div class="trend-overlay">

                <div class="trend-top">

                    <span class="trend-badge">

                        🔥 Trending

                    </span>

                    <button class="wishlist-btn">

                        <i class="fa-regular fa-heart"></i>

                    </button>

                </div>

                <div class="trend-content">

                    <span class="trend-category">

                        Real Estate

                    </span>

                    <h3>Luxury Smart Apartment</h3>

                    <div class="trend-rating">

                        ★★★★★

                        <span>(52)</span>

                    </div>

                    <h4>$450,000</h4>

                    <p>Prime Properties</p>

                    <a href="#" class="quick-view">

                        Quick View

                    </a>

                </div>

            </div>

        </article>

        <!-- CARD 6 -->

        <article class="trend-card medium">

            <img src="images/Gourmet_Beef_Burger.webp" alt="Burger">

            <div class="trend-overlay">

                <div class="trend-top">

                    <span class="trend-badge">

                        🔥 Trending

                    </span>

                    <button class="wishlist-btn">

                        <i class="fa-regular fa-heart"></i>

                    </button>

                </div>

                <div class="trend-content">

                    <span class="trend-category">

                        Food

                    </span>

                    <h3>Ultimate Gourmet Burger</h3>

                    <div class="trend-rating">

                        ★★★★☆

                        <span>(126)</span>

                    </div>

                    <h4>$24</h4>

                    <p>Foodie's Kitchen</p>

                    <a href="#" class="quick-view">

                        Quick View

                    </a>

                </div>

            </div>

        </article>

    </div>

    <div class="trending-footer">

        <a href="#" class="explore-trending-btn">

            Explore More Trending

            <i class="fa-solid fa-arrow-right"></i>

        </a>

    </div>

</section>

<!--==================================================
        BECOME A SELLER / SERVICE PROVIDER
===================================================-->

<section class="seller-section">

    <!-- Background Glow Shapes -->
    <div class="seller-background-shape shape-1"></div>
    <div class="seller-background-shape shape-2"></div>

    <div class="seller-container">

        <!-- =========================
                LEFT CONTENT
        ========================== -->

        <div class="seller-left">

            <span class="seller-tag">
                🚀 Start Your Business Journey
            </span>

            <h2>
                Become a Seller or Service Provider
            </h2>

            <p class="seller-description">
                Turn your passion into profit with Ultimate Marketplace. Whether
                you sell products, rent vehicles, list properties, or provide
                professional services, we give you everything you need to grow
                your business and reach thousands of customers.
            </p>

            <!-- Marketplace Statistics -->

            <div class="seller-stats">

                <div class="stat-box">

                    <h3>5,000+</h3>

                    <span>Active Sellers</span>

                </div>

                <div class="stat-box">

                    <h3>1,200+</h3>

                    <span>Service Providers</span>

                </div>

                <div class="stat-box">

                    <h3>98%</h3>

                    <span>Customer Satisfaction</span>

                </div>

                <div class="stat-box">

                    <h3>50K+</h3>

                    <span>Monthly Visitors</span>

                </div>

            </div>

            <!-- Benefits -->

            <div class="seller-benefits">

                <div class="benefit">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>Sell Unlimited Products</span>

                </div>

                <div class="benefit">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>Offer Professional Services</span>

                </div>

                <div class="benefit">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>Receive Secure Payments</span>

                </div>

                <div class="benefit">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>Manage Everything From One Dashboard</span>

                </div>

                <div class="benefit">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>Real-Time Orders & Notifications</span>

                </div>

                <div class="benefit">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>Reach Thousands of Customers</span>

                </div>

            </div>

            <!-- Buttons -->

            <div class="seller-buttons">

                <a href="<?= htmlspecialchars($vendorActionLink); ?>" class="seller-btn">

                    Start Selling Today

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

                <a href="<?= htmlspecialchars($vendorActionLink); ?>" class="login-link">

                    Already a Vendor? Signup / Login

                </a>

            </div>

        </div>

        <!-- =========================
                RIGHT CONTENT
        ========================== -->

        <div class="seller-right">

            <!-- Dashboard -->

            <div class="dashboard-card">

                <div class="dashboard-top">

                    <span class="dashboard-dot red"></span>

                    <span class="dashboard-dot yellow"></span>

                    <span class="dashboard-dot green"></span>

                </div>

                <div class="dashboard-body">

                    <h3>Ultimate Seller Dashboard</h3>

                    <div class="dashboard-grid">

                        <div class="dashboard-widget">

                            <i class="fa-solid fa-wallet"></i>

                            <h4>$24,580</h4>

                            <span>Total Earnings</span>

                        </div>

                        <div class="dashboard-widget">

                            <i class="fa-solid fa-cart-shopping"></i>

                            <h4>185</h4>

                            <span>New Orders</span>

                        </div>

                        <div class="dashboard-widget">

                            <i class="fa-solid fa-star"></i>

                            <h4>4.9</h4>

                            <span>Seller Rating</span>

                        </div>

                        <div class="dashboard-widget">

                            <i class="fa-solid fa-users"></i>

                            <h4>12,450</h4>

                            <span>Customers</span>

                        </div>

                    </div>

                </div>

            </div>

            <!-- Floating Notification Cards -->

            <div class="floating-card card-one">

                <i class="fa-solid fa-bag-shopping"></i>

                <div>

                    <h5>New Order</h5>

                    <span>2 Minutes Ago</span>

                </div>

            </div>

            <div class="floating-card card-two">

                <i class="fa-solid fa-money-bill-wave"></i>

                <div>

                    <h5>Payment Received</h5>

                    <span>$320.00</span>

                </div>

            </div>

            <div class="floating-card card-three">

                <i class="fa-solid fa-star"></i>

                <div>

                    <h5>New Review</h5>

                    <span>★★★★★</span>

                </div>

            </div>

        </div>

    </div>

</section>

<!--==================================================
                TAKE ULTIMATE EVERYWHERE
===================================================-->

<section class="mobile-app-section">

    <div class="app-glow glow-one"></div>
    <div class="app-glow glow-two"></div>

    <div class="mobile-app-container">

        <!--============================
                LEFT CONTENT
        =============================-->

        <div class="app-left">

            <span class="app-tag">

                📱 Mobile Experience

            </span>

            <h2>

                Take Ultimate Everywhere

            </h2>

            <p>

                Shop premium products, book trusted professionals,
                discover amazing properties, rent vehicles,
                and manage your business anytime,
                anywhere with the Ultimate Mobile App.

            </p>

            <!-- FEATURES -->

            <div class="app-features">

                <div class="app-feature">

                    <i class="fa-solid fa-bell"></i>

                    <span>Instant Notifications</span>

                </div>

                <div class="app-feature">

                    <i class="fa-solid fa-cart-shopping"></i>

                    <span>Faster Checkout</span>

                </div>

                <div class="app-feature">

                    <i class="fa-solid fa-heart"></i>

                    <span>Save Favorites</span>

                </div>

                <div class="app-feature">

                    <i class="fa-solid fa-location-dot"></i>

                    <span>Nearby Services</span>

                </div>

                <div class="app-feature">

                    <i class="fa-solid fa-comments"></i>

                    <span>In-App Messaging</span>

                </div>

                <div class="app-feature">

                    <i class="fa-solid fa-shield-halved"></i>

                    <span>Secure Payments</span>

                </div>

            </div>

            <!-- DOWNLOAD BUTTONS -->

            <div class="download-buttons">

                <a href="coming-soon.php" class="store-btn app-store">

                    <i class="fa-brands fa-apple"></i>

                    <div>

                        <small>Download on the</small>

                        <strong>App Store</strong>

                    </div>

                </a>

                <a href="coming-soon.php" class="store-btn play-store">

                    <i class="fa-brands fa-google-play"></i>

                    <div>

                        <small>GET IT ON</small>

                        <strong>Google Play</strong>

                    </div>

                </a>

            </div>

        </div>

        <!--============================
                RIGHT CONTENT
        =============================-->

        <div class="app-right">

            <!-- BACK PHONE -->

            <div class="phone phone-back">

                <img src="dashboard-removebg-preview.png" alt="Seller Dashboard">

            </div>

            <!-- FRONT PHONE -->

            <div class="phone phone-front">

                <img src="ChatGPT_Image_Jul_27__2026__03_24_48_PM-removebg-preview.png" alt="Ultimate Mobile App">

            </div>

            <!-- FLOATING CARD -->

            <div class="app-floating-card rating-card">

                <i class="fa-solid fa-star"></i>

                <div>

                    <h4>4.9 Rating</h4>

                    <span>Trusted by thousands</span>

                </div>

            </div>

            <div class="app-floating-card delivery-card">

                <i class="fa-solid fa-truck-fast"></i>

                <div>

                    <h4>Fast Delivery</h4>

                    <span>Across the country</span>

                </div>

            </div>

            <div class="app-floating-card secure-card">

                <i class="fa-solid fa-lock"></i>

                <div>

                    <h4>100% Secure</h4>

                    <span>Protected Payments</span>

                </div>

            </div>

        </div>

    </div>

</section>

<!--==================================================
                FINAL CALL TO ACTION
===================================================-->

<section class="final-cta">

    <!-- Background Glow -->
    <div class="cta-glow glow-left"></div>
    <div class="cta-glow glow-right"></div>

    <div class="cta-container">

        <span class="cta-badge">

            ✨ Join Thousands of Happy Customers & Businesses

        </span>

        <h2>

            Your Marketplace.
            <br>
            Your Services.
            <br>
            Your Future.

        </h2>

        <p>

            Whether you're shopping for everyday essentials,
            booking trusted professionals,
            discovering vehicles,
            exploring real estate,
            or growing your business,
            Ultimate brings everything together in one secure,
            modern marketplace built for everyone.

        </p>

        <!-- CTA BUTTONS -->

        <div class="cta-buttons">

            <a href="view-categories.php" class="cta-primary">

                <i class="fa-solid fa-compass"></i>

                Start Exploring

            </a>

            <a href="<?= htmlspecialchars($vendorActionLink); ?>" class="cta-secondary">

                <i class="fa-solid fa-store"></i>

                Become a Seller

            </a>

        </div>

        <!-- QUICK STATS -->

        <div class="cta-stats">

            <div class="cta-stat">

                <h3>50K+</h3>

                <span>Happy Customers</span>

            </div>

            <div class="cta-stat">

                <h3>5K+</h3>

                <span>Trusted Sellers</span>

            </div>

            <div class="cta-stat">

                <h3>10K+</h3>

                <span>Products & Services</span>

            </div>

            <div class="cta-stat">

                <h3>99%</h3>

                <span>Customer Satisfaction</span>

            </div>

        </div>

    </div>

</section>

<?php
include "includes/footer.php";
?>

<script src="main.js"></script>

</body>
</html>

<!-- stopped at 768px -->