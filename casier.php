<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];
define('CARDS_NEEDED', 5); // Constante pour le nombre de cartes nécessaires

try {
    // Récupérer les unités du casier avec leur niveau et nombre d'exemplaires
    $stmt_casier = $pdo->prepare("
        SELECT u.*, pu.Level, pu.Card_Count FROM units u
        JOIN player_units pu ON u.ID_Unit = pu.ID_Unit
        WHERE pu.ID_Users = ?
    ");
    $stmt_casier->execute([$user_id]);
    $unlocked_units = $stmt_casier->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { die("Erreur: " . $e->getMessage()); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Mon Casier</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { font-family: Arial, sans-serif; background: #1e1e2d; color: #fff; }
        .container { padding: 20px; }
        h2 { color: #ff9900; text-align: center; }
        .unit-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 20px; }
        .unit-card { background: #3c3c5a; border-radius: 15px; border: 2px solid #00ff7f; overflow: hidden; display: flex; flex-direction: column; }
        .unit-card img { width: 100%; height: auto; }
        .card-info { padding: 15px; }
        .card-header { display: flex; justify-content: space-between; align-items: center; }
        .unit-name { font-size: 1.2em; font-weight: bold; }
        .unit-level { background: #ff9900; color: #1e1e2d; padding: 3px 8px; border-radius: 5px; font-weight: bold; }
        .progress-bar { background: #1a1a2e; border-radius: 5px; height: 10px; margin: 10px 0; overflow: hidden; }
        .progress-fill { background: #00ff7f; height: 100%; width: 0%; /* Mis à jour par le style en ligne */ }
        .card-count { text-align: right; font-size: 0.9em; }
        .evolve-button { width: 100%; padding: 10px; margin-top: 10px; border: none; border-radius: 8px; background: #00e06e; color: #1e1e2d; font-size: 1em; font-weight: bold; cursor: pointer; }
        .evolve-button:disabled { background: #4a4a5e; cursor: not-allowed; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <div class="container">
        <h2>Mon Casier</h2>
        <div class="unit-grid">
            <?php foreach ($unlocked_units as $unit): ?>
                <div class="unit-card">
                    <img src="<?= htmlspecialchars($unit['Image_Path'] ?: 'https://placehold.co/200x280/3c3c5a/ffffff?text=Image') ?>" alt="<?= htmlspecialchars($unit['Name']) ?>">
                    <div class="card-info">
                        <div class="card-header">
                            <span class="unit-name"><?= htmlspecialchars($unit['Name']) ?></span>
                            <span class="unit-level">Niv. <?= htmlspecialchars($unit['Level']) ?></span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?= min(100, ($unit['Card_Count'] / CARDS_NEEDED) * 100) ?>%;"></div>
                        </div>
                        <div class="card-count"><?= htmlspecialchars($unit['Card_Count']) ?> / <?= CARDS_NEEDED ?></div>
                        <button class="evolve-button" onclick="levelUp(<?= $unit['ID_Unit'] ?>)" <?= ($unit['Card_Count'] < CARDS_NEEDED) ? 'disabled' : '' ?>>
                            Évoluer
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<script>
    async function levelUp(unitId) {
        if (!confirm("Voulez-vous vraiment faire évoluer cette carte ?")) return;
        
        const formData = new FormData();
        formData.append('unit_id', unitId);

        const response = await fetch('level_up_unit.php', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();

        if (result.success) {
            alert(result.message);
            window.location.reload();
        } else {
            alert("Erreur : " + result.message);
        }
    }
</script>
</body>
</html>