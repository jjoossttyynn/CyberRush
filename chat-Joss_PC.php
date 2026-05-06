<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once __DIR__ . '/avatar_image_utils.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$friend_id = isset($_GET['friend_id']) ? intval($_GET['friend_id']) : 0;

if (!$friend_id) { die("Aucun ami sélectionné."); }

$stmt = $pdo->prepare("SELECT * FROM friends WHERE Status = 'Accepted' AND ((Sender_ID = ? AND Receiver_ID = ?) OR (Sender_ID = ? AND Receiver_ID = ?))");
$stmt->execute([$user_id, $friend_id, $friend_id, $user_id]);
if ($stmt->rowCount() == 0) { die("Vous n'êtes pas ami avec cette personne."); }

// Récupération infos ami
$stmt_friend = $pdo->prepare("SELECT u.Pseudo, u.last_activity, u.Avatar, u.Online FROM users u WHERE u.ID_Users = ?");
$stmt_friend->execute([$friend_id]);
$friend = $stmt_friend->fetch(PDO::FETCH_ASSOC);

$friend_avatar = !empty($friend['Avatar'])
    ? cyberrush_avatar_src_lookup(cyberrush_avatar_src_map_by_ids($pdo, [(int)$friend['Avatar']]), $friend['Avatar'])
    : ('https://placehold.co/100x100/333/fff?text=' . strtoupper(substr($friend['Pseudo'], 0, 1)));
