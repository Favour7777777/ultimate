<?php
$currentPage = "news-post-edit";
$pageTitle = "Add News";
$pageDescription = "Write an official Ultimate announcement.";
require_once __DIR__ . "/news-bootstrap.php";

$postId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$post = null;
if($postId){
    $statement = mysqli_prepare($conn, "SELECT id, title, slug, excerpt, content, cover_image, status, is_featured, published_at FROM news_articles WHERE id = ?");
    if(!$statement){
        throw new RuntimeException("Unable to load announcement: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($statement, "i", $postId);
    if(!mysqli_stmt_execute($statement)){
        throw new RuntimeException("Unable to load announcement: " . mysqli_stmt_error($statement));
    }
    $post = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
    mysqli_stmt_close($statement);
    if(!$post){
        header("Location: news-posts.php");
        exit();
    }
    $pageTitle = "Edit News";
}

$values = $post ?: ["title" => "", "slug" => "", "excerpt" => "", "content" => "", "cover_image" => "", "status" => "Draft", "is_featured" => 0, "published_at" => ""];
$errors = [];
if($_SERVER["REQUEST_METHOD"] === "POST"){
    $token = $_POST["csrf_token"] ?? "";
    if(!is_string($token) || !ultimateNewsCheckCsrf($token, $newsCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }else{
        $read = static function(string $key): string {
            $value = $_POST[$key] ?? "";
            return is_string($value) ? trim($value) : "";
        };
        $title = $read("title");
        $slugInput = $read("slug");
        $excerpt = $read("excerpt");
        $rawContent = is_string($_POST["content"] ?? null) ? $_POST["content"] : "";
        $status = $read("status");
        $featured = ($_POST["is_featured"] ?? "") === "1" ? 1 : 0;
        $publishedInput = $read("published_at");
        $values = ["title" => $title, "slug" => $slugInput, "excerpt" => $excerpt, "content" => $rawContent, "cover_image" => $post["cover_image"] ?? "", "status" => $status, "is_featured" => $featured, "published_at" => $publishedInput];

        if($title === "" || ultimateNewsLength($title) > 255 || preg_match("//u", $title) !== 1){
            $errors[] = "Enter a valid headline of up to 255 characters.";
        }
        if(ultimateNewsLength($excerpt) > 2000 || preg_match("//u", $excerpt) !== 1){
            $errors[] = "The short description must be valid text up to 2,000 characters.";
        }
        if(ultimateNewsLength($rawContent) > 300000 || preg_match("//u", $rawContent) !== 1){
            $errors[] = "News content must be valid text up to 300,000 characters.";
        }
        if(!in_array($status, ["Draft", "Published", "Archived"], true)){
            $errors[] = "Choose Draft, Published, or Archived.";
        }
        if($slugInput !== "" && (ultimateNewsLength($slugInput) > 180 || preg_match('/^[\p{L}\p{N}\s._-]+$/u', $slugInput) !== 1)){
            $errors[] = "Use letters, numbers, spaces, hyphens, underscores or periods for the URL slug.";
        }
        $content = "";
        if(!$errors){
            try{
                $content = ultimateNewsSanitizeHtml($rawContent);
                if(trim(strip_tags($content)) === ""){
                    $errors[] = "Write some news content before saving.";
                }
            }catch(RuntimeException $exception){
                ultimateNewsAdminError("content sanitization failed: " . $exception->getMessage());
                $errors[] = "The news content could not be safely processed.";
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
            $errors[] = "A published announcement must have a publication date.";
        }
        if(!empty($_POST["remove_cover"]) && isset($_FILES["cover_image"]) && ($_FILES["cover_image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE){
            $errors[] = "Choose either a new cover image or remove the current image, not both.";
        }

        $newCover = "";
        if(!$errors){
            try{
                if(isset($_FILES["cover_image"]) && ($_FILES["cover_image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE){
                    $newCover = ultimateNewsUpload($_FILES["cover_image"]);
                }
                $coverPath = !empty($_POST["remove_cover"]) ? null : ($newCover !== "" ? $newCover : ($post["cover_image"] ?? null));
                $slugSource = $slugInput !== "" ? $slugInput : $title;
                $slug = ultimateNewsUniqueSlug($conn, $slugSource, $postId ?: 0);
                if($postId){
                    $statement = mysqli_prepare($conn, "UPDATE news_articles SET title = ?, slug = ?, excerpt = ?, content = ?, cover_image = ?, status = ?, is_featured = ?, published_at = ? WHERE id = ?");
                    if(!$statement){
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($statement, "ssssssisi", $title, $slug, $excerpt, $content, $coverPath, $status, $featured, $publishedAt, $postId);
                }else{
                    $statement = mysqli_prepare($conn, "INSERT INTO news_articles (title, slug, excerpt, content, cover_image, status, is_featured, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    if(!$statement){
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($statement, "ssssssis", $title, $slug, $excerpt, $content, $coverPath, $status, $featured, $publishedAt);
                }
                if(!mysqli_stmt_execute($statement)){
                    $databaseError = mysqli_stmt_error($statement);
                    mysqli_stmt_close($statement);
                    throw new RuntimeException($databaseError);
                }
                mysqli_stmt_close($statement);
                if($newCover !== "" || !empty($_POST["remove_cover"])){
                    ultimateNewsDeleteMedia($post["cover_image"] ?? null);
                }
                $_SESSION["news_posts_flash"] = $postId ? "Announcement updated." : "Announcement created.";
                header("Location: news-posts.php");
                exit();
            }catch(Throwable $exception){
                if($newCover !== ""){
                    ultimateNewsDeleteMedia($newCover);
                }
                ultimateNewsAdminError("announcement save failed: " . $exception->getMessage());
                $errors[] = "The announcement could not be saved. Check the fields and try again.";
            }
        }
    }
}
$values["content"] = ultimateNewsSanitizeHtml((string)$values["content"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= ultimateNewsEscape($pageTitle); ?> | Ultimate Admin</title>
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
        <div class="blog-admin-head"><div><span class="blog-kicker">ULTIMATE NEWSROOM</span><h2><?= $post ? "Edit announcement" : "Write an announcement"; ?></h2><p>Keep official company news distinct from educational Blog articles.</p></div><a class="blog-button blog-button--quiet" href="news-posts.php"><i class="fa-solid fa-arrow-left"></i> All news</a></div>
        <?php foreach($errors as $error): ?><div class="blog-notice blog-notice--error"><?= ultimateNewsEscape($error); ?></div><?php endforeach; ?>
        <section class="blog-panel">
            <form method="post" enctype="multipart/form-data" id="newsArticleForm">
                <input type="hidden" name="csrf_token" value="<?= ultimateNewsEscape($newsCsrfToken); ?>"><input type="hidden" name="content" id="newsArticleContent">
                <div class="blog-form-grid">
                    <div class="blog-field blog-field--wide"><label for="newsTitle">Headline</label><input id="newsTitle" name="title" maxlength="255" required value="<?= ultimateNewsEscape($values["title"]); ?>"></div>
                    <div class="blog-field blog-field--wide"><label for="newsSlug">URL slug</label><input id="newsSlug" name="slug" maxlength="180" value="<?= ultimateNewsEscape($values["slug"]); ?>" placeholder="Generated from the headline if blank"><small>Unique URL-friendly address. You may edit it before saving.</small></div>
                    <div class="blog-field blog-field--wide"><label for="newsExcerpt">Short description</label><textarea id="newsExcerpt" name="excerpt" maxlength="2000" rows="3"><?= ultimateNewsEscape($values["excerpt"]); ?></textarea></div>
                    <div class="blog-field blog-field--wide">
                        <label for="newsEditor">Full announcement</label>
                        <div class="blog-toolbar" role="toolbar" aria-label="Announcement formatting">
                            <button type="button" data-command="formatBlock" data-value="p" title="Paragraph">P</button><button type="button" data-command="formatBlock" data-value="h2" title="Heading 2">H2</button><button type="button" data-command="formatBlock" data-value="h3" title="Heading 3">H3</button><button type="button" data-command="bold" title="Bold"><i class="fa-solid fa-bold"></i></button><button type="button" data-command="italic" title="Italic"><i class="fa-solid fa-italic"></i></button><button type="button" data-command="insertUnorderedList" title="Bulleted list"><i class="fa-solid fa-list-ul"></i></button><button type="button" data-command="insertOrderedList" title="Numbered list"><i class="fa-solid fa-list-ol"></i></button><button type="button" data-command="createLink" title="Insert link"><i class="fa-solid fa-link"></i></button><button type="button" data-command="blockquote" title="Quote"><i class="fa-solid fa-quote-left"></i></button>
                        </div>
                        <div class="blog-editor" id="newsEditor" contenteditable="true" role="textbox" aria-multiline="true"><?= $values["content"]; ?></div>
                        <small>Formatting is sanitised before saving. Add imagery using the cover image field.</small>
                    </div>
                    <div class="blog-field"><label for="newsCover">Cover image</label><input type="file" id="newsCover" name="cover_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><small>JPG, PNG or WEBP, up to 8 MB.</small><?php if(!empty($values["cover_image"])): ?><img class="blog-image-preview" src="../<?= ultimateNewsEscape($values["cover_image"]); ?>" alt="Current announcement cover"><label class="blog-check"><input type="checkbox" name="remove_cover" value="1"> Remove current cover image</label><?php endif; ?></div>
                    <div class="blog-field"><label for="newsStatus">Publication status</label><select id="newsStatus" name="status"><?php foreach(["Draft", "Published", "Archived"] as $status): ?><option value="<?= $status; ?>" <?= $values["status"] === $status ? "selected" : ""; ?>><?= $status; ?></option><?php endforeach; ?></select></div>
                    <div class="blog-field"><label for="newsPublishedAt">Publication date</label><input type="datetime-local" id="newsPublishedAt" name="published_at" value="<?= !empty($values["published_at"]) ? ultimateNewsEscape(date("Y-m-d\TH:i", strtotime($values["published_at"]))) : ""; ?>"><small>Leave blank to use the current time when publishing. A future date schedules publication.</small></div>
                    <div class="blog-field"><label class="blog-check"><input type="checkbox" name="is_featured" value="1" <?= (int)$values["is_featured"] === 1 ? "checked" : ""; ?>> Feature this announcement</label><small>Featured news appears prominently in the newsroom.</small></div>
                </div>
                <div class="blog-form-actions"><button class="blog-button" type="submit"><?= $post ? "Save changes" : "Save announcement"; ?></button><a class="blog-button blog-button--quiet" href="news-posts.php">Cancel</a></div>
            </form>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
<script>
(function(){
    const form=document.getElementById("newsArticleForm"),editor=document.getElementById("newsEditor"),output=document.getElementById("newsArticleContent");
    if(!form||!editor||!output)return;
    form.querySelectorAll(".blog-toolbar button").forEach(function(button){
        button.addEventListener("click",function(){
            editor.focus();
            const command=button.dataset.command;
            if(command==="createLink"){
                const url=window.prompt("Enter a link URL");
                if(url)document.execCommand(command,false,url);
            }else{
                document.execCommand(command,false,button.dataset.value||null);
            }
        });
    });
    form.addEventListener("submit",function(){output.value=editor.innerHTML;});
}());
</script>
</body>
</html>
