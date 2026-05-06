<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$player1_id = (int)$_SESSION['user_id'];

try {
    // Partie SOLO de test: Player1 uniquement, pas d'invitation
    $stmt_game = $pdo->prepare("
        INSERT INTO game_sessions (Player1_ID, Player1_Legend, Player2_Legend, Player1_Ready, Player2_Ready, Status)
        SELECT ID_Users, Legend, 0, CASE WHEN Legend > 0 THEN 1 ELSE 0 END, 0, 'InProgress'
        FROM users
        WHERE ID_Users = ?
    ");
    $stmt_game->execute([$player1_id]);
    $game_id = (int)$pdo->lastInsertId();

    header("Location: game.php?game_id=" . $game_id . "&test=1");
    exit();
} catch (Throwable $e) {
    die("Erreur lors de la création de la partie de test : " . $e->getMessage());
}
?>

