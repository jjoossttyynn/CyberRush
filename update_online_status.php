<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) exit();
$user_id = $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("UPDATE users SET Online = 1 WHERE ID_Users = ?");
    $stmt->execute([$user_id]);
} catch (PDOException $e) {
    exit();
}
?>
