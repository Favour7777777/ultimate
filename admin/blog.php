<?php
$currentPage = "blog-overview";
$pageTitle = "Blog Overview";
$pageDescription = "Editorial performance and recent articles.";
require_once __DIR__ . "/blog-bootstrap.php";

$counts = ["total" => 0, "Published" => 0, "Draft" => 0, "Archived" => 0, "categories" => 0];
$countsResult = mysqli_query(
    $conn,
    "SELECT status, COUNT(*) AS amount FROM blog_posts GROUP BY status"
);
if(!$countsResult){
    die("Unable to load blog statistics: " . mysqli_error($conn));
}
while($row = mysqli_fetch_assoc($countsResult)){
    $counts[$row["status"]] = (int)$row["amount"];
    $counts["total"] += (int)$row["amount"];
}
mysqli_free_result($countsResult);
$categoryResult = mysqli_query($conn, "SELECT COUNT(*) AS amount FROM blog_categories");
if(!$categoryResult){
    die("Unable to load blog categories: " . mysqli_error($conn));
}
$counts["categories"] = (int)mysqli_fetch_assoc($categoryResult)["amount"];
mysqli_free_result($categoryResult);

$recentResult = mysqli_query(
    $conn,
    "SELECT p.id, p.title, p.status, p.created_at, c.category_name
     FROM blog_posts p
     LEFT JOIN blog_categories c ON c.id = p.category_id
     ORDER BY p.created_at DESC
     LIMIT 8"
);
if(!$recentResult){
    die("Unable to load recent articles: " . mysqli_error($conn));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blog Overview | Ultimate Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css">
    <link rel="stylesheet" href="assets/css/blog-admin.css">
</head>
<body>
    <?php include __DIR__ . "/includes/sidebar.php"; ?>
    <main class="admin-main">
        <?php include __DIR__ . "/includes/topbar.php"; ?>
        <section class="admin-content blog-admin">
            <div class="blog-admin-head">
                <div><span class="blog-kicker">ULTIMATE JOURNAL</span><h2>Editorial overview</h2><p>A live snapshot of your blog content.</p></div>
                <a class="blog-button" href="blog-post-edit.php"><i class="fa-solid fa-plus"></i> New article</a>
            </div>
            <div class="blog-stat-grid">
                <article class="blog-stat"><span>Total articles</span><strong><?= $counts["total"]; ?></strong><i class="fa-regular fa-newspaper"></i></article>
                <article class="blog-stat"><span>Published</span><strong><?= $counts["Published"]; ?></strong><i class="fa-solid fa-circle-check"></i></article>
                <article class="blog-stat"><span>Drafts</span><strong><?= $counts["Draft"]; ?></strong><i class="fa-regular fa-file-lines"></i></article>
                <article class="blog-stat"><span>Archived</span><strong><?= $counts["Archived"]; ?></strong><i class="fa-solid fa-box-archive"></i></article>
                <article class="blog-stat"><span>Categories</span><strong><?= $counts["categories"]; ?></strong><i class="fa-solid fa-layer-group"></i></article>
            </div>
            <div class="blog-admin-columns">
                <section class="blog-panel">
                    <div class="blog-panel-head"><div><h3>Recently created</h3><p>Your latest editorial work</p></div><a href="blog-posts.php">All articles <i class="fa-solid fa-arrow-right"></i></a></div>
                    <?php if(mysqli_num_rows($recentResult) > 0): ?>
                        <div class="blog-table-wrap"><table class="blog-table"><thead><tr><th>Article</th><th>Category</th><th>Status</th><th>Created</th><th></th></tr></thead><tbody>
                            <?php while($post = mysqli_fetch_assoc($recentResult)): ?>
                                <tr>
                                    <td><strong><?= ultimateBlogEscape($post["title"]); ?></strong></td>
                                    <td><?= ultimateBlogEscape($post["category_name"] ?? "Uncategorised"); ?></td>
                                    <td><span class="blog-status blog-status--<?= strtolower(ultimateBlogEscape($post["status"])); ?>"><?= ultimateBlogEscape($post["status"]); ?></span></td>
                                    <td><?= ultimateBlogEscape(date("M d, Y", strtotime($post["created_at"]))); ?></td>
                                    <td><a class="blog-icon-link" aria-label="Edit article" href="blog-post-edit.php?id=<?= (int)$post["id"]; ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i></a></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody></table></div>
                    <?php else: ?>
                        <div class="blog-empty"><i class="fa-solid fa-feather-pointed"></i><h3>Your editorial space is ready</h3><p>Articles you create will appear here. No sample content has been added.</p><a class="blog-button" href="blog-post-edit.php">Create your first article</a></div>
                    <?php endif; ?>
                </section>
                <aside class="blog-panel blog-shortcuts"><span class="blog-kicker">WORKSPACE</span><h3>Shape the publication</h3><a href="blog-posts.php"><i class="fa-regular fa-newspaper"></i><span>All articles<small>Write, edit and publish stories</small></span><i class="fa-solid fa-arrow-right"></i></a><a href="blog-categories.php"><i class="fa-solid fa-layer-group"></i><span>Categories<small>Organise the editorial library</small></span><i class="fa-solid fa-arrow-right"></i></a><a href="blog-settings.php"><i class="fa-solid fa-sliders"></i><span>Blog settings<small>Manage homepage content and media</small></span><i class="fa-solid fa-arrow-right"></i></a></aside>
            </div>
        </section>
        <?php include __DIR__ . "/includes/footer.php"; ?>
    </main>
</body>
</html>
