<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non connecté']);
    exit();
}

$user_id = $_SESSION['user_id'];
$unit_id = isset($_POST['unit_id']) ? intval($_POST['unit_id']) : 0;
$action = isset($_POST['action']) ? $_POST['action'] : '';
define('DECK_SIZE', 8);

if ($action === 'set_base_deck') {
    // traité plus bas
} elseif (empty($unit_id) || !in_array($action, ['add', 'remove'], true)) {
    echo json_encode(['success' => false, 'message' => 'Action invalide']);
    exit();
}

try {
    $pdo->beginTransaction();

    if ($action === 'set_base_deck') {
        $defaultPath = __DIR__ . '/default_deck_units.php';
        if (!is_readable($defaultPath)) {
            throw new Exception('Configuration du deck de base introuvable.');
        }
        $defaultIds = require $defaultPath;
        if (!is_array($defaultIds)) {
            throw new Exception('Configuration du deck de base invalide.');
        }
        $defaultIds = array_values(array_unique(array_map('intval', $defaultIds)));
        $defaultIds = array_slice($defaultIds, 0, DECK_SIZE);

        $pdo->prepare("DELETE FROM user_deck WHERE ID_Users = ?")->execute([$user_id]);
        $stmtOwn = $pdo->prepare("SELECT 1 FROM player_units WHERE ID_Users = ? AND ID_Unit = ? LIMIT 1");
        $stmtIns = $pdo->prepare("INSERT INTO user_deck (ID_Users, ID_Unit, Deck_Slot) VALUES (?, ?, ?)");
        $slot = 1;
        foreach ($defaultIds as $uid) {
            if ($uid <= 0 || $slot > DECK_SIZE) {
                continue;
            }
            $stmtOwn->execute([$user_id, $uid]);
            if (!$stmtOwn->fetch()) {
                continue;
            }
            $stmtIns->execute([$user_id, $uid, $slot]);
            $slot++;
        }
        $placed = $slot - 1;
        if ($placed === 0) {
            throw new Exception('Aucune carte du deck de base n’est dans votre collection.');
        }

        $stmtDeckCount = $pdo->prepare("SELECT COUNT(*) FROM user_deck WHERE ID_Users = ?");
        $stmtDeckCount->execute([$user_id]);
        $deckCount = (int)$stmtDeckCount->fetchColumn();
        if ($deckCount >= DECK_SIZE) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS user_badges (
                    user_id INT NOT NULL,
                    badge_key VARCHAR(64) NOT NULL,
                    awarded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (user_id, badge_key)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
            $stmtBadge = $pdo->prepare("
                INSERT INTO user_badges (user_id, badge_key)
                VALUES (?, 'deck_complete')
                ON DUPLICATE KEY UPDATE badge_key = badge_key
            ");
            $stmtBadge->execute([$user_id]);
        }

        $pdo->commit();
        $payload = ['success' => true];
        if ($placed < DECK_SIZE) {
            $payload['message'] = "Deck de base appliqué ($placed/" . DECK_SIZE . " — certaines cartes par défaut ne sont pas possédées).";
        }
        echo json_encode($payload);
        exit();

    } elseif ($action === 'add') {
        // 1. Vérifier si le deck n'est pas plein
        $stmt = $pdo->prepare("SELECT count(*) FROM user_deck WHERE ID_Users = ?");
        $stmt->execute([$user_id]);
        if ($stmt->fetchColumn() >= DECK_SIZE) {
            throw new Exception("Votre deck est déjà plein !");
        }

        // 2. Vérifier si l'unité n'est pas déjà dans le deck
        $stmt = $pdo->prepare("SELECT count(*) FROM user_deck WHERE ID_Users = ? AND ID_Unit = ?");
        $stmt->execute([$user_id, $unit_id]);
        if ($stmt->fetchColumn() > 0) {
            throw new Exception("Cette unité est déjà dans votre deck.");
        }

        // 3. Trouver le premier slot libre
        $stmt = $pdo->prepare("SELECT Deck_Slot FROM user_deck WHERE ID_Users = ?");
        $stmt->execute([$user_id]);
        $used_slots = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $next_slot = 1;
        while (in_array($next_slot, $used_slots)) {
            $next_slot++;
        }

        // 4. Ajouter l'unité
        $stmt = $pdo->prepare("INSERT INTO user_deck (ID_Users, ID_Unit, Deck_Slot) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $unit_id, $next_slot]);

        // Badge: deck complet
        $stmtDeckCount = $pdo->prepare("SELECT COUNT(*) FROM user_deck WHERE ID_Users = ?");
        $stmtDeckCount->execute([$user_id]);
        $deckCount = (int)$stmtDeckCount->fetchColumn();
        if ($deckCount >= DECK_SIZE) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS user_badges (
                    user_id INT NOT NULL,
                    badge_key VARCHAR(64) NOT NULL,
                    awarded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (user_id, badge_key)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
            $stmtBadge = $pdo->prepare("
                INSERT INTO user_badges (user_id, badge_key)
                VALUES (?, 'deck_complete')
                ON DUPLICATE KEY UPDATE badge_key = badge_key
            ");
            $stmtBadge->execute([$user_id]);
        }

    } elseif ($action === 'remove') {
        // Supprimer l'unité du deck
        $stmt = $pdo->prepare("DELETE FROM user_deck WHERE ID_Users = ? AND ID_Unit = ?");
        $stmt->execute([$user_id, $unit_id]);
    }
    
    $pdo->commit();
    echo json_encode(['success' => true]);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>