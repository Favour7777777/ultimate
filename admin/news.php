<?php
$currentPage = "news-overview";
$pageTitle = "News Overview";
$pageDescription = "Official announcements and corporate updates.";
require_once __DIR__ . "/news-bootstrap.php";

$counts = ["total" => 0, "Published" => 0, "Draft" => 0, "Archived" => 0, "featured" => 0];
$countsResult = mysqli_query($conn, "SELECT status, COUNT(*) AS amount, SUM(is_featured = 1) AS featured FROM news_articles GROUP BY status");
if(!$countsResult){
    throw new RuntimeException("Unable to load News statistics: " . mysqli_error($conn));
}
while($row = mysqli_fetch_assoc($countsResult)){
    $amount = (int)$row["amount"];
    $counts[$row["status"]] = $amount;
    $counts["total"] += $amount;
    $counts["featured"] += (int)$row["featured"];
}
mysqli_free_result($countsResult);
$recentResult = mysqli_query($conn, "SELECT id, title, status, created_at FROM news_articles ORDER BY created_at DESC, id DESC LIMIT 8");
if(!$recentResult){
    throw new RuntimeException("Unable to load recent announcements: " . mysqli_error($conn));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>News Overview | Ultimate Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css"><link rel="stylesheet" href="assets/css/blog-admin.css">
</head>
<body>
<?php include __DIR__ . "/includes/sidebar.php"; ?>
<main class="admin-main">
    <?php include __DIR__ . "/includes/topbar.php"; ?>
    <section class="admin-content blog-admin">
        <div class="blog-admin-head"><div><span class="blog-kicker">ULTIMATE NEWSROOM</span><h2>News overview</h2><p>A live view of official announcements and company updates.</p></div><a class="blog-button" href="news-post-edit.php"><i class="fa-solid fa-plus"></i> Add news</a></div>
        <div class="blog-stat-grid">
            <article class="blog-stat"><span>Total news</span><strong><?= $counts["total"]; ?></strong><i class="fa-regular fa-newspaper"></i></article>
            <article class="blog-stat"><span>Published</span><strong><?= $counts["Published"]; ?></strong><i class="fa-solid fa-circle-check"></i></article>
            <article class="blog-stat"><span>Drafts</span><strong><?= $counts["Draft"]; ?></strong><i class="fa-regular fa-file-lines"></i></article>
            <article class="blog-stat"><span>Archived</span><strong><?= $counts["Archived"]; ?></strong><i class="fa-solid fa-box-archive"></i></article>
            <article class="blog-stat"><span>Featured</span><strong><?= $counts["featured"]; ?></strong><i class="fa-solid fa-star"></i></article>
        </div>
        <div class="blog-admin-columns">
            <section class="blog-panel">
                <div class="blog-panel-head"><div><h3>Recently created</h3><p>Your latest company communications</p></div><a href="news-posts.php">All news <i class="fa-solid fa-arrow-right"></i></a></div>
                <?php if(mysqli_num_rows($recentResult) > 0): ?>
                    <div class="blog-table-wrap"><table class="blog-table"><thead><tr><th>Announcement</th><th>Status</th><th>Created</th><th></th></tr></thead><tbody>
                    <?php while($article = mysqli_fetch_assoc($recentResult)): ?>
                        <tr><td><strong><?= ultimateNewsEscape($article["title"]); ?></strong></td><td><span class="blog-status blog-status--<?= strtolower(ultimateNewsEscape($article["status"])); ?>"><?= ultimateNewsEscape($article["status"]); ?></span></td><td><?= ultimateNewsEscape(date("M d, Y", strtotime($article["created_at"]))); ?></td><td><a class="blog-icon-link" aria-label="Edit announcement" href="news-post-edit.php?id=<?= (int)$article["id"]; ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i></a></td></tr>
                    <?php endwhile; ?>
                    </tbody></table></div>
                <?php else: ?>
                    <div class="blog-empty"><i class="fa-solid fa-bullhorn"></i><h3>Your newsroom is ready</h3><p>Official announcements will appear here after you create them.</p><a class="blog-button" href="news-post-edit.php">Create the first announcement</a></div>
                <?php endif; ?>
            </section>
            <aside class="blog-panel blog-shortcuts"><span class="blog-kicker">NEWSROOM</span><h3>Manage company updates</h3><a href="news-posts.php"><i class="fa-regular fa-newspaper"></i><span>All news<small>Review, edit and publish announcements</small></span><i class="fa-solid fa-arrow-right"></i></a><a href="news-post-edit.php"><i class="fa-solid fa-pen-to-square"></i><span>Add news<small>Prepare a new company update</small></span><i class="fa-solid fa-arrow-right"></i></a><a href="news-settings.php"><i class="fa-solid fa-sliders"></i><span>Newsroom settings<small>Update public hero text and image</small></span><i class="fa-solid fa-arrow-right"></i></a></aside>
        </div>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
