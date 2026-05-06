<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once __DIR__ . '/avatar_image_utils.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];

// Amis invitables : statut « en ligne » = colonne Online (last_activity seule était trop stricte).
$stmt = $pdo->prepare("
    SELECT u.ID_Users, u.Pseudo, u.Avatar
    FROM friends f
    JOIN users u ON (u.ID_Users = f.Sender_ID OR u.ID_Users = f.Receiver_ID)
    WHERE (f.Sender_ID = ? OR f.Receiver_ID = ?)
    AND f.Status = 'Accepted' AND u.ID_Users != ?
    AND COALESCE(u.Online, 0) = 1
");
$stmt->execute([$user_id, $user_id, $user_id]);
$online_friends = $stmt->fetchAll(PDO::FETCH_ASSOC);

$inviteAvatarIds = [];
foreach ($online_friends as $of) {
    if (!empty($of['Avatar'])) {
        $inviteAvatarIds[] = (int)$of['Avatar'];
    }
}
$inviteAvatarMap = cyberrush_avatar_src_map_by_ids($pdo, $inviteAvatarIds);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Inviter un ami</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body {
            font-family: 'Rajdhani', sans-serif;
            background: #1e1e2d;
            color: #ffffff;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            overflow-x: hidden;
        }

        /* VIDÉO DE FOND */
        #background-video {
            position: fixed; right: 0; bottom: 0;
            min-width: 100%; min-height: 100%;
            width: auto; height: auto; z-index: -2;
            object-fit: cover; opacity: 0.5;
        }
        .overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: radial-gradient(circle, rgba(30,30,45,0.6) 0%, rgba(10,10,20,0.95) 100%);
            z-index: -1;
        }

        /* CONTENEUR PRINCIPAL */
        .container {
            background: rgba(42, 42, 62, 0.85);
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 0 40px rgba(0, 0, 0, 0.6);
            width: 90%;
            max-width: 600px;
            text-align: center;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            animation: slideUp 0.6s ease-out;
        }

        @keyframes slideUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        h2 {
            font-size: 2em;
            color: #ff9900;
            margin-bottom: 30px;
            text-transform: uppercase;
            letter-spacing: 2px;
            text-shadow: 0 0 10px rgba(255, 153, 0, 0.5);
        }

        /* LISTE DES AMIS */
        .friend-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
            max-height: 400px;
            overflow-y: auto;
            padding-right: 10px;
        }

        /* Scrollbar custom */
        .friend-list::-webkit-scrollbar { width: 8px; }
        .friend-list::-webkit-scrollbar-thumb { background: #4a4a6a; border-radius: 4px; }

        .friend-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: rgba(60, 60, 80, 0.6);
            padding: 15px;
            border-radius: 12px;
            border: 1px solid rgba(255,255,255,0.1);
            transition: all 0.2s;
        }
        .friend-item:hover {
            background: rgba(80, 80, 100, 0.8);
            border-color: #00ff7f;
            transform: translateX(5px);
        }

        .friend-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .friend-avatar {
            width: 50px; height: 50px;
            border-radius: 50%;
            border: 2px solid #00ff7f;
            object-fit: cover;
            box-shadow: 0 0 10px rgba(0, 255, 127, 0.3);
        }

        .friend-name {
            font-size: 1.2em;
            font-weight: bold;
            color: #fff;
        }

        .status-badge {
            font-size: 0.8em;
            color: #00ff7f;
            display: flex; align-items: center; gap: 5px;
        }
        .status-dot {
            width: 8px; height: 8px; background: #00ff7f; border-radius: 50%;
            box-shadow: 0 0 5px #00ff7f;
        }

        /* BOUTON INVITER */
        button {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            background: linear-gradient(90deg, #00ff7f, #00cc66);
            color: #1e1e2d;
            font-size: 1em;
            font-weight: bold;
            cursor: pointer;
            text-transform: uppercase;
            font-family: 'Rajdhani', sans-serif;
            transition: all 0.2s;
        }
        button:hover {
            transform: scale(1.05);
            box-shadow: 0 0 15px rgba(0, 255, 127, 0.5);
        }

        .empty-message {
            color: #aaa;
            font-style: italic;
            padding: 20px;
        }
        .back-link { 
            display: inline-block;
            margin-top: 30px;
            color: #aaa;
            text-decoration: none;
            font-weight: bold;
            font-size: 1.1em;
            transition: color 0.2s;
            border: 1px solid rgba(255,255,255,0.2);
            padding: 10px 20px;
            border-radius: 20px;
        }
        .back-link:hover {
            color: #fff;
            border-color: #fff;
            background: rgba(255,255,255,0.1);
        }

        /* Gamepad Focus */
        .navigable.focused {
            outline: none;
            box-shadow: 0 0 0 3px #ffcc00, 0 0 20px #ffcc00;
            z-index: 10;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="container">
        <h2>Lancer un Duel</h2>
        
        <div class="friend-list">
            <?php if (count($online_friends) > 0): ?>
                <?php foreach ($online_friends as $friend): 
                    $avatar = !empty($friend['Avatar'])
                        ? cyberrush_avatar_src_lookup($inviteAvatarMap, $friend['Avatar'])
                        : 'https://placehold.co/50x50/333/fff?text=?';
                ?>
                    <div class="friend-item">
                        <div class="friend-info">
                            <img src="<?= htmlspecialchars($avatar) ?>" class="friend-avatar" alt="Avatar">
                            <div>
                                <div class="friend-name"><?= htmlspecialchars($friend['Pseudo']) ?></div>
                                <div class="status-badge"><span class="status-dot"></span> En ligne</div>
                            </div>
                        </div>
                        
                        <form action="create_game_invite.php" method="post" style="margin:0;">
                            <input type="hidden" name="friend_id" value="<?= $friend['ID_Users'] ?>">
                            <button type="submit" class="navigable">DÉFIER</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-message">
                    <p>Aucun agent disponible pour le moment.</p>
                    <p>Revenez plus tard ou lancez une partie aléatoire.</p>
                </div>
            <?php endif; ?>
        </div>

        <a href="choose_opponent.php" class="back-link navigable">⬅ Retour</a>
    </div>

    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>
</body>
</html>