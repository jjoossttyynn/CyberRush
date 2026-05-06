<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Recherche d'adversaire - RushData</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { 
            margin: 0; 
            font-family: 'Rajdhani', sans-serif; 
            background: #1e1e2d; 
            color: #fff; 
            overflow: hidden; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            height: 100vh; 
        }
        
        /* Fond vidéo et overlay (même style que le jeu) */
        #background-video { 
            position: fixed; 
            right: 0; 
            bottom: 0; 
            min-width: 100%; 
            min-height: 100%; 
            width: auto; 
            height: auto; 
            z-index: -2; 
            object-fit: cover; 
            opacity: 0.3; 
        }
        .overlay { 
            position: fixed; 
            top: 0; 
            left: 0; 
            width: 100%; 
            height: 100%; 
            background: radial-gradient(circle, rgba(30,30,45,0.6) 0%, rgba(10,10,20,0.95) 100%); 
            z-index: -1; 
        }

        /* Panneau central Glassmorphism */
        .glass-panel { 
            background: rgba(30, 30, 45, 0.85); 
            backdrop-filter: blur(15px); 
            padding: 50px 80px; 
            border: 2px solid #00ff7f; 
            border-radius: 20px; 
            box-shadow: 0 0 30px rgba(0, 255, 127, 0.2);
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 20px;
            z-index: 10;
        }

        h1 {
            margin: 0;
            font-size: 2.5em;
            color: #fff;
            text-transform: uppercase;
            letter-spacing: 2px;
            text-shadow: 0 0 10px rgba(255, 255, 255, 0.5);
        }

        p {
            color: #aaa;
            font-size: 1.2em;
            margin-bottom: 20px;
        }

        /* Animation de Radar */
        .radar-container {
            position: relative;
            width: 150px;
            height: 150px;
            margin: 20px 0;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .radar-core {
            width: 30px;
            height: 30px;
            background: #00ff7f;
            border-radius: 50%;
            box-shadow: 0 0 20px #00ff7f, 0 0 40px #00ff7f;
            z-index: 2;
        }

        .radar-ring {
            position: absolute;
            width: 100%;
            height: 100%;
            border-radius: 50%;
            border: 2px solid #00ff7f;
            opacity: 0;
            animation: pulseRing 2s infinite ease-out;
        }

        .radar-ring:nth-child(2) { animation-delay: 0.6s; }
        .radar-ring:nth-child(3) { animation-delay: 1.2s; }

        @keyframes pulseRing {
            0% { transform: scale(0.2); opacity: 1; border-width: 4px; }
            100% { transform: scale(1.5); opacity: 0; border-width: 1px; }
        }

        /* Bouton Quitter */
        .btn { 
            padding: 15px 40px; 
            font-family: 'Rajdhani'; 
            font-size: 1.2em; 
            font-weight: bold; 
            border: none; 
            border-radius: 30px; 
            cursor: pointer; 
            text-transform: uppercase; 
            text-decoration: none; 
            display: inline-flex; 
            align-items: center; 
            justify-content: center; 
            transition: all 0.3s ease;
        }
        
        .btn-quit { 
            background: rgba(231, 76, 60, 0.1); 
            border: 2px solid #e74c3c; 
            color: #e74c3c; 
            box-shadow: 0 0 10px rgba(231, 76, 60, 0.2);
        }

        .btn-quit:hover {
            background: rgba(231, 76, 60, 0.3);
            box-shadow: 0 0 20px rgba(231, 76, 60, 0.5);
            transform: scale(1.05);
        }

        /* Points de suspension animés */
        .loading-dots::after {
            content: '';
            animation: dots 1.5s steps(4, end) infinite;
        }

        @keyframes dots {
            0%, 20% { content: ''; }
            40% { content: '.'; }
            60% { content: '..'; }
            80%, 100% { content: '...'; }
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="glass-panel">
        <h1>Recherche d'un adversaire<span class="loading-dots"></span></h1>
        
        <div class="radar-container">
            <div class="radar-ring"></div>
            <div class="radar-ring"></div>
            <div class="radar-ring"></div>
            <div class="radar-core"></div>
        </div>
        
        <p>Analyse du réseau en cours. Veuillez patienter.</p>

        <a href="game_lobby.php" class="btn btn-quit">ANNULER LA RECHERCHE</a>
    </div>

    <script>
        async function checkMatchStatus() {
            try {
                const response = await fetch('check_match_status.php');
                const result = await response.json();

                if (result.success && result.game_id) {
                    // Un match a été trouvé ! On redirige vers le lobby d'attente.
                    window.location.href = `waiting_lobby.php?game_id=${result.game_id}`;
                }
            } catch (error) {
                console.error("Erreur de vérification du match:", error);
            }
        }
        
        // On vérifie toutes les 3 secondes
        setInterval(checkMatchStatus, 3000);
    </script>
</body>
</html>