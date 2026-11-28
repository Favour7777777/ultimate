<?php

if(isset($conn) && $conn instanceof mysqli && !mysqli_set_charset($conn, "utf8mb4")){
    throw new RuntimeException("Unable to set the Blog database connection to UTF-8.");
}

function ultimateBlogEscape($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}

function ultimateBlogLength(string $value): int
{
    return function_exists("mb_strlen")
        ? mb_strlen($value, "UTF-8")
        : strlen($value);
}

function ultimateBlogReadingMinutes(string $html): int
{
    $plainText = strip_tags($html);
    preg_match_all('/[\p{L}\p{N}]+/u', $plainText, $matches);
    return max(1, (int)ceil(count($matches[0] ?? []) / 220));
}

function ultimateBlogSettings(mysqli $connection): array
{
    $result = mysqli_query(
        $connection,
        "SELECT setting_key, setting_value FROM blog_settings"
    );
    if(!$result){
        throw new RuntimeException("Unable to load blog settings: " . mysqli_error($connection));
    }

    $settings = [];
    while($row = mysqli_fetch_assoc($result)){
        $settings[$row["setting_key"]] = $row["setting_value"] ?? "";
    }
    mysqli_free_result($result);
    return $settings;
}

function ultimateBlogSlug(string $value): string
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

    $slug = strtolower($value);
    $slug = preg_replace('/[^a-z0-9]+/', "-", $slug) ?? "";
    $slug = trim($slug, "-");
    return $slug !== "" ? substr($slug, 0, 170) : "article";
}

function ultimateBlogUniqueSlug(
    mysqli $connection,
    string $table,
    string $value,
    int $excludeId = 0
): string {
    if(!in_array($table, ["blog_categories", "blog_posts"], true)){
        throw new InvalidArgumentException("Invalid blog slug table.");
    }

    $base = ultimateBlogSlug($value);
    $slug = $base;
    $suffix = 2;
    while(true){
        $statement = mysqli_prepare(
            $connection,
            "SELECT id FROM {$table} WHERE slug = ? AND id <> ? LIMIT 1"
        );
        if(!$statement){
            throw new RuntimeException("Unable to check blog slug: " . mysqli_error($connection));
        }
        mysqli_stmt_bind_param($statement, "si", $slug, $excludeId);
        if(!mysqli_stmt_execute($statement)){
            $error = mysqli_stmt_error($statement);
            mysqli_stmt_close($statement);
            throw new RuntimeException("Unable to check blog slug: " . $error);
        }
        $result = mysqli_stmt_get_result($statement);
        $exists = mysqli_fetch_assoc($result) !== null;
        mysqli_stmt_close($statement);
        if(!$exists){
            return $slug;
        }

        $suffixText = "-" . $suffix++;
        $slug = substr($base, 0, 180 - strlen($suffixText)) . $suffixText;
    }
}

function ultimateBlogSafeUrl(string $url, bool $image = false): bool
{
    $url = trim($url);
    if(
        $url === ""
        || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
        || strpos($url, "//") === 0
    ){
        return false;
    }

    if(preg_match('/^https?:\/\//i', $url)){
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
    if(!$image && preg_match('/^mailto:[^@\s]+@[^@\s]+$/i', $url)){
        return true;
    }
    if(preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)){
        return false;
    }

    $parts = parse_url($url);
    return is_array($parts)
        && !isset($parts["scheme"], $parts["host"])
        && !preg_match('#(^|/)\.\.?(/|$)#', $parts["path"] ?? "");
}

