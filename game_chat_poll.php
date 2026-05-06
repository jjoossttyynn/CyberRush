<?php
ob_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/game_chat_lib.php';

function game_chat_json_out(array $payload): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
}

if (!isset($_SESSION['user_id'])) {
    game_chat_json_out(['success' => false, 'message' => 'Non connecté']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$game_id = isset($_GET['game_id']) ? (int)$_GET['game_id'] : 0;
$init = isset($_GET['init']) && $_GET['init'] === '1';
$since = isset($_GET['since']) ? (int)$_GET['since'] : 0;

if (!game_chat_can_use($pdo, $user_id, $game_id)) {
    game_chat_json_out(['success' => false, 'message' => 'Chat non disponible pour cette partie.']);
    exit;
}

try {
    if ($init) {
        $stmt = $pdo->prepare(
            'SELECT m.ID, m.Sender_ID, m.Message_Text, m.Created_At, u.Pseudo
             FROM game_chat_messages m
             INNER JOIN users u ON u.ID_Users = m.Sender_ID
             WHERE m.ID_Game = ?
             ORDER BY m.ID DESC
             LIMIT 80'
        );
        $stmt->execute([$game_id]);
        $rows = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    } else {
        $stmt = $pdo->prepare(
            'SELECT m.ID, m.Sender_ID, m.Message_Text, m.Created_At, u.Pseudo
             FROM game_chat_messages m
             INNER JOIN users u ON u.ID_Users = m.Sender_ID
             WHERE m.ID_Game = ? AND m.ID > ?
             ORDER BY m.ID ASC
             LIMIT 50'
        );
        $stmt->execute([$game_id, $since]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $messages = [];
    $last_id = $since;
    foreach ($rows as $r) {
        $id = (int)$r['ID'];
        $messages[] = [
            'id' => $id,
            'sender_id' => (int)$r['Sender_ID'],
            'pseudo' => (string)($r['Pseudo'] ?? '?'),
            'text' => (string)$r['Message_Text'],
            'created_at' => (string)($r['Created_At'] ?? ''),
        ];
        if ($id > $last_id) {
            $last_id = $id;
        }
    }

    game_chat_json_out([
        'success' => true,
        'messages' => $messages,
        'last_id' => $last_id,
    ]);
} catch (PDOException $e) {
    $code = $e->getCode();
    $msg = $e->getMessage();
    if (strpos($msg, 'game_chat_messages') !== false || (string)$code === '42S02') {
        game_chat_json_out([
            'success' => false,
            'message' => 'Table game_chat_messages absente : exécutez game_chat_messages.sql sur la base.',
        ]);
        exit;
    }
    game_chat_json_out(['success' => false, 'message' => 'Erreur serveur.']);
}
