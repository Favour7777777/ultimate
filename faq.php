<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/blog-functions.php";

if(!mysqli_set_charset($conn, "utf8mb4")){
    error_log("Ultimate FAQ: unable to set database character set: " . mysqli_error($conn));
    http_response_code(500);
    exit("The knowledge base is temporarily unavailable.");
}

$search = trim(is_string($_GET["q"] ?? null) ? $_GET["q"] : "");
$search = function_exists("mb_substr") ? mb_substr($search, 0, 120, "UTF-8") : substr($search, 0, 120);
$categoryFilter = trim(is_string($_GET["category"] ?? null) ? $_GET["category"] : "");
$categoryFilter = function_exists("mb_substr") ? mb_substr($categoryFilter, 0, 100, "UTF-8") : substr($categoryFilter, 0, 100);
if(preg_match("//u", $search) !== 1) $search = "";
if(preg_match("//u", $categoryFilter) !== 1) $categoryFilter = "";

$categoryResult = mysqli_query(
    $conn,
    "SELECT DISTINCT category
     FROM faqs
     WHERE status = 'Published'
       AND (published_at IS NULL OR published_at <= NOW())
     ORDER BY category"
);
if(!$categoryResult){
    error_log("Ultimate FAQ: category query failed: " . mysqli_error($conn));
    http_response_code(500);
    exit("The knowledge base could not be loaded. Please try again later.");
}
$categories = [];
while($row = mysqli_fetch_assoc($categoryResult)){
    $categories[] = $row["category"];
}
mysqli_free_result($categoryResult);

$conditions = [
    "status = 'Published'",
    "(published_at IS NULL OR published_at <= NOW())"
];
$types = "";
$params = [];
if($search !== ""){
    $conditions[] = "(question LIKE ? OR answer LIKE ?)";
    $types .= "ss";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}
if($categoryFilter !== ""){
    $conditions[] = "category = ?";
    $types .= "s";
    $params[] = $categoryFilter;
}
$sql = "SELECT id, question, answer, category FROM faqs WHERE " . implode(" AND ", $conditions)
    . " ORDER BY display_order ASC, created_at ASC, id ASC";
$statement = mysqli_prepare($conn, $sql);
if(!$statement){
    error_log("Ultimate FAQ: FAQ query preparation failed: " . mysqli_error($conn));
    http_response_code(500);
    exit("The knowledge base could not be loaded. Please try again later.");
}
if($params && !mysqli_stmt_bind_param($statement, $types, ...$params)){
    error_log("Ultimate FAQ: FAQ search filters failed: " . mysqli_stmt_error($statement));
    http_response_code(500);
    exit("The knowledge base could not be searched. Please try again later.");
}
if(!mysqli_stmt_execute($statement)){
    error_log("Ultimate FAQ: FAQ query failed: " . mysqli_stmt_error($statement));
    mysqli_stmt_close($statement);
    http_response_code(500);
    exit("The knowledge base could not be loaded. Please try again later.");
}
$faqResult = mysqli_stmt_get_result($statement);
$faqs = [];
while($faq = mysqli_fetch_assoc($faqResult)){
    try{
        $faq["safe_answer"] = ultimateBlogSanitizeHtml((string)$faq["answer"]);
    }catch(Throwable $exception){
        error_log("Ultimate FAQ: answer sanitization failed for FAQ " . (int)$faq["id"] . ": " . $exception->getMessage());
        mysqli_stmt_close($statement);
        http_response_code(500);
        exit("An answer could not be displayed safely. Please contact Ultimate Support.");
    }
    $faqs[] = $faq;
}
mysqli_stmt_close($statement);

$hasFilters = $search !== "" || $categoryFilter !== "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Browse Ultimate's customer help and knowledge centre.">
    <title>Frequently Asked Questions | Ultimate</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="stylesheet" href="faq.css">
