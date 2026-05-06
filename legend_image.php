<?php
// En-tete: sert l'image BLOB d'une légende.
require_once 'db_connect.php';

function detect_image_mime_from_blob(string $blob): string
{
    if (strncmp($blob, "\xFF\xD8\xFF", 3) === 0) return 'image/jpeg';
    if (strncmp($blob, "\x89PNG\x0D\x0A\x1A\x0A", 8) === 0) return 'image/png';
    if (strncmp($blob, "GIF87a", 6) === 0 || strncmp($blob, "GIF89a", 6) === 0) return 'image/gif';
    if (strncmp($blob, "RIFF", 4) === 0 && substr($blob, 8, 4) === "WEBP") return 'image/webp';
    return 'application/octet-stream';
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(404);
    exit();
}

try {
    $stmt = $pdo->prepare("SELECT Image_Data, Image_MimeType FROM legend WHERE ID_Legend = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !array_key_exists('Image_Data', $row)) {
        http_response_code(404);
        exit();
    }

    $blob = $row['Image_Data'];
    if (is_resource($blob)) {
        $blob = stream_get_contents($blob);
    }
    if (!is_string($blob) || $blob === '') {
        http_response_code(404);
        exit();
    }

    $mime = !empty($row['Image_MimeType']) ? trim((string)$row['Image_MimeType']) : '';
    if ($mime === '' || strtolower($mime) === 'none') {
        $detected = detect_image_mime_from_blob($blob);
        if (function_exists('finfo_buffer')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $finfoDetected = (string)finfo_buffer($finfo, $blob);
                finfo_close($finfo);
                if (strpos($finfoDetected, 'image/') === 0) {
                    $detected = $finfoDetected;
                }
            }
        }
        $mime = (strpos($detected, 'image/') === 0) ? $detected : 'image/jpeg';
    }

    header('Content-Type: ' . $mime);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('Content-Length: ' . strlen($blob));
    echo $blob;
} catch (Throwable $e) {
    http_response_code(500);
}

