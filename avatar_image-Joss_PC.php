<?php
// En-tete: sert les avatars (BLOB comme legend_image.php, puis fichier avatar_path).
ob_start();
require_once 'db_connect.php';
ob_end_clean();
require_once __DIR__ . '/image_blob_serve.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    exit('Missing id');
}

try {
    $stmt = $pdo->prepare('SELECT * FROM avatars WHERE ID_Avatar = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(404);
        exit('Not found');
    }

    $lc = cyberrush_assoc_lc($row);
    $rawBlob = $lc['image_data'] ?? null;
    $mimeDb = (string)($lc['image_mimetype'] ?? '');

    if (cyberrush_send_image_blob_legend_headers($rawBlob, $mimeDb)) {
        exit();
    }

    $startsWith = static function ($haystack, $needle) {
        return $needle === '' || substr((string)$haystack, 0, strlen((string)$needle)) === (string)$needle;
    };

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

    $pathRel = trim((string)($lc['avatar_path'] ?? ''));
    if ($pathRel !== '') {
        $path = str_replace('\\', '/', $pathRel);
        $path = html_entity_decode($path, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $path = strtok($path, '?#') ?: $path;
        $path = preg_replace('#/+#', '/', $path);

        $candidates = [];
        if ($startsWith($path, '/') || preg_match('#^[a-zA-Z]:/#', $path)) {
            $candidates[] = $path;
        } else {
            $rel = ltrim($path, '/');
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
                header('Content-Type: ' . $mime);
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header('Pragma: no-cache');
                header('Expires: 0');
                $flen = @filesize($candidate);
                if ($flen !== false) {
                    header('Content-Length: ' . (string)$flen);
                }
                readfile($candidate);
                exit;
            }
        }
    }

    $outputFallbackAvatar($id);
} catch (Throwable $e) {
    header('Content-Type: image/svg+xml; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96"><rect width="96" height="96" rx="48" fill="#3a2f58"/><text x="48" y="54" text-anchor="middle" font-size="13" fill="#ffffff" font-family="Arial, sans-serif">Avatar</text></svg>';
    exit;
}
