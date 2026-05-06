<?php
// En-tete: achat d'une légende (5000 Gold, unique).
session_start();
require_once 'db_connect.php';
require_once 'legend_utils.php';

if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: shop.php');
    exit();
}

$userId = (int)$_SESSION['user_id'];
$legendId = (int)($_POST['legend_id'] ?? 0);
if ($legendId <= 0) {
    header('Location: shop.php?status=error&message=' . urlencode('Légende invalide.'));
    exit();
}

try {
    $legend = get_legend_row($pdo, $legendId);
    if (!$legend) {
        throw new Exception('Légende introuvable.');
    }
    if (user_owns_legend($pdo, $userId, $legendId)) {
        throw new Exception('Légende déjà possédée.');
    }

    $price = 5000;
    $pdo->beginTransaction();

    $stmtGold = $pdo->prepare("SELECT Gold FROM users WHERE ID_Users = ? FOR UPDATE");
    $stmtGold->execute([$userId]);
    $gold = (int)$stmtGold->fetchColumn();
    if ($gold < $price) {
        throw new Exception('Pas assez de Gold (5000 requis).');
    }

    $pdo->prepare("UPDATE users SET Gold = Gold - ? WHERE ID_Users = ?")->execute([$price, $userId]);
    $pdo->prepare("INSERT INTO player_legends (ID_Users, ID_Legend) VALUES (?, ?)")->execute([$userId, $legendId]);

    $pdo->commit();
    header('Location: shop.php?status=success&message=' . urlencode('Légende achetée.'));
    exit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    header('Location: shop.php?status=error&message=' . urlencode($e->getMessage()));
    exit();
}

