<?php
require_once __DIR__ . "/support-bootstrap.php";

$errors = [];
$faqId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$sourceQuestionId = filter_var($_GET["support_question_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$faq = null;
$sourceQuestion = null;
$values = [
    "question" => "",
    "answer" => "",
    "category" => "General",
    "status" => "Draft",
    "display_order" => "0",
    "published_at" => ""
];

if($faqId !== false && $faqId !== null){
    $statement = mysqli_prepare($conn, "SELECT id, question, answer, category, status, display_order, published_at FROM faqs WHERE id = ?");
    if(!$statement) ultimateSupportFail("FAQ editor preparation failed", mysqli_error($conn));
    mysqli_stmt_bind_param($statement, "i", $faqId);
    if(!mysqli_stmt_execute($statement)){
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        ultimateSupportFail("FAQ editor load failed", $error);
    }
    $faq = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);
    if(!$faq){
        http_response_code(404);
        exit("FAQ not found.");
    }
    $values = $faq;
    $values["published_at"] = $faq["published_at"] ? date("Y-m-d\TH:i", strtotime($faq["published_at"])) : "";
    try{
        $values["answer"] = ultimateBlogSanitizeHtml((string)$faq["answer"]);
    }catch(Throwable $exception){
        error_log("Ultimate FAQ admin: stored answer sanitization failed: " . $exception->getMessage());
        http_response_code(500);
        exit("This FAQ answer could not be safely opened. Please contact an administrator.");
    }
    $sourceQuestionId = false;
}elseif($sourceQuestionId !== false && $sourceQuestionId !== null){
    $statement = mysqli_prepare($conn, "SELECT id, question, category, faq_id FROM support_questions WHERE id = ?");
    if(!$statement) ultimateSupportFail("source question preparation failed", mysqli_error($conn));
    mysqli_stmt_bind_param($statement, "i", $sourceQuestionId);
    if(!mysqli_stmt_execute($statement)){
        $error = mysqli_stmt_error($statement);
        mysqli_stmt_close($statement);
        ultimateSupportFail("source question load failed", $error);
    }
    $sourceQuestion = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);
    if(!$sourceQuestion){
        http_response_code(404);
        exit("Support question not found.");
    }
    if($sourceQuestion["faq_id"] !== null){
        header("Location: faq-edit.php?id=" . (int)$sourceQuestion["faq_id"]);
        exit();
    }
    $values["question"] = $sourceQuestion["question"];
    $values["category"] = in_array($sourceQuestion["category"], $supportCategories, true) ? $sourceQuestion["category"] : "General";
}

