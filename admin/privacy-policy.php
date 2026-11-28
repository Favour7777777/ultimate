<?php
if(session_status() === PHP_SESSION_NONE){
    session_start();
}
if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/privacy-policy-functions.php";

if(!mysqli_set_charset($conn, "utf8mb4")){
    ultimatePrivacyFail("admin database character set setup failed", mysqli_error($conn));
}
if(empty($_SESSION["privacy_policy_csrf_token"])){
    $_SESSION["privacy_policy_csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["privacy_policy_csrf_token"];
$errors = [];
$flash = $_SESSION["privacy_policy_flash"] ?? "";
unset($_SESSION["privacy_policy_flash"]);

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $submittedToken = $_POST["csrf_token"] ?? null;
    if(!is_string($submittedToken) || $submittedToken === "" || !hash_equals($csrfToken, $submittedToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }else{
        $action = is_string($_POST["action"] ?? null) ? $_POST["action"] : "";
        $postedId = filter_var($_POST["section_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

        if($action === "import_initial"){
            try{
                $imported = ultimatePrivacySeedInitialDrafts($conn);
            }catch(Throwable $exception){
                ultimatePrivacyFail("initial draft import failed", $exception->getMessage());
            }
            $_SESSION["privacy_policy_flash"] = $imported
                ? "The supplied policy copy was imported as draft sections. Verify it before publishing."
                : "Starter policy import skipped because the policy already contains sections.";
            header("Location: privacy-policy.php");
            exit();
        }elseif($action === "delete" || $action === "toggle" || $action === "move"){
            if($postedId === false){
                $errors[] = "Choose a valid policy section.";
            }elseif($action === "delete"){
                $statement = mysqli_prepare($conn, "DELETE FROM privacy_policy_sections WHERE id = ?");
                if(!$statement){
                    ultimatePrivacyFail("section deletion preparation failed", mysqli_error($conn));
                }
                mysqli_stmt_bind_param($statement, "i", $postedId);
                if(!mysqli_stmt_execute($statement)){
                    $error = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    ultimatePrivacyFail("section deletion failed", $error);
                }
                $deleted = mysqli_stmt_affected_rows($statement) === 1;
                mysqli_stmt_close($statement);
                $_SESSION["privacy_policy_flash"] = $deleted ? "Policy section deleted." : "That policy section was not found.";
                header("Location: privacy-policy.php");
                exit();
            }elseif($action === "toggle"){
                $statement = mysqli_prepare(
                    $conn,
                    "UPDATE privacy_policy_sections
                     SET status = CASE WHEN status = 'Published' THEN 'Draft' ELSE 'Published' END,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?"
                );
                if(!$statement){
                    ultimatePrivacyFail("section publication preparation failed", mysqli_error($conn));
                }
                mysqli_stmt_bind_param($statement, "i", $postedId);
                if(!mysqli_stmt_execute($statement)){
                    $error = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    ultimatePrivacyFail("section publication update failed", $error);
                }
                $changed = mysqli_stmt_affected_rows($statement) === 1;
                mysqli_stmt_close($statement);
                $_SESSION["privacy_policy_flash"] = $changed ? "Policy section publication status updated." : "That policy section was not found.";
                header("Location: privacy-policy.php");
                exit();
            }else{
                $direction = is_string($_POST["direction"] ?? null) ? $_POST["direction"] : "";
                if(!in_array($direction, ["up", "down"], true)){
                    $errors[] = "Choose a valid section order action.";
                }elseif(!mysqli_begin_transaction($conn)){
                    ultimatePrivacyFail("section reordering transaction could not start", mysqli_error($conn));
                }else{
                    try{
                        $result = mysqli_query($conn, "SELECT id FROM privacy_policy_sections ORDER BY display_order ASC, id ASC FOR UPDATE");
                        if(!$result){
                            throw new RuntimeException(mysqli_error($conn));
                        }
                        $orderedIds = [];
                        while($row = mysqli_fetch_assoc($result)){
                            $orderedIds[] = (int)$row["id"];
                        }
                        mysqli_free_result($result);
                        $index = array_search((int)$postedId, $orderedIds, true);
                        $neighborIndex = $index === false ? false : $index + ($direction === "up" ? -1 : 1);
                        if($index === false || !isset($orderedIds[$neighborIndex])){
                            mysqli_rollback($conn);
                            $_SESSION["privacy_policy_flash"] = "The section is already at the end of the list.";
                            header("Location: privacy-policy.php");
                            exit();
                        }
                        [$orderedIds[$index], $orderedIds[$neighborIndex]] = [$orderedIds[$neighborIndex], $orderedIds[$index]];
                        $update = mysqli_prepare($conn, "UPDATE privacy_policy_sections SET display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                        if(!$update){
                            throw new RuntimeException(mysqli_error($conn));
                        }
                        foreach($orderedIds as $order => $sectionId){
                            if(!mysqli_stmt_bind_param($update, "ii", $order, $sectionId) || !mysqli_stmt_execute($update)){
                                throw new RuntimeException(mysqli_stmt_error($update));
                            }
                        }
                        mysqli_stmt_close($update);
                        if(!mysqli_commit($conn)){
                            throw new RuntimeException(mysqli_error($conn));
                        }
                        $_SESSION["privacy_policy_flash"] = "Policy section order updated.";
                        header("Location: privacy-policy.php");
                        exit();
                    }catch(Throwable $exception){
                        mysqli_rollback($conn);
                        ultimatePrivacyFail("section reordering failed", $exception->getMessage());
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
            $values = [
                "section_title" => $title,
                "section_content" => $rawContent,
                "status" => $status,
                "display_order" => $order === false ? $read("display_order") : (string)$order
            ];
            $editorId = $postedId === false ? 0 : (int)$postedId;

            if($postedId === false && isset($_POST["section_id"]) && $_POST["section_id"] !== ""){
                $errors[] = "This policy section could not be identified.";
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
                    $values["section_content"] = ultimatePrivacySanitizeHtml($rawContent);
                    if(trim(strip_tags($values["section_content"])) === ""){
                        $errors[] = "Write some content before saving this section.";
                    }
                }catch(Throwable $exception){
                    error_log("Ultimate privacy policy: section sanitization failed: " . $exception->getMessage());
                    $errors[] = "The section content could not be safely processed. Please try again.";
                }
            }

            if(!$errors){
                if($editorId > 0){
                    $statement = mysqli_prepare(
                        $conn,
                        "UPDATE privacy_policy_sections
                         SET section_title = ?, section_content = ?, display_order = ?, status = ?, updated_at = CURRENT_TIMESTAMP
                         WHERE id = ?"
                    );
                    if(!$statement){
                        ultimatePrivacyFail("section update preparation failed", mysqli_error($conn));
                    }
                    if(!mysqli_stmt_bind_param($statement, "ssisi", $title, $values["section_content"], $order, $status, $editorId)){
                        ultimatePrivacyFail("section update could not be bound", mysqli_stmt_error($statement));
                    }
                }else{
                    $statement = mysqli_prepare(
                        $conn,
                        "INSERT INTO privacy_policy_sections
                            (section_title, section_content, display_order, status, created_at, updated_at)
                         VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
                    );
                    if(!$statement){
                        ultimatePrivacyFail("section creation preparation failed", mysqli_error($conn));
                    }
                    if(!mysqli_stmt_bind_param($statement, "ssis", $title, $values["section_content"], $order, $status)){
                        ultimatePrivacyFail("section insert could not be bound", mysqli_stmt_error($statement));
                    }
                }
                if(!mysqli_stmt_execute($statement)){
                    $error = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    ultimatePrivacyFail("section save failed", $error);
                }
                $savedId = $editorId > 0 ? $editorId : (int)mysqli_insert_id($conn);
                mysqli_stmt_close($statement);
                $_SESSION["privacy_policy_flash"] = $status === "Published"
                    ? "Policy section saved and published."
                    : "Policy section saved as a draft.";
                header("Location: privacy-policy.php?id=" . $savedId);
                exit();
            }
        }else{
            $errors[] = "Choose a valid policy action.";
        }
    }
}

$editorId = $editorId ?? 0;
$values = $values ?? [
    "section_title" => "",
    "section_content" => "",
    "status" => "Draft",
    "display_order" => "0"
];
if($_SERVER["REQUEST_METHOD"] !== "POST"){
    $requestedId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if($requestedId === false && isset($_GET["id"])){
        http_response_code(404);
        exit("Policy section not found.");
    }
    if($requestedId){
        $statement = mysqli_prepare(
            $conn,
            "SELECT id, section_title, section_content, display_order, status
             FROM privacy_policy_sections WHERE id = ?"
        );
        if(!$statement){
            ultimatePrivacyFail("section editor query preparation failed", mysqli_error($conn));
        }
        mysqli_stmt_bind_param($statement, "i", $requestedId);
        if(!mysqli_stmt_execute($statement)){
            $error = mysqli_stmt_error($statement);
            mysqli_stmt_close($statement);
            ultimatePrivacyFail("section editor query failed", $error);
        }
        $section = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
        mysqli_stmt_close($statement);
        if(!$section){
            http_response_code(404);
            exit("Policy section not found.");
        }
        $editorId = (int)$section["id"];
        $values = $section;
        try{
            $values["section_content"] = ultimatePrivacySanitizeHtml((string)$section["section_content"]);
        }catch(Throwable $exception){
            ultimatePrivacyFail("stored section sanitization failed", $exception->getMessage());
        }
    }
}

$result = mysqli_query(
    $conn,
    "SELECT id, section_title, display_order, status, updated_at
     FROM privacy_policy_sections
     ORDER BY display_order ASC, id ASC"
);
if(!$result){
    ultimatePrivacyFail("section list query failed", mysqli_error($conn));
}
$sections = [];
$stats = ["total" => 0, "published" => 0, "drafts" => 0];
while($section = mysqli_fetch_assoc($result)){
    $sections[] = $section;
    $stats["total"]++;
    if($section["status"] === "Published"){
        $stats["published"]++;
    }else{
        $stats["drafts"]++;
    }
}
mysqli_free_result($result);
if(!$editorId && $_SERVER["REQUEST_METHOD"] !== "POST"){
    $values["display_order"] = (string)count($sections);
}

$currentPage = "privacy-policy";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy Policy | Ultimate Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css">
    <link rel="stylesheet" href="assets/css/faq-admin.css">
</head>
<body>
<?php include __DIR__ . "/includes/sidebar.php"; ?>
<main class="admin-main">
    <?php include __DIR__ . "/includes/topbar.php"; ?>
    <section class="admin-content faq-admin">
        <div class="faq-admin-head">
            <div><span class="faq-kicker">WEBSITE CONTENT</span><h2>Privacy Policy</h2><p>Manage the sections shown on the public privacy page.</p></div>
            <a class="faq-button" href="privacy-policy.php"><i class="fa-solid fa-plus"></i> New section</a>
        </div>
        <?php if($flash): ?><div class="faq-notice"><?= ultimatePrivacyEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="faq-notice faq-notice--error"><?= ultimatePrivacyEscape($error); ?></div><?php endforeach; ?>
        <div class="faq-stat-grid faq-stat-grid--four">
            <article class="faq-stat"><span>Total sections</span><strong><?= $stats["total"]; ?></strong><i class="fa-regular fa-file-lines"></i></article>
            <article class="faq-stat"><span>Published</span><strong><?= $stats["published"]; ?></strong><i class="fa-regular fa-circle-check"></i></article>
            <article class="faq-stat"><span>Drafts</span><strong><?= $stats["drafts"]; ?></strong><i class="fa-regular fa-pen-to-square"></i></article>
            <article class="faq-stat"><span>Public page</span><strong><?= $stats["published"] ? "Live" : "Empty"; ?></strong><i class="fa-solid fa-globe"></i></article>
        </div>

        <section class="faq-panel">
            <div class="faq-panel-head"><div><h3><?= $editorId ? "Edit section" : "Create section"; ?></h3><p>Use the formatting tools to structure accessible policy content.</p></div></div>
            <form method="post" id="privacyPolicyEditorForm">
                <input type="hidden" name="csrf_token" value="<?= ultimatePrivacyEscape($csrfToken); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="section_id" value="<?= $editorId ?: ""; ?>">
                <input type="hidden" name="section_content" id="privacyPolicyContent">
                <div class="faq-form-grid">
                    <label class="faq-field faq-field--wide">Section title
                        <input type="text" name="section_title" maxlength="255" required value="<?= ultimatePrivacyEscape($values["section_title"]); ?>">
                    </label>
                    <label class="faq-field">Publication status
                        <select name="status">
                            <?php foreach(["Draft", "Published"] as $status): ?>
                                <option value="<?= $status; ?>" <?= $values["status"] === $status ? "selected" : ""; ?>><?= $status; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small>Draft sections are private and do not appear on the public policy.</small>
                    </label>
                    <label class="faq-field">Display order
                        <input type="number" name="display_order" min="0" max="1000000" required value="<?= ultimatePrivacyEscape($values["display_order"]); ?>">
                        <small>Sections are displayed from the lowest number to the highest.</small>
                    </label>
                    <div class="faq-field faq-field--wide">
                        <span class="faq-editor-label">Section content</span>
                        <div class="faq-toolbar" role="toolbar" aria-label="Policy content formatting">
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
                        <div class="faq-editor" id="privacyPolicyEditor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Privacy policy section content"><?= $values["section_content"]; ?></div>
                        <small>Content is sanitized before storage and again before it is displayed. Links to executable or unsafe URL schemes are removed.</small>
                    </div>
                </div>
                <div class="faq-form-actions">
                    <button class="faq-button" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save section</button>
                    <?php if($editorId): ?>
                        <a class="faq-button faq-button--quiet" href="privacy-policy-preview.php?id=<?= $editorId; ?>" target="_blank" rel="noopener"><i class="fa-regular fa-eye"></i> Preview</a>
                    <?php endif; ?>
                    <a class="faq-button faq-button--quiet" href="privacy-policy.php">Clear form</a>
                </div>
            </form>
        </section>

        <section class="faq-panel" style="margin-top:20px">
            <div class="faq-panel-head"><div><h3>Policy sections</h3><p>Only published sections are visible to website visitors. Use the arrows to change section order.</p></div></div>
            <?php if($sections): ?>
                <div class="faq-table-wrap">
                    <table class="faq-table">
                        <thead><tr><th>Order</th><th>Section</th><th>Status</th><th>Updated</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach($sections as $index => $section): ?>
                            <tr>
                                <td><?= (int)$section["display_order"]; ?></td>
                                <td class="faq-row-title"><?= ultimatePrivacyEscape($section["section_title"]); ?></td>
                                <td><span class="faq-status faq-status--<?= strtolower(ultimatePrivacyEscape($section["status"])); ?>"><?= ultimatePrivacyEscape($section["status"]); ?></span></td>
                                <td><?= $section["updated_at"] ? ultimatePrivacyEscape(date("M j, Y", strtotime($section["updated_at"]))) : "—"; ?></td>
                                <td class="faq-actions">
                                    <a class="faq-icon-link" href="privacy-policy.php?id=<?= (int)$section["id"]; ?>" title="Edit section" aria-label="Edit section"><i class="fa-solid fa-pen"></i></a>
                                    <a class="faq-icon-link" href="privacy-policy-preview.php?id=<?= (int)$section["id"]; ?>" title="Preview section" aria-label="Preview section" target="_blank" rel="noopener"><i class="fa-regular fa-eye"></i></a>
                                    <form method="post" aria-label="Move section">
                                        <input type="hidden" name="csrf_token" value="<?= ultimatePrivacyEscape($csrfToken); ?>"><input type="hidden" name="action" value="move"><input type="hidden" name="section_id" value="<?= (int)$section["id"]; ?>">
                                        <input type="hidden" name="direction" value="up"><button class="faq-icon-link" type="submit" aria-label="Move section up" title="Move up" <?= $index === 0 ? "disabled" : ""; ?>><i class="fa-solid fa-arrow-up"></i></button>
                                    </form>
                                    <form method="post" aria-label="Move section">
                                        <input type="hidden" name="csrf_token" value="<?= ultimatePrivacyEscape($csrfToken); ?>"><input type="hidden" name="action" value="move"><input type="hidden" name="section_id" value="<?= (int)$section["id"]; ?>">
                                        <input type="hidden" name="direction" value="down"><button class="faq-icon-link" type="submit" aria-label="Move section down" title="Move down" <?= $index === count($sections) - 1 ? "disabled" : ""; ?>><i class="fa-solid fa-arrow-down"></i></button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('Change publication status? Confirm this section is accurate and ready for public viewing before publishing.');">
                                        <input type="hidden" name="csrf_token" value="<?= ultimatePrivacyEscape($csrfToken); ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="section_id" value="<?= (int)$section["id"]; ?>">
                                        <button class="faq-icon-link" type="submit" title="<?= $section["status"] === "Published" ? "Unpublish" : "Publish"; ?>" aria-label="<?= $section["status"] === "Published" ? "Unpublish" : "Publish"; ?>"><i class="fa-solid <?= $section["status"] === "Published" ? "fa-eye-slash" : "fa-circle-check"; ?>"></i></button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('Delete this policy section permanently?');">
                                        <input type="hidden" name="csrf_token" value="<?= ultimatePrivacyEscape($csrfToken); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="section_id" value="<?= (int)$section["id"]; ?>">
                                        <button class="faq-icon-link faq-icon-danger" type="submit" aria-label="Delete section" title="Delete section"><i class="fa-regular fa-trash-can"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="faq-empty">
                    <i class="fa-regular fa-file-lines"></i>
                    <h3>No policy sections yet</h3>
                    <p>Create a section above, or import the supplied starter policy as editable drafts. The import is skipped if any policy sections already exist.</p>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= ultimatePrivacyEscape($csrfToken); ?>">
                        <input type="hidden" name="action" value="import_initial">
                        <button class="faq-button" type="submit"><i class="fa-solid fa-file-import"></i> Import starter policy drafts</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
<script>
document.addEventListener("DOMContentLoaded", function(){
    const form = document.getElementById("privacyPolicyEditorForm");
    const editor = document.getElementById("privacyPolicyEditor");
    const input = document.getElementById("privacyPolicyContent");
    if(!(form instanceof HTMLFormElement) || !(editor instanceof HTMLElement) || !(input instanceof HTMLInputElement)) return;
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
    form.addEventListener("submit", function(){
        input.value = editor.innerHTML;
    });
});
</script>
</body>
</html>
