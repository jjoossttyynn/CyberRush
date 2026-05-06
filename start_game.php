<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

// Vérifie si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Vérifie si un ami a été choisi
if (!isset($_POST['friend_id'])) {
    die("Aucun ami sélectionné !");
}

$friend_id = intval($_POST['friend_id']);

try {
    // Crée une nouvelle partie 1v1
    $stmt = $pdo->prepare("INSERT INTO games (player1_id, player2_id, status, created_at) VALUES (?, ?, 'pending', NOW())");
    $stmt->execute([$user_id, $friend_id]);

    $game_id = $pdo->lastInsertId();

    // Redirection vers la page du jeu
    header("Location: game.php?game_id=" . $game_id);
    exit();

} catch (PDOException $e) {
    die("Erreur lors de la création de la partie : " . $e->getMessage());
}
