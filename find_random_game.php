<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
$user_id = $_SESSION['user_id'];

try {
    // 1. Chercher un adversaire déjà dans la file d'attente
    $stmt = $pdo->prepare("SELECT ID_Users FROM matchmaking_queue WHERE ID_Users != ? ORDER BY Entry_Time ASC LIMIT 1");
    $stmt->execute([$user_id]);
    $opponent = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($opponent) {
        // --- CAS A : UN ADVERSAIRE EST TROUVÉ ---
        $opponent_id = $opponent['ID_Users'];
        
        $pdo->beginTransaction();

        // On le retire de la file d'attente
        $stmt_delete = $pdo->prepare("DELETE FROM matchmaking_queue WHERE ID_Users = ?");
        $stmt_delete->execute([$opponent_id]);

        // On crée la session de jeu avec les deux joueurs
        $stmt_game = $pdo->prepare("
            INSERT INTO game_sessions (Player1_ID, Player2_ID, Player1_Legend, Player2_Legend, Player1_Ready, Player2_Ready, Status)
            SELECT u1.ID_Users, u2.ID_Users, u1.Legend, u2.Legend,
                   CASE WHEN u1.Legend > 0 THEN 1 ELSE 0 END,
                   CASE WHEN u2.Legend > 0 THEN 1 ELSE 0 END,
                   'Waiting'
            FROM users u1
            JOIN users u2 ON u2.ID_Users = ?
            WHERE u1.ID_Users = ?
        ");
        $stmt_game->execute([$user_id, $opponent_id]); // L'adversaire qui attendait est le Joueur 1
        $game_id = $pdo->lastInsertId();

        $pdo->commit();

        // On redirige le joueur actuel vers le lobby. L'autre joueur sera redirigé par son script de polling.
        header("Location: waiting_lobby.php?game_id=" . $game_id);
        exit();

    } else {
        // --- CAS B : PERSONNE N'ATTEND ---

        // On vérifie si le joueur n'est pas déjà dans la file (pour éviter les doublons)
        $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM matchmaking_queue WHERE ID_Users = ?");
        $stmt_check->execute([$user_id]);
        if ($stmt_check->fetchColumn() == 0) {
            // On ajoute le joueur à la file d'attente
            $stmt_add = $pdo->prepare("INSERT INTO matchmaking_queue (ID_Users) VALUES (?)");
            $stmt_add->execute([$user_id]);
        }

        // On redirige le joueur vers une page de recherche
        header("Location: waiting_for_match.php");
        exit();
    }

} catch (PDOException $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    die("Erreur de matchmaking : " . $e->getMessage());
}
?>