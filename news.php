<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/news-functions.php";

$settings = array_merge([
    "hero_title" => "What's Happening at Ultimate",
    "hero_description" => "The official source for Ultimate announcements, business developments, partnerships, launches and important company updates.",
    "hero_image" => ""
], ultimateNewsSettings($conn));

$featuredStatement = mysqli_prepare(
    $conn,
    "SELECT id, title, slug, excerpt, cover_image, published_at, created_at
     FROM news_articles
     WHERE status = 'Published' AND is_featured = 1
       AND (published_at IS NULL OR published_at <= NOW())
     ORDER BY COALESCE(published_at, created_at) DESC, id DESC
     LIMIT 1"
);
if(!$featuredStatement || !mysqli_stmt_execute($featuredStatement)){
    throw new RuntimeException("Unable to load the featured announcement: " . ($featuredStatement ? mysqli_stmt_error($featuredStatement) : mysqli_error($conn)));
}
$featured = mysqli_fetch_assoc(mysqli_stmt_get_result($featuredStatement)) ?: null;
mysqli_stmt_close($featuredStatement);

$page = filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$page = $page ?: 1;
$perPage = 9;
$countResult = mysqli_query($conn, "SELECT COUNT(*) AS amount FROM news_articles WHERE status = 'Published' AND (published_at IS NULL OR published_at <= NOW())");
if(!$countResult){
    throw new RuntimeException("Unable to count published announcements: " . mysqli_error($conn));
}
$totalArticles = (int)mysqli_fetch_assoc($countResult)["amount"];
mysqli_free_result($countResult);
$totalPages = max(1, (int)ceil($totalArticles / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$latestStatement = mysqli_prepare(
    $conn,
    "SELECT id, title, slug, excerpt, cover_image, published_at, created_at, is_featured
     FROM news_articles
     WHERE status = 'Published' AND (published_at IS NULL OR published_at <= NOW())
     ORDER BY COALESCE(published_at, created_at) DESC, id DESC
     LIMIT ? OFFSET ?"
);
if(!$latestStatement){
    throw new RuntimeException("Unable to prepare published announcements: " . mysqli_error($conn));
}
mysqli_stmt_bind_param($latestStatement, "ii", $perPage, $offset);
if(!mysqli_stmt_execute($latestStatement)){
    throw new RuntimeException("Unable to load published announcements: " . mysqli_stmt_error($latestStatement));
}
$latestResult = mysqli_stmt_get_result($latestStatement);

$updatesStatement = mysqli_prepare(
    $conn,
    "SELECT id, title, slug, excerpt, published_at, created_at
     FROM news_articles
     WHERE status = 'Published' AND is_featured = 1
       AND (published_at IS NULL OR published_at <= NOW())
       AND (? = 0 OR id <> ?)
     ORDER BY COALESCE(published_at, created_at) DESC, id DESC
     LIMIT 3"
);
if(!$updatesStatement){
    throw new RuntimeException("Unable to prepare company updates: " . mysqli_error($conn));
}
$featuredId = $featured ? (int)$featured["id"] : 0;
mysqli_stmt_bind_param($updatesStatement, "ii", $featuredId, $featuredId);
if(!mysqli_stmt_execute($updatesStatement)){
    throw new RuntimeException("Unable to load company updates: " . mysqli_stmt_error($updatesStatement));
}
$updatesResult = mysqli_stmt_get_result($updatesStatement);
function ultimateNewsDate(array $article): string
{
    $date = $article["published_at"] ?: $article["created_at"];
    return $date ? date("F j, Y", strtotime($date)) : "";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= ultimateNewsEscape($settings["hero_description"]); ?>">
    <title><?= ultimateNewsEscape($settings["hero_title"]); ?> | Ultimate Newsroom</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="stylesheet" href="news.css">
</head>
<body class="news-body">
<?php include __DIR__ . "/includes/navbar.php"; ?>
<main class="newsroom">
    <section class="news-hero<?= $settings["hero_image"] !== "" ? " news-hero--image" : ""; ?>"<?php if($settings["hero_image"] !== ""): ?> style="--news-hero-image:url('<?= ultimateNewsEscape($settings["hero_image"]); ?>')"<?php endif; ?>>
        <div class="news-shell news-hero-content"><span class="news-eyebrow">ULTIMATE · OFFICIAL NEWSROOM</span><h1><?= ultimateNewsEscape($settings["hero_title"]); ?></h1><p><?= ultimateNewsEscape($settings["hero_description"]); ?></p><a class="news-button" href="#latest-news">Explore announcements <i class="fa-solid fa-arrow-down"></i></a></div>
        <span class="news-hero-mark" aria-hidden="true">U.</span>
    </section>

    <?php if($featured): ?>
        <section class="news-shell news-feature-section">
            <div class="news-section-head"><div><span class="news-kicker">THE LATEST DEVELOPMENT</span><h2>Featured announcement</h2></div><span class="news-section-note">A message from Ultimate</span></div>
            <article class="news-feature news-reveal">
                <a class="news-feature-image" href="news-details.php?slug=<?= rawurlencode($featured["slug"]); ?>" aria-label="Read <?= ultimateNewsEscape($featured["title"]); ?>"><?php if($featured["cover_image"]): ?><img src="<?= ultimateNewsEscape($featured["cover_image"]); ?>" alt="" fetchpriority="high"><?php else: ?><span class="news-image-mark" aria-hidden="true">U.</span><?php endif; ?></a>
                <div class="news-feature-copy"><span class="news-meta"><?= ultimateNewsEscape(ultimateNewsDate($featured)); ?> <span>·</span> Official announcement</span><h3><?= ultimateNewsEscape($featured["title"]); ?></h3><?php if(trim($featured["excerpt"] ?? "") !== ""): ?><p><?= ultimateNewsEscape($featured["excerpt"]); ?></p><?php endif; ?><a class="news-text-link" href="news-details.php?slug=<?= rawurlencode($featured["slug"]); ?>">Read announcement <i class="fa-solid fa-arrow-right"></i></a></div>
            </article>
        </section>
    <?php endif; ?>

    <section class="news-shell news-latest-section" id="latest-news">
        <div class="news-section-head"><div><span class="news-kicker">FROM THE COMPANY</span><h2>Latest news</h2></div><p>Official announcements and meaningful developments from across Ultimate.</p></div>
        <?php if(mysqli_num_rows($latestResult) > 0): ?>
            <div class="news-card-grid">
            <?php while($article = mysqli_fetch_assoc($latestResult)): ?>
                <article class="news-card news-reveal">
                    <a class="news-card-image" href="news-details.php?slug=<?= rawurlencode($article["slug"]); ?>" aria-label="Read <?= ultimateNewsEscape($article["title"]); ?>"><?php if($article["cover_image"]): ?><img loading="lazy" src="<?= ultimateNewsEscape($article["cover_image"]); ?>" alt=""><?php else: ?><span class="news-image-mark" aria-hidden="true">U.</span><?php endif; ?><?php if((int)$article["is_featured"]): ?><span class="news-card-badge">FEATURED</span><?php endif; ?></a>
                    <div class="news-card-copy"><span class="news-meta"><?= ultimateNewsEscape(ultimateNewsDate($article)); ?> <span>·</span> Company news</span><h3><a href="news-details.php?slug=<?= rawurlencode($article["slug"]); ?>"><?= ultimateNewsEscape($article["title"]); ?></a></h3><?php if(trim($article["excerpt"] ?? "") !== ""): ?><p><?= ultimateNewsEscape($article["excerpt"]); ?></p><?php endif; ?><a class="news-text-link" href="news-details.php?slug=<?= rawurlencode($article["slug"]); ?>">Read more <i class="fa-solid fa-arrow-right"></i></a></div>
                </article>
            <?php endwhile; ?>
            </div>
            <?php if($totalPages > 1): ?><nav class="news-pagination" aria-label="News pages"><?php if($page > 1): ?><a href="?page=<?= $page - 1; ?>#latest-news" aria-label="Previous page"><i class="fa-solid fa-arrow-left"></i></a><?php endif; ?><?php for($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?><a class="<?= $pageNumber === $page ? "is-current" : ""; ?>" href="?page=<?= $pageNumber; ?>#latest-news" <?= $pageNumber === $page ? 'aria-current="page"' : ""; ?>><?= $pageNumber; ?></a><?php endfor; ?><?php if($page < $totalPages): ?><a href="?page=<?= $page + 1; ?>#latest-news" aria-label="Next page"><i class="fa-solid fa-arrow-right"></i></a><?php endif; ?></nav><?php endif; ?>
        <?php else: ?>
            <div class="news-empty"><span class="news-kicker">OFFICIAL UPDATES</span><h3>News from Ultimate will appear here.</h3><p>There are no published announcements to display right now.</p></div>
        <?php endif; ?>
    </section>

    <section class="news-updates">
        <div class="news-shell news-updates-inner">
            <div><span class="news-kicker">IN FOCUS</span><h2>Company updates</h2><p>Important announcements selected by Ultimate.</p></div>
            <?php if(mysqli_num_rows($updatesResult) > 0): ?>
                <div class="news-update-list"><?php while($update = mysqli_fetch_assoc($updatesResult)): ?><a class="news-update" href="news-details.php?slug=<?= rawurlencode($update["slug"]); ?>"><span class="news-update-date"><?= ultimateNewsEscape(ultimateNewsDate($update)); ?></span><span class="news-update-title"><?= ultimateNewsEscape($update["title"]); ?></span><i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endwhile; ?></div>
            <?php else: ?>
                <p class="news-updates-empty">No additional featured announcements have been published yet.</p>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php include __DIR__ . "/includes/footer.php"; ?>
<script>
(function(){
    const items=document.querySelectorAll(".news-reveal");
    if(!("IntersectionObserver" in window)||window.matchMedia("(prefers-reduced-motion: reduce)").matches){items.forEach(function(item){item.classList.add("is-visible");});return;}
    const observer=new IntersectionObserver(function(entries){entries.forEach(function(entry){if(entry.isIntersecting){entry.target.classList.add("is-visible");observer.unobserve(entry.target);}});},{threshold:.12});
    items.forEach(function(item){observer.observe(item);});
}());
</script>
</body>
</html>
