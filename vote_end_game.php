<?php
// Fichier : vote_end_game.php (modifié)
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non connecté.']);
    exit();
}

$user_id = $_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? null;
$game_id = $input['game_id'] ?? 0;

if (!$action || !$game_id) {
    echo json_encode(['success' => false, 'message' => 'Données manquantes.']);
    exit();
}

try {
    // Récupérer les informations de la partie
    $stmt = $pdo->prepare("SELECT Player1_ID, Player2_ID FROM game_sessions WHERE ID_Game = ?");
    $stmt->execute([$game_id]);
    $game = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$game) {
        throw new Exception("Partie non trouvée.");
    }
    $opponent_id = ($game['Player1_ID'] == $user_id) ? $game['Player2_ID'] : $game['Player1_ID'];

    if ($action === 'propose') {
        // Le joueur actuel propose de terminer. On enregistre sa proposition.
        $stmt_propose = $pdo->prepare("INSERT INTO end_game_votes (game_id, proposer_id, status) VALUES (?, ?, 'proposed') ON DUPLICATE KEY UPDATE proposer_id = ?, status = 'proposed'");
        $stmt_propose->execute([$game_id, $user_id, $user_id]);
        echo json_encode(['success' => true, 'message' => 'Proposition envoyée.']);
    
    } elseif ($action === 'vote') {
        $vote = $input['vote'] ?? 'no';

        // Qui a fait la proposition ?
        $stmt_vote_info = $pdo->prepare("SELECT proposer_id FROM end_game_votes WHERE game_id = ? AND status = 'proposed'");
        $stmt_vote_info->execute([$game_id]);
        $proposer_id = $stmt_vote_info->fetchColumn();

        if (!$proposer_id || $proposer_id == $user_id) {
            throw new Exception("Aucune proposition valide à laquelle répondre.");
        }

        if ($vote === 'yes') {
            // --- NOUVELLE LOGIQUE DE RÉCOMPENSES ---
            $pdo->beginTransaction();

            $winner_id = $user_id; // Celui qui accepte gagne
            $loser_id = $proposer_id; // Celui qui a proposé abandonne

            // Définir les récompenses
            $gold_win = 50;
            $xp_win = 25;
            $gold_loss = 10;
            $xp_loss = 5;

            // 1. Mettre à jour le gagnant
            $stmt_winner = $pdo->prepare("UPDATE users SET Gold = Gold + ?, Experience = Experience + ? WHERE ID_Users = ?");
            $stmt_winner->execute([$gold_win, $xp_win, $winner_id]);

            // 2. Mettre à jour le perdant
            $stmt_loser = $pdo->prepare("UPDATE users SET Gold = Gold + ?, Experience = Experience + ? WHERE ID_Users = ?");
            $stmt_loser->execute([$gold_loss, $xp_loss, $loser_id]);

            // 3. Mettre à jour la session de jeu avec le gagnant et le statut 'Finished'
            $stmt_end_game = $pdo->prepare("UPDATE game_sessions SET Status = 'Finished', Winner_ID = ? WHERE ID_Game = ?");
            $stmt_end_game->execute([$winner_id, $game_id]);
            
            // 4. Mettre à jour le vote pour le marquer comme accepté
            $stmt_update_vote = $pdo->prepare("UPDATE end_game_votes SET status = 'accepted' WHERE game_id = ?");
            $stmt_update_vote->execute([$game_id]);

            $pdo->commit();
            // --- FIN DE LA NOUVELLE LOGIQUE ---
            
            echo json_encode([
                'success' => true,
                'game_finished' => true, // Signal pour le client
                'message' => 'Vote accepté ! La partie est terminée.'
            ]);

        } else { // Le vote est 'no'
            $stmt_decline = $pdo->prepare("DELETE FROM end_game_votes WHERE game_id = ?");
            $stmt_decline->execute([$game_id]);
            echo json_encode(['success' => true, 'game_finished' => false, 'message' => 'Vote refusé. La partie continue.']);
        }
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>