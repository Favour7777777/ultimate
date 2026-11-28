<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/blog-functions.php";

$settings = ultimateBlogSettings($conn);
$featuredResult = mysqli_query(
    $conn,
    "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.cover_image, p.published_at,
            p.is_featured, c.category_name, c.slug AS category_slug
     FROM blog_posts p
     INNER JOIN blog_categories c ON c.id = p.category_id
     WHERE p.status = 'Published'
       AND c.status = 'Published'
       AND p.is_featured = 1
       AND (p.published_at IS NULL OR p.published_at <= NOW())
     ORDER BY p.published_at DESC, p.created_at DESC
     LIMIT 1"
);
if(!$featuredResult){
    die("Unable to load the featured story: " . mysqli_error($conn));
}
$featured = mysqli_fetch_assoc($featuredResult) ?: null;
$featuredId = $featured ? (int)$featured["id"] : 0;

$categoryResult = mysqli_query(
    $conn,
    "SELECT category_name, slug, description, image
     FROM blog_categories
     WHERE status = 'Published'
     ORDER BY created_at DESC
     LIMIT 8"
);
if(!$categoryResult){
    die("Unable to load Blog categories: " . mysqli_error($conn));
}

$latestSql = "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.cover_image,
                     p.published_at, p.is_featured, c.category_name, c.slug AS category_slug
              FROM blog_posts p
              INNER JOIN blog_categories c ON c.id = p.category_id
              WHERE p.status = 'Published' AND c.status = 'Published'
                AND (p.published_at IS NULL OR p.published_at <= NOW())";
if($featuredId > 0){
    $latestSql .= " AND p.id <> ?";
}
$latestSql .= " ORDER BY p.published_at DESC, p.created_at DESC LIMIT 6";
$latestStatement = mysqli_prepare($conn, $latestSql);
if(!$latestStatement){
    die("Unable to prepare latest stories: " . mysqli_error($conn));
}
if($featuredId > 0){
    mysqli_stmt_bind_param($latestStatement, "i", $featuredId);
}
if(!mysqli_stmt_execute($latestStatement)){
    die("Unable to load latest stories: " . mysqli_stmt_error($latestStatement));
}
$latestResult = mysqli_stmt_get_result($latestStatement);

$picksSql = "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.cover_image,
                    p.published_at, p.is_featured, c.category_name, c.slug AS category_slug
             FROM blog_posts p
             INNER JOIN blog_categories c ON c.id = p.category_id
             WHERE p.status = 'Published' AND c.status = 'Published'
               AND p.is_featured = 1
               AND (p.published_at IS NULL OR p.published_at <= NOW())";
if($featuredId > 0){
    $picksSql .= " AND p.id <> ?";
}
$picksSql .= " ORDER BY p.published_at DESC, p.created_at DESC LIMIT 3";
$picksStatement = mysqli_prepare($conn, $picksSql);
if(!$picksStatement){
    die("Unable to prepare editor picks: " . mysqli_error($conn));
}
if($featuredId > 0){
    mysqli_stmt_bind_param($picksStatement, "i", $featuredId);
}
if(!mysqli_stmt_execute($picksStatement)){
    die("Unable to load editor picks: " . mysqli_stmt_error($picksStatement));
}
$picksResult = mysqli_stmt_get_result($picksStatement);

$heroTitle = trim($settings["hero_title"] ?? "") ?: "The Ultimate Journal";
$heroDescription = trim($settings["hero_description"] ?? "");
$heroMedia = trim($settings["hero_media"] ?? "");
$heroMediaType = $settings["hero_media_type"] ?? "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= ultimateBlogEscape($settings["hero_description"] ?? ""); ?>">
    <title><?= ultimateBlogEscape($settings["hero_title"] ?? "The Ultimate Journal"); ?></title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="stylesheet" href="blog.css">
