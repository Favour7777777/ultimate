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

$sectionId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
if($sectionId === false){
    http_response_code(404);
    exit("Policy section not found.");
}
$statement = mysqli_prepare(
    $conn,
    "SELECT section_title, section_content, status, updated_at
     FROM privacy_policy_sections WHERE id = ?"
);
if(!$statement){
    ultimatePrivacyFail("section preview preparation failed", mysqli_error($conn));
}
mysqli_stmt_bind_param($statement, "i", $sectionId);
if(!mysqli_stmt_execute($statement)){
    $error = mysqli_stmt_error($statement);
    mysqli_stmt_close($statement);
    ultimatePrivacyFail("section preview query failed", $error);
}
$section = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
mysqli_stmt_close($statement);
if(!$section){
    http_response_code(404);
    exit("Policy section not found.");
}
try{
    $section["section_content"] = ultimatePrivacySanitizeHtml((string)$section["section_content"]);
}catch(Throwable $exception){
    ultimatePrivacyFail("preview sanitization failed", $exception->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Preview: <?= ultimatePrivacyEscape($section["section_title"]); ?> | Ultimate</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="../styles.css">
    <link rel="stylesheet" href="../privacy.css">
</head>
<body>
    <main class="privacy-page">
        <header class="privacy-hero">
            <span class="privacy-eyebrow"><i class="fa-regular fa-eye"></i> PRIVATE ADMIN PREVIEW · <?= ultimatePrivacyEscape($section["status"]); ?></span>
            <h1>Privacy <span>Policy</span></h1>
            <p>This preview is available only to signed-in administrators. Draft sections are not visible on the public page.</p>
        </header>
        <article class="privacy-section">
            <h2><?= ultimatePrivacyEscape($section["section_title"]); ?></h2>
            <div class="privacy-section__content"><?= $section["section_content"]; ?></div>
        </article>
        <a class="privacy-button" style="margin-top:20px" href="privacy-policy.php?id=<?= (int)$sectionId; ?>"><i class="fa-solid fa-arrow-left"></i> Back to editor</a>
    </main>
</body>
</html>
