<?php
// En-tete: sert l'image BLOB d'une légende.
ob_start();
require_once 'db_connect.php';
ob_end_clean();
require_once __DIR__ . '/image_blob_serve.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(404);
    exit();
}

try {
    $stmt = $pdo->prepare('SELECT * FROM legend WHERE ID_Legend = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        http_response_code(404);
        exit();
    }
    $lc = cyberrush_assoc_lc($row);
    $rawBlob = $lc['image_data'] ?? null;
    $mimeDb = (string)($lc['image_mimetype'] ?? '');
    if (cyberrush_send_image_blob_legend_headers($rawBlob, $mimeDb)) {
        exit();
    }
    http_response_code(404);
    exit();
} catch (Throwable $e) {
    http_response_code(500);
}
