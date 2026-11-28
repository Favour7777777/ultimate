<?php
$currentPage = "news-settings";
$pageTitle = "Newsroom Settings";
$pageDescription = "Edit the public Newsroom hero.";
require_once __DIR__ . "/news-bootstrap.php";

$defaults = [
    "hero_title" => "What's Happening at Ultimate",
    "hero_description" => "The official source for Ultimate announcements, business developments, partnerships, launches and important company updates.",
    "hero_image" => ""
];
$settings = array_merge($defaults, ultimateNewsSettings($conn));
$errors = [];
$flash = $_SESSION["news_settings_flash"] ?? "";
unset($_SESSION["news_settings_flash"]);

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $token = $_POST["csrf_token"] ?? "";
    if(!is_string($token) || !ultimateNewsCheckCsrf($token, $newsCsrfToken)){
        $errors[] = "Your session could not be verified. Refresh the page and try again.";
    }else{
        $title = $_POST["hero_title"] ?? "";
        $description = $_POST["hero_description"] ?? "";
        $title = is_string($title) ? trim($title) : "";
        $description = is_string($description) ? trim($description) : "";
        if($title === "" || ultimateNewsLength($title) > 255 || preg_match("//u", $title) !== 1){
            $errors[] = "Enter a valid hero heading of up to 255 characters.";
        }
        if($description === "" || ultimateNewsLength($description) > 2000 || preg_match("//u", $description) !== 1){
            $errors[] = "Enter a valid hero introduction of up to 2,000 characters.";
        }
        if(!empty($_POST["remove_hero_image"]) && isset($_FILES["hero_image"]) && ($_FILES["hero_image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE){
            $errors[] = "Choose either a new hero image or remove the current image, not both.";
        }
        $settings["hero_title"] = $title;
        $settings["hero_description"] = $description;
        $newImage = "";
        $transactionStarted = false;
        if(!$errors){
            try{
                if(isset($_FILES["hero_image"]) && ($_FILES["hero_image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE){
                    $newImage = ultimateNewsUpload($_FILES["hero_image"]);
                }
                $heroImage = !empty($_POST["remove_hero_image"]) ? "" : ($newImage !== "" ? $newImage : $settings["hero_image"]);
                if(!mysqli_begin_transaction($conn)){
                    throw new RuntimeException(mysqli_error($conn));
                }
                $transactionStarted = true;
                $statement = mysqli_prepare($conn, "INSERT INTO news_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                if(!$statement){
                    throw new RuntimeException(mysqli_error($conn));
                }
                foreach(["hero_title" => $title, "hero_description" => $description, "hero_image" => $heroImage] as $key => $value){
                    mysqli_stmt_bind_param($statement, "ss", $key, $value);
                    if(!mysqli_stmt_execute($statement)){
                        throw new RuntimeException(mysqli_stmt_error($statement));
                    }
                }
                mysqli_stmt_close($statement);
                if(!mysqli_commit($conn)){
                    throw new RuntimeException(mysqli_error($conn));
                }
                $transactionStarted = false;
                if($newImage !== "" || !empty($_POST["remove_hero_image"])){
                    ultimateNewsDeleteMedia($settings["hero_image"] ?: null);
                }
                $_SESSION["news_settings_flash"] = "Newsroom settings saved.";
                header("Location: news-settings.php");
                exit();
            }catch(Throwable $exception){
                if($transactionStarted){
                    mysqli_rollback($conn);
                }
                if($newImage !== ""){
                    ultimateNewsDeleteMedia($newImage);
                }
                ultimateNewsAdminError("Newsroom settings save failed: " . $exception->getMessage());
                $errors[] = "Newsroom settings could not be saved. Please try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Newsroom Settings | Ultimate Admin</title>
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
        <div class="blog-admin-head"><div><span class="blog-kicker">NEWSROOM IDENTITY</span><h2>Newsroom settings</h2><p>Manage the public newsroom headline, introduction and hero image.</p></div><a class="blog-button blog-button--quiet" href="../news.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View News</a></div>
        <?php if($flash): ?><div class="blog-notice"><?= ultimateNewsEscape($flash); ?></div><?php endif; ?>
        <?php foreach($errors as $error): ?><div class="blog-notice blog-notice--error"><?= ultimateNewsEscape($error); ?></div><?php endforeach; ?>
        <section class="blog-panel">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= ultimateNewsEscape($newsCsrfToken); ?>">
                <div class="blog-form-grid">
                    <div class="blog-field blog-field--wide"><label for="heroTitle">Newsroom heading</label><input id="heroTitle" name="hero_title" maxlength="255" required value="<?= ultimateNewsEscape($settings["hero_title"]); ?>"></div>
                    <div class="blog-field blog-field--wide"><label for="heroDescription">Introduction</label><textarea id="heroDescription" name="hero_description" maxlength="2000" rows="4" required><?= ultimateNewsEscape($settings["hero_description"]); ?></textarea></div>
                    <div class="blog-field blog-field--wide"><label for="heroImage">Hero background image</label><input type="file" id="heroImage" name="hero_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><small>JPG, PNG or WEBP, up to 8 MB. The violet newsroom treatment remains when no image is selected.</small><?php if($settings["hero_image"] !== ""): ?><img class="blog-settings-preview" src="../<?= ultimateNewsEscape($settings["hero_image"]); ?>" alt="Current Newsroom hero"><label class="blog-check"><input type="checkbox" name="remove_hero_image" value="1"> Remove current hero image</label><?php endif; ?></div>
                </div>
                <div class="blog-form-actions"><button class="blog-button" type="submit">Save newsroom settings</button></div>
            </form>
        </section>
    </section>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</main>
</body>
</html>
