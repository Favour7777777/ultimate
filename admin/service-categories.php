<?php

session_start();

if(!isset($_SESSION["admin_id"])){
    header("Location: login.php");
    exit();
}

require_once "../config.php";

$currentPage = "service-categories";
$pageTitle = "Service Categories";
$pageDescription = "Manage service subcategories and their marketplace listings";
$error = "";
$csrfToken = $_SESSION["service_category_csrf"] ?? "";

if($csrfToken === ""){
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION["service_category_csrf"] = $csrfToken;
}

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $postedToken = $_POST["csrf_token"] ?? "";
    if(!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)){
        $error = "Your session expired. Refresh the page and try again.";
    }else{
        $action = $_POST["action"] ?? "";
        $subcategoryId = filter_var(
            is_scalar($_POST["subcategory_id"] ?? null) ? $_POST["subcategory_id"] : null,
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );

        if($action === "delete"){
            if($subcategoryId === false){
                $error = "Select a valid service subcategory.";
            }else{
                $countStmt = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS service_count FROM services WHERE subcategory_id = ?"
                );

                if(!$countStmt){
                    $error = "Unable to check services assigned to this subcategory: " .
                        mysqli_error($conn);
                }else{
                    mysqli_stmt_bind_param($countStmt, "i", $subcategoryId);
                    if(!mysqli_stmt_execute($countStmt)){
                        $error = "Unable to check services assigned to this subcategory: " .
                            mysqli_stmt_error($countStmt);
                    }else{
                        $countResult = mysqli_stmt_get_result($countStmt);
                        $serviceCount = (int) mysqli_fetch_assoc($countResult)["service_count"];
                    }
                    mysqli_stmt_close($countStmt);

                    if($error === "" && $serviceCount > 0){
                        $error = "This subcategory cannot be deleted because it has assigned services.";
                    }elseif($error === ""){
                        $deleteStmt = mysqli_prepare(
                            $conn,
                            "DELETE FROM service_subcategories WHERE id = ?"
                        );

                        if(!$deleteStmt){
                            $error = "Unable to prepare subcategory deletion: " .
                                mysqli_error($conn);
                        }else{
                            mysqli_stmt_bind_param($deleteStmt, "i", $subcategoryId);
                            if(!mysqli_stmt_execute($deleteStmt)){
                                $error = mysqli_stmt_errno($deleteStmt) === 1451
                                    ? "This subcategory cannot be deleted because it has assigned services."
                                    : "Unable to delete the service subcategory: " .
                                        mysqli_stmt_error($deleteStmt);
                            }elseif(mysqli_stmt_affected_rows($deleteStmt) !== 1){
                                $error = "The service subcategory no longer exists.";
                            }else{
                                header("Location: service-categories.php?status=deleted");
                                exit();
                            }
                            mysqli_stmt_close($deleteStmt);
                        }
                    }
                }
            }
        }elseif($action === "save"){
            $categoryId = filter_var(
                is_scalar($_POST["category_id"] ?? null) ? $_POST["category_id"] : null,
                FILTER_VALIDATE_INT,
                ["options" => ["min_range" => 1]]
            );
            $name = trim(is_string($_POST["name"] ?? null) ? $_POST["name"] : "");

            if($name === "" || !mb_check_encoding($name, "UTF-8") || mb_strlen($name, "UTF-8") > 150){
                $error = "Enter a service subcategory name of 1 to 150 characters.";
            }elseif($categoryId === false){
                $error = "Select a valid main category.";
            }elseif(isset($_POST["subcategory_id"]) && $subcategoryId === false){
                $error = "Select a valid service subcategory to edit.";
            }else{
                $categoryStmt = mysqli_prepare($conn, "SELECT id FROM categories WHERE id = ?");
                if(!$categoryStmt){
                    $error = "Unable to validate the main category: " . mysqli_error($conn);
                }else{
                    mysqli_stmt_bind_param($categoryStmt, "i", $categoryId);
                    if(!mysqli_stmt_execute($categoryStmt)){
                        $error = "Unable to validate the main category: " .
                            mysqli_stmt_error($categoryStmt);
                    }else{
                        $categoryExists = mysqli_stmt_get_result($categoryStmt)->num_rows === 1;
                    }
                    mysqli_stmt_close($categoryStmt);

                    if($error === "" && !$categoryExists){
                        $error = "Select an existing main category.";
                    }
                }

                if($error === "" && isset($_POST["subcategory_id"])){
                    $existingStmt = mysqli_prepare(
                        $conn,
                        "SELECT id FROM service_subcategories WHERE id = ?"
                    );

                    if(!$existingStmt){
                        $error = "Unable to validate the service subcategory: " .
                            mysqli_error($conn);
                    }else{
                        mysqli_stmt_bind_param($existingStmt, "i", $subcategoryId);
                        if(!mysqli_stmt_execute($existingStmt)){
                            $error = "Unable to validate the service subcategory: " .
                                mysqli_stmt_error($existingStmt);
                        }else{
                            $subcategoryExists = mysqli_stmt_get_result($existingStmt)->num_rows === 1;
                        }
                        mysqli_stmt_close($existingStmt);

                        if($error === "" && !$subcategoryExists){
                            $error = "The service subcategory no longer exists.";
                        }
                    }
                }

                if($error === ""){
                    if(isset($_POST["subcategory_id"])){
                        $saveStmt = mysqli_prepare(
                            $conn,
                            "UPDATE service_subcategories SET category_id = ?, name = ? WHERE id = ?"
                        );

                        if(!$saveStmt){
                            $error = "Unable to prepare the service subcategory update: " .
                                mysqli_error($conn);
                        }else{
                            mysqli_stmt_bind_param($saveStmt, "isi", $categoryId, $name, $subcategoryId);
                        }
                    }else{
                        $saveStmt = mysqli_prepare(
                            $conn,
                            "INSERT INTO service_subcategories (category_id, name) VALUES (?, ?)"
                        );

                        if(!$saveStmt){
                            $error = "Unable to prepare the service subcategory: " .
                                mysqli_error($conn);
                        }else{
                            mysqli_stmt_bind_param($saveStmt, "is", $categoryId, $name);
                        }
                    }

                    if($error === ""){
                        if(!mysqli_stmt_execute($saveStmt)){
                            if(mysqli_stmt_errno($saveStmt) === 1062){
                                $error = "That service subcategory name already exists within the selected main category.";
                            }elseif(mysqli_stmt_errno($saveStmt) === 1451){
                                $error = "A subcategory with assigned services cannot be moved to another main category.";
                            }else{
                                $error = "Unable to save the service subcategory: " .
                                    mysqli_stmt_error($saveStmt);
                            }
                        }else{
                            header(
                                "Location: service-categories.php?status=" .
                                (isset($_POST["subcategory_id"]) ? "updated" : "created")
                            );
                            exit();
                        }
                        mysqli_stmt_close($saveStmt);
                    }
                }
            }
        }else{
            $error = "Select a valid service subcategory action.";
        }
    }
}

