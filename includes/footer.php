<?php
$contactPageHref = "contact.php";
$documentRoot = realpath($_SERVER["DOCUMENT_ROOT"] ?? "");
$websiteRoot = realpath(__DIR__ . "/..");

if(
    $documentRoot !== false
    && $websiteRoot !== false
    && (
        $websiteRoot === $documentRoot
        || strpos($websiteRoot, $documentRoot . DIRECTORY_SEPARATOR) === 0
    )
){
    $relativeWebsiteRoot = substr($websiteRoot, strlen($documentRoot));
    $contactPageHref = "/"
        . trim(str_replace("\\", "/", $relativeWebsiteRoot), "/")
        . "/contact.php";
}
?>
<!--==================================================
                PREMIUM FOOTER
===================================================-->

<footer class="ultimate-footer">

    <!-- Decorative Background -->
    <div class="footer-glow glow-left"></div>
    <div class="footer-glow glow-right"></div>

    <!-- Animated Divider -->
    <div class="footer-divider"></div>

    <div class="footer-container">

        <!--=================================
                    BRAND
        =================================-->

        <div class="footer-brand">

            <h2 class="footer-logo">

                Ultimate

            </h2>

            <p class="footer-tagline">

                Everything you need.
                <br>
                All in one place.

            </p>

        </div>

        <!--=================================
                GLASS CARDS
        =================================-->

        <div class="footer-grid">

            <!-- Marketplace -->

            <div class="footer-card">

                <div class="footer-icon">

                    <i class="fa-solid fa-store"></i>

                </div>

                <h3>Marketplace</h3>

                <a href="coming-soon.php">Shop</a>

                <a href="coming-soon.php">Services</a>

                <a href="coming-soon.php">Vehicles</a>

                <a href="real-estate-webpage/index.php">Real Estate</a>

                <a href="Events-webpage/index.php">Events</a>

            </div>

            <!-- Company -->

            <div class="footer-card">

                <div class="footer-icon">

                    <i class="fa-solid fa-building"></i>

                </div>

                <h3>Company</h3>

                <a href="#">About Us</a>

                <a href="careers.php">Careers</a>

                <a href="<?= htmlspecialchars($contactPageHref, ENT_QUOTES, "UTF-8") ?>">Contact</a>

                <a href="blog.php">Blog</a>

                <a href="news.php">News</a>

            </div>

            <!-- Support -->

            <div class="footer-card">

                <div class="footer-icon">

                    <i class="fa-solid fa-headset"></i>

                </div>

                <h3>Support</h3>

                <a href="support.php">Help Center</a>

                <a href="faq.php">FAQs</a>

                <a href="privacy.php">Privacy Policy</a>

                <a href="terms-conditions.php">Terms & Conditions</a>

                

            </div>

            <!-- Community -->

            <div class="footer-card">

                <div class="footer-icon">

                    <i class="fa-solid fa-users"></i>

                </div>

                <h3>Community</h3>

                <a href="#"><i class="fa-brands fa-facebook"></i> Facebook</a>

                <a href="#"><i class="fa-brands fa-instagram"></i> Instagram</a>

                <a href="#"><i class="fa-brands fa-x-twitter"></i> X</a>

                <a href="#"><i class="fa-brands fa-linkedin"></i> LinkedIn</a>

                <a href="#"><i class="fa-brands fa-tiktok"></i> TikTok</a>

            </div>

        </div>

        <!--=================================
                NEWSLETTER
        =================================-->

        <div class="newsletter-box">

            <h3>

                Stay Updated

            </h3>

            <p>

                Get the latest products, services, exclusive offers,
                and marketplace updates delivered to your inbox.

            </p>

            <form class="newsletter-form">

                <input
                    type="email"
                    placeholder="Enter your email address"
                    required
                >

                <button type="submit">

                    Subscribe

                </button>

            </form>

        </div>

        <!--=================================
                TRUST STRIP
        =================================-->

        <div class="footer-trust">

            <div>

                <i class="fa-solid fa-shield-halved"></i>

                SSL Secured

            </div>

            <div>

                <i class="fa-solid fa-circle-check"></i>

                Verified Sellers

            </div>

            <div>

                <i class="fa-solid fa-credit-card"></i>

                Safe Payments

            </div>

            <div>

                <i class="fa-solid fa-star"></i>

                Trusted Marketplace

            </div>

        </div>

        <!--=================================
                BOTTOM
        =================================-->

        <div class="footer-bottom">

            <p>

                © 2026 Ultimate Marketplace.
                All Rights Reserved.

            </p>

            <p>

                Made with
                <i class="fa-solid fa-heart"></i>
                in Nigeria.

            </p>

        </div>

        <!--=================================
            FINAL MESSAGE
        =================================-->

        <div class="footer-ending">

            <p>

                You've reached the end...

                <br>

                <span>

                    ...or maybe it's just the beginning.

                </span>

            </p>

            <a href="view-categories.php">

                Explore Ultimate

                <i class="fa-solid fa-arrow-up-right-from-square"></i>

            </a>

        </div>

    </div>

</footer>
<!-- <script src="main.js"></script> -->