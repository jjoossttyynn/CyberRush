<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_GET['game_id'])) {
    echo json_encode(['success' => false]);
    exit();
}

$game_id = intval($_GET['game_id']);
$stmt = $pdo->prepare("SELECT Player2_ID, Status FROM game_sessions WHERE ID_Game = ?");
$stmt->execute([$game_id]);
$game = $stmt->fetch(PDO::FETCH_ASSOC);

$p2_pseudo = null;
$p2_avatar = null;

if ($game && $game['Player2_ID']) {
    // On récupère le Pseudo et l'ID d'avatar du Joueur 2
    $stmtP2 = $pdo->prepare("SELECT Pseudo, Avatar FROM users WHERE ID_Users = ?");
    $stmtP2->execute([$game['Player2_ID']]);
    $p2_data = $stmtP2->fetch(PDO::FETCH_ASSOC);

    if ($p2_data) {
        $p2_pseudo = $p2_data['Pseudo'];
        $p2_avatar = !empty($p2_data['Avatar'])
            ? ('avatar_image.php?id=' . urlencode((string)$p2_data['Avatar']))
            : null;
    }
}

// On renvoie toutes les infos au JavaScript, y compris l'avatar
echo json_encode([
    'success' => true,
    'p2_pseudo' => $p2_pseudo,
    'p2_avatar' => $p2_avatar,
    'game_status' => $game ? $game['Status'] : 'Finished'
]);
?>