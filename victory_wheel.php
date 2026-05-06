<?php
// Roue de chance post-victoire: chance persistante, double sur échec.
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$game_id = (int)($input['game_id'] ?? 0);
if ($game_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'game_id manquant']);
    exit();
}

try {
    // Vérifie que le joueur est bien gagnant de cette partie.
    $stmtGame = $pdo->prepare("SELECT Player1_ID, Player2_ID, Player1_HP, Player2_HP, Status FROM game_sessions WHERE ID_Game = ? LIMIT 1");
    $stmtGame->execute([$game_id]);
    $g = $stmtGame->fetch(PDO::FETCH_ASSOC);
    if (!$g) {
        echo json_encode(['success' => false, 'message' => 'Partie introuvable']);
        exit();
    }

    $p1 = (int)($g['Player1_ID'] ?? 0);
    $p2 = (int)($g['Player2_ID'] ?? 0);
    $p1hp = (int)($g['Player1_HP'] ?? 0);
    $p2hp = (int)($g['Player2_HP'] ?? 0);
    if ($user_id !== $p1 && $user_id !== $p2) {
        echo json_encode(['success' => false, 'message' => 'Non autorisé']);
        exit();
    }

    $isWinner = (($user_id === $p1) && ($p1hp > 0) && ($p2hp <= 0))
        || (($user_id === $p2) && ($p2hp > 0) && ($p1hp <= 0));
    if (!$isWinner) {
        echo json_encode(['success' => false, 'message' => 'Roue disponible uniquement en victoire']);
        exit();
    }

    // Tables d'état
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_victory_wheel_state (
            user_id INT NOT NULL PRIMARY KEY,
            chance_pct DECIMAL(8,4) NOT NULL DEFAULT 1.0000,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_wheel_history (
            game_id INT NOT NULL,
            user_id INT NOT NULL,
            won_engram TINYINT(1) NOT NULL DEFAULT 0,
            chance_before DECIMAL(8,4) NOT NULL DEFAULT 1.0000,
            chance_after DECIMAL(8,4) NOT NULL DEFAULT 1.0000,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (game_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_weekly_pack_claims (
            user_id INT NOT NULL PRIMARY KEY,
            last_open_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
            bonus_opens INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Idempotence: une seule roue par joueur/partie.
    $stmtHistory = $pdo->prepare("
        SELECT won_engram, chance_before, chance_after
        FROM user_wheel_history
        WHERE game_id = ? AND user_id = ?
        LIMIT 1
    ");
    $stmtHistory->execute([$game_id, $user_id]);
    $hist = $stmtHistory->fetch(PDO::FETCH_ASSOC);
    if ($hist) {
        echo json_encode([
            'success' => true,
            'already_spun' => true,
            'won_engram' => ((int)$hist['won_engram'] === 1),
            'chance_before' => (float)$hist['chance_before'],
            'chance_after' => (float)$hist['chance_after'],
        ]);
        exit();
    }

    $pdo->beginTransaction();

    $pdo->prepare("
        INSERT INTO user_victory_wheel_state (user_id, chance_pct)
        VALUES (?, 1.0000)
        ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)
    ")->execute([$user_id]);

    $stmtLock = $pdo->prepare("SELECT chance_pct FROM user_victory_wheel_state WHERE user_id = ? FOR UPDATE");
    $stmtLock->execute([$user_id]);
    $chanceBefore = (float)($stmtLock->fetchColumn() ?? 1.0);
    if ($chanceBefore < 0.01) $chanceBefore = 0.01;
    if ($chanceBefore > 100.0) $chanceBefore = 100.0;

    // Tirage exact en points de base (0.01%)
    $threshold = (int)round($chanceBefore * 100); // ex: 1.00 => 100/10000
    $roll = random_int(1, 10000);
    $wonEngram = ($roll <= $threshold);

    if ($wonEngram) {
        $chanceAfter = 1.0;
        $pdo->prepare("UPDATE user_victory_wheel_state SET chance_pct = ? WHERE user_id = ?")->execute([$chanceAfter, $user_id]);
        $pdo->prepare("
            INSERT INTO user_weekly_pack_claims (user_id, last_open_at, bonus_opens)
            VALUES (?, '1970-01-01 00:00:00', 1)
            ON DUPLICATE KEY UPDATE bonus_opens = bonus_opens + 1
        ")->execute([$user_id]);
    } else {
        $chanceAfter = min(100.0, $chanceBefore * 2.0);
        $pdo->prepare("UPDATE user_victory_wheel_state SET chance_pct = ? WHERE user_id = ?")->execute([$chanceAfter, $user_id]);
    }

    $pdo->prepare("
        INSERT INTO user_wheel_history (game_id, user_id, won_engram, chance_before, chance_after)
        VALUES (?, ?, ?, ?, ?)
    ")->execute([
        $game_id,
        $user_id,
        $wonEngram ? 1 : 0,
        $chanceBefore,
        $chanceAfter
    ]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'already_spun' => false,
        'won_engram' => $wonEngram,
        'chance_before' => round($chanceBefore, 4),
        'chance_after' => round($chanceAfter, 4),
        'roll' => $roll,
        'threshold' => $threshold,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
