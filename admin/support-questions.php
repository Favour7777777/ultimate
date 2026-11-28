<?php
require_once __DIR__ . "/support-bootstrap.php";

$errors = [];
$flash = $_SESSION["support_questions_flash"] ?? "";
unset($_SESSION["support_questions_flash"]);
$values = [
    "question" => "",
    "category" => "General",
    "source" => "Other",
    "occurrence_count" => "1",
    "review_status" => "New",
    "internal_notes" => ""
];
$editId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$currentQuestion = null;

if($_SERVER["REQUEST_METHOD"] === "POST"){
    if(!ultimateSupportValidCsrf($_POST["csrf_token"] ?? null, $supportCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }else{
        $action = $_POST["action"] ?? "";
        $postedId = filter_var($_POST["question_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if($action === "delete" && $postedId !== false){
            $statement = mysqli_prepare($conn, "DELETE FROM support_questions WHERE id = ?");
            if(!$statement){
                ultimateSupportFail("question deletion preparation failed", mysqli_error($conn));
            }
            mysqli_stmt_bind_param($statement, "i", $postedId);
            if(!mysqli_stmt_execute($statement)){
                $error = mysqli_stmt_error($statement);
                mysqli_stmt_close($statement);
                ultimateSupportFail("question deletion failed", $error);
            }
            $deleted = mysqli_stmt_affected_rows($statement) === 1;
            mysqli_stmt_close($statement);
            $_SESSION["support_questions_flash"] = $deleted
                ? "Support question deleted."
                : "That support question was not found.";
            header("Location: support-questions.php");
            exit();
        }

        if($action !== "save" || ($postedId === false && isset($_POST["question_id"]) && $_POST["question_id"] !== "")){
            $errors[] = "Choose a valid support question action.";
        }else{
            $read = static function(string $key): string {
                $value = $_POST[$key] ?? "";
                return is_string($value) ? trim($value) : "";
            };
            $question = $read("question");
            $category = $read("category");
            $source = $read("source");
            $occurrences = filter_var($_POST["occurrence_count"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 2147483647]]);
            $reviewStatus = $read("review_status");
            $notes = is_string($_POST["internal_notes"] ?? null) ? trim($_POST["internal_notes"]) : "";
            $values = [
                "question" => $question,
                "category" => $category,
                "source" => $source,
                "occurrence_count" => $occurrences === false ? $read("occurrence_count") : (string)$occurrences,
                "review_status" => $reviewStatus,
                "internal_notes" => $notes
            ];

            if($question === "" || ultimateSupportLength($question) > 500 || preg_match("//u", $question) !== 1){
                $errors[] = "Enter a valid question of up to 500 characters.";
            }
            if(!in_array($category, $supportCategories, true)){
                $errors[] = "Choose a valid category.";
            }
            if(!in_array($source, $supportSources, true)){
                $errors[] = "Choose a valid source.";
            }
            if($occurrences === false){
                $errors[] = "Occurrence count must be a whole number greater than zero.";
            }
            if(!in_array($reviewStatus, $supportReviewStatuses, true)){
                $errors[] = "Choose a valid review status.";
            }
            if(ultimateSupportLength($notes) > 10000 || preg_match("//u", $notes) !== 1){
                $errors[] = "Internal notes must be valid text up to 10,000 characters.";
            }

            if(!$errors){
                if($postedId !== false){
                    $lookup = mysqli_prepare($conn, "SELECT faq_id FROM support_questions WHERE id = ?");
                    if(!$lookup){
                        ultimateSupportFail("question lookup preparation failed", mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($lookup, "i", $postedId);
                    if(!mysqli_stmt_execute($lookup)){
                        $error = mysqli_stmt_error($lookup);
                        mysqli_stmt_close($lookup);
                        ultimateSupportFail("question lookup failed", $error);
                    }
                    $linked = mysqli_fetch_assoc(mysqli_stmt_get_result($lookup));
                    mysqli_stmt_close($lookup);
                    if(!$linked){
                        $errors[] = "That support question no longer exists.";
                    }else{
                        if($linked["faq_id"] !== null){
                            $reviewStatus = "Added to FAQ";
                            $values["review_status"] = $reviewStatus;
                        }
                        $statement = mysqli_prepare(
                            $conn,
                            "UPDATE support_questions
                             SET question = ?, category = ?, source = ?, occurrence_count = ?,
                                 review_status = ?, internal_notes = ?
                             WHERE id = ?"
                        );
                        if(!$statement){
                            ultimateSupportFail("question update preparation failed", mysqli_error($conn));
                        }
                        mysqli_stmt_bind_param(
                            $statement,
                            "sssissi",
                            $question,
                            $category,
                            $source,
                            $occurrences,
                            $reviewStatus,
                            $notes,
                            $postedId
                        );
                    }
                }else{
                    $statement = mysqli_prepare(
                        $conn,
                        "INSERT INTO support_questions
                         (question, category, source, occurrence_count, review_status, internal_notes)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    if(!$statement){
                        ultimateSupportFail("question creation preparation failed", mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param(
                        $statement,
                        "sssiss",
                        $question,
                        $category,
                        $source,
                        $occurrences,
                        $reviewStatus,
                        $notes
                    );
                }

                if(!$errors){
                    if(!mysqli_stmt_execute($statement)){
                        $error = mysqli_stmt_error($statement);
                        mysqli_stmt_close($statement);
                        ultimateSupportFail("question save failed", $error);
                    }
                    mysqli_stmt_close($statement);
                    $_SESSION["support_questions_flash"] = $postedId === false
                        ? "Support question recorded."
                        : "Support question updated.";
                    header("Location: support-questions.php");
                    exit();
                }
            }
        }
    }
}

if($editId !== false && $editId !== null){
    $statement = mysqli_prepare(
        $conn,
        "SELECT q.*, f.id AS linked_faq_id, f.question AS linked_faq_question
         FROM support_questions q LEFT JOIN faqs f ON f.id = q.faq_id
         WHERE q.id = ?"
    );
    if(!$statement){
        ultimateSupportFail("question editor preparation failed", mysqli_error($conn));
    }
    mysqli_stmt_bind_param($statement, "i", $editId);
    if(!mysqli_stmt_execute($statement)){
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        ultimateSupportFail("question editor load failed", $error);
    }
    $currentQuestion = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);
    if(!$currentQuestion){
        http_response_code(404);
        exit("Support question not found.");
    }
    if($_SERVER["REQUEST_METHOD"] !== "POST"){
        $values = $currentQuestion;
    }
}

$statsResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total_questions,
            COALESCE(SUM(review_status = 'New'), 0) AS new_questions,
            COALESCE(SUM(review_status = 'Reviewed'), 0) AS reviewed_questions,
            COALESCE(SUM(review_status = 'Added to FAQ'), 0) AS faq_questions,
            COALESCE(SUM(occurrence_count), 0) AS total_occurrences
     FROM support_questions"
);
if(!$statsResult){
    ultimateSupportFail("question statistics load failed", mysqli_error($conn));
}
$stats = mysqli_fetch_assoc($statsResult);
mysqli_free_result($statsResult);

$search = trim(is_string($_GET["q"] ?? null) ? $_GET["q"] : "");
$search = function_exists("mb_substr") ? mb_substr($search, 0, 120, "UTF-8") : substr($search, 0, 120);
$categoryFilter = is_string($_GET["category"] ?? null) ? $_GET["category"] : "";
$sourceFilter = is_string($_GET["source"] ?? null) ? $_GET["source"] : "";
$statusFilter = is_string($_GET["status"] ?? null) ? $_GET["status"] : "";
if(!in_array($categoryFilter, array_merge([""], $supportCategories), true)) $categoryFilter = "";
if(!in_array($sourceFilter, array_merge([""], $supportSources), true)) $sourceFilter = "";
if(!in_array($statusFilter, array_merge([""], $supportReviewStatuses), true)) $statusFilter = "";

$sql = "SELECT q.id, q.question, q.category, q.source, q.occurrence_count, q.review_status,
               q.created_at, f.id AS linked_faq_id, f.question AS linked_faq_question
        FROM support_questions q LEFT JOIN faqs f ON f.id = q.faq_id";
$conditions = [];
$types = "";
$params = [];
if($search !== ""){
    $conditions[] = "(q.question LIKE ? OR q.internal_notes LIKE ?)";
    $types .= "ss";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}
foreach([["q.category", $categoryFilter], ["q.source", $sourceFilter], ["q.review_status", $statusFilter]] as [$column, $filter]){
    if($filter !== ""){
        $conditions[] = $column . " = ?";
        $types .= "s";
        $params[] = $filter;
    }
}
if($conditions){
    $sql .= " WHERE " . implode(" AND ", $conditions);
}
$sql .= " ORDER BY q.occurrence_count DESC, q.updated_at DESC, q.id DESC";
$statement = mysqli_prepare($conn, $sql);
if(!$statement){
    ultimateSupportFail("question list preparation failed", mysqli_error($conn));
}
if($params && !mysqli_stmt_bind_param($statement, $types, ...$params)){
    ultimateSupportFail("question filters could not be applied", mysqli_stmt_error($statement));
}
if(!mysqli_stmt_execute($statement)){
    $error = mysqli_stmt_error($statement);
    mysqli_stmt_close($statement);
    ultimateSupportFail("question list load failed", $error);
}
$questions = mysqli_stmt_get_result($statement);

$topResult = mysqli_query(
    $conn,
    "SELECT question, category, occurrence_count
     FROM support_questions
     ORDER BY occurrence_count DESC, updated_at DESC, id DESC
     LIMIT 5"
);
if(!$topResult){
    ultimateSupportFail("frequent question load failed", mysqli_error($conn));
}

$currentPage = "support-questions";
$pageTitle = $editId ? "Support Question" : "Support Questions";
$pageDescription = "Record and review genuine customer questions.";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= ultimateSupportEscape($pageTitle); ?> | Ultimate Admin</title>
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
        <div class="faq-admin-head">
            <div><span class="faq-kicker">CUSTOMER SUPPORT</span><h2><?= $editId ? ($currentQuestion ? "Review a question" : "Record a question") : "Support questions"; ?></h2><p>Manually capture the questions customers raise across support channels.</p></div>
            <a class="faq-button" href="support-questions.php"><i class="fa-solid fa-list"></i> All questions</a>
        </div>
        <?php if($flash): ?><div class="faq-notice"><?= ultimateSupportEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="faq-notice faq-notice--error"><?= ultimateSupportEscape($error); ?></div><?php endforeach; ?>

        <?php if($editId !== false || array_key_exists("id", $_GET)): ?>
            <section class="faq-panel">
                <?php if($currentQuestion && $currentQuestion["linked_faq_id"]): ?>
                    <div class="faq-notice">This question is linked to an FAQ. <a href="faq-edit.php?id=<?= (int)$currentQuestion["linked_faq_id"]; ?>">Edit the FAQ: <?= ultimateSupportEscape($currentQuestion["linked_faq_question"]); ?></a></div>
                <?php endif; ?>
                <form method="post" class="faq-form">
                    <input type="hidden" name="csrf_token" value="<?= ultimateSupportEscape($supportCsrfToken); ?>">
                    <input type="hidden" name="action" value="save">
                    <?php if($currentQuestion): ?><input type="hidden" name="question_id" value="<?= (int)$currentQuestion["id"]; ?>"><?php endif; ?>
                    <div class="faq-form-grid">
                        <label class="faq-field faq-field--wide">Customer question
                            <textarea name="question" maxlength="500" rows="3" required><?= ultimateSupportEscape($values["question"] ?? ""); ?></textarea>
                        </label>
                        <label class="faq-field">Category
                            <select name="category"><?php foreach($supportCategories as $category): ?><option value="<?= ultimateSupportEscape($category); ?>" <?= ($values["category"] ?? "") === $category ? "selected" : ""; ?>><?= ultimateSupportEscape($category); ?></option><?php endforeach; ?></select>
                        </label>
                        <label class="faq-field">Source
                            <select name="source"><?php foreach($supportSources as $source): ?><option value="<?= ultimateSupportEscape($source); ?>" <?= ($values["source"] ?? "") === $source ? "selected" : ""; ?>><?= ultimateSupportEscape($source); ?></option><?php endforeach; ?></select>
                        </label>
                        <label class="faq-field">Times asked
                            <input type="number" name="occurrence_count" min="1" max="2147483647" value="<?= ultimateSupportEscape($values["occurrence_count"] ?? "1"); ?>" required>
                        </label>
                        <label class="faq-field">Review status
                            <select name="review_status"><?php foreach($supportReviewStatuses as $status): ?><option value="<?= ultimateSupportEscape($status); ?>" <?= ($values["review_status"] ?? "") === $status ? "selected" : ""; ?> <?= $currentQuestion && $currentQuestion["linked_faq_id"] && $status !== "Added to FAQ" ? "disabled" : ""; ?>><?= ultimateSupportEscape($status); ?></option><?php endforeach; ?></select>
                        </label>
                        <label class="faq-field faq-field--wide">Internal notes
                            <textarea name="internal_notes" maxlength="10000" rows="5"><?= ultimateSupportEscape($values["internal_notes"] ?? ""); ?></textarea>
                        </label>
                    </div>
                    <div class="faq-form-actions"><button class="faq-button" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save question</button><a class="faq-button faq-button--quiet" href="support-questions.php">Cancel</a>
                    <?php if($currentQuestion && !$currentQuestion["linked_faq_id"]): ?><a class="faq-button faq-button--accent" href="faq-edit.php?support_question_id=<?= (int)$currentQuestion["id"]; ?>"><i class="fa-solid fa-wand-magic-sparkles"></i> Create FAQ from Question</a><?php endif; ?>
                    </div>
                </form>
                <?php if($currentQuestion): ?><form method="post" class="faq-delete-form" onsubmit="return confirm('Delete this support question permanently?');"><input type="hidden" name="csrf_token" value="<?= ultimateSupportEscape($supportCsrfToken); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="question_id" value="<?= (int)$currentQuestion["id"]; ?>"><button class="faq-button faq-button--danger" type="submit"><i class="fa-regular fa-trash-can"></i> Delete question</button></form><?php endif; ?>
            </section>
        <?php else: ?>
            <div class="faq-stat-grid">
                <article class="faq-stat"><span>Total questions</span><strong><?= (int)$stats["total_questions"]; ?></strong><i class="fa-regular fa-comments"></i></article>
                <article class="faq-stat"><span>New</span><strong><?= (int)$stats["new_questions"]; ?></strong><i class="fa-solid fa-sparkles"></i></article>
                <article class="faq-stat"><span>Reviewed</span><strong><?= (int)$stats["reviewed_questions"]; ?></strong><i class="fa-regular fa-eye"></i></article>
                <article class="faq-stat"><span>Added to FAQs</span><strong><?= (int)$stats["faq_questions"]; ?></strong><i class="fa-solid fa-book-open"></i></article>
                <article class="faq-stat"><span>Recorded occurrences</span><strong><?= (int)$stats["total_occurrences"]; ?></strong><i class="fa-solid fa-chart-line"></i></article>
            </div>
            <div class="faq-admin-columns">
                <section class="faq-panel">
                    <div class="faq-panel-head"><div><h3>Recorded questions</h3><p>Search and filter the real questions captured by your team.</p></div><a class="faq-button" href="support-questions.php?id=new"><i class="fa-solid fa-plus"></i> Record question</a></div>
                    <form method="get" class="faq-filter-row">
                        <label class="faq-search">Search<input type="search" name="q" value="<?= ultimateSupportEscape($search); ?>" placeholder="Find a question or internal note"></label>
                        <label>Category<select name="category"><option value="">All categories</option><?php foreach($supportCategories as $category): ?><option value="<?= ultimateSupportEscape($category); ?>" <?= $categoryFilter === $category ? "selected" : ""; ?>><?= ultimateSupportEscape($category); ?></option><?php endforeach; ?></select></label>
                        <label>Source<select name="source"><option value="">All sources</option><?php foreach($supportSources as $source): ?><option value="<?= ultimateSupportEscape($source); ?>" <?= $sourceFilter === $source ? "selected" : ""; ?>><?= ultimateSupportEscape($source); ?></option><?php endforeach; ?></select></label>
                        <label>Status<select name="status"><option value="">All statuses</option><?php foreach($supportReviewStatuses as $status): ?><option value="<?= ultimateSupportEscape($status); ?>" <?= $statusFilter === $status ? "selected" : ""; ?>><?= ultimateSupportEscape($status); ?></option><?php endforeach; ?></select></label>
                        <button class="faq-button" type="submit">Filter</button>
                        <?php if($search !== "" || $categoryFilter || $sourceFilter || $statusFilter): ?><a class="faq-button faq-button--quiet" href="support-questions.php">Clear</a><?php endif; ?>
                    </form>
                    <?php if(mysqli_num_rows($questions) > 0): ?>
                        <div class="faq-table-wrap"><table class="faq-table"><thead><tr><th>Question</th><th>Category / source</th><th>Occurrences</th><th>Review status</th><th>Actions</th></tr></thead><tbody>
                        <?php while($question = mysqli_fetch_assoc($questions)): ?>
                            <tr><td><a class="faq-row-title" href="support-questions.php?id=<?= (int)$question["id"]; ?>"><?= ultimateSupportEscape($question["question"]); ?></a><?php if($question["linked_faq_id"]): ?><small>Linked FAQ: <?= ultimateSupportEscape($question["linked_faq_question"]); ?></small><?php endif; ?></td><td><?= ultimateSupportEscape($question["category"]); ?><small><?= ultimateSupportEscape($question["source"]); ?></small></td><td><?= (int)$question["occurrence_count"]; ?></td><td><span class="faq-status faq-status--<?= strtolower(str_replace(" ", "-", ultimateSupportEscape($question["review_status"]))); ?>"><?= ultimateSupportEscape($question["review_status"]); ?></span></td><td class="faq-actions"><a class="faq-icon-link" href="support-questions.php?id=<?= (int)$question["id"]; ?>" aria-label="View and edit question"><i class="fa-solid fa-pen"></i></a><?php if($question["linked_faq_id"]): ?><a class="faq-icon-link" href="faq-edit.php?id=<?= (int)$question["linked_faq_id"]; ?>" aria-label="View linked FAQ"><i class="fa-regular fa-eye"></i></a><?php else: ?><a class="faq-icon-link" href="faq-edit.php?support_question_id=<?= (int)$question["id"]; ?>" aria-label="Create FAQ from question"><i class="fa-solid fa-book-open"></i></a><?php endif; ?><form method="post" onsubmit="return confirm('Delete this support question permanently?');"><input type="hidden" name="csrf_token" value="<?= ultimateSupportEscape($supportCsrfToken); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="question_id" value="<?= (int)$question["id"]; ?>"><button class="faq-icon-link faq-icon-danger" type="submit" aria-label="Delete question"><i class="fa-regular fa-trash-can"></i></button></form></td></tr>
                        <?php endwhile; ?>
                        </tbody></table></div>
                    <?php else: ?>
                        <div class="faq-empty"><i class="fa-regular fa-comments"></i><h3><?= $search || $categoryFilter || $sourceFilter || $statusFilter ? "No questions match those filters" : "No support questions recorded yet"; ?></h3><p><?= $search || $categoryFilter || $sourceFilter || $statusFilter ? "Try another search or clear the filters." : "Record a genuine question from a customer to begin building your knowledge base."; ?></p><?php if(!$search && !$categoryFilter && !$sourceFilter && !$statusFilter): ?><a class="faq-button" href="support-questions.php?id=new">Record the first question</a><?php endif; ?></div>
                    <?php endif; ?>
                </section>
                <aside class="faq-panel faq-frequent"><span class="faq-kicker">RECURRING QUESTIONS</span><h3>Most frequently recorded</h3>
                    <?php if(mysqli_num_rows($topResult) > 0): ?><ol><?php while($top = mysqli_fetch_assoc($topResult)): ?><li><span><?= ultimateSupportEscape($top["question"]); ?><small><?= ultimateSupportEscape($top["category"]); ?></small></span><strong><?= (int)$top["occurrence_count"]; ?>×</strong></li><?php endwhile; ?></ol><?php else: ?><p class="faq-muted">No customer questions have been recorded yet.</p><?php endif; ?>
                </aside>
            </div>
        <?php endif; ?>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
