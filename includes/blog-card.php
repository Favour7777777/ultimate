<?php
$cardTitle = ultimateBlogEscape($blogCard["title"] ?? "");
$cardExcerpt = ultimateBlogEscape($blogCard["excerpt"] ?? "");
$cardSlug = rawurlencode((string)($blogCard["slug"] ?? ""));
$cardImage = trim((string)($blogCard["cover_image"] ?? ""));
$cardCategory = ultimateBlogEscape($blogCard["category_name"] ?? "");
$cardCategorySlug = rawurlencode((string)($blogCard["category_slug"] ?? ""));
$cardDate = !empty($blogCard["published_at"])
    ? date("M j, Y", strtotime($blogCard["published_at"]))
    : "";
$cardReadingMinutes = ultimateBlogReadingMinutes((string)($blogCard["content"] ?? ""));
?>
<article class="journal-card journal-reveal">
    <a class="journal-card-image<?= $cardImage === "" ? " journal-card-image--empty" : ""; ?>" href="blog-details.php?slug=<?= $cardSlug; ?>" aria-label="Read <?= $cardTitle; ?>">
        <?php if($cardImage !== ""): ?><img src="<?= ultimateBlogEscape($cardImage); ?>" alt="" loading="lazy"><?php else: ?><span class="journal-image-mark"><i class="fa-solid fa-feather-pointed"></i></span><?php endif; ?>
        <?php if(!empty($blogCard["is_featured"])): ?><span class="journal-card-featured">EDITOR'S PICK</span><?php endif; ?>
    </a>
    <div class="journal-card-copy">
        <div class="journal-card-meta">
            <?php if($cardCategory !== ""): ?><a href="blog-category.php?slug=<?= $cardCategorySlug; ?>"><?= $cardCategory; ?></a><?php endif; ?>
            <?php if($cardDate !== ""): ?><span><?= ultimateBlogEscape($cardDate); ?></span><?php endif; ?>
        </div>
        <h3><a href="blog-details.php?slug=<?= $cardSlug; ?>"><?= $cardTitle; ?></a></h3>
        <?php if($cardExcerpt !== ""): ?><p><?= $cardExcerpt; ?></p><?php endif; ?>
        <div class="journal-card-bottom"><span><?= $cardReadingMinutes; ?> min read</span><a href="blog-details.php?slug=<?= $cardSlug; ?>">Read story <i class="fa-solid fa-arrow-right"></i></a></div>
    </div>
</article>
