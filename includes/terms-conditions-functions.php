<?php

require_once __DIR__ . "/blog-functions.php";

function ultimateTermsEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function ultimateTermsSanitizeHtml(string $html): string
{
    return ultimateBlogSanitizeHtml($html, false);
}

function ultimateTermsFail(string $context, string $error): void
{
    error_log("Ultimate terms and conditions: " . $context . ": " . $error);
    http_response_code(500);
    exit("The terms and conditions could not be processed. Please try again later.");
}
