<?php
if(session_status() === PHP_SESSION_NONE){
    session_start();
}
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/privacy-policy-functions.php";

if(!mysqli_set_charset($conn, "utf8mb4")){
    ultimatePrivacyFail("database character set setup failed", mysqli_error($conn));
}

$statement = mysqli_prepare(
    $conn,
    "SELECT id, section_title, section_content, display_order, updated_at
     FROM privacy_policy_sections
     WHERE status = ?
     ORDER BY display_order ASC, id ASC"
);
if(!$statement){
    ultimatePrivacyFail("public policy query preparation failed", mysqli_error($conn));
}
$publishedStatus = "Published";
if(!mysqli_stmt_bind_param($statement, "s", $publishedStatus) || !mysqli_stmt_execute($statement)){
    $error = mysqli_stmt_error($statement);
    mysqli_stmt_close($statement);
    ultimatePrivacyFail("public policy query failed", $error);
}
$result = mysqli_stmt_get_result($statement);
$sections = [];
$lastUpdated = null;
while($section = mysqli_fetch_assoc($result)){
    try{
        $section["section_content"] = ultimatePrivacySanitizeHtml((string)$section["section_content"]);
    }catch(Throwable $exception){
        mysqli_stmt_close($statement);
        ultimatePrivacyFail("published section sanitization failed", $exception->getMessage());
    }
    $sections[] = $section;
    if($section["updated_at"] && (!$lastUpdated || $section["updated_at"] > $lastUpdated)){
        $lastUpdated = $section["updated_at"];
    }
}
mysqli_stmt_close($statement);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Learn how Ultimate handles personal information and privacy.">
    <title>Privacy Policy | Ultimate</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="privacy.css">
</head>
<body>
    <?php include __DIR__ . "/includes/navbar.php"; ?>
    <main class="privacy-page">
        <header class="privacy-hero">
            <span class="privacy-eyebrow"><i class="fa-solid fa-shield-halved"></i> TRUST IS OUR FOUNDATION</span>
            <h1>Privacy <span>Policy</span></h1>
            <p>Your privacy matters. Here you can learn how Ultimate collects, uses and protects information when you use our platform.</p>
            <?php if($lastUpdated): ?>
                <div class="privacy-updated"><i class="fa-regular fa-calendar"></i> Last updated <?= ultimatePrivacyEscape(date("F j, Y", strtotime($lastUpdated))); ?></div>
            <?php endif; ?>
        </header>

        <?php if($sections): ?>
            <div class="privacy-layout">
                <nav class="privacy-toc" aria-label="Privacy policy contents">
                    <span class="privacy-toc__label">ON THIS PAGE</span>
                    <ol>
                        <?php foreach($sections as $section): ?>
                            <li><a href="#policy-section-<?= (int)$section["id"]; ?>"><?= ultimatePrivacyEscape($section["section_title"]); ?></a></li>
                        <?php endforeach; ?>
                    </ol>
                </nav>
                <div class="privacy-sections">
                    <?php foreach($sections as $section): ?>
                        <article class="privacy-section" id="policy-section-<?= (int)$section["id"]; ?>">
                            <h2><?= ultimatePrivacyEscape($section["section_title"]); ?></h2>
                            <div class="privacy-section__content"><?= $section["section_content"]; ?></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else: ?>
            <section class="privacy-empty">
                <span class="privacy-empty__icon"><i class="fa-regular fa-file-lines"></i></span>
                <h2>Our policy is being prepared</h2>
                <p>There are no published privacy policy sections at this time. Please contact our support team if you have a privacy-related question.</p>
                <a class="privacy-button" href="support.php">Contact support <i class="fa-solid fa-arrow-right"></i></a>
            </section>
        <?php endif; ?>
    </main>
    <?php include __DIR__ . "/includes/footer.php"; ?>
</body>
</html>
