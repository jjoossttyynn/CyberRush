<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$game_id = isset($_GET['game_id']) ? intval($_GET['game_id']) : 0;

if (!$game_id) {
    header("Location: game_lobby.php");
    exit();
}

try {
    // Récupérer les infos de la partie terminée
    $stmt_game = $pdo->prepare("SELECT * FROM game_sessions WHERE ID_Game = ?");
    $stmt_game->execute([$game_id]);
    $game = $stmt_game->fetch(PDO::FETCH_ASSOC);

    if (!$game || ($game['Player1_ID'] != $user_id && $game['Player2_ID'] != $user_id)) {
        // Soit la partie n'existe pas, soit le joueur n'y a pas participé
        header("Location: game_lobby.php");
        exit();
    }

    $opponent_id = ($game['Player1_ID'] == $user_id) ? $game['Player2_ID'] : $game['Player1_ID'];
    $winner_id = $game['Winner_ID'];

    // Déterminer le résultat et les récompenses
    if ($winner_id == $user_id) {
        $result_title = "VICTOIRE";
        $gold_reward = 50;
        $xp_reward = 25;
    } else {
        $result_title = "DÉFAITE";
        $gold_reward = 10;
        $xp_reward = 5;
    }
    // Cas du match nul (si vous l'implémentez plus tard)
    if ($winner_id === null) {
        $result_title = "MATCH NUL";
        // Mettez les récompenses pour un match nul ici
    }

} catch (Exception $e) {
    die("Erreur: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Résumé de la partie</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { font-family: Arial, sans-serif; background: #1e1e2d; color: #fff; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .summary-container { background: #2a2a3e; padding: 40px; border-radius: 20px; text-align: center; border: 3px solid #ffcc00; box-shadow: 0 0 30px rgba(255, 204, 0, 0.4); }
        h1 { font-size: 4em; margin: 0; }
        .victory { color: #28a745; }
        .defeat { color: #dc3545; }
        .rewards { margin-top: 30px; font-size: 1.5em; }
        .reward-item { margin: 10px 0; }
        .lobby-button { margin-top: 40px; background: linear-gradient(180deg, #ffc900, #ff9900); color: #3d2a00; font-size: 1.2em; padding: 15px 30px; border-radius: 10px; border: 2px solid #fff; cursor: pointer; text-decoration: none; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <div class="summary-container">
        <h1 class="<?= strtolower($result_title) ?>"><?= htmlspecialchars($result_title) ?></h1>
        <div class="rewards">
            <div class="reward-item">Gains de la partie :</div>
            <div class="reward-item">+<?= $gold_reward ?> Or</div>
            <div class="reward-item">+<?= $xp_reward ?> Expérience</div>
        </div>
        <a href="#" id="return-to-lobby" class="lobby-button">Retourner au lobby</a>
    </div>

    <script>
        const gameId = <?= $game_id; ?>;
        
        document.getElementById('return-to-lobby').addEventListener('click', function(e) {
            e.preventDefault(); // Empêche le lien de suivre l'URL #

            // On désactive le bouton pour éviter les double-clics
            this.innerText = 'Nettoyage en cours...';
            this.style.pointerEvents = 'none';

            // On appelle le script de nettoyage en arrière-plan
            fetch('end_game_session.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ game_id: gameId })
            })
            .catch(error => console.error("Erreur lors du nettoyage de la session:", error))
            .finally(() => {
                // Que le nettoyage réussisse ou non, on redirige le joueur
                window.location.href = 'game_lobby.php';
            });
        });
    </script>
</body>
</html>