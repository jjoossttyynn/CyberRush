<?php
// On garde le debug pour l'instant
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'db_connect.php'; 
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isset($_GET['game_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non autorisé ou ID manquant']);
    exit();
}

$user_id = $_SESSION['user_id'];
$game_id = intval($_GET['game_id']);

try {
    // 1. Infos générales
    $stmt = $pdo->prepare("SELECT Status, Player1_ID, Player2_ID, Player1_HP, Player2_HP, Winner_ID FROM game_sessions WHERE ID_Game = ?");
    $stmt->execute([$game_id]);
    $game = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$game) { throw new Exception("Partie introuvable."); }

    $opponent_id = ($game['Player1_ID'] == $user_id) ? $game['Player2_ID'] : $game['Player1_ID'];
    
    // Récup pseudo
    $opponent_pseudo = "Adversaire";
    if ($opponent_id) {
        $stmt_opponent = $pdo->prepare("SELECT Pseudo FROM users WHERE ID_Users = ?");
        $stmt_opponent->execute([$opponent_id]);
        $res = $stmt_opponent->fetchColumn();
        if ($res) $opponent_pseudo = $res;
    }

    $response = [
        'success' => true,
        'status' => $game['Status'],
        'player1_hp' => intval($game['Player1_HP']),
        'player2_hp' => intval($game['Player2_HP']),
        'opponent_pseudo' => $opponent_pseudo,
        'opponent_grid' => [], 
        'vote_status' => 'none' // Par défaut
    ];

    // Vérif fin de partie
    if ($game['Status'] === 'Finished') {
        $response['message'] = "Partie terminée.";
        echo json_encode($response);
        exit();
    }

    // --- LOGIQUE DE VICTOIRE (HP) ---
    $winner_id = null; $loser_id = null;
    
    if ($game['Player1_HP'] <= 0) {
        $winner_id = $game['Player2_ID']; $loser_id = $game['Player1_ID'];
    } elseif ($game['Player2_HP'] <= 0) {
        $winner_id = $game['Player1_ID']; $loser_id = $game['Player2_ID'];
    }

    if ($winner_id) {
        $pdo->beginTransaction();
        $stmt_end = $pdo->prepare("UPDATE game_sessions SET Status = 'Finished', Winner_ID = ? WHERE ID_Game = ? AND Status != 'Finished'");
        $stmt_end->execute([$winner_id, $game_id]);
        
        // Gains (Simplifié)
        $pdo->prepare("UPDATE users SET Gold = Gold + 50 WHERE ID_Users = ?")->execute([$winner_id]);
        $pdo->prepare("UPDATE users SET Gold = Gold + 10 WHERE ID_Users = ?")->execute([$loser_id]);
        
        $pdo->commit();
        $response['status'] = 'Finished';
        echo json_encode($response);
        exit();
    }

    // --- AJOUT IMPORTANT : VÉRIFICATION DU VOTE ---
    // C'est ici que le code regarde si quelqu'un a demandé l'abandon
    $stmt_vote = $pdo->prepare("SELECT proposer_id FROM end_game_votes WHERE game_id = ? AND status = 'proposed'");
    $stmt_vote->execute([$game_id]);
    $proposer_id = $stmt_vote->fetchColumn();

    if ($proposer_id) {
        // Si c'est moi qui ai proposé, le statut est 'proposed_by_me', sinon c'est l'adversaire
        $response['vote_status'] = ($proposer_id == $user_id) ? 'proposed_by_me' : 'proposed_by_opponent';
    }
    // ----------------------------------------------


    // --- RÉCUPÉRATION GRILLE ADVERSAIRE ---
    if ($opponent_id) {
        $stmt_opp_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
        $stmt_opp_grid->execute([$opponent_id, $game_id]);
        $grid_json = $stmt_opp_grid->fetchColumn();
        
        if ($grid_json) {
            $raw_grid = json_decode($grid_json, true);
            $clean_ids = []; 
            $final_grid_images = array_fill(0, 32, null); 

            // Nettoyage des ID 
            if (is_array($raw_grid)) {
                foreach ($raw_grid as $idx => $data) {
                    if (!$data) continue;
                    
                    $id = $data;
                    if (is_array($data)) {
                         $id = $data['id'] ?? $data['ID'] ?? $data['ID_Unit'] ?? current($data);
                    }
                    
                    if (is_numeric($id)) {
                        $clean_ids[$idx] = $id;
                    }
                }
            }

            // Récupération des images
            if (!empty($clean_ids)) {
                $unique_ids = array_unique($clean_ids);
                $placeholders = implode(',', array_fill(0, count($unique_ids), '?'));
                
                $stmt_img = $pdo->prepare("SELECT ID_Unit, Image_Path FROM units WHERE ID_Unit IN ($placeholders)");
                $stmt_img->execute(array_values($unique_ids));
                $images_map = $stmt_img->fetchAll(PDO::FETCH_KEY_PAIR);

                foreach ($clean_ids as $idx => $unit_id) {
                    if (isset($images_map[$unit_id])) {
                        $final_grid_images[$idx] = $images_map[$unit_id];
                    }
                }
            }
            $response['opponent_grid'] = $final_grid_images;
        }
    }

    echo json_encode($response);

} catch (Throwable $e) { 
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}
?>