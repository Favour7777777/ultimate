<?php
require_once __DIR__ . "/support-bootstrap.php";

$errors = [];
$flash = $_SESSION["faqs_flash"] ?? "";
unset($_SESSION["faqs_flash"]);
if($_SERVER["REQUEST_METHOD"] === "POST"){
    $faqId = filter_var($_POST["faq_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if(!ultimateSupportValidCsrf($_POST["csrf_token"] ?? null, $supportCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }elseif(($_POST["action"] ?? "") !== "delete" || $faqId === false){
        $errors[] = "Choose a valid FAQ action.";
    }else{
        if(!mysqli_begin_transaction($conn)){
            ultimateSupportFail("FAQ deletion transaction could not start", mysqli_error($conn));
        }
        $unlink = mysqli_prepare(
            $conn,
            "UPDATE support_questions SET faq_id = NULL, review_status = 'Reviewed' WHERE faq_id = ?"
        );
        if(!$unlink){
            mysqli_rollback($conn);
            ultimateSupportFail("linked support questions could not be updated", mysqli_error($conn));
        }
        mysqli_stmt_bind_param($unlink, "i", $faqId);
        if(!mysqli_stmt_execute($unlink)){
            $error = mysqli_stmt_error($unlink);
            mysqli_stmt_close($unlink);
            mysqli_rollback($conn);
            ultimateSupportFail("linked support questions could not be updated", $error);
        }
        mysqli_stmt_close($unlink);
        $delete = mysqli_prepare($conn, "DELETE FROM faqs WHERE id = ?");
        if(!$delete){
            mysqli_rollback($conn);
            ultimateSupportFail("FAQ deletion preparation failed", mysqli_error($conn));
        }
        mysqli_stmt_bind_param($delete, "i", $faqId);
        if(!mysqli_stmt_execute($delete)){
            $error = mysqli_stmt_error($delete);
            mysqli_stmt_close($delete);
            mysqli_rollback($conn);
            ultimateSupportFail("FAQ deletion failed", $error);
        }
        $deleted = mysqli_stmt_affected_rows($delete) === 1;
        mysqli_stmt_close($delete);
        if(!mysqli_commit($conn)){
            mysqli_rollback($conn);
            ultimateSupportFail("FAQ deletion could not be committed", mysqli_error($conn));
        }
        $_SESSION["faqs_flash"] = $deleted
            ? "FAQ deleted. Its linked support question is ready for review again."
            : "That FAQ was not found.";
        header("Location: faqs.php");
        exit();
    }
}

$statusFilter = is_string($_GET["status"] ?? null) ? $_GET["status"] : "";
if(!in_array($statusFilter, array_merge([""], $faqStatuses), true)) $statusFilter = "";
$categoryFilter = is_string($_GET["category"] ?? null) ? $_GET["category"] : "";
if(!in_array($categoryFilter, array_merge([""], $supportCategories), true)) $categoryFilter = "";
$search = trim(is_string($_GET["q"] ?? null) ? $_GET["q"] : "");
$search = function_exists("mb_substr") ? mb_substr($search, 0, 120, "UTF-8") : substr($search, 0, 120);

$statsResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total_faqs,
            COALESCE(SUM(status = 'Published'), 0) AS published_faqs,
            COALESCE(SUM(status = 'Draft'), 0) AS draft_faqs,
            COALESCE(SUM(status = 'Archived'), 0) AS archived_faqs
     FROM faqs"
);
if(!$statsResult){
    ultimateSupportFail("FAQ statistics load failed", mysqli_error($conn));
}
$stats = mysqli_fetch_assoc($statsResult);
mysqli_free_result($statsResult);

$sql = "SELECT id, question, category, status, display_order, published_at, updated_at FROM faqs";
$conditions = [];
$types = "";
$params = [];
if($search !== ""){
    $conditions[] = "(question LIKE ? OR answer LIKE ?)";
    $types .= "ss";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}
if($statusFilter !== ""){
    $conditions[] = "status = ?";
    $types .= "s";
    $params[] = $statusFilter;
}
if($categoryFilter !== ""){
    $conditions[] = "category = ?";
    $types .= "s";
    $params[] = $categoryFilter;
}
if($conditions){
    $sql .= " WHERE " . implode(" AND ", $conditions);
}
$sql .= " ORDER BY display_order ASC, updated_at DESC, id DESC";
$statement = mysqli_prepare($conn, $sql);
if(!$statement){
    ultimateSupportFail("FAQ list preparation failed", mysqli_error($conn));
}
if($params && !mysqli_stmt_bind_param($statement, $types, ...$params)){
    ultimateSupportFail("FAQ filters could not be applied", mysqli_stmt_error($statement));
}
if(!mysqli_stmt_execute($statement)){
    $error = mysqli_stmt_error($statement);
    mysqli_stmt_close($statement);
    ultimateSupportFail("FAQ list load failed", $error);
}
$faqs = mysqli_stmt_get_result($statement);

