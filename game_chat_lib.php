<?php
/**
 * Règles du chat in-game : deux joueurs, partie non terminée, joueur bien dans la session.
 */
function game_chat_can_use(PDO $pdo, int $user_id, int $game_id): bool
{
    if ($game_id <= 0 || $user_id <= 0) {
        return false;
    }
    $stmt = $pdo->prepare(
        'SELECT Player2_ID, Status FROM game_sessions WHERE ID_Game = ? AND (Player1_ID = ? OR Player2_ID = ?) LIMIT 1'
    );
    $stmt->execute([$game_id, $user_id, $user_id]);
    $g = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$g || empty($g['Player2_ID'])) {
        return false;
    }
    if (($g['Status'] ?? '') === 'Finished') {
        return false;
    }
    return true;
}