function ultimateBlogSanitizeHtml(string $html, bool $allowImages = true): string
{
    if(!class_exists("DOMDocument")){
        throw new RuntimeException("The PHP DOM extension is required to save formatted blog content.");
    }

    $document = new DOMDocument("1.0", "UTF-8");
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML(
        '<?xml encoding="UTF-8"><div id="ultimate-blog-content">' . $html . "</div>",
        LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if(!$loaded){
        throw new RuntimeException("The article content could not be processed.");
    }

    $container = $document->getElementById("ultimate-blog-content");
    if(!$container){
        return "";
    }

    $allowedTags = [
        "p", "div", "br", "h2", "h3", "h4", "strong", "b", "em", "i",
        "u", "s", "ul", "ol", "li", "blockquote", "a"
    ];
    if($allowImages){
        $allowedTags[] = "img";
    }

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

            $allowedAttributes = [
                "a" => ["href", "title"],
                "img" => ["src", "alt", "title"],
                "p" => ["style"],
                "div" => ["style"],
                "h2" => ["style"],
                "h3" => ["style"],
                "h4" => ["style"],
                "blockquote" => ["style"]
            ];
            $attributes = [];
            foreach($node->attributes as $attribute){
                $name = strtolower($attribute->name);
                if(in_array($name, $allowedAttributes[$tag] ?? [], true)){
                    $attributes[$name] = $attribute->value;
                }
            }
            while($node->attributes->length > 0){
                $node->removeAttributeNode($node->attributes->item(0));
            }

            if($tag === "a"){
                $href = $attributes["href"] ?? "";
                if(ultimateBlogSafeUrl($href)){
                    $node->setAttribute("href", $href);
                    $node->setAttribute("rel", "noopener noreferrer");
                }
            }elseif(isset($attributes["style"])){
                if(preg_match('/^text-align:\s*(left|center|right|justify)\s*;?$/i', trim($attributes["style"]), $matches)){
                    $node->setAttribute("style", "text-align:" . strtolower($matches[1]));
                }
            }elseif($tag === "img"){
                $src = $attributes["src"] ?? "";
                if(!ultimateBlogSafeUrl($src, true)){
                    $node->parentNode->removeChild($node);
                    return;
                }
                $node->setAttribute("src", $src);
                $node->setAttribute("alt", $attributes["alt"] ?? "");
                if(isset($attributes["title"])){
                    $node->setAttribute("title", $attributes["title"]);
                }
                $node->setAttribute("loading", "lazy");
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

function ultimateBlogUpload(array $file, string $kind): string
{
    if(!in_array($kind, ["cover", "category", "hero"], true)){
        throw new InvalidArgumentException("Invalid blog upload type.");
    }
    if(($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE){
        return "";
    }
    if(($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK){
        throw new RuntimeException("The upload failed. Please choose the file again.");
    }

    $maxBytes = $kind === "hero" ? 50 * 1024 * 1024 : 8 * 1024 * 1024;
    if(!isset($file["size"]) || $file["size"] < 1 || $file["size"] > $maxBytes){
        throw new RuntimeException(
            $kind === "hero"
                ? "Hero media must be no larger than 50 MB."
                : "Images must be no larger than 8 MB."
        );
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file["tmp_name"] ?? "");
    $allowed = $kind === "hero"
        ? ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp", "video/mp4" => "mp4", "video/webm" => "webm"]
        : ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
    if(!is_string($mime) || !isset($allowed[$mime])){
        throw new RuntimeException(
            $kind === "hero"
                ? "Use a JPG, PNG, WEBP, MP4, or WEBM file."
                : "Use a JPG, PNG, or WEBP image."
        );
    }
    if(strpos($mime, "image/") === 0 && @getimagesize($file["tmp_name"]) === false){
        throw new RuntimeException("The selected image is invalid.");
    }

    $relativeDirectory = "admin/uploads/blog";
    $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . $relativeDirectory;
    if(!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)){
        throw new RuntimeException("The blog upload folder could not be created.");
    }

    $filename = $kind . "-" . bin2hex(random_bytes(16)) . "." . $allowed[$mime];
    $target = $directory . DIRECTORY_SEPARATOR . $filename;
    if(!move_uploaded_file($file["tmp_name"], $target)){
        throw new RuntimeException("The uploaded file could not be saved.");
    }

    return $relativeDirectory . "/" . $filename;
}

function ultimateBlogDeleteMedia(?string $relativePath): void
{
    if(
        !is_string($relativePath)
        || !preg_match('#^admin/uploads/blog/(?:cover|category|hero)-[a-f0-9]{32}\.(?:jpg|png|webp|mp4|webm)$#', $relativePath)
    ){
        return;
    }

    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR
        . str_replace("/", DIRECTORY_SEPARATOR, $relativePath);
    if(is_file($path)){
        unlink($path);
    }
}
