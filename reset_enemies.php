<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';
session_start();

try {
    // 1. Vider la table des ennemis
    $pdo->exec("TRUNCATE TABLE game_enemies");
    
    // 2. Réinitialiser les données de session liées aux vagues
    if(isset($_SESSION['game_wave_data'])) {
        unset($_SESSION['game_wave_data']);
    }

    echo "<h1>✅ Nettoyage terminé !</h1>";
    echo "<p>Tous les ennemis et les compteurs de vagues ont été remis à zéro.</p>";
    echo "<a href='game_lobby.php'>Retourner jouer</a>";

} catch (PDOException $e) {
    echo "Erreur : " . $e->getMessage();
}
?>