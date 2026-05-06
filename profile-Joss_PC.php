<?php
// En-tete: fichier PHP du projet CyberRush.
ini_set('display_errors', '0');
error_reporting(E_ALL);
session_start();
require_once 'db_connect.php';
require_once __DIR__ . '/avatar_image_utils.php';

// Redirige l'utilisateur s'il n'est pas connecté
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = 'info';

// Traitement du formulaire
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    try {
        // --- LOGIQUE DE SUPPRESSION DU PROFIL (Ton code existant) ---
        if (isset($_POST['delete_profile'])) {
            $pdo->beginTransaction();

            // 1. Récupérer tous les ID de parties de l'utilisateur
            $stmt_games = $pdo->prepare("SELECT ID_Game FROM game_sessions WHERE Player1_ID = ? OR Player2_ID = ?");
            $stmt_games->execute([$user_id, $user_id]);
            $game_ids = $stmt_games->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($game_ids)) {
                $placeholders = implode(',', array_fill(0, count($game_ids), '?'));
                $stmt_invites = $pdo->prepare("DELETE FROM game_invitations WHERE ID_Game IN ($placeholders)");
                $stmt_invites->execute($game_ids);
                $chkChat = $pdo->query("SHOW TABLES LIKE 'game_chat_messages'");
                if ($chkChat && $chkChat->rowCount() > 0) {
                    $stmt_chat = $pdo->prepare("DELETE FROM game_chat_messages WHERE ID_Game IN ($placeholders)");
                    $stmt_chat->execute($game_ids);
                }
                $stmt_grids = $pdo->prepare("DELETE FROM player_grids WHERE ID_Game IN ($placeholders)");
                $stmt_grids->execute($game_ids);
            }

            $stmt_sessions = $pdo->prepare("DELETE FROM game_sessions WHERE Player1_ID = ? OR Player2_ID = ?");
            $stmt_sessions->execute([$user_id, $user_id]);

            $tables_to_clean = [
                'friends' => ['Sender_ID', 'Receiver_ID'],
                'messages' => ['sender_id', 'receiver_id'],
                'player_units' => ['ID_Users'],
                'user_deck' => ['ID_Users'],
                'matchmaking_queue' => ['ID_Users']
            ];

            foreach ($tables_to_clean as $table => $columns) {
                $check_table_stmt = $pdo->query("SHOW TABLES LIKE '$table'");
                if ($check_table_stmt->rowCount() > 0) {
                    $sql_parts = [];
                    foreach ($columns as $column) { $sql_parts[] = "$column = ?"; }
                    $sql = "DELETE FROM $table WHERE " . implode(' OR ', $sql_parts);
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(array_fill(0, count($columns), $user_id));
                }
            }
            
            $stmt_user = $pdo->prepare("DELETE FROM users WHERE ID_Users = ?");
            $stmt_user->execute([$user_id]);

            $pdo->commit();

            $_SESSION = array();
            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
            }
            session_destroy();
            header("Location: login.php?message=Compte supprimé.");
            exit();
        }

        // --- LOGIQUE DE MISE À JOUR ---
        if (isset($_POST['avatar_id'])) {
            $new_avatar_id = $_POST['avatar_id'];
            $stmt = $pdo->prepare("UPDATE users SET Avatar = ? WHERE ID_Users = ?");
            $stmt->execute([$new_avatar_id, $user_id]);
            $message = "Avatar mis à jour ! ";
            $message_type = 'success';
        }

        if (!empty($_POST['pseudo'])) {
            $new_pseudo = trim($_POST['pseudo']);
            $stmt = $pdo->prepare("UPDATE users SET Pseudo = ? WHERE ID_Users = ?");
            $stmt->execute([$new_pseudo, $user_id]);
            $_SESSION['pseudo'] = $new_pseudo;
            $message = "Pseudo mis à jour ! ";
            $message_type = 'success';
        }

        if (!empty($_POST['password'])) {
            $new_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET Password = ? WHERE ID_Users = ?");
            $stmt->execute([$new_password, $user_id]);
            $message = "Mot de passe mis à jour !";
            $message_type = 'success';
        }

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = "Erreur : " . $e->getMessage();
        $message_type = 'error';
    }
}

