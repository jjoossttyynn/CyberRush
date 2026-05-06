<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION['user_id'];
$message = isset($_GET['msg']) ? (string)$_GET['msg'] : '';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove_friend') {
        $friendId = intval($_POST['friend_id'] ?? 0);
        if ($friendId > 0) {
            $stmtDel = $pdo->prepare("
                DELETE FROM friends
                WHERE Status = 'Accepted'
                  AND ((Sender_ID = ? AND Receiver_ID = ?) OR (Sender_ID = ? AND Receiver_ID = ?))
            ");
            $stmtDel->execute([$userId, $friendId, $friendId, $userId]);
        }
        header('Location: friends_list.php?msg=' . rawurlencode('Ami supprimé.'));
        exit;
    }

    // Récupère les amis et calcule le statut en ligne à la volée
    $stmt = $pdo->prepare("
        SELECT 
            u.ID_Users, 
            u.Pseudo,
            (u.last_activity > DATE_SUB(NOW(), INTERVAL 30 SECOND)) as is_online
        FROM friends f
        JOIN users u ON (u.ID_Users = f.Sender_ID OR u.ID_Users = f.Receiver_ID)
        WHERE (f.Sender_ID = :id OR f.Receiver_ID = :id)
        AND f.Status = 'Accepted'
        AND u.ID_Users != :id
    ");
    $stmt->execute(['id' => $userId]);
    $friends = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erreur SQL : " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Mes Amis</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #1e1e2d;
            color: #fff;
            margin: 0;
            padding: 20px;
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
        }
        h2 {
            display: inline-block;
            color: #ff9900;
        }
        .back-link {
            display: block;
            margin-top: 10px;
            color: #ccc;
            text-decoration: none;
        }
        table {
            width: 80%;
            max-width: 700px;
            margin: 20px auto;
            border-collapse: collapse;
            background: #2a2a3e;
            border-radius: 10px;
            overflow: hidden;
        }
        th, td {
            padding: 15px;
            text-align: center;
        }
        th {
            background: #3c3c5a;
            color: #00ff7f;
        }
        tr:nth-child(even) {
            background: #35354a;
        }
        .online {
            color: #00ff7f;
            font-weight: bold;
        }
        .offline {
            color: #ff4d4d;
            font-weight: bold;
        }
        .action-link {
            padding: 8px 15px;
            background: #ff9900;
            color: #1e1e2d;
            text-decoration: none;
            border-radius: 5px;
            font-weight: bold;
        }
        .remove-btn {
            padding: 8px 15px;
            background: #e74c3c;
            color: #fff;
            border: none;
            border-radius: 5px;
            font-weight: bold;
            cursor: pointer;
        }
        .remove-btn:hover { background: #c0392b; }
        .actions { display: flex; gap: 8px; justify-content: center; }
        .message {
            width: 80%;
            max-width: 700px;
            margin: 0 auto 10px auto;
            background: #2d6a4f;
            color: #fff;
            padding: 10px;
            border-radius: 8px;
            text-align: center;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <div class="header">
        <h2>👥 Mes Amis</h2>
        <a href="game_lobby.php" class="back-link">Retour au Lobby</a>
    </div>
    <?php if ($message): ?>
        <div class="message"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if (count($friends) > 0): ?>
        <table>
            <thead>
                <tr>
                    <th>Pseudo</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($friends as $friend): ?>
                    <tr>
                        <td><?= htmlspecialchars($friend['Pseudo']) ?></td>
                        <td class="<?= $friend['is_online'] ? 'online' : 'offline' ?>">
                            <?= $friend['is_online'] ? 'En ligne 🟢' : 'Hors ligne 🔴' ?>
                        </td>
                        <td>
                            <div class="actions">
                                <a href="chat.php?friend_id=<?= $friend['ID_Users'] ?>" class="action-link">Message</a>
                                <form method="post" action="friends_list.php" style="margin:0;">
                                    <input type="hidden" name="action" value="remove_friend">
                                    <input type="hidden" name="friend_id" value="<?= (int)$friend['ID_Users'] ?>">
                                    <button type="submit" class="remove-btn" onclick="return confirm('Supprimer cet ami ?');">Supprimer</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p style="text-align:center;">Vous n’avez pas encore d’amis acceptés 🥲</p>
    <?php endif; ?>
</body>
</html>