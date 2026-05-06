<?php
// On n'inclut PAS header.php ici car on va redéfinir le style complet
session_start();
require_once 'db_connect.php';
require_once __DIR__ . '/avatar_image_utils.php';

// Vérification session
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
$user_id = $_SESSION['user_id'];
$friendsListAvatarMap = [];

$message = isset($_GET['msg']) ? (string)$_GET['msg'] : '';
$message_type = isset($_GET['type']) ? (string)$_GET['type'] : '';

try {
    // --- GESTION DES ACTIONS ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        
        // Ajouter un ami
        if ($_POST['action'] === 'add_friend') {
            $friend_pseudo = trim($_POST['friend_pseudo']);
            if (empty($friend_pseudo)) throw new Exception("Le pseudo ne peut pas être vide.");
            
            $stmt_friend = $pdo->prepare("SELECT ID_Users FROM users WHERE Pseudo = ?");
            $stmt_friend->execute([$friend_pseudo]);
            $friend_data = $stmt_friend->fetch(PDO::FETCH_ASSOC);

            if (!$friend_data) throw new Exception("Agent introuvable dans la base de données.");
            $friend_id = $friend_data['ID_Users'];

            if ($friend_id == $user_id) throw new Exception("Vous ne pouvez pas vous ajouter vous-même.");
            
            $stmt_check = $pdo->prepare("SELECT * FROM friends WHERE (Sender_ID = ? AND Receiver_ID = ?) OR (Sender_ID = ? AND Receiver_ID = ?)");
            $stmt_check->execute([$user_id, $friend_id, $friend_id, $user_id]);
            if ($stmt_check->fetch()) throw new Exception("Vous êtes déjà connectés ou une requête est en cours.");
            
            $stmt_insert = $pdo->prepare("INSERT INTO friends (Sender_ID, Receiver_ID, Status) VALUES (?, ?, 'Pending')");
            $stmt_insert->execute([$user_id, $friend_id]);
            $message = "Requête de connexion envoyée à " . htmlspecialchars($friend_pseudo) . ".";
            $message_type = 'success';
            header("Location: friends.php?type=success&msg=" . rawurlencode($message));
            exit();
        }

        // Accepter/Refuser
        if (in_array($_POST['action'], ['accept_request', 'decline_request'])) {
            $sender_id = intval($_POST['sender_id']);
            if ($_POST['action'] === 'accept_request') {
                $stmt = $pdo->prepare("UPDATE friends SET Status = 'Accepted' WHERE Sender_ID = ? AND Receiver_ID = ?");
                $msg_text = "Connexion établie !";
            } else {
                $stmt = $pdo->prepare("DELETE FROM friends WHERE Sender_ID = ? AND Receiver_ID = ?");
                $msg_text = "Requête rejetée.";
            }
            $stmt->execute([$sender_id, $user_id]);
            $message = $msg_text;
            $message_type = 'success';
            header("Location: friends.php?type=success&msg=" . rawurlencode($message));
            exit();
        }

        // Supprimer un ami
        if ($_POST['action'] === 'remove_friend') {
            $friend_id = intval($_POST['friend_id'] ?? 0);
            if ($friend_id <= 0) {
                throw new Exception("Ami invalide.");
            }

            $stmt_remove = $pdo->prepare("
                DELETE FROM friends
                WHERE Status = 'Accepted'
                  AND ((Sender_ID = ? AND Receiver_ID = ?) OR (Sender_ID = ? AND Receiver_ID = ?))
            ");
            $stmt_remove->execute([$user_id, $friend_id, $friend_id, $user_id]);

            $message = "Connexion supprimée.";
            $message_type = 'success';
            header("Location: friends.php?type=success&msg=" . rawurlencode($message));
            exit();
        }
    }

    // --- RÉCUPÉRATION DONNÉES ---
    // Demandes reçues
    $stmt_received = $pdo->prepare("SELECT u.Pseudo, u.Avatar, f.Sender_ID FROM friends f JOIN users u ON f.Sender_ID = u.ID_Users WHERE f.Receiver_ID = ? AND f.Status = 'Pending'");
    $stmt_received->execute([$user_id]);
    $received_requests = $stmt_received->fetchAll(PDO::FETCH_ASSOC);

    // Amis
    $stmt_friends = $pdo->prepare("
        SELECT u.ID_Users, u.Pseudo, u.Avatar, (COALESCE(u.Online, 0) = 1) as is_online
        FROM friends f 
        JOIN users u ON u.ID_Users = IF(f.Sender_ID = ?, f.Receiver_ID, f.Sender_ID)
        WHERE (f.Sender_ID = ? OR f.Receiver_ID = ?) AND f.Status = 'Accepted'");
    $stmt_friends->execute([$user_id, $user_id, $user_id]);
    $friends_list = $stmt_friends->fetchAll(PDO::FETCH_ASSOC);

    $avatarIdsFl = [];
    foreach ($friends_list as $f) {
        if (!empty($f['Avatar'])) {
            $avatarIdsFl[] = (int)$f['Avatar'];
        }
    }
    $friendsListAvatarMap = cyberrush_avatar_src_map_by_ids($pdo, $avatarIdsFl);

} catch (Exception $e) {
    $message = $e->getMessage();
    $message_type = 'error';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header("Location: friends.php?type=error&msg=" . rawurlencode($message));
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Centre de Communication - RushData</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { 
            font-family: 'Rajdhani', sans-serif; 
            background: #1e1e2d; color: #fff; margin:0; 
            display: flex; flex-direction: column; min-height: 100vh;
            overflow-x: hidden;
            padding-top: 110px; /* Pour le header fixe */
            padding-bottom: 50px;
        }

        /* VIDÉO DE FOND */
        #background-video {
            position: fixed; right: 0; bottom: 0;
            min-width: 100%; min-height: 100%;
            width: auto; height: auto; z-index: -2;
            object-fit: cover; opacity: 0.3;
        }
        .overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: radial-gradient(circle, rgba(30,30,45,0.7) 0%, rgba(10,10,20,0.95) 100%);
            z-index: -1;
        }

        /* --- HEADER FIXE --- */
        .header { 
            position: fixed; top: 0; left: 0; width: 100%; z-index: 100;
            background: rgba(30, 30, 45, 0.85); padding: 15px 40px; 
            border-bottom: 2px solid #00ff7f; 
            display: flex; align-items: center; justify-content: space-between; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.7); 
            backdrop-filter: blur(15px);
            box-sizing: border-box;
        }
        .header h1 { margin: 0; font-size: 2em; color: #fff; text-transform: uppercase; letter-spacing: 2px; }
        .header h1 span { color: #00ff7f; text-shadow: 0 0 10px rgba(0, 255, 127, 0.5); }
        
        .lobby-btn { 
            text-decoration: none; color: #fff; font-weight: bold; font-size: 1.1em;
            padding: 10px 20px; border: 1px solid #555; border-radius: 8px; 
            background: rgba(255, 255, 255, 0.1); transition: all 0.3s; 
            text-transform: uppercase;
        }
        .lobby-btn:hover { background: rgba(231, 76, 60, 0.2); border-color: #e74c3c; color: #e74c3c; box-shadow: 0 0 15px rgba(231, 76, 60, 0.4); }

        /* CONTAINER PRINCIPAL */
        .main-container {
            max-width: 1100px; margin: 0 auto; width: 95%; position: relative; z-index: 1;
            display: grid; grid-template-columns: 1fr 1fr; gap: 40px;
        }
        @media (max-width: 800px) { .main-container { grid-template-columns: 1fr; } }

        /* --- ALERTES --- */
        .message-box { 
            grid-column: 1 / -1; text-align: center; padding: 15px; 
            margin-bottom: 20px; border-radius: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px;
            animation: slideDown 0.3s ease-out;
        }
        .success { background: rgba(0, 255, 127, 0.1); color: #00ff7f; border: 1px solid #00ff7f; box-shadow: 0 0 15px rgba(0, 255, 127, 0.2); }
        .error { background: rgba(231, 76, 60, 0.1); color: #e74c3c; border: 1px solid #e74c3c; box-shadow: 0 0 15px rgba(231, 76, 60, 0.2); }
        @keyframes slideDown { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }

        /* --- PANNEAUX GLASSMORPHISM --- */
        .panel {
            background: rgba(30, 30, 45, 0.7); backdrop-filter: blur(15px); 
            border: 2px solid rgba(0, 255, 127, 0.3); border-radius: 20px; 
            padding: 30px; box-shadow: inset 0 0 20px rgba(0, 255, 127, 0.05), 0 10px 30px rgba(0,0,0,0.5);
        }
        .panel h2 { color: #00ff7f; margin-top: 0; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 15px; font-size: 1.5em; text-transform: uppercase; letter-spacing: 1px; }

        /* LISTE AMIS */
        .friend-list { list-style: none; padding: 0; margin: 0; }
        .friend-item {
            display: flex; justify-content: space-between; align-items: center;
            background: rgba(0,0,0,0.4); padding: 15px; margin-bottom: 12px;
            border-radius: 12px; transition: 0.3s; border: 1px solid transparent;
        }
        .friend-item:hover { background: rgba(255,255,255,0.05); border-color: #00ff7f; box-shadow: 0 0 15px rgba(0, 255, 127, 0.2); transform: translateY(-2px); }

        .friend-info { display: flex; align-items: center; gap: 15px; }
        .friend-avatar { width: 45px; height: 45px; border-radius: 50%; object-fit: cover; border: 2px solid #00ff7f; box-shadow: 0 0 10px rgba(0, 255, 127, 0.3); }
        .status-dot { width: 12px; height: 12px; border-radius: 50%; display: inline-block; margin-right: 5px; border: 2px solid #1e1e2d; }
        .online { background: #00ff7f; box-shadow: 0 0 8px #00ff7f; }
        .offline { background: #555; }

        /* BOUTONS ACTIONS */
        .action-btn {
            border: none; border-radius: 8px; padding: 8px 15px; cursor: pointer;
            font-weight: bold; font-size: 1em; transition: 0.3s; text-decoration: none; 
            display: inline-flex; justify-content: center; align-items: center; text-transform: uppercase;
        }
        .msg-btn { background: linear-gradient(135deg, #00ff7f, #00b359); color: #1e1e2d; box-shadow: 0 0 10px rgba(0, 255, 127, 0.3); }
        .accept-btn { background: linear-gradient(135deg, #00ff7f, #00b359); color: #1e1e2d; box-shadow: 0 0 10px rgba(0, 255, 127, 0.3); }
        .decline-btn { background: linear-gradient(135deg, #ff4d4d, #c0392b); color: #fff; box-shadow: 0 0 10px rgba(255, 77, 77, 0.3); }
        .remove-btn { background: linear-gradient(135deg, #ff5f6d, #d63031); color: #fff; box-shadow: 0 0 10px rgba(255, 95, 109, 0.3); }
        .action-btn:hover { transform: scale(1.05); filter: brightness(1.2); }

        /* FORMULAIRE AJOUT */
        .add-form { display: flex; gap: 15px; margin-top: 25px; }
        .add-input {
            flex: 1; padding: 15px; border-radius: 10px; border: 1px solid #00ff7f;
            background: rgba(20, 20, 30, 0.8); color: #fff; font-family: 'Rajdhani', sans-serif; font-size: 1.1em;
            transition: 0.3s; outline: none;
        }
        .add-input:focus { box-shadow: 0 0 15px rgba(0, 255, 127, 0.4); background: rgba(30, 30, 45, 0.9); }
        .add-btn {
            background: linear-gradient(135deg, #ffcc00, #ff9900); color: #1e1e2d;
            border: none; padding: 0 25px; border-radius: 10px; font-weight: bold; cursor: pointer;
            font-family: 'Rajdhani', sans-serif; font-size: 1.1em; transition: 0.3s; text-transform: uppercase;
            box-shadow: 0 0 15px rgba(255, 204, 0, 0.4);
        }
        .add-btn:hover { transform: scale(1.05); box-shadow: 0 0 20px rgba(255, 204, 0, 0.6); filter: brightness(1.1); }

        /* GAMEPAD */
        .navigable.focused { outline: none; box-shadow: 0 0 0 3px #ffcc00, 0 0 20px #ffcc00; transform: scale(1.05); z-index: 5; border-radius: 10px; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="header">
        <h1>Réseau <span>Agents</span></h1>
        <a href="game_lobby.php" class="lobby-btn navigable">⬅ RETOUR LOBBY</a>
    </div>

    <div class="main-container">
        
        <?php if ($message): ?>
            <div class="message-box <?= htmlspecialchars($message_type) ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="panel">
            <h2>Mes Agents Connectés</h2>
            <div class="friend-list">
                <?php if (empty($friends_list)): ?>
                    <p style="color:#aaa; text-align:center; font-style: italic;">Aucune connexion active sur le réseau.</p>
                <?php else: foreach ($friends_list as $friend): 
                    $avatar = !empty($friend['Avatar'])
                        ? cyberrush_avatar_src_lookup($friendsListAvatarMap, $friend['Avatar'])
                        : ('https://placehold.co/100x100/333/fff?text=' . strtoupper(substr($friend['Pseudo'], 0, 1)));
                ?>
                    <div class="friend-item navigable">
                        <div class="friend-info">
                            <img src="<?= htmlspecialchars($avatar) ?>" class="friend-avatar">
                            <div>
                                <div style="font-weight:bold; font-size:1.2em; color:#fff; text-transform: uppercase; letter-spacing: 1px;"><?= htmlspecialchars($friend['Pseudo']) ?></div>
                                <div style="font-size:0.9em; color:#ccc; display: flex; align-items: center; margin-top: 2px;">
                                    <span class="status-dot <?= $friend['is_online'] ? 'online' : 'offline' ?>"></span>
                                    <?= $friend['is_online'] ? 'Signal Actif' : 'Signal Perdu' ?>
                                </div>
                            </div>
                        </div>
                        <div style="display:flex; gap:10px;">
                            <a href="chat.php?friend_id=<?= $friend['ID_Users'] ?>" class="action-btn msg-btn navigable" title="Ouvrir le canal de communication">✉ CHAT</a>
                            <form action="friends.php" method="post" style="display:inline;">
                                <input type="hidden" name="action" value="remove_friend">
                                <input type="hidden" name="friend_id" value="<?= (int)$friend['ID_Users'] ?>">
                                <button type="submit" class="action-btn remove-btn navigable" title="Supprimer cet ami" onclick="return confirm('Supprimer cette connexion ?');">🗑</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <div class="panel" style="border-color: rgba(255, 153, 0, 0.3);">
            <h2 style="color: #ff9900;">Requêtes en Attente</h2>
            <div class="friend-list">
                <?php if (empty($received_requests)): ?>
                    <p style="color:#aaa; text-align:center; font-style: italic;">Aucun signal entrant.</p>
                <?php else: foreach ($received_requests as $req): ?>
                    <div class="friend-item">
                        <span style="font-weight:bold; color:#ff9900; font-size: 1.1em; text-transform: uppercase; letter-spacing: 1px;"><?= htmlspecialchars($req['Pseudo']) ?></span>
                        <div style="display: flex; gap: 10px;">
                            <form action="friends.php" method="post" style="display:inline;">
                                <input type="hidden" name="action" value="accept_request">
                                <input type="hidden" name="sender_id" value="<?= $req['Sender_ID'] ?>">
                                <button type="submit" class="action-btn accept-btn navigable" title="Accepter la connexion">✔</button>
                            </form>
                            <form action="friends.php" method="post" style="display:inline;">
                                <input type="hidden" name="action" value="decline_request">
                                <input type="hidden" name="sender_id" value="<?= $req['Sender_ID'] ?>">
                                <button type="submit" class="action-btn decline-btn navigable" title="Rejeter le signal">✖</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <h2 style="margin-top:40px; color: #fff;">Ajouter un Agent</h2>
            <form action="friends.php" method="post" class="add-form">
                <input type="hidden" name="action" value="add_friend">
                <input type="text" name="friend_pseudo" class="add-input navigable" placeholder="Identifiant cible..." required>
                <button type="submit" class="add-btn navigable">CONNECTER</button>
            </form>
        </div>

    </div>

    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>
    <script>
        // Auto-refresh doux pour refléter acceptation/suppression en temps réel.
        (function () {
            const AUTO_REFRESH_MS = 5000;
            let isSubmitting = false;
            document.querySelectorAll('form').forEach((form) => {
                form.addEventListener('submit', () => { isSubmitting = true; });
            });

            setInterval(() => {
                if (isSubmitting || document.hidden) return;
                const active = document.activeElement;
                const isTyping = active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA');
                if (!isTyping) {
                    window.location.reload();
                }
            }, AUTO_REFRESH_MS);
        })();
    </script>
</body>
</html>