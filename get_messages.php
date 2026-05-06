<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non connecté']);
    exit();
}

$user_id = $_SESSION['user_id'];
$friend_id = isset($_GET['friend_id']) ? intval($_GET['friend_id']) : 0;

if (empty($friend_id)) {
    echo json_encode(['success' => false, 'message' => 'ID ami manquant']);
    exit();
}

try {
    // Sélectionne les messages en triant par "Created_At"
    $stmt = $pdo->prepare(
        "SELECT * FROM messages 
         WHERE (Sender_ID = ? AND Receiver_ID = ?) OR (Sender_ID = ? AND Receiver_ID = ?)
         ORDER BY Created_At DESC
         LIMIT 50"
    );
    $stmt->execute([$user_id, $friend_id, $friend_id, $user_id]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Marquer les messages comme lus (si vous avez ajouté la colonne Is_Read)
    $stmt_update = $pdo->prepare("UPDATE messages SET Is_Read = TRUE WHERE Sender_ID = ? AND Receiver_ID = ? AND Is_Read = FALSE");
    $stmt_update->execute([$friend_id, $user_id]);

    echo json_encode(['success' => true, 'data' => $messages]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur de base de données: ' . $e->getMessage()]);
}
?>