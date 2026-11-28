<?php
$currentPage = "blog-settings";
$pageTitle = "Blog Settings";
$pageDescription = "Edit the public Blog homepage content and hero media.";
require_once __DIR__ . "/blog-bootstrap.php";

$settingKeys = [
    "hero_title" => ["Hero heading", 255],
    "hero_description" => ["Hero description", 2000],
    "intro_title" => ["Introductory heading", 255],
    "intro_text" => ["Introductory text", 3000],
    "featured_heading" => ["Featured story section heading", 255],
    "featured_description" => ["Featured story section description", 1000],
    "categories_heading" => ["Categories section heading", 255],
    "categories_description" => ["Categories section description", 1000],
    "latest_heading" => ["Latest stories section heading", 255],
    "latest_description" => ["Latest stories section description", 1000],
    "picks_heading" => ["Editor's picks section heading", 255],
    "picks_description" => ["Editor's picks section description", 1000]
];
$settings = ultimateBlogSettings($conn);
$errors = [];
$flash = $_SESSION["blog_settings_flash"] ?? "";
unset($_SESSION["blog_settings_flash"]);

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $token = $_POST["csrf_token"] ?? "";
    if(!is_string($token) || !ultimateBlogCheckCsrf($token, $blogCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }else{
        $newSettings = [];
        foreach($settingKeys as $key => [$label, $maximum]){
            $value = $_POST[$key] ?? "";
            $value = is_string($value) ? trim($value) : "";
            $newSettings[$key] = $value;
            if(ultimateBlogLength($value) > $maximum || preg_match("//u", $value) !== 1){
                $errors[] = $label . " must be valid text up to " . number_format($maximum) . " characters.";
            }
        }

        if(
            !empty($_POST["remove_hero_media"])
            && isset($_FILES["hero_media"])
            && ($_FILES["hero_media"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
        ){
            $errors[] = "Choose either new hero media or remove the current media, not both.";
        }

        $newMedia = "";
        $mediaType = $settings["hero_media_type"] ?? "";
        if(!$errors){
            $transactionStarted = false;
            try{
                if(isset($_FILES["hero_media"]) && ($_FILES["hero_media"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE){
                    $newMedia = ultimateBlogUpload($_FILES["hero_media"], "hero");
                    $extension = strtolower(pathinfo($newMedia, PATHINFO_EXTENSION));
                    $mediaType = in_array($extension, ["mp4", "webm"], true) ? "video" : "image";
                }elseif(!empty($_POST["remove_hero_media"])){
                    $mediaType = "";
                }

                $heroMedia = !empty($_POST["remove_hero_media"])
                    ? ""
                    : ($newMedia !== "" ? $newMedia : ($settings["hero_media"] ?? ""));

                if(!mysqli_begin_transaction($conn)){
                    throw new RuntimeException(mysqli_error($conn));
                }
                $transactionStarted = true;
                $statement = mysqli_prepare(
                    $conn,
                    "INSERT INTO blog_settings (setting_key, setting_value)
                     VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
                );
                if(!$statement){
                    throw new RuntimeException(mysqli_error($conn));
                }
                foreach($newSettings as $key => $value){
                    mysqli_stmt_bind_param($statement, "ss", $key, $value);
                    if(!mysqli_stmt_execute($statement)){
                        throw new RuntimeException(mysqli_stmt_error($statement));
                    }
                }
                $key = "hero_media";
                mysqli_stmt_bind_param($statement, "ss", $key, $heroMedia);
                if(!mysqli_stmt_execute($statement)){
                    throw new RuntimeException(mysqli_stmt_error($statement));
                }
                $key = "hero_media_type";
                mysqli_stmt_bind_param($statement, "ss", $key, $mediaType);
                if(!mysqli_stmt_execute($statement)){
                    throw new RuntimeException(mysqli_stmt_error($statement));
                }
                mysqli_stmt_close($statement);
                if(!mysqli_commit($conn)){
                    throw new RuntimeException(mysqli_error($conn));
                }
                $transactionStarted = false;
                if($newMedia !== "" || !empty($_POST["remove_hero_media"])){
                    ultimateBlogDeleteMedia($settings["hero_media"] ?? null);
                }
                $_SESSION["blog_settings_flash"] = "Blog homepage settings saved.";
                header("Location: blog-settings.php");
                exit();
            }catch(Throwable $exception){
                if($transactionStarted){
                    mysqli_rollback($conn);
                }
                if($newMedia !== ""){
                    ultimateBlogDeleteMedia($newMedia);
                }
                ultimateBlogAdminError("settings save failed: " . $exception->getMessage());
                $errors[] = "Settings could not be saved. Please try again.";
            }
        }
        $settings = array_merge($settings, $newSettings);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blog Settings | Ultimate Admin</title>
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
        <div class="blog-admin-head"><div><span class="blog-kicker">PUBLICATION IDENTITY</span><h2>Blog homepage settings</h2><p>Homepage copy and hero media are stored in the blog settings table.</p></div><a class="blog-button blog-button--quiet" href="../blog.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View Blog</a></div>
        <?php if($flash): ?><div class="blog-notice"><?= ultimateBlogEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="blog-notice blog-notice--error"><?= ultimateBlogEscape($error); ?></div><?php endforeach; ?>
        <section class="blog-panel">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= ultimateBlogEscape($blogCsrfToken); ?>">
                <div class="blog-form-grid">
                    <?php foreach($settingKeys as $key => [$label, $maximum]): ?>
                        <div class="blog-field <?= in_array($key, ["hero_description", "intro_text", "featured_description", "categories_description", "latest_description", "picks_description"], true) ? "blog-field--wide" : ""; ?>">
                            <label for="<?= ultimateBlogEscape($key); ?>"><?= ultimateBlogEscape($label); ?></label>
                            <?php if(in_array($key, ["hero_description", "intro_text", "featured_description", "categories_description", "latest_description", "picks_description"], true)): ?>
                                <textarea id="<?= ultimateBlogEscape($key); ?>" name="<?= ultimateBlogEscape($key); ?>" maxlength="<?= (int)$maximum; ?>" rows="<?= $key === "intro_text" ? 4 : 2; ?>"><?= ultimateBlogEscape($settings[$key] ?? ""); ?></textarea>
                            <?php else: ?>
                                <input id="<?= ultimateBlogEscape($key); ?>" name="<?= ultimateBlogEscape($key); ?>" maxlength="<?= (int)$maximum; ?>" value="<?= ultimateBlogEscape($settings[$key] ?? ""); ?>">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="blog-field blog-field--wide">
                        <label for="heroMedia">Hero background image or video</label>
                        <input type="file" id="heroMedia" name="hero_media" accept=".jpg,.jpeg,.png,.webp,.mp4,.webm,image/jpeg,image/png,image/webp,video/mp4,video/webm">
                        <small>JPG, PNG, WEBP, MP4 or WEBM; maximum 50 MB. New uploads replace the existing hero media.</small>
                        <?php if(!empty($settings["hero_media"])): ?>
                            <?php if(($settings["hero_media_type"] ?? "") === "video"): ?><video class="blog-settings-preview" controls preload="metadata" src="../<?= ultimateBlogEscape($settings["hero_media"]); ?>"></video><?php else: ?><img class="blog-settings-preview" src="../<?= ultimateBlogEscape($settings["hero_media"]); ?>" alt="Current Blog hero media"><?php endif; ?>
                            <label class="blog-check"><input type="checkbox" name="remove_hero_media" value="1"> Remove current hero media</label>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="blog-form-actions"><button class="blog-button" type="submit">Save homepage settings</button></div>
            </form>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