$form = [
    "id" => 0,
    "category_id" => 0,
    "name" => ""
];

if(isset($_GET["edit_id"])){
    $editId = filter_var(
        is_scalar($_GET["edit_id"]) ? $_GET["edit_id"] : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );

    if($editId === false){
        $error = "Select a valid service subcategory to edit.";
    }else{
        $editStmt = mysqli_prepare(
            $conn,
            "SELECT id, category_id, name FROM service_subcategories WHERE id = ?"
        );
        if(!$editStmt){
            die("Unable to load the service subcategory: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($editStmt, "i", $editId);
        if(!mysqli_stmt_execute($editStmt)){
            die("Unable to load the service subcategory: " . mysqli_stmt_error($editStmt));
        }
        $editRow = mysqli_fetch_assoc(mysqli_stmt_get_result($editStmt));
        mysqli_stmt_close($editStmt);

        if(!$editRow){
            $error = "The service subcategory no longer exists.";
        }else{
            $form = [
                "id" => (int) $editRow["id"],
                "category_id" => (int) $editRow["category_id"],
                "name" => $editRow["name"]
            ];
        }
    }
}

if(
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "save" &&
    $error !== ""
){
    $form["id"] = isset($_POST["subcategory_id"]) && is_scalar($_POST["subcategory_id"])
        ? (int) $_POST["subcategory_id"]
        : 0;
    $form["category_id"] = isset($_POST["category_id"]) && is_scalar($_POST["category_id"])
        ? (int) $_POST["category_id"]
        : 0;
    $form["name"] = is_string($_POST["name"] ?? null) ? $_POST["name"] : "";
}

$categoryResult = mysqli_query($conn, "SELECT id, title FROM categories ORDER BY title ASC");
if(!$categoryResult){
    die("Unable to load main categories: " . mysqli_error($conn));
}
$categories = mysqli_fetch_all($categoryResult, MYSQLI_ASSOC);

$subcategoryQuery = "
    SELECT
        service_subcategories.id,
        service_subcategories.category_id,
        service_subcategories.name,
        categories.title AS category_name,
        COUNT(services.id) AS service_count
    FROM service_subcategories
    INNER JOIN categories
        ON categories.id = service_subcategories.category_id
    LEFT JOIN services
        ON services.subcategory_id = service_subcategories.id
    GROUP BY
        service_subcategories.id,
        service_subcategories.category_id,
        service_subcategories.name,
        categories.title
    ORDER BY categories.title ASC, service_subcategories.name ASC
";
$subcategoryResult = mysqli_query($conn, $subcategoryQuery);
if(!$subcategoryResult){
    die("Unable to load service subcategories: " . mysqli_error($conn));
}
$subcategories = mysqli_fetch_all($subcategoryResult, MYSQLI_ASSOC);

$statusMessages = [
    "created" => "Service subcategory created.",
    "updated" => "Service subcategory updated.",
    "deleted" => "Service subcategory deleted."
];
$status = is_string($_GET["status"] ?? null) ? $_GET["status"] : "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle); ?> | Ultimate Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin.css">
    <style>
        .subcategory-card,.subcategory-table-wrap{padding:22px;border:1px solid rgba(255,255,255,.07);border-radius:15px;background:rgba(255,255,255,.025)}
        .subcategory-card{margin-bottom:22px}
        .subcategory-card h2{margin:0 0 16px;font-size:14px;font-weight:500}
        .subcategory-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}
        .subcategory-field label{display:block;margin-bottom:7px;color:rgba(255,255,255,.66);font-size:11px}
        .subcategory-field input,.subcategory-field select{width:100%;min-height:42px;padding:10px 12px;border:1px solid rgba(255,255,255,.1);border-radius:9px;background:#111;color:#fff;font:inherit;font-size:12px}
        .subcategory-form-actions{grid-column:1/-1;display:flex;gap:10px;align-items:center}
        .subcategory-button{min-height:38px;padding:0 15px;border:1px solid rgba(255,255,255,.08);border-radius:9px;background:linear-gradient(135deg,#7c3aed,#9333ea);color:#fff;font:inherit;font-size:11px;font-weight:500;text-decoration:none;cursor:pointer}
        .subcategory-button.secondary{display:inline-flex;align-items:center;background:rgba(255,255,255,.04);color:rgba(255,255,255,.7)}
        .subcategory-table-wrap{overflow-x:auto}
        .subcategory-table{width:100%;min-width:620px;border-collapse:collapse}
        .subcategory-table th,.subcategory-table td{padding:13px 12px;border-bottom:1px solid rgba(255,255,255,.06);text-align:left;font-size:11px}
        .subcategory-table th{color:rgba(255,255,255,.48);font-size:9px;text-transform:uppercase;letter-spacing:.5px}
        .subcategory-table td{color:rgba(255,255,255,.8)}
        .subcategory-actions{display:flex;align-items:center;gap:8px;white-space:nowrap}
        .subcategory-actions a,.subcategory-actions button{padding:7px 9px;border:1px solid rgba(255,255,255,.08);border-radius:7px;background:rgba(255,255,255,.035);color:#c28ae9;font:inherit;font-size:10px;text-decoration:none;cursor:pointer}
        .subcategory-actions button{color:#e28d9b}
        .subcategory-actions form{margin:0}
        .subcategory-message{margin:0 0 16px;padding:12px 14px;border:1px solid rgba(239,68,68,.22);border-radius:9px;background:rgba(239,68,68,.08);color:#fca5a5;font-size:11px}
        .subcategory-message.success{border-color:rgba(34,197,94,.2);background:rgba(34,197,94,.07);color:#86efac}
        .subcategory-note,.subcategory-empty{margin:0;padding:24px 12px;text-align:center;color:rgba(255,255,255,.52);font-size:11px}
        @media(max-width:700px){.subcategory-form{grid-template-columns:1fr}.subcategory-form-actions{grid-column:auto}.subcategory-card,.subcategory-table-wrap{padding:16px}}
    </style>
</head>
<body>
    <?php include "includes/sidebar.php"; ?>
    <main class="admin-main">
        <?php include "includes/topbar.php"; ?>
        <section class="admin-content">
            <?php if($error !== ""): ?>
                <div class="subcategory-message"><?= htmlspecialchars($error); ?></div>
            <?php elseif(isset($statusMessages[$status])): ?>
                <div class="subcategory-message success"><?= htmlspecialchars($statusMessages[$status]); ?></div>
            <?php endif; ?>

            <div class="subcategory-card" id="subcategory-form">
                <h2><?= $form["id"] > 0 ? "Edit Service Subcategory" : "Add Service Subcategory"; ?></h2>
                <?php if(count($categories) === 0): ?>
                    <p class="subcategory-note">Create a main category before adding service subcategories.</p>
                <?php else: ?>
                    <form method="POST" class="subcategory-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="action" value="save">
                        <?php if($form["id"] > 0): ?>
                            <input type="hidden" name="subcategory_id" value="<?= (int) $form["id"]; ?>">
                        <?php endif; ?>
                        <div class="subcategory-field">
                            <label for="category_id">Main Category</label>
                            <select id="category_id" name="category_id" required>
                                <option value="">Select a main category</option>
                                <?php foreach($categories as $category): ?>
                                    <option value="<?= (int) $category["id"]; ?>" <?= $form["category_id"] === (int) $category["id"] ? "selected" : ""; ?>>
                                        <?= htmlspecialchars($category["title"]); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="subcategory-field">
                            <label for="name">Subcategory Name</label>
                            <input type="text" id="name" name="name" maxlength="150" value="<?= htmlspecialchars($form["name"], ENT_QUOTES, "UTF-8"); ?>" required>
                        </div>
                        <div class="subcategory-form-actions">
                            <button type="submit" class="subcategory-button">
                                <?= $form["id"] > 0 ? "Save Changes" : "Add Subcategory"; ?>
                            </button>
                            <?php if($form["id"] > 0): ?>
                                <a class="subcategory-button secondary" href="service-categories.php">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

            <div class="subcategory-table-wrap">
                <table class="subcategory-table">
                    <thead>
                        <tr>
                            <th>Subcategory</th>
                            <th>Main Category</th>
                            <th>Services</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($subcategories) === 0): ?>
                            <tr><td colspan="4" class="subcategory-empty">No service subcategories have been added.</td></tr>
                        <?php else: ?>
                            <?php foreach($subcategories as $subcategory): ?>
                                <tr>
                                    <td><?= htmlspecialchars($subcategory["name"]); ?></td>
                                    <td><?= htmlspecialchars($subcategory["category_name"]); ?></td>
                                    <td><?= (int) $subcategory["service_count"]; ?></td>
                                    <td>
                                        <div class="subcategory-actions">
                                            <a href="services.php?subcategory_id=<?= (int) $subcategory["id"]; ?>">View listings</a>
                                            <a href="service-categories.php?edit_id=<?= (int) $subcategory["id"]; ?>#subcategory-form">Edit</a>
                                            <form method="POST" onsubmit="return confirm('Delete this service subcategory?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="subcategory_id" value="<?= (int) $subcategory["id"]; ?>">
                                                <button type="submit">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php include "includes/footer.php"; ?>
    </main>
</body>
</html>
