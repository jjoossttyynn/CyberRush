<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'init_lang.php';
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }

$user_id = $_SESSION['user_id'];
$message = ''; $message_type = '';

// Langue
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_lang') {
    $new_lang = $_POST['lang'];
    if (in_array($new_lang, ['fr', 'en'])) {
        $_SESSION['lang'] = $new_lang;
        include __DIR__ . '/lang/' . $new_lang . '.php';
        $message = $lang['lang_changed_success']; $message_type = 'success';
    }
}

// Logout
if (isset($_GET['logout'])) { session_destroy(); header("Location: login.php"); exit(); }

$current_lang = $_SESSION['lang'] ?? 'fr';
?>

<!DOCTYPE html>
<html lang="<?= $current_lang ?>">
<head>
    <meta charset="UTF-8">
    <title><?= $lang['settings_title'] ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { font-family: 'Rajdhani', sans-serif; background: #1e1e2d; color: #fff; margin: 0; padding: 20px; display: flex; justify-content: center; align-items: center; min-height: 100vh; overflow-x: hidden; }
        #background-video { position: fixed; right: 0; bottom: 0; min-width: 100%; min-height: 100%; width: auto; height: auto; z-index: -2; object-fit: cover; opacity: 0.5; }
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: radial-gradient(circle, rgba(30,30,45,0.6) 0%, rgba(10,10,20,0.95) 100%); z-index: -1; }
        
        .container { 
            max-width: 500px; width: 90%; background: rgba(42, 42, 62, 0.9); 
            padding: 40px; border-radius: 15px; box-shadow: 0 0 50px rgba(0, 0, 0, 0.8); 
            position: relative; z-index: 1; backdrop-filter: blur(10px); 
            border: 1px solid rgba(255, 255, 255, 0.1); text-align: center; 
        }
        
        h1 { color: #ff9900; margin-bottom: 20px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); padding-bottom: 15px; text-transform: uppercase; letter-spacing: 2px; text-shadow: 0 0 10px rgba(255, 153, 0, 0.5); }
        h2 { color: #00ff7f; margin: 20px 0 15px 0; font-size: 1.2em; text-transform: uppercase; text-align: left; }

        .message { padding: 10px; margin-bottom: 15px; border-radius: 8px; font-weight: bold; }
        .success { background: rgba(39, 174, 96, 0.7); border: 1px solid #2ecc71; }
        
        /* --- STYLE SLIDERS CYBERPUNK --- */
        .slider-container { margin-bottom: 15px; text-align: left; }
        .slider-label { display: flex; justify-content: space-between; font-size: 0.9em; color: #ccc; margin-bottom: 5px; }
        .music-select {
            width: 100%;
            margin-top: 8px;
            padding: 10px 12px;
            border-radius: 8px;
            border: 1px solid #4a4a6a;
            background: rgba(20, 20, 35, 0.9);
            color: #fff;
            font-family: 'Rajdhani', sans-serif;
            font-size: 0.95em;
            box-sizing: border-box;
        }
        .music-select:focus { outline: 2px solid #00bfff; border-color: transparent; }
        
        input[type=range] {
            -webkit-appearance: none; width: 100%; background: transparent; cursor: pointer;
        }
        input[type=range]:focus { outline: none; }
        
        /* La barre (Track) */
        input[type=range]::-webkit-slider-runnable-track {
            width: 100%; height: 8px; background: #333; border-radius: 4px; border: 1px solid #555;
        }
        
        /* Le curseur (Thumb) */
        input[type=range]::-webkit-slider-thumb {
            -webkit-appearance: none; height: 20px; width: 20px; border-radius: 50%;
            background: #00ff7f; margin-top: -7px; /* Centrer verticalement */
            box-shadow: 0 0 10px #00ff7f; transition: transform 0.1s;
        }
        input[type=range]::-webkit-slider-thumb:hover { transform: scale(1.2); }

        /* Couleurs différentes pour chaque slider */
        #music-slider::-webkit-slider-thumb { background: #00bfff; box-shadow: 0 0 10px #00bfff; }
        #sfx-slider::-webkit-slider-thumb { background: #ff9900; box-shadow: 0 0 10px #ff9900; }

        /* BOUTONS */
        button { padding: 10px 20px; border: none; border-radius: 8px; background: rgba(60, 60, 90, 0.6); color: #fff; font-size: 1em; font-weight: bold; cursor: pointer; transition: 0.2s; border: 1px solid rgba(255, 255, 255, 0.2); margin: 5px; font-family: 'Rajdhani'; }
        button:hover { background: rgba(80, 80, 110, 0.8); }
        button.selected-lang { background: rgba(255, 153, 0, 0.2); color: #ffcc00; border-color: #ff9900; }
        
        .logout-button { background: rgba(231, 76, 60, 0.2); color: #ff6b6b; border-color: #c0392b; width: 100%; margin-top: 20px; }
        .logout-button:hover { background: rgba(231, 76, 60, 0.4); color: #fff; }
        
        .back-link { display: block; margin-top: 30px; color: #ff9900; text-decoration: none; font-weight: bold; }
        .back-link:hover { color: #ffcc00; }
        
        .navigable.focused { outline: none; box-shadow: 0 0 0 3px #ffcc00; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="container">
        <h1><?= $lang['settings_title'] ?></h1>
        <?php if ($message): ?><div class="message success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

        <h2>MIXAGE AUDIO</h2>
        
        <div class="slider-container">
            <div class="slider-label"><span>🔊 GÉNÉRAL</span><span id="lbl-master">100%</span></div>
            <input type="range" id="master-slider" class="navigable" min="0" max="1" step="0.05" value="1">
        </div>

        <div class="slider-container">
            <div class="slider-label"><span>🎵 MUSIQUE</span><span id="lbl-music">100%</span></div>
            <input type="range" id="music-slider" class="navigable" min="0" max="1" step="0.05" value="1">
            <select id="music-track-select" class="music-select navigable" aria-label="Choix musique de fond">
                <option value="background_music.mp3">background_music.mp3</option>
                <option value="background_music2.mp3">background_music2.mp3</option>
            </select>
        </div>

        <div class="slider-container">
            <div class="slider-label"><span>💥 EFFETS (SFX)</span><span id="lbl-sfx">100%</span></div>
            <input type="range" id="sfx-slider" class="navigable" min="0" max="1" step="0.05" value="1">
        </div>

        <h2><?= $lang['language_section'] ?></h2>
        <div>
            <form method="POST" style="display:inline;"><input type="hidden" name="action" value="change_lang"><input type="hidden" name="lang" value="fr"><button type="submit" class="navigable <?= ($current_lang === 'fr') ? 'selected-lang' : '' ?>">🇫🇷 FR</button></form>
            <form method="POST" style="display:inline;"><input type="hidden" name="action" value="change_lang"><input type="hidden" name="lang" value="en"><button type="submit" class="navigable <?= ($current_lang === 'en') ? 'selected-lang' : '' ?>">🇬🇧 EN</button></form>
        </div>

        <a href="settings.php?logout=true" class="navigable" style="text-decoration:none;">
            <button type="button" class="logout-button"><?= $lang['logout_button'] ?></button>
        </a>
        
        <a href="game_lobby.php" class="back-link navigable">⬅ <?= $lang['back_to_lobby'] ?></a>
    </div>

    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>

    <script>
        // Initialisation des sliders avec les valeurs stockées (ou 1.0 par défaut)
        const sMaster = document.getElementById('master-slider');
        const sMusic = document.getElementById('music-slider');
        const sSfx = document.getElementById('sfx-slider');
        const sTrack = document.getElementById('music-track-select');
        const trackToSrc = {
            'background_music.mp3': 'assets/sounds/background_music.mp3',
            'background_music2.mp3': 'assets/sounds/background_music2.mp3'
        };

        sMaster.value = localStorage.getItem('volMaster') !== null ? localStorage.getItem('volMaster') : 1;
        sMusic.value = localStorage.getItem('volMusic') !== null ? localStorage.getItem('volMusic') : 1;
        sSfx.value = localStorage.getItem('volSfx') !== null ? localStorage.getItem('volSfx') : 1;
        const savedTrack = localStorage.getItem('bgm_track') || 'background_music.mp3';
        sTrack.value = trackToSrc[savedTrack] ? savedTrack : 'background_music.mp3';

        function applySelectedTrack() {
            const bgMusic = document.getElementById('background-music');
            if (!bgMusic) return;

            const track = sTrack.value;
            localStorage.setItem('bgm_track', track);
            const targetSrc = trackToSrc[track] || trackToSrc['background_music.mp3'];
            const currentSrc = bgMusic.getAttribute('src') || '';
            if (currentSrc === targetSrc) return;

            const wasPlaying = !bgMusic.paused;
            bgMusic.setAttribute('src', targetSrc);
            bgMusic.load();

            const savedTime = parseFloat(localStorage.getItem('bgm_time_' + track) || '0') || 0;
            if (savedTime > 0) bgMusic.currentTime = savedTime;

            if (wasPlaying) {
                bgMusic.play().catch(()=>{});
            }
        }

        // Fonction pour tout mettre à jour
        function updateAllVolumes() {
            // Mise à jour Affichage %
            document.getElementById('lbl-master').innerText = Math.round(sMaster.value * 100) + '%';
            document.getElementById('lbl-music').innerText = Math.round(sMusic.value * 100) + '%';
            document.getElementById('lbl-sfx').innerText = Math.round(sSfx.value * 100) + '%';

            // Sauvegarde dans le navigateur
            localStorage.setItem('volMaster', sMaster.value);
            localStorage.setItem('volMusic', sMusic.value);
            localStorage.setItem('volSfx', sSfx.value);

            // Application immédiate via le manager global
            if (typeof applyGlobalVolume === "function") {
                applyGlobalVolume();
            }
        }

        // Écouteurs d'événements (Input = temps réel pendant le glissement)
        sMaster.addEventListener('input', updateAllVolumes);
        sMusic.addEventListener('input', updateAllVolumes);
        sTrack.addEventListener('change', () => {
            applySelectedTrack();
            updateAllVolumes();
        });
        
        sSfx.addEventListener('input', updateAllVolumes);

        // Premier appel pour l'affichage
        applySelectedTrack();
        updateAllVolumes();
    </script>
</body>
</html>