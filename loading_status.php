<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string)($input['action'] ?? '');
$game_id = (int)($input['game_id'] ?? 0);
if (!$game_id) {
    echo json_encode(['success' => false, 'message' => 'game_id manquant']);
    exit();
}

try {
    // Table de synchro "ready" (créée au besoin)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS game_loading_ready (
            game_id INT NOT NULL,
            user_id INT NOT NULL,
            ready_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (game_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Table de bonus d'ennemis par joueur (ulti Mordekaiser, etc.)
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

    if ($action === 'mark_ready') {
        $stmt = $pdo->prepare("INSERT INTO game_loading_ready (game_id, user_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE ready_at = CURRENT_TIMESTAMP");
        $stmt->execute([$game_id, $user_id]);

        // Pendant l'écran de chargement: initialise la ligne joueur si absente.
        $stmtBonus = $pdo->prepare("
            INSERT INTO game_enemy_bonus (ID_Game, ID_Player, Add_Enemies)
            VALUES (?, ?, NULL)
            ON DUPLICATE KEY UPDATE ID_Player = VALUES(ID_Player)
        ");
        $stmtBonus->execute([$game_id, $user_id]);

        // Compatibilité: si l'instance utilise encore game_enemies(ID_Game, ID_Player, Add_Enemies),
        // on initialise aussi ici sans impacter la table de combat.
        $hasLegacyCols = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'game_enemies'
              AND COLUMN_NAME IN ('ID_Player', 'Add_Enemies')
        ");
        $hasLegacyCols->execute();
        if ((int)$hasLegacyCols->fetchColumn() >= 2) {
            $stmtLegacy = $pdo->prepare("
                INSERT INTO game_enemies (ID_Game, ID_Player, Add_Enemies)
                SELECT ?, ?, NULL
                FROM DUAL
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM game_enemies
                    WHERE ID_Game = ? AND ID_Player = ?
                    LIMIT 1
                )
            ");
            $stmtLegacy->execute([$game_id, $user_id, $game_id, $user_id]);
        }

        echo json_encode(['success' => true]);
        exit();
    }

    if ($action === 'reset_ready') {
        $stmt = $pdo->prepare("DELETE FROM game_loading_ready WHERE game_id = ?");
        $stmt->execute([$game_id]);
        echo json_encode(['success' => true]);
        exit();
    }

    if ($action === 'all_ready') {
        $stmt = $pdo->prepare("SELECT Player1_ID, Player2_ID FROM game_sessions WHERE ID_Game = ?");
        $stmt->execute([$game_id]);
        $g = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$g) {
            echo json_encode(['success' => false, 'message' => 'Partie introuvable']);
            exit();
        }
        $p1 = (int)($g['Player1_ID'] ?? 0);
        $p2 = (int)($g['Player2_ID'] ?? 0);

        // Solo: prêt immédiatement
        if (!$p2) {
            echo json_encode(['success' => true, 'all_ready' => true, 'ready_count' => 1, 'need' => 1]);
            exit();
        }

        $stmt2 = $pdo->prepare("SELECT COUNT(*) FROM game_loading_ready WHERE game_id = ? AND user_id IN (?, ?)");
        $stmt2->execute([$game_id, $p1, $p2]);
        $count = (int)$stmt2->fetchColumn();

        echo json_encode(['success' => true, 'all_ready' => ($count >= 2), 'ready_count' => $count, 'need' => 2]);
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Action inconnue']);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>

