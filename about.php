<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Learn about Ultimate, a digital marketplace connecting people, businesses, products and services.">
    <title>About Ultimate</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <style>
        .about-page {
            --about-purple: #a855f7;
            --about-muted: #b7b5c2;
            color: #fff;
            background: #08080c;
        }

        .about-shell {
            width: min(1120px, calc(100% - 48px));
            margin: 0 auto;
        }

        .about-hero {
            padding: 172px 0 90px;
            background:
                radial-gradient(ellipse at 50% 0, rgba(124, 58, 237, .2), transparent 58%),
                #08080c;
            text-align: center;
        }

        .about-eyebrow,
        .about-section-label {
            color: var(--about-purple);
            font-size: .78rem;
            font-weight: 600;
            letter-spacing: .16em;
            text-transform: uppercase;
        }

        .about-hero h1 {
            margin: 14px 0 10px;
            font-size: clamp(2.7rem, 7vw, 5rem);
            font-weight: 700;
            letter-spacing: -.045em;
            line-height: 1.08;
        }

        .about-hero h2 {
            margin-bottom: 24px;
            color: #d7c1f5;
            font-size: clamp(1.15rem, 2.7vw, 1.65rem);
            font-weight: 500;
        }

        .about-hero p {
            max-width: 790px;
            margin: 0 auto;
            color: var(--about-muted);
            font-size: 1.02rem;
            line-height: 1.9;
        }

        .about-section {
            padding: 76px 0;
            border-top: 1px solid rgba(255, 255, 255, .07);
        }

        .about-section h2 {
            margin: 10px 0 18px;
            font-size: clamp(1.8rem, 4vw, 2.5rem);
            font-weight: 600;
            letter-spacing: -.03em;
            line-height: 1.2;
        }

        .about-section p {
            color: var(--about-muted);
            font-size: .98rem;
            line-height: 1.85;
        }

        .about-intro {
            max-width: 820px;
        }

        .about-intro p + p {
            margin-top: 16px;
        }

        .about-purpose-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 48px;
        }

        .about-purpose {
            padding-left: 22px;
            border-left: 2px solid rgba(168, 85, 247, .65);
        }

        .about-purpose h2 {
            margin-top: 8px;
        }

        .about-section-heading {
            max-width: 660px;
            margin-bottom: 34px;
        }

        .about-category-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 16px;
        }

        .about-category {
            min-width: 0;
            padding: 22px 18px;
            border: 1px solid rgba(255, 255, 255, .09);
            border-radius: 14px;
            background: rgba(255, 255, 255, .025);
        }

        .about-category-icon {
            display: inline-flex;
            width: 40px;
            height: 40px;
            align-items: center;
            justify-content: center;
            margin-bottom: 17px;
            border-radius: 11px;
            background: rgba(168, 85, 247, .12);
            color: #c084fc;
            font-size: 1rem;
        }

        .about-category h3,
        .about-value h3 {
            margin-bottom: 8px;
            font-size: 1rem;
            font-weight: 600;
        }

        .about-category p,
        .about-value p {
            font-size: .87rem;
            line-height: 1.7;
        }

        .about-values {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 28px 36px;
        }

        .about-value {
            padding-top: 17px;
            border-top: 1px solid rgba(168, 85, 247, .35);
        }

        .about-commitment {
            display: grid;
            grid-template-columns: 220px minmax(0, 1fr);
            gap: 32px;
            align-items: start;
        }

        .about-commitment h2 {
            margin-top: 0;
        }

        .about-support {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            gap: 24px;
            align-items: center;
            padding: 30px;
            border: 1px solid rgba(168, 85, 247, .24);
            border-radius: 16px;
            background: linear-gradient(110deg, rgba(124, 58, 237, .12), rgba(255, 255, 255, .025));
        }

        .about-support-avatar {
            display: flex;
            width: 58px;
            height: 58px;
            align-items: center;
            justify-content: center;
            border-radius: 16px;
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            box-shadow: 0 8px 25px rgba(124, 58, 237, .28);
            color: #fff;
            font-size: 1.2rem;
        }

        .about-support h2 {
            margin: 7px 0 8px;
            font-size: clamp(1.5rem, 3vw, 2rem);
        }

        .about-support p {
            max-width: 590px;
        }

        .about-support-link {
            display: inline-flex;
            min-height: 46px;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 0 18px;
            border: 1px solid rgba(192, 132, 252, .5);
            border-radius: 8px;
            color: #fff;
            font-size: .9rem;
            font-weight: 500;
            text-decoration: none;
            white-space: nowrap;
            transition: background .2s ease, border-color .2s ease;
        }

        .about-support-link:hover,
        .about-support-link:focus-visible {
            border-color: #c084fc;
            background: rgba(168, 85, 247, .18);
        }

        @media (max-width: 900px) {
            .about-category-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .about-values {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .about-support {
                grid-template-columns: auto minmax(0, 1fr);
            }

            .about-support-link {
                grid-column: 2;
                justify-self: start;
            }
        }

        @media (max-width: 600px) {
            .about-shell {
                width: min(100% - 36px, 480px);
            }

            .about-hero {
                padding: 145px 0 66px;
            }

            .about-hero p,
            .about-section p {
                font-size: .92rem;
            }

            .about-section {
                padding: 56px 0;
            }

            .about-purpose-grid,
            .about-commitment {
                grid-template-columns: 1fr;
                gap: 30px;
            }

            .about-category-grid,
            .about-values {
                grid-template-columns: 1fr;
            }

            .about-category {
                display: grid;
                grid-template-columns: 40px minmax(0, 1fr);
                column-gap: 14px;
                align-items: center;
            }

            .about-category-icon {
                grid-row: span 2;
                margin: 0;
            }

            .about-category h3 {
                margin: 0 0 3px;
            }

            .about-support {
                grid-template-columns: 1fr;
                gap: 17px;
                padding: 23px;
            }

            .about-support-link {
                grid-column: auto;
                justify-self: start;
            }
        }
    </style>
</head>
<body>
    <?php include "includes/navbar.php"; ?>

    <main class="about-page">
        <section class="about-hero">
            <div class="about-shell">
                <span class="about-eyebrow">Get to know us</span>
                <h1>About Ultimate</h1>
                <h2>A Marketplace Built Around Possibilities.</h2>
                <p>
                    Ultimate is a digital marketplace designed to bring people, businesses,
                    products and services together in one accessible platform. We make it
                    easier for customers to discover what they need while giving individuals,
                    entrepreneurs and established businesses an opportunity to showcase what
                    they offer.
                </p>
            </div>
        </section>

        <div class="about-shell">
            <section class="about-section about-intro" aria-labelledby="about-who-title">
                <span class="about-section-label">Who we are</span>
                <h2 id="about-who-title">A marketplace for connection and discovery.</h2>
                <p>
                    Ultimate is more than a place to buy and sell. We are building a connected
                    marketplace where people can discover products, access services, explore
                    businesses and connect with trusted vendors.
                </p>
                <p>
                    Our goal is to simplify discovery, create opportunities and make everyday
                    transactions more accessible through technology.
                </p>
            </section>

            <section class="about-section about-purpose-grid" aria-label="Our mission and vision">
                <div class="about-purpose">
                    <span class="about-section-label">Our mission</span>
                    <h2>Make opportunity more accessible.</h2>
                    <p>
                        To create an accessible and reliable digital marketplace that connects
                        customers with products, services and businesses while empowering
                        vendors to grow, reach new audiences and create sustainable opportunities.
                    </p>
                </div>
                <div class="about-purpose">
                    <span class="about-section-label">Our vision</span>
                    <h2>Make discovery easier for everyone.</h2>
                    <p>
                        To become a globally recognized marketplace that makes discovering,
                        accessing and connecting with opportunities easier for everyone.
                    </p>
                </div>
            </section>

            <section class="about-section" aria-labelledby="about-discover-title">
                <div class="about-section-heading">
                    <span class="about-section-label">Explore the marketplace</span>
                    <h2 id="about-discover-title">What You Can Discover on Ultimate</h2>
                    <p>Explore a growing range of products, services and opportunities.</p>
                </div>
                <div class="about-category-grid">
                    <article class="about-category">
                        <span class="about-category-icon" aria-hidden="true"><i class="fa-solid fa-bag-shopping"></i></span>
                        <h3>Shop</h3>
                        <p>Discover groceries, fashion, beauty, electronics, home essentials and more.</p>
                    </article>
                    <article class="about-category">
                        <span class="about-category-icon" aria-hidden="true"><i class="fa-solid fa-screwdriver-wrench"></i></span>
                        <h3>Services</h3>
                        <p>Find professionals and businesses offering services across different industries.</p>
                    </article>
                    <article class="about-category">
                        <span class="about-category-icon" aria-hidden="true"><i class="fa-solid fa-car"></i></span>
                        <h3>Vehicles</h3>
                        <p>Explore vehicles and automotive-related offerings.</p>
                    </article>
                    <article class="about-category">
                        <span class="about-category-icon" aria-hidden="true"><i class="fa-solid fa-house"></i></span>
                        <h3>Real Estate</h3>
                        <p>Discover property opportunities.</p>
                    </article>
                    <article class="about-category">
                        <span class="about-category-icon" aria-hidden="true"><i class="fa-solid fa-layer-group"></i></span>
                        <h3>Other Categories</h3>
                        <p>Explore more industries and opportunities as Ultimate continues to grow.</p>
                    </article>
                </div>
            </section>

            <section class="about-section" aria-labelledby="about-why-title">
                <div class="about-section-heading">
                    <span class="about-section-label">Why Ultimate?</span>
                    <h2 id="about-why-title">Built around what matters.</h2>
                </div>
                <div class="about-values">
                    <article class="about-value">
                        <h3>Convenience</h3>
                        <p>Discover different products and services in one place.</p>
                    </article>
                    <article class="about-value">
                        <h3>Opportunity</h3>
                        <p>Give businesses and individuals a platform to showcase their offerings.</p>
                    </article>
                    <article class="about-value">
                        <h3>Trust</h3>
                        <p>Promote responsible marketplace participation through vendor approval and verification processes.</p>
                    </article>
                    <article class="about-value">
                        <h3>Discovery</h3>
                        <p>Make it easier to explore different categories and find relevant offerings.</p>
                    </article>
                    <article class="about-value">
                        <h3>Growth</h3>
                        <p>Build an environment where businesses and customers can grow together.</p>
                    </article>
                </div>
            </section>

            <section class="about-section about-commitment" aria-labelledby="about-commitment-title">
                <h2 id="about-commitment-title">Our Commitment</h2>
                <p>
                    We are committed to continuously improving Ultimate, strengthening trust,
                    improving the customer experience and creating more opportunities for the
                    people and businesses that use our platform.
                </p>
            </section>

            <section class="about-section" aria-labelledby="about-support-title">
                <div class="about-support">
                    <div class="about-support-avatar" aria-hidden="true">
                        <i class="fa-solid fa-sparkles"></i>
                    </div>
                    <div>
                        <span class="about-section-label">Ultimate Support</span>
                        <h2 id="about-support-title">We're Here to Help.</h2>
                        <p>
                            Have a question or need assistance? Our support team is here to help
                            you navigate Ultimate and get the assistance you need.
                        </p>
                    </div>
                    <a class="about-support-link" href="support.php">
                        Visit Support Centre
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </section>
        </div>
    </main>

    <?php include "includes/footer.php"; ?>
    <script>
        (function () {
            const navbar = document.querySelector(".navbar");
            const menuButton = document.querySelector(".menu-btn");
            const mobileMenu = document.querySelector(".mobile-menu");

            if (navbar) {
                window.addEventListener("scroll", function () {
                    navbar.classList.toggle("sticky", window.scrollY > 50);
                });
            }

            if (menuButton && mobileMenu) {
                menuButton.addEventListener("click", function () {
                    mobileMenu.classList.toggle("active");
                });
            }
        }());
    </script>
</body>
</html>
