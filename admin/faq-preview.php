<?php
require_once __DIR__ . "/support-bootstrap.php";

$faqId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
if($faqId === false || $faqId === null){
    http_response_code(400);
    exit("A valid FAQ is required.");
}
$statement = mysqli_prepare($conn, "SELECT question, answer, category, status FROM faqs WHERE id = ?");
if(!$statement) ultimateSupportFail("FAQ preview preparation failed", mysqli_error($conn));
mysqli_stmt_bind_param($statement, "i", $faqId);
if(!mysqli_stmt_execute($statement)){
    $error = mysqli_stmt_error($statement);
    mysqli_stmt_close($statement);
    ultimateSupportFail("FAQ preview load failed", $error);
}
$faq = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) ?: null;
mysqli_stmt_close($statement);
if(!$faq){
    http_response_code(404);
    exit("FAQ not found.");
}
try{
    $safeAnswer = ultimateBlogSanitizeHtml((string)$faq["answer"]);
}catch(Throwable $exception){
    error_log("Ultimate FAQ preview: answer sanitization failed: " . $exception->getMessage());
    http_response_code(500);
    exit("This FAQ answer could not be safely previewed.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FAQ Preview | Ultimate Admin</title>
    <link rel="stylesheet" href="../styles.css"><link rel="stylesheet" href="../faq.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
</head>
<body class="faq-page faq-preview-page">
    <div class="faq-preview-banner"><span><i class="fa-regular fa-eye"></i> Admin preview · <?= ultimateSupportEscape($faq["status"]); ?></span><a href="faq-edit.php?id=<?= (int)$faqId; ?>">Back to editing</a></div>
    <main class="faq-shell faq-preview-shell">
        <p class="faq-category-label"><?= ultimateSupportEscape($faq["category"]); ?></p>
        <h1><?= ultimateSupportEscape($faq["question"]); ?></h1>
        <article class="faq-answer-content"><?= $safeAnswer; ?></article>
    </main>
</body>
</html>
