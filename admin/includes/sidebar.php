
<?php


$adminName = $_SESSION["admin_name"] ?? "Administrator";

$adminEmail = $_SESSION["admin_email"] ?? "";

$pendingPriorityPromotionResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS pending_count
     FROM gem_listing_promotions
     WHERE status = 'Pending'"
);
$pendingPriorityPromotions = 0;
if($pendingPriorityPromotionResult){
    $pendingPriorityPromotionData = mysqli_fetch_assoc($pendingPriorityPromotionResult);
    $pendingPriorityPromotions = (int) ($pendingPriorityPromotionData["pending_count"] ?? 0);
}else{
    error_log("Unable to count pending priority promotions: " . mysqli_error($conn));
}

?>


<!-- ========================================
        SIDEBAR
======================================== -->

<aside class="sidebar" id="adminSidebar">


    <!-- ====================================
            SIDEBAR HEADER
    ===================================== -->

    <div class="sidebar-header">


        <a
            href="dashboard.php"
            class="sidebar-brand"
        >


            <div class="brand-icon">

                <i class="fa-solid fa-crown"></i>

            </div>


            <div class="brand-text">

                <h2>

                    Ultimate

                </h2>

                <span>

                    Control Center

                </span>

            </div>


        </a>


        <!-- MOBILE CLOSE BUTTON -->

        <button
            type="button"
            class="sidebar-close"
            id="sidebarClose"
            aria-label="Close navigation"
        >

            <i class="fa-solid fa-xmark"></i>

        </button>


    </div>



    <!-- ====================================
            ADMIN PROFILE
    ===================================== -->

    <div class="sidebar-profile">


        <div class="sidebar-avatar">

            <?= strtoupper(
                substr(
                    htmlspecialchars($adminName),
                    0,
                    1
                )
            ); ?>

        </div>


        <div class="sidebar-profile-info">

            <strong>

                <?= htmlspecialchars($adminName); ?>

            </strong>


            <span>

                Administrator

            </span>

        </div>


        <span class="online-indicator"></span>


    </div>



    <!-- ====================================
            NAVIGATION
    ===================================== -->

    <nav class="sidebar-navigation">


        <!-- =================================
                MAIN
        ================================== -->

        <div class="navigation-section">


            <span class="navigation-title">

                MAIN

            </span>


            <a
                href="dashboard.php"
                class="navigation-item <?= ($currentPage === 'dashboard') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-grid-2"></i>

                </span>


                <span class="navigation-text">

                    Dashboard

                </span>


            </a>


        </div>



        <!-- =================================
                MARKETPLACE
        ================================== -->

        <div class="navigation-section">


            <span class="navigation-title">

                MARKETPLACE

            </span>


            <a
                href="product-categories.php"
                class="navigation-item <?= in_array($currentPage, ['product-categories', 'products'], true) ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-box"></i>

                </span>


                <span class="navigation-text">

                    Products

                </span>

            </a>


            



            <a
                href="categories.php"
                class="navigation-item <?= ($currentPage === 'categories') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-layer-group"></i>

                </span>


                <span class="navigation-text">

                    Categories

                </span>

            </a>

            

            <a
                href="service-categories.php"
                class="navigation-item <?= in_array($currentPage, ['service-categories', 'services'], true) ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-calendar-check"></i>

                </span>


                <span class="navigation-text">

                    Services

                </span>

            </a>

            <a
                href="reviews.php"
                class="navigation-item <?= ($currentPage === 'reviews&ratings') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-calendar-check"></i>

                </span>


                <span class="navigation-text">

                    Reviews&Ratings

                </span>

            </a>

            <a
                href="classification-knowledge.php"
                class="navigation-item <?= ($currentPage === 'Classification Knowledge') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-brain"></i>

                </span>


                <span class="navigation-text">

                    Classification Knowledge

                </span>

            </a>



            <a
                href="sellers.php"
                class="navigation-item <?= ($currentPage === 'sellers') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-store"></i>

                </span>


                <span class="navigation-text">

                    Sellers

                </span>

            </a>

            <a
                href="listing-reviews.php"
                class="navigation-item <?= ($currentPage === 'listing-reviews') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-clipboard-check"></i>

                </span>

                <span class="navigation-text">

                    Listing Reviews

                </span>

            </a>

            <a
                href="listing-reviews.php?promotion_only=1"
                class="navigation-item <?= ($currentPage === 'priority-approvals') ? 'active' : ''; ?>"
            >
                <span class="navigation-icon">
                    <i class="fa-solid fa-gem"></i>
                </span>
                <span class="navigation-text">Priority Approvals</span>
                <?php if(($pendingPriorityPromotions ?? 0) > 0): ?>
                    <span class="navigation-count"><?= $pendingPriorityPromotions > 99 ? "99+" : (int) $pendingPriorityPromotions; ?></span>
                <?php endif; ?>
            </a>

            <a
                href="gem-payments.php"
                class="navigation-item <?= ($currentPage === 'gem-payments') ? 'active' : ''; ?>"
            >
                <span class="navigation-icon">
                    <i class="fa-solid fa-gem"></i>
                </span>
                <span class="navigation-text">Promotional Gems</span>
            </a>


        </div>



        <!-- =================================
                MANAGEMENT
        ================================== -->

        <div class="navigation-section">


            <span class="navigation-title">

                MANAGEMENT

            </span>


            <a
                href="customers.php"
                class="navigation-item <?= ($currentPage === 'customers') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-users"></i>

                </span>


                <span class="navigation-text">

                    Customers

                </span>

            </a>



            <a
                href="orders.php"
                class="navigation-item <?= ($currentPage === 'orders') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-bag-shopping"></i>

                </span>


                <span class="navigation-text">

                    Orders

                </span>


                <span class="navigation-count">

                    0

                </span>

            </a>



            <a
                href="payments.php"
                class="navigation-item <?= ($currentPage === 'payments') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-credit-card"></i>

                </span>


                <span class="navigation-text">

                    Payments

                </span>

            </a>



            <a
                href="reviews.php"
                class="navigation-item <?= ($currentPage === 'reviews') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-star"></i>

                </span>


                <span class="navigation-text">

                    Reviews

                </span>

            </a>

            <a
                href="career-sections.php"
                class="navigation-item <?= ($currentPage === 'career-sections') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-briefcase"></i>

                </span>

                <span class="navigation-text">

                    Career Sections

                </span>

            </a>


        </div>



        <!-- =================================
                BUSINESS
        ================================== -->

        <div class="navigation-section">


            <span class="navigation-title">

                BUSINESS

            </span>


            <a
                href="analytics.php"
                class="navigation-item <?= ($currentPage === 'analytics') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-chart-line"></i>

                </span>


                <span class="navigation-text">

                    Analytics

                </span>

            </a>



            <a
                href="messages.php"
                class="navigation-item <?= ($currentPage === 'messages') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-message"></i>

                </span>


                <span class="navigation-text">

                    Messages

                </span>


                <span class="navigation-count">

                    0

                </span>

            </a>


        </div>

        <div class="navigation-section">
            <span class="navigation-title">CUSTOMER SUPPORT</span>
            <a
                href="support-questions.php"
                class="navigation-item <?= in_array($currentPage, ['support-questions'], true) ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-regular fa-comments"></i></span>
                <span class="navigation-text">Support Questions</span>
            </a>
            <a
                href="faqs.php"
                class="navigation-item <?= in_array($currentPage, ['faqs'], true) ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-book-open"></i></span>
                <span class="navigation-text">FAQ Management</span>
            </a>
        </div>



        <!-- =================================
                EDITORIAL
        ================================== -->

        <div class="navigation-section">

            <span class="navigation-title">BLOG</span>

            <a
                href="blog.php"
                class="navigation-item <?= in_array($currentPage, ['blog-overview', 'blog'], true) ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-book-open"></i></span>
                <span class="navigation-text">Blog Overview</span>
            </a>

            <a
                href="blog-posts.php"
                class="navigation-item <?= in_array($currentPage, ['blog-posts', 'blog-post-edit', 'blog-category'], true) ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-regular fa-newspaper"></i></span>
                <span class="navigation-text">All Articles</span>
            </a>

            <a
                href="blog-post-edit.php"
                class="navigation-item"
            >
                <span class="navigation-icon"><i class="fa-solid fa-pen-to-square"></i></span>
                <span class="navigation-text">Add New Article</span>
            </a>

            <a
                href="blog-categories.php"
                class="navigation-item <?= $currentPage === 'blog-categories' ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-layer-group"></i></span>
                <span class="navigation-text">Categories</span>
            </a>

            <a
                href="blog-settings.php"
                class="navigation-item <?= $currentPage === 'blog-settings' ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-sliders"></i></span>
                <span class="navigation-text">Blog Settings</span>
            </a>

        </div>



        <div class="navigation-section">

            <span class="navigation-title">NEWSROOM</span>

            <a
                href="news.php"
                class="navigation-item <?= in_array($currentPage, ['news-overview', 'news'], true) ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-bullhorn"></i></span>
                <span class="navigation-text">News Overview</span>
            </a>

            <a
                href="news-posts.php"
                class="navigation-item <?= $currentPage === 'news-posts' ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-regular fa-newspaper"></i></span>
                <span class="navigation-text">All News</span>
            </a>

            <a
                href="news-post-edit.php"
                class="navigation-item <?= $currentPage === 'news-post-edit' ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-pen-to-square"></i></span>
                <span class="navigation-text">Add News</span>
            </a>

            <a
                href="news-settings.php"
                class="navigation-item <?= $currentPage === 'news-settings' ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-sliders"></i></span>
                <span class="navigation-text">Newsroom Settings</span>
            </a>

        </div>


        <div class="navigation-section">
            <span class="navigation-title">WEBSITE CONTENT</span>
            <a
                href="privacy-policy.php"
                class="navigation-item <?= $currentPage === 'privacy-policy' ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-shield-halved"></i></span>
                <span class="navigation-text">Privacy Policy</span>
            </a>
            <a
                href="terms-conditions.php"
                class="navigation-item <?= $currentPage === 'terms-conditions' ? 'active' : ''; ?>"
            >
                <span class="navigation-icon"><i class="fa-solid fa-file-contract"></i></span>
                <span class="navigation-text">Terms &amp; Conditions</span>
            </a>
        </div>



        <!-- =================================
                SYSTEM
        ================================== -->

        <div class="navigation-section">


            <span class="navigation-title">

                SYSTEM

            </span>


            <a
                href="settings.php"
                class="navigation-item <?= ($currentPage === 'settings') ? 'active' : ''; ?>"
            >

                <span class="navigation-icon">

                    <i class="fa-solid fa-gear"></i>

                </span>


                <span class="navigation-text">

                    Settings

                </span>

            </a>


        </div>


    </nav>



    <!-- ====================================
            SIDEBAR BOTTOM
    ===================================== -->

    <div class="sidebar-bottom">


        <div class="sidebar-upgrade">


            <div class="upgrade-icon">

                <i class="fa-solid fa-gem"></i>

            </div>


            <div class="upgrade-text">

                <strong>

                    Ultimate Premium

                </strong>

                <span>

                    Your marketplace control center

                </span>

            </div>


        </div>



        <a
            href="logout.php"
            class="sidebar-logout"
        >

            <span class="logout-icon">

                <i class="fa-solid fa-right-from-bracket"></i>

            </span>


            <span>

                Logout

            </span>

        </a>


    </div>


</aside>


<!-- ========================================
        MOBILE SIDEBAR OVERLAY
========================================= -->

<div
    class="sidebar-overlay"
    id="sidebarOverlay"
></div>
