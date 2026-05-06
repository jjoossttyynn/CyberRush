<?php
// En-tete: équiper une légende possédée dans le deck/profil joueur.
session_start();
require_once 'db_connect.php';
require_once 'legend_utils.php';

if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: deck_builder.php');
    exit();
}

$userId = (int)$_SESSION['user_id'];
$legendId = (int)($_POST['legend_id'] ?? 0);
$redirectPage = (string)($_POST['redirect_page'] ?? 'deck_builder.php');
$allowedRedirects = ['deck_builder.php', 'collection.php'];
if (!in_array($redirectPage, $allowedRedirects, true)) {
    $redirectPage = 'deck_builder.php';
}

try {
    if ($legendId > 0) {
        if (!user_owns_legend($pdo, $userId, $legendId)) {
            throw new Exception('Vous ne possédez pas cette légende.');
        }
        $legend = get_legend_row($pdo, $legendId);
        if (!$legend) throw new Exception('Légende introuvable.');
    }

    $pdo->prepare("UPDATE users SET Legend = ? WHERE ID_Users = ?")->execute([$legendId > 0 ? $legendId : null, $userId]);
    header('Location: ' . $redirectPage . '?status=success&message=' . urlencode('Légende équipée.'));
    exit();
} catch (Throwable $e) {
    header('Location: ' . $redirectPage . '?status=error&message=' . urlencode($e->getMessage()));
    exit();
}

