<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

// Redirection si l'utilisateur n'est pas connecté
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        /* Styles de base + vidéo, communs à toutes les pages */
        body {
            font-family: 'Arial', sans-serif;
            background: #1e1e2d;
            color: #ffffff;
            margin: 0;
            position: relative;
        }
        #background-video {
            position: fixed;
            right: 0;
            bottom: 0;
            min-width: 100%;
            min-height: 100%;
            width: auto;
            height: auto;
            z-index: -2;
            opacity: 0.3;
            filter: blur(2px);
        }
        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(30, 30, 45, 0.7);
            z-index: -1;
        }
        /* Style de base pour le focus manette */
        .navigable.focused {
            outline: 3px solid #ffcc00;
            box-shadow: 0 0 15px #ffcc00;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>