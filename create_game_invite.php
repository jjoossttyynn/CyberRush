<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || !isset($_POST['friend_id'])) {
    header("Location: game_lobby.php");
    exit();
}

$player1_id = $_SESSION['user_id'];
$player2_id = intval($_POST['friend_id']);

try {
    // 1. Créer une nouvelle session de jeu avec le statut "Waiting"
    $stmt_game = $pdo->prepare("
        INSERT INTO game_sessions (Player1_ID, Player1_Legend, Player2_Legend, Player1_Ready, Player2_Ready, Status)
        SELECT ID_Users, Legend, 0, CASE WHEN Legend > 0 THEN 1 ELSE 0 END, 0, 'Waiting'
        FROM users
        WHERE ID_Users = ?
    ");
    $stmt_game->execute([$player1_id]);
    $game_id = $pdo->lastInsertId();

    // 2. Créer une invitation pour l'ami
    $stmt_invite = $pdo->prepare("INSERT INTO game_invitations (Sender_ID, Receiver_ID, ID_Game) VALUES (?, ?, ?)");
    $stmt_invite->execute([$player1_id, $player2_id, $game_id]);

    // 3. Rediriger le créateur vers le lobby d'attente
    header("Location: waiting_lobby.php?game_id=" . $game_id);
    exit();

} catch (PDOException $e) {
    die("Erreur lors de la création de la partie : " . $e->getMessage());
}
?>