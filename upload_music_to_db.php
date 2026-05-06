<?php
// upload_music_to_db.php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php'; // Assurez-vous que ce chemin est correct

echo "Démarrage de l'insertion du fichier musical dans la base de données...\n";

// --- Configuration ---
$music_file_path = 'assets/sounds/background_music.mp3'; // Chemin vers votre fichier musical
$music_name = 'Main Theme'; // Nom de la musique
$music_description = 'Musique de fond principale pour les menus.';
// --- Fin Configuration ---

if (!file_exists($music_file_path)) {
    die("Erreur: Le fichier musical est introuvable à : {$music_file_path}\n");
}

$file_data = file_get_contents($music_file_path);
if ($file_data === false) {
    die("Erreur: Impossible de lire le fichier musical : {$music_file_path}\n");
}

// Détecter le type MIME
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime_type = $finfo->file($music_file_path);

if (strpos($mime_type, 'audio/') !== 0) {
    die("Erreur: Le fichier n'est pas un type audio reconnu. Type détecté: {$mime_type}\n");
}

try {
    // Vérifier si une musique avec ce nom existe déjà
    $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM background_music WHERE Name = ?");
    $stmt_check->execute([$music_name]);
    if ($stmt_check->fetchColumn() > 0) {
        echo "Une musique nommée '{$music_name}' existe déjà. Mise à jour de ses données.\n";
        $stmt = $pdo->prepare("UPDATE background_music SET File_Data = ?, Mime_Type = ?, Description = ? WHERE Name = ?");
        $stmt->execute([$file_data, $mime_type, $music_description, $music_name]);
    } else {
        echo "Insertion d'une nouvelle musique '{$music_name}'.\n";
        $stmt = $pdo->prepare("INSERT INTO background_music (Name, File_Data, Mime_Type, Description) VALUES (?, ?, ?, ?)");
        $stmt->execute([$music_name, $file_data, $mime_type, $music_description]);
    }
    echo "Fichier musical inséré/mis à jour avec succès dans la base de données.\n";
} catch (PDOException $e) {
    echo "Erreur BDD lors de l'insertion de la musique: " . $e->getMessage() . "\n";
}

?>