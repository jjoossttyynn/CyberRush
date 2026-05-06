<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false]);
    exit();
}
$user_id = $_SESSION['user_id'];

// On ne récupère que la plus récente invitation en attente
$stmt = $pdo->prepare("
    SELECT i.ID_Invite, i.ID_Game, u.Pseudo as Sender_Pseudo FROM game_invitations i
    JOIN users u ON i.Sender_ID = u.ID_Users
    WHERE i.Receiver_ID = ? ORDER BY i.Timestamp DESC LIMIT 1
");
$stmt->execute([$user_id]);
$invitation = $stmt->fetch(PDO::FETCH_ASSOC);

if ($invitation) {
    echo json_encode(['success' => true, 'invitation' => $invitation]);
} else {
    echo json_encode(['success' => false]);
}
?>