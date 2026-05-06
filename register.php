<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';

$message = '';
$message_class = '';
$redirect = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];
    $pseudo = htmlspecialchars($_POST['pseudo']);
    $birthday = $_POST['birthday'];

    if (empty($email) || empty($password) || empty($pseudo) || empty($birthday)) {
        $message = "Tous les champs sont requis.";
        $message_class = 'error';
    } else {
        // VÉRIFICATION AGE
        $birthDate = new DateTime($birthday);
        $today = new DateTime('today');
        $age = $birthDate->diff($today)->y;

        if ($age < 13) {
            $message = "Désolé, tu dois avoir au moins 13 ans.";
            $message_class = 'error';
        } else {
            // VÉRIFICATION MOT DE PASSE
            $password_strength_ok = true;
            if (strlen($password) < 8 || !preg_match("#[0-9]+#", $password) || !preg_match("#[A-Z]+#", $password) || !preg_match("#[a-z]+#", $password) || !preg_match("#\W+#", $password)) {
                $password_strength_ok = false;
                $message = "Le mot de passe ne respecte pas les critères de sécurité.";
            }

            if (!$password_strength_ok) {
                $message_class = 'error';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $niveau = 1;
                $defaultAvatar = 1; // ID d'un avatar par défaut existant
                $online_status = 0;
                $initial_gold = 100; // Un peu d'or pour commencer !

                try {
                    $check = $pdo->prepare("SELECT ID_Users FROM users WHERE Email = ?");
                    $check->execute([$email]);

                    if ($check->rowCount() > 0) {
                        $message = "Cet e-mail est déjà utilisé.";
                        $message_class = 'error';
                    } else {
                        $stmt = $pdo->prepare(
                            "INSERT INTO users (email, Password, Pseudo, Birthday, Level, Avatar, Online, Gold) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                        );
                        $stmt->execute([$email, $hashed_password, $pseudo, $birthday, $niveau, $defaultAvatar, $online_status, $initial_gold]);
                        
                        $message = "Compte créé avec succès ! Initialisation...";
                        $message_class = 'success';
                        $redirect = true;
                    }
                } catch (PDOException $e) {
                    $message = "Erreur système : " . $e->getMessage();
                    $message_class = 'error';
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription - RushData</title>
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
            overflow-x: hidden;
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

        /* Conteneur */
        .container {
            background: rgba(42, 42, 62, 0.8);
            backdrop-filter: blur(15px);
            padding: 40px;
            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 0 40px rgba(0, 255, 127, 0.15);
            width: 90%;
            max-width: 450px;
            text-align: center;
            animation: slideUp 0.8s ease-out;
            margin: 20px 0; /* Marge pour le mobile */
        }

        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        h2 {
            font-size: 2.2em;
            color: #fff;
            margin-bottom: 20px;
            text-shadow: 0 0 10px rgba(255, 255, 255, 0.3);
            text-transform: uppercase;
            letter-spacing: 2px;
        }

        /* Inputs */
        input {
            width: 100%;
            padding: 12px 15px;
            margin: 10px 0;
            border: 2px solid #3c3c5a;
            border-radius: 8px;
            background: rgba(0, 0, 0, 0.4);
            color: #ffffff;
            box-sizing: border-box;
            font-size: 1em;
            font-family: 'Rajdhani', sans-serif;
            transition: all 0.3s;
        }

        input:focus {
            outline: none;
            border-color: #00ff7f;
            box-shadow: 0 0 15px rgba(0, 255, 127, 0.3);
            background: rgba(0, 0, 0, 0.6);
        }

        /* Date input specific */
        input[type="date"]::-webkit-calendar-picker-indicator {
            filter: invert(1);
            cursor: pointer;
        }

        /* Bouton */
        button {
            width: 100%;
            padding: 15px;
            margin-top: 20px;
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

        /* Checklist Sécurité */
        .password-checklist {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 8px;
            padding: 10px 15px;
            margin-top: 5px;
            text-align: left;
            border: 1px solid #3c3c5a;
        }
        
        .password-checklist p {
            margin: 3px 0;
            font-size: 0.85em;
            transition: color 0.3s;
            display: flex;
            align-items: center;
        }
        
        .password-checklist p::before {
            content: '●'; 
            margin-right: 8px;
            font-size: 0.8em;
        }

        .invalid { color: #ff4d4d; } /* Rouge */
        .valid { color: #00ff7f; text-shadow: 0 0 5px rgba(0, 255, 127, 0.5); } /* Vert Néon */

        /* Messages */
        .message {
            margin-bottom: 20px;
            padding: 12px;
            border-radius: 8px;
            font-weight: bold;
        }
        .success { background: rgba(39, 174, 96, 0.3); border: 1px solid #27ae60; color: #2ecc71; }
        .error { background: rgba(192, 57, 43, 0.3); border: 1px solid #c0392b; color: #e74c3c; }

        .login-link { margin-top: 20px; font-size: 0.9em; color: #aaa; }
        .login-link a { color: #ff9900; text-decoration: none; font-weight: bold; transition: color 0.2s; }
        .login-link a:hover { color: #ffcc00; text-shadow: 0 0 10px #ffcc00; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="container">
        <h2>Créer un compte</h2>
        
        <?php if ($message): ?>
            <div class="message <?= htmlspecialchars($message_class) ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        
        <?php if (!$redirect): ?>
            <form action="register.php" method="post">
                <input type="email" name="email" placeholder="E-mail" required class="navigable">
                <input type="text" name="pseudo" placeholder="Pseudo" required class="navigable">
                
                <input type="password" name="password" id="password" placeholder="Mot de passe" required class="navigable">
                
                <div class="password-checklist">
                    <p id="length" class="invalid">8 caractères min.</p>
                    <p id="capital" class="invalid">1 Majuscule</p>
                    <p id="lower" class="invalid">1 Minuscule</p>
                    <p id="number" class="invalid">1 Chiffre</p>
                    <p id="special" class="invalid">1 Caractère spécial</p>
                </div>

                <label for="birthday" style="display:block; text-align:left; margin-top:15px; color:#ccc; font-size:0.9em;">Date de naissance :</label>
                <input type="date" name="birthday" id="birthday" required class="navigable">

                <button type="submit" class="navigable">S'INSCRIRE</button>
            </form>
            
            <p class="login-link">Déjà un compte ? <a href="login.php" class="navigable">Se connecter</a></p>
        <?php endif; ?>
    </div>

    <script src="gamepad_nav.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // REDIRECTION AUTOMATIQUE
            <?php if ($redirect): ?>
                setTimeout(function() {
                    window.location.href = 'login.php';
                }, 2000);
            <?php endif; ?>

            // VALIDATION MOT DE PASSE EN TEMPS RÉEL
            var passwordInput = document.getElementById('password');
            if (passwordInput) {
                var criteria = {
                    length: document.getElementById('length'),
                    capital: document.getElementById('capital'),
                    lower: document.getElementById('lower'),
                    number: document.getElementById('number'),
                    special: document.getElementById('special')
                };

                passwordInput.onkeyup = function() {
                    var val = passwordInput.value;
                    
                    // Fonction helper pour changer la classe
                    function setStatus(element, isValid) {
                        if(isValid) {
                            element.classList.remove('invalid');
                            element.classList.add('valid');
                            element.innerHTML = '✓ ' + element.innerHTML.replace(/^[●✓✗] /, '');
                        } else {
                            element.classList.remove('valid');
                            element.classList.add('invalid');
                            element.innerHTML = '● ' + element.innerHTML.replace(/^[●✓✗] /, '');
                        }
                    }

                    setStatus(criteria.length, val.length >= 8);
                    setStatus(criteria.capital, /[A-Z]/.test(val));
                    setStatus(criteria.lower, /[a-z]/.test(val));
                    setStatus(criteria.number, /[0-9]/.test(val));
                    setStatus(criteria.special, /[!@#$%^&*-]/.test(val));
                }
            }
        });
    </script>
</body>
</html>