<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';

try {
    $sql = "CREATE TABLE IF NOT EXISTS game_enemies (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

    $pdo->exec($sql);
    echo "<h2 style='color:green'>✅ Succès : La table 'game_enemies' a été créée ou vérifiée !</h2>";
    echo "<p>Vous pouvez supprimer ce fichier et retourner au jeu.</p>";

} catch (PDOException $e) {
    echo "<h2 style='color:red'>❌ Erreur SQL :</h2>";
    echo "<pre>" . $e->getMessage() . "</pre>";
}
?>