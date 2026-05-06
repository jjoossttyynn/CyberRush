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

// Chercher si un jeu a été créé pour moi
$stmt = $pdo->prepare("
    SELECT ID_Game FROM game_sessions 
    WHERE (Player1_ID = ? OR Player2_ID = ?) AND Status = 'Waiting' 
    ORDER BY ID_Game DESC LIMIT 1
");
$stmt->execute([$user_id, $user_id]);
$game = $stmt->fetch(PDO::FETCH_ASSOC);

if ($game) {
    // Un match a été trouvé ! On retire le joueur de la file d'attente
    $stmt_delete = $pdo->prepare("DELETE FROM matchmaking_queue WHERE ID_Users = ?");
    $stmt_delete->execute([$user_id]);
    
    echo json_encode(['success' => true, 'game_id' => $game['ID_Game']]);
} else {
    echo json_encode(['success' => false]);
}
?>