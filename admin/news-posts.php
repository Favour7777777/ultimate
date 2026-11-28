<?php
$currentPage = "news-posts";
$pageTitle = "All News";
$pageDescription = "Manage official company announcements.";
require_once __DIR__ . "/news-bootstrap.php";

$errors = [];
$flash = $_SESSION["news_posts_flash"] ?? "";
unset($_SESSION["news_posts_flash"]);
if($_SERVER["REQUEST_METHOD"] === "POST"){
    $token = $_POST["csrf_token"] ?? "";
    $id = filter_var($_POST["article_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if(!is_string($token) || !ultimateNewsCheckCsrf($token, $newsCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }elseif(($_POST["action"] ?? "") !== "delete" || $id === false){
        $errors[] = "Choose a valid news action.";
    }else{
        $statement = mysqli_prepare($conn, "SELECT cover_image FROM news_articles WHERE id = ?");
        if(!$statement){
            throw new RuntimeException("Unable to find the announcement: " . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($statement, "i", $id);
        if(!mysqli_stmt_execute($statement)){
            throw new RuntimeException("Unable to find the announcement: " . mysqli_stmt_error($statement));
        }
        $article = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
        mysqli_stmt_close($statement);
        if(!$article){
            $errors[] = "That announcement could not be found.";
        }else{
            $statement = mysqli_prepare($conn, "DELETE FROM news_articles WHERE id = ?");
            if(!$statement){
                throw new RuntimeException("Unable to prepare announcement deletion: " . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($statement, "i", $id);
            if(mysqli_stmt_execute($statement)){
                ultimateNewsDeleteMedia($article["cover_image"] ?? null);
                mysqli_stmt_close($statement);
                $_SESSION["news_posts_flash"] = "Announcement deleted.";
                header("Location: news-posts.php");
                exit();
            }
            ultimateNewsAdminError("announcement deletion failed: " . mysqli_stmt_error($statement));
            mysqli_stmt_close($statement);
            $errors[] = "The announcement could not be deleted.";
        }
    }
}

$statusFilter = $_GET["status"] ?? "";
if(!is_string($statusFilter) || !in_array($statusFilter, ["", "Draft", "Published", "Archived"], true)){
    $statusFilter = "";
}
$query = "SELECT id, title, slug, status, is_featured, published_at, created_at FROM news_articles";
if($statusFilter !== ""){
    $query .= " WHERE status = ?";
}
$query .= " ORDER BY COALESCE(published_at, created_at) DESC, id DESC";
$statement = mysqli_prepare($conn, $query);
if(!$statement){
    throw new RuntimeException("Unable to prepare News list: " . mysqli_error($conn));
}
if($statusFilter !== ""){
    mysqli_stmt_bind_param($statement, "s", $statusFilter);
}
if(!mysqli_stmt_execute($statement)){
    throw new RuntimeException("Unable to load News list: " . mysqli_stmt_error($statement));
}
$articles = mysqli_stmt_get_result($statement);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>All News | Ultimate Admin</title>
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
        <div class="blog-admin-head"><div><span class="blog-kicker">ULTIMATE NEWSROOM</span><h2>All news</h2><p>Manage drafts, published announcements and archived updates.</p></div><a class="blog-button" href="news-post-edit.php"><i class="fa-solid fa-plus"></i> Add news</a></div>
        <?php if($flash): ?><div class="blog-notice"><?= ultimateNewsEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="blog-notice blog-notice--error"><?= ultimateNewsEscape($error); ?></div><?php endforeach; ?>
        <section class="blog-panel">
            <form method="get" class="blog-filter-row"><label>Status <select name="status"><option value="">All statuses</option><?php foreach(["Draft", "Published", "Archived"] as $status): ?><option value="<?= $status; ?>" <?= $statusFilter === $status ? "selected" : ""; ?>><?= $status; ?></option><?php endforeach; ?></select></label><button class="blog-button" type="submit">Filter</button><?php if($statusFilter !== ""): ?><a href="news-posts.php" class="blog-button blog-button--quiet">Clear</a><?php endif; ?></form>
            <?php if(mysqli_num_rows($articles) > 0): ?>
                <div class="blog-table-wrap"><table class="blog-table"><thead><tr><th>Announcement</th><th>Status</th><th>Publication date</th><th>Created</th><th>Actions</th></tr></thead><tbody>
                <?php while($article = mysqli_fetch_assoc($articles)): ?>
                    <tr><td><strong><?= ultimateNewsEscape($article["title"]); ?></strong><?php if((int)$article["is_featured"]): ?> <span class="blog-feature-mark">FEATURED</span><?php endif; ?><small class="blog-slug"><?= ultimateNewsEscape($article["slug"]); ?></small></td><td><span class="blog-status blog-status--<?= strtolower(ultimateNewsEscape($article["status"])); ?>"><?= ultimateNewsEscape($article["status"]); ?></span></td><td><?= $article["published_at"] ? ultimateNewsEscape(date("M d, Y", strtotime($article["published_at"]))) : "—"; ?></td><td><?= ultimateNewsEscape(date("M d, Y", strtotime($article["created_at"]))); ?></td><td class="blog-table-actions"><a class="blog-icon-link" href="news-post-edit.php?id=<?= (int)$article["id"]; ?>" title="Edit"><i class="fa-solid fa-pen"></i></a><?php if($article["status"] === "Published" && $article["published_at"] && strtotime($article["published_at"]) <= time()): ?><a class="blog-icon-link" href="../news-details.php?slug=<?= rawurlencode($article["slug"]); ?>" target="_blank" rel="noopener" title="View"><i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endif; ?><form method="post" onsubmit="return confirm('Delete this announcement permanently?');"><input type="hidden" name="csrf_token" value="<?= ultimateNewsEscape($newsCsrfToken); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="article_id" value="<?= (int)$article["id"]; ?>"><button class="blog-icon-link blog-icon-danger" type="submit" aria-label="Delete"><i class="fa-regular fa-trash-can"></i></button></form></td></tr>
                <?php endwhile; ?>
                </tbody></table></div>
            <?php else: ?>
                <div class="blog-empty"><i class="fa-solid fa-bullhorn"></i><h3>No news<?= $statusFilter !== "" ? " in this status" : " yet"; ?></h3><p>Create an official update when you are ready; no sample announcements have been added.</p><a class="blog-button" href="news-post-edit.php">Add news</a></div>
            <?php endif; ?>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
