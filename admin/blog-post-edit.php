<?php
$currentPage = "blog-post-edit";
$pageTitle = "Write Article";
$pageDescription = "Create and prepare a story for the Ultimate Journal.";
require_once __DIR__ . "/blog-bootstrap.php";

$postId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$post = null;
if($postId){
    $statement = mysqli_prepare(
        $conn,
        "SELECT id, category_id, title, slug, excerpt, content, cover_image, meta_title,
                meta_description, status, is_featured, published_at
         FROM blog_posts WHERE id = ?"
    );
    if(!$statement){
        die("Unable to load article: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($statement, "i", $postId);
    mysqli_stmt_execute($statement);
    $post = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);
    if(!$post){
        header("Location: blog-posts.php");
        exit();
    }
    $pageTitle = "Edit Article";
}

$values = $post ?: [
    "category_id" => (string)(filter_input(INPUT_GET, "category_id", FILTER_VALIDATE_INT) ?: ""),
    "title" => "",
    "slug" => "",
    "excerpt" => "",
    "content" => "",
    "cover_image" => "",
    "meta_title" => "",
    "meta_description" => "",
    "status" => "Draft",
    "is_featured" => 0,
    "published_at" => ""
];
$errors = [];
$flash = "";

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $token = $_POST["csrf_token"] ?? "";
    if(!is_string($token) || !ultimateBlogCheckCsrf($token, $blogCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }else{
        $read = static function(string $key): string {
            $value = $_POST[$key] ?? "";
            return is_string($value) ? trim($value) : "";
        };
        $title = $read("title");
        $categoryId = filter_var($_POST["category_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        $excerpt = $read("excerpt");
        $rawContent = is_string($_POST["content"] ?? null) ? $_POST["content"] : "";
        $content = "";
        $slugInput = $read("slug");
        $metaTitle = $read("meta_title");
        $metaDescription = $read("meta_description");
        $status = $read("status");
        $featured = ($_POST["is_featured"] ?? "") === "1" ? 1 : 0;
        $publishedInput = $read("published_at");
        $values = [
            "category_id" => $categoryId === false ? "" : (string)$categoryId,
            "title" => $title,
            "slug" => $slugInput,
            "excerpt" => $excerpt,
            "content" => $rawContent,
            "cover_image" => $post["cover_image"] ?? "",
            "meta_title" => $metaTitle,
            "meta_description" => $metaDescription,
            "status" => $status,
            "is_featured" => $featured,
            "published_at" => $publishedInput
        ];

        if($title === "" || ultimateBlogLength($title) > 255 || preg_match("//u", $title) !== 1){
            $errors[] = "Enter a valid article title of up to 255 characters.";
        }
        if($categoryId === false){
            $errors[] = "Choose an article category.";
        }
        if(ultimateBlogLength($excerpt) > 1000 || preg_match("//u", $excerpt) !== 1){
            $errors[] = "The excerpt must be valid text up to 1,000 characters.";
        }
        if(ultimateBlogLength($metaTitle) > 255 || ultimateBlogLength($metaDescription) > 320){
            $errors[] = "SEO title must be 255 characters or fewer and description 320 characters or fewer.";
        }
        $validArticleContent = ultimateBlogLength($rawContent) <= 200000
            && preg_match("//u", $rawContent) === 1;
        if(!$validArticleContent){
            $values["content"] = "";
            $errors[] = "Article content must be valid text up to 200,000 characters.";
        }
        if(!in_array($status, ["Draft", "Published", "Archived"], true)){
            $errors[] = "Choose Draft, Published, or Archived.";
        }
        if($slugInput !== "" && (
            ultimateBlogLength($slugInput) > 280
            || preg_match('/^[a-zA-Z0-9\p{L}\p{N}\s._-]+$/u', $slugInput) !== 1
        )){
            $errors[] = "Use letters, numbers, spaces, hyphens, underscores or periods for the slug.";
        }

        if($validArticleContent){
            try{
                $content = ultimateBlogSanitizeHtml($rawContent);
                if(trim(strip_tags($content)) === ""){
                    $errors[] = "Write some article content before saving.";
                }
            }catch(Throwable $exception){
                ultimateBlogAdminError("content sanitization failed: " . $exception->getMessage());
                $errors[] = "The article content could not be safely processed.";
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
        if($status === "Published" && !$publishedAt){
            $errors[] = "A published article must have a publication date.";
        }

        if($categoryId !== false){
            $statement = mysqli_prepare($conn, "SELECT status FROM blog_categories WHERE id = ?");
            mysqli_stmt_bind_param($statement, "i", $categoryId);
            mysqli_stmt_execute($statement);
            $categoryStatus = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
            mysqli_stmt_close($statement);
            if(!$categoryStatus){
                $errors[] = "The selected category no longer exists.";
            }elseif($status === "Published" && $categoryStatus["status"] !== "Published"){
                $errors[] = "Publish the selected category before publishing this article.";
            }
        }

        if(
            !empty($_POST["remove_cover"])
            && isset($_FILES["cover_image"])
            && ($_FILES["cover_image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
        ){
            $errors[] = "Choose either a new cover image or remove the current image, not both.";
        }

        $newCover = "";
        if(!$errors){
            try{
                if(isset($_FILES["cover_image"]) && ($_FILES["cover_image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE){
                    $newCover = ultimateBlogUpload($_FILES["cover_image"], "cover");
                }
                $coverPath = !empty($_POST["remove_cover"])
                    ? null
                    : ($newCover !== "" ? $newCover : ($post["cover_image"] ?? null));
                $slugSource = $slugInput !== "" ? $slugInput : $title;
                $slug = ultimateBlogUniqueSlug(
                    $conn,
                    "blog_posts",
                    $slugSource,
                    $postId ?: 0
                );

                if($postId){
                    $statement = mysqli_prepare(
                        $conn,
                        "UPDATE blog_posts SET category_id = ?, title = ?, slug = ?, excerpt = ?, content = ?,
                         cover_image = ?, meta_title = ?, meta_description = ?, status = ?, is_featured = ?, published_at = ?
                         WHERE id = ?"
                    );
                    if(!$statement){
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    $types = "i" . str_repeat("s", 8) . "isi";
                    mysqli_stmt_bind_param(
                        $statement,
                        $types,
                        $categoryId,
                        $title,
                        $slug,
                        $excerpt,
                        $content,
                        $coverPath,
                        $metaTitle,
                        $metaDescription,
                        $status,
                        $featured,
                        $publishedAt,
                        $postId
                    );
                }else{
                    $statement = mysqli_prepare(
                        $conn,
                        "INSERT INTO blog_posts
                         (category_id, title, slug, excerpt, content, cover_image, meta_title, meta_description, status, is_featured, published_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    if(!$statement){
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    $types = "i" . str_repeat("s", 8) . "is";
                    mysqli_stmt_bind_param(
                        $statement,
                        $types,
                        $categoryId,
                        $title,
                        $slug,
                        $excerpt,
                        $content,
                        $coverPath,
                        $metaTitle,
                        $metaDescription,
                        $status,
                        $featured,
                        $publishedAt
                    );
                }

                if(!mysqli_stmt_execute($statement)){
                    $databaseError = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    throw new RuntimeException($databaseError);
                }
                mysqli_stmt_close($statement);
                if($newCover !== "" && !empty($post["cover_image"])){
                    ultimateBlogDeleteMedia($post["cover_image"]);
                }elseif(!empty($_POST["remove_cover"]) && !empty($post["cover_image"])){
                    ultimateBlogDeleteMedia($post["cover_image"]);
                }
                $_SESSION["blog_posts_flash"] = $postId ? "Article updated." : "Article created.";
                header("Location: blog-posts.php");
                exit();
            }catch(Throwable $exception){
                if($newCover !== ""){
                    ultimateBlogDeleteMedia($newCover);
                }
                ultimateBlogAdminError("article save failed: " . $exception->getMessage());
                $errors[] = "The article could not be saved. Check the fields and try again.";
            }
        }
    }
}

$values["content"] = ultimateBlogSanitizeHtml((string)$values["content"]);

$categoryResult = mysqli_query($conn, "SELECT id, category_name, status FROM blog_categories ORDER BY category_name");
if(!$categoryResult){
    die("Unable to load categories: " . mysqli_error($conn));
}
$categoryRows = [];
while($categoryRow = mysqli_fetch_assoc($categoryResult)){
    $categoryRows[] = $categoryRow;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= ultimateBlogEscape($pageTitle); ?> | Ultimate Admin</title>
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
        <div class="blog-admin-head"><div><span class="blog-kicker">ULTIMATE JOURNAL</span><h2><?= $post ? "Edit article" : "Write an article"; ?></h2><p>Draft privately or publish when your story is ready.</p></div><a class="blog-button blog-button--quiet" href="blog-posts.php"><i class="fa-solid fa-arrow-left"></i> All articles</a></div>
        <?php foreach($errors as $error): ?><div class="blog-notice blog-notice--error"><?= ultimateBlogEscape($error); ?></div><?php endforeach; ?>
        <section class="blog-panel">
            <?php if(!$categoryRows): ?><div class="blog-notice blog-notice--error">Create a category before writing an article.</div><?php endif; ?>
            <form method="post" enctype="multipart/form-data" id="blogArticleForm">
                <input type="hidden" name="csrf_token" value="<?= ultimateBlogEscape($blogCsrfToken); ?>">
                <input type="hidden" name="content" id="articleContent">
                <div class="blog-form-grid">
                    <div class="blog-field blog-field--wide"><label for="articleTitle">Article title</label><input id="articleTitle" name="title" maxlength="255" required value="<?= ultimateBlogEscape($values["title"]); ?>"></div>
                    <div class="blog-field"><label for="articleSlug">URL slug</label><input id="articleSlug" name="slug" maxlength="280" value="<?= ultimateBlogEscape($values["slug"]); ?>" placeholder="Generated from the title if blank"><small>Unique URL-friendly slug. Edit it if you prefer a specific URL.</small></div>
                    <div class="blog-field"><label for="categoryId">Category</label><select id="categoryId" name="category_id" required><option value="">Select a category</option><?php foreach($categoryRows as $categoryRow): ?><option value="<?= (int)$categoryRow["id"]; ?>" <?= (string)$values["category_id"] === (string)$categoryRow["id"] ? "selected" : ""; ?>><?= ultimateBlogEscape($categoryRow["category_name"]); ?><?= $categoryRow["status"] !== "Published" ? " (hidden)" : ""; ?></option><?php endforeach; ?></select></div>
                    <div class="blog-field blog-field--wide"><label for="excerpt">Short excerpt</label><textarea id="excerpt" name="excerpt" maxlength="1000" rows="3"><?= ultimateBlogEscape($values["excerpt"]); ?></textarea></div>
                    <div class="blog-field blog-field--wide">
                        <label>Full article content</label>
                        <div class="blog-toolbar" role="toolbar" aria-label="Article formatting">
                            <button type="button" data-command="formatBlock" data-value="p" title="Paragraph">P</button>
                            <button type="button" data-command="formatBlock" data-value="h2" title="Heading 2">H2</button>
                            <button type="button" data-command="formatBlock" data-value="h3" title="Heading 3">H3</button>
                            <button type="button" data-command="bold" title="Bold"><i class="fa-solid fa-bold"></i></button>
                            <button type="button" data-command="italic" title="Italic"><i class="fa-solid fa-italic"></i></button>
                            <button type="button" data-command="insertUnorderedList" title="Bulleted list"><i class="fa-solid fa-list-ul"></i></button>
                            <button type="button" data-command="insertOrderedList" title="Numbered list"><i class="fa-solid fa-list-ol"></i></button>
                            <button type="button" data-command="createLink" title="Insert link"><i class="fa-solid fa-link"></i></button>
                            <button type="button" data-command="blockquote" title="Quote"><i class="fa-solid fa-quote-left"></i></button>
                            <button type="button" data-command="justifyLeft" title="Align left"><i class="fa-solid fa-align-left"></i></button>
                            <button type="button" data-command="justifyCenter" title="Align center"><i class="fa-solid fa-align-center"></i></button>
                            <button type="button" data-command="justifyRight" title="Align right"><i class="fa-solid fa-align-right"></i></button>
                            <button type="button" data-command="justifyFull" title="Justify"><i class="fa-solid fa-align-justify"></i></button>
                            <button type="button" data-command="insertImage" title="Insert image URL"><i class="fa-regular fa-image"></i></button>
                        </div>
                        <div class="blog-editor" id="blogEditor" contenteditable="true" role="textbox" aria-multiline="true"><?= $values["content"]; ?></div>
                        <small>Formatting is sanitised when saved. Images in the article can be added using a secure image URL.</small>
                    </div>
                    <div class="blog-field"><label for="coverImage">Cover image</label><input type="file" id="coverImage" name="cover_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><small>JPG, PNG or WEBP, up to 8 MB.</small><?php if(!empty($values["cover_image"])): ?><img class="blog-image-preview" src="../<?= ultimateBlogEscape($values["cover_image"]); ?>" alt="Current cover image"><label class="blog-check"><input type="checkbox" name="remove_cover" value="1"> Remove current cover image</label><?php endif; ?></div>
                    <div class="blog-field"><label for="status">Publication status</label><select id="status" name="status"><?php foreach(["Draft","Published","Archived"] as $status): ?><option value="<?= $status; ?>" <?= $values["status"] === $status ? "selected" : ""; ?>><?= $status; ?></option><?php endforeach; ?></select></div>
                    <div class="blog-field"><label for="publishedAt">Publication date</label><input type="datetime-local" id="publishedAt" name="published_at" value="<?= !empty($values["published_at"]) ? ultimateBlogEscape(date("Y-m-d\TH:i", strtotime($values["published_at"]))) : ""; ?>"><small>Leave blank to use the current time when publishing.</small></div>
                    <div class="blog-field"><label class="blog-check"><input type="checkbox" name="is_featured" value="1" <?= (int)$values["is_featured"] === 1 ? "checked" : ""; ?>> Feature this article</label><small>Featured stories appear in the main editorial feature.</small></div>
                    <div class="blog-field blog-field--wide"><label for="metaTitle">SEO title</label><input id="metaTitle" name="meta_title" maxlength="255" value="<?= ultimateBlogEscape($values["meta_title"]); ?>"></div>
                    <div class="blog-field blog-field--wide"><label for="metaDescription">SEO description</label><textarea id="metaDescription" name="meta_description" maxlength="320" rows="2"><?= ultimateBlogEscape($values["meta_description"]); ?></textarea></div>
                </div>
                <div class="blog-form-actions"><button class="blog-button" type="submit" <?= !$categoryRows ? "disabled" : ""; ?>><?= $post ? "Save article" : "Create article"; ?></button><?php if($post): ?><a class="blog-button blog-button--quiet" target="_blank" rel="noopener" href="../blog-details.php?slug=<?= rawurlencode($post["slug"]); ?>&amp;preview=1"><i class="fa-regular fa-eye"></i> Preview</a><?php endif; ?><a class="blog-button blog-button--quiet" href="blog-posts.php">Cancel</a></div>
            </form>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
<script>
(function(){
    const editor = document.getElementById("blogEditor");
    const form = document.getElementById("blogArticleForm");
    const output = document.getElementById("articleContent");
    if(!editor || !form || !output){return;}
    document.querySelectorAll(".blog-toolbar button").forEach(function(button){
        button.addEventListener("click", function(){
            editor.focus();
            const command = button.dataset.command;
            if(command === "createLink"){
                const url = window.prompt("Enter a link URL (https://, http://, mailto:, or a site path):");
                if(url){document.execCommand("createLink", false, url);}
            }else if(command === "insertImage"){
                const url = window.prompt("Enter an image URL (https:// or a site path):");
                if(url){document.execCommand("insertImage", false, url);}
            }else if(command === "blockquote"){
                document.execCommand("formatBlock", false, "blockquote");
            }else{
                document.execCommand(command, false, button.dataset.value || null);
            }
        });
    });
    form.addEventListener("submit", function(){
        output.value = editor.innerHTML;
    });
}());
</script>
</body>
</html>