if($_SERVER["REQUEST_METHOD"] === "POST"){
    if(!ultimateSupportValidCsrf($_POST["csrf_token"] ?? null, $supportCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }else{
        $postedId = filter_var($_POST["faq_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        $postedSourceId = filter_var($_POST["support_question_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if($postedId === false && isset($_POST["faq_id"]) && $_POST["faq_id"] !== ""){
            $errors[] = "This FAQ could not be identified.";
        }else{
            $read = static function(string $key): string {
                $value = $_POST[$key] ?? "";
                return is_string($value) ? trim($value) : "";
            };
            $question = $read("question");
            $rawAnswer = is_string($_POST["answer"] ?? null) ? $_POST["answer"] : "";
            $category = $read("category");
            $status = $read("status");
            $order = filter_var($_POST["display_order"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 1000000]]);
            $publishedInput = $read("published_at");
            $values = [
                "question" => $question,
                "answer" => "",
                "category" => $category,
                "status" => $status,
                "display_order" => $order === false ? $read("display_order") : (string)$order,
                "published_at" => $publishedInput
            ];
            if($question === "" || ultimateSupportLength($question) > 500 || preg_match("//u", $question) !== 1){
                $errors[] = "Enter a valid FAQ question of up to 500 characters.";
            }
            if(!in_array($category, $supportCategories, true)){
                $errors[] = "Choose a valid category.";
            }
            if(!in_array($status, $faqStatuses, true)){
                $errors[] = "Choose Draft, Published or Archived.";
            }
            if($order === false){
                $errors[] = "Display order must be a whole number between 0 and 1,000,000.";
            }
            if(ultimateSupportLength($rawAnswer) > 200000 || preg_match("//u", $rawAnswer) !== 1){
                $errors[] = "The answer must be valid text up to 200,000 characters.";
            }else{
                try{
                    $values["answer"] = ultimateBlogSanitizeHtml($rawAnswer);
                    if(trim(strip_tags($values["answer"])) === ""){
                        $errors[] = "Write an answer before saving this FAQ.";
                    }
                }catch(Throwable $exception){
                    error_log("Ultimate FAQ admin: answer sanitization failed: " . $exception->getMessage());
                    $errors[] = "The answer could not be safely processed. Please try again.";
                }
            }

            $publishedAt = null;
            if($publishedInput !== ""){
                $date = DateTime::createFromFormat("Y-m-d\TH:i", $publishedInput);
                $dateErrors = DateTime::getLastErrors();
                if(!$date || ($dateErrors !== false && ($dateErrors["warning_count"] > 0 || $dateErrors["error_count"] > 0))){
                    $errors[] = "Choose a valid publication date and time.";
                }else{
                    $publishedAt = $date->format("Y-m-d H:i:s");
                }
            }elseif($status === "Published"){
                $publishedAt = date("Y-m-d H:i:s");
            }

            if(!$errors){
                if($postedId !== false){
                    $statement = mysqli_prepare(
                        $conn,
                        "UPDATE faqs SET question = ?, answer = ?, category = ?, status = ?,
                         display_order = ?, published_at = ? WHERE id = ?"
                    );
                    if(!$statement) ultimateSupportFail("FAQ update preparation failed", mysqli_error($conn));
                    mysqli_stmt_bind_param($statement, "ssssisi", $question, $values["answer"], $category, $status, $order, $publishedAt, $postedId);
                    if(!mysqli_stmt_execute($statement)){
                        $error = mysqli_stmt_error($statement);
                        mysqli_stmt_close($statement);
                        ultimateSupportFail("FAQ update failed", $error);
                    }
                    mysqli_stmt_close($statement);
                    $_SESSION["faqs_flash"] = "FAQ updated.";
                    header("Location: faqs.php");
                    exit();
                }

                if($postedSourceId !== false){
                    if(!mysqli_begin_transaction($conn)){
                        ultimateSupportFail("FAQ creation transaction could not start", mysqli_error($conn));
                    }
                    $lock = mysqli_prepare($conn, "SELECT faq_id FROM support_questions WHERE id = ? FOR UPDATE");
                    if(!$lock){
                        mysqli_rollback($conn);
                        ultimateSupportFail("source question lock preparation failed", mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($lock, "i", $postedSourceId);
                    if(!mysqli_stmt_execute($lock)){
                        $error = mysqli_stmt_error($lock);
                        mysqli_stmt_close($lock);
                        mysqli_rollback($conn);
                        ultimateSupportFail("source question could not be locked", $error);
                    }
                    $lockedQuestion = mysqli_fetch_assoc(mysqli_stmt_get_result($lock)) ?: null;
                    mysqli_stmt_close($lock);
                    if(!$lockedQuestion){
                        mysqli_rollback($conn);
                        $errors[] = "The support question no longer exists.";
                    }elseif($lockedQuestion["faq_id"] !== null){
                        $existingFaqId = (int)$lockedQuestion["faq_id"];
                        mysqli_rollback($conn);
                        header("Location: faq-edit.php?id=" . $existingFaqId);
                        exit();
                    }else{
                        $insert = mysqli_prepare(
                            $conn,
                            "INSERT INTO faqs (question, answer, category, status, display_order, published_at)
                             VALUES (?, ?, ?, ?, ?, ?)"
                        );
                        if(!$insert){
                            mysqli_rollback($conn);
                            ultimateSupportFail("FAQ creation preparation failed", mysqli_error($conn));
                        }
                        mysqli_stmt_bind_param($insert, "ssssis", $question, $values["answer"], $category, $status, $order, $publishedAt);
                        if(!mysqli_stmt_execute($insert)){
                            $error = mysqli_stmt_error($insert);
                            mysqli_stmt_close($insert);
                            mysqli_rollback($conn);
                            ultimateSupportFail("FAQ creation failed", $error);
                        }
                        $newFaqId = (int)mysqli_insert_id($conn);
                        mysqli_stmt_close($insert);
                        $link = mysqli_prepare(
                            $conn,
                            "UPDATE support_questions SET faq_id = ?, review_status = 'Added to FAQ'
                             WHERE id = ? AND faq_id IS NULL"
                        );
                        if(!$link){
                            mysqli_rollback($conn);
                            ultimateSupportFail("support question linking preparation failed", mysqli_error($conn));
                        }
                        mysqli_stmt_bind_param($link, "ii", $newFaqId, $postedSourceId);
                        if(!mysqli_stmt_execute($link) || mysqli_stmt_affected_rows($link) !== 1){
                            $error = mysqli_stmt_error($link);
                            mysqli_stmt_close($link);
                            mysqli_rollback($conn);
                            ultimateSupportFail("FAQ could not be linked to its support question", $error);
                        }
                        mysqli_stmt_close($link);
                        if(!mysqli_commit($conn)){
                            mysqli_rollback($conn);
                            ultimateSupportFail("FAQ link could not be committed", mysqli_error($conn));
                        }
                        $_SESSION["faqs_flash"] = "FAQ created and linked to the support question.";
                        header("Location: faqs.php");
                        exit();
                    }
                }else{
                    $insert = mysqli_prepare(
                        $conn,
                        "INSERT INTO faqs (question, answer, category, status, display_order, published_at)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    if(!$insert) ultimateSupportFail("FAQ creation preparation failed", mysqli_error($conn));
                    mysqli_stmt_bind_param($insert, "ssssis", $question, $values["answer"], $category, $status, $order, $publishedAt);
                    if(!mysqli_stmt_execute($insert)){
                        $error = mysqli_stmt_error($insert);
                        mysqli_stmt_close($insert);
                        ultimateSupportFail("FAQ creation failed", $error);
                    }
                    mysqli_stmt_close($insert);
                    $_SESSION["faqs_flash"] = "FAQ created.";
                    header("Location: faqs.php");
                    exit();
                }
            }
            $faqId = $postedId;
            $sourceQuestionId = $postedSourceId;
        }
    }
}

$currentPage = "faqs";
$pageTitle = $faq ? "Edit FAQ" : "Create FAQ";
$pageDescription = $sourceQuestion ? "Create a verified answer from a recorded customer question." : "Write and prepare an answer for the knowledge base.";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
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
        <div class="faq-admin-head"><div><span class="faq-kicker">ULTIMATE KNOWLEDGE BASE</span><h2><?= ultimateSupportEscape($pageTitle); ?></h2><p><?= ultimateSupportEscape($pageDescription); ?></p></div><a class="faq-button faq-button--quiet" href="faqs.php"><i class="fa-solid fa-arrow-left"></i> FAQ management</a></div>
        <?php foreach($errors as $error): ?><div class="faq-notice faq-notice--error"><?= ultimateSupportEscape($error); ?></div><?php endforeach; ?>
        <?php if($sourceQuestion): ?><div class="faq-notice">Created from customer question: <strong><?= ultimateSupportEscape($sourceQuestion["question"]); ?></strong>. You can edit the question before saving.</div><?php endif; ?>
        <section class="faq-panel">
            <form method="post" class="faq-form" id="faqEditorForm">
                <input type="hidden" name="csrf_token" value="<?= ultimateSupportEscape($supportCsrfToken); ?>">
                <input type="hidden" name="faq_id" value="<?= $faq ? (int)$faq["id"] : ""; ?>">
                <input type="hidden" name="support_question_id" value="<?= $sourceQuestion ? (int)$sourceQuestion["id"] : ""; ?>">
                <div class="faq-form-grid">
                    <label class="faq-field faq-field--wide">Question
                        <input type="text" name="question" maxlength="500" required value="<?= ultimateSupportEscape($values["question"] ?? ""); ?>">
                    </label>
                    <label class="faq-field">Category<select name="category"><?php foreach($supportCategories as $category): ?><option value="<?= ultimateSupportEscape($category); ?>" <?= ($values["category"] ?? "") === $category ? "selected" : ""; ?>><?= ultimateSupportEscape($category); ?></option><?php endforeach; ?></select></label>
                    <label class="faq-field">Status<select name="status"><?php foreach($faqStatuses as $status): ?><option value="<?= ultimateSupportEscape($status); ?>" <?= ($values["status"] ?? "Draft") === $status ? "selected" : ""; ?>><?= ultimateSupportEscape($status); ?></option><?php endforeach; ?></select><small>Drafts and archived FAQs are private. Publication date can be set for later.</small></label>
                    <label class="faq-field">Display order<input type="number" name="display_order" min="0" max="1000000" value="<?= ultimateSupportEscape($values["display_order"] ?? "0"); ?>"></label>
                    <label class="faq-field">Publication date and time<input type="datetime-local" name="published_at" value="<?= ultimateSupportEscape($values["published_at"] ?? ""); ?>"><small>Leave blank to publish immediately when status is Published.</small></label>
                    <div class="faq-field faq-field--wide">
                        <span class="faq-editor-label">Official answer</span>
                        <div class="faq-toolbar" role="toolbar" aria-label="Answer formatting">
                            <button type="button" data-command="bold" aria-label="Bold"><i class="fa-solid fa-bold"></i></button>
                            <button type="button" data-command="italic" aria-label="Italic"><i class="fa-solid fa-italic"></i></button>
                            <button type="button" data-command="underline" aria-label="Underline"><i class="fa-solid fa-underline"></i></button>
                            <button type="button" data-command="insertUnorderedList" aria-label="Bulleted list"><i class="fa-solid fa-list-ul"></i></button>
                            <button type="button" data-command="insertOrderedList" aria-label="Numbered list"><i class="fa-solid fa-list-ol"></i></button>
                            <button type="button" data-command="formatBlock" data-value="h2" aria-label="Heading"><i class="fa-solid fa-heading"></i></button>
                            <button type="button" data-command="formatBlock" data-value="blockquote" aria-label="Quote"><i class="fa-solid fa-quote-left"></i></button>
                            <button type="button" data-command="createLink" aria-label="Insert link"><i class="fa-solid fa-link"></i></button>
                            <button type="button" data-command="removeFormat" aria-label="Remove formatting"><i class="fa-solid fa-eraser"></i></button>
                        </div>
                        <div class="faq-editor" id="faqAnswerEditor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Official FAQ answer"><?= $values["answer"] ?? ""; ?></div>
                        <input type="hidden" name="answer" id="faqAnswerInput">
                        <small>Formatting and links are cleaned before saving. Keep the answer clear and accessible.</small>
                    </div>
                </div>
                <div class="faq-form-actions"><button class="faq-button" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save FAQ</button><?php if($faq): ?><a class="faq-button faq-button--quiet" href="faq-preview.php?id=<?= (int)$faq["id"]; ?>" target="_blank" rel="noopener"><i class="fa-regular fa-eye"></i> Preview</a><?php endif; ?><a class="faq-button faq-button--quiet" href="faqs.php">Cancel</a></div>
            </form>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
<script src="assets/js/faq-editor.js"></script>
</body>
</html>
