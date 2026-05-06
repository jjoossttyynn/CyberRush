<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

try {
    // On récupère les amis en ligne avec le pseudo correct
    $stmt = $pdo->prepare("
        SELECT u.ID_Users, u.Pseudo, u.online, a.Image_Path
        FROM friends f
        JOIN users u ON (u.ID_Users = f.ID_Users1 OR u.ID_Users = f.ID_Users2)
        LEFT JOIN avatars a ON u.Avatar = a.ID_Avatar
        WHERE (f.ID_Users1 = :user_id OR f.ID_Users2 = :user_id)
        AND u.ID_Users != :user_id
        AND u.online = 1
    ");
    $stmt->execute(['user_id' => $user_id]);
    $friends = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erreur lors de la récupération des amis : " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Choisir un ami</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #121212;
            color: white;
            text-align: center;
            margin: 0;
            padding: 0;
        }
        .container {
            margin: 50px auto;
            max-width: 600px;
            background: #1e1e1e;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 0 12px rgba(0,0,0,0.7);
        }
        h1 {
            margin-bottom: 20px;
        }
        .friend {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #2a2a2a;
            padding: 10px;
            margin: 10px 0;
            border-radius: 8px;
        }
        .friend img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 10px;
        }
        .friend-info {
            display: flex;
            align-items: center;
            flex: 1;
        }
        .friend button {
            background: #4CAF50;
            border: none;
            padding: 8px 14px;
            border-radius: 6px;
            cursor: pointer;
            color: white;
            font-weight: bold;
        }
        .friend button:hover {
            background: #45a049;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <div class="container">
        <h1>Inviter un ami en ligne</h1>

        <?php if (count($friends) > 0): ?>
            <?php foreach ($friends as $friend): ?>
                <div class="friend">
                    <div class="friend-info">
                        <img src="<?= htmlspecialchars($friend['Image_Path'] ?? 'default.png') ?>" alt="Avatar">
                        <span><?= htmlspecialchars($friend['Pseudo']) ?></span>
                    </div>
                    <form method="POST" action="start_game.php">
                        <input type="hidden" name="friend_id" value="<?= $friend['ID_Users'] ?>">
                        <button type="submit">Inviter</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p>Aucun ami en ligne pour le moment.</p>
        <?php endif; ?>
    </div>
</body>
</html>
