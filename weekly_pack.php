<?php
// Cadeau journalier (pack opening)
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$payload = [];
if ($method === 'POST') {
    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
}
$action = (string)($_GET['action'] ?? $payload['action'] ?? 'status');

const DAILY_COOLDOWN_SECONDS = 24 * 60 * 60;

function ensure_weekly_pack_table(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_weekly_pack_claims (
            user_id INT NOT NULL PRIMARY KEY,
            last_open_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
            bonus_opens INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Compatibilité montante si la table existait avant bonus_opens.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'user_weekly_pack_claims'
          AND COLUMN_NAME = 'bonus_opens'
    ");
    $stmt->execute();
    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE user_weekly_pack_claims ADD COLUMN bonus_opens INT NOT NULL DEFAULT 0");
    }
}

function get_next_pack_info(PDO $pdo, int $userId): array {
    ensure_weekly_pack_table($pdo);
    $pdo->prepare("
        INSERT INTO user_weekly_pack_claims (user_id, last_open_at)
        VALUES (?, '1970-01-01 00:00:00')
        ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)
    ")->execute([$userId]);

    $stmt = $pdo->prepare("SELECT UNIX_TIMESTAMP(last_open_at), COALESCE(bonus_opens, 0) FROM user_weekly_pack_claims WHERE user_id = ?");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_NUM) ?: [0, 0];
    $lastTs = (int)($row[0] ?? 0);
    $bonusOpens = max(0, (int)($row[1] ?? 0));
    $nowTs = time();
    $remaining = max(0, ($lastTs + DAILY_COOLDOWN_SECONDS) - $nowTs);
    $canOpen = ($bonusOpens > 0) || ($remaining <= 0);
    return [
        'can_open' => $canOpen,
        'remaining_seconds' => $canOpen ? 0 : $remaining,
        'next_open_at' => $canOpen ? date('c', $nowTs) : date('c', $lastTs + DAILY_COOLDOWN_SECONDS),
        'bonus_opens' => $bonusOpens,
    ];
}

