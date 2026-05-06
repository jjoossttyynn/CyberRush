<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once __DIR__ . '/avatar_image_utils.php';

// Redirection si pas connecté
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$pseudo = $_SESSION['pseudo'];

// Récupération données utilisateur
try {
    $stmt = $pdo->prepare("SELECT Niveau, Gold, Avatar, Experience FROM users WHERE ID_Users = ?");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

    $niveau = $user_data['Niveau'];
    $gold = $user_data['Gold'];
    $avatar_id = $user_data['Avatar'];
    $experience = $user_data['Experience'];

    $xp_to_next_level = max($niveau * 100, 100);
    $xp_percentage = min(($experience / $xp_to_next_level) * 100, 100);

    if ($avatar_id) {
        $avatar_path = cyberrush_avatar_src_lookup(cyberrush_avatar_src_map_by_ids($pdo, [(int)$avatar_id]), $avatar_id);
    } else {
        $avatar_path = 'https://placehold.co/100x100/A0A0A0/ffffff?text=Avatar';
    }

} catch (PDOException $e) {
    echo "Erreur: " . $e->getMessage();
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jeu - Partie en cours</title>
<?php require_once __DIR__ . '/background_media_head.php'; ?>
<style>
body {
    font-family: Arial, sans-serif;
    background: #1e1e2d;
    color: #fff;
    display: flex;
    justify-content: center;
    align-items: center;
    flex-direction: column;
    height: 100vh;
    margin: 0;
    text-align: center;
}
.game-container {
    background: #2a2a3e;
    padding: 40px;
    border-radius: 15px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.5);
    width: 90%;
    max-width: 800px;
}
h1 { color: #ff9900; }
button {
    padding: 15px 30px;
    margin-top: 20px;
    border: none;
    border-radius: 10px;
    background: #00ff7f;
    color: #1e1e2d;
    font-size: 1.2em;
    font-weight: bold;
    cursor: pointer;
    transition: transform 0.2s, background 0.2s;
}
button:hover { transform: translateY(-3px); background: #00e06e; }
.user-info { margin-bottom: 20px; }
.user-info img { width: 80px; height: 80px; border-radius: 50%; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/background_media_body.php'; ?>

<div class="game-container">
    <div class="user-info">
        <img src="<?= htmlspecialchars($avatar_path) ?>" alt="Avatar">
        <p>Pseudo: <strong><?= htmlspecialchars($pseudo) ?></strong></p>
        <p>Niveau: <strong><?= htmlspecialchars($niveau) ?></strong></p>
    </div>

    <h1>Partie en cours !</h1>
    <p>Bienvenue sur le jeu, prépare-toi à combattre les virus !</p>

    <button onclick="alert('La partie démarre...')">Commencer</button>
    <a href="game_lobby.php"><button>Retour au lobby</button></a>
</div>

</body>
</html>
