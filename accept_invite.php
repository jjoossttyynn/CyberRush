<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || !isset($_GET['invite_id'])) {
    header("Location: game_lobby.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$invite_id = intval($_GET['invite_id']);

try {
    $pdo->beginTransaction();

    // 1. Récupérer les infos de l'invitation
    $stmt_inv = $pdo->prepare("SELECT * FROM game_invitations WHERE ID_Invite = ? AND Receiver_ID = ?");
    $stmt_inv->execute([$invite_id, $user_id]);
    $invite = $stmt_inv->fetch(PDO::FETCH_ASSOC);

    if (!$invite) { throw new Exception("Invitation invalide."); }
    
    $game_id = $invite['ID_Game'];

    // 2. Mettre à jour la session de jeu en ajoutant le Joueur 2
    $stmt_game = $pdo->prepare("
        UPDATE game_sessions gs
        JOIN users u ON u.ID_Users = ?
        SET gs.Player2_ID = ?, gs.Player2_Legend = u.Legend, gs.Player2_Ready = CASE WHEN u.Legend > 0 THEN 1 ELSE 0 END
        WHERE gs.ID_Game = ?
    ");
    $stmt_game->execute([$user_id, $user_id, $game_id]);

    // 3. Supprimer l'invitation
    $stmt_del = $pdo->prepare("DELETE FROM game_invitations WHERE ID_Invite = ?");
    $stmt_del->execute([$invite_id]);

    $pdo->commit();

    // 4. Rediriger le joueur 2 vers le lobby
    header("Location: waiting_lobby.php?game_id=" . $game_id);
    exit();

} catch (Exception $e) {
    $pdo->rollBack();
    die("Erreur: " . $e->getMessage());
}
?>