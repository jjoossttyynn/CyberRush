<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    exit('Missing id');
}

try {
    $stmt = $pdo->prepare("SELECT Image_Data, Image_MimeType, Avatar_path FROM avatars WHERE ID_Avatar = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(404);
        exit('Not found');
    }

    // 1) Priorité au BLOB (ce que tu as en BDD)
    if (!empty($row['Image_Data']) && !empty($row['Image_MimeType'])) {
        $etag = '"' . sha1($row['Image_MimeType'] . ':' . $id . ':' . md5($row['Image_Data'])) . '"';
        header('ETag: ' . $etag);
        header('Cache-Control: public, max-age=31536000, immutable');
        if (!empty($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            http_response_code(304);
            exit;
        }
        header('Content-Type: ' . $row['Image_MimeType']);
        echo $row['Image_Data'];
        exit;
    }

    // Compat PHP7+ (remplace str_starts_with)
    $startsWith = static function ($haystack, $needle) {
        return $needle === '' || substr((string)$haystack, 0, strlen((string)$needle)) === (string)$needle;
    };

    // Petit fallback visuel pour éviter les images cassées
    $outputFallbackAvatar = static function ($avatarId) {
        $label = 'A' . (int)$avatarId;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96">'
            . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
            . '<stop offset="0%" stop-color="#5d3baf"/><stop offset="100%" stop-color="#2e2a45"/></linearGradient></defs>'
            . '<rect width="96" height="96" rx="48" fill="url(#g)"/>'
            . '<circle cx="48" cy="38" r="16" fill="#d6c3ff"/>'
            . '<rect x="24" y="58" width="48" height="24" rx="12" fill="#d6c3ff"/>'
            . '<text x="48" y="92" text-anchor="middle" font-size="11" fill="#ffffff" font-family="Arial, sans-serif">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</text>'
            . '</svg>';
        header('Content-Type: image/svg+xml; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');
        echo $svg;
        exit;
    };

    // 2) Fallback: fichier sur disque si Avatar_path existe
    if (!empty($row['Avatar_path'])) {
        $rawPath = (string)$row['Avatar_path'];
        $path = str_replace('\\', '/', trim($rawPath));
        $path = html_entity_decode($path, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $path = strtok($path, "?#") ?: $path; // enlève query/hash éventuels
        $path = preg_replace('#/+#', '/', $path);

        $candidates = [];

        // Chemin absolu Unix / Windows (C:/...)
        if ($startsWith($path, '/') || preg_match('#^[a-zA-Z]:/#', $path)) {
            $candidates[] = $path;
        } else {
            $rel = ltrim($path, '/');
            // Certains enregistrements peuvent contenir des doublons de préfixe
            if ($startsWith($rel, 'public_html/')) {
                $rel = substr($rel, strlen('public_html/'));
            }
            if ($startsWith($rel, 'assets/assets/')) {
                $rel = substr($rel, strlen('assets/'));
            }
            $candidates[] = __DIR__ . '/' . $rel;

            $base = basename($rel);
            if ($base !== '') {
                $candidates[] = __DIR__ . '/assets/avatars/' . $base;
                $candidates[] = __DIR__ . '/assets/' . $base;
            }
        }

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && is_file($candidate)) {
                $mime = function_exists('mime_content_type') ? mime_content_type($candidate) : 'application/octet-stream';
                $mtime = @filemtime($candidate) ?: 0;
                $etag = '"' . sha1($mime . ':' . $id . ':' . $mtime . ':' . $candidate) . '"';
                header('ETag: ' . $etag);
                header('Cache-Control: public, max-age=31536000, immutable');
                if (!empty($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
                    http_response_code(304);
                    exit;
                }
                header('Content-Type: ' . $mime);
                readfile($candidate);
                exit;
            }
        }
    }

    $outputFallbackAvatar($id);
} catch (Throwable $e) {
    // En cas d'erreur inattendue, fallback image pour éviter les avatars cassés.
    header('Content-Type: image/svg+xml; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96"><rect width="96" height="96" rx="48" fill="#3a2f58"/><text x="48" y="54" text-anchor="middle" font-size="13" fill="#ffffff" font-family="Arial, sans-serif">Avatar</text></svg>';
    exit;
}