</head>
<body class="journal-body">
<?php include __DIR__ . "/includes/navbar.php"; ?>
<main class="journal">
    <section class="journal-hero">
        <?php if($heroMedia !== "" && $heroMediaType === "video"): ?>
            <video class="journal-hero-media" autoplay muted loop playsinline aria-hidden="true"><source src="<?= ultimateBlogEscape($heroMedia); ?>"></video>
        <?php elseif($heroMedia !== ""): ?>
            <img class="journal-hero-media" src="<?= ultimateBlogEscape($heroMedia); ?>" alt="" fetchpriority="high">
        <?php endif; ?>
        <div class="journal-shell journal-hero-inner">
            <span class="journal-eyebrow">ULTIMATE · IDEAS IN MOTION</span>
            <h1><?= ultimateBlogEscape($heroTitle); ?></h1>
            <?php if($heroDescription !== ""): ?><p><?= ultimateBlogEscape($heroDescription); ?></p><?php endif; ?>
            <div class="journal-hero-actions"><a class="journal-button" href="#latest-stories">Explore the stories <i class="fa-solid fa-arrow-down"></i></a><?php if($featured): ?><a class="journal-button journal-button--line" href="blog-details.php?slug=<?= rawurlencode($featured["slug"]); ?>">Read the featured story</a><?php endif; ?></div>
        </div>
        <div class="journal-scroll" aria-hidden="true">SCROLL TO EXPLORE</div>
    </section>

    <?php if(trim($settings["intro_title"] ?? "") !== "" || trim($settings["intro_text"] ?? "") !== ""): ?>
        <section class="journal-shell journal-intro journal-reveal">
            <div><span class="journal-kicker">A NOTE FROM ULTIMATE</span><?php if(trim($settings["intro_title"] ?? "") !== ""): ?><h2><?= ultimateBlogEscape($settings["intro_title"]); ?></h2><?php endif; ?></div>
            <?php if(trim($settings["intro_text"] ?? "") !== ""): ?><div class="journal-intro-copy"><?= ultimateBlogEscape($settings["intro_text"]); ?></div><?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="journal-shell journal-section">
        <div class="journal-section-heading"><div><span class="journal-kicker">THE COVER STORY</span><h2><?= ultimateBlogEscape($settings["featured_heading"] ?? "Featured story"); ?></h2></div><?php if(trim($settings["featured_description"] ?? "") !== ""): ?><p><?= ultimateBlogEscape($settings["featured_description"]); ?></p><?php endif; ?></div>
        <?php if($featured): ?>
            <?php
            $featureDate = $featured["published_at"] ? date("M j, Y", strtotime($featured["published_at"])) : "";
            $featureMinutes = ultimateBlogReadingMinutes($featured["content"]);
            ?>
            <article class="journal-feature journal-reveal">
                <a class="journal-feature-image<?= empty($featured["cover_image"]) ? " journal-feature-image--empty" : ""; ?>" href="blog-details.php?slug=<?= rawurlencode($featured["slug"]); ?>" aria-label="Read <?= ultimateBlogEscape($featured["title"]); ?>">
                    <?php if(!empty($featured["cover_image"])): ?><img src="<?= ultimateBlogEscape($featured["cover_image"]); ?>" alt="" loading="lazy"><?php else: ?><span class="journal-image-mark"><i class="fa-solid fa-feather-pointed"></i></span><?php endif; ?>
                </a>
                <div class="journal-feature-copy">
                    <div class="journal-feature-meta"><a href="blog-category.php?slug=<?= rawurlencode($featured["category_slug"]); ?>"><?= ultimateBlogEscape($featured["category_name"]); ?></a><?php if($featureDate !== ""): ?><span><?= ultimateBlogEscape($featureDate); ?></span><?php endif; ?><span><?= $featureMinutes; ?> min read</span></div>
                    <h3><?= ultimateBlogEscape($featured["title"]); ?></h3>
                    <?php if(trim($featured["excerpt"] ?? "") !== ""): ?><p><?= ultimateBlogEscape($featured["excerpt"]); ?></p><?php endif; ?>
                    <a class="journal-text-link" href="blog-details.php?slug=<?= rawurlencode($featured["slug"]); ?>">Read the story <i class="fa-solid fa-arrow-right"></i></a>
                </div>
            </article>
        <?php else: ?>
            <div class="journal-empty"><i class="fa-solid fa-feather-pointed"></i><h3>No featured story yet</h3><p>When an editor features a published article, it will take this place.</p></div>
        <?php endif; ?>
    </section>

    <section class="journal-section journal-editorial-band">
        <div class="journal-shell">
            <div class="journal-section-heading"><div><span class="journal-kicker">FIND YOUR THREAD</span><h2><?= ultimateBlogEscape($settings["categories_heading"] ?? "Explore categories"); ?></h2></div><?php if(trim($settings["categories_description"] ?? "") !== ""): ?><p><?= ultimateBlogEscape($settings["categories_description"]); ?></p><?php endif; ?></div>
            <?php if(mysqli_num_rows($categoryResult) > 0): ?>
                <div class="journal-category-grid">
                    <?php while($category = mysqli_fetch_assoc($categoryResult)): ?>
                        <a class="journal-category journal-reveal" href="blog-category.php?slug=<?= rawurlencode($category["slug"]); ?>">
                            <?php if(!empty($category["image"])): ?><img src="<?= ultimateBlogEscape($category["image"]); ?>" alt="" loading="lazy"><?php endif; ?>
                            <span class="journal-category-copy"><h3><?= ultimateBlogEscape($category["category_name"]); ?></h3><?php if(trim($category["description"] ?? "") !== ""): ?><p><?= ultimateBlogEscape($category["description"]); ?></p><?php endif; ?><span>Explore stories <i class="fa-solid fa-arrow-right"></i></span></span>
                        </a>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="journal-empty"><i class="fa-solid fa-layer-group"></i><h3>New perspectives are on the way</h3><p>Published editorial categories will appear here.</p></div>
            <?php endif; ?>
        </div>
    </section>

    <section class="journal-shell journal-section" id="latest-stories">
        <div class="journal-section-heading"><div><span class="journal-kicker">FRESH FROM THE JOURNAL</span><h2><?= ultimateBlogEscape($settings["latest_heading"] ?? "Latest stories"); ?></h2></div><?php if(trim($settings["latest_description"] ?? "") !== ""): ?><p><?= ultimateBlogEscape($settings["latest_description"]); ?></p><?php endif; ?></div>
        <?php if(mysqli_num_rows($latestResult) > 0): ?>
            <div class="journal-card-grid">
                <?php while($blogCard = mysqli_fetch_assoc($latestResult)): ?><?php include __DIR__ . "/includes/blog-card.php"; ?><?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="journal-empty"><i class="fa-regular fa-newspaper"></i><h3>Stories are taking shape</h3><p>Published articles will appear here as soon as they are ready.</p></div>
        <?php endif; ?>
    </section>

    <section class="journal-section journal-editorial-band">
        <div class="journal-shell">
            <div class="journal-section-heading"><div><span class="journal-kicker">SELECTED BY OUR EDITORS</span><h2><?= ultimateBlogEscape($settings["picks_heading"] ?? "Editor's picks"); ?></h2></div><?php if(trim($settings["picks_description"] ?? "") !== ""): ?><p><?= ultimateBlogEscape($settings["picks_description"]); ?></p><?php endif; ?></div>
            <?php if(mysqli_num_rows($picksResult) > 0): ?>
                <div class="journal-card-grid"><?php while($blogCard = mysqli_fetch_assoc($picksResult)): ?><?php include __DIR__ . "/includes/blog-card.php"; ?><?php endwhile; ?></div>
            <?php else: ?>
                <div class="journal-empty"><i class="fa-regular fa-star"></i><h3>No other editor picks yet</h3><p>More selected stories will appear here when an editor features them.</p></div>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php include __DIR__ . "/includes/footer.php"; ?>
<script src="blog.js"></script>
</body>
</html>
