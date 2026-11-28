<?php
session_start();
require_once "config.php";

$service = null;
$serviceImages = [];
$serviceId = filter_var(
    $_GET["id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if($serviceId === false || $serviceId === null){
    http_response_code(404);
}else{
    $serviceQuery = "
        SELECT
            services.id,
            services.service_name,
            services.description,
            services.price,
            services.discount_price,
            services.duration,
            services.service_type,
            services.image,
            services.demo_video,
            services.tier,
            services.is_priority_listing,
            categories.title AS category_name,
            service_subcategories.name AS subcategory_name,
            vendors.store_name AS vendor_name,
            vendors.is_verified
        FROM services
        INNER JOIN categories
            ON categories.id = services.category_id
        LEFT JOIN service_subcategories
            ON service_subcategories.id = services.subcategory_id
            AND service_subcategories.category_id = services.category_id
        LEFT JOIN vendors
            ON vendors.id = services.vendor_id
        WHERE services.id = ?
            AND services.status = 'Active'
            AND (
                services.approval_status = 'Approved'
                OR (services.approval_status = 'Pending' AND services.vendor_id IS NULL)
            )
            AND services.availability_status = 'Available'
        LIMIT 1
    ";
    $serviceStmt = mysqli_prepare($conn, $serviceQuery);

    if(!$serviceStmt){
        http_response_code(500);
        die("Unable to prepare the service details query.");
    }

    mysqli_stmt_bind_param($serviceStmt, "i", $serviceId);

    if(!mysqli_stmt_execute($serviceStmt)){
        mysqli_stmt_close($serviceStmt);
        http_response_code(500);
        die("Unable to load service details.");
    }

    $serviceResult = mysqli_stmt_get_result($serviceStmt);

    if(!$serviceResult){
        mysqli_stmt_close($serviceStmt);
        http_response_code(500);
        die("Unable to read service details.");
    }

    $service = mysqli_fetch_assoc($serviceResult);
    mysqli_stmt_close($serviceStmt);

    if(!$service){
        http_response_code(404);
    }else{
        $imagesQuery = "
            SELECT image_path
            FROM service_images
            WHERE service_id = ?
            ORDER BY sort_order ASC, id ASC
        ";
        $imagesStmt = mysqli_prepare($conn, $imagesQuery);

        if(!$imagesStmt){
            http_response_code(500);
            die("Unable to prepare the service image query.");
        }

        mysqli_stmt_bind_param($imagesStmt, "i", $serviceId);

        if(!mysqli_stmt_execute($imagesStmt)){
            mysqli_stmt_close($imagesStmt);
            http_response_code(500);
            die("Unable to load service images.");
        }

        $imagesResult = mysqli_stmt_get_result($imagesStmt);

        if(!$imagesResult){
            mysqli_stmt_close($imagesStmt);
            http_response_code(500);
            die("Unable to read service images.");
        }

        $serviceImages = mysqli_fetch_all($imagesResult, MYSQLI_ASSOC);
        mysqli_stmt_close($imagesStmt);
    }
}

$pageTitle = $service
    ? $service["service_name"] . " | Ultimate"
    : "Service unavailable | Ultimate";
$mainImage = $service ? trim((string) $service["image"]) : "";
$initialImage = $mainImage !== ""
    ? $mainImage
    : (!empty($serviceImages) ? trim((string) $serviceImages[0]["image_path"]) : "");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8"); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="styles.css">
    <style>
        .service-details-page{width:min(1240px,100%);margin:0 auto;padding:125px 32px 90px;color:#f7f3fa}
        .service-details-breadcrumb{display:flex;flex-wrap:wrap;gap:9px;align-items:center;margin-bottom:22px;color:#a99daf;font-size:13px}
        .service-details-breadcrumb a{color:#c9a4ec;text-decoration:none}
        .service-details-breadcrumb a:hover{color:#fff}
        .service-details-layout{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr);gap:clamp(24px,5vw,56px);align-items:start}
        .service-details-gallery,.service-details-information{border:1px solid rgba(205,165,240,.13);border-radius:24px;background:linear-gradient(145deg,rgba(30,23,37,.97),rgba(15,13,18,.98));box-shadow:0 22px 60px rgba(0,0,0,.32),0 0 45px rgba(135,61,190,.08)}
        .service-details-gallery{padding:20px}
        .service-details-image{display:flex;align-items:center;justify-content:center;min-height:clamp(300px,45vw,560px);overflow:hidden;border-radius:17px;background:radial-gradient(ellipse at center,rgba(131,78,158,.17),rgba(10,9,12,.8) 70%)}
        .service-details-image img{display:block;width:100%;max-height:560px;aspect-ratio:1/1;object-fit:contain}
        .service-details-image video{display:block;width:100%;max-height:560px;border-radius:14px;background:#000}
        .service-details-image [hidden]{display:none}
        .service-details-image-empty{display:grid;min-height:340px;width:100%;place-items:center;color:#8d7b97;font-size:48px}
        .service-details-thumbnails{display:flex;gap:12px;overflow-x:auto;padding:16px 2px 3px}
        .service-details-thumbnail{flex:0 0 76px;width:76px;height:76px;padding:4px;overflow:hidden;border:1px solid rgba(255,255,255,.12);border-radius:12px;background:#17131b;cursor:pointer;transition:border-color .2s,box-shadow .2s}
        .service-details-thumbnail:hover,.service-details-thumbnail.is-active{border-color:#bc78ef;box-shadow:0 0 0 2px rgba(176,104,224,.2)}
        .service-details-thumbnail img{width:100%;height:100%;object-fit:cover;border-radius:8px}
        .service-details-thumbnail-video{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;color:#e4c4fa;font-size:11px;font-weight:600}
        .service-details-thumbnail-video i{font-size:20px}
        .service-details-information{padding:clamp(24px,4vw,42px)}
        .service-details-labels{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px}
        .service-details-label{padding:7px 11px;border:1px solid rgba(201,160,226,.22);border-radius:30px;background:rgba(153,91,191,.1);color:#d8b7ed;font-size:11px;font-weight:600}
        .service-details-information h1{margin:0 0 18px;color:#fff;font-size:clamp(27px,3.2vw,42px);line-height:1.2}
        .service-details-price{display:flex;flex-wrap:wrap;align-items:baseline;gap:13px;margin-bottom:25px}
        .service-details-price strong{color:#d09aff;font-size:clamp(28px,3.3vw,38px)}
        .service-details-price del{color:#857b8c;font-size:17px}
        .service-details-information p{color:#c6bdca;font-size:15px;line-height:1.85;white-space:pre-line}
        .service-details-information dl{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:26px 0 0}
        .service-details-information dl div{padding:15px;border:1px solid rgba(255,255,255,.07);border-radius:14px;background:rgba(255,255,255,.025)}
        .service-details-information dt{margin-bottom:6px;color:#95899b;font-size:11px;letter-spacing:.6px;text-transform:uppercase}
        .service-details-information dd{margin:0;color:#f2eaf7;font-size:14px}
        .service-details-back{display:inline-flex;gap:9px;align-items:center;margin-top:24px;padding:12px 20px;border-radius:30px;background:linear-gradient(135deg,#7b35ad,#a45bd4);color:#fff;font-weight:600;text-decoration:none}
        .service-unavailable{max-width:680px;margin:70px auto;padding:54px 28px;border:1px solid rgba(205,165,240,.15);border-radius:24px;background:linear-gradient(145deg,#201829,#100e13);text-align:center}
        .service-unavailable h1{margin:0 0 10px;color:#fff}
        .service-unavailable p{margin:0 auto 24px;color:#b8adbf;line-height:1.7}
        @media(max-width:850px){.service-details-page{padding:110px 22px 70px}.service-details-layout{grid-template-columns:1fr;gap:22px}.service-details-image{min-height:min(72vw,520px)}}
        @media(max-width:520px){.service-details-page{padding:100px 14px 50px}.service-details-gallery{padding:12px;border-radius:18px}.service-details-information{padding:23px 18px;border-radius:18px}.service-details-image{min-height:78vw}.service-details-thumbnail{flex-basis:64px;width:64px;height:64px}.service-details-information dl{gap:9px}.service-details-information dl div{padding:12px}}
    </style>
</head>
<body>
<?php include "includes/navbar.php"; ?>
<main class="service-details-page">
    <?php if(!$service): ?>
        <section class="service-unavailable">
            <h1>Service unavailable</h1>
            <p>This service may have been removed or is no longer publicly available.</p>
            <a class="service-details-back" href="Services-webpage/index.php">Browse services</a>
        </section>
    <?php else: ?>
        <nav class="service-details-breadcrumb" aria-label="Breadcrumb">
            <a href="index.php">Home</a>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            <a href="Services-webpage/index.php">Services</a>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            <span><?= htmlspecialchars($service["category_name"], ENT_QUOTES, "UTF-8"); ?></span>
        </nav>
        <section class="service-details-layout" aria-labelledby="service-title">
            <div class="service-details-gallery">
                <div class="service-details-image">
                    <?php if($initialImage !== ""): ?>
                        <img
                            id="service-main-image"
                            src="admin/<?= htmlspecialchars($initialImage, ENT_QUOTES, "UTF-8"); ?>"
                            alt="<?= htmlspecialchars($service["service_name"], ENT_QUOTES, "UTF-8"); ?>"
                        >
                    <?php else: ?>
                        <div class="service-details-image-empty" aria-label="No service image">
                            <i class="fa-regular fa-image" aria-hidden="true"></i>
                        </div>
                    <?php endif; ?>
                    <?php if(!empty($service["demo_video"])): ?>
                        <video id="service-main-video" controls preload="metadata" hidden>
                            <source src="admin/<?= htmlspecialchars($service["demo_video"], ENT_QUOTES, "UTF-8"); ?>">
                            Your browser does not support video playback.
                        </video>
                    <?php endif; ?>
                </div>
                <?php if($mainImage !== "" || !empty($serviceImages) || !empty($service["demo_video"])): ?>
                    <div class="service-details-thumbnails" aria-label="Service image and video gallery">
                        <?php if($mainImage !== ""): ?>
                            <button
                                class="service-details-thumbnail<?= $initialImage === $mainImage ? " is-active" : ""; ?>"
                                type="button"
                                data-image="admin/<?= htmlspecialchars($mainImage, ENT_QUOTES, "UTF-8"); ?>"
                                data-alt="<?= htmlspecialchars($service["service_name"], ENT_QUOTES, "UTF-8"); ?>"
                                aria-label="Show main service image"
                                aria-pressed="<?= $initialImage === $mainImage ? "true" : "false"; ?>"
                            >
                                <img src="admin/<?= htmlspecialchars($mainImage, ENT_QUOTES, "UTF-8"); ?>" alt="">
                            </button>
                        <?php endif; ?>
                        <?php foreach($serviceImages as $index => $serviceImage): ?>
                            <?php $galleryImage = trim((string) $serviceImage["image_path"]); ?>
                            <button
                                class="service-details-thumbnail<?= $initialImage === $galleryImage ? " is-active" : ""; ?>"
                                type="button"
                                data-image="admin/<?= htmlspecialchars($galleryImage, ENT_QUOTES, "UTF-8"); ?>"
                                data-alt="<?= htmlspecialchars($service["service_name"] . " image " . ($index + ($mainImage !== "" ? 2 : 1)), ENT_QUOTES, "UTF-8"); ?>"
                                aria-label="Show service image <?= $index + ($mainImage !== "" ? 2 : 1); ?>"
                                aria-pressed="<?= $initialImage === $galleryImage ? "true" : "false"; ?>"
                            >
                                <img src="admin/<?= htmlspecialchars($galleryImage, ENT_QUOTES, "UTF-8"); ?>" alt="" loading="lazy">
                            </button>
                        <?php endforeach; ?>
                        <?php if(!empty($service["demo_video"])): ?>
                            <button
                                class="service-details-thumbnail service-details-thumbnail-video"
                                type="button"
                                data-video="true"
                                aria-label="Watch service demo"
                                aria-pressed="false"
                            >
                                <i class="fa-solid fa-circle-play" aria-hidden="true"></i>
                                <span>Watch demo</span>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="service-details-information">
                <div class="service-details-labels">
                    <span class="service-details-label">Service</span>
                    <span class="service-details-label"><?= htmlspecialchars($service["category_name"], ENT_QUOTES, "UTF-8"); ?></span>
                    <?php if((int) $service["is_priority_listing"] === 1): ?>
                        <span class="gem-priority-badge"><i class="fa-solid fa-gem"></i> Priority Listing</span>
                    <?php endif; ?>
                    <?php if(!empty($service["subcategory_name"])): ?>
                        <span class="service-details-label"><?= htmlspecialchars($service["subcategory_name"], ENT_QUOTES, "UTF-8"); ?></span>
                    <?php endif; ?>
                    <?php if(!empty($service["tier"])): ?>
                        <span class="service-details-label"><?= htmlspecialchars($service["tier"], ENT_QUOTES, "UTF-8"); ?></span>
                    <?php endif; ?>
                    <?php if((int)($service["is_verified"] ?? 0) === 1): ?>
                        <span class="service-details-label">Verified Seller</span>
                    <?php endif; ?>
                    <?php if((float)$service["discount_price"] > 0): ?>
                        <span class="service-details-label">Discount</span>
                    <?php endif; ?>
                </div>
                <h1 id="service-title"><?= htmlspecialchars($service["service_name"], ENT_QUOTES, "UTF-8"); ?></h1>
                <div class="service-details-price">
                    <?php if((float)$service["discount_price"] > 0): ?>
                        <strong>$<?= number_format((float)$service["discount_price"], 2); ?></strong>
                        <del>$<?= number_format((float)$service["price"], 2); ?></del>
                    <?php else: ?>
                        <strong>$<?= number_format((float)$service["price"], 2); ?></strong>
                    <?php endif; ?>
                </div>
                <p><?= htmlspecialchars($service["description"], ENT_QUOTES, "UTF-8"); ?></p>
                <dl>
                    <?php if(!empty($service["subcategory_name"])): ?>
                        <div>
                            <dt>Subcategory</dt>
                            <dd><?= htmlspecialchars($service["subcategory_name"], ENT_QUOTES, "UTF-8"); ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if(!empty($service["service_type"])): ?>
                        <div>
                            <dt>Service type</dt>
                            <dd><?= htmlspecialchars($service["service_type"], ENT_QUOTES, "UTF-8"); ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if(!empty($service["duration"])): ?>
                        <div>
                            <dt>Duration</dt>
                            <dd><?= htmlspecialchars($service["duration"], ENT_QUOTES, "UTF-8"); ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if(!empty($service["tier"])): ?>
                        <div>
                            <dt>Listing tier</dt>
                            <dd><?= htmlspecialchars($service["tier"], ENT_QUOTES, "UTF-8"); ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if(!empty($service["vendor_name"])): ?>
                        <div>
                            <dt>Seller</dt>
                            <dd><?= htmlspecialchars($service["vendor_name"], ENT_QUOTES, "UTF-8"); ?><?= (int)($service["is_verified"] ?? 0) === 1 ? " (Verified)" : ""; ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>
                <a class="service-details-back" href="Services-webpage/index.php">Browse services</a>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php include "includes/footer.php"; ?>
<script src="main.js"></script>
<script>
document.querySelectorAll(".service-details-thumbnail").forEach(function(thumbnail){
    thumbnail.addEventListener("click", function(){
        const mainImage = document.getElementById("service-main-image");
        const mainVideo = document.getElementById("service-main-video");
        const emptyImage = document.querySelector(".service-details-image-empty");
        const showVideo = thumbnail.dataset.video === "true";

        if(showVideo && mainVideo){
            if(mainImage){
                mainImage.hidden = true;
            }
            if(emptyImage){
                emptyImage.hidden = true;
            }
            mainVideo.hidden = false;
        }else if(mainImage && thumbnail.dataset.image){
            if(mainVideo){
                mainVideo.pause();
                mainVideo.currentTime = 0;
                mainVideo.hidden = true;
            }
            if(emptyImage){
                emptyImage.hidden = true;
            }
            mainImage.src = thumbnail.dataset.image;
            mainImage.alt = thumbnail.dataset.alt || "";
            mainImage.hidden = false;
        }else{
            return;
        }

        document.querySelectorAll(".service-details-thumbnail").forEach(function(item){
            const active = item === thumbnail;
            item.classList.toggle("is-active", active);
            item.setAttribute("aria-pressed", active ? "true" : "false");
        });
    });
});
</script>
</body>
</html>
