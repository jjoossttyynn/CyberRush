<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

// Vérifie si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Choisir l'adversaire - RushData</title>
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

        .container {
            background: rgba(30, 30, 45, 0.85);
            padding: 60px 50px;
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0,0,0,0.8), inset 0 0 20px rgba(0, 255, 127, 0.1);
            width: 90%;
            max-width: 450px;
            text-align: center;
            backdrop-filter: blur(15px);
            border: 2px solid rgba(0, 255, 127, 0.3);
            animation: slideUp 0.6s ease-out;
        }

        @keyframes slideUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        h2 {
            font-size: 2.5em;
            color: #ff9900;
            margin-top: 0;
            margin-bottom: 40px;
            text-transform: uppercase;
            letter-spacing: 3px;
            text-shadow: 0 0 15px rgba(255, 153, 0, 0.6);
        }
        
        .subtitle {
            font-size: 1.2em;
            color: #aaa;
            margin-bottom: 30px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        button {
            width: 100%;
            padding: 18px;
            margin: 10px 0;
            border: none;
            border-radius: 12px;
            font-size: 1.4em;
            font-weight: bold;
            cursor: pointer;
            text-transform: uppercase;
            font-family: 'Rajdhani', sans-serif;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            letter-spacing: 1px;
        }

        /* Bouton Aléatoire (Vert Néon) */
        .btn-random {
            background: linear-gradient(135deg, #00ff7f, #00b359);
            color: #1e1e2d;
            box-shadow: 0 0 15px rgba(0, 255, 127, 0.4);
        }
        .btn-random:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 255, 127, 0.6);
            filter: brightness(1.1);
        }

        /* Bouton Inviter (Orange Néon) */
        .btn-invite {
            background: linear-gradient(135deg, #ffcc00, #ff9900);
            color: #1e1e2d;
            box-shadow: 0 0 15px rgba(255, 204, 0, 0.4);
        }
        .btn-invite:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(255, 204, 0, 0.6);
            filter: brightness(1.1);
        }

        .back-link { 
            display: inline-block;
            margin-top: 35px;
            color: #fff;
            text-decoration: none;
            font-weight: bold;
            font-size: 1.2em;
            transition: 0.3s;
            border: 1px solid #555;
            background: rgba(255, 255, 255, 0.05);
            padding: 12px 25px;
            border-radius: 30px;
            text-transform: uppercase;
        }
        .back-link:hover {
            color: #e74c3c;
            border-color: #e74c3c;
            background: rgba(231, 76, 60, 0.1);
            box-shadow: 0 0 15px rgba(231, 76, 60, 0.3);
        }

        /* Gamepad Focus */
        .navigable.focused {
            outline: none;
            box-shadow: 0 0 0 3px #ffcc00, 0 0 25px rgba(255, 204, 0, 0.8);
            transform: scale(1.05);
            z-index: 10;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="container">
        <h2>DÉFI EN APPROCHE</h2>
        <div class="subtitle">// Sélectionnez votre cible</div>

        <form method="POST" action="find_random_game.php">
            <button type="submit" class="btn-random navigable">🎲 ENNEMI ALÉATOIRE</button>
        </form>

        <a href="invite_friend.php" style="text-decoration: none;">
             <button type="button" class="btn-invite navigable">🤝 INVITER UN AGENT</button>
        </a>

        <a href="game_lobby.php" class="back-link navigable">⬅ ABANDONNER</a>
    </div>

    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>
</body>
</html>