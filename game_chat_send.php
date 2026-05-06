<?php
ob_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/game_chat_lib.php';

function game_chat_json_send(array $payload): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
}

if (!isset($_SESSION['user_id'])) {
    game_chat_json_send(['success' => false, 'message' => 'Non connecté']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$raw = file_get_contents('php://input');
$body = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($body)) {
    game_chat_json_send(['success' => false, 'message' => 'Corps JSON invalide.']);
    exit;
}

$game_id = isset($body['game_id']) ? (int)$body['game_id'] : 0;
$text = isset($body['message']) ? trim((string)$body['message']) : '';

if ($game_id <= 0 || $text === '') {
    game_chat_json_send(['success' => false, 'message' => 'Message vide ou partie invalide.']);
    exit;
}

if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > 280) {
    $text = mb_substr($text, 0, 280, 'UTF-8');
} elseif (strlen($text) > 280) {
    $text = substr($text, 0, 280);
}

$text = strip_tags($text);
$text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
if ($text === '') {
    game_chat_json_send(['success' => false, 'message' => 'Message invalide.']);
    exit;
}

if (!game_chat_can_use($pdo, $user_id, $game_id)) {
    game_chat_json_send(['success' => false, 'message' => 'Chat non disponible pour cette partie.']);
    exit;
}

$now = microtime(true);
if (!isset($_SESSION['game_chat_send_ts'])) {
    $_SESSION['game_chat_send_ts'] = [];
}
$last = (float)($_SESSION['game_chat_send_ts'][$game_id] ?? 0);
if ($now - $last < 1.2) {
    game_chat_json_send(['success' => false, 'message' => 'Attends un peu avant d’envoyer.']);
    exit;
}
$_SESSION['game_chat_send_ts'][$game_id] = $now;

try {
    $stmt = $pdo->prepare(
        'INSERT INTO game_chat_messages (ID_Game, Sender_ID, Message_Text) VALUES (?, ?, ?)'
    );
    $stmt->execute([$game_id, $user_id, $text]);
    $newId = (int)$pdo->lastInsertId();
    game_chat_json_send(['success' => true, 'id' => $newId]);
} catch (PDOException $e) {
    $msg = $e->getMessage();
    if (strpos($msg, 'game_chat_messages') !== false) {
        game_chat_json_send([
            'success' => false,
            'message' => 'Table game_chat_messages absente : exécutez game_chat_messages.sql sur la base.',
        ]);
        exit;
    }
    game_chat_json_send(['success' => false, 'message' => 'Erreur serveur.']);
}
