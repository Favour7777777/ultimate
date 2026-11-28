<?php
if(session_status() === PHP_SESSION_NONE){
    session_start();
}

$contactFields = [
    "full_name" => "",
    "email" => "",
    "phone" => "",
    "subject" => "",
    "message" => ""
];
$fieldErrors = [];
$feedback = null;

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $submittedToken = $_POST["csrf_token"] ?? "";
    $sessionToken = $_SESSION["contact_csrf_token"] ?? "";
    $validToken = is_string($submittedToken)
        && is_string($sessionToken)
        && $sessionToken !== ""
        && hash_equals($sessionToken, $submittedToken);

    unset($_SESSION["contact_csrf_token"]);
    $_SESSION["contact_csrf_token"] = bin2hex(random_bytes(32));

    if(!$validToken){
        $_SESSION["contact_flash"] = [
            "type" => "error",
            "message" => "Your form security token expired. Please review the form and try again."
        ];
    }else{
        $readPostField = static function(string $key): string {
            $value = $_POST[$key] ?? "";
            return is_string($value) ? $value : "";
        };
        $lengthOf = static function(string $value): int {
            if(function_exists("mb_strlen")){
                return mb_strlen($value, "UTF-8");
            }

            return strlen($value);
        };

        $contactFields["full_name"] = trim(strip_tags($readPostField("full_name")));
        $contactFields["full_name"] = preg_replace(
            '/[\x00-\x1F\x7F]+/u',
            " ",
            $contactFields["full_name"]
        ) ?? "";

        $contactFields["email"] = trim($readPostField("email"));

        $contactFields["phone"] = trim(strip_tags($readPostField("phone")));
        $contactFields["phone"] = preg_replace(
            '/[\x00-\x1F\x7F]+/u',
            "",
            $contactFields["phone"]
        ) ?? "";

        $contactFields["subject"] = trim(strip_tags($readPostField("subject")));
        $contactFields["subject"] = preg_replace(
            '/[\r\n\t]+/u',
            " ",
            $contactFields["subject"]
        ) ?? "";

        $contactFields["message"] = trim(strip_tags($readPostField("message")));
        $contactFields["message"] = str_replace(
            ["\r\n", "\r"],
            "\n",
            $contactFields["message"]
        );
        $contactFields["message"] = preg_replace(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',
            "",
            $contactFields["message"]
        ) ?? "";

        if($contactFields["full_name"] === ""){
            $fieldErrors["full_name"] = "Please enter your full name.";
        }elseif($lengthOf($contactFields["full_name"]) > 120){
            $fieldErrors["full_name"] = "Your name must be 120 characters or fewer.";
        }

        if(
            $contactFields["email"] === ""
            || strlen($contactFields["email"]) > 254
            || filter_var($contactFields["email"], FILTER_VALIDATE_EMAIL) === false
        ){
            $fieldErrors["email"] = "Please enter a valid email address.";
        }

        if(
            $contactFields["phone"] !== ""
            && (
                $lengthOf($contactFields["phone"]) > 30
                || !preg_match('/^[0-9+().\-\s]{6,30}$/', $contactFields["phone"])
                || !preg_match('/[0-9]/', $contactFields["phone"])
            )
        ){
            $fieldErrors["phone"] = "Please enter a valid phone number or leave this field blank.";
        }

        if($contactFields["subject"] === ""){
            $fieldErrors["subject"] = "Please add a subject.";
        }elseif($lengthOf($contactFields["subject"]) > 150){
            $fieldErrors["subject"] = "Your subject must be 150 characters or fewer.";
        }

        if($contactFields["message"] === ""){
            $fieldErrors["message"] = "Please write a message.";
        }elseif($lengthOf($contactFields["message"]) > 5000){
            $fieldErrors["message"] = "Your message must be 5,000 characters or fewer.";
        }

        foreach($contactFields as $value){
            if(preg_match('//u', $value) !== 1){
                $fieldErrors["message"] = "Please use valid text in each field and try again.";
                break;
            }
        }

        if($fieldErrors){
            $_SESSION["contact_flash"] = [
                "type" => "error",
                "message" => "Please check the highlighted fields and try again.",
                "fields" => $fieldErrors,
                "values" => $contactFields
            ];
        }else{
            require_once __DIR__ . "/mail/mailer.php";

            $escapeForEmail = static function(string $value): string {
                return htmlspecialchars(
                    $value,
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    "UTF-8"
                );
            };
            $emailBody = "
                <div style='font-family:Arial,sans-serif;color:#18131f;line-height:1.6'>
                    <h2 style='color:#6d28d9'>New contact enquiry</h2>
                    <p><strong>Name:</strong> " . $escapeForEmail($contactFields["full_name"]) . "</p>
                    <p><strong>Email:</strong> " . $escapeForEmail($contactFields["email"]) . "</p>
                    <p><strong>Phone:</strong> " . (
                        $contactFields["phone"] !== ""
                            ? $escapeForEmail($contactFields["phone"])
                            : "Not provided"
                    ) . "</p>
                    <p><strong>Subject:</strong> " . $escapeForEmail($contactFields["subject"]) . "</p>
                    <p><strong>Message:</strong><br>" . nl2br(
                        $escapeForEmail($contactFields["message"]),
                        false
                    ) . "</p>
                </div>
            ";

            $emailSent = sendUltimateMail(
                "ultimateecommerce7@gmail.com",
                "Ultimate Contact Enquiries",
                "New contact enquiry",
                $emailBody,
                $contactFields["email"],
                $contactFields["full_name"]
            );

            if($emailSent){
                require_once __DIR__ . "/config.php";

                $messageSaved = false;
                $databaseError = "";

                try{
                    if(!mysqli_set_charset($conn, "utf8mb4")){
                        $databaseError = mysqli_error($conn);
                    }elseif(!mysqli_begin_transaction($conn)){
                        $databaseError = mysqli_error($conn);
                    }else{
                        $messageQuery = "
                            INSERT INTO contact_messages (
                                sender_name,
                                sender_email,
                                sender_phone,
                                subject,
                                message
                            )
                            VALUES (?, ?, ?, ?, ?)
                        ";
                        $messageStmt = mysqli_prepare($conn, $messageQuery);

                        if(!$messageStmt){
                            $databaseError = mysqli_error($conn);
                        }else{
                            mysqli_stmt_bind_param(
                                $messageStmt,
                                "sssss",
                                $contactFields["full_name"],
                                $contactFields["email"],
                                $contactFields["phone"],
                                $contactFields["subject"],
                                $contactFields["message"]
                            );

                            if(!mysqli_stmt_execute($messageStmt)){
                                $databaseError = mysqli_stmt_error($messageStmt);
                            }else{
                                $contactMessageId = mysqli_insert_id($conn);
                                $notificationQuery = "
                                    INSERT INTO admin_notifications (
                                        type,
                                        title,
                                        message,
                                        reference_id,
                                        reference_type
                                    )
                                    VALUES (?, ?, ?, ?, ?)
                                ";
                                $notificationStmt = mysqli_prepare(
                                    $conn,
                                    $notificationQuery
                                );

                                if(!$notificationStmt){
                                    $databaseError = mysqli_error($conn);
                                }else{
                                    $notificationType = "contact_message";
                                    $notificationTitle = "New contact message";
                                    $notificationMessage =
                                        $contactFields["full_name"] . " sent a message.";
                                    $notificationReferenceType = "contact_message";

                                    mysqli_stmt_bind_param(
                                        $notificationStmt,
                                        "sssis",
                                        $notificationType,
                                        $notificationTitle,
                                        $notificationMessage,
                                        $contactMessageId,
                                        $notificationReferenceType
                                    );

                                    if(!mysqli_stmt_execute($notificationStmt)){
                                        $databaseError = mysqli_stmt_error(
                                            $notificationStmt
                                        );
                                    }else{
                                        $messageSaved = mysqli_commit($conn);
                                        if(!$messageSaved){
                                            $databaseError = mysqli_error($conn);
                                        }
                                    }

                                    mysqli_stmt_close($notificationStmt);
                                }
                            }

                            mysqli_stmt_close($messageStmt);
                        }

                        if(!$messageSaved){
                            mysqli_rollback($conn);
                        }
                    }
                }catch(mysqli_sql_exception $exception){
                    mysqli_rollback($conn);
                    $databaseError = $exception->getMessage();
                }

                if($messageSaved){
                    $_SESSION["contact_flash"] = [
                        "type" => "success",
                        "message" => "Your message has been sent to Ultimate. Thank you for reaching out."
                    ];
                }else{
                    error_log(
                        "Ultimate contact email was delivered, but the admin notification could not be saved: "
                        . $databaseError
                    );
                    $_SESSION["contact_flash"] = [
                        "type" => "error",
                        "message" => "Your email was delivered to Ultimate, but it couldn't be added to the admin dashboard. There is no need to resend it."
                    ];
                }
            }else{
                $_SESSION["contact_flash"] = [
                    "type" => "error",
                    "message" => "We couldn't send your message just now. Please try again or email us directly at ultimateecommerce7@gmail.com.",
                    "values" => $contactFields
                ];
            }
        }
    }

    header("Location: contact.php", true, 303);
    exit;
}

