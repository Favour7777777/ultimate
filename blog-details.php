<?php
if(session_status() === PHP_SESSION_NONE){
    session_start();
}
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/blog-functions.php";

$slug = $_GET["slug"] ?? "";
$previewRequested = ($_GET["preview"] ?? "") === "1";
$isPreview = $previewRequested && isset($_SESSION["admin_id"]);
$post = null;
if(is_string($slug) && $slug !== "" && ultimateBlogLength($slug) <= 280){
    $query = "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.cover_image, p.meta_title,
                     p.meta_description, p.status, p.published_at, p.is_featured,
                     c.id AS category_id, c.category_name, c.slug AS category_slug, c.status AS category_status
              FROM blog_posts p
              INNER JOIN blog_categories c ON c.id = p.category_id
              WHERE p.slug = ?";
    if(!$isPreview){
        $query .= " AND p.status = 'Published' AND c.status = 'Published'
                    AND (p.published_at IS NULL OR p.published_at <= NOW())";
    }
    $query .= " LIMIT 1";
    $statement = mysqli_prepare($conn, $query);
    if(!$statement){
        die("Unable to prepare article: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($statement, "s", $slug);
    if(!mysqli_stmt_execute($statement)){
        die("Unable to load article: " . mysqli_stmt_error($statement));
    }
    $post = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);
}
if(!$post){
    http_response_code(404);
}

$relatedResult = false;
if($post && $post["status"] === "Published" && $post["category_status"] === "Published"){
    $relatedStatement = mysqli_prepare(
        $conn,
        "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.cover_image,
                p.published_at, p.is_featured, c.category_name, c.slug AS category_slug
         FROM blog_posts p
         INNER JOIN blog_categories c ON c.id = p.category_id
         WHERE p.category_id = ? AND p.id <> ? AND p.status = 'Published'
           AND c.status = 'Published'
           AND (p.published_at IS NULL OR p.published_at <= NOW())
         ORDER BY p.published_at DESC, p.created_at DESC
         LIMIT 3"
    );
    mysqli_stmt_bind_param($relatedStatement, "ii", $post["category_id"], $post["id"]);
    mysqli_stmt_execute($relatedStatement);
    $relatedResult = mysqli_stmt_get_result($relatedStatement);
}

$title = $post
    ? (trim($post["meta_title"] ?? "") !== "" ? $post["meta_title"] : $post["title"])
    : "Article not found | Ultimate Journal";
$description = $post
    ? (trim($post["meta_description"] ?? "") !== "" ? $post["meta_description"] : ($post["excerpt"] ?? ""))
    : "This article is unavailable.";
$readingMinutes = $post ? ultimateBlogReadingMinutes($post["content"]) : 1;
$articleDate = $post && $post["published_at"]
    ? date("F j, Y", strtotime($post["published_at"]))
    : "";
$sitePath = str_replace("\\", "/", dirname($_SERVER["SCRIPT_NAME"] ?? "/blog-details.php"));
$sitePath = $sitePath === "/" || $sitePath === "." ? "" : rtrim($sitePath, "/");
$siteOrigin = ((isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https://" : "http://")
    . ($_SERVER["HTTP_HOST"] ?? "");
$canonicalUrl = $post
    ? $siteOrigin . $sitePath . "/blog-details.php?slug=" . rawurlencode($post["slug"])
    : "";
$absoluteCoverImage = $post && $post["cover_image"]
    ? $siteOrigin . $sitePath . "/" . ltrim($post["cover_image"], "/")
    : "";
$safeArticleContent = $post ? ultimateBlogSanitizeHtml($post["content"]) : "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= ultimateBlogEscape($description); ?>">
    <?php if($post): ?><meta property="og:type" content="article"><meta property="og:title" content="<?= ultimateBlogEscape($title); ?>"><meta property="og:description" content="<?= ultimateBlogEscape($description); ?>"><?php if($absoluteCoverImage !== ""): ?><meta property="og:image" content="<?= ultimateBlogEscape($absoluteCoverImage); ?>"><?php endif; ?><link rel="canonical" href="<?= ultimateBlogEscape($canonicalUrl); ?>"><?php endif; ?>
    <title><?= ultimateBlogEscape($title); ?> | Ultimate Journal</title>
    <link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css"><link rel="stylesheet" href="blog.css">
</head>
<body class="journal-body">
<?php include __DIR__ . "/includes/navbar.php"; ?>
<main class="journal">
    <?php if($post): ?>
        <header class="journal-article-hero">
            <div class="journal-shell">
                <nav class="journal-breadcrumb" aria-label="Breadcrumb"><a href="blog.php">Journal</a><span>/</span><a href="blog-category.php?slug=<?= rawurlencode($post["category_slug"]); ?>"><?= ultimateBlogEscape($post["category_name"]); ?></a></nav>
                <?php if($isPreview): ?><div class="journal-preview-note">Preview mode · This article is <?= ultimateBlogEscape(strtolower($post["status"])); ?> and is not public.</div><?php endif; ?>
                <span class="journal-kicker"><a href="blog-category.php?slug=<?= rawurlencode($post["category_slug"]); ?>"><?= ultimateBlogEscape($post["category_name"]); ?></a></span>
                <h1><?= ultimateBlogEscape($post["title"]); ?></h1>
                <?php if(trim($post["excerpt"] ?? "") !== ""): ?><p class="journal-article-deck"><?= ultimateBlogEscape($post["excerpt"]); ?></p><?php endif; ?>
                <div class="journal-article-byline"><span>By Ultimate Editorial Team</span><?php if($articleDate !== ""): ?><time datetime="<?= ultimateBlogEscape(date("c", strtotime($post["published_at"]))); ?>"><?= ultimateBlogEscape($articleDate); ?></time><?php endif; ?><span><?= $readingMinutes; ?> min read</span></div>
            </div>
        </header>
        <div class="journal-shell">
            <?php if(!empty($post["cover_image"])): ?><img class="journal-article-cover" src="<?= ultimateBlogEscape($post["cover_image"]); ?>" alt="<?= ultimateBlogEscape($post["title"]); ?>"><?php endif; ?>
            <div class="journal-article-layout">
                <article class="journal-article-content"><?= $safeArticleContent; ?></article>
                <aside class="journal-article-side">
                    <h3>Share this story</h3>
                    <div class="journal-share">
                        <a href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($canonicalUrl); ?>" target="_blank" rel="noopener noreferrer" aria-label="Share on Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                        <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?= rawurlencode($canonicalUrl); ?>" target="_blank" rel="noopener noreferrer" aria-label="Share on LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
                        <a href="https://twitter.com/intent/tweet?url=<?= rawurlencode($canonicalUrl); ?>&amp;text=<?= rawurlencode($post["title"]); ?>" target="_blank" rel="noopener noreferrer" aria-label="Share on X"><i class="fa-brands fa-x-twitter"></i></a>
                        <a href="mailto:?subject=<?= rawurlencode($post["title"]); ?>&amp;body=<?= rawurlencode($canonicalUrl); ?>" aria-label="Share by email"><i class="fa-regular fa-envelope"></i></a>
                    </div>
                    <a class="journal-text-link" href="blog.php">Back to Journal <i class="fa-solid fa-arrow-right"></i></a>
                </aside>
            </div>
        </div>
        <?php if($relatedResult && mysqli_num_rows($relatedResult) > 0): ?>
            <section class="journal-related">
                <div class="journal-shell"><div class="journal-section-heading"><div><span class="journal-kicker">KEEP EXPLORING</span><h2>More from <?= ultimateBlogEscape($post["category_name"]); ?></h2></div><a class="journal-text-link" href="blog-category.php?slug=<?= rawurlencode($post["category_slug"]); ?>">View category <i class="fa-solid fa-arrow-right"></i></a></div>
                    <div class="journal-card-grid"><?php while($blogCard = mysqli_fetch_assoc($relatedResult)): ?><?php include __DIR__ . "/includes/blog-card.php"; ?><?php endwhile; ?></div>
                </div>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <section class="journal-shell journal-listing"><div class="journal-empty"><i class="fa-regular fa-file-lines"></i><h3>Article not found</h3><p>This story may have moved, or it is not currently available.</p><a class="journal-button" href="blog.php">Return to the Journal</a></div></section>
    <?php endif; ?>
</main>
<?php include __DIR__ . "/includes/footer.php"; ?>
<script src="blog.js"></script>
</body>
</html>
