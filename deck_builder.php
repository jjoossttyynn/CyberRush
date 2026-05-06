<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once 'legend_utils.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];
define('DECK_SIZE', 8);

try {
    // 1. Récupérer toutes les unités de la collection
    $stmt_casier = $pdo->prepare("
        SELECT u.*, pu.Level, pu.Card_Count FROM units u
        JOIN player_units pu ON u.ID_Unit = pu.ID_Unit
        WHERE pu.ID_Users = ?
    ");
    $stmt_casier->execute([$user_id]);
    $unlocked_units = $stmt_casier->fetchAll(PDO::FETCH_ASSOC);

    // 2. Récupérer les unités du deck
    $stmt_deck = $pdo->prepare("
        SELECT u.*, ud.Deck_Slot FROM units u
        JOIN user_deck ud ON u.ID_Unit = ud.ID_Unit
        WHERE ud.ID_Users = ?
        ORDER BY ud.Deck_Slot
    ");
    $stmt_deck->execute([$user_id]);
    $deck_units_raw = $stmt_deck->fetchAll(PDO::FETCH_ASSOC);

    $deck_units = array_fill(1, DECK_SIZE, null);
    foreach ($deck_units_raw as $unit) {
        $deck_units[$unit['Deck_Slot']] = $unit;
    }

    $current_legend_id = get_user_legend_id($pdo, (int)$user_id);
    $stmt_legends = $pdo->prepare("
        SELECT l.ID_Legend, l.legend_name
        FROM legend l
        JOIN player_legends pl ON pl.ID_Legend = l.ID_Legend
        WHERE pl.ID_Users = ?
        ORDER BY l.ID_Legend ASC
    ");
    $stmt_legends->execute([$user_id]);
    $owned_legends = $stmt_legends->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) { die("Erreur: " . $e->getMessage()); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Éditeur de Deck</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { font-family: Arial, sans-serif; background: #1e1e2d; color: #fff; }
        .topbar { display:flex; justify-content:space-between; align-items:center; padding: 18px 24px 0; }
        .container { display: flex; justify-content: space-around; padding: 20px; gap: 20px; flex-wrap: wrap; }
        .panel { background: #2a2a3e; padding: 20px; border-radius: 15px; width: 48%; }
        .panel-wide { width: 100%; max-width: 1220px; margin: 0 auto; }
        h2 { color: #ff9900; text-align: center; }
        .unit-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(100px, 1fr)); gap: 15px; margin-top: 20px; min-height: 200px; }
        .deck-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; }
        .unit-card { background: #3c3c5a; border-radius: 15px; border: 2px solid #00ff7f; cursor: grab; overflow: hidden; transition: transform 0.2s; }
        .unit-card:hover { transform: scale(1.05); }
        .unit-card.dragging { opacity: 0.5; cursor: grabbing; }
        .unit-card img { width: 100%; height: auto; display: block; }
        .unit-card .unit-name { font-weight: bold; padding: 8px; text-align: center; font-size: 0.9em; }
        .deck-slot { width: 100%; aspect-ratio: 5 / 7; background: rgba(0,0,0,0.2); border-radius: 10px; border: 2px dashed #4a4a5e; display: flex; justify-content: center; align-items: center; color: #4a4a5e; font-weight: bold; transition: background-color 0.2s, border-color 0.2s; }
        .deck-slot.drag-over { background-color: rgba(0, 255, 127, 0.2); border-color: #00ff7f; }
        .deck-slot .unit-card { cursor: pointer; }
        .legend-btn {
            border: 1px solid #ff9900;
            background: rgba(255,153,0,0.15);
            color: #ffcc80;
            border-radius: 10px;
            padding: 10px 14px;
            cursor: pointer;
            font-weight: bold;
        }
        .legend-current {
            text-align: center;
            color: #bbb;
            margin-bottom: 12px;
            font-size: 0.95em;
        }
        .legend-modal {
            position: fixed;
            inset: 0;
            display: none;
            align-items: center;
            justify-content: center;
            background: rgba(0,0,0,0.65);
            z-index: 9999;
        }
        .legend-modal.show { display:flex; }
        .legend-box {
            background: #2a2a3e;
            border: 2px solid #ff9900;
            border-radius: 14px;
            width: min(860px, 95vw);
            padding: 18px;
        }
        .legend-grid {
            display:grid;
            grid-template-columns: repeat(auto-fill,minmax(110px,1fr));
            gap: 12px;
            margin-top: 14px;
        }
        .legend-card {
            background: #3c3c5a;
            border: 2px solid transparent;
            border-radius: 10px;
            padding: 8px;
            text-align: center;
        }
        .legend-card.active { border-color: #00ff7f; box-shadow: 0 0 12px rgba(0,255,127,0.4); }
        .legend-card img { width: 90px; height: 90px; object-fit: cover; border-radius: 8px; }
        .legend-card button { margin-top: 6px; width: 100%; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <div class="topbar">
        <a href="collection.php" style="color:#ff9900; font-size:1.2em;">Retour à la Collection</a>
        <button type="button" class="legend-btn" onclick="toggleLegendModal(true)">Légendes</button>
    </div>
    <div class="container">
        <div class="panel">
            <h2>Ma Collection</h2>
            <div class="unit-grid">
                <?php foreach ($unlocked_units as $unit): ?>
                    <div class="unit-card" draggable="true" data-unit-id="<?= $unit['ID_Unit'] ?>">
                        <img src="<?= htmlspecialchars($unit['Image_Path'] ?: 'https://placehold.co/200x280/3c3c5a/ffffff?text=Image') ?>" alt="<?= htmlspecialchars($unit['Name']) ?>">
                        <div class="unit-name"><?= htmlspecialchars($unit['Name']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="panel">
            <h2>Mon Deck (<?= count($deck_units_raw) ?>/<?= DECK_SIZE ?>)</h2>
            <div class="deck-grid">
                <?php foreach ($deck_units as $slot => $unit): ?>
                    <div class="deck-slot" data-slot-id="<?= $slot ?>">
                        <?php if ($unit): ?>
                            <div class="unit-card" onclick="manageDeck(<?= $unit['ID_Unit'] ?>, 'remove')" title="Cliquez pour retirer">
                                <img src="<?= htmlspecialchars($unit['Image_Path'] ?: 'https://placehold.co/200x280/3c3c5a/ffffff?text=Image') ?>" alt="<?= htmlspecialchars($unit['Name']) ?>">
                                <div class="unit-name"><?= htmlspecialchars($unit['Name']) ?></div>
                            </div>
                        <?php else: ?>
                            <span>Vide</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="panel panel-wide">
        <h2>Légende équipée</h2>
        <div class="legend-current">
            <?php if ($current_legend_id > 0): ?>
                Active: #<?= (int)$current_legend_id ?>
            <?php else: ?>
                Aucune légende équipée
            <?php endif; ?>
        </div>
        <div class="legend-grid">
            <div class="legend-card <?= $current_legend_id <= 0 ? 'active' : '' ?>">
                <img src="https://placehold.co/90x90/333/fff?text=?" alt="Aucune">
                <div style="font-size:12px; margin:4px 0;">Aucune</div>
                <form action="set_legend.php" method="post">
                    <input type="hidden" name="legend_id" value="0">
                    <button type="submit"><?= $current_legend_id <= 0 ? 'Équipé' : 'Équiper' ?></button>
                </form>
            </div>
            <?php foreach ($owned_legends as $legend):
                $lid = (int)$legend['ID_Legend'];
            ?>
                <div class="legend-card <?= $current_legend_id === $lid ? 'active' : '' ?>">
                    <img src="<?= htmlspecialchars(legend_image_url($lid)) ?>"
                         alt="<?= htmlspecialchars((string)$legend['legend_name']) ?>"
                         onerror="this.onerror=null;this.src='https://placehold.co/90x90/444/fff?text=IMG';">
                    <div style="font-size:12px; margin:4px 0;"><?= htmlspecialchars((string)$legend['legend_name']) ?></div>
                    <form action="set_legend.php" method="post">
                        <input type="hidden" name="legend_id" value="<?= $lid ?>">
                        <button type="submit"><?= $current_legend_id === $lid ? 'Équipé' : 'Équiper' ?></button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div id="legend-modal" class="legend-modal" onclick="if(event.target===this)toggleLegendModal(false)">
        <div class="legend-box">
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <h2 style="margin:0;color:#ff9900;">Choisir une légende</h2>
                <button type="button" class="legend-btn" onclick="toggleLegendModal(false)">Fermer</button>
            </div>
            <div class="legend-current">Astuce: la sélection rapide est aussi disponible directement en bas de la page.</div>
        </div>
    </div>
<script>
    const draggableCards = document.querySelectorAll('.unit-card[draggable="true"]');
    const deckSlots = document.querySelectorAll('.deck-slot');
    let draggedCardId = null;

    draggableCards.forEach(card => {
        card.addEventListener('dragstart', (e) => {
            draggedCardId = e.target.closest('.unit-card').dataset.unitId;
            e.target.closest('.unit-card').classList.add('dragging');
        });
        card.addEventListener('dragend', (e) => {
            e.target.closest('.unit-card').classList.remove('dragging');
        });
    });

    deckSlots.forEach(slot => {
        slot.addEventListener('dragover', (e) => {
            e.preventDefault();
            if (!slot.querySelector('.unit-card')) { slot.classList.add('drag-over'); }
        });
        slot.addEventListener('dragleave', () => { slot.classList.remove('drag-over'); });
        slot.addEventListener('drop', (e) => {
            e.preventDefault();
            slot.classList.remove('drag-over');
            if (!slot.querySelector('.unit-card') && draggedCardId) {
                manageDeck(draggedCardId, 'add');
            }
        });
    });

    async function manageDeck(unitId, action) {
        const formData = new FormData();
        formData.append('unit_id', unitId);
        formData.append('action', action);
        const response = await fetch('manage_deck.php', { method: 'POST', body: formData });
        const result = await response.json();
        if (result.success) {
            window.location.reload();
        } else {
            alert("Erreur : " + result.message);
        }
    }

    function toggleLegendModal(show) {
        const modal = document.getElementById('legend-modal');
        if (!modal) return;
        modal.classList.toggle('show', !!show);
    }
</script>
</body>
</html>