</head>
<body class="faq-page">
<?php include __DIR__ . "/includes/navbar.php"; ?>
<main class="faq-public">
    <section class="faq-hero">
        <div class="faq-hero-glow faq-hero-glow--one" aria-hidden="true"></div>
        <div class="faq-hero-glow faq-hero-glow--two" aria-hidden="true"></div>
        <div class="faq-shell faq-hero-content">
            <span class="faq-eyebrow"><i class="fa-solid fa-sparkles"></i> ULTIMATE HELP CENTRE</span>
            <h1>How Can We <span>Help You?</span></h1>
            <p>Find clear answers to common questions about using Ultimate.</p>
            <form class="faq-search-form" method="get" action="faq.php" role="search">
                <?php if($categoryFilter !== ""): ?><input type="hidden" name="category" value="<?= ultimateBlogEscape($categoryFilter); ?>"><?php endif; ?>
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <label class="faq-sr-only" for="faqSearch">Search questions and answers</label>
                <input id="faqSearch" type="search" name="q" value="<?= ultimateBlogEscape($search); ?>" placeholder="Search questions, answers, topics..." autocomplete="off">
                <button type="submit">Search</button>
            </form>
            <span class="faq-hero-note">Answers from Ultimate's knowledge base</span>
        </div>
    </section>

    <section class="faq-shell faq-content">
        <nav class="faq-categories" aria-label="FAQ categories">
            <a class="<?= $categoryFilter === "" ? "is-active" : ""; ?>" href="faq.php<?= $search !== "" ? "?q=" . rawurlencode($search) : ""; ?>">All topics</a>
            <?php foreach($categories as $category): ?>
                <?php
                $query = ["category" => $category];
                if($search !== "") $query["q"] = $search;
                ?>
                <a class="<?= $categoryFilter === $category ? "is-active" : ""; ?>" href="faq.php?<?= ultimateBlogEscape(http_build_query($query)); ?>"><?= ultimateBlogEscape($category); ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="faq-results-heading">
            <div><span class="faq-kicker">THE ANSWERS YOU NEED</span><h2><?= $hasFilters ? "Search results" : "Frequently asked questions"; ?></h2></div>
            <?php if($faqs): ?><span class="faq-results-count"><?= count($faqs); ?> <?= count($faqs) === 1 ? "answer" : "answers"; ?></span><?php endif; ?>
        </div>

        <?php if($faqs): ?>
            <div class="faq-accordion">
                <?php foreach($faqs as $index => $faq): ?>
                    <details class="faq-item">
                        <summary><span class="faq-item-number"><?= str_pad((string)($index + 1), 2, "0", STR_PAD_LEFT); ?></span><span class="faq-question"><?= ultimateBlogEscape($faq["question"]); ?></span><span class="faq-toggle" aria-hidden="true"><i class="fa-solid fa-plus"></i></span></summary>
                        <div class="faq-answer"><div class="faq-answer-content"><?= $faq["safe_answer"]; ?></div></div>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="faq-empty">
                <span class="faq-empty-icon"><i class="fa-solid fa-magnifying-glass"></i></span>
                <h3><?= $hasFilters ? "No matching answers found" : "Our knowledge base is growing"; ?></h3>
                <p><?= $hasFilters ? "Try another search or choose a different topic. If you still need help, our support team is ready." : "There are no published answers yet. Visit support and our team will be happy to help."; ?></p>
                <?php if($hasFilters): ?><a class="faq-quiet-link" href="faq.php">Clear search and filters</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="faq-support-cta">
        <div class="faq-shell faq-support-card">
            <div class="faq-support-icon"><i class="fa-regular fa-message"></i></div>
            <div><span class="faq-kicker">WE'RE HERE FOR YOU</span><h2>Still need a hand?</h2><p>Connect with Ultimate through our existing support and contact channels.</p></div>
            <div class="faq-support-actions"><a class="faq-cta-primary" href="support.php">Visit Support <i class="fa-solid fa-arrow-right"></i></a><a class="faq-cta-secondary" href="contact.php">Contact Us</a></div>
        </div>
    </section>
</main>
<?php include __DIR__ . "/includes/footer.php"; ?>
</body>
</html>
