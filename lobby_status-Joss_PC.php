<?php
// En-tete: JSON pur pour le polling du salon (aucun octet avant/apres le JSON).
ob_start();
require_once __DIR__ . '/db_connect.php';

$game_id = isset($_GET['game_id']) ? (int)$_GET['game_id'] : 0;

if ($game_id <= 0) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

$p2_pseudo = null;
$p2_avatar = null;
$game_status = 'Finished';

if ($game_id > 0) {
    $stmt = $pdo->prepare('SELECT Player2_ID, Status FROM game_sessions WHERE ID_Game = ?');
    $stmt->execute([$game_id]);
    $game = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($game) {
        $game_status = (string)($game['Status'] ?? 'Finished');
    }

    if ($game && !empty($game['Player2_ID'])) {
        $stmtP2 = $pdo->prepare('SELECT Pseudo, Avatar FROM users WHERE ID_Users = ?');
        $stmtP2->execute([(int)$game['Player2_ID']]);
        $p2_data = $stmtP2->fetch(PDO::FETCH_ASSOC);

        if ($p2_data) {
            $p2_pseudo = $p2_data['Pseudo'];
            $p2_avatar = !empty($p2_data['Avatar'])
                ? ('avatar_image.php?id=' . urlencode((string)$p2_data['Avatar']))
                : null;
        }
    }
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => true,
    'p2_pseudo' => $p2_pseudo,
    'p2_avatar' => $p2_avatar,
    'game_status' => $game_status,
], JSON_UNESCAPED_UNICODE);
