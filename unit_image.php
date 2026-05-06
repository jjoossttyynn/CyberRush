<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    exit('Missing id');
}

try {
    // Sur certains serveurs, la colonne Image_Path n'existe pas.
    // On essaye d'abord la version BLOB, puis on fallback sur Image_Path si disponible.
    $row = null;
    try {
        $stmt = $pdo->prepare("SELECT Image_Data, Image_MimeType FROM units WHERE ID_Unit = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $row = null;
    }

    if (!$row) {
        $stmt = $pdo->prepare("SELECT Image_Path FROM units WHERE ID_Unit = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$row) {
        http_response_code(404);
        exit('Not found');
    }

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

    if (!empty($row['Image_Path'])) {
        $path = $row['Image_Path'];
        $fsPath = $path;
        if (!str_starts_with($fsPath, '/')) {
            $fsPath = __DIR__ . '/' . ltrim($fsPath, '/');
        }
        if (is_file($fsPath)) {
            $mime = function_exists('mime_content_type') ? mime_content_type($fsPath) : 'application/octet-stream';
            $mtime = @filemtime($fsPath) ?: 0;
            $etag = '"' . sha1($mime . ':' . $id . ':' . $mtime . ':' . $fsPath) . '"';
            header('ETag: ' . $etag);
            header('Cache-Control: public, max-age=31536000, immutable');
            if (!empty($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
                http_response_code(304);
                exit;
            }
            header('Content-Type: ' . $mime);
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

