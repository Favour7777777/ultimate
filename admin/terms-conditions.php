<?php
if(session_status() === PHP_SESSION_NONE){
    session_start();
}
if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/terms-conditions-functions.php";

if(!mysqli_set_charset($conn, "utf8mb4")){
    ultimateTermsFail("admin database character set setup failed", mysqli_error($conn));
}
if(empty($_SESSION["terms_conditions_csrf_token"])){
    $_SESSION["terms_conditions_csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["terms_conditions_csrf_token"];
$errors = [];
$flash = $_SESSION["terms_conditions_flash"] ?? "";
unset($_SESSION["terms_conditions_flash"]);

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $submittedToken = $_POST["csrf_token"] ?? null;
    if(!is_string($submittedToken) || $submittedToken === "" || !hash_equals($csrfToken, $submittedToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }else{
        $action = is_string($_POST["action"] ?? null) ? $_POST["action"] : "";
        $postedId = filter_var($_POST["section_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

        if(in_array($action, ["delete", "toggle", "move"], true)){
            if($postedId === false){
                $errors[] = "Choose a valid terms section.";
            }elseif($action === "delete"){
                $statement = mysqli_prepare($conn, "DELETE FROM terms_conditions_sections WHERE id = ?");
                if(!$statement) ultimateTermsFail("section deletion preparation failed", mysqli_error($conn));
                mysqli_stmt_bind_param($statement, "i", $postedId);
                if(!mysqli_stmt_execute($statement)){
                    $error = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    ultimateTermsFail("section deletion failed", $error);
                }
                $deleted = mysqli_stmt_affected_rows($statement) === 1;
                mysqli_stmt_close($statement);
                $_SESSION["terms_conditions_flash"] = $deleted ? "Terms section deleted." : "That terms section was not found.";
                header("Location: terms-conditions.php");
                exit();
            }elseif($action === "toggle"){
                $statement = mysqli_prepare(
                    $conn,
                    "UPDATE terms_conditions_sections
                     SET status = CASE WHEN status = 'Published' THEN 'Draft' ELSE 'Published' END,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?"
                );
                if(!$statement) ultimateTermsFail("section publication preparation failed", mysqli_error($conn));
                mysqli_stmt_bind_param($statement, "i", $postedId);
                if(!mysqli_stmt_execute($statement)){
                    $error = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    ultimateTermsFail("section publication update failed", $error);
                }
                $changed = mysqli_stmt_affected_rows($statement) === 1;
                mysqli_stmt_close($statement);
                $_SESSION["terms_conditions_flash"] = $changed ? "Terms section publication status updated." : "That terms section was not found.";
                header("Location: terms-conditions.php");
                exit();
            }else{
                $direction = is_string($_POST["direction"] ?? null) ? $_POST["direction"] : "";
                if(!in_array($direction, ["up", "down"], true)){
                    $errors[] = "Choose a valid section order action.";
                }elseif(!mysqli_begin_transaction($conn)){
                    ultimateTermsFail("section reordering transaction could not start", mysqli_error($conn));
                }else{
                    try{
                        $result = mysqli_query($conn, "SELECT id FROM terms_conditions_sections ORDER BY display_order ASC, id ASC FOR UPDATE");
                        if(!$result) throw new RuntimeException(mysqli_error($conn));
                        $orderedIds = [];
                        while($row = mysqli_fetch_assoc($result)) $orderedIds[] = (int)$row["id"];
                        mysqli_free_result($result);
                        $index = array_search((int)$postedId, $orderedIds, true);
                        $neighborIndex = $index === false ? false : $index + ($direction === "up" ? -1 : 1);
                        if($index === false || !isset($orderedIds[$neighborIndex])){
                            mysqli_rollback($conn);
                            $_SESSION["terms_conditions_flash"] = "The section is already at the end of the list.";
                            header("Location: terms-conditions.php");
                            exit();
                        }
                        [$orderedIds[$index], $orderedIds[$neighborIndex]] = [$orderedIds[$neighborIndex], $orderedIds[$index]];
                        $update = mysqli_prepare($conn, "UPDATE terms_conditions_sections SET display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                        if(!$update) throw new RuntimeException(mysqli_error($conn));
                        foreach($orderedIds as $order => $sectionId){
                            if(!mysqli_stmt_bind_param($update, "ii", $order, $sectionId) || !mysqli_stmt_execute($update)){
                                throw new RuntimeException(mysqli_stmt_error($update));
                            }
                        }
                        mysqli_stmt_close($update);
                        if(!mysqli_commit($conn)) throw new RuntimeException(mysqli_error($conn));
                        $_SESSION["terms_conditions_flash"] = "Terms section order updated.";
                        header("Location: terms-conditions.php");
                        exit();
                    }catch(Throwable $exception){
                        mysqli_rollback($conn);
                        ultimateTermsFail("section reordering failed", $exception->getMessage());
                    }
                }
            }
        }elseif($action === "save"){
            $read = static function(string $key): string {
                $value = $_POST[$key] ?? "";
                return is_string($value) ? trim($value) : "";
            };
            $title = $read("section_title");
            $rawContent = is_string($_POST["section_content"] ?? null) ? $_POST["section_content"] : "";
            $status = $read("status");
            $order = filter_var($_POST["display_order"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 1000000]]);
            $editorId = $postedId === false ? 0 : (int)$postedId;
            $values = [
                "section_title" => $title,
                "section_content" => $rawContent,
                "status" => $status,
                "display_order" => $order === false ? $read("display_order") : (string)$order
            ];
            if($postedId === false && isset($_POST["section_id"]) && $_POST["section_id"] !== ""){
                $errors[] = "This terms section could not be identified.";
            }
            if($title === "" || ultimateBlogLength($title) > 255 || preg_match("//u", $title) !== 1){
                $errors[] = "Enter a valid section title of up to 255 characters.";
            }
            if($order === false){
                $errors[] = "Display order must be a whole number between 0 and 1,000,000.";
            }
            if(!in_array($status, ["Draft", "Published"], true)){
                $errors[] = "Choose Draft or Published.";
            }
            if(ultimateBlogLength($rawContent) > 200000 || preg_match("//u", $rawContent) !== 1){
                $errors[] = "Section content must be valid text up to 200,000 characters.";
            }else{
                try{
                    $values["section_content"] = ultimateTermsSanitizeHtml($rawContent);
                    if(trim(strip_tags($values["section_content"])) === ""){
                        $errors[] = "Write some content before saving this section.";
                    }
                }catch(Throwable $exception){
                    error_log("Ultimate terms and conditions: section sanitization failed: " . $exception->getMessage());
                    $errors[] = "The section content could not be safely processed. Please try again.";
                }
            }
            if(!$errors){
                if($editorId > 0){
                    $statement = mysqli_prepare(
                        $conn,
                        "UPDATE terms_conditions_sections
                         SET section_title = ?, section_content = ?, display_order = ?, status = ?, updated_at = CURRENT_TIMESTAMP
                         WHERE id = ?"
                    );
                    if(!$statement) ultimateTermsFail("section update preparation failed", mysqli_error($conn));
                    if(!mysqli_stmt_bind_param($statement, "ssisi", $title, $values["section_content"], $order, $status, $editorId)){
                        ultimateTermsFail("section update could not be bound", mysqli_stmt_error($statement));
                    }
                }else{
                    $statement = mysqli_prepare(
                        $conn,
                        "INSERT INTO terms_conditions_sections
                            (section_title, section_content, display_order, status, created_at, updated_at)
                         VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
                    );
                    if(!$statement) ultimateTermsFail("section creation preparation failed", mysqli_error($conn));
                    if(!mysqli_stmt_bind_param($statement, "ssis", $title, $values["section_content"], $order, $status)){
                        ultimateTermsFail("section insert could not be bound", mysqli_stmt_error($statement));
                    }
                }
                if(!mysqli_stmt_execute($statement)){
                    $error = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    ultimateTermsFail("section save failed", $error);
                }
                $savedId = $editorId > 0 ? $editorId : (int)mysqli_insert_id($conn);
                mysqli_stmt_close($statement);
                $_SESSION["terms_conditions_flash"] = $status === "Published" ? "Terms section saved and published." : "Terms section saved as a draft.";
                header("Location: terms-conditions.php?id=" . $savedId);
                exit();
            }
        }else{
            $errors[] = "Choose a valid terms action.";
        }
    }
}

$editorId = $editorId ?? 0;
$values = $values ?? ["section_title" => "", "section_content" => "", "status" => "Draft", "display_order" => "0"];
if($_SERVER["REQUEST_METHOD"] !== "POST"){
    $requestedId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if($requestedId === false && isset($_GET["id"])){
        http_response_code(404);
        exit("Terms section not found.");
    }
    if($requestedId){
        $statement = mysqli_prepare(
            $conn,
            "SELECT id, section_title, section_content, display_order, status
             FROM terms_conditions_sections WHERE id = ?"
        );
        if(!$statement) ultimateTermsFail("section editor query preparation failed", mysqli_error($conn));
        mysqli_stmt_bind_param($statement, "i", $requestedId);
        if(!mysqli_stmt_execute($statement)){
            $error = mysqli_stmt_error($statement);
            mysqli_stmt_close($statement);
            ultimateTermsFail("section editor query failed", $error);
        }
        $section = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
        mysqli_stmt_close($statement);
        if(!$section){
            http_response_code(404);
            exit("Terms section not found.");
        }
        $editorId = (int)$section["id"];
        $values = $section;
        try{
            $values["section_content"] = ultimateTermsSanitizeHtml((string)$section["section_content"]);
        }catch(Throwable $exception){
            ultimateTermsFail("stored section sanitization failed", $exception->getMessage());
        }
    }
}

$result = mysqli_query(
    $conn,
    "SELECT id, section_title, display_order, status, updated_at
     FROM terms_conditions_sections
     ORDER BY display_order ASC, id ASC"
);
if(!$result) ultimateTermsFail("section list query failed", mysqli_error($conn));
$sections = [];
$stats = ["total" => 0, "published" => 0, "drafts" => 0];
while($section = mysqli_fetch_assoc($result)){
    $sections[] = $section;
    $stats["total"]++;
    if($section["status"] === "Published") $stats["published"]++;
    else $stats["drafts"]++;
}
mysqli_free_result($result);
if(!$editorId && $_SERVER["REQUEST_METHOD"] !== "POST"){
    $values["display_order"] = (string)count($sections);
}
$currentPage = "terms-conditions";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Terms &amp; Conditions | Ultimate Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css">
    <link rel="stylesheet" href="assets/css/faq-admin.css">
    <link rel="stylesheet" href="assets/css/terms-admin.css">
</head>
<body>
<?php include __DIR__ . "/includes/sidebar.php"; ?>
<main class="admin-main">
    <?php include __DIR__ . "/includes/topbar.php"; ?>
    <section class="admin-content faq-admin">
        <div class="faq-admin-head">
            <div><span class="faq-kicker">WEBSITE CONTENT</span><h2>Terms &amp; Conditions</h2><p>Manage the terms shown on the public website.</p></div>
            <a class="faq-button" href="terms-conditions.php"><i class="fa-solid fa-plus"></i> New section</a>
        </div>
        <?php if($flash): ?><div class="faq-notice"><?= ultimateTermsEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="faq-notice faq-notice--error"><?= ultimateTermsEscape($error); ?></div><?php endforeach; ?>
        <div class="faq-stat-grid faq-stat-grid--four">
            <article class="faq-stat"><span>Total sections</span><strong><?= $stats["total"]; ?></strong><i class="fa-regular fa-file-lines"></i></article>
            <article class="faq-stat"><span>Published</span><strong><?= $stats["published"]; ?></strong><i class="fa-regular fa-circle-check"></i></article>
            <article class="faq-stat"><span>Drafts</span><strong><?= $stats["drafts"]; ?></strong><i class="fa-regular fa-pen-to-square"></i></article>
            <article class="faq-stat"><span>Public page</span><strong><?= $stats["published"] ? "Live" : "Empty"; ?></strong><i class="fa-solid fa-globe"></i></article>
        </div>
        <section class="faq-panel">
            <div class="faq-panel-head"><div><h3><?= $editorId ? "Edit section" : "Create section"; ?></h3><p>Use formatting controls to organize readable terms.</p></div></div>
            <form method="post" id="termsEditorForm">
                <input type="hidden" name="csrf_token" value="<?= ultimateTermsEscape($csrfToken); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="section_id" value="<?= $editorId ?: ""; ?>">
                <input type="hidden" name="section_content" id="termsContent">
                <div class="faq-form-grid">
                    <label class="faq-field faq-field--wide">Section title
                        <input type="text" name="section_title" maxlength="255" required value="<?= ultimateTermsEscape($values["section_title"]); ?>">
                    </label>
                    <label class="faq-field">Publication status
                        <select name="status"><?php foreach(["Draft", "Published"] as $status): ?><option value="<?= $status; ?>" <?= $values["status"] === $status ? "selected" : ""; ?>><?= $status; ?></option><?php endforeach; ?></select>
                        <small>Draft sections remain private.</small>
                    </label>
                    <label class="faq-field">Display order
                        <input type="number" name="display_order" min="0" max="1000000" required value="<?= ultimateTermsEscape($values["display_order"]); ?>">
                    </label>
                    <div class="faq-field faq-field--wide">
                        <span class="faq-editor-label">Section content</span>
                        <div class="faq-toolbar" role="toolbar" aria-label="Terms content formatting">
                            <button type="button" data-command="formatBlock" data-value="p" aria-label="Paragraph">P</button>
                            <button type="button" data-command="formatBlock" data-value="h2" aria-label="Heading">H2</button>
                            <button type="button" data-command="bold" aria-label="Bold"><i class="fa-solid fa-bold"></i></button>
                            <button type="button" data-command="italic" aria-label="Italic"><i class="fa-solid fa-italic"></i></button>
                            <button type="button" data-command="insertUnorderedList" aria-label="Bulleted list"><i class="fa-solid fa-list-ul"></i></button>
                            <button type="button" data-command="insertOrderedList" aria-label="Numbered list"><i class="fa-solid fa-list-ol"></i></button>
                            <button type="button" data-command="createLink" aria-label="Insert link"><i class="fa-solid fa-link"></i></button>
                            <button type="button" data-command="formatBlock" data-value="blockquote" aria-label="Quote"><i class="fa-solid fa-quote-left"></i></button>
                            <button type="button" data-command="removeFormat" aria-label="Remove formatting"><i class="fa-solid fa-eraser"></i></button>
                        </div>
                        <div class="faq-editor" id="termsEditor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Terms section content"><?= $values["section_content"]; ?></div>
                        <small>Formatted content is sanitized before storage and publication.</small>
                    </div>
                </div>
                <div class="faq-form-actions">
                    <button class="faq-button" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save section</button>
                    <?php if($editorId): ?><a class="faq-button faq-button--quiet" href="terms-conditions-preview.php?id=<?= $editorId; ?>" target="_blank" rel="noopener"><i class="fa-regular fa-eye"></i> Preview</a><?php endif; ?>
                    <a class="faq-button faq-button--quiet" href="terms-conditions.php">Clear form</a>
                </div>
            </form>
        </section>
        <section class="faq-panel" style="margin-top:20px">
            <div class="faq-panel-head"><div><h3>Terms sections</h3><p>Manage publication and display sequence.</p></div><a class="faq-button faq-button--quiet" href="../terms-conditions.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Public page</a></div>
            <?php if($sections): ?>
                <div class="faq-table-wrap">
                    <table class="faq-table">
                        <thead><tr><th>Order</th><th>Section</th><th>Status</th><th>Last updated</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach($sections as $index => $section): ?>
                            <tr>
                                <td><?= (int)$section["display_order"]; ?></td>
                                <td class="faq-row-title"><?= ultimateTermsEscape($section["section_title"]); ?></td>
                                <td><span class="faq-status faq-status--<?= strtolower(ultimateTermsEscape($section["status"])); ?>"><?= ultimateTermsEscape($section["status"]); ?></span></td>
                                <td><?= $section["updated_at"] ? ultimateTermsEscape(date("M j, Y", strtotime($section["updated_at"]))) : "—"; ?></td>
                                <td class="faq-actions">
                                    <a class="faq-icon-link" href="terms-conditions.php?id=<?= (int)$section["id"]; ?>" title="Edit section" aria-label="Edit section"><i class="fa-solid fa-pen"></i></a>
                                    <a class="faq-icon-link" href="terms-conditions-preview.php?id=<?= (int)$section["id"]; ?>" title="Preview section" aria-label="Preview section" target="_blank" rel="noopener"><i class="fa-regular fa-eye"></i></a>
                                    <form method="post"><input type="hidden" name="csrf_token" value="<?= ultimateTermsEscape($csrfToken); ?>"><input type="hidden" name="action" value="move"><input type="hidden" name="section_id" value="<?= (int)$section["id"]; ?>"><input type="hidden" name="direction" value="up"><button class="faq-icon-link" type="submit" aria-label="Move section up" title="Move up" <?= $index === 0 ? "disabled" : ""; ?>><i class="fa-solid fa-arrow-up"></i></button></form>
                                    <form method="post"><input type="hidden" name="csrf_token" value="<?= ultimateTermsEscape($csrfToken); ?>"><input type="hidden" name="action" value="move"><input type="hidden" name="section_id" value="<?= (int)$section["id"]; ?>"><input type="hidden" name="direction" value="down"><button class="faq-icon-link" type="submit" aria-label="Move section down" title="Move down" <?= $index === count($sections) - 1 ? "disabled" : ""; ?>><i class="fa-solid fa-arrow-down"></i></button></form>
                                    <form method="post" data-confirm="Change publication status? Only publish content approved for visitors."><input type="hidden" name="csrf_token" value="<?= ultimateTermsEscape($csrfToken); ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="section_id" value="<?= (int)$section["id"]; ?>"><button class="faq-icon-link" type="submit" title="<?= $section["status"] === "Published" ? "Unpublish" : "Publish"; ?>" aria-label="<?= $section["status"] === "Published" ? "Unpublish" : "Publish"; ?>"><i class="fa-solid <?= $section["status"] === "Published" ? "fa-eye-slash" : "fa-circle-check"; ?>"></i></button></form>
                                    <form method="post" data-confirm="Delete this terms section permanently?"><input type="hidden" name="csrf_token" value="<?= ultimateTermsEscape($csrfToken); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="section_id" value="<?= (int)$section["id"]; ?>"><button class="faq-icon-link faq-icon-danger" type="submit" aria-label="Delete section" title="Delete section"><i class="fa-regular fa-trash-can"></i></button></form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="faq-empty"><i class="fa-regular fa-file-lines"></i><h3>No terms sections yet</h3><p>Add section content from the document provided by your organization. No sample terms have been added.</p></div>
            <?php endif; ?>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
<dialog class="terms-confirm-dialog" id="termsConfirmDialog">
    <form method="dialog" class="terms-confirm-card">
        <span class="terms-confirm-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
        <h2>Confirm action</h2>
        <p id="termsConfirmMessage">Are you sure you want to continue?</p>
        <div class="terms-confirm-actions">
            <button type="submit" value="cancel" class="faq-button faq-button--quiet">Cancel</button>
            <button type="button" id="termsConfirmProceed" class="faq-button faq-button--danger">Continue</button>
        </div>
    </form>
</dialog>
<script>
document.addEventListener("DOMContentLoaded", function(){
    const form = document.getElementById("termsEditorForm");
    const editor = document.getElementById("termsEditor");
    const input = document.getElementById("termsContent");
    const dialog = document.getElementById("termsConfirmDialog");
    const message = document.getElementById("termsConfirmMessage");
    const proceed = document.getElementById("termsConfirmProceed");
    let pendingForm = null;
    if(form instanceof HTMLFormElement && editor instanceof HTMLElement && input instanceof HTMLInputElement){
        document.querySelectorAll(".faq-toolbar button[data-command]").forEach(function(button){
            button.addEventListener("click", function(){
                editor.focus();
                const command = button.dataset.command;
                if(!command) return;
                if(command === "createLink"){
                    const url = window.prompt("Enter a link URL");
                    if(url) document.execCommand(command, false, url);
                }else{
                    document.execCommand(command, false, button.dataset.value || null);
                }
            });
        });
        form.addEventListener("submit", function(){ input.value = editor.innerHTML; });
    }
    if(!(dialog instanceof HTMLDialogElement) || !(message instanceof HTMLElement) || !(proceed instanceof HTMLButtonElement)) return;
    document.querySelectorAll("form[data-confirm]").forEach(function(actionForm){
        actionForm.addEventListener("submit", function(event){
            event.preventDefault();
            pendingForm = actionForm;
            message.textContent = actionForm.dataset.confirm || "Are you sure you want to continue?";
            dialog.showModal();
        });
    });
    proceed.addEventListener("click", function(){
        if(!pendingForm) return;
        const formToSubmit = pendingForm;
        pendingForm = null;
        dialog.close();
        formToSubmit.submit();
    });
});
</script>
</body>
</html>
