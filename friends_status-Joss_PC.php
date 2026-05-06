<?php
// JSON pur pour le polling des amis (aucun octet parasite avant/apres).
ob_start();
require_once __DIR__ . '/db_connect.php';

if (!isset($_SESSION['user_id'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Utilisateur non connecté'], JSON_UNESCAPED_UNICODE);
    exit;
}
$user_id = $_SESSION['user_id'];

try {
    // On récupère les amis, leur statut en ligne ET le nombre de messages non lus
    $query = $pdo->prepare("
        SELECT 
            u.ID_Users,
            u.Pseudo,
            u.Avatar,
            (COALESCE(u.Online, 0) = 1) as is_online,
            COUNT(m.ID_Message) as unread_messages
        FROM users u
        JOIN friends f 
            ON (u.ID_Users = f.Sender_ID AND f.Receiver_ID = :user_id) 
            OR (u.ID_Users = f.Receiver_ID AND f.Sender_ID = :user_id)
        LEFT JOIN messages m 
            ON m.Sender_ID = u.ID_Users AND m.Receiver_ID = :user_id AND m.Is_Read = FALSE
        WHERE f.Status = 'Accepted'
        AND u.ID_Users != :user_id
        GROUP BY u.ID_Users, u.Pseudo, u.Avatar, u.last_activity, u.Online
    ");
    $query->execute(['user_id' => $user_id]);
    $friends = $query->fetchAll(PDO::FETCH_ASSOC);

    // JSON léger : pas de data URI ici (évite réponses énormes côté rafraîchissement ami).
    foreach ($friends as &$friend) {
        if (!empty($friend['Avatar'])) {
            $friend['Avatar_path'] = 'avatar_image.php?id=' . urlencode((string)$friend['Avatar']);
        } else {
            $friend['Avatar_path'] = 'https://placehold.co/40x40/A0A0A0/ffffff?text=?';
        }
    }
    unset($friend);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'friends' => $friends], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Erreur : ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
