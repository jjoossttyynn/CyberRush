<?php
// Fichier : end_game_session.php

session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

// Sécurité : l'utilisateur doit être connecté et la méthode doit être POST.
if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Accès non autorisé.']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$game_id = isset($input['game_id']) ? intval($input['game_id']) : 0;
$user_id = $_SESSION['user_id'];

if (!$game_id) {
    echo json_encode(['success' => false, 'message' => 'ID de partie manquant.']);
    exit();
}

try {
    // Démarrage d'une transaction pour garantir que tout est supprimé ou rien n'est supprimé.
    $pdo->beginTransaction();

    // 1. Supprimer les ennemis de la partie
    $stmt_enemies = $pdo->prepare("DELETE FROM game_enemies WHERE ID_Game = ?");
    $stmt_enemies->execute([$game_id]);

    // 1.b Supprimer les bonus de vague (Mordekaiser, etc.)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS game_enemy_bonus (
            ID INT AUTO_INCREMENT PRIMARY KEY,
            ID_Game INT NOT NULL,
            ID_Player INT NOT NULL,
            Add_Enemies INT DEFAULT NULL,
            UNIQUE KEY uniq_game_player (ID_Game, ID_Player),
            KEY idx_game (ID_Game),
            CONSTRAINT fk_enemy_bonus_game FOREIGN KEY (ID_Game) REFERENCES game_sessions(ID_Game)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    $stmt_enemy_bonus = $pdo->prepare("DELETE FROM game_enemy_bonus WHERE ID_Game = ?");
    $stmt_enemy_bonus->execute([$game_id]);

    // 2. Supprimer les grilles des joueurs pour cette partie
    $stmt_grids = $pdo->prepare("DELETE FROM player_grids WHERE ID_Game = ?");
    $stmt_grids->execute([$game_id]);
    
    // 3. (Recommandé) Supprimer les votes liés à cette partie
    $stmt_votes = $pdo->prepare("DELETE FROM end_game_votes WHERE game_id = ?");
    $stmt_votes->execute([$game_id]);

    // 4. Finalement, supprimer la session de jeu elle-même
    $stmt_session = $pdo->prepare("DELETE FROM game_sessions WHERE ID_Game = ? AND (Player1_ID = ? OR Player2_ID = ?)");
    $stmt_session->execute([$game_id, $user_id, $user_id]);

    // Si tout s'est bien passé, on valide les changements
    $pdo->commit();
    
    // On nettoie aussi la session PHP
    if (isset($_SESSION['game_data'][$game_id])) {
        unset($_SESSION['game_data'][$game_id]);
    }

    echo json_encode(['success' => true, 'message' => 'Session de jeu nettoyée.']);

} catch (Exception $e) {
    // En cas d'erreur, on annule tout
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Pour le débogage, il est utile de voir l'erreur exacte
    echo json_encode(['success' => false, 'message' => 'Erreur lors du nettoyage : ' . $e->getMessage()]);
}
?>