<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

// Si l'utilisateur est connecté, on met à jour son heure de dernière activité
if (isset($_SESSION['user_id'])) {
    try {
        $stmt = $pdo->prepare("UPDATE users SET last_activity = NOW() WHERE ID_Users = ?");
        $stmt->execute([$_SESSION['user_id']]);
        // On peut renvoyer une réponse simple, mais ce n'est même pas obligatoire
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        // En cas d'erreur, on ne fait rien pour ne pas surcharger les logs
        echo json_encode(['success' => false]);
    }
} else {
    echo json_encode(['success' => false]);
}
?>