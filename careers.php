<?php
session_start();
require_once "config.php";

$careerSections = [];
$careerSectionsError = false;
$careerSectionsStatement = mysqli_prepare(
    $conn,
    "SELECT section_name, description, career_link
     FROM career_sections
     WHERE status = ?
     ORDER BY created_at DESC, id DESC"
);

if ($careerSectionsStatement) {
    $publishedStatus = "Published";
    mysqli_stmt_bind_param($careerSectionsStatement, "s", $publishedStatus);
    if (mysqli_stmt_execute($careerSectionsStatement)) {
        $careerSectionsResult = mysqli_stmt_get_result($careerSectionsStatement);
        if ($careerSectionsResult) {
            while ($careerSection = mysqli_fetch_assoc($careerSectionsResult)) {
                $careerSections[] = $careerSection;
            }
        } else {
            error_log("Careers page result could not be read: " . mysqli_stmt_error($careerSectionsStatement));
            $careerSectionsError = true;
        }
    } else {
        error_log("Careers page sections query failed: " . mysqli_stmt_error($careerSectionsStatement));
        $careerSectionsError = true;
    }
    mysqli_stmt_close($careerSectionsStatement);
} else {
    error_log("Careers page query could not be prepared: " . mysqli_error($conn));
    $careerSectionsError = true;
}

function careersEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Explore careers across Ultimate's connected business ecosystem and learn about opportunities to contribute and grow.">
    <title>Careers at Ultimate</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <style>
        .careers-page { color:#fff; background:#08080c; }
        .careers-shell { width:min(1120px,calc(100% - 48px)); margin:0 auto; }
        .careers-hero { position:relative; overflow:hidden; padding:178px 0 94px; background:radial-gradient(ellipse at 50% 0,rgba(124,58,237,.22),transparent 58%),#08080c; text-align:center; }
        .careers-hero::after { position:absolute; right:-130px; bottom:-250px; width:440px; height:440px; border-radius:50%; background:rgba(124,58,237,.07); filter:blur(75px); content:""; pointer-events:none; }
        .careers-eyebrow { color:#c084fc; font-size:.78rem; font-weight:600; letter-spacing:.16em; text-transform:uppercase; }
        .careers-hero h1 { margin:15px 0 18px; font-size:clamp(2.6rem,7vw,4.8rem); font-weight:700; letter-spacing:-.045em; line-height:1.1; }
        .careers-hero p { max-width:790px; margin:0 auto; color:#c2bfca; font-size:1rem; line-height:1.9; }
        .careers-content { padding:74px 0 100px; }
        .careers-section-heading { max-width:700px; margin-bottom:30px; }
        .careers-section-heading h2 { margin:10px 0 10px; font-size:clamp(1.8rem,4vw,2.4rem); letter-spacing:-.03em; }
        .careers-section-heading p { color:#aaa7b2; font-size:.95rem; line-height:1.7; }
        .careers-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:18px; }
        .careers-card { display:flex; min-height:250px; flex-direction:column; align-items:flex-start; padding:25px; border:1px solid rgba(255,255,255,.09); border-radius:15px; background:linear-gradient(145deg,rgba(255,255,255,.045),rgba(255,255,255,.018)); animation:careersCardIn .5s ease both; transition:transform .22s ease,border-color .22s ease,background .22s ease; }
        .careers-card:hover { transform:translateY(-4px); border-color:rgba(168,85,247,.48); background:linear-gradient(145deg,rgba(124,58,237,.11),rgba(255,255,255,.025)); }
        .careers-card-mark { display:flex; width:42px; height:42px; align-items:center; justify-content:center; margin-bottom:19px; border:1px solid rgba(192,132,252,.2); border-radius:12px; background:rgba(168,85,247,.1); color:#c084fc; }
        .careers-card h3 { margin-bottom:10px; font-size:1.1rem; font-weight:600; }
        .careers-card p { margin-bottom:22px; color:#b7b4bf; font-size:.9rem; line-height:1.75; white-space:pre-line; }
        .careers-card-link { display:inline-flex; align-items:center; gap:9px; margin-top:auto; color:#d5b5ff; font-size:.88rem; font-weight:500; }
        .careers-card-link i { transition:transform .2s ease; }
        .careers-card:hover .careers-card-link i { transform:translateX(4px); }
        .careers-empty { padding:55px 24px; border:1px dashed rgba(255,255,255,.14); border-radius:15px; text-align:center; }
        .careers-empty i { margin-bottom:14px; color:#b77aff; font-size:1.6rem; }
        .careers-empty h3 { margin-bottom:8px; font-size:1.15rem; }
        .careers-empty p { color:#aaa7b2; font-size:.92rem; line-height:1.7; }
        .careers-error { margin-bottom:20px; padding:15px 18px; border:1px solid rgba(248,113,113,.28); border-radius:10px; background:rgba(127,29,29,.16); color:#fecaca; font-size:.9rem; line-height:1.65; }
        @keyframes careersCardIn { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
        @media(max-width:900px) { .careers-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media(max-width:600px) {
            .careers-shell { width:min(100% - 36px,480px); }
            .careers-hero { padding:150px 0 68px; }
            .careers-hero p { font-size:.92rem; }
            .careers-content { padding:56px 0 72px; }
            .careers-grid { grid-template-columns:1fr; }
            .careers-card { min-height:unset; padding:21px; }
        }
        @media(prefers-reduced-motion:reduce) {
            .careers-card { animation:none; transition:none; }
            .careers-card:hover { transform:none; }
            .careers-card-link i { transition:none; }
        }
    </style>
</head>
<body>
    <?php include "includes/navbar.php"; ?>
    <main class="careers-page">
        <section class="careers-hero">
            <div class="careers-shell">
                <span class="careers-eyebrow">Build what comes next</span>
                <h1>Careers at Ultimate</h1>
                <p>
                    Ultimate is a growing business ecosystem bringing together a range of
                    divisions, services and experiences. Across the company, people have the
                    opportunity to contribute their skills, help shape our vision and grow
                    alongside the work we do.
                </p>
            </div>
        </section>

        <section class="careers-content">
            <div class="careers-shell">
                <header class="careers-section-heading">
                    <span class="careers-eyebrow">Our business divisions</span>
                    <h2>Explore Careers at Ultimate</h2>
                    <p>
                        Discover the different parts of our business. Select a section to learn
                        more about its career opportunities.
                    </p>
                </header>

                <?php if ($careerSectionsError): ?>
                    <div class="careers-error" role="alert">
                        Career sections are temporarily unavailable. Please try again later.
                    </div>
                <?php elseif ($careerSections): ?>
                    <div class="careers-grid">
                        <?php foreach ($careerSections as $index => $section): ?>
                            <article class="careers-card" style="animation-delay:<?= (int) ($index % 6) * 55; ?>ms">
                                <span class="careers-card-mark" aria-hidden="true">
                                    <i class="fa-solid fa-briefcase"></i>
                                </span>
                                <h3><?= careersEscape($section["section_name"]); ?></h3>
                                <p><?= careersEscape($section["description"]); ?></p>
                                <a class="careers-card-link" href="<?= careersEscape($section["career_link"]); ?>">
                                    Explore this section
                                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                </a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="careers-empty">
                        <i class="fa-solid fa-compass" aria-hidden="true"></i>
                        <h3>New opportunities are taking shape</h3>
                        <p>Career sections will appear here as they become available.</p>
                    </div>
                <?php endif; ?>
            </div>
        </section>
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
