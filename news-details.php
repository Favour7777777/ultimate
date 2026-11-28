<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/news-functions.php";

$slug = $_GET["slug"] ?? "";
$article = null;
if(is_string($slug) && $slug !== "" && ultimateNewsLength($slug) <= 180){
    $statement = mysqli_prepare(
        $conn,
        "SELECT id, title, slug, excerpt, content, cover_image, published_at, created_at
         FROM news_articles
         WHERE slug = ? AND status = 'Published'
           AND (published_at IS NULL OR published_at <= NOW())
         LIMIT 1"
    );
    if(!$statement){
        throw new RuntimeException("Unable to prepare the announcement: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($statement, "s", $slug);
    if(!mysqli_stmt_execute($statement)){
        throw new RuntimeException("Unable to load the announcement: " . mysqli_stmt_error($statement));
    }
    $article = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);
}
if(!$article){
    http_response_code(404);
}
$relatedResult = false;
if($article){
    $relatedStatement = mysqli_prepare(
        $conn,
        "SELECT title, slug, excerpt, cover_image, published_at, created_at
         FROM news_articles
         WHERE status = 'Published' AND id <> ?
           AND (published_at IS NULL OR published_at <= NOW())
         ORDER BY COALESCE(published_at, created_at) DESC, id DESC
         LIMIT 3"
    );
    if(!$relatedStatement){
        throw new RuntimeException("Unable to prepare recent announcements: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($relatedStatement, "i", $article["id"]);
    if(!mysqli_stmt_execute($relatedStatement)){
        throw new RuntimeException("Unable to load recent announcements: " . mysqli_stmt_error($relatedStatement));
    }
    $relatedResult = mysqli_stmt_get_result($relatedStatement);
}

$dateValue = $article ? ($article["published_at"] ?: $article["created_at"]) : "";
$articleDate = $dateValue ? date("F j, Y", strtotime($dateValue)) : "";
$host = $_SERVER["HTTP_HOST"] ?? ($_SERVER["SERVER_NAME"] ?? "localhost");
if(!is_string($host) || preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $host) !== 1){
    $host = "localhost";
}
$origin = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off" ? "https://" : "http://") . $host;
$sitePath = str_replace("\\", "/", dirname($_SERVER["SCRIPT_NAME"] ?? "/news-details.php"));
$sitePath = $sitePath === "/" || $sitePath === "." ? "" : rtrim($sitePath, "/");
$canonicalUrl = $article ? $origin . $sitePath . "/news-details.php?slug=" . rawurlencode($article["slug"]) : "";
$description = $article ? trim($article["excerpt"] ?? "") : "This announcement is unavailable.";
$safeContent = $article ? ultimateNewsSanitizeHtml($article["content"]) : "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= ultimateNewsEscape($description); ?>">
    <?php if($article): ?><meta property="og:type" content="article"><meta property="og:title" content="<?= ultimateNewsEscape($article["title"]); ?>"><meta property="og:description" content="<?= ultimateNewsEscape($description); ?>"><?php if($article["cover_image"]): ?><meta property="og:image" content="<?= ultimateNewsEscape($origin . $sitePath . "/" . ltrim($article["cover_image"], "/")); ?>"><?php endif; ?><link rel="canonical" href="<?= ultimateNewsEscape($canonicalUrl); ?>"><?php endif; ?>
    <title><?= $article ? ultimateNewsEscape($article["title"]) . " | Ultimate Newsroom" : "Announcement not found | Ultimate Newsroom"; ?></title>
    <link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css"><link rel="stylesheet" href="news.css">
</head>
<body class="news-body">
<?php include __DIR__ . "/includes/navbar.php"; ?>
<main class="newsroom">
    <?php if($article): ?>
        <header class="news-article-head"><div class="news-shell"><a class="news-back" href="news.php"><i class="fa-solid fa-arrow-left"></i> Back to News</a><span class="news-eyebrow">ULTIMATE · OFFICIAL ANNOUNCEMENT</span><h1><?= ultimateNewsEscape($article["title"]); ?></h1><?php if($description !== ""): ?><p><?= ultimateNewsEscape($description); ?></p><?php endif; ?><time datetime="<?= ultimateNewsEscape(date("c", strtotime($dateValue))); ?>"><?= ultimateNewsEscape($articleDate); ?></time></div></header>
        <div class="news-shell news-article-wrap">
            <?php if($article["cover_image"]): ?><img class="news-article-cover" src="<?= ultimateNewsEscape($article["cover_image"]); ?>" alt="<?= ultimateNewsEscape($article["title"]); ?>"><?php endif; ?>
            <div class="news-article-layout"><article class="news-article-content"><?= $safeContent; ?></article><aside class="news-article-aside"><span class="news-kicker">SHARE THIS UPDATE</span><div class="news-share"><a href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($canonicalUrl); ?>" target="_blank" rel="noopener noreferrer" aria-label="Share on Facebook"><i class="fa-brands fa-facebook-f"></i></a><a href="https://www.linkedin.com/sharing/share-offsite/?url=<?= rawurlencode($canonicalUrl); ?>" target="_blank" rel="noopener noreferrer" aria-label="Share on LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a><a href="https://twitter.com/intent/tweet?url=<?= rawurlencode($canonicalUrl); ?>&amp;text=<?= rawurlencode($article["title"]); ?>" target="_blank" rel="noopener noreferrer" aria-label="Share on X"><i class="fa-brands fa-x-twitter"></i></a><a href="mailto:?subject=<?= rawurlencode($article["title"]); ?>&amp;body=<?= rawurlencode($canonicalUrl); ?>" aria-label="Share by email"><i class="fa-regular fa-envelope"></i></a></div><a class="news-text-link" href="news.php">Return to News <i class="fa-solid fa-arrow-right"></i></a></aside></div>
        </div>
        <?php if($relatedResult && mysqli_num_rows($relatedResult) > 0): ?><section class="news-shell news-related"><div class="news-section-head"><div><span class="news-kicker">MORE FROM ULTIMATE</span><h2>Recent news</h2></div><a class="news-text-link" href="news.php">View all news <i class="fa-solid fa-arrow-right"></i></a></div><div class="news-related-grid"><?php while($related = mysqli_fetch_assoc($relatedResult)): ?><article class="news-card"><a class="news-card-image" href="news-details.php?slug=<?= rawurlencode($related["slug"]); ?>"><?php if($related["cover_image"]): ?><img loading="lazy" src="<?= ultimateNewsEscape($related["cover_image"]); ?>" alt=""><?php else: ?><span class="news-image-mark" aria-hidden="true">U.</span><?php endif; ?></a><div class="news-card-copy"><span class="news-meta"><?= ultimateNewsEscape(date("F j, Y", strtotime($related["published_at"] ?: $related["created_at"]))); ?></span><h3><a href="news-details.php?slug=<?= rawurlencode($related["slug"]); ?>"><?= ultimateNewsEscape($related["title"]); ?></a></h3><?php if(trim($related["excerpt"] ?? "") !== ""): ?><p><?= ultimateNewsEscape($related["excerpt"]); ?></p><?php endif; ?></div></article><?php endwhile; ?></div></section><?php endif; ?>
    <?php else: ?>
        <section class="news-not-found"><div class="news-shell"><span class="news-eyebrow">ULTIMATE NEWSROOM</span><h1>This announcement isn't available.</h1><p>It may have been removed or is not currently published.</p><a class="news-button" href="news.php"><i class="fa-solid fa-arrow-left"></i> Return to News</a></div></section>
    <?php endif; ?>
</main>
<?php include __DIR__ . "/includes/footer.php"; ?>
</body>
</html>