$currentPage = "faqs";
$pageTitle = "FAQ Management";
$pageDescription = "Create, review and publish verified answers.";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FAQ Management | Ultimate Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css"><link rel="stylesheet" href="assets/css/faq-admin.css">
</head>
<body>
<?php include __DIR__ . "/includes/sidebar.php"; ?>
<main class="admin-main">
    <?php include __DIR__ . "/includes/topbar.php"; ?>
    <section class="admin-content faq-admin">
        <div class="faq-admin-head"><div><span class="faq-kicker">ULTIMATE KNOWLEDGE BASE</span><h2>FAQ management</h2><p>Turn verified customer answers into a clear public resource.</p></div><a class="faq-button" href="faq-edit.php"><i class="fa-solid fa-plus"></i> Create FAQ</a></div>
        <?php if($flash): ?><div class="faq-notice"><?= ultimateSupportEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="faq-notice faq-notice--error"><?= ultimateSupportEscape($error); ?></div><?php endforeach; ?>
        <div class="faq-stat-grid faq-stat-grid--four">
            <article class="faq-stat"><span>Total FAQs</span><strong><?= (int)$stats["total_faqs"]; ?></strong><i class="fa-solid fa-book-open"></i></article>
            <article class="faq-stat"><span>Published</span><strong><?= (int)$stats["published_faqs"]; ?></strong><i class="fa-regular fa-circle-check"></i></article>
            <article class="faq-stat"><span>Drafts</span><strong><?= (int)$stats["draft_faqs"]; ?></strong><i class="fa-regular fa-file-lines"></i></article>
            <article class="faq-stat"><span>Archived</span><strong><?= (int)$stats["archived_faqs"]; ?></strong><i class="fa-solid fa-box-archive"></i></article>
        </div>
        <section class="faq-panel">
            <div class="faq-panel-head"><div><h3>Knowledge base entries</h3><p>Only published FAQs appear on the public help page.</p></div></div>
            <form method="get" class="faq-filter-row">
                <label class="faq-search">Search<input type="search" name="q" value="<?= ultimateSupportEscape($search); ?>" placeholder="Search questions and answers"></label>
                <label>Status<select name="status"><option value="">All statuses</option><?php foreach($faqStatuses as $status): ?><option value="<?= ultimateSupportEscape($status); ?>" <?= $statusFilter === $status ? "selected" : ""; ?>><?= ultimateSupportEscape($status); ?></option><?php endforeach; ?></select></label>
                <label>Category<select name="category"><option value="">All categories</option><?php foreach($supportCategories as $category): ?><option value="<?= ultimateSupportEscape($category); ?>" <?= $categoryFilter === $category ? "selected" : ""; ?>><?= ultimateSupportEscape($category); ?></option><?php endforeach; ?></select></label>
                <button class="faq-button" type="submit">Filter</button>
                <?php if($search !== "" || $statusFilter || $categoryFilter): ?><a class="faq-button faq-button--quiet" href="faqs.php">Clear</a><?php endif; ?>
            </form>
            <?php if(mysqli_num_rows($faqs) > 0): ?>
                <div class="faq-table-wrap"><table class="faq-table"><thead><tr><th>Question</th><th>Category</th><th>Status</th><th>Order</th><th>Published</th><th>Actions</th></tr></thead><tbody>
                <?php while($faq = mysqli_fetch_assoc($faqs)): ?>
                    <tr><td><a class="faq-row-title" href="faq-edit.php?id=<?= (int)$faq["id"]; ?>"><?= ultimateSupportEscape($faq["question"]); ?></a><small>Updated <?= ultimateSupportEscape(date("M j, Y", strtotime($faq["updated_at"]))); ?></small></td><td><?= ultimateSupportEscape($faq["category"]); ?></td><td><span class="faq-status faq-status--<?= strtolower(ultimateSupportEscape($faq["status"])); ?>"><?= ultimateSupportEscape($faq["status"]); ?></span></td><td><?= (int)$faq["display_order"]; ?></td><td><?= $faq["published_at"] ? ultimateSupportEscape(date("M j, Y", strtotime($faq["published_at"]))) : "—"; ?></td><td class="faq-actions"><a class="faq-icon-link" href="faq-edit.php?id=<?= (int)$faq["id"]; ?>" aria-label="Edit FAQ"><i class="fa-solid fa-pen"></i></a><a class="faq-icon-link" href="faq-preview.php?id=<?= (int)$faq["id"]; ?>" aria-label="Preview FAQ"><i class="fa-regular fa-eye"></i></a><form method="post" onsubmit="return confirm('Delete this FAQ? Any linked support question will be returned to review.');"><input type="hidden" name="csrf_token" value="<?= ultimateSupportEscape($supportCsrfToken); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="faq_id" value="<?= (int)$faq["id"]; ?>"><button class="faq-icon-link faq-icon-danger" type="submit" aria-label="Delete FAQ"><i class="fa-regular fa-trash-can"></i></button></form></td></tr>
                <?php endwhile; ?>
                </tbody></table></div>
            <?php else: ?>
                <div class="faq-empty"><i class="fa-solid fa-book-open"></i><h3><?= $search || $statusFilter || $categoryFilter ? "No FAQs match those filters" : "No FAQs have been created yet"; ?></h3><p><?= $search || $statusFilter || $categoryFilter ? "Try a different search or clear the filters." : "Create an FAQ after a customer question has been reviewed and its answer verified."; ?></p><?php if(!$search && !$statusFilter && !$categoryFilter): ?><a class="faq-button" href="faq-edit.php">Create the first FAQ</a><?php endif; ?></div>
            <?php endif; ?>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
