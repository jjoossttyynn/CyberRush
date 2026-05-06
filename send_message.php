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
$friend_id = isset($_POST['friend_id']) ? intval($_POST['friend_id']) : 0;
$message = isset($_POST['message']) ? trim($_POST['message']) : '';

if (empty($friend_id) || empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Données manquantes']);
    exit();
}

try {
    // Utilise "Message_Text" comme dans votre table
    $stmt = $pdo->prepare("INSERT INTO messages (Sender_ID, Receiver_ID, Message_Text) VALUES (?, ?, ?)");
    $stmt->execute([$user_id, $friend_id, $message]);
    
    echo json_encode(['success' => true]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur de base de données : ' . $e->getMessage()]);
}
?>