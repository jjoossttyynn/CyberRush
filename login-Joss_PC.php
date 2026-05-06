<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

$message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];

    try {
        $stmt = $pdo->prepare("SELECT ID_Users, Pseudo, Password, Level FROM users WHERE Email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['Password'])) {
            $_SESSION['user_id'] = $user['ID_Users'];
            $_SESSION['pseudo'] = $user['Pseudo'];

            if ($user['Level'] == 0) { // Attention c'était 'Niveau' ou 'Level' selon ta BDD, j'ai mis Level par cohérence
                $_SESSION['niveau'] = 1;
            } else {
                $_SESSION['niveau'] = $user['Level'];
            }

            $stmt2 = $pdo->prepare("UPDATE users SET online = 1 WHERE ID_Users = ?");
            $stmt2->execute([$user['ID_Users']]);

            header("Location: game_lobby.php");
            exit();
        } else {
            $message = "Identifiants incorrects. Réessaie !";
        }
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - RushData</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/sw_register_head.php'; ?>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body {
            font-family: 'Rajdhani', sans-serif;
            background: #1e1e2d;
            color: #ffffff;
            margin: 0;
            height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            overflow: hidden;
            position: relative;
        }

        /* Vidéo de fond */
        #background-video {
            position: fixed; right: 0; bottom: 0;
            min-width: 100%; min-height: 100%;
            width: auto; height: auto; z-index: -2;
            object-fit: cover; opacity: 0.6;
        }
        .overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: radial-gradient(circle, rgba(30,30,45,0.4) 0%, rgba(10,10,20,0.9) 100%);
            z-index: -1;
        }

        /* Conteneur Glassmorphism */
        .container {
            background: rgba(42, 42, 62, 0.7);
            backdrop-filter: blur(15px);
            padding: 50px 40px;
            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 0 40px rgba(0, 255, 127, 0.1);
            width: 90%;
            max-width: 400px;
            text-align: center;
            animation: slideUp 0.8s ease-out;
        }

        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        h2 {
            font-size: 2.5em;
            color: #ffffff;
            margin-bottom: 10px;
            text-shadow: 0 0 10px rgba(255, 255, 255, 0.5);
            text-transform: uppercase;
            letter-spacing: 2px;
        }
        
        .subtitle {
            color: #ff9900;
            margin-bottom: 30px;
            font-size: 1.1em;
        }

        /* Champs de saisie */
        .input-group {
            margin-bottom: 20px;
            text-align: left;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            color: #ccc;
            font-size: 0.9em;
        }

        input {
            width: 100%;
            padding: 15px;
            border: 2px solid #3c3c5a;
            border-radius: 8px;
            background: rgba(0, 0, 0, 0.3);
            color: #ffffff;
            box-sizing: border-box;
            font-size: 1em;
            font-family: inherit;
            transition: all 0.3s;
        }

        input:focus {
            outline: none;
            border-color: #00ff7f;
            box-shadow: 0 0 15px rgba(0, 255, 127, 0.3);
            background: rgba(0, 0, 0, 0.5);
        }

        /* Bouton */
        button {
            width: 100%;
            padding: 15px;
            margin-top: 10px;
            border: none;
            border-radius: 8px;
            background: linear-gradient(90deg, #00ff7f, #00cc66);
            color: #1e1e2d;
            font-size: 1.3em;
            font-weight: bold;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 1px;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0, 255, 127, 0.4);
        }

        /* Messages et liens */
        .message {
            margin-bottom: 20px;
            padding: 10px;
            border-radius: 5px;
            background: rgba(220, 53, 69, 0.2);
            border: 1px solid #dc3545;
            color: #ffadad;
            font-size: 0.9em;
        }

        .register-link {
            margin-top: 25px;
            font-size: 0.9em;
            color: #aaa;
        }

        .register-link a {
            color: #ff9900;
            text-decoration: none;
            font-weight: bold;
            transition: color 0.2s;
        }
        .register-link a:hover {
            color: #ffcc00;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="container">
        <h2>RushData</h2>
        <div class="subtitle">Prêt pour l'action ?</div>

        <?php if ($message): ?>
            <div class="message">⚠️ <?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form action="login.php" method="post">
            <div class="input-group">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" placeholder="cyber@joueur.com" required class="navigable">
            </div>
            
            <div class="input-group">
                <label for="password">Mot de passe</label>
                <input type="password" id="password" name="password" placeholder="••••••••" required class="navigable">
            </div>

            <button type="submit" class="navigable">Se connecter</button>
        </form>

        <p class="register-link">
            Nouveau ici ? <br>
            <a href="register.php" class="navigable">Créer un compte</a>
        </p>
    </div>

    <script src="gamepad_nav.js"></script>
</body>
</html>