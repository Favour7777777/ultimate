<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/blog-functions.php";

$slug = $_GET["slug"] ?? "";
if(!is_string($slug) || $slug === "" || ultimateBlogLength($slug) > 180){
    http_response_code(404);
    $category = null;
    $postsResult = false;
    $totalPages = 0;
    $page = 1;
}else{
    $statement = mysqli_prepare(
        $conn,
        "SELECT id, category_name, slug, description, image
         FROM blog_categories WHERE slug = ? AND status = 'Published' LIMIT 1"
    );
    if(!$statement){
        die("Unable to load Blog category: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($statement, "s", $slug);
    mysqli_stmt_execute($statement);
    $category = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);

    $pageInput = filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    $page = $pageInput ?: 1;
    $perPage = 9;
    $totalPages = 0;
    $postsResult = false;
    if(!$category){
        http_response_code(404);
    }else{
        $countStatement = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS amount
             FROM blog_posts
             WHERE category_id = ? AND status = 'Published'
               AND (published_at IS NULL OR published_at <= NOW())"
        );
        mysqli_stmt_bind_param($countStatement, "i", $category["id"]);
        mysqli_stmt_execute($countStatement);
        $totalPosts = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($countStatement))["amount"];
        mysqli_stmt_close($countStatement);
        $totalPages = (int)ceil($totalPosts / $perPage);
        if($totalPages > 0 && $page > $totalPages){
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $postStatement = mysqli_prepare(
            $conn,
            "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.cover_image,
                    p.published_at, p.is_featured, c.category_name, c.slug AS category_slug
             FROM blog_posts p
             INNER JOIN blog_categories c ON c.id = p.category_id
             WHERE p.category_id = ? AND p.status = 'Published'
               AND c.status = 'Published'
               AND (p.published_at IS NULL OR p.published_at <= NOW())
             ORDER BY p.published_at DESC, p.created_at DESC
             LIMIT ? OFFSET ?"
        );
        if(!$postStatement){
            die("Unable to prepare category articles: " . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($postStatement, "iii", $category["id"], $perPage, $offset);
        if(!mysqli_stmt_execute($postStatement)){
            die("Unable to load category articles: " . mysqli_stmt_error($postStatement));
        }
        $postsResult = mysqli_stmt_get_result($postStatement);
    }
}
$title = $category ? $category["category_name"] . " | Ultimate Journal" : "Category not found | Ultimate Journal";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= $category ? ultimateBlogEscape($category["description"] ?? "") : "This editorial category is unavailable."; ?>">
    <title><?= ultimateBlogEscape($title); ?></title>
    <link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css"><link rel="stylesheet" href="blog.css">
</head>
<body class="journal-body">
<?php include __DIR__ . "/includes/navbar.php"; ?>
<main class="journal">
    <?php if($category): ?>
        <header class="journal-category-hero">
            <div class="journal-shell">
                <nav class="journal-breadcrumb" aria-label="Breadcrumb"><a href="blog.php">Journal</a><span>/</span><span><?= ultimateBlogEscape($category["category_name"]); ?></span></nav>
                <span class="journal-kicker">EXPLORE THE JOURNAL</span>
                <h1><?= ultimateBlogEscape($category["category_name"]); ?></h1>
                <?php if(trim($category["description"] ?? "") !== ""): ?><p><?= ultimateBlogEscape($category["description"]); ?></p><?php endif; ?>
                <?php if(!empty($category["image"])): ?><img src="<?= ultimateBlogEscape($category["image"]); ?>" alt="<?= ultimateBlogEscape($category["category_name"]); ?>" fetchpriority="high"><?php endif; ?>
            </div>
        </header>
        <section class="journal-shell journal-listing">
            <?php if($postsResult && mysqli_num_rows($postsResult) > 0): ?>
                <div class="journal-card-grid">
                    <?php while($blogCard = mysqli_fetch_assoc($postsResult)): ?><?php include __DIR__ . "/includes/blog-card.php"; ?><?php endwhile; ?>
                </div>
                <?php if($totalPages > 1): ?>
                    <nav class="journal-pagination" aria-label="Category article pages">
                        <?php if($page > 1): ?><a href="?slug=<?= rawurlencode($category["slug"]); ?>&amp;page=<?= $page - 1; ?>" aria-label="Previous page"><i class="fa-solid fa-arrow-left"></i></a><?php endif; ?>
                        <?php for($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
                            <?php if($pageNumber === $page): ?><span class="current" aria-current="page"><?= $pageNumber; ?></span><?php else: ?><a href="?slug=<?= rawurlencode($category["slug"]); ?>&amp;page=<?= $pageNumber; ?>"><?= $pageNumber; ?></a><?php endif; ?>
                        <?php endfor; ?>
                        <?php if($page < $totalPages): ?><a href="?slug=<?= rawurlencode($category["slug"]); ?>&amp;page=<?= $page + 1; ?>" aria-label="Next page"><i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="journal-empty"><i class="fa-regular fa-newspaper"></i><h3>Nothing published here just yet</h3><p>New stories in this category will appear when they're ready.</p></div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="journal-shell journal-listing"><div class="journal-empty"><i class="fa-regular fa-compass"></i><h3>Category not found</h3><p>This category may have moved or is not currently published.</p><a class="journal-button" href="blog.php">Return to the Journal</a></div></section>
    <?php endif; ?>
</main>
<?php include __DIR__ . "/includes/footer.php"; ?>
<script src="blog.js"></script>
</body>
</html>
