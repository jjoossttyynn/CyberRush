<?php
// En-tete: fichier PHP du projet CyberRush.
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
    $row = null;
    try {
        $stmt = $pdo->prepare('SELECT * FROM enemies WHERE ID_Enemy = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $row = null;
    }

    if (!$row) {
        $stmt = $pdo->prepare('SELECT Image_Path FROM enemies WHERE ID_Enemy = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    }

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

    $pathRel = trim((string)($lc['image_path'] ?? ''));
    if ($pathRel !== '') {
        $fsPath = $pathRel;
        if (!str_starts_with($fsPath, '/')) {
            $fsPath = __DIR__ . '/' . ltrim($fsPath, '/');
        }
        if (is_file($fsPath)) {
            $mime = function_exists('mime_content_type') ? mime_content_type($fsPath) : 'application/octet-stream';
            header('Content-Type: ' . $mime);
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
            $flen = @filesize($fsPath);
            if ($flen !== false) {
                header('Content-Length: ' . (string)$flen);
            }
            readfile($fsPath);
            exit;
        }
    }

    http_response_code(404);
    exit('Not found');
} catch (Throwable $e) {
    http_response_code(500);
    exit('Server error');
}
