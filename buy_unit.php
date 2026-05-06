<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SERVER["REQUEST_METHOD"] != "POST") {
    header("Location: shop.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$unit_id = intval($_POST['unit_id']);
$unit_price = intval($_POST['unit_price']);

$redirect_page = $_POST['redirect_page'] ?? 'shop.php';
$allowed_pages = ['shop.php', 'upgrade.php'];
if (!in_array($redirect_page, $allowed_pages)) {
    $redirect_page = 'shop.php';
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT Gold FROM users WHERE ID_Users = ? FOR UPDATE");
    $stmt->execute([$user_id]);
    $user_gold = $stmt->fetchColumn();

    // Badge: première acquisition (avant le traitement)
    $stmtBefore = $pdo->prepare("SELECT COALESCE(SUM(Card_Count), 0) FROM player_units WHERE ID_Users = ?");
    $stmtBefore->execute([$user_id]);
    $cardsBefore = (int)$stmtBefore->fetchColumn();

    if ($user_gold < $unit_price) {
        throw new Exception("Vous n'avez pas assez d'or !");
    }

    $stmt = $pdo->prepare("UPDATE users SET Gold = Gold - ? WHERE ID_Users = ?");
    $stmt->execute([$unit_price, $user_id]);

    // MODIFICATION ICI : On remplace "SELECT ID" par "SELECT 1"
    // Cela vérifie simplement si une ligne existe, sans se soucier du nom des colonnes.
    $stmt = $pdo->prepare("SELECT 1 FROM player_units WHERE ID_Users = ? AND ID_Unit = ?");
    $stmt->execute([$user_id, $unit_id]);
    
    if ($stmt->fetch()) {
        // Le joueur possède déjà la carte : on ajoute un exemplaire
        $stmt_update = $pdo->prepare("UPDATE player_units SET Card_Count = Card_Count + 1 WHERE ID_Users = ? AND ID_Unit = ?");
        $stmt_update->execute([$user_id, $unit_id]);
    } else {
        // Le joueur ne possède pas la carte : on l'insère
        $stmt_insert = $pdo->prepare("INSERT INTO player_units (ID_Users, ID_Unit, Level, Card_Count) VALUES (?, ?, 1, 1)");
        $stmt_insert->execute([$user_id, $unit_id]);
    }

    // Badge: première acquisition (après le traitement)
    $stmtAfter = $pdo->prepare("SELECT COALESCE(SUM(Card_Count), 0) FROM player_units WHERE ID_Users = ?");
    $stmtAfter->execute([$user_id]);
    $cardsAfter = (int)$stmtAfter->fetchColumn();

    if ($cardsBefore === 0 && $cardsAfter > 0) {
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
            VALUES (?, 'first_purchase')
            ON DUPLICATE KEY UPDATE badge_key = badge_key
        ");
        $stmtBadge->execute([$user_id]);
    }

    $pdo->commit();
    header("Location: " . $redirect_page . "?status=success&message=Achat réussi !");
    exit();

} catch (Exception $e) {
    $pdo->rollBack();
    header("Location: " . $redirect_page . "?status=error&message=" . urlencode($e->getMessage()));
    exit();
}
?>