try {
    if ($action === 'status') {
        $info = get_next_pack_info($pdo, $user_id);
        echo json_encode(['success' => true] + $info);
        exit();
    }

    if ($action !== 'open') {
        echo json_encode(['success' => false, 'message' => 'Action inconnue']);
        exit();
    }

    ensure_weekly_pack_table($pdo);

    $pdo->beginTransaction();

    $pdo->prepare("
        INSERT INTO user_weekly_pack_claims (user_id, last_open_at)
        VALUES (?, '1970-01-01 00:00:00')
        ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)
    ")->execute([$user_id]);

    $stmtClaim = $pdo->prepare("SELECT UNIX_TIMESTAMP(last_open_at) AS ts, COALESCE(bonus_opens, 0) AS bonus_opens FROM user_weekly_pack_claims WHERE user_id = ? FOR UPDATE");
    $stmtClaim->execute([$user_id]);
    $claim = $stmtClaim->fetch(PDO::FETCH_ASSOC) ?: ['ts' => 0, 'bonus_opens' => 0];
    $lastTs = (int)($claim['ts'] ?? 0);
    $bonusBefore = max(0, (int)($claim['bonus_opens'] ?? 0));
    $nowTs = time();
    $remaining = max(0, ($lastTs + DAILY_COOLDOWN_SECONDS) - $nowTs);
    if ($remaining > 0 && $bonusBefore <= 0) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'Cadeau journalier pas encore disponible.',
            'can_open' => false,
            'remaining_seconds' => $remaining,
            'next_open_at' => date('c', $lastTs + DAILY_COOLDOWN_SECONDS),
        ]);
        exit();
    }

    $stmtUnits = $pdo->query("SELECT ID_Unit, Name FROM units");
    $units = $stmtUnits->fetchAll(PDO::FETCH_ASSOC);
    if (empty($units)) {
        throw new Exception('Aucune unité disponible pour le pack.');
    }

    // Rareté: 5 chances, 50% de monter d'un palier à chaque appui.
    $rarityTiers = ['commune', 'peu_commun', 'rare', 'epique', 'exotique'];
    $rarityIndex = 0;
    $rollSteps = [];
    for ($i = 0; $i < 5; $i++) {
        $upgraded = false;
        if ($rarityIndex < (count($rarityTiers) - 1)) {
            $upgraded = (random_int(0, 1) === 1);
            if ($upgraded) $rarityIndex++;
        }
        $rollSteps[] = $upgraded;
    }
    $rarity = $rarityTiers[$rarityIndex];

    $rarityConfig = [
        'commune' => ['gold' => [80, 180], 'unit_slots' => 1, 'cards' => [1, 3]],
        'peu_commun' => ['gold' => [120, 240], 'unit_slots' => 1, 'cards' => [2, 4]],
        'rare' => ['gold' => [180, 320], 'unit_slots' => 2, 'cards' => [2, 5]],
        'epique' => ['gold' => [320, 560], 'unit_slots' => 3, 'cards' => [4, 7]],
        'exotique' => ['gold' => [600, 1100], 'unit_slots' => 4, 'cards' => [6, 10]],
    ];
    $cfg = $rarityConfig[$rarity];

    shuffle($units);
    $unitPicks = array_slice($units, 0, min((int)$cfg['unit_slots'], count($units)));

    $goldReward = random_int((int)$cfg['gold'][0], (int)$cfg['gold'][1]);

    $pdo->prepare("UPDATE users SET Gold = Gold + ? WHERE ID_Users = ?")->execute([$goldReward, $user_id]);

    $rewards = [
        ['type' => 'gold', 'amount' => $goldReward],
    ];

    $stmtHas = $pdo->prepare("SELECT 1 FROM player_units WHERE ID_Users = ? AND ID_Unit = ? LIMIT 1");
    $stmtUpd = $pdo->prepare("UPDATE player_units SET Card_Count = Card_Count + ? WHERE ID_Users = ? AND ID_Unit = ?");
    $stmtIns = $pdo->prepare("INSERT INTO player_units (ID_Users, ID_Unit, Level, Card_Count) VALUES (?, ?, 1, ?)");

    foreach ($unitPicks as $u) {
        $minCards = (int)$cfg['cards'][0];
        $maxCards = (int)$cfg['cards'][1];
        $count = random_int($minCards, $maxCards);
        $unitId = (int)($u['ID_Unit'] ?? 0);
        $unitName = (string)($u['Name'] ?? ('Unité #' . $unitId));
        if ($unitId <= 0) continue;

        $stmtHas->execute([$user_id, $unitId]);
        if ($stmtHas->fetchColumn()) {
            $stmtUpd->execute([$count, $user_id, $unitId]);
        } else {
            $stmtIns->execute([$user_id, $unitId, $count]);
        }

        $rewards[] = [
            'type' => 'cards',
            'unit_id' => $unitId,
            'unit_name' => $unitName,
            'count' => $count,
        ];
    }

    if ($bonusBefore > 0) {
        $pdo->prepare("UPDATE user_weekly_pack_claims SET bonus_opens = GREATEST(0, bonus_opens - 1) WHERE user_id = ?")->execute([$user_id]);
    } else {
        $pdo->prepare("UPDATE user_weekly_pack_claims SET last_open_at = NOW() WHERE user_id = ?")->execute([$user_id]);
    }

    $stmtAfter = $pdo->prepare("SELECT COALESCE(bonus_opens, 0) FROM user_weekly_pack_claims WHERE user_id = ?");
    $stmtAfter->execute([$user_id]);
    $bonusAfter = max(0, (int)($stmtAfter->fetchColumn() ?? 0));

    $stmtGold = $pdo->prepare("SELECT Gold FROM users WHERE ID_Users = ?");
    $stmtGold->execute([$user_id]);
    $newGold = (int)($stmtGold->fetchColumn() ?: 0);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'can_open' => ($bonusAfter > 0),
        'remaining_seconds' => ($bonusAfter > 0) ? 0 : DAILY_COOLDOWN_SECONDS,
        'next_open_at' => ($bonusAfter > 0) ? date('c') : date('c', time() + DAILY_COOLDOWN_SECONDS),
        'bonus_opens' => $bonusAfter,
        'rarity' => $rarity,
        'rarity_index' => $rarityIndex,
        'roll_steps' => $rollSteps,
        'rewards' => $rewards,
        'gold' => $newGold,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