$is_online = ((int)($friend['Online'] ?? 0)) === 1;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Chat avec <?= htmlspecialchars($friend['Pseudo']) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        /* --- STYLES GLOBAUX --- */
        body { 
            margin: 0; font-family: 'Rajdhani', sans-serif; 
            background: #1e1e2d; color: #fff; overflow: hidden; 
            display: flex; justify-content: center; align-items: center; height: 100vh; 
        }
        
        #background-video { position: fixed; right: 0; bottom: 0; min-width: 100%; min-height: 100%; width: auto; height: auto; z-index: -2; object-fit: cover; opacity: 0.3; }
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: radial-gradient(circle, rgba(30,30,45,0.7) 0%, rgba(10,10,20,0.95) 100%); z-index: -1; }

        /* --- CONTENEUR DU CHAT --- */
        .chat-container {
            width: 90%;
            max-width: 1000px;
            height: 85vh;
            background: rgba(30, 30, 45, 0.85);
            backdrop-filter: blur(15px);
            border: 2px solid #00ff7f;
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0,0,0,0.8), inset 0 0 20px rgba(0, 255, 127, 0.1);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            position: relative;
        }

        /* --- HEADER DU CHAT --- */
        .chat-header {
            padding: 20px 30px;
            border-bottom: 2px solid rgba(0, 255, 127, 0.3);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: rgba(0, 0, 0, 0.4);
        }

        .contact-info { display: flex; align-items: center; gap: 15px; }
        .contact-avatar-wrapper { position: relative; }
        .contact-avatar {
            width: 60px; height: 60px; border-radius: 50%; object-fit: cover;
            border: 2px solid <?= $is_online ? '#00ff7f' : '#888' ?>;
            box-shadow: 0 0 10px <?= $is_online ? 'rgba(0, 255, 127, 0.5)' : 'transparent' ?>;
        }

        .status-dot {
            position: absolute; bottom: 2px; right: 2px; width: 14px; height: 14px; border-radius: 50%;
            background-color: <?= $is_online ? '#00ff7f' : '#888' ?>;
            border: 2px solid #1e1e2d;
            box-shadow: 0 0 8px <?= $is_online ? '#00ff7f' : 'transparent' ?>;
        }

        .contact-name { font-size: 1.8em; font-weight: bold; color: #fff; text-transform: uppercase; letter-spacing: 1px; margin: 0; }
        .contact-status-text { font-size: 1em; color: <?= $is_online ? '#00ff7f' : '#aaa' ?>; margin: 0; }

        .btn-retour {
            padding: 10px 25px; font-family: 'Rajdhani'; font-size: 1.1em; font-weight: bold; color: #e74c3c;
            background: rgba(231, 76, 60, 0.1); border: 1px solid #e74c3c; border-radius: 20px;
            text-decoration: none; transition: 0.3s; text-transform: uppercase;
        }
        .btn-retour:hover { background: rgba(231, 76, 60, 0.3); box-shadow: 0 0 15px rgba(231, 76, 60, 0.4); }

        /* --- ZONE DES MESSAGES --- */
        .chat-messages-area {
            flex: 1; padding: 30px; overflow-y: auto;
            display: flex; flex-direction: column-reverse; /* Comme dans ton ancien code, pour que les nouveaux messages s'empilent en bas */
            gap: 15px;
        }

        .chat-messages-area::-webkit-scrollbar { width: 8px; }
        .chat-messages-area::-webkit-scrollbar-track { background: rgba(0,0,0,0.2); }
        .chat-messages-area::-webkit-scrollbar-thumb { background: #00ff7f; border-radius: 4px; }

        .message {
            max-width: 65%; padding: 12px 20px; border-radius: 15px; font-size: 1.2em; line-height: 1.4;
            word-wrap: break-word; animation: fadeIn 0.3s ease-out; margin-bottom: 15px;
        }

        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        .received {
            align-self: flex-start; background: rgba(214, 109, 255, 0.1);
            border: 1px solid rgba(214, 109, 255, 0.5); border-bottom-left-radius: 2px;
            color: #e0e0e0; box-shadow: 0 5px 15px rgba(214, 109, 255, 0.05);
        }

        .sent {
            align-self: flex-end; background: rgba(0, 255, 127, 0.1);
            border: 1px solid rgba(0, 255, 127, 0.5); border-bottom-right-radius: 2px;
            color: #fff; box-shadow: 0 5px 15px rgba(0, 255, 127, 0.05);
        }

        /* --- ZONE DE SAISIE --- */
        .chat-input-area { padding: 20px 30px; background: rgba(0, 0, 0, 0.5); border-top: 2px solid rgba(0, 255, 127, 0.3); display: flex; gap: 15px; }

        .chat-input {
            flex: 1; background: rgba(20, 20, 30, 0.8); border: 1px solid #00ff7f; border-radius: 25px;
            padding: 15px 25px; color: #fff; font-family: 'Rajdhani', sans-serif; font-size: 1.2em;
            outline: none; transition: 0.3s;
        }

        .chat-input:focus { box-shadow: 0 0 15px rgba(0, 255, 127, 0.4); background: rgba(30, 30, 45, 0.9); }
        .chat-input::placeholder { color: rgba(255,255,255,0.3); }

        .btn-send {
            width: 55px; height: 55px; border-radius: 50%; background: linear-gradient(135deg, #00ff7f, #00b359);
            border: none; cursor: pointer; display: flex; justify-content: center; align-items: center;
            transition: 0.3s; box-shadow: 0 0 15px rgba(0, 255, 127, 0.4);
        }

        .btn-send:hover { transform: scale(1.1); box-shadow: 0 0 25px rgba(0, 255, 127, 0.7); }
        .btn-send svg { width: 24px; height: 24px; fill: #1e1e2d; margin-left: 3px; }
        .navigable.focused { outline: none; box-shadow: 0 0 0 3px #ffcc00, 0 0 20px #ffcc00; z-index: 20; border-radius: 25px; transform: scale(1.05); }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <audio id="notification-sound" src="assets/sounds/vine-boom.mp3" preload="auto"></audio>

    <div class="chat-container">
        
        <div class="chat-header">
            <div class="contact-info">
                <div class="contact-avatar-wrapper">
                    <img src="<?= htmlspecialchars($friend_avatar) ?>" alt="Avatar" class="contact-avatar">
                    <div class="status-dot"></div>
                </div>
                <div>
                    <h2 class="contact-name"><?= htmlspecialchars($friend['Pseudo']) ?></h2>
                    <p class="contact-status-text"><?= $is_online ? 'En ligne' : 'Hors ligne' ?></p>
                </div>
            </div>
            <a href="game_lobby.php" class="btn-retour navigable">⬅ RETOUR</a>
        </div>

        <div class="chat-messages-area" id="messages-box"></div>

        <div class="chat-input-area">
            <input type="hidden" id="friend_id" value="<?= $friend_id ?>">
            <input type="text" id="message-input" class="chat-input navigable" placeholder="Écrivez un message..." autocomplete="off">
            <div id="send-btn" class="btn-send navigable" title="Envoyer">
                <svg viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
            </div>
        </div>

    </div>

    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>

    <script>
        const messageInput = document.getElementById('message-input');
        const sendBtn = document.getElementById('send-btn');
        const messagesBox = document.getElementById('messages-box');
        const friendId = document.getElementById('friend_id').value;
        const currentUserId = <?= $user_id ?>;
        const notificationSound = document.getElementById('notification-sound');
        
        let lastMessagesHash = "";

        // --- FONCTION D'AFFICHAGE ---
        function displayMessages(messages) {
            messagesBox.innerHTML = '';
            messages.forEach(msg => {
                const msgDiv = document.createElement('div');
                msgDiv.classList.add('message');
                msgDiv.textContent = msg.Message_Text;
                
                if (parseInt(msg.Sender_ID) === currentUserId) {
                    msgDiv.classList.add('sent');
                } else {
                    msgDiv.classList.add('received');
                }
                messagesBox.prepend(msgDiv); // Ajoute au début pour le flex-direction: column-reverse
            });
        }

        // --- RÉCUPÉRATION MESSAGES (AJAX) ---
        async function fetchMessages(forceUpdate = false) {
            try {
                const response = await fetch(`get_messages.php?friend_id=${friendId}&t=${Date.now()}`);
                const result = await response.json();
                
                if (result.success) {
                    const messages = result.data;
                    const currentHash = JSON.stringify(messages);
                    
                    if (currentHash !== lastMessagesHash || forceUpdate) {
                        
                        // Gestion du son de notification
                        if (lastMessagesHash !== "" && messages.length > 0) {
                            const lastMsg = messages[0];
                            if (parseInt(lastMsg.Sender_ID) !== currentUserId) {
                                notificationSound.currentTime = 0;
                                notificationSound.play().catch(() => {});
                            }
                        }
                        
                        displayMessages(messages);
                        lastMessagesHash = currentHash;
                    }
                }
            } catch (error) { 
                console.error("Erreur récup:", error); 
            }
        }

        // --- ENVOI DE MESSAGE FLUIDE (AJAX) ---
        async function sendMessage() {
            const messageContent = messageInput.value.trim();
            if (messageContent === '') return;
            
            messageInput.style.opacity = "0.5";
            sendBtn.style.transform = "scale(0.9)";

            const formData = new FormData();
            formData.append('friend_id', friendId);
            formData.append('message', messageContent);
            
            try {
                const response = await fetch('send_message.php', { method: 'POST', body: formData });
                const result = await response.json();
                
                if (result.success) {
                    messageInput.style.opacity = "1";
                    sendBtn.style.transform = "scale(1)";
                    messageInput.value = '';
                    fetchMessages(true);
                } else {
                    alert("Erreur serveur : " + result.message);
                    messageInput.style.opacity = "1";
                    sendBtn.style.transform = "scale(1)";
                }
            } catch (error) { 
                console.error("Erreur envoi:", error);
                messageInput.style.opacity = "1";
                sendBtn.style.transform = "scale(1)";
            }
        }

        sendBtn.addEventListener('click', sendMessage);

        messageInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault(); 
                sendMessage();
            }
        });

        // Chargement initial et Polling
        fetchMessages();
        setInterval(() => fetchMessages(), 1500); 
    </script>

</body>
</html>