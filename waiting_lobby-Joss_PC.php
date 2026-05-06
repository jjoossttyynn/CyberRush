<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once __DIR__ . '/avatar_image_utils.php';

if (!isset($_SESSION['user_id']) || !isset($_GET['game_id'])) {
    header("Location: game_lobby.php");
    exit();
}
$user_id = $_SESSION['user_id'];
$game_id = intval($_GET['game_id']);

// Récupérer les infos de la partie
$stmt = $pdo->prepare("SELECT * FROM game_sessions WHERE ID_Game = ?");
$stmt->execute([$game_id]);
$game = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$game || ($user_id != $game['Player1_ID'] && $user_id != $game['Player2_ID'])) {
    header("Location: game_lobby.php");
    exit();
}

// File d'effet par joueur (ex: Mordekaiser ajoute des ennemis à la prochaine vague).
$pdo->exec("
    CREATE TABLE IF NOT EXISTS game_enemy_bonus (
        ID INT AUTO_INCREMENT PRIMARY KEY,
        ID_Game INT NOT NULL,
        ID_Player INT NOT NULL,
        Add_Enemies INT DEFAULT NULL,
        UNIQUE KEY uniq_game_player (ID_Game, ID_Player),
        KEY idx_game (ID_Game),
        CONSTRAINT fk_enemy_bonus_game FOREIGN KEY (ID_Game) REFERENCES game_sessions(ID_Game)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");
$stmtBonus = $pdo->prepare("
    INSERT INTO game_enemy_bonus (ID_Game, ID_Player, Add_Enemies)
    VALUES (?, ?, NULL)
    ON DUPLICATE KEY UPDATE ID_Player = VALUES(ID_Player)
");
$stmtBonus->execute([$game_id, $user_id]);

// Image par défaut si pas d'avatar ou pas de joueur
$default_avatar_searching = 'https://placehold.co/100x100/1e1e2d/ff4d4d?text=?';
$default_avatar_generic = 'https://placehold.co/100x100/333/fff?text=U';

// --- RÉCUPÉRATION DYNAMIQUE P1 (Pseudo + Avatar) ---
$stmtP1 = $pdo->prepare("
    SELECT u.Pseudo, u.Avatar
    FROM users u
    WHERE u.ID_Users = ?
");
$stmtP1->execute([$game['Player1_ID']]);
$p1_data = $stmtP1->fetch();
$p1_pseudo = $p1_data['Pseudo'];

// --- RÉCUPÉRATION DYNAMIQUE P2 (Pseudo + Avatar) si présent ---
$p2_avatar = $default_avatar_searching; // Par défaut : recherche
$p2_pseudo = null;
$p2_data = null;

if ($game['Player2_ID']) {
    $stmtP2 = $pdo->prepare("
        SELECT u.Pseudo, u.Avatar
        FROM users u
        WHERE u.ID_Users = ?
    ");
    $stmtP2->execute([$game['Player2_ID']]);
    $p2_data = $stmtP2->fetch(PDO::FETCH_ASSOC);
    if (is_array($p2_data)) {
        $p2_pseudo = $p2_data['Pseudo'];
    } else {
        $p2_data = null;
    }
}

$avatarWaitIds = [];
if (!empty($p1_data['Avatar'])) {
    $avatarWaitIds[] = (int)$p1_data['Avatar'];
}
if ($p2_data && !empty($p2_data['Avatar'])) {
    $avatarWaitIds[] = (int)$p2_data['Avatar'];
}
$avatarWaitMap = cyberrush_avatar_src_map_by_ids($pdo, $avatarWaitIds);

$p1_avatar = !empty($p1_data['Avatar'])
    ? cyberrush_avatar_src_lookup($avatarWaitMap, $p1_data['Avatar'])
    : ('https://placehold.co/100x100/00ff7f/1e1e2d?text=' . strtoupper(substr($p1_pseudo, 0, 1)));

if ($game['Player2_ID'] && $p2_data) {
    $p2_avatar = !empty($p2_data['Avatar'])
        ? cyberrush_avatar_src_lookup($avatarWaitMap, $p2_data['Avatar'])
        : ('https://placehold.co/100x100/00ff7f/1e1e2d?text=' . strtoupper(substr((string)$p2_pseudo, 0, 1)));
}

$is_host = ($user_id == $game['Player1_ID']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Salon d'attente - RushData</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { margin: 0; font-family: 'Rajdhani', sans-serif; background: #1e1e2d; color: #fff; overflow: hidden; display: flex; justify-content: center; align-items: center; height: 100vh; }
        #background-video { position: fixed; right: 0; bottom: 0; min-width: 100%; min-height: 100%; width: auto; height: auto; z-index: -2; object-fit: cover; opacity: 0.3; }
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: radial-gradient(circle, rgba(30,30,45,0.6) 0%, rgba(10,10,20,0.95) 100%); z-index: -1; }

        .glass-panel { background: rgba(30, 30, 45, 0.85); backdrop-filter: blur(15px); padding: 50px; border: 2px solid #00ff7f; border-radius: 20px; box-shadow: 0 0 30px rgba(0, 255, 127, 0.2); text-align: center; display: flex; flex-direction: column; align-items: center; gap: 30px; width: 650px; max-width: 90%; z-index: 10; }

        h1 { margin: 0; font-size: 2.2em; color: #fff; text-transform: uppercase; letter-spacing: 2px; text-shadow: 0 0 10px rgba(255, 255, 255, 0.5); border-bottom: 1px solid rgba(0, 255, 127, 0.3); padding-bottom: 15px; width: 100%; }

        .versus-container { display: flex; align-items: center; justify-content: space-between; width: 100%; margin: 20px 0; }

        .player-card { background: rgba(0, 0, 0, 0.5); padding: 25px; border-radius: 15px; width: 200px; display: flex; flex-direction: column; align-items: center; gap: 15px; transition: all 0.3s ease; border: 2px solid transparent; }

        /* Styles d'état des cartes */
        .player-card.active { border-color: #00ff7f; box-shadow: 0 0 20px rgba(0, 255, 127, 0.3); }
        .player-card.waiting { border: 2px dashed #ff4d4d; opacity: 0.7; animation: pulseWait 2s infinite; }

        @keyframes pulseWait { 0% { box-shadow: 0 0 0 0 rgba(255, 77, 77, 0.4); } 70% { box-shadow: 0 0 0 15px rgba(255, 77, 77, 0); } 100% { box-shadow: 0 0 0 0 rgba(255, 77, 77, 0); } }

        /* Conteneur de l'image de profil */
        .avatar-container {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            overflow: hidden; /* Important pour border-radius sur l'image */
            border: 3px solid #555;
            transition: border-color 0.3s ease;
            box-shadow: 0 0 15px rgba(0,0,0,0.5);
        }

        .active .avatar-container { border-color: #00ff7f; }
        .waiting .avatar-container { border-color: #ff4d4d; }

        .avatar-container img {
            width: 100%;
            height: 100%;
            object-fit: cover; /* Important pour garder le ratio de l'image */
        }

        .player-name { font-size: 1.6em; font-weight: bold; letter-spacing: 1px; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;}
        .player-status { font-size: 1em; text-transform: uppercase; letter-spacing: 2px; font-weight: bold;}
        .active .player-status { color: #00ff7f; text-shadow: 0 0 5px #00ff7f; }
        .waiting .player-status { color: #ff4d4d; text-shadow: 0 0 5px #ff4d4d; }

        .vs-badge { font-size: 3em; font-weight: bold; color: #d66dff; text-shadow: 0 0 15px #d66dff, 0 0 30px #d66dff; font-style: italic; }

        /* Boutons */
        .btn { padding: 15px 40px; font-family: 'Rajdhani'; font-size: 1.3em; font-weight: bold; border: none; border-radius: 30px; cursor: pointer; text-transform: uppercase; text-decoration: none; transition: all 0.3s ease; width: 100%; box-sizing: border-box; display:flex; align-items:center; justify-content:center; }
        .btn-start { background: linear-gradient(180deg, #ffcc00, #ff9900); color: #1e1e2d; box-shadow: 0 0 15px rgba(255, 204, 0, 0.4); display: none; }
        .btn-start:hover { transform: scale(1.05); box-shadow: 0 0 25px rgba(255, 204, 0, 0.6); }
        .btn-quit { background: rgba(231, 76, 60, 0.1); border: 2px solid #e74c3c; color: #e74c3c; box-shadow: 0 0 10px rgba(231, 76, 60, 0.2); margin-top: 10px; }
        .btn-quit:hover { background: rgba(231, 76, 60, 0.3); transform: scale(1.02); }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="glass-panel">
        <h1>Salon de <?= htmlspecialchars($p1_pseudo) ?></h1>
        
        <div class="versus-container">
            <div class="player-card active" id="card-p1">
                <div class="avatar-container">
                    <img src="<?= htmlspecialchars($p1_avatar) ?>" alt="Avatar Hôte">
                </div>
                <div class="player-name"><?= htmlspecialchars($p1_pseudo) ?></div>
                <div class="player-status">Hôte</div>
            </div>

            <div class="vs-badge">VS</div>

            <div class="player-card <?= $p2_pseudo ? 'active' : 'waiting' ?>" id="card-p2">
                <div class="avatar-container">
                    <img src="<?= htmlspecialchars($p2_avatar) ?>" alt="Avatar Adversaire" id="img-p2">
                </div>
                <div class="player-name" id="name-p2"><?= $p2_pseudo ? htmlspecialchars($p2_pseudo) : 'En attente...' ?></div>
                <div class="player-status" id="status-p2"><?= $p2_pseudo ? 'Prêt !' : 'Recherche...' ?></div>
            </div>
        </div>
        
        <?php if ($is_host): ?>
            <form action="start_lobby_game.php" method="post" style="width: 100%;">
                <input type="hidden" name="game_id" value="<?= $game_id ?>">
                <button type="submit" id="start-button" class="btn btn-start" style="<?= $p2_pseudo ? 'display: block;' : 'display: none;' ?>">Lancer la partie</button>
            </form>
        <?php endif; ?>

        <a href="game_lobby.php" class="btn btn-quit">Quitter le salon</a>
    </div>

    <script src="audio_manager.js"></script>
    <script>
        const gameId = <?= $game_id ?>;
        const isHost = <?= $is_host ? 'true' : 'false' ?>;
        let p2Joined = <?= $p2_pseudo ? 'true' : 'false' ?>;
        const defaultAvatarGeneric = '<?= $default_avatar_generic ?>';

        document.addEventListener("click", () => {
            const bgMusic = document.getElementById("background-music");
            if (bgMusic && bgMusic.paused) { bgMusic.play().catch(e => console.log("Audio bloqué:", e)); }
        }, { once: true });

        async function checkLobbyStatus() {
            try {
                const response = await fetch(`lobby_status.php?game_id=${gameId}`);
                const status = await response.json();

                if (status.success) {
                    // Si le joueur 2 vient d'arriver (détecté par le pseudo)
                    if (status.p2_pseudo && !p2Joined) {
                        p2Joined = true;
                        
                        // 1. Mise à jour visuelle de la carte (devient verte néon)
                        const cardP2 = document.getElementById('card-p2');
                        cardP2.classList.remove('waiting');
                        cardP2.classList.add('active');
                        
                        // 2. Mise à jour des textes
                        document.getElementById('name-p2').innerText = status.p2_pseudo;
                        document.getElementById('status-p2').innerText = 'Prêt !';

                        // 3. MISE À JOUR DE L'IMAGE DE PROFIL (NÉCESSITE lobby_status.php modifié)
                        const imgP2 = document.getElementById('img-p2');
                        if (status.p2_avatar) {
                            imgP2.src = status.p2_avatar;
                        } else {
                            // Fallback si pas d'image définie (génère une initiale)
                            imgP2.src = `https://placehold.co/100x100/00ff7f/1e1e2d?text=${status.p2_pseudo[0].toUpperCase()}`;
                        }
                        
                        // 4. Affichage du bouton de lancement pour l'hôte
                        if (isHost) {
                            document.getElementById('start-button').style.display = 'block';
                        }
                    }
                    
                    // Redirection si la partie commence
                    if (status.game_status === 'InProgress') {
                        window.location.href = `game.php?game_id=${gameId}`;
                    }
                }
            } catch (error) { console.error("Erreur status lobby:", error); }
        }

        setInterval(checkLobbyStatus, 2000);
        checkLobbyStatus(); // Première vérification immédiate
    </script>
</body>
</html>