// Récupération infos
try {
    $stmt = $pdo->prepare("SELECT Pseudo, Level, Gold, Avatar FROM users WHERE ID_Users = ?");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user_data) { session_destroy(); header("Location: login.php"); exit(); }

    $pseudo = $user_data['Pseudo'];
    $niveau = $user_data['Level']; // Attention: 'Level' dans la BDD
    $gold = $user_data['Gold'];
    $current_avatar_id = $user_data['Avatar'];

    $stmt_avatars = $pdo->query("SELECT * FROM avatars ORDER BY ID_Avatar");
    $avatars = $stmt_avatars->fetchAll(PDO::FETCH_ASSOC);
    foreach ($avatars as &$av) {
        $av['avatar_img_src'] = cyberrush_avatar_img_src_from_row($av);
        unset($av['Image_Data']);
    }
    unset($av);

} catch (PDOException $e) { echo "Erreur : " . $e->getMessage(); exit(); }

// --- Historique + badges ---
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS game_history (
            game_id INT NOT NULL,
            user_id INT NOT NULL,
            is_winner TINYINT NOT NULL DEFAULT 0,
            best_wave INT NOT NULL DEFAULT 0,
            elixir_spent INT NOT NULL DEFAULT 0,
            duration_s INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (game_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS user_badges (
            user_id INT NOT NULL,
            badge_key VARCHAR(64) NOT NULL,
            awarded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, badge_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Throwable $e) {}

$badgeLabels = [
    'first_purchase' => 'Première acquisition',
    'deck_complete' => 'Deck complété',
    'best_wave_10' => 'Meilleure vague 10',
    'best_wave_25' => 'Meilleure vague 25',
    'best_wave_50' => 'Meilleure vague 50',
    'victory' => 'Victoire',
];

try {
    $stmtBestWave = $pdo->prepare("SELECT best_wave FROM user_competitive_stats WHERE user_id = ? LIMIT 1");
    $stmtBestWave->execute([$user_id]);
    $bestWave = (int)($stmtBestWave->fetchColumn() ?: 0);

    $stmtBadges = $pdo->prepare("SELECT badge_key FROM user_badges WHERE user_id = ? ORDER BY awarded_at DESC LIMIT 50");
    $stmtBadges->execute([$user_id]);
    $badgeKeys = $stmtBadges->fetchAll(PDO::FETCH_COLUMN);

    $stmtHist = $pdo->prepare("
        SELECT gh.game_id, gh.is_winner, gh.best_wave, gh.elixir_spent, gh.duration_s, gh.created_at,
               gs.Player1_ID, gs.Player2_ID
        FROM game_history gh
        JOIN game_sessions gs ON gs.ID_Game = gh.game_id
        WHERE gh.user_id = ?
        ORDER BY gh.created_at DESC
        LIMIT 5
    ");
    $stmtHist->execute([$user_id]);
    $history = $stmtHist->fetchAll(PDO::FETCH_ASSOC);

    $oppIds = [];
    foreach ($history as $row) {
        $opp = ((int)$row['Player1_ID'] === (int)$user_id) ? (int)($row['Player2_ID'] ?? 0) : (int)($row['Player1_ID'] ?? 0);
        if ($opp) $oppIds[] = $opp;
    }
    $oppIds = array_values(array_unique($oppIds));
    $oppMap = [];
    if (!empty($oppIds)) {
        $placeholders = implode(',', array_fill(0, count($oppIds), '?'));
        $stmtOpp = $pdo->prepare("SELECT ID_Users, Pseudo FROM users WHERE ID_Users IN ($placeholders)");
        $stmtOpp->execute($oppIds);
        $oppMap = $stmtOpp->fetchAll(PDO::FETCH_KEY_PAIR);
    }
} catch (Throwable $e) {
    $bestWave = 0;
    $badgeKeys = [];
    $history = [];
    $oppMap = [];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Pilote</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body {
            font-family: 'Rajdhani', sans-serif;
            background: #1e1e2d;
            color: #ffffff;
            margin: 0;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px 0;
            overflow-x: hidden;
        }

        /* Background Video */
        #background-video {
            position: fixed; right: 0; bottom: 0;
            min-width: 100%; min-height: 100%;
            width: auto; height: auto; z-index: -2;
            object-fit: cover; opacity: 0.5;
        }
        .overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: radial-gradient(circle, rgba(30,30,45,0.5) 0%, rgba(10,10,20,0.9) 100%);
            z-index: -1;
        }

        .container {
            background: rgba(42, 42, 62, 0.85);
            backdrop-filter: blur(10px);
            padding: 40px;
            border-radius: 15px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 0 30px rgba(0, 0, 0, 0.5);
            width: 90%;
            max-width: 700px;
            text-align: center;
            animation: fadeIn 0.5s ease-out;
        }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }

        h2 { color: #ff9900; text-transform: uppercase; letter-spacing: 2px; text-shadow: 0 0 10px rgba(255,153,0,0.5); margin-bottom: 30px; }

        /* Bloc Info Utilisateur */
        .user-card {
            display: flex; justify-content: space-around; align-items: center;
            background: rgba(0, 0, 0, 0.3); padding: 15px; border-radius: 10px;
            border: 1px solid #00ff7f; margin-bottom: 30px; box-shadow: inset 0 0 20px rgba(0, 255, 127, 0.1);
        }
        .stat-item { display: flex; flex-direction: column; }
        .stat-label { font-size: 0.9em; color: #aaa; text-transform: uppercase; }
        .stat-value { font-size: 1.5em; font-weight: bold; color: #fff; }
        .stat-value.gold { color: #ffd700; }

        /* Formulaire */
        .input-group { margin-bottom: 15px; text-align: left; }
        label { display: block; color: #ccc; margin-bottom: 5px; font-size: 0.9em; }
        input[type="text"], input[type="password"] {
            width: 100%; padding: 12px; border-radius: 8px; border: 2px solid #4a4a6a;
            background: rgba(20, 20, 30, 0.6); color: #fff; font-family: inherit; font-size: 1em;
            box-sizing: border-box; transition: all 0.3s;
        }
        input:focus { border-color: #00ff7f; outline: none; box-shadow: 0 0 10px rgba(0, 255, 127, 0.3); }

        /* Avatar Selection */
        .avatar-selection {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(80px, 1fr));
            gap: 15px; margin: 20px 0; padding: 10px;
            background: rgba(0,0,0,0.2); border-radius: 10px;
        }
        .avatar-label { cursor: pointer; position: relative; }
        .avatar-label img {
            width: 80px; height: 80px; border-radius: 50%; border: 3px solid transparent;
            transition: all 0.2s; object-fit: cover;
        }
        .avatar-label input:checked + img {
            border-color: #00ff7f; transform: scale(1.1); box-shadow: 0 0 15px #00ff7f;
        }
        .avatar-label:hover img { transform: scale(1.05); }

        /* Buttons */
        .btn {
            padding: 12px 30px; border: none; border-radius: 8px; font-size: 1.1em;
            font-weight: bold; cursor: pointer; transition: transform 0.2s, filter 0.2s;
            text-transform: uppercase; width: 100%; margin-top: 10px;
        }
        .btn-save { background: linear-gradient(90deg, #00ff7f, #00cc66); color: #1e1e2d; }
        .btn-save:hover { filter: brightness(1.1); transform: translateY(-2px); }

        /* Danger Zone */
        .danger-zone {
            margin-top: 40px; padding: 20px; border: 1px solid #c0392b;
            border-radius: 10px; background: rgba(192, 57, 43, 0.1);
        }
        .danger-title { color: #e74c3c; font-weight: bold; margin-bottom: 10px; display: block; }
        .btn-delete { background: #c0392b; color: white; width: auto; font-size: 0.9em; }
        .btn-delete:hover { background: #e74c3c; }

        /* Messages */
        .message { padding: 10px; border-radius: 5px; margin-bottom: 20px; font-weight: bold; }
        .success { background: rgba(39, 174, 96, 0.3); color: #2ecc71; border: 1px solid #27ae60; }
        .error { background: rgba(192, 57, 43, 0.3); color: #e74c3c; border: 1px solid #c0392b; }

        .back-link {
            display: inline-block; margin-top: 20px; color: #aaa; text-decoration: none;
            border: 1px solid #555; padding: 8px 20px; border-radius: 20px; transition: all 0.2s;
        }
        .back-link:hover { color: #fff; border-color: #fff; background: rgba(255,255,255,0.1); }

        /* Gamepad Focus */
        .navigable.focused { outline: none; box-shadow: 0 0 0 3px #ffcc00, 0 0 15px #ffcc00; z-index: 10; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="container">
        <h2>Fiche Pilote</h2>

        <?php if ($message): ?>
            <div class="message <?= htmlspecialchars($message_type) ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="user-card">
            <div class="stat-item">
                <span class="stat-label">Pilote</span>
                <span class="stat-value"><?= htmlspecialchars($pseudo) ?></span>
            </div>
            <div class="stat-item">
                <span class="stat-label">Niveau</span>
                <span class="stat-value"><?= htmlspecialchars($niveau) ?></span>
            </div>
            <div class="stat-item">
                <span class="stat-label">Crédits</span>
                <span class="stat-value gold"><?= htmlspecialchars($gold) ?> G</span>
            </div>
        </div>

        <div style="text-align:left; margin-bottom:20px;">
            <div style="font-weight:900; color:#ff9900; text-transform:uppercase; letter-spacing:2px; margin-bottom:10px;">Récompenses</div>
            <div style="color:#bbb; margin-bottom:10px;">Meilleure vague: <span style="color:#00ff7f; font-weight:900;"><?= htmlspecialchars((string)$bestWave) ?></span></div>
            <div style="display:flex; flex-wrap:wrap; gap:10px;">
                <?php if (empty($badgeKeys)): ?>
                    <div style="color:#888; font-style:italic;">Aucun badge pour l’instant.</div>
                <?php else: foreach ($badgeKeys as $bk): ?>
                    <div style="padding:10px 14px; border-radius:999px; border:1px solid rgba(0,255,127,0.35); background:rgba(0,255,127,0.08); font-weight:900; color:#fff;">
                        <?= htmlspecialchars($badgeLabels[$bk] ?? $bk) ?>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <div style="text-align:left; margin-bottom:20px;">
            <div style="font-weight:900; color:#ff9900; text-transform:uppercase; letter-spacing:2px; margin-bottom:10px;">Historique des parties</div>
            <?php if (empty($history)): ?>
                <div style="color:#888; font-style:italic;">Aucune partie enregistrée.</div>
            <?php else: ?>
                <?php foreach ($history as $h): ?>
                    <?php
                        $oppId = ((int)$h['Player1_ID'] === (int)$user_id) ? (int)($h['Player2_ID'] ?? 0) : (int)($h['Player1_ID'] ?? 0);
                        $oppPseudo = $oppId ? ($oppMap[$oppId] ?? 'Adversaire') : 'Solo';
                        $isWin = ((int)$h['is_winner'] === 1);
                    ?>
                    <div style="background:rgba(0,0,0,0.25); border:1px solid rgba(255,255,255,0.08); padding:12px 14px; border-radius:12px; margin-bottom:10px;">
                        <div style="display:flex; justify-content:space-between; gap:10px;">
                            <div>
                                <div style="font-weight:900; color:#fff;"><?= htmlspecialchars($oppPseudo) ?></div>
                                <div style="color:#bbb; font-size:0.9em; margin-top:3px;">
                                    Meilleure vague: <span style="color:#00ff7f; font-weight:900;"><?= htmlspecialchars((string)$h['best_wave']) ?></span> • Durée: <?= htmlspecialchars((string)$h['duration_s']) ?>s
                                </div>
                            </div>
                            <div style="font-weight:900; color:<?= $isWin ? '#00ff7f' : '#ff4d4d' ?>; align-self:center;">
                                <?= $isWin ? 'VICTOIRE' : 'DÉFAITE' ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <form action="profile.php" method="post">
            <div class="input-group">
                <label>Modifier Pseudo</label>
                <input type="text" name="pseudo" placeholder="<?= htmlspecialchars($pseudo) ?>" class="navigable">
            </div>
            
            <div class="input-group">
                <label>Nouveau Mot de passe</label>
                <input type="password" name="password" placeholder="••••••••" class="navigable">
            </div>

            <label style="text-align:left; margin-top:20px;">Sélectionner un Avatar</label>
            <div class="avatar-selection">
                <?php foreach ($avatars as $avatar): ?>
                    <label class="avatar-label navigable">
                        <input type="radio" name="avatar_id" value="<?= htmlspecialchars($avatar['ID_Avatar']) ?>" style="display:none;" <?= ($avatar['ID_Avatar'] == $current_avatar_id) ? 'checked' : '' ?>>
                        <img src="<?= htmlspecialchars((string)($avatar['avatar_img_src'] ?? '')) ?>" alt="Avatar">
                    </label>
                <?php endforeach; ?>
            </div>

            <button type="submit" class="btn btn-save navigable">ENREGISTRER LES MODIFICATIONS</button>
        </form>

        <div class="danger-zone">
            <span class="danger-title">⚠ ZONE DE DANGER</span>
            <p style="font-size:0.9em; color:#ccc; margin-bottom:10px;">La suppression est définitive et irréversible.</p>
            <form action="profile.php" method="post" onsubmit="return confirm('ALERTE : Êtes-vous sûr de vouloir tout supprimer ? Cette action est irréversible.');">
                <button type="submit" name="delete_profile" class="btn btn-delete navigable">SUPPRIMER MON COMPTE</button>
            </form>
        </div>

        <a href="game_lobby.php" class="back-link navigable">⬅ Retour au Lobby</a>
    </div>

    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>
</body>
</html>