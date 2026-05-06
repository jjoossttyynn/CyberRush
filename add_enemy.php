<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

// --- Sécurité : Vérifiez ici si l'utilisateur est admin si nécessaire ---
// if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }

$message = '';

// --- 1. TRAITEMENT DU FORMULAIRE (AJOUT) ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_enemy'])) {
    $name = trim($_POST['name'] ?? '');
    $image_path_ref = trim($_POST['image_path_ref'] ?? '');
    $base_hp = filter_input(INPUT_POST, 'base_hp', FILTER_VALIDATE_INT);
    $movement_speed = filter_input(INPUT_POST, 'movement_speed', FILTER_VALIDATE_FLOAT);
    $reward_elecxir = filter_input(INPUT_POST, 'reward_elecxir', FILTER_VALIDATE_INT);
    $difficulty = filter_input(INPUT_POST, 'difficulty', FILTER_VALIDATE_INT);

    if (empty($name) || $base_hp === false || $movement_speed === false || $reward_elecxir === false || $difficulty === false) {
        $message = "Erreur: Veuillez remplir tous les champs correctement.";
        $msg_type = 'error';
    } else {
        if (isset($_FILES['enemy_image']) && $_FILES['enemy_image']['error'] == UPLOAD_ERR_OK) {
            $image_tmp_path = $_FILES['enemy_image']['tmp_name'];
            $image_mime_type = mime_content_type($image_tmp_path);
            $allowed_mime_types = ['image/jpeg', 'image/png', 'image/gif'];

            if (in_array($image_mime_type, $allowed_mime_types)) {
                $image_data = file_get_contents($image_tmp_path);
                
                try {
                    $sql = "INSERT INTO enemies (Name, Image_Path, Base_HP, Movement_Speed, Reward_Elixir, Difficulty, Image_Data, Image_MimeType)
                            VALUES (:name, :image_path, :base_hp, :movement_speed, :reward_elecxir, :difficulty, :image_data, :image_mime)";

                    $stmt = $pdo->prepare($sql);
                    $stmt->bindParam(':name', $name);
                    $stmt->bindParam(':image_path', $image_path_ref);
                    $stmt->bindParam(':base_hp', $base_hp, PDO::PARAM_INT);
                    $stmt->bindParam(':movement_speed', $movement_speed);
                    $stmt->bindParam(':reward_elecxir', $reward_elecxir, PDO::PARAM_INT);
                    $stmt->bindParam(':difficulty', $difficulty, PDO::PARAM_INT);
                    $stmt->bindParam(':image_data', $image_data, PDO::PARAM_LOB);
                    $stmt->bindParam(':image_mime', $image_mime_type);

                    if ($stmt->execute()) {
                        $message = "L'ennemi '" . htmlspecialchars($name) . "' a été ajouté avec succès !";
                        $msg_type = 'success';
                    } else {
                        $message = "Erreur SQL lors de l'insertion.";
                        $msg_type = 'error';
                    }
                } catch (PDOException $e) {
                    $message = "Erreur BDD: " . $e->getMessage();
                    $msg_type = 'error';
                }
            } else {
                $message = "Format d'image non autorisé (JPG, PNG, GIF uniquement).";
                $msg_type = 'error';
            }
        } else {
            $message = "Veuillez sélectionner une image valide.";
            $msg_type = 'error';
        }
    }
}

