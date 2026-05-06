<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';

try {
    // 1. Table des ennemis
    $pdo->exec("DROP TABLE IF EXISTS game_enemies");
    $pdo->exec("CREATE TABLE game_enemies (
        ID_GameEnemy INT AUTO_INCREMENT PRIMARY KEY,
        ID_Game INT NOT NULL,
        ID_Enemy_Type INT NOT NULL,
        Max_HP INT NOT NULL,
        Current_HP INT NOT NULL,
        Movement_Speed FLOAT NOT NULL,
        Current_Path_Step INT NOT NULL DEFAULT 0,
        Current_Path_Step_Row INT NOT NULL,
        Current_Path_Step_Col INT NOT NULL,
        Last_Move_Time INT NOT NULL,
        Target_Player_HP_Column VARCHAR(50) NOT NULL,
        Image_Path VARCHAR(255) DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // 2. Nettoyage Sessions
    session_start();
    unset($_SESSION['game_wave_data']);
    unset($_SESSION['game_data']);

    echo "<h1 style='color:green; font-family:sans-serif;'>✅ Base de données du jeu réinitialisée avec succès !</h1>";
    echo "<p>Les tables sont propres et prêtes.</p>";
    // Remplace 161 par un ID de partie valide si tu veux un lien direct, sinon laisse game_lobby.php
    echo "<a href='game_lobby.php' style='font-size:20px;'>➡️ Retourner au Lobby</a>"; 

} catch (PDOException $e) {
    die("Erreur SQL : " . $e->getMessage());
}
?>