<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'db_connect.php';
$message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = trim($_POST['name']);
    $type = $_POST['type'];
    $attack = intval($_POST['attack']);
    $attack_speed = floatval($_POST['attack_speed']);
    $price = intval($_POST['price']);
    // NOUVEAUX CHAMPS
    $attack_growth = intval($_POST['attack_growth']);
    $ats_growth = floatval($_POST['ats_growth']);
    $special_effect = trim($_POST['special_effect']);
    $image_path = trim($_POST['image_path']);

    if (!empty($name) && !empty($type)) {
        try {
            $sql = "INSERT INTO units (Name, Type, Attack, Attack_Speed, Price, Attack_Growth, ATS_Growth, SpecialEffect, Image_Path) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$name, $type, $attack, $attack_speed, $price, $attack_growth, $ats_growth, $special_effect, $image_path]);
            $message = "L'unité '" . htmlspecialchars($name) . "' a été créée avec succès !";
        } catch (PDOException $e) { $message = "Erreur : " . $e->getMessage(); }
    } else { $message = "Le nom et le type sont obligatoires."; }
}

try {
    $stmt_all = $pdo->query("SELECT * FROM units ORDER BY Name");
    $all_units = $stmt_all->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $all_units = []; }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Création d'Unités</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { font-family: Arial, sans-serif; background: #1e1e2d; color: #fff; padding: 20px; }
        .container { max-width: 1200px; margin: auto; display: flex; gap: 40px; }
        .form-panel, .list-panel { background: #2a2a3e; padding: 25px; border-radius: 15px; width: 50%; }
        h2 { color: #ff9900; border-bottom: 2px solid #3c3c5a; padding-bottom: 10px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border-radius: 8px; border: none; font-size: 1em; background: #3c3c5a; color: #fff; box-sizing: border-box; }
        button { padding: 12px 25px; border: none; border-radius: 10px; background: #00ff7f; color: #1e1e2d; font-size: 1.1em; font-weight: bold; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #3c3c5a; }
        th { background: #3c3c5a; color: #00ff7f; }
        .message { padding: 15px; border-radius: 10px; background: #3a4a5e; color: #fff; text-align: center; margin-bottom: 20px; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <?php if ($message): ?><div class="message"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <div class="container">
        <div class="form-panel">
            <h2>Créer une nouvelle carte</h2>
            <form action="create_unit.php" method="post">
                <div class="form-group"><label>Nom</label><input type="text" name="name" required></div>
                <div class="form-group"><label>Type</label><select name="type" required><option>Cible Unique</option><option>Cible Multiples</option><option>AOE</option><option>Mouvement des ennemis</option><option>Buff alliés</option><option>Autre</option></select></div>
                <div class="form-group"><label>Attaque de base</label><input type="number" name="attack" value="0" required></div>
                <div class="form-group"><label>Vitesse d'Attaque de base</label><input type="number" name="attack_speed" value="0" step="0.01" required></div>
                <div class="form-group"><label>Prix en Gold</label><input type="number" name="price" value="100" required></div>
                <div class="form-group"><label>Gain d'Attaque / Niveau</label><input type="number" name="attack_growth" value="2" required></div>
                <div class="form-group"><label>Gain d'ATS / Niveau</label><input type="number" name="ats_growth" value="0.1" step="0.01" required></div>
                <div class="form-group"><label>Effet Spécial</label><textarea name="special_effect"></textarea></div>
                <div class="form-group"><label>Chemin de l'image</label><input type="text" name="image_path" placeholder="ex: assets/cards/ma_carte.png"></div>
                <button type="submit">Créer l'unité</button>
            </form>
        </div>
        <div class="list-panel">
            <h2>Cartes Existantes</h2>
            <table>
                <thead><tr><th>Nom</th><th>ATK Base</th><th>ATK Gain</th><th>ATS Base</th><th>ATS Gain</th></tr></thead>
                <tbody>
                    <?php foreach ($all_units as $unit): ?>
                        <tr>
                            <td><?= htmlspecialchars($unit['Name']) ?></td>
                            <td><?= htmlspecialchars($unit['Attack']) ?></td>
                            <td>+<?= htmlspecialchars($unit['Attack_Growth']) ?></td>
                            <td><?= htmlspecialchars($unit['Attack_Speed']) ?></td>
                            <td>+<?= htmlspecialchars($unit['ATS_Growth']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>