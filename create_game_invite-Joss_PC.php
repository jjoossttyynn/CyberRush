<?php
// En-tete: fichier PHP du projet CyberRush.
require_once __DIR__ . '/db_connect.php';

if (!isset($_SESSION['user_id']) || !isset($_POST['friend_id'])) {
    header("Location: game_lobby.php");
    exit();
}

$player1_id = $_SESSION['user_id'];
$player2_id = (int)$_POST['friend_id'];

if ($player2_id <= 0 || $player2_id === $player1_id) {
    header('Location: invite_friend.php');
    exit();
}

// Ami accepté et marqué en ligne (même règle que invite_friend.php).
$stmt_ok = $pdo->prepare("
    SELECT COALESCE(u.Online, 0) AS online_flag
    FROM users u
    INNER JOIN friends f ON (
        (f.Sender_ID = :uid_sender AND f.Receiver_ID = u.ID_Users)
        OR (f.Receiver_ID = :uid_receiver AND f.Sender_ID = u.ID_Users)
    )
    WHERE u.ID_Users = :friend AND f.Status = 'Accepted'
    LIMIT 1
");
$stmt_ok->execute([
    'uid_sender' => $player1_id,
    'uid_receiver' => $player1_id,
    'friend' => $player2_id,
]);
$friend_row = $stmt_ok->fetch(PDO::FETCH_ASSOC);
if (!$friend_row || (int)$friend_row['online_flag'] !== 1) {
    header('Location: invite_friend.php');
    exit();
}

try {
    // 1. Créer une nouvelle session de jeu avec le statut "Waiting"
    $stmt_game = $pdo->prepare("
        INSERT INTO game_sessions (Player1_ID, Player1_Legend, Player2_Legend, Player1_Ready, Player2_Ready, Status)
        SELECT ID_Users, Legend, 0, CASE WHEN Legend > 0 THEN 1 ELSE 0 END, 0, 'Waiting'
        FROM users
        WHERE ID_Users = ?
    ");
    $stmt_game->execute([$player1_id]);
    $game_id = $pdo->lastInsertId();

    // 2. Créer une invitation pour l'ami
    $stmt_invite = $pdo->prepare("INSERT INTO game_invitations (Sender_ID, Receiver_ID, ID_Game) VALUES (?, ?, ?)");
    $stmt_invite->execute([$player1_id, $player2_id, $game_id]);

    // 3. Rediriger le créateur vers le lobby d'attente
    header("Location: waiting_lobby.php?game_id=" . $game_id);
    exit();

} catch (PDOException $e) {
    die("Erreur lors de la création de la partie : " . $e->getMessage());
}