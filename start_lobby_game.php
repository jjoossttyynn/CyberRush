<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || !isset($_POST['game_id'])) {
    header("Location: game_lobby.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$game_id = intval($_POST['game_id']);

// Seul le joueur 1 (l'hôte) peut lancer la partie
$stmt = $pdo->prepare("
    UPDATE game_sessions gs
    JOIN users u1 ON u1.ID_Users = gs.Player1_ID
    LEFT JOIN users u2 ON u2.ID_Users = gs.Player2_ID
    SET
        gs.Status = 'InProgress',
        gs.StartTime = NOW(),
        gs.Player1_Legend = u1.Legend,
        gs.Player2_Legend = u2.Legend,
        gs.Player1_Ready = CASE
            WHEN u1.Legend > 0 THEN 1
            ELSE 0
        END,
        gs.Player2_Ready = CASE
            WHEN u2.Legend > 0 THEN 1
            ELSE 0
        END
    WHERE gs.ID_Game = ? AND gs.Player1_ID = ?
");
$stmt->execute([$game_id, $user_id]);

// Redirige l'hôte. L'autre joueur sera redirigé par le script de polling.
header("Location: game.php?game_id=" . $game_id);
exit();
?>