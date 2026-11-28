<?php
$currentPage = "blog-posts";
$pageTitle = "All Articles";
$pageDescription = "Create, review and manage editorial stories.";
require_once __DIR__ . "/blog-bootstrap.php";

$errors = [];
$flash = $_SESSION["blog_posts_flash"] ?? "";
unset($_SESSION["blog_posts_flash"]);
if($_SERVER["REQUEST_METHOD"] === "POST"){
    $token = $_POST["csrf_token"] ?? "";
    $id = filter_var($_POST["post_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if(!is_string($token) || !ultimateBlogCheckCsrf($token, $blogCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }elseif(($_POST["action"] ?? "") !== "delete" || $id === false){
        $errors[] = "Choose a valid article action.";
    }else{
        $statement = mysqli_prepare($conn, "SELECT cover_image FROM blog_posts WHERE id = ?");
        mysqli_stmt_bind_param($statement, "i", $id);
        mysqli_stmt_execute($statement);
        $post = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
        mysqli_stmt_close($statement);
        if(!$post){
            $errors[] = "That article could not be found.";
        }else{
            $statement = mysqli_prepare($conn, "DELETE FROM blog_posts WHERE id = ?");
            mysqli_stmt_bind_param($statement, "i", $id);
            if(mysqli_stmt_execute($statement)){
                ultimateBlogDeleteMedia($post["cover_image"] ?? null);
                $_SESSION["blog_posts_flash"] = "Article deleted.";
                mysqli_stmt_close($statement);
                header("Location: blog-posts.php");
                exit();
            }
            ultimateBlogAdminError("article deletion failed: " . mysqli_stmt_error($statement));
            mysqli_stmt_close($statement);
            $errors[] = "The article could not be deleted.";
        }
    }
}

$statusFilter = $_GET["status"] ?? "";
if(!is_string($statusFilter) || !in_array($statusFilter, ["", "Draft", "Published", "Archived"], true)){
    $statusFilter = "";
}
$categoryFilter = filter_input(INPUT_GET, "category", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$query = "SELECT p.id, p.title, p.slug, p.status, p.is_featured, p.published_at, p.created_at, c.category_name
          FROM blog_posts p INNER JOIN blog_categories c ON c.id = p.category_id";
$conditions = [];
$types = "";
$params = [];
if($statusFilter !== ""){
    $conditions[] = "p.status = ?";
    $types .= "s";
    $params[] = $statusFilter;
}
if($categoryFilter){
    $conditions[] = "p.category_id = ?";
    $types .= "i";
    $params[] = $categoryFilter;
}
if($conditions){
    $query .= " WHERE " . implode(" AND ", $conditions);
}
$query .= " ORDER BY COALESCE(p.published_at, p.created_at) DESC, p.id DESC";
$statement = mysqli_prepare($conn, $query);
if(!$statement){
    die("Unable to prepare articles list: " . mysqli_error($conn));
}
if($params){
    mysqli_stmt_bind_param($statement, $types, ...$params);
}
if(!mysqli_stmt_execute($statement)){
    die("Unable to load articles: " . mysqli_stmt_error($statement));
}
$posts = mysqli_stmt_get_result($statement);

$categories = mysqli_query($conn, "SELECT id, category_name FROM blog_categories ORDER BY category_name");
if(!$categories){
    die("Unable to load categories: " . mysqli_error($conn));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>All Articles | Ultimate Admin</title>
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
        <div class="blog-admin-head"><div><span class="blog-kicker">ULTIMATE JOURNAL</span><h2>All articles</h2><p>Manage drafts, published stories and archived pieces.</p></div><a class="blog-button" href="blog-post-edit.php"><i class="fa-solid fa-plus"></i> New article</a></div>
        <?php if($flash): ?><div class="blog-notice"><?= ultimateBlogEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="blog-notice blog-notice--error"><?= ultimateBlogEscape($error); ?></div><?php endforeach; ?>
        <section class="blog-panel">
            <form method="get" class="blog-filter-row">
                <label>Status <select name="status"><option value="">All statuses</option><?php foreach(["Draft","Published","Archived"] as $status): ?><option value="<?= $status; ?>" <?= $statusFilter === $status ? "selected" : ""; ?>><?= $status; ?></option><?php endforeach; ?></select></label>
                <label>Category <select name="category"><option value="">All categories</option><?php while($category = mysqli_fetch_assoc($categories)): ?><option value="<?= (int)$category["id"]; ?>" <?= $categoryFilter === (int)$category["id"] ? "selected" : ""; ?>><?= ultimateBlogEscape($category["category_name"]); ?></option><?php endwhile; ?></select></label>
                <button class="blog-button" type="submit">Filter</button>
                <?php if($statusFilter || $categoryFilter): ?><a href="blog-posts.php" class="blog-button blog-button--quiet">Clear</a><?php endif; ?>
            </form>
            <?php if(mysqli_num_rows($posts) > 0): ?>
                <div class="blog-table-wrap"><table class="blog-table"><thead><tr><th>Article</th><th>Category</th><th>Status</th><th>Publication date</th><th>Created</th><th>Actions</th></tr></thead><tbody>
                    <?php while($post = mysqli_fetch_assoc($posts)): ?>
                        <tr>
                            <td><strong><?= ultimateBlogEscape($post["title"]); ?></strong><?php if((int)$post["is_featured"]): ?> <span class="blog-feature-mark">FEATURED</span><?php endif; ?><small class="blog-slug"><?= ultimateBlogEscape($post["slug"]); ?></small></td>
                            <td><?= ultimateBlogEscape($post["category_name"]); ?></td>
                            <td><span class="blog-status blog-status--<?= strtolower(ultimateBlogEscape($post["status"])); ?>"><?= ultimateBlogEscape($post["status"]); ?></span></td>
                            <td><?= $post["published_at"] ? ultimateBlogEscape(date("M d, Y", strtotime($post["published_at"]))) : "—"; ?></td>
                            <td><?= ultimateBlogEscape(date("M d, Y", strtotime($post["created_at"]))); ?></td>
                            <td class="blog-table-actions"><a class="blog-icon-link" href="blog-post-edit.php?id=<?= (int)$post["id"]; ?>" title="Edit"><i class="fa-solid fa-pen"></i></a><?php if($post["status"] === "Published"): ?><a class="blog-icon-link" href="../blog-details.php?slug=<?= rawurlencode($post["slug"]); ?>" target="_blank" rel="noopener" title="View"><i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php else: ?><a class="blog-icon-link" href="../blog-details.php?slug=<?= rawurlencode($post["slug"]); ?>&amp;preview=1" target="_blank" rel="noopener" title="Preview"><i class="fa-regular fa-eye"></i></a><?php endif; ?><form method="post" onsubmit="return confirm('Delete this article permanently?');"><input type="hidden" name="csrf_token" value="<?= ultimateBlogEscape($blogCsrfToken); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="post_id" value="<?= (int)$post["id"]; ?>"><button class="blog-icon-link blog-icon-danger" type="submit" aria-label="Delete"><i class="fa-regular fa-trash-can"></i></button></form></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody></table></div>
            <?php else: ?>
                <div class="blog-empty"><i class="fa-regular fa-newspaper"></i><h3>No articles found</h3><p>There are no articles matching this selection.</p><a class="blog-button" href="blog-post-edit.php">Create an article</a></div>
            <?php endif; ?>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
