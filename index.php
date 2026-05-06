<!-- En-tete: page PHP/HTML du projet CyberRush. -->
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bienvenue - RushData</title>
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
            height: 100vh;
            margin: 0;
            overflow: hidden;
        }

        /* --- VIDÉO DE FOND --- */
        #background-video {
            position: fixed; right: 0; bottom: 0;
            min-width: 100%; min-height: 100%;
            width: auto; height: auto; z-index: -2;
            object-fit: cover; opacity: 0.4;
        }
        .overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: radial-gradient(circle, rgba(30,30,45,0.4) 0%, rgba(10,10,20,0.95) 100%);
            z-index: -1;
        }

        /* --- CONTENEUR PRINCIPAL --- */
        .container {
            background: rgba(42, 42, 62, 0.85);
            padding: 50px;
            border-radius: 20px;
            box-shadow: 0 0 40px rgba(0, 255, 127, 0.1);
            width: 90%;
            max-width: 500px;
            text-align: center;
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            animation: slideUp 0.8s ease-out;
            position: relative;
        }

        /* Bordure brillante animée (Optionnel, effet sympa) */
        .container::before {
            content: ''; position: absolute; top: -2px; left: -2px; right: -2px; bottom: -2px;
            background: linear-gradient(45deg, #00ff7f, transparent, #ff9900);
            z-index: -1; border-radius: 22px; opacity: 0.5;
        }

        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        h1 {
            font-size: 3.5em;
            color: #fff;
            margin-bottom: 10px;
            text-transform: uppercase;
            text-shadow: 0 0 15px rgba(255, 255, 255, 0.5);
            letter-spacing: 2px;
        }
        
        .highlight { color: #00ff7f; text-shadow: 0 0 15px #00ff7f; }

        p {
            font-size: 1.2em;
            color: #ccc;
            margin-bottom: 40px;
            font-weight: 500;
        }

        /* --- BOUTONS --- */
        .button-group {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .btn {
            display: block;
            width: 100%;
            padding: 15px 0;
            border-radius: 50px; /* Style "Pilule" */
            font-size: 1.4em;
            font-weight: bold;
            text-decoration: none;
            text-transform: uppercase;
            transition: all 0.2s;
            box-sizing: border-box;
            border: none;
            cursor: pointer;
            font-family: 'Rajdhani', sans-serif;
        }

        /* Bouton Connexion (Vert) */
        .btn-login {
            background: linear-gradient(90deg, #00ff7f, #00cc66);
            color: #1e1e2d;
            box-shadow: 0 0 20px rgba(0, 255, 127, 0.3);
        }
        .btn-login:hover {
            transform: scale(1.05);
            box-shadow: 0 0 30px rgba(0, 255, 127, 0.6);
        }

        /* Bouton Inscription (Orange/Contour) */
        .btn-register {
            background: transparent;
            color: #ff9900;
            border: 2px solid #ff9900;
            box-shadow: 0 0 10px rgba(255, 153, 0, 0.1);
        }
        .btn-register:hover {
            background: #ff9900;
            color: #1e1e2d;
            transform: scale(1.05);
            box-shadow: 0 0 30px rgba(255, 153, 0, 0.6);
        }

        /* Gamepad Focus */
        .navigable.focused {
            outline: none;
            transform: scale(1.1);
            z-index: 10;
            border-color: #fff;
        }

    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="container">
        <h1>PRÊT POUR LA <span class="highlight">BATAILLE</span> ?</h1>
        <p>Rejoins l'élite. Domine la grille. Deviens une légende.</p>
        
        <div class="button-group">
            <a href="login.php" class="btn btn-login navigable">CONNEXION</a>
            <a href="register.php" class="btn btn-register navigable">CRÉER UN COMPTE</a>
        </div>
    </div>

    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>
    
    <script>
        // Petit effet pour lancer la musique au premier clic n'importe où (contournement autoplay)
        document.body.addEventListener('click', () => {
            const bgMusic = document.getElementById('background-music');
            if(bgMusic.paused) {
                bgMusic.volume = 0.3;
                bgMusic.play().catch(e => console.log("Audio autoplay prevented"));
            }
        }, { once: true });
    </script>
</body>
</html>