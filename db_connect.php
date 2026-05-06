<?php
// En-tete: fichier PHP du projet CyberRush.
$host = '72.60.185.73'; // Votre hôte XAMPP
$dbname = 'RushData';
$username = 'josstyn'; // Votre nom d'utilisateur XAMPP (par défaut, root)
$password = 'J9s!tYn34Lm8qPz2'; // Votre mot de passe XAMPP (par défaut, vide)

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // --- CORRECTION STATUT EN LIGNE ---
    // Si une session est active, on met à jour l'heure de dernière activité
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (isset($_SESSION['user_id'])) {
        // On met à jour le timestamp 'last_activity' à l'heure actuelle (NOW())
        // On force aussi 'Online = 1' au cas où
        $stmt_activity = $pdo->prepare("UPDATE users SET last_activity = NOW(), Online = 1 WHERE ID_Users = ?");
        $stmt_activity->execute([$_SESSION['user_id']]);
    }

} catch (PDOException $e) {
    die("Erreur de connexion : " . $e->getMessage());
}
?>