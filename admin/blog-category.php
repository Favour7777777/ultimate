<?php
$currentPage = "blog-category";
$pageTitle = "Category Articles";
$pageDescription = "Articles filed under this editorial category.";
require_once __DIR__ . "/blog-bootstrap.php";

$categoryId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
if(!$categoryId){
    header("Location: blog-categories.php");
    exit();
}
$statement = mysqli_prepare($conn, "SELECT id, category_name, slug, description, status FROM blog_categories WHERE id = ?");
if(!$statement){
    die("Unable to load category: " . mysqli_error($conn));
}
mysqli_stmt_bind_param($statement, "i", $categoryId);
mysqli_stmt_execute($statement);
$category = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
mysqli_stmt_close($statement);
if(!$category){
    header("Location: blog-categories.php");
    exit();
}

$statement = mysqli_prepare(
    $conn,
    "SELECT id, title, status, published_at, created_at
     FROM blog_posts WHERE category_id = ?
     ORDER BY created_at DESC"
);
if(!$statement){
    die("Unable to load category articles: " . mysqli_error($conn));
}
mysqli_stmt_bind_param($statement, "i", $categoryId);
mysqli_stmt_execute($statement);
$posts = mysqli_stmt_get_result($statement);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= ultimateBlogEscape($category["category_name"]); ?> | Blog Admin</title>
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
        <div class="blog-admin-head">
            <div><span class="blog-kicker">CATEGORY · <?= ultimateBlogEscape($category["status"]); ?></span><h2><?= ultimateBlogEscape($category["category_name"]); ?></h2><p><?= ultimateBlogEscape($category["description"] ?? ""); ?></p></div>
            <div class="blog-form-actions"><a class="blog-button blog-button--quiet" href="blog-categories.php?edit=<?= (int)$categoryId; ?>"><i class="fa-solid fa-pen"></i> Edit category</a><a class="blog-button" href="blog-post-edit.php?category_id=<?= (int)$categoryId; ?>"><i class="fa-solid fa-plus"></i> Add article</a></div>
        </div>
        <section class="blog-panel">
            <div class="blog-panel-head"><div><h3>Articles in this category</h3><p><?= mysqli_num_rows($posts); ?> articles</p></div><a href="blog-categories.php"><i class="fa-solid fa-arrow-left"></i> Categories</a></div>
            <?php if(mysqli_num_rows($posts) > 0): ?>
                <div class="blog-table-wrap"><table class="blog-table"><thead><tr><th>Title</th><th>Status</th><th>Publish date</th><th>Created</th><th></th></tr></thead><tbody>
                    <?php while($post = mysqli_fetch_assoc($posts)): ?>
                        <tr><td><strong><?= ultimateBlogEscape($post["title"]); ?></strong></td><td><span class="blog-status blog-status--<?= strtolower(ultimateBlogEscape($post["status"])); ?>"><?= ultimateBlogEscape($post["status"]); ?></span></td><td><?= $post["published_at"] ? ultimateBlogEscape(date("M d, Y", strtotime($post["published_at"]))) : "—"; ?></td><td><?= ultimateBlogEscape(date("M d, Y", strtotime($post["created_at"]))); ?></td><td><a class="blog-icon-link" href="blog-post-edit.php?id=<?= (int)$post["id"]; ?>"><i class="fa-solid fa-pen"></i></a></td></tr>
                    <?php endwhile; ?>
                </tbody></table></div>
            <?php else: ?>
                <div class="blog-empty"><i class="fa-solid fa-feather-pointed"></i><h3>No articles in this category</h3><p>When you add an article to this category, it will appear here.</p><a class="blog-button" href="blog-post-edit.php?category_id=<?= (int)$categoryId; ?>">Write an article</a></div>
            <?php endif; ?>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
