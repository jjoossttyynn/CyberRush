<?php
// En-tete: fichier PHP du projet CyberRush.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(0);
require_once 'init_lang.php';
require_once 'db_connect.php';
require_once __DIR__ . '/avatar_image_utils.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$pseudo = $_SESSION['pseudo'];

try {
    // 1. Données utilisateur
    $stmt = $pdo->prepare("SELECT Level, Gold, Avatar, Experience FROM users WHERE ID_Users = ?");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

    $niveau = $user_data['Level'];
    $gold = $user_data['Gold'];
    $avatar_id = $user_data['Avatar'];
    $experience = $user_data['Experience'];

    $xp_to_next_level = $niveau * 100;
    if ($xp_to_next_level == 0) $xp_to_next_level = 100;
    $xp_percentage = min(100, ($experience / $xp_to_next_level) * 100);

    // 2. Avatar (data URI comme les légendes / tours — rempli après la liste d’amis)
    $avatar_path = $avatar_id
        ? 'avatar_image.php?id=' . urlencode((string)$avatar_id)
        : 'https://placehold.co/100x100/A0A0A0/ffffff?text=Avatar';

    // 3. VÉRIFICATION DU DECK (Sécurité Lancement)
    $stmt_deck_check = $pdo->prepare("SELECT COUNT(*) FROM user_deck WHERE ID_Users = ?");
    $stmt_deck_check->execute([$user_id]);
    $deck_count = $stmt_deck_check->fetchColumn();
    
    // Le deck est valide   s'il contient exactement 8 cartes
    $is_deck_valid = ($deck_count == 8);

    // 4. Amis
    $stmt_friends = $pdo->prepare("
        SELECT u.ID_Users, u.Pseudo, u.Avatar, (COALESCE(u.Online, 0) = 1) as is_online, COUNT(m.ID_Message) as unread_messages
        FROM users u JOIN friends f ON (u.ID_Users = f.Sender_ID OR u.ID_Users = f.Receiver_ID)
        LEFT JOIN messages m ON m.Sender_ID = u.ID_Users AND m.Receiver_ID = :user_id AND m.Is_Read = FALSE
        WHERE (f.Sender_ID = :user_id OR f.Receiver_ID = :user_id) AND u.ID_Users != :user_id AND f.Status = 'Accepted'
        GROUP BY u.ID_Users, u.Pseudo, u.Avatar, u.last_activity, u.Online
    ");
    $stmt_friends->execute(['user_id' => $user_id]);
    $friends = $stmt_friends->fetchAll(PDO::FETCH_ASSOC);

    $avatarIdsForMap = [];
    if (!empty($avatar_id)) {
        $avatarIdsForMap[] = (int)$avatar_id;
    }
    foreach ($friends as $fr) {
        if (!empty($fr['Avatar'])) {
            $avatarIdsForMap[] = (int)$fr['Avatar'];
        }
    }
    $avatarSrcMap = cyberrush_avatar_src_map_by_ids($pdo, $avatarIdsForMap);
    if ($avatar_id) {
        $avatar_path = cyberrush_avatar_src_lookup($avatarSrcMap, $avatar_id);
    }
    
    // CORRECTION ICI : Le bon chemin vers la musique
    $music_file_path = 'assets/sounds/background_music.mp3'; 

} catch (PDOException $e) { echo "Erreur : " . $e->getMessage(); exit(); }
?>

<!DOCTYPE html>
<html lang="<?= htmlspecialchars($_SESSION['lang']) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $lang['lobby_title'] ?></title>
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
<?php require_once __DIR__ . '/sw_register_head.php'; ?>
<?php require_once __DIR__ . '/background_media_head.php'; ?>
<style>
    body { 
        font-family: 'Rajdhani', sans-serif; 
        background: #1e1e2d; color: #ffffff; margin: 0; 
        padding-top: 100px; padding-bottom: 90px; 
        overflow: hidden; position: relative; height: 100vh;
    }

    /* VIDÉO DE FOND */
    #background-video { position: fixed; right: 0; bottom: 0; min-width: 100%; min-height: 100%; width: auto; height: auto; z-index: -2; object-fit: cover; opacity: 0.5; }
    .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: radial-gradient(circle, rgba(30,30,45,0.4) 0%, rgba(10,10,20,0.85) 100%); z-index: -1; }

    /* ANIMATIONS */
    @keyframes slideDown { from { transform: translateY(-100%); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
    @keyframes slideUp { from { transform: translateY(100%) translateX(-50%); opacity: 0; } to { transform: translateY(0) translateX(-50%); opacity: 1; } }
    @keyframes pulse { 0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(255, 153, 0, 0.7); } 70% { transform: scale(1.05); box-shadow: 0 0 0 20px rgba(255, 153, 0, 0); } 100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(255, 153, 0, 0); } }
    @keyframes pulseRed { 0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(231, 76, 60, 0.7); } 70% { transform: scale(1.05); box-shadow: 0 0 0 20px rgba(231, 76, 60, 0); } 100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(231, 76, 60, 0); } }

    /* HEADER */
    .header-container { 
        position: fixed; top: 0; left: 0; width: 100%; 
        display: flex; justify-content: space-between; align-items: center; 
        padding: 15px 30px; box-sizing: border-box; z-index: 10; 
        background: rgba(42, 42, 62, 0.85); backdrop-filter: blur(10px);
        border-bottom: 1px solid rgba(255,255,255,0.1); 
        animation: slideDown 0.8s ease-out forwards; 
        box-shadow: 0 5px 20px rgba(0,0,0,0.5);
    }

    .header-banner-link { text-decoration: none; color: inherit; display:flex; align-items:center; }
    .header-banner { display: flex; align-items: center; gap: 15px; }
    
    .header-avatar { 
        width: 60px; height: 60px; border-radius: 50%; 
        border: 2px solid #00ff7f; object-fit: cover; 
        box-shadow: 0 0 15px rgba(0, 255, 127, 0.4);
    }
    
    .header-info { display: flex; flex-direction: column; justify-content: center; }
    .pseudo { font-size: 1.4em; font-weight: bold; color: #fff; text-transform: uppercase; letter-spacing: 1px; }
    
    .level-container { display: flex; align-items: center; gap: 10px; font-size: 0.9em; color: #ccc; margin-top: 2px; }
    .xp-bar { width: 100px; height: 6px; background: rgba(255,255,255,0.2); border-radius: 3px; overflow: hidden; }
    .xp-fill { height: 100%; background: linear-gradient(90deg, #ff9900, #ffcc00); box-shadow: 0 0 5px #ff9900; }

    .resource-box { 
        display: flex; align-items: center; gap: 8px; 
        background: rgba(0,0,0,0.4); padding: 8px 15px; border-radius: 20px; 
        border: 1px solid #ffd700; box-shadow: 0 0 10px rgba(255, 215, 0, 0.2);
    }
    .gold-val { font-size: 1.2em; font-weight: bold; color: #ffd700; }

    /* CONTENU PRINCIPAL (BOUTON JOUER) */
    .main-content { 
        display: flex; justify-content: center; align-items: center; 
        height: 100%; width: 100%; position: relative; z-index: 1; 
    }
    
    .play-btn-wrapper { position: relative; }
    .weekly-pack-wrapper {
        position: absolute;
        right: 40px;
        bottom: 45%;
        transform: translateY(50%);
        z-index: 3;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 10px;
    }
    .weekly-pack-btn {
        width: 150px;
        height: 150px;
        border: 0;
        border-radius: 18px;
        background: radial-gradient(circle at 35% 30%, rgba(150, 215, 255, 0.95), rgba(109, 65, 255, 0.88) 55%, rgba(16, 8, 55, 0.95));
        box-shadow: 0 0 30px rgba(109, 65, 255, 0.6), inset 0 0 32px rgba(255, 255, 255, 0.35);
        cursor: pointer;
        color: #fff;
        font-family: 'Rajdhani', sans-serif;
        font-weight: 700;
        letter-spacing: 1px;
        text-transform: uppercase;
        position: relative;
        overflow: hidden;
        transition: transform 0.15s ease, filter 0.15s ease, box-shadow 0.15s ease;
    }
    .weekly-pack-btn:hover { transform: translateY(-2px) scale(1.03); filter: brightness(1.05); }
    .weekly-pack-btn:disabled {
        cursor: not-allowed;
        opacity: 0.7;
        filter: grayscale(0.15);
    }
    .weekly-pack-btn::before {
        content: '';
        position: absolute;
        inset: 10px;
        border-radius: 14px;
        border: 1px solid rgba(255,255,255,0.45);
        box-shadow: inset 0 0 18px rgba(255,255,255,0.25);
    }
    .engram-core {
        width: 74px;
        height: 74px;
        margin: 0 auto 8px auto;
        border-radius: 12px;
        border: 1px solid rgba(255, 255, 255, 0.35);
        box-shadow: 0 0 16px rgba(198, 153, 255, 0.75);
        overflow: hidden;
        animation: engramFloat 2.2s ease-in-out infinite;
    }
    .engram-core img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .engram-tier-label {
        font-size: 0.68em;
        letter-spacing: 1px;
        color: #d9c6ff;
        margin-bottom: 4px;
        min-height: 12px;
        text-shadow: 0 0 8px rgba(150, 118, 255, 0.55);
    }
    @keyframes engramFloat {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-6px); }
    }
    .weekly-pack-status {
        min-height: 20px;
        font-size: 0.9em;
        color: #d6cbff;
        text-shadow: 0 0 10px rgba(153, 112, 255, 0.5);
        text-align: center;
    }

    /* Bouton TESTER (solo) */
    .test-play-button{
        position: absolute;
        left: 50%;
        transform: translateX(-50%);
        top: calc(100% + 18px);
        display: inline-block;
        padding: 12px 26px;
        border-radius: 999px;
        text-decoration: none;
        font-weight: 700;
        letter-spacing: 2px;
        text-transform: uppercase;
        color: #fff;
        background: rgba(0, 255, 127, 0.16);
        border: 1px solid rgba(0, 255, 127, 0.55);
        box-shadow: 0 0 20px rgba(0,255,127,0.25);
        backdrop-filter: blur(10px);
        transition: transform 0.15s, filter 0.15s, background 0.15s;
    }
    .test-play-button:hover{
        transform: translateX(-50%) scale(1.03);
        filter: brightness(1.08);
        background: rgba(0, 255, 127, 0.22);
    }
    
    /* Bouton Normal (Orange/Or) */
    .main-play-button { 
        display: block;
        background: linear-gradient(135deg, #ffcc00, #ff9900); 
        color: #1e1e2d; font-size: 2.5em; font-weight: bold; 
        padding: 30px 80px; border-radius: 50px; text-decoration: none; 
        text-transform: uppercase; letter-spacing: 3px;
        box-shadow: 0 0 40px rgba(255, 153, 0, 0.6); 
        animation: pulse 2s infinite; 
        border: 2px solid #fff;
        transition: transform 0.2s, filter 0.2s;
    }
    .main-play-button:hover { transform: scale(1.05); filter: brightness(1.1); animation: none; }

    /* Bouton Deck Incomplet (Rouge) */
    .btn-incomplete {
        background: linear-gradient(135deg, #e74c3c, #c0392b);
        color: #fff;
        box-shadow: 0 0 40px rgba(231, 76, 60, 0.6);
        animation: pulseRed 2s infinite;
        font-size: 2em; /* Un peu plus petit pour le texte long */
        padding: 30px 50px;
    }
    .btn-incomplete:hover {
        background: linear-gradient(135deg, #ff6b6b, #e74c3c);
    }

    /* --- NAVIGATION BASSE (DOCK CENTRÉ) --- */
    .bottom-nav { 
        position: fixed; 
        bottom: 30px; 
        left: 50%; 
        transform: translateX(-50%); 
        
        width: auto; 
        min-width: 400px; 
        padding: 0 30px; 
        height: 75px; 
        
        background: rgba(42, 42, 62, 0.9); 
        border-radius: 40px; 
        border: 1px solid rgba(255,255,255,0.15); 
        
        display: flex; 
        justify-content: center; 
        gap: 40px; 
        align-items: center; 
        
        z-index: 100; 
        backdrop-filter: blur(12px); 
        box-shadow: 0 10px 40px rgba(0,0,0,0.6); 
        
        animation: slideUp 0.8s ease-out 0.3s forwards; 
        opacity: 0;
    }
    
    .nav-item { 
        display: flex; flex-direction: column; align-items: center; 
        color: #aaa; text-decoration: none; transition: all 0.3s; 
        font-size: 0.85em; padding: 5px; 
        position: relative;
    }
    .nav-item:hover { color: #fff; transform: translateY(-8px); }
    .nav-item:hover::after {
        content: ''; position: absolute; bottom: -5px; width: 6px; height: 6px;
        background: #00ff7f; border-radius: 50%; box-shadow: 0 0 5px #00ff7f;
    }
    .nav-icon { font-size: 1.8em; margin-bottom: 2px; }

    /* VOLET AMIS */
    #friends-slider { 
        position: fixed; top: 100px; right: -260px; width: 260px; bottom: 120px; 
        background: rgba(30, 30, 45, 0.95); border-radius: 20px 0 0 20px; 
        padding: 15px; overflow-y: auto; transition: right 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
        z-index: 20; border-left: 2px solid #ff9900; box-shadow: -10px 0 30px rgba(0,0,0,0.5); 
        backdrop-filter: blur(10px);
    }
    #friends-slider:hover { right: 0; }
    
    .slider-handle {
        position: absolute; left: -40px; top: 50%; transform: translateY(-50%) rotate(-90deg);
        background: #ff9900; color: #1e1e2d; padding: 5px 15px; 
        border-radius: 10px 10px 0 0; font-weight: bold; cursor: pointer;
        box-shadow: 0 -5px 15px rgba(255, 153, 0, 0.4);
    }
    #friends-slider:hover .slider-handle { opacity: 0; }

    .friend-item { 
        display: flex; align-items: center; margin-bottom: 12px; padding: 10px; 
        background: rgba(255,255,255,0.05); border-radius: 10px; transition: background 0.2s; 
        border: 1px solid transparent;
    }
    .friend-item:hover { background: rgba(255,255,255,0.1); border-color: #00ff7f; }
    .friend-item img { width: 40px; height: 40px; border-radius: 50%; margin-right: 12px; border: 2px solid #555; }
    .friend-name { font-weight: bold; flex: 1; font-size: 1em; }
    .status { width: 10px; height: 10px; border-radius: 50%; background: #555; box-shadow: 0 0 5px #000; }
    .status.online { background: #00ff7f; box-shadow: 0 0 8px #00ff7f; }
    .notif { background: #ff4d4d; color: white; border-radius: 50%; padding: 2px 6px; font-size: 0.7em; margin-left: 5px; }

    /* Gamepad */
    .navigable.focused { outline: none; box-shadow: 0 0 0 3px #ffcc00, 0 0 20px #ffcc00; z-index: 20; border-radius: 8px; }

    .weekly-pack-modal {
        position: fixed;
        inset: 0;
        display: none;
        justify-content: center;
        align-items: center;
        background: rgba(5, 5, 12, 0.8);
        backdrop-filter: blur(8px);
        z-index: 1200;
    }
    .weekly-pack-modal.show { display: flex; }
    .weekly-pack-card {
        width: min(520px, 90vw);
        border-radius: 20px;
        background: linear-gradient(180deg, rgba(27, 17, 58, 0.96), rgba(13, 10, 34, 0.98));
        border: 1px solid rgba(164, 118, 255, 0.55);
        box-shadow: 0 0 35px rgba(120, 70, 220, 0.5);
        padding: 20px;
        color: #fff;
    }
    .weekly-pack-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 14px;
    }
    .weekly-pack-title { font-size: 1.4em; letter-spacing: 1.5px; color: #d9b9ff; }
    .weekly-pack-close {
        border: 1px solid rgba(255,255,255,0.2);
        background: rgba(255,255,255,0.08);
        color: #fff;
        border-radius: 8px;
        padding: 6px 10px;
        cursor: pointer;
    }
    .weekly-pack-open-zone {
        border: 1px dashed rgba(180, 133, 255, 0.55);
        border-radius: 14px;
        padding: 22px;
        text-align: center;
    }
    .weekly-engram {
        width: 110px;
        height: 110px;
        margin: 6px auto 12px auto;
        transform: rotate(45deg);
        border-radius: 20px;
        background: linear-gradient(135deg, rgba(157, 226, 255, 0.95), rgba(141, 83, 255, 0.95));
        box-shadow: 0 0 28px rgba(157, 103, 255, 0.95), 0 0 60px rgba(121, 74, 214, 0.45);
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
    }
    .weekly-engram.opening { animation: weeklyOpen 1.1s ease-in-out forwards; }
    .weekly-engram.clickable { cursor: pointer; }
    .weekly-engram.clickable:hover { transform: rotate(0deg) scale(1.04); }
    .weekly-engram.tap-pulse { animation: weeklyTapPulse 220ms ease-out; }
    .weekly-engram.is-image {
        transform: rotate(0deg);
        border-radius: 16px;
        border: 1px solid rgba(255,255,255,0.25);
    }
    @keyframes weeklyOpen {
        0% { transform: rotate(45deg) scale(1); filter: brightness(1); }
        50% { transform: rotate(225deg) scale(1.15); filter: brightness(1.35); }
        100% { transform: rotate(405deg) scale(0.15); opacity: 0; filter: brightness(1.8); }
    }
    @keyframes weeklyTapPulse {
        0% { transform: rotate(0deg) scale(1); }
        50% { transform: rotate(0deg) scale(1.08); }
        100% { transform: rotate(0deg) scale(1); }
    }
    .weekly-reward-list { margin-top: 14px; display: none; gap: 10px; }
    .weekly-reward-list.show { display: grid; }
    .weekly-reward-item {
        background: rgba(255,255,255,0.07);
        border: 1px solid rgba(175, 141, 255, 0.38);
        border-radius: 10px;
        padding: 10px 12px;
        font-size: 1em;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .invite-modal {
        position: fixed;
        inset: 0;
        display: none;
        justify-content: center;
        align-items: center;
        background: rgba(4, 4, 10, 0.75);
        backdrop-filter: blur(6px);
        z-index: 1400;
    }
    .invite-modal.show { display: flex; }
    .invite-card {
        width: min(460px, 92vw);
        border-radius: 16px;
        background: linear-gradient(180deg, rgba(26, 18, 49, 0.96), rgba(12, 9, 30, 0.98));
        border: 1px solid rgba(173, 128, 255, 0.55);
        box-shadow: 0 0 35px rgba(123, 74, 221, 0.55);
        padding: 18px;
        color: #fff;
    }
    .invite-title {
        color: #d9b9ff;
        letter-spacing: 1px;
        font-size: 1.2em;
        margin-bottom: 8px;
        text-transform: uppercase;
    }
    .invite-text {
        color: #ece3ff;
        margin-bottom: 14px;
        line-height: 1.4;
    }
    .invite-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
    }
    .invite-btn {
        border: 1px solid rgba(255,255,255,0.22);
        background: rgba(255,255,255,0.08);
        color: #fff;
        border-radius: 10px;
        padding: 8px 14px;
        font-family: 'Rajdhani', sans-serif;
        font-weight: 700;
        letter-spacing: 0.8px;
        cursor: pointer;
    }
    .invite-btn.accept {
        border-color: rgba(0,255,127,0.6);
        background: rgba(0,255,127,0.18);
        color: #b9ffd9;
    }
    .invite-btn.decline {
        border-color: rgba(255,128,128,0.5);
        background: rgba(255,120,120,0.14);
        color: #ffd3d3;
    }

    /* Chargement initial : images en cache (SW) avant le lobby */
    #lobby-loading-overlay {
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.82);
        z-index: 30000;
        display: flex;
        align-items: center;
        justify-content: center;
        backdrop-filter: blur(8px);
    }
    #lobby-loading-overlay .lobby-loading-box {
        width: min(520px, 90vw);
        background: rgba(18, 10, 36, 0.88);
        border: 1px solid rgba(175, 124, 255, 0.45);
        border-radius: 18px;
        padding: 24px;
        box-shadow: 0 0 40px rgba(120, 70, 220, 0.24);
    }
    #lobby-loading-overlay .lobby-loading-title {
        font-weight: 800;
        letter-spacing: 2px;
        text-transform: uppercase;
        color: #fff;
        margin-bottom: 10px;
    }
    #lobby-loading-overlay .lobby-loading-sub {
        color: #bbb;
        font-size: 0.95em;
        margin-bottom: 14px;
    }
    #lobby-loading-overlay .lobby-loading-track {
        height: 10px;
        background: rgba(255, 255, 255, 0.12);
        border-radius: 999px;
        overflow: hidden;
        border: 1px solid rgba(206, 164, 255, 0.22);
    }
    #lobby-loading-overlay #lobby-loading-bar {
        height: 100%;
        width: 0%;
        background: linear-gradient(90deg, #8f56ff, #6bcfff);
        box-shadow: 0 0 18px rgba(143, 86, 255, 0.45);
        transition: width 0.15s;
    }
    #lobby-loading-overlay #lobby-loading-txt {
        margin-top: 12px;
        color: #ddd;
        font-size: 0.9em;
    }
</style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div id="lobby-loading-overlay" aria-busy="true" aria-live="polite">
        <div class="lobby-loading-box">
            <div class="lobby-loading-title">Chargement…</div>
            <div id="lobby-loading-sub" class="lobby-loading-sub">Préparation des images</div>
            <div class="lobby-loading-track">
                <div id="lobby-loading-bar"></div>
            </div>
            <div id="lobby-loading-txt">0%</div>
        </div>
    </div>
    
    <div class="header-container">
        <a href="profile.php" class="header-banner-link navigable">
            <div class="header-banner">
                <img class="header-avatar" src="<?= htmlspecialchars($avatar_path) ?>" alt="Avatar">
                <div class="header-info">
                    <div class="pseudo"><?= htmlspecialchars($pseudo) ?></div>
                    <div class="level-container">
                        <span>NIV. <?= htmlspecialchars($niveau) ?></span>
                        <div class="xp-bar"><div class="xp-fill" style="width: <?= htmlspecialchars($xp_percentage) ?>%;"></div></div>
                    </div>
                </div>
            </div>
        </a>
        <div class="resource-box">
            <span>💰</span> <span class="gold-val"><?= htmlspecialchars($gold) ?></span>
        </div>
    </div>

    <div class="main-content">
        <div class="play-btn-wrapper">
            <?php if ($is_deck_valid): ?>
                <a href="choose_opponent.php" class="main-play-button navigable">
                    <?= $lang['battle_button'] ?? 'BATAILLE' ?>
                </a>
                <a href="start_solo_test.php" class="test-play-button navigable">TESTER</a>
            <?php else: ?>
                <a href="collection.php" class="main-play-button btn-incomplete navigable">
                    DECK INCOMPLET (<?= $deck_count ?>/8)
                </a>
            <?php endif; ?>
        </div>
        <div class="weekly-pack-wrapper">
            <button id="weekly-pack-btn" class="weekly-pack-btn navigable" type="button" title="Cadeau journalier">
                <div class="engram-core">
                    <img id="lobby-engram-preview" src="assets/commun.png" alt="Engramme">
                </div>
                <div class="engram-tier-label" id="lobby-engram-tier">COMMUNE</div>
                ENGRAMME
            </button>
            <div class="weekly-pack-status" id="weekly-pack-status">Chargement...</div>
        </div>
    </div>

    <div id="friends-slider">
        <div class="slider-handle">AGENTS</div>
        <h3 style="margin-top:0; color:#ff9900; border-bottom:1px solid #444; padding-bottom:10px;">MES AGENTS</h3>
        
        <?php if(empty($friends)): ?>
            <p style="color:#aaa; font-style:italic;">Aucun agent connecté.</p>
        <?php else: foreach($friends as $friend): ?>
            <?php
                $avatar_url = $friend['Avatar']
                    ? cyberrush_avatar_src_lookup($avatarSrcMap, $friend['Avatar'])
                    : 'https://placehold.co/40x40/333/fff?text=?';
                $status_class = $friend['is_online'] ? 'online' : '';
            ?>
            <a href="chat.php?friend_id=<?= $friend['ID_Users'] ?>" class="navigable" style="text-decoration: none; color: inherit;">
                <div class="friend-item">
                    <img src="<?= htmlspecialchars($avatar_url) ?>" alt="Avatar">
                    <div class="friend-name">
                        <?= htmlspecialchars($friend['Pseudo']) ?>
                        <?php if ($friend['unread_messages'] > 0): ?>
                            <span class="notif"><?= $friend['unread_messages'] ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="status <?= $status_class ?>"></div>
                </div>
            </a>
        <?php endforeach; endif; ?>
    </div>

    <nav class="bottom-nav">
        <a href="shop.php" class="nav-item navigable"><span class="nav-icon">🛒</span><span><?= $lang['nav_shop'] ?? 'MARCHÉ' ?></span></a>
        <a href="collection.php" class="nav-item navigable"><span class="nav-icon">🃏</span><span><?= $lang['nav_cards'] ?? 'CASERNE' ?></span></a>
        <a href="leaderboard.php" class="nav-item navigable"><span class="nav-icon">🏆</span><span>CLASSEMENT</span></a>
        <a href="friends.php" class="nav-item navigable"><span class="nav-icon">👥</span><span><?= $lang['nav_friends'] ?? 'AMI' ?></span></a>
        <a href="settings.php" class="nav-item navigable"><span class="nav-icon">⚙️</span><span><?= $lang['nav_settings'] ?? 'SYSTÈME' ?></span></a>
    </nav>

    <script src="image_cache_warmup.js"></script>
    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>

    <script>
        // Logique Heartbeat & Invitations
        let weeklyPackState = { canOpen: false, remaining: 0, bonusOpens: 0 };
        let weeklyPackTick = null;
        let lobbyEngramTimer = null;
        let lobbyEngramIndex = 0;
        let packOpenSession = null;
        const RARITY_ORDER = ['commune', 'peu_commun', 'rare', 'epique', 'exotique'];
        const ENGRAM_ASSETS = {
            commun: 'assets/commun.png',
            peu_commun: 'assets/peu_commun.png',
            rare: 'assets/rare.png',
            legendaire: 'assets/legendaire.png',
            exotique: 'assets/exotique.png'
        };
        const LOBBY_ENGRAM_FLOW = [
            { key: 'commun', label: 'COMMUNE' },
            { key: 'peu_commun', label: 'PEU COMMUN' },
            { key: 'rare', label: 'RARE' },
            { key: 'legendaire', label: 'LÉGENDAIRE' },
            { key: 'exotique', label: 'EXOTIQUE' },
        ];

        async function lobbyImageWarmup() {
            const overlay = document.getElementById('lobby-loading-overlay');
            const bar = document.getElementById('lobby-loading-bar');
            const txt = document.getElementById('lobby-loading-txt');
            const sub = document.getElementById('lobby-loading-sub');
            const setPct = (p) => {
                if (bar) bar.style.width = `${p}%`;
                if (txt) txt.textContent = `${p}%`;
            };
            if (sub) sub.textContent = 'Mise en cache des images…';
            try {
                if (!window.CyberRushImageCache) {
                    setPct(100);
                    if (overlay) { overlay.style.display = 'none'; overlay.removeAttribute('aria-busy'); }
                    return;
                }
                await CyberRushImageCache.ensureSw();
                const urls = [];
                document.querySelectorAll('.header-avatar, #friends-slider img, #lobby-engram-preview').forEach((img) => {
                    if (!img || !img.src) return;
                    const s = String(img.src);
                    if (s.startsWith('data:')) return;
                    urls.push(s);
                });
                Object.keys(ENGRAM_ASSETS).forEach((k) => {
                    const rel = ENGRAM_ASSETS[k];
                    if (rel) {
                        try { urls.push(new URL(rel, document.baseURI).href); } catch (e) { urls.push(rel); }
                    }
                });
                setPct(0);
                await CyberRushImageCache.preloadUrls(urls, (p) => setPct(Math.min(95, p)), { globalTimeoutMs: 20000 });
            } catch (e) {}
            setPct(100);
            if (overlay) {
                overlay.style.display = 'none';
                overlay.removeAttribute('aria-busy');
            }
        }

        function formatDuration(sec) {
            const s = Math.max(0, parseInt(sec || 0, 10));
            const d = Math.floor(s / 86400);
            const h = Math.floor((s % 86400) / 3600);
            const m = Math.floor((s % 3600) / 60);
            return `${d}j ${h}h ${m}m`;
        }

        function renderWeeklyPackStatus() {
            const btn = document.getElementById('weekly-pack-btn');
            const status = document.getElementById('weekly-pack-status');
            if (!btn || !status) return;
            if (weeklyPackState.canOpen) {
                btn.disabled = false;
                status.textContent = (weeklyPackState.bonusOpens > 0)
                    ? `Disponible maintenant (bonus x${weeklyPackState.bonusOpens})`
                    : 'Disponible maintenant';
            } else {
                btn.disabled = true;
                status.textContent = 'Prochaine caisse: ' + formatDuration(weeklyPackState.remaining);
            }
        }

        function updateLobbyEngramPreview() {
            const img = document.getElementById('lobby-engram-preview');
            const label = document.getElementById('lobby-engram-tier');
            if (!img || !label) return;
            const cur = LOBBY_ENGRAM_FLOW[lobbyEngramIndex % LOBBY_ENGRAM_FLOW.length];
            const src = ENGRAM_ASSETS[cur.key] || ENGRAM_ASSETS.commun;
            img.src = src;
            label.textContent = cur.label;
            lobbyEngramIndex = (lobbyEngramIndex + 1) % LOBBY_ENGRAM_FLOW.length;
        }

        function startLobbyEngramPreview() {
            if (lobbyEngramTimer) clearInterval(lobbyEngramTimer);
            updateLobbyEngramPreview();
            lobbyEngramTimer = setInterval(updateLobbyEngramPreview, 1800);
        }

        async function loadWeeklyPackStatus() {
            try {
                const res = await fetch('weekly_pack.php?action=status');
                const data = await res.json();
                if (!data || !data.success) return;
                weeklyPackState.canOpen = !!data.can_open;
                weeklyPackState.remaining = Number(data.remaining_seconds || 0);
                weeklyPackState.bonusOpens = Math.max(0, Number(data.bonus_opens || 0));
                renderWeeklyPackStatus();
            } catch (e) {}
        }

        function startWeeklyPackTimer() {
            if (weeklyPackTick) clearInterval(weeklyPackTick);
            weeklyPackTick = setInterval(() => {
                if (weeklyPackState.canOpen) return;
                weeklyPackState.remaining = Math.max(0, weeklyPackState.remaining - 1);
                if (weeklyPackState.remaining <= 0) {
                    weeklyPackState.canOpen = true;
                }
                renderWeeklyPackStatus();
            }, 1000);
        }

        function showWeeklyPackModal() {
            const modal = document.getElementById('weekly-pack-modal');
            if (!modal) return;
            modal.classList.add('show');
        }

        function hideWeeklyPackModal() {
            const modal = document.getElementById('weekly-pack-modal');
            if (!modal) return;
            modal.classList.remove('show');
        }

        function renderWeeklyRewards(rewards) {
            const list = document.getElementById('weekly-reward-list');
            if (!list) return;
            list.innerHTML = '';
            (rewards || []).forEach((r) => {
                const row = document.createElement('div');
                row.className = 'weekly-reward-item';
                if (r.type === 'gold') {
                    row.innerHTML = `<span>💰 Or</span><strong>+${Number(r.amount || 0)}</strong>`;
                } else if (r.type === 'cards') {
                    row.innerHTML = `<span>🃏 ${String(r.unit_name || 'Unité')}</span><strong>+${Number(r.count || 0)}</strong>`;
                } else {
                    row.innerHTML = `<span>Récompense</span><strong>OK</strong>`;
                }
                list.appendChild(row);
            });
            list.classList.add('show');
        }

        function setEngramVisualByRarity(rarity) {
            const engram = document.getElementById('weekly-engram');
            if (!engram) return;
            const r = String(rarity || 'commune').toLowerCase();

            // Reset
            engram.classList.remove('is-image');
            engram.classList.remove('clickable');
            engram.style.backgroundImage = '';
            engram.style.backgroundColor = '';
            engram.style.filter = '';

            const setImage = (src, glow) => {
                engram.classList.add('is-image');
                engram.style.backgroundImage = `url('${src}')`;
                engram.style.filter = glow || 'drop-shadow(0 0 14px rgba(157, 103, 255, 0.8))';
            };

            if (r === 'exotique') {
                setImage(ENGRAM_ASSETS.exotique, 'drop-shadow(0 0 18px rgba(255, 196, 94, 0.85))');
                return;
            }
            if (r === 'epique') {
                setImage(ENGRAM_ASSETS.legendaire, 'drop-shadow(0 0 18px rgba(183, 130, 255, 0.9))');
                return;
            }
            if (r === 'rare') {
                setImage(ENGRAM_ASSETS.rare, 'drop-shadow(0 0 14px rgba(120, 170, 255, 0.8))');
                return;
            }
            if (r === 'peu_commun' || r === 'uncommon') {
                setImage(ENGRAM_ASSETS.peu_commun, 'drop-shadow(0 0 12px rgba(110, 255, 180, 0.75))');
                return;
            }
            if (r === 'commune' || r === 'commun' || r === 'common') {
                setImage(ENGRAM_ASSETS.commun, 'drop-shadow(0 0 10px rgba(220, 220, 220, 0.7))');
                return;
            }

            // Fallback final si valeur inattendue
            engram.style.background = 'linear-gradient(135deg, rgba(157, 226, 255, 0.95), rgba(141, 83, 255, 0.95))';
        }

        function rarityToIndex(rarity) {
            const r = String(rarity || 'commune').toLowerCase();
            const idx = RARITY_ORDER.indexOf(r);
            return idx >= 0 ? idx : 0;
        }

        function getRarityByIndex(idx) {
            return RARITY_ORDER[Math.max(0, Math.min(RARITY_ORDER.length - 1, idx))] || 'commune';
        }

        function finalizePackSession(data) {
            const hint = document.getElementById('weekly-pack-hint');
            if (hint) {
                hint.textContent = `Rareté finale: ${String(data.rarity || 'commune').toUpperCase()} !`;
            }
            setEngramVisualByRarity(data.rarity || 'commune');
            renderWeeklyRewards(data.rewards || []);

            const goldEl = document.querySelector('.gold-val');
            if (goldEl && typeof data.gold === 'number') {
                goldEl.textContent = String(data.gold);
            }

                weeklyPackState.canOpen = !!data.can_open;
            weeklyPackState.remaining = Number(data.remaining_seconds || 0);
                weeklyPackState.bonusOpens = Math.max(0, Number(data.bonus_opens || 0));
            renderWeeklyPackStatus();
            packOpenSession = null;
        }

        function handleEngramTap() {
            const engram = document.getElementById('weekly-engram');
            const hint = document.getElementById('weekly-pack-hint');
            if (!engram || !hint || !packOpenSession || !packOpenSession.active) return;
            if (packOpenSession.step >= 5) return;

            const stepIdx = packOpenSession.step;
            const upgraded = !!packOpenSession.rollSteps[stepIdx];
            if (upgraded && packOpenSession.currentRarityIndex < (RARITY_ORDER.length - 1)) {
                packOpenSession.currentRarityIndex += 1;
            }
            packOpenSession.step += 1;

            const rarityNow = getRarityByIndex(packOpenSession.currentRarityIndex);
            setEngramVisualByRarity(rarityNow);
            engram.classList.remove('tap-pulse');
            void engram.offsetWidth;
            engram.classList.add('tap-pulse');
            engram.classList.add('clickable');

            const resText = upgraded ? 'UPGRADE !' : 'Pas d’upgrade.';
            hint.textContent = `Chance ${packOpenSession.step}/5 - ${resText}`;

            if (packOpenSession.step >= 5) {
                setTimeout(() => finalizePackSession(packOpenSession.serverData), 280);
            }
        }

        async function openWeeklyPack() {
            const engram = document.getElementById('weekly-engram');
            const list = document.getElementById('weekly-reward-list');
            const hint = document.getElementById('weekly-pack-hint');
            if (!engram || !list || !hint) return;
            if (packOpenSession && packOpenSession.active) return;

            list.classList.remove('show');
            list.innerHTML = '';
            engram.classList.remove('opening');
            setEngramVisualByRarity('commune');
            void engram.offsetWidth;
            engram.classList.add('opening');
            hint.textContent = 'Décodage de l’engramme...';

            let data = null;
            try {
                const res = await fetch('weekly_pack.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'open' })
                });
                data = await res.json();
            } catch (e) {}

            setTimeout(() => {
                if (!data || !data.success) {
                    hint.textContent = (data && data.message) ? data.message : 'Erreur pendant l’ouverture.';
                    loadWeeklyPackStatus();
                    return;
                }

                packOpenSession = {
                    active: true,
                    step: 0,
                    currentRarityIndex: 0,
                    rollSteps: Array.isArray(data.roll_steps) ? data.roll_steps.slice(0, 5) : [false, false, false, false, false],
                    serverData: data,
                };

                // L'animation "opening" finit en opacity 0 (forwards): reset impératif.
                engram.classList.remove('opening');
                engram.style.opacity = '1';
                engram.style.transform = '';
                setEngramVisualByRarity('commune');
                engram.classList.add('clickable');
                hint.textContent = 'Clique sur l’engramme (1/5)...';
            }, 1150);
        }

        function initWeeklyPackUi() {
            const btn = document.getElementById('weekly-pack-btn');
            const closeBtn = document.getElementById('weekly-pack-close');
            const openBtn = document.getElementById('weekly-pack-open-btn');
            if (!btn || !closeBtn || !openBtn) return;

            btn.addEventListener('click', () => {
                if (!weeklyPackState.canOpen) return;
                showWeeklyPackModal();
            });
            closeBtn.addEventListener('click', hideWeeklyPackModal);
            openBtn.addEventListener('click', openWeeklyPack);
            const engram = document.getElementById('weekly-engram');
            if (engram) {
                engram.addEventListener('click', handleEngramTap);
            }
            setEngramVisualByRarity('commune');
        }

        let pendingInvite = null;

        function showInviteModal(inv) {
            const modal = document.getElementById('invite-modal');
            const text = document.getElementById('invite-text');
            if (!modal || !text) return;
            pendingInvite = inv;
            text.textContent = `Invitation reçue de ${String(inv.Sender_Pseudo || 'un joueur')} ! Accepter le duel ?`;
            modal.classList.add('show');
        }

        function hideInviteModal() {
            const modal = document.getElementById('invite-modal');
            if (!modal) return;
            modal.classList.remove('show');
            pendingInvite = null;
        }

        async function checkInvitations() {
            try {
                const response = await fetch('check_invitations.php');
                const result = await response.json();
                if (result.success && result.invitation) {
                    const inv = result.invitation;
                    if (sessionStorage.getItem('last_invite_id') !== inv.ID_Invite.toString()) {
                        showInviteModal(inv);
                        sessionStorage.setItem('last_invite_id', inv.ID_Invite);
                    }
                }
            } catch (error) { console.error("Erreur invit:", error); }
        }
        setInterval(checkInvitations, 5000);

        function sendHeartbeat() {
            fetch('heartbeat.php').catch(error => console.error("Erreur heartbeat:", error));
        }
        sendHeartbeat();
        setInterval(sendHeartbeat, 20000);

        window.addEventListener('DOMContentLoaded', () => {
            (async () => {
                await lobbyImageWarmup();
                initWeeklyPackUi();
                loadWeeklyPackStatus();
                startWeeklyPackTimer();
                startLobbyEngramPreview();
            })();

            const inviteAccept = document.getElementById('invite-accept-btn');
            const inviteDecline = document.getElementById('invite-decline-btn');
            if (inviteAccept) {
                inviteAccept.addEventListener('click', () => {
                    if (!pendingInvite) return;
                    const id = pendingInvite.ID_Invite;
                    hideInviteModal();
                    window.location.href = `accept_invite.php?invite_id=${id}`;
                });
            }
            if (inviteDecline) {
                inviteDecline.addEventListener('click', () => hideInviteModal());
            }
        });
    </script>

    <div id="weekly-pack-modal" class="weekly-pack-modal" aria-hidden="true">
        <div class="weekly-pack-card">
            <div class="weekly-pack-head">
                <div class="weekly-pack-title">CADEAU JOURNALIER</div>
                <button id="weekly-pack-close" class="weekly-pack-close" type="button">Fermer</button>
            </div>
            <div class="weekly-pack-open-zone">
                <div id="weekly-engram" class="weekly-engram"></div>
                <div id="weekly-pack-hint" style="color:#d4c9ff;">Clique sur "Ouvrir" pour décoder l’engramme.</div>
                <div id="weekly-reward-list" class="weekly-reward-list"></div>
                <button id="weekly-pack-open-btn" class="main-play-button" type="button" style="font-size:1.1em; padding:12px 26px; margin-top:14px;">
                    OUVRIR LE PACK
                </button>
            </div>
        </div>
    </div>

    <div id="invite-modal" class="invite-modal" aria-hidden="true">
        <div class="invite-card">
            <div class="invite-title">Invitation de duel</div>
            <div id="invite-text" class="invite-text">Une invitation est en attente.</div>
            <div class="invite-actions">
                <button id="invite-decline-btn" type="button" class="invite-btn decline">Refuser</button>
                <button id="invite-accept-btn" type="button" class="invite-btn accept">Accepter</button>
            </div>
        </div>
    </div>
</body>
</html>