<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

require_once "../config.php";

$currentPage = "career-sections";
$pageTitle = "Career Sections";
$pageDescription = "Manage the divisions featured on the public Careers page.";
$errors = [];
$formValues = [
    "section_name" => "",
    "description" => "",
    "career_link" => ""
];
$editId = filter_input(INPUT_GET, "edit", FILTER_VALIDATE_INT, [
    "options" => ["min_range" => 1]
]);
$flashMessage = $_SESSION["career_sections_flash"] ?? "";
unset($_SESSION["career_sections_flash"]);

function careerEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function careerLength($value)
{
    return function_exists("mb_strlen")
        ? mb_strlen($value, "UTF-8")
        : strlen($value);
}

function validCareerLink($value)
{
    if (
        $value === ""
        || careerLength($value) > 500
        || preg_match('/[\x00-\x20\x7f\\\\]/', $value)
    ) {
        return false;
    }

    if (preg_match('/^https?:\/\//i', $value)) {
        $parts = parse_url($value);
        return filter_var($value, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && isset($parts["scheme"], $parts["host"])
            && in_array(strtolower($parts["scheme"]), ["http", "https"], true);
    }

    if (
        substr($value, 0, 2) === "//"
        || preg_match('/^[a-z][a-z0-9+.-]*:/i', $value)
    ) {
        return false;
    }

    $parts = parse_url($value);
    if (
        !is_array($parts)
        || isset($parts["scheme"])
        || isset($parts["host"])
        || empty($parts["path"])
    ) {
        return false;
    }

    return !preg_match('#(^|/)\.\.?(/|$)#', $parts["path"]);
}

function logCareerDatabaseError($connection, $operation)
{
    error_log(
        "Career sections {$operation} failed: "
        . mysqli_error($connection)
    );
}

if (empty($_SESSION["career_sections_csrf"])) {
    $_SESSION["career_sections_csrf"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["career_sections_csrf"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = $_POST["csrf_token"] ?? "";
    $action = $_POST["action"] ?? "";

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    } elseif (!is_string($action)) {
        $errors[] = "Choose a valid action and try again.";
    } elseif ($action === "create" || $action === "update") {
        $nameInput = $_POST["section_name"] ?? null;
        $descriptionInput = $_POST["description"] ?? null;
        $careerLinkInput = $_POST["career_link"] ?? null;
        $validTextInputs = is_string($nameInput)
            && is_string($descriptionInput)
            && is_string($careerLinkInput);
        $name = is_string($nameInput) ? trim($nameInput) : "";
        $description = is_string($descriptionInput) ? trim($descriptionInput) : "";
        $careerLink = is_string($careerLinkInput) ? trim($careerLinkInput) : "";
        $formValues = [
            "section_name" => $name,
            "description" => $description,
            "career_link" => $careerLink
        ];

        if (
            !$validTextInputs
            || $name === ""
            || careerLength($name) > 150
            || preg_match("//u", $name) !== 1
        ) {
            $errors[] = "Enter a section name of up to 150 characters.";
        }
        if (
            !$validTextInputs
            || $description === ""
            || careerLength($description) > 10000
            || preg_match("//u", $description) !== 1
        ) {
            $errors[] = "Enter a description of up to 10,000 characters.";
        }
        if (!$validTextInputs || !validCareerLink($careerLink)) {
            $errors[] = "Enter a valid website URL or relative page link of up to 500 characters.";
        }

        $recordIdInput = $_POST["id"] ?? null;
        $recordId = filter_var(
            is_string($recordIdInput) || is_int($recordIdInput)
                ? $recordIdInput
                : null,
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );
        if ($action === "update" && $recordId === false) {
            $errors[] = "The selected career section is invalid.";
        }

        if (!$errors) {
            if ($action === "create") {
                $statement = mysqli_prepare(
                    $conn,
                    "INSERT INTO career_sections (section_name, description, career_link, status)
                     VALUES (?, ?, ?, 'Hidden')"
                );
                $successMessage = "Career section added as hidden. Publish it when it is ready.";
                $operation = "create";
            } else {
                $statement = mysqli_prepare(
                    $conn,
                    "UPDATE career_sections
                     SET section_name = ?, description = ?, career_link = ?
                     WHERE id = ?"
                );
                $successMessage = "Career section updated.";
                $operation = "update";
            }

            if ($statement) {
                if ($action === "create") {
                    mysqli_stmt_bind_param($statement, "sss", $name, $description, $careerLink);
                } else {
                    mysqli_stmt_bind_param(
                        $statement,
                        "sssi",
                        $name,
                        $description,
                        $careerLink,
                        $recordId
                    );
                }

                if (mysqli_stmt_execute($statement)) {
                    $_SESSION["career_sections_flash"] = $successMessage;
                    mysqli_stmt_close($statement);
                    header("Location: career-sections.php");
                    exit();
                }

                error_log(
                    "Career sections {$operation} failed: "
                    . mysqli_stmt_error($statement)
                );
                mysqli_stmt_close($statement);
                $errors[] = "The career section could not be saved. Please try again.";
            } else {
                logCareerDatabaseError($conn, $operation);
                $errors[] = "The career section could not be saved. Please try again.";
            }
        }

        if ($action === "update" && $recordId !== false) {
            $editId = $recordId;
        }
    } elseif ($action === "set-status" || $action === "delete") {
        $recordIdInput = $_POST["id"] ?? null;
        $recordId = filter_var(
            is_string($recordIdInput) || is_int($recordIdInput)
                ? $recordIdInput
                : null,
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );

        if ($recordId === false) {
            $errors[] = "The selected career section is invalid.";
        } elseif ($action === "set-status") {
            $status = $_POST["status"] ?? "";
            if (!is_string($status) || !in_array($status, ["Published", "Hidden"], true)) {
                $errors[] = "Choose a valid publication status.";
            } else {
                $statement = mysqli_prepare(
                    $conn,
                    "UPDATE career_sections SET status = ? WHERE id = ?"
                );
                if ($statement) {
                    mysqli_stmt_bind_param($statement, "si", $status, $recordId);
                    if (mysqli_stmt_execute($statement)) {
                        $_SESSION["career_sections_flash"] = "Career section status updated.";
                        mysqli_stmt_close($statement);
                        header("Location: career-sections.php");
                        exit();
                    }
                    error_log("Career section status update failed: " . mysqli_stmt_error($statement));
                    mysqli_stmt_close($statement);
                    $errors[] = "The career section status could not be updated. Please try again.";
                } else {
                    logCareerDatabaseError($conn, "status update");
                    $errors[] = "The career section status could not be updated. Please try again.";
                }
            }
        } else {
            $statement = mysqli_prepare($conn, "DELETE FROM career_sections WHERE id = ?");
            if ($statement) {
                mysqli_stmt_bind_param($statement, "i", $recordId);
                if (mysqli_stmt_execute($statement)) {
                    $_SESSION["career_sections_flash"] = "Career section deleted.";
                    mysqli_stmt_close($statement);
                    header("Location: career-sections.php");
                    exit();
                }
                error_log("Career section deletion failed: " . mysqli_stmt_error($statement));
                mysqli_stmt_close($statement);
                $errors[] = "The career section could not be deleted. Please try again.";
            } else {
                logCareerDatabaseError($conn, "deletion");
                $errors[] = "The career section could not be deleted. Please try again.";
            }
        }
    } else {
        $errors[] = "Choose a valid action and try again.";
    }
}

$editingSection = null;
if ($editId !== null && $editId !== false) {
    $statement = mysqli_prepare(
        $conn,
        "SELECT id, section_name, description, career_link
         FROM career_sections
         WHERE id = ?
         LIMIT 1"
    );
    if ($statement) {
        mysqli_stmt_bind_param($statement, "i", $editId);
        if (mysqli_stmt_execute($statement)) {
            $result = mysqli_stmt_get_result($statement);
            $editingSection = $result ? mysqli_fetch_assoc($result) : null;
            if ($editingSection) {
                if ($_SERVER["REQUEST_METHOD"] !== "POST") {
                    $formValues = [
                        "section_name" => $editingSection["section_name"],
                        "description" => $editingSection["description"],
                        "career_link" => $editingSection["career_link"]
                    ];
                }
            } elseif (!$errors) {
                $errors[] = "That career section could not be found.";
            }
        } else {
            error_log("Career section lookup failed: " . mysqli_stmt_error($statement));
            $errors[] = "The selected career section could not be loaded.";
        }
        mysqli_stmt_close($statement);
    } else {
        logCareerDatabaseError($conn, "lookup");
        $errors[] = "The selected career section could not be loaded.";
    }
}

$sections = [];
$listStatement = mysqli_prepare(
    $conn,
    "SELECT id, section_name, description, career_link, status, created_at
     FROM career_sections
     ORDER BY created_at DESC, id DESC"
);
if ($listStatement) {
    if (mysqli_stmt_execute($listStatement)) {
        $listResult = mysqli_stmt_get_result($listStatement);
        if ($listResult) {
            while ($section = mysqli_fetch_assoc($listResult)) {
                $sections[] = $section;
            }
        } else {
            error_log("Career sections result could not be read: " . mysqli_stmt_error($listStatement));
            $errors[] = "Career sections could not be loaded.";
        }
    } else {
        error_log("Career sections list failed: " . mysqli_stmt_error($listStatement));
        $errors[] = "Career sections could not be loaded.";
    }
    mysqli_stmt_close($listStatement);
} else {
    logCareerDatabaseError($conn, "list");
    $errors[] = "Career sections could not be loaded.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Career Sections | Ultimate Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css">
    <style>
        .career-admin-wrap { max-width: 1150px; margin: 0 auto; }
        .career-admin-header { display:flex; justify-content:space-between; align-items:flex-start; gap:20px; margin-bottom:26px; }
        .career-admin-header h2 { margin-bottom:7px; font-size:23px; }
        .career-admin-header p, .career-muted { color:#a5a1ad; font-size:13px; line-height:1.7; }
        .career-panel { margin-bottom:28px; padding:24px; border:1px solid rgba(255,255,255,.08); border-radius:18px; background:rgba(255,255,255,.035); }
        .career-panel h3 { margin-bottom:17px; font-size:17px; }
        .career-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:17px; }
        .career-field { display:flex; flex-direction:column; gap:7px; }
        .career-field-wide { grid-column:1/-1; }
        .career-field label { color:#e7e2eb; font-size:13px; font-weight:500; }
        .career-field input, .career-field textarea { width:100%; padding:12px 14px; border:1px solid rgba(255,255,255,.12); border-radius:10px; outline:none; background:#141118; color:#f5f2f8; font:inherit; font-size:13px; }
        .career-field textarea { min-height:130px; resize:vertical; }
        .career-field input:focus, .career-field textarea:focus { border-color:#a855f7; box-shadow:0 0 0 3px rgba(168,85,247,.12); }
        .career-form-actions, .career-card-actions { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
        .career-form-actions { grid-column:1/-1; margin-top:3px; }
        .career-button { display:inline-flex; min-height:39px; align-items:center; justify-content:center; gap:8px; padding:0 14px; border:1px solid rgba(255,255,255,.12); border-radius:9px; background:rgba(255,255,255,.06); color:#f5f2f8; font:inherit; font-size:12px; font-weight:500; cursor:pointer; }
        .career-button-primary { border-color:transparent; background:#7c3aed; }
        .career-button-primary:hover { background:#8b4cf0; }
        .career-button:hover { border-color:rgba(192,132,252,.6); }
        .career-button-danger { color:#fca5a5; }
        .career-alert { margin-bottom:18px; padding:13px 15px; border:1px solid rgba(248,113,113,.25); border-radius:10px; background:rgba(127,29,29,.16); color:#fecaca; font-size:13px; line-height:1.6; }
        .career-alert-success { border-color:rgba(74,222,128,.25); background:rgba(22,101,52,.16); color:#bbf7d0; }
        .career-alert ul { padding-left:19px; }
        .career-list { display:grid; gap:14px; }
        .career-record { padding:20px; border:1px solid rgba(255,255,255,.08); border-radius:14px; background:rgba(255,255,255,.025); }
        .career-record-top { display:flex; justify-content:space-between; align-items:flex-start; gap:18px; }
        .career-record h3 { margin-bottom:7px; font-size:16px; }
        .career-record p { margin:0 0 12px; color:#c7c2ce; font-size:13px; line-height:1.7; white-space:pre-line; }
        .career-record-link { display:inline-block; max-width:100%; margin-bottom:14px; overflow-wrap:anywhere; color:#c084fc; font-size:12px; }
        .career-status { flex:none; padding:5px 10px; border-radius:20px; background:rgba(148,163,184,.12); color:#cbd5e1; font-size:11px; font-weight:600; }
        .career-status-published { background:rgba(74,222,128,.12); color:#86efac; }
        .career-card-actions form { display:inline-flex; }
        .career-empty { padding:42px 20px; border:1px dashed rgba(255,255,255,.14); border-radius:14px; text-align:center; }
        .career-empty i { margin-bottom:13px; color:#c084fc; font-size:25px; }
        .career-empty h3 { margin-bottom:6px; font-size:16px; }
        @media(max-width:700px) {
            .admin-content { padding:20px; }
            .career-admin-header, .career-record-top { flex-direction:column; }
            .career-form-grid { grid-template-columns:1fr; }
            .career-field-wide, .career-form-actions { grid-column:auto; }
            .career-panel { padding:19px; }
        }
        @media(max-width:450px) {
            .career-card-actions { align-items:stretch; }
            .career-card-actions > *, .career-card-actions form, .career-card-actions .career-button { width:100%; }
        }
    </style>
</head>
<body>
    <?php include "includes/sidebar.php"; ?>
    <main class="admin-main">
        <?php include "includes/topbar.php"; ?>
        <section class="admin-content">
            <div class="career-admin-wrap">
                <header class="career-admin-header">
                    <div>
                        <h2>Career Sections</h2>
                        <p>Manage the business sections shown on the public Careers page.</p>
                    </div>
                    <a class="career-button" href="../careers.php" target="_blank" rel="noopener">
                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        View Careers Page
                    </a>
                </header>

                <?php if ($flashMessage !== ""): ?>
                    <div class="career-alert career-alert-success" role="status"><?= careerEscape($flashMessage); ?></div>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <div class="career-alert" role="alert">
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?= careerEscape($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <section class="career-panel" aria-labelledby="career-form-title">
                    <h3 id="career-form-title"><?= $editingSection ? "Edit Career Section" : "Add a Career Section"; ?></h3>
                    <form method="post" action="career-sections.php<?= $editingSection ? "?edit=" . (int) $editingSection["id"] : ""; ?>">
                        <input type="hidden" name="csrf_token" value="<?= careerEscape($csrfToken); ?>">
                        <input type="hidden" name="action" value="<?= $editingSection ? "update" : "create"; ?>">
                        <?php if ($editingSection): ?>
                            <input type="hidden" name="id" value="<?= (int) $editingSection["id"]; ?>">
                        <?php endif; ?>
                        <div class="career-form-grid">
                            <div class="career-field career-field-wide">
                                <label for="section_name">Career section name</label>
                                <input id="section_name" name="section_name" type="text" maxlength="150" required value="<?= careerEscape($formValues["section_name"]); ?>">
                            </div>
                            <div class="career-field career-field-wide">
                                <label for="description">Description</label>
                                <textarea id="description" name="description" maxlength="10000" required><?= careerEscape($formValues["description"]); ?></textarea>
                            </div>
                            <div class="career-field career-field-wide">
                                <label for="career_link">Individual Careers page link</label>
                                <input id="career_link" name="career_link" type="text" maxlength="500" placeholder="division/careers.php or https://example.com/careers" required value="<?= careerEscape($formValues["career_link"]); ?>">
                            </div>
                            <div class="career-form-actions">
                                <button class="career-button career-button-primary" type="submit">
                                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                                    <?= $editingSection ? "Save Changes" : "Add Section"; ?>
                                </button>
                                <?php if ($editingSection): ?>
                                    <a class="career-button" href="career-sections.php">Cancel</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </section>

                <section aria-labelledby="career-list-title">
                    <h2 id="career-list-title" style="margin:0 0 15px;font-size:18px;">Existing Sections</h2>
                    <?php if ($sections): ?>
                        <div class="career-list">
                            <?php foreach ($sections as $section): ?>
                                <article class="career-record">
                                    <div class="career-record-top">
                                        <div>
                                            <h3><?= careerEscape($section["section_name"]); ?></h3>
                                            <p><?= careerEscape($section["description"]); ?></p>
                                            <a class="career-record-link" href="<?= careerEscape($section["career_link"]); ?>" target="_blank" rel="noopener">
                                                <?= careerEscape($section["career_link"]); ?>
                                            </a>
                                        </div>
                                        <span class="career-status <?= $section["status"] === "Published" ? "career-status-published" : ""; ?>">
                                            <?= careerEscape($section["status"]); ?>
                                        </span>
                                    </div>
                                    <div class="career-card-actions">
                                        <a class="career-button" href="career-sections.php?edit=<?= (int) $section["id"]; ?>">
                                            <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                                        </a>
                                        <form method="post" action="career-sections.php">
                                            <input type="hidden" name="csrf_token" value="<?= careerEscape($csrfToken); ?>">
                                            <input type="hidden" name="action" value="set-status">
                                            <input type="hidden" name="id" value="<?= (int) $section["id"]; ?>">
                                            <input type="hidden" name="status" value="<?= $section["status"] === "Published" ? "Hidden" : "Published"; ?>">
                                            <button class="career-button" type="submit">
                                                <i class="fa-solid <?= $section["status"] === "Published" ? "fa-eye-slash" : "fa-eye"; ?>" aria-hidden="true"></i>
                                                <?= $section["status"] === "Published" ? "Hide" : "Publish"; ?>
                                            </button>
                                        </form>
                                        <form method="post" action="career-sections.php" onsubmit="return confirm('Delete this career section? This cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?= careerEscape($csrfToken); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $section["id"]; ?>">
                                            <button class="career-button career-button-danger" type="submit">
                                                <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="career-empty">
                            <i class="fa-solid fa-briefcase" aria-hidden="true"></i>
                            <h3>No career sections yet</h3>
                            <p class="career-muted">Add a section above to start building the public Careers page.</p>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </section>
        <?php include "includes/footer.php"; ?>
    </main>
</body>
</html>
