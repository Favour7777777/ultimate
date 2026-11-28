<?php
if(isset($conn) && $conn instanceof mysqli && !mysqli_set_charset($conn, "utf8mb4")){
    throw new RuntimeException("Unable to set the News database connection to UTF-8.");
}

function ultimateNewsEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function ultimateNewsLength(string $value): int
{
    return function_exists("mb_strlen") ? mb_strlen($value, "UTF-8") : strlen($value);
}

function ultimateNewsSettings(mysqli $connection): array
{
    $result = mysqli_query($connection, "SELECT setting_key, setting_value FROM news_settings");
    if(!$result){
        throw new RuntimeException("Unable to load Newsroom settings: " . mysqli_error($connection));
    }
    $settings = [];
    while($row = mysqli_fetch_assoc($result)){
        $settings[$row["setting_key"]] = $row["setting_value"] ?? "";
    }
    mysqli_free_result($result);
    return $settings;
}

function ultimateNewsUniqueSlug(mysqli $connection, string $value, int $excludeId = 0): string
{
    $value = trim($value);
    if(class_exists("Normalizer")){
        $normalized = Normalizer::normalize($value, Normalizer::FORM_KD);
        if($normalized !== false){
            $value = preg_replace('/\p{Mn}+/u', "", $normalized) ?? $normalized;
        }
    }
    if(function_exists("mb_strtolower")){
        $value = mb_strtolower($value, "UTF-8");
    }
    if(function_exists("iconv")){
        $transliterated = iconv("UTF-8", "ASCII//TRANSLIT//IGNORE", $value);
        if($transliterated !== false){
            $value = $transliterated;
        }
    }
    $base = trim(substr(preg_replace('/[^a-z0-9]+/', "-", strtolower($value)) ?? "", 0, 170), "-");
    if($base === ""){
        $base = "announcement";
    }
    $slug = $base;
    $suffix = 2;
    do{
        $statement = mysqli_prepare($connection, "SELECT id FROM news_articles WHERE slug = ? AND id <> ? LIMIT 1");
        if(!$statement){
            throw new RuntimeException("Unable to check News slug: " . mysqli_error($connection));
        }
        mysqli_stmt_bind_param($statement, "si", $slug, $excludeId);
        if(!mysqli_stmt_execute($statement)){
            $error = mysqli_stmt_error($statement);
            mysqli_stmt_close($statement);
            throw new RuntimeException("Unable to check News slug: " . $error);
        }
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($statement)) !== null;
        mysqli_stmt_close($statement);
        if(!$exists){
            return $slug;
        }
        $suffixText = "-" . $suffix++;
        $slug = substr($base, 0, 180 - strlen($suffixText)) . $suffixText;
    }while(true);
}

function ultimateNewsSanitizeHtml(string $html): string
{
    if(!class_exists("DOMDocument")){
        throw new RuntimeException("The PHP DOM extension is required to save formatted news content.");
    }
    $document = new DOMDocument("1.0", "UTF-8");
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML(
        '<?xml encoding="UTF-8"><div id="ultimate-news-content">' . $html . "</div>",
        LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if(!$loaded){
        throw new RuntimeException("News content could not be processed.");
    }
    $container = $document->getElementById("ultimate-news-content");
    if(!$container){
        return "";
    }
    $allowedTags = ["p", "br", "h2", "h3", "h4", "strong", "b", "em", "i", "u", "s", "ul", "ol", "li", "blockquote", "a"];
    $cleanNode = function(DOMNode $node) use (&$cleanNode, $allowedTags): void {
        if($node instanceof DOMElement){
            $tag = strtolower($node->tagName);
            if(!in_array($tag, $allowedTags, true)){
                if(in_array($tag, ["script", "style", "iframe", "object", "embed", "svg", "math"], true)){
                    $node->parentNode->removeChild($node);
                    return;
                }
                $parent = $node->parentNode;
                while($node->firstChild){
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                return;
            }
            $href = $tag === "a" ? trim($node->getAttribute("href")) : "";
            $title = $tag === "a" ? $node->getAttribute("title") : "";
            while($node->attributes->length > 0){
                $node->removeAttributeNode($node->attributes->item(0));
            }
            $isHttpLink = preg_match('/^https?:\/\//i', $href) === 1
                && filter_var($href, FILTER_VALIDATE_URL) !== false;
            $isRelativeLink = $href !== ""
                && preg_match('/^[a-z][a-z0-9+.-]*:/i', $href) !== 1
                && !preg_match('/[\x00-\x20\x7f\\\\]/', $href)
                && strpos($href, "//") !== 0
                && !preg_match('#(^|/)\.\.?(/|$)#', $href);
            if($tag === "a" && ($isHttpLink || $isRelativeLink)){
                $node->setAttribute("href", $href);
                if($title !== ""){
                    $node->setAttribute("title", $title);
                }
                $node->setAttribute("rel", "noopener noreferrer");
            }
        }
        foreach(iterator_to_array($node->childNodes) as $child){
            $cleanNode($child);
        }
    };
    foreach(iterator_to_array($container->childNodes) as $child){
        $cleanNode($child);
    }
    $output = "";
    foreach($container->childNodes as $child){
        $output .= $document->saveHTML($child);
    }
    return $output;
}

function ultimateNewsUpload(array $file): string
{
    if(($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE){
        return "";
    }
    if(($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file["tmp_name"]) || !is_uploaded_file($file["tmp_name"])){
        throw new RuntimeException("The cover image upload failed. Please choose the file again.");
    }
    if(!isset($file["size"]) || $file["size"] < 1 || $file["size"] > 8 * 1024 * 1024){
        throw new RuntimeException("Cover images must be no larger than 8 MB.");
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file["tmp_name"]);
    $allowed = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
    if(!is_string($mime) || !isset($allowed[$mime]) || @getimagesize($file["tmp_name"]) === false){
        throw new RuntimeException("Use a valid JPG, PNG, or WEBP cover image.");
    }
    $relativeDirectory = "admin/uploads/news";
    $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . $relativeDirectory;
    if(!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)){
        throw new RuntimeException("The News upload folder could not be created.");
    }
    $filename = "cover-" . bin2hex(random_bytes(16)) . "." . $allowed[$mime];
    if(!move_uploaded_file($file["tmp_name"], $directory . DIRECTORY_SEPARATOR . $filename)){
        throw new RuntimeException("The uploaded cover image could not be saved.");
    }
    return $relativeDirectory . "/" . $filename;
}

function ultimateNewsDeleteMedia(?string $relativePath): void
{
    if(!is_string($relativePath) || !preg_match('#^admin/uploads/news/cover-[a-f0-9]{32}\.(?:jpg|png|webp)$#', $relativePath)){
        return;
    }
    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $relativePath);
    if(is_file($path) && !unlink($path)){
        error_log("Ultimate News: unable to remove an unused cover image.");
    }
}
