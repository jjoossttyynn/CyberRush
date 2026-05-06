<?php
// migrate_images_to_blob.php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php'; // Assurez-vous que ce chemin est correct vers votre connexion PDO

echo "Démarrage de la migration des images existantes vers LONGBLOB...\n";

// --- Configuration ---
// Le chemin de base où vos images sont stockées.
// Par exemple, si Image_Path contient 'assets/images/units/unit1.png',
// et que 'assets/' est à la racine de votre projet, alors BASE_IMAGE_PATH sera './'.
// Si vos chemins sont absolus ou relatifs à un dossier spécifique, ajustez ici.
const BASE_IMAGE_PATH = './'; 
// --- Fin Configuration ---

// Tables à migrer et leurs colonnes
$tables_to_migrate = [
    'units' => [
        'id_col' => 'ID_Unit', 
        'path_col' => 'Image_Path', 
        'data_col' => 'Image_Data',
        'mime_col' => 'Image_MimeType' // Ajoutez cette colonne si vous l'avez ajoutée, sinon mettez null
    ],
    'enemies' => [
        'id_col' => 'ID_Enemy', 
        'path_col' => 'Image_Path', 
        'data_col' => 'Image_Data',
        'mime_col' => 'Image_MimeType' // Ajoutez cette colonne si vous l'avez ajoutée, sinon mettez null
    ],
    'avatars' => [
        'id_col' => 'ID_Avatar', 
        'path_col' => 'avatar_path', // Attention, colonne différente ici si c'est comme dans vos exemples
        'data_col' => 'Image_Data',
        'mime_col' => 'Image_MimeType' // Ajoutez cette colonne si vous l'avez ajoutée, sinon mettez null
    ],
];

// Si vous n'avez pas ajouté la colonne Image_MimeType, assurez-vous de la laisser à null ou de supprimer la ligne
// ALTER TABLE units ADD COLUMN Image_MimeType VARCHAR(255) NULL;
// ALTER TABLE enemies ADD COLUMN Image_MimeType VARCHAR(255) NULL;
// ALTER TABLE avatars ADD COLUMN Image_MimeType VARCHAR(255) NULL;

// S'assurer que les colonnes Image_Data et Image_MimeType (si utilisée) existent
function checkAndAddColumns($pdo, $tableName, $dataCol, $mimeCol) {
    try {
        // Vérifier Image_Data
        $stmt = $pdo->query("SHOW COLUMNS FROM `$tableName` LIKE '$dataCol'");
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE `$tableName` ADD COLUMN `$dataCol` LONGBLOB NULL");
            echo "Colonne '$dataCol' ajoutée à la table '$tableName'.\n";
        }

        // Vérifier Image_MimeType si spécifiée
        if ($mimeCol) {
            $stmt = $pdo->query("SHOW COLUMNS FROM `$tableName` LIKE '$mimeCol'");
            if (!$stmt->fetch()) {
                $pdo->exec("ALTER TABLE `$tableName` ADD COLUMN `$mimeCol` VARCHAR(255) NULL");
                echo "Colonne '$mimeCol' ajoutée à la table '$tableName'.\n";
            }
        }
    } catch (PDOException $e) {
        echo "Erreur lors de la vérification/ajout des colonnes pour la table '$tableName': " . $e->getMessage() . "\n";
        exit();
    }
}

$finfo = new finfo(FILEINFO_MIME_TYPE); // Pour détecter le type MIME des images

foreach ($tables_to_migrate as $tableName => $cols) {
    echo "\nTraitement de la table '$tableName'...\n";

    // Vérifier et ajouter les colonnes si elles n'existent pas encore
    checkAndAddColumns($pdo, $tableName, $cols['data_col'], $cols['mime_col']);

    // Sélectionner toutes les entrées qui ont un chemin mais pas encore de données BLOB
    $stmt = $pdo->prepare("SELECT {$cols['id_col']}, {$cols['path_col']} FROM `$tableName` WHERE {$cols['path_col']} IS NOT NULL AND {$cols['path_col']} != '' AND {$cols['data_col']} IS NULL");
    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($items)) {
        echo "Aucune entrée à migrer dans la table '$tableName' ou toutes ont déjà des données BLOB.\n";
        continue;
    }

    $migrated_count = 0;
    foreach ($items as $item) {
        $id = $item[$cols['id_col']];
        $image_path_relative = $item[$cols['path_col']];
        $full_image_path = BASE_IMAGE_PATH . $image_path_relative;

        if (!file_exists($full_image_path)) {
            echo "ERREUR: Fichier image introuvable pour {$tableName} ID {$id}: {$full_image_path}\n";
            continue;
        }

        $image_data = file_get_contents($full_image_path);
        if ($image_data === false) {
            echo "ERREUR: Impossible de lire le fichier image pour {$tableName} ID {$id}: {$full_image_path}\n";
            continue;
        }

        $mime_type = $finfo->file($full_image_path);

        $update_query = "UPDATE `$tableName` SET {$cols['data_col']} = ?";
        $params = [$image_data];

        if ($cols['mime_col']) {
            $update_query .= ", {$cols['mime_col']} = ?";
            $params[] = $mime_type;
        }
        $update_query .= " WHERE {$cols['id_col']} = ?";
        $params[] = $id;

        $stmt_update = $pdo->prepare($update_query);
        
        try {
            $stmt_update->execute($params);
            $migrated_count++;
            echo "Image pour {$tableName} ID {$id} migrée avec succès. Type MIME: {$mime_type}\n";
        } catch (PDOException $e) {
            echo "ERREUR lors de la mise à jour pour {$tableName} ID {$id}: " . $e->getMessage() . "\n";
        }
    }
    echo "Total de {$migrated_count} images migrées dans la table '$tableName'.\n";
}

echo "\nMigration terminée.\n";
?>