// --- 2. RÉCUPÉRATION DE LA LISTE (CORRIGÉE) ---
try {
    // CORRECTION ICI : 'enemies' avec un seul 'n'
    $stmt_list = $pdo->query("SELECT ID_Enemy, Name, Image_Path, Base_HP, Movement_Speed, Reward_Elixir, Difficulty FROM enemies ORDER BY ID_Enemy DESC");
    $existing_enemies = $stmt_list->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $existing_enemies = [];
    $message = "Impossible de lister les ennemis: " . $e->getMessage();
    $msg_type = 'error';
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Administration - Ennemis</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { font-family: Arial, sans-serif; background: #1e1e2d; color: #fff; margin: 0; padding: 20px; }
        
        .container { 
            max-width: 900px; margin: 30px auto; background: #2a2a3e; padding: 30px; 
            border-radius: 15px; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.5); 
        }
        
        h1, h2 { color: #ff9900; text-align: center; border-bottom: 1px solid #3c3c5a; padding-bottom: 10px; }
        h2 { color: #00ff7f; margin-top: 40px; font-size: 1.5em; }

        /* Messages */
        .message-box { padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; font-weight: bold; }
        .success { background: #27ae60; color: white; }
        .error { background: #c0392b; color: white; }

        /* Formulaire */
        form { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .full-width { grid-column: span 2; }
        
        label { display: block; margin-bottom: 5px; color: #ccc; font-weight: bold; }
        input[type="text"], input[type="number"], input[type="file"] { 
            width: 100%; padding: 10px; border-radius: 5px; border: 1px solid #4a4a6a; 
            background: #1e1e2d; color: #fff; box-sizing: border-box;
        }
        input:focus { outline: 2px solid #00ff7f; border-color: transparent; }

        button { 
            grid-column: span 2; padding: 15px; border: none; border-radius: 8px; 
            background: #00ff7f; color: #1e1e2d; font-size: 1.1em; font-weight: bold; 
            cursor: pointer; transition: transform 0.2s, background 0.2s; margin-top: 10px;
        }
        button:hover { background: #00e06e; transform: translateY(-2px); }

        /* Table */
        table { width: 100%; border-collapse: collapse; margin-top: 20px; background: #1e1e2d; border-radius: 8px; overflow: hidden; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #3c3c5a; }
        th { background: #3c3c5a; color: #ff9900; }
        tr:hover { background: #2a2a3e; }
        td { color: #ddd; }

        /* Navigation */
        .back-link { 
            display: block; text-align: center; margin-top: 30px; 
            color: #ff9900; text-decoration: none; padding: 10px; 
            border-radius: 8px; transition: color 0.2s; 
        }
        .back-link:hover { color: #ffcc00; text-decoration: underline; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="container">
        <h1>Création d'Ennemi</h1>

        <?php if (!empty($message)): ?>
            <div class="message-box <?= $msg_type ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form action="add_enemy.php" method="post" enctype="multipart/form-data">
            <div>
                <label for="name">Nom de l'ennemi</label>
                <input type="text" id="name" name="name" required placeholder="Ex: Gobelin Cyber">
            </div>

            <div>
                <label for="image_path_ref">Chemin Référence (String)</label>
                <input type="text" id="image_path_ref" name="image_path_ref" placeholder="assets/enemies/gobelin.png">
            </div>

            <div>
                <label for="base_hp">Points de Vie (HP)</label>
                <input type="number" id="base_hp" name="base_hp" required min="1" value="100">
            </div>

            <div>
                <label for="movement_speed">Vitesse</label>
                <input type="number" id="movement_speed" name="movement_speed" required step="0.1" min="0.1" value="1.0">
            </div>

            <div>
                <label for="reward_elecxir">Récompense (Or/Élixir)</label>
                <input type="number" id="reward_elecxir" name="reward_elecxir" required min="0" value="10">
            </div>

            <div>
                <label for="difficulty">Niveau de Difficulté</label>
                <input type="number" id="difficulty" name="difficulty" required min="1" value="1">
            </div>

            <div class="full-width">
                <label for="enemy_image">Image du Sprite (PNG/JPG)</label>
                <input type="file" id="enemy_image" name="enemy_image" accept="image/png, image/jpeg, image/gif" required>
            </div>

            <button type="submit" name="add_enemy">AJOUTER L'ENNEMI</button>
        </form>

        <h2>Base de données actuelle</h2>
        <?php if (!empty($existing_enemies)): ?>
            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nom</th>
                            <th>HP</th>
                            <th>Vitesse</th>
                            <th>Gain</th>
                            <th>Diff.</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($existing_enemies as $enemy): ?>
                            <tr>
                                <td>#<?= htmlspecialchars($enemy['ID_Enemy']) ?></td>
                                <td style="color: #00ff7f; font-weight:bold;"><?= htmlspecialchars($enemy['Name']) ?></td>
                                <td><?= htmlspecialchars($enemy['Base_HP']) ?></td>
                                <td><?= htmlspecialchars($enemy['Movement_Speed']) ?></td>
                                <td><?= htmlspecialchars($enemy['Reward_Elixir']) ?></td>
                                <td><?= htmlspecialchars($enemy['Difficulty']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="text-align:center; color:#888;">Aucun ennemi enregistré pour le moment.</p>
        <?php endif; ?>

        <a href="game_lobby.php" class="back-link">⬅ Retour au Lobby</a>
    </div>

</body>
</html>