if(isset($_SESSION["contact_flash"]) && is_array($_SESSION["contact_flash"])){
    $flash = $_SESSION["contact_flash"];
    unset($_SESSION["contact_flash"]);

    $feedback = [
        "type" => ($flash["type"] ?? "") === "success" ? "success" : "error",
        "message" => is_string($flash["message"] ?? null)
            ? $flash["message"]
            : "There was a problem with your request."
    ];

    if(isset($flash["fields"]) && is_array($flash["fields"])){
        $fieldErrors = $flash["fields"];
    }

    if(isset($flash["values"]) && is_array($flash["values"])){
        foreach($contactFields as $field => $defaultValue){
            if(is_string($flash["values"][$field] ?? null)){
                $contactFields[$field] = $flash["values"][$field];
            }
        }
    }
}

if(!isset($_SESSION["contact_csrf_token"])){
    $_SESSION["contact_csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["contact_csrf_token"];
$escape = static function(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta
        name="description"
        content="Contact Ultimate for general enquiries, customer support, partnerships, corporate enquiries, media and collaboration."
    >
    <title>Contact Ultimate</title>
    <link rel="stylesheet" href="styles.css">
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css"
    >
    <link rel="stylesheet" href="contact.css">
</head>
<body>
    <?php include __DIR__ . "/includes/navbar.php"; ?>

    <main class="contact-page">
        <section class="contact-hero" aria-labelledby="contact-title">
            <div class="contact-hero__glow" aria-hidden="true"></div>
            <div class="contact-shell contact-hero__content">
                <span class="contact-eyebrow">
                    <span class="contact-eyebrow__line"></span>
                    CONTACT ULTIMATE
                </span>
                <h1 id="contact-title">Get in Touch with <span>Ultimate</span></h1>
                <p>
                    Whether you have a question, need assistance, want to explore a business opportunity or simply wish to connect with us, we're always happy to hear from you. Reach out to Ultimate and let's start a conversation.
                </p>
                <a class="contact-hero__link" href="#contact-form">
                    Start a conversation
                    <i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
                </a>
            </div>
        </section>

        <section class="contact-section contact-section--details" aria-labelledby="contact-details-title">
            <div class="contact-shell">
                <div class="contact-section__heading contact-section__heading--center">
                    <span class="contact-eyebrow">WE'RE EASY TO REACH</span>
                    <h2 id="contact-details-title">Official contact information</h2>
                    <p>Choose the channel that works best for you.</p>
                </div>

                <div class="contact-methods">
                    <a class="contact-method" href="mailto:ultimateecommerce7@gmail.com">
                        <span class="contact-method__icon" aria-hidden="true">
                            <i class="fa-regular fa-envelope"></i>
                        </span>
                        <span class="contact-method__copy">
                            <span class="contact-method__label">Company email</span>
                            <span class="contact-method__value">ultimateecommerce7@gmail.com</span>
                            <span class="contact-method__hint">Send us an email <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></span>
                        </span>
                    </a>

                    <a class="contact-method" href="tel:09068687656">
                        <span class="contact-method__icon" aria-hidden="true">
                            <i class="fa-solid fa-phone"></i>
                        </span>
                        <span class="contact-method__copy">
                            <span class="contact-method__label">Company phone</span>
                            <span class="contact-method__value">09068687656</span>
                            <span class="contact-method__hint">Call Ultimate <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></span>
                        </span>
                    </a>
                </div>
            </div>
        </section>

        <section class="contact-section contact-section--offices" aria-labelledby="offices-title">
            <div class="contact-shell">
                <div class="contact-section__heading">
                    <span class="contact-eyebrow">OUR OFFICES</span>
                    <h2 id="offices-title">A growing presence</h2>
                    <p>
                        These are provisional location entries only; they do not confirm that public office premises are established. Street addresses, opening hours and map locations have not yet been confirmed.
                    </p>
                </div>

                <div class="office-grid">
                    <article class="office-card">
                        <div class="office-card__top">
                            <span class="office-card__icon" aria-hidden="true">
                                <i class="fa-solid fa-building"></i>
                            </span>
                            <span class="office-card__status">Provisional location</span>
                        </div>
                        <h3>Lagos <span>— Headquarters</span></h3>
                        <div class="office-card__detail">
                            <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                            <span>Lagos, Nigeria</span>
                        </div>
                        <div class="office-card__address">
                            <span>Address</span>
                            <p>Full street address to be confirmed.</p>
                        </div>
                        <p class="office-card__note">Address, opening hours and map location to be added when confirmed.</p>
                    </article>

                    <article class="office-card">
                        <div class="office-card__top">
                            <span class="office-card__icon" aria-hidden="true">
                                <i class="fa-solid fa-building"></i>
                            </span>
                            <span class="office-card__status">Provisional location</span>
                        </div>
                        <h3>Abuja <span>— Office</span></h3>
                        <div class="office-card__detail">
                            <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                            <span>Abuja, Federal Capital Territory, Nigeria</span>
                        </div>
                        <div class="office-card__address">
                            <span>Address</span>
                            <p>Full street address to be confirmed.</p>
                        </div>
                        <p class="office-card__note">Address, opening hours and map location to be added when confirmed.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="contact-section contact-section--conversation" aria-label="Contact form and enquiry types">
            <div class="contact-shell contact-conversation">
                <div class="contact-form-panel" id="contact-form">
                    <div class="contact-section__heading">
                        <span class="contact-eyebrow">SEND US A MESSAGE</span>
                        <h2>Let's talk</h2>
                        <p>Share a few details and your message will be sent to our team.</p>
                    </div>

                    <?php if($feedback !== null): ?>
                        <div
                            class="contact-feedback contact-feedback--<?= $escape($feedback["type"]) ?>"
                            role="<?= $feedback["type"] === "success" ? "status" : "alert" ?>"
                            aria-live="polite"
                        >
                            <i class="fa-solid <?= $feedback["type"] === "success" ? "fa-circle-check" : "fa-circle-exclamation" ?>" aria-hidden="true"></i>
                            <span><?= $escape($feedback["message"]) ?></span>
                        </div>
                    <?php endif; ?>

                    <form class="contact-form" method="post" action="contact.php">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= $escape($csrfToken) ?>"
                        >

                        <div class="contact-form__grid">
                            <div class="contact-field">
                                <label for="full_name">Full Name <span>*</span></label>
                                <input
                                    type="text"
                                    id="full_name"
                                    name="full_name"
                                    value="<?= $escape($contactFields["full_name"]) ?>"
                                    placeholder="Your full name"
                                    autocomplete="name"
                                    maxlength="120"
                                    required
                                    <?= isset($fieldErrors["full_name"]) ? 'aria-invalid="true"' : "" ?>
                                >
                                <?php if(isset($fieldErrors["full_name"])): ?>
                                    <small class="contact-field__error"><?= $escape($fieldErrors["full_name"]) ?></small>
                                <?php endif; ?>
                            </div>

                            <div class="contact-field">
                                <label for="email">Email Address <span>*</span></label>
                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    value="<?= $escape($contactFields["email"]) ?>"
                                    placeholder="you@example.com"
                                    autocomplete="email"
                                    maxlength="254"
                                    required
                                    <?= isset($fieldErrors["email"]) ? 'aria-invalid="true"' : "" ?>
                                >
                                <?php if(isset($fieldErrors["email"])): ?>
                                    <small class="contact-field__error"><?= $escape($fieldErrors["email"]) ?></small>
                                <?php endif; ?>
                            </div>

                            <div class="contact-field">
                                <label for="phone">Phone Number <span class="contact-field__optional">(optional)</span></label>
                                <input
                                    type="tel"
                                    id="phone"
                                    name="phone"
                                    value="<?= $escape($contactFields["phone"]) ?>"
                                    placeholder="Your phone number"
                                    autocomplete="tel"
                                    maxlength="30"
                                    <?= isset($fieldErrors["phone"]) ? 'aria-invalid="true"' : "" ?>
                                >
                                <?php if(isset($fieldErrors["phone"])): ?>
                                    <small class="contact-field__error"><?= $escape($fieldErrors["phone"]) ?></small>
                                <?php endif; ?>
                            </div>

                            <div class="contact-field">
                                <label for="subject">Subject <span>*</span></label>
                                <input
                                    type="text"
                                    id="subject"
                                    name="subject"
                                    value="<?= $escape($contactFields["subject"]) ?>"
                                    placeholder="What would you like to discuss?"
                                    maxlength="150"
                                    required
                                    <?= isset($fieldErrors["subject"]) ? 'aria-invalid="true"' : "" ?>
                                >
                                <?php if(isset($fieldErrors["subject"])): ?>
                                    <small class="contact-field__error"><?= $escape($fieldErrors["subject"]) ?></small>
                                <?php endif; ?>
                            </div>

                            <div class="contact-field contact-field--wide">
                                <label for="message">Message <span>*</span></label>
                                <textarea
                                    id="message"
                                    name="message"
                                    rows="6"
                                    maxlength="5000"
                                    placeholder="Tell us a little more about your enquiry..."
                                    required
                                    <?= isset($fieldErrors["message"]) ? 'aria-invalid="true"' : "" ?>
                                ><?= $escape($contactFields["message"]) ?></textarea>
                                <?php if(isset($fieldErrors["message"])): ?>
                                    <small class="contact-field__error"><?= $escape($fieldErrors["message"]) ?></small>
                                <?php endif; ?>
                            </div>
                        </div>

                        <button class="contact-submit" type="submit">
                            <span>Send message</span>
                            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </button>
                        <p class="contact-form__privacy">
                            Your details will be used to respond to this enquiry.
                        </p>
                    </form>
                </div>

                <aside class="enquiry-panel" aria-labelledby="enquiry-title">
                    <div class="enquiry-panel__orb" aria-hidden="true"></div>
                    <span class="contact-eyebrow">HOW CAN WE HELP?</span>
                    <h2 id="enquiry-title">Every conversation has a place.</h2>
                    <p>
                        Ultimate is a broader business ecosystem with different divisions and ventures—not simply an online marketplace. Get in touch about any part of what we do.
                    </p>
                    <ul class="enquiry-list">
                        <li><i class="fa-regular fa-circle-question" aria-hidden="true"></i><span>General enquiries</span></li>
                        <li><i class="fa-solid fa-headset" aria-hidden="true"></i><span>Customer support</span></li>
                        <li><i class="fa-solid fa-handshake" aria-hidden="true"></i><span>Business partnerships</span></li>
                        <li><i class="fa-solid fa-building" aria-hidden="true"></i><span>Corporate enquiries</span></li>
                        <li><i class="fa-solid fa-bullhorn" aria-hidden="true"></i><span>Media and collaboration enquiries</span></li>
                    </ul>
                    <a class="enquiry-email" href="mailto:ultimateecommerce7@gmail.com">
                        <span>Prefer email?</span>
                        <strong>ultimateecommerce7@gmail.com</strong>
                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                    </a>
                </aside>
            </div>
        </section>
    </main>

    <?php include __DIR__ . "/includes/footer.php"; ?>

    <script>
        (function(){
            const navbar = document.querySelector(".navbar");
            const menuButton = document.querySelector(".menu-btn");
            const mobileMenu = document.querySelector(".mobile-menu");
            const form = document.querySelector(".contact-form");
            const submitButton = form ? form.querySelector('button[type="submit"]') : null;

            window.addEventListener("scroll", function(){
                if(navbar){
                    navbar.classList.toggle("sticky", window.scrollY > 50);
                }
            });

            if(menuButton && mobileMenu){
                menuButton.addEventListener("click", function(){
                    mobileMenu.classList.toggle("active");
                });
            }

            if(form && submitButton){
                form.addEventListener("submit", function(event){
                    if(form.dataset.submitting === "true"){
                        event.preventDefault();
                        return;
                    }

                    form.dataset.submitting = "true";
                    submitButton.disabled = true;
                    submitButton.setAttribute("aria-busy", "true");
                    submitButton.querySelector("span").textContent = "Sending message...";
                });
            }
        }());
    </script>
</body>
</html>
