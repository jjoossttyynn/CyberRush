<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';

$message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $image_name = htmlspecialchars($_POST['image_name']);

    if (empty($image_name)) {
        $message = "Le nom de l'image ne peut pas être vide !";
    } else if (isset($_FILES["image"]) && $_FILES["image"]["error"] == 0) {
        $target_dir = "assets/";
        $file_name = uniqid() . '-' . basename($_FILES["image"]["name"]);
        $target_file = $target_dir . $file_name;
        $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

        $check = getimagesize($_FILES["image"]["tmp_name"]);
        if ($check === false) {
            $message = "Le fichier n'est pas une image.";
        } else if ($_FILES["image"]["size"] > 5000000) {
            $message = "Désolé, votre image est trop volumineuse.";
        } else if (!in_array($imageFileType, ["jpg", "png", "jpeg", "gif"])) {
            $message = "Désolé, seuls les fichiers JPG, JPEG, PNG & GIF sont autorisés.";
        } else {
            if (move_uploaded_file($_FILES["image"]["tmp_name"], $target_file)) {
                try {
                    $image_path = $target_file;
                    $stmt = $pdo->prepare("INSERT INTO images (image_name, image_path) VALUES (?, ?)");
                    $stmt->execute([$image_name, $image_path]);
                    $message = "L'image **" . $image_name . "** a été téléchargée et ajoutée à la base de données avec succès !";
                } catch (PDOException $e) {
                    $message = "Erreur lors de l'enregistrement dans la base de données : " . $e->getMessage();
                }
            } else {
                $message = "Désolé, une erreur s'est produite lors du téléchargement de votre fichier.";
            }
        }
    } else {
        $message = "Aucun fichier n'a été sélectionné ou une erreur est survenue.";
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Télécharger une image</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #1e1e2d;
            color: #ffffff;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
            text-align: center;
        }
        .container {
            background: #2a2a3e;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.5);
            width: 80%;
            max-width: 500px;
        }
        h2 {
            color: #ff9900;
            margin-bottom: 20px;
        }
        input {
            width: 100%;
            padding: 15px;
            margin: 10px 0;
            border: none;
            border-radius: 10px;
            background: #3c3c5a;
            color: #ffffff;
            box-sizing: border-box;
        }
        input[type="file"] {
            margin: 15px 0;
            color: #fff;
        }
        button {
            padding: 15px 30px;
            margin-top: 20px;
            border: none;
            border-radius: 10px;
            background: #00ff7f;
            color: #1e1e2d;
            font-size: 1.2em;
            font-weight: bold;
            cursor: pointer;
            transition: transform 0.2s, background 0.2s;
        }
        .message {
            margin-top: 20px;
            padding: 10px;
            border-radius: 10px;
            background: #3a4a5e;
            color: #fff;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <div class="container">
        <h2>Télécharger une image</h2>
        <?php if ($message): ?>
            <div class="message"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <form action="upload_image.php" method="post" enctype="multipart/form-data">
            <label for="image_name">Nom de l'image :</label>
            <input type="text" name="image_name" id="image_name" required>
            <label for="image" style="display: block; margin-top: 10px;">Choisissez une image :</label>
            <input type="file" name="image" id="image" required>
            <button type="submit">Télécharger</button>
        </form>
    </div>
</body>
</html>
