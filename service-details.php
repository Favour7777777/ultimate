<?php
session_start();
require_once "config.php";

$service = null;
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
            services.tier,
            categories.title AS category_name,
            service_subcategories.name AS subcategory_name,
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
    }
}

$pageTitle = $service
    ? $service["service_name"] . " | Ultimate"
    : "Service unavailable | Ultimate";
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
        .service-details-page{width:min(1120px,100%);margin:0 auto;padding:125px 32px 90px;color:#f7f3fa}
        .service-details-layout{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr);gap:clamp(24px,5vw,56px);align-items:start}
        .service-details-image,.service-details-information{overflow:hidden;border:1px solid rgba(205,165,240,.13);border-radius:24px;background:linear-gradient(145deg,rgba(30,23,37,.97),rgba(15,13,18,.98));box-shadow:0 22px 60px rgba(0,0,0,.32),0 0 45px rgba(135,61,190,.08)}
        .service-details-image{min-height:320px}
        .service-details-image img{display:block;width:100%;height:100%;min-height:320px;max-height:600px;object-fit:cover}
        .service-details-image-empty{display:grid;min-height:360px;place-items:center;color:#8d7b97;font-size:48px}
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
        @media(max-width:850px){.service-details-page{padding:110px 22px 70px}.service-details-layout{grid-template-columns:1fr;gap:22px}}
        @media(max-width:520px){.service-details-information dl{grid-template-columns:1fr}}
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
        <section class="service-details-layout" aria-labelledby="service-title">
            <div class="service-details-image">
                <?php if(trim((string)$service["image"]) !== ""): ?>
                    <img
                        src="admin/<?= htmlspecialchars($service["image"], ENT_QUOTES, "UTF-8"); ?>"
                        alt="<?= htmlspecialchars($service["service_name"], ENT_QUOTES, "UTF-8"); ?>"
                    >
                <?php else: ?>
                    <div class="service-details-image-empty" aria-label="No service image">
                        <i class="fa-regular fa-image" aria-hidden="true"></i>
                    </div>
                <?php endif; ?>
            </div>
            <div class="service-details-information">
                <div class="service-details-labels">
                    <span class="service-details-label">Service</span>
                    <span class="service-details-label"><?= htmlspecialchars($service["category_name"], ENT_QUOTES, "UTF-8"); ?></span>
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
                </dl>
                <a class="service-details-back" href="Services-webpage/index.php">Browse services</a>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php include "includes/footer.php"; ?>
<script src="main.js"></script>
</body>
</html>
