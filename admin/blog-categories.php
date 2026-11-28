<?php
$currentPage = "blog-categories";
$pageTitle = "Blog Categories";
$pageDescription = "Organise and publish the topics in your editorial library.";
require_once __DIR__ . "/blog-bootstrap.php";

$errors = [];
$flash = $_SESSION["blog_categories_flash"] ?? "";
unset($_SESSION["blog_categories_flash"]);
$editId = filter_input(INPUT_GET, "edit", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$editing = null;
if($editId){
    $statement = mysqli_prepare($conn, "SELECT id, category_name, description, image, status FROM blog_categories WHERE id = ?");
    if(!$statement){
        die("Unable to load category: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($statement, "i", $editId);
    mysqli_stmt_execute($statement);
    $editing = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);
    if(!$editing){
        header("Location: blog-categories.php");
        exit();
    }
}

$values = $editing ?: ["category_name" => "", "description" => "", "status" => "Published", "image" => ""];
if($_SERVER["REQUEST_METHOD"] === "POST"){
    $submittedToken = $_POST["csrf_token"] ?? "";
    $action = $_POST["action"] ?? "";
    if(!is_string($submittedToken) || !ultimateBlogCheckCsrf($submittedToken, $blogCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }elseif($action === "save"){
        $name = $_POST["category_name"] ?? null;
        $description = $_POST["description"] ?? null;
        $status = $_POST["status"] ?? null;
        $values = [
            "category_name" => is_string($name) ? trim($name) : "",
            "description" => is_string($description) ? trim($description) : "",
            "status" => is_string($status) ? $status : "",
            "image" => $editing["image"] ?? ""
        ];
        if(
            !is_string($name)
            || $values["category_name"] === ""
            || ultimateBlogLength($values["category_name"]) > 150
            || preg_match("//u", $values["category_name"]) !== 1
        ){
            $errors[] = "Enter a category name of up to 150 characters.";
        }
        if(
            !is_string($description)
            || ultimateBlogLength($values["description"]) > 5000
            || preg_match("//u", $values["description"]) !== 1
        ){
            $errors[] = "The description must be valid text up to 5,000 characters.";
        }
        if(!in_array($values["status"], ["Published", "Hidden"], true)){
            $errors[] = "Choose whether this category is published or hidden.";
        }

        $newImage = "";
        if(!$errors){
            try{
                if(isset($_FILES["image"]) && ($_FILES["image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE){
                    $newImage = ultimateBlogUpload($_FILES["image"], "category");
                }
                $imagePath = $newImage !== "" ? $newImage : ($editing["image"] ?? null);
                $slug = ultimateBlogUniqueSlug(
                    $conn,
                    "blog_categories",
                    $values["category_name"],
                    $editId ?: 0
                );

                if($editId){
                    $statement = mysqli_prepare(
                        $conn,
                        "UPDATE blog_categories SET category_name = ?, slug = ?, description = ?, image = ?, status = ? WHERE id = ?"
                    );
                    if(!$statement){
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param(
                        $statement,
                        "sssssi",
                        $values["category_name"],
                        $slug,
                        $values["description"],
                        $imagePath,
                        $values["status"],
                        $editId
                    );
                }else{
                    $statement = mysqli_prepare(
                        $conn,
                        "INSERT INTO blog_categories (category_name, slug, description, image, status) VALUES (?, ?, ?, ?, ?)"
                    );
                    if(!$statement){
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param(
                        $statement,
                        "sssss",
                        $values["category_name"],
                        $slug,
                        $values["description"],
                        $imagePath,
                        $values["status"]
                    );
                }

                if(!mysqli_stmt_execute($statement)){
                    $databaseError = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    throw new RuntimeException($databaseError);
                }
                mysqli_stmt_close($statement);
                if($newImage !== ""){
                    ultimateBlogDeleteMedia($editing["image"] ?? null);
                }
                $_SESSION["blog_categories_flash"] = $editId
                    ? "Category updated."
                    : "Category created.";
                header("Location: blog-categories.php");
                exit();
            }catch(Throwable $exception){
                if($newImage !== ""){
                    ultimateBlogDeleteMedia($newImage);
                }
                ultimateBlogAdminError("category save failed: " . $exception->getMessage());
                $errors[] = "The category could not be saved. Check the image and try again.";
            }
        }
    }elseif($action === "delete"){
        $deleteId = filter_var($_POST["category_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if($deleteId === false){
            $errors[] = "Select a valid category.";
        }else{
            $statement = mysqli_prepare($conn, "SELECT image FROM blog_categories WHERE id = ?");
            mysqli_stmt_bind_param($statement, "i", $deleteId);
            mysqli_stmt_execute($statement);
            $categoryToDelete = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
            mysqli_stmt_close($statement);
            if(!$categoryToDelete){
                $errors[] = "That category could not be found.";
            }else{
                $statement = mysqli_prepare($conn, "SELECT COUNT(*) AS amount FROM blog_posts WHERE category_id = ?");
                mysqli_stmt_bind_param($statement, "i", $deleteId);
                mysqli_stmt_execute($statement);
                $used = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($statement))["amount"];
                mysqli_stmt_close($statement);
                if($used > 0){
                    $errors[] = "This category has articles. Move or delete those articles before removing the category.";
                }else{
                    $statement = mysqli_prepare($conn, "DELETE FROM blog_categories WHERE id = ?");
                    mysqli_stmt_bind_param($statement, "i", $deleteId);
                    if(!mysqli_stmt_execute($statement)){
                        ultimateBlogAdminError("category delete failed: " . mysqli_stmt_error($statement));
                        $errors[] = "The category could not be deleted.";
                    }else{
                        ultimateBlogDeleteMedia($categoryToDelete["image"] ?? null);
                        $_SESSION["blog_categories_flash"] = "Category deleted.";
                        header("Location: blog-categories.php");
                        exit();
                    }
                    mysqli_stmt_close($statement);
                }
            }
        }
    }else{
        $errors[] = "Choose a valid category action.";
    }
}

$categoriesResult = mysqli_query(
    $conn,
    "SELECT c.id, c.category_name, c.slug, c.description, c.image, c.status, c.created_at,
            COUNT(p.id) AS article_count
     FROM blog_categories c
     LEFT JOIN blog_posts p ON p.category_id = c.id
     GROUP BY c.id
     ORDER BY c.created_at DESC"
);
if(!$categoriesResult){
    die("Unable to load blog categories: " . mysqli_error($conn));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blog Categories | Ultimate Admin</title>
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
        <div class="blog-admin-head"><div><span class="blog-kicker">EDITORIAL LIBRARY</span><h2>Categories</h2><p>Published categories appear on the public Blog automatically.</p></div><a class="blog-button" href="blog-post-edit.php"><i class="fa-solid fa-plus"></i> New article</a></div>
        <?php if($flash): ?><div class="blog-notice"><?= ultimateBlogEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="blog-notice blog-notice--error"><?= ultimateBlogEscape($error); ?></div><?php endforeach; ?>
        <div class="blog-admin-columns blog-categories-layout">
            <section class="blog-panel">
                <div class="blog-panel-head"><div><h3>All categories</h3><p><?= mysqli_num_rows($categoriesResult); ?> editorial topics</p></div></div>
                <?php if(mysqli_num_rows($categoriesResult) > 0): ?>
                    <div class="blog-category-list">
                        <?php while($category = mysqli_fetch_assoc($categoriesResult)): ?>
                            <article class="blog-category-row">
                                <?php if($category["image"]): ?><img src="../<?= ultimateBlogEscape($category["image"]); ?>" alt="" class="blog-category-thumb"><?php else: ?><span class="blog-category-thumb blog-category-placeholder"><i class="fa-solid fa-layer-group"></i></span><?php endif; ?>
                                <div class="blog-category-copy">
                                    <a class="blog-category-name" href="blog-category.php?id=<?= (int)$category["id"]; ?>"><?= ultimateBlogEscape($category["category_name"]); ?></a>
                                    <span><?= (int)$category["article_count"]; ?> articles · <?= ultimateBlogEscape($category["status"]); ?></span>
                                    <small><?= ultimateBlogEscape($category["slug"]); ?></small>
                                </div>
                                <a class="blog-icon-link" href="blog-categories.php?edit=<?= (int)$category["id"]; ?>" aria-label="Edit category"><i class="fa-solid fa-pen"></i></a>
                                <form method="post" onsubmit="return confirm('Delete this category? It can only be removed when it has no articles.');">
                                    <input type="hidden" name="csrf_token" value="<?= ultimateBlogEscape($blogCsrfToken); ?>">
                                    <input type="hidden" name="action" value="delete"><input type="hidden" name="category_id" value="<?= (int)$category["id"]; ?>">
                                    <button class="blog-icon-link blog-icon-danger" type="submit" aria-label="Delete category"><i class="fa-regular fa-trash-can"></i></button>
                                </form>
                            </article>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="blog-empty"><i class="fa-solid fa-layer-group"></i><h3>No categories yet</h3><p>Create your first category to organise articles.</p></div>
                <?php endif; ?>
            </section>
            <section class="blog-panel">
                <div class="blog-panel-head"><div><h3><?= $editing ? "Edit category" : "Create category"; ?></h3><p>Names create unique public URL slugs automatically.</p></div></div>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= ultimateBlogEscape($blogCsrfToken); ?>"><input type="hidden" name="action" value="save">
                    <div class="blog-form-grid">
                        <div class="blog-field blog-field--wide"><label for="category_name">Category name</label><input id="category_name" name="category_name" maxlength="150" required value="<?= ultimateBlogEscape($values["category_name"]); ?>"></div>
                        <div class="blog-field blog-field--wide"><label for="description">Description</label><textarea id="description" name="description" maxlength="5000"><?= ultimateBlogEscape($values["description"]); ?></textarea></div>
                        <div class="blog-field"><label for="status">Visibility</label><select id="status" name="status"><option value="Published" <?= $values["status"] === "Published" ? "selected" : ""; ?>>Published</option><option value="Hidden" <?= $values["status"] === "Hidden" ? "selected" : ""; ?>>Hidden</option></select></div>
                        <div class="blog-field"><label for="image">Category image</label><input type="file" id="image" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><small>JPG, PNG or WEBP, up to 8 MB.</small><?php if(!empty($values["image"])): ?><img class="blog-image-preview" src="../<?= ultimateBlogEscape($values["image"]); ?>" alt="Current category image"><?php endif; ?></div>
                    </div>
                    <div class="blog-form-actions"><button class="blog-button" type="submit"><?= $editing ? "Save category" : "Create category"; ?></button><?php if($editing): ?><a class="blog-button blog-button--quiet" href="blog-categories.php">Cancel</a><?php endif; ?></div>
                </form>
            </section>
        </div>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
