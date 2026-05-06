<?php
// En-tete: fichier PHP du projet CyberRush.
require_once 'init_lang.php';
require_once 'db_connect.php';
require_once 'legend_utils.php';
require_once __DIR__ . '/unit_image_utils.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];

$message = '';
$message_type = '';

if (isset($_GET['status'], $_GET['message'])) {
    $message = (string)$_GET['message'];
    $message_type = ($_GET['status'] === 'success') ? 'success' : 'error';
}

// --- LOGIQUE UPGRADE ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] === 'upgrade_card') {
    $unit_id = intval($_POST['unit_id']);
    
    // On sécurise la sélection en prenant le niveau max et la somme des cartes
    $stmt = $pdo->prepare("
        SELECT u.Gold, MAX(pu.Level) as Level, SUM(pu.Card_Count) as Card_Count 
        FROM users u 
        JOIN player_units pu ON u.ID_Users = pu.ID_Users 
        WHERE u.ID_Users = ? AND pu.ID_Unit = ?
        GROUP BY u.ID_Users
    ");
    $stmt->execute([$user_id, $unit_id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($data) {
        $cards_needed = $data['Level'] * 5;
        $gold_cost = $data['Level'] * 100;

        if ($data['Card_Count'] >= $cards_needed && $data['Gold'] >= $gold_cost) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE player_units SET Level = Level + 1, Card_Count = Card_Count - ? WHERE ID_Users = ? AND ID_Unit = ?")->execute([$cards_needed, $user_id, $unit_id]);
                $pdo->prepare("UPDATE users SET Gold = Gold - ? WHERE ID_Users = ?")->execute([$gold_cost, $user_id]);
                $pdo->commit();
                $message = "MISE À JOUR SYSTÈME RÉUSSIE !"; $message_type = 'success';
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "Erreur technique du serveur."; $message_type = 'error';
            }
        } else {
            $message = "Ressources système insuffisantes."; $message_type = 'error';
        }
    }
}

// --- DATA ---
try {
    $gold = $pdo->prepare("SELECT Gold FROM users WHERE ID_Users = ?");
    $gold->execute([$user_id]);
    $user_gold = $gold->fetchColumn();

    // DECK
    $deck_stmt = $pdo->prepare("
        SELECT u.*, ud.Deck_Slot, IFNULL(MAX(pu.Level), 1) as Level 
        FROM user_deck ud 
        JOIN units u ON ud.ID_Unit = u.ID_Unit 
        LEFT JOIN player_units pu ON u.ID_Unit = pu.ID_Unit AND pu.ID_Users = ud.ID_Users 
        WHERE ud.ID_Users = ? 
        GROUP BY ud.Deck_Slot 
        ORDER BY ud.Deck_Slot
    ");
    $deck_stmt->execute([$user_id]);
    $deck_raw = $deck_stmt->fetchAll(PDO::FETCH_ASSOC);
    $my_deck = array_fill(1, 8, null);
    foreach ($deck_raw as $card) $my_deck[$card['Deck_Slot']] = $card;

    for ($slot = 1; $slot <= 8; $slot++) {
        if (!empty($my_deck[$slot]) && is_array($my_deck[$slot])) {
            $my_deck[$slot]['unit_img_src'] = cyberrush_unit_img_src_from_row($my_deck[$slot]);
            unset($my_deck[$slot]['Image_Data']);
        }
    }

    // LÉGENDES possédées + légende active
    $current_legend_id = get_user_legend_id($pdo, (int)$user_id);
    $stmt_legends = $pdo->prepare("
        SELECT l.ID_Legend, l.legend_name, l.Image_Data, l.Image_MimeType
        FROM legend l
        JOIN player_legends pl ON pl.ID_Legend = l.ID_Legend
        WHERE pl.ID_Users = ?
        ORDER BY l.ID_Legend ASC
    ");
    $stmt_legends->execute([$user_id]);
    $owned_legends = $stmt_legends->fetchAll(PDO::FETCH_ASSOC);
    foreach ($owned_legends as &$lg) {
        $mime = trim((string)($lg['Image_MimeType'] ?? ''));
        if ($mime === '' || strtolower($mime) === 'none') $mime = 'image/jpeg';
        $blob = $lg['Image_Data'] ?? null;
        if (is_resource($blob)) $blob = stream_get_contents($blob);
        if (is_string($blob) && $blob !== '') {
            $lg['image_src'] = 'data:' . $mime . ';base64,' . base64_encode($blob);
        } else {
            $lg['image_src'] = legend_image_url((int)$lg['ID_Legend']);
        }
        unset($lg['Image_Data']);
    }
    unset($lg);

    // COLLECTION
    $col_stmt = $pdo->prepare("
        SELECT u.*, 
               IFNULL(MAX(pu.Level), 1) as Level, 
               IFNULL(SUM(pu.Card_Count), 0) as Card_Count 
        FROM units u 
        LEFT JOIN player_units pu ON u.ID_Unit = pu.ID_Unit AND pu.ID_Users = ? 
        GROUP BY u.ID_Unit 
        ORDER BY u.Name
    ");
    $col_stmt->execute([$user_id]);
    $collection = $col_stmt->fetchAll(PDO::FETCH_ASSOC);

    // BOUCLE DE CALCUL
    foreach ($collection as &$u) {
        $u['next_cost'] = $u['Level'] * 100;
        $u['next_cards'] = $u['Level'] * 5;
        $u['can_upgrade'] = ($user_gold >= $u['next_cost'] && $u['Card_Count'] >= $u['next_cards']);
        $u['calc_atk'] = $u['Attack'] + ($u['Level'] - 1) * 2;
        $u['unit_img_src'] = cyberrush_unit_img_src_from_row($u);
        unset($u['Image_Data']);
    }
    unset($u); 

} catch (PDOException $e) { die("Erreur BDD"); }
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Armurerie - RushData</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { 
            margin: 0; font-family: 'Rajdhani', sans-serif; 
            background: #1e1e2d; color: #fff; 
            overflow-x: hidden; padding-bottom: 50px;
            padding-top: 110px; 
        }

        #background-video { position: fixed; right: 0; bottom: 0; min-width: 100%; min-height: 100%; width: auto; height: auto; z-index: -2; object-fit: cover; opacity: 0.3; }
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: radial-gradient(circle, rgba(30,30,45,0.7) 0%, rgba(10,10,20,0.95) 100%); z-index: -1; }
        
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; position: relative; z-index: 1; }

        /* --- HEADER --- */
        .top-bar { 
            position: fixed; top: 0; left: 0; width: 100%; z-index: 100;
            display: flex; justify-content: space-between; align-items: center; 
            background: rgba(42, 42, 62, 0.85); backdrop-filter: blur(15px); 
            padding: 15px 40px; border-bottom: 2px solid #00ff7f; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.7); 
            box-sizing: border-box; 
        }
        .page-title { font-size: 2em; margin: 0; color: #fff; text-transform: uppercase; letter-spacing: 2px; }
        .page-title span { color: #00ff7f; text-shadow: 0 0 10px rgba(0, 255, 127, 0.5); }
        .gold-pill { background: rgba(0,0,0,0.6); border: 1px solid #ffd700; color: #ffd700; padding: 8px 20px; border-radius: 20px; font-size: 1.2em; font-weight: bold; display: flex; align-items: center; gap: 10px; box-shadow: 0 0 10px rgba(255, 215, 0, 0.2); }
        
        .btn-back { text-decoration: none; color: #fff; background: rgba(255, 255, 255, 0.1); padding: 10px 20px; border-radius: 8px; border: 1px solid #555; font-weight: bold; transition: 0.3s; }
        .btn-back:hover { background: rgba(231, 76, 60, 0.2); border-color: #e74c3c; color: #e74c3c; box-shadow: 0 0 15px rgba(231, 76, 60, 0.4); }

        .btn-base-deck { font-family: 'Rajdhani', sans-serif; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; padding: 10px 18px; border-radius: 8px; border: 1px solid #00ff7f; background: rgba(0, 255, 127, 0.12); color: #00ff7f; cursor: pointer; transition: 0.3s; font-size: 0.95em; }
        .btn-base-deck:hover { background: rgba(0, 255, 127, 0.28); box-shadow: 0 0 15px rgba(0, 255, 127, 0.35); }

        /* --- ALERTES --- */
        .alert { padding: 15px; border-radius: 10px; text-align: center; margin-bottom: 20px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; animation: slideDown 0.3s ease-out; }
        .alert.success { background: rgba(0, 255, 127, 0.1); color: #00ff7f; border: 1px solid #00ff7f; box-shadow: 0 0 15px rgba(0, 255, 127, 0.2); }
        .alert.error { background: rgba(231, 76, 60, 0.1); color: #e74c3c; border: 1px solid #e74c3c; box-shadow: 0 0 15px rgba(231, 76, 60, 0.2); }
        @keyframes slideDown { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }

        /* --- PANNEAUX GLASSMORPHISM --- */
        .glass-panel { background: rgba(30, 30, 45, 0.7); backdrop-filter: blur(15px); border: 2px solid rgba(0, 255, 127, 0.3); border-radius: 20px; padding: 25px; margin-bottom: 40px; box-shadow: inset 0 0 20px rgba(0, 255, 127, 0.05), 0 10px 30px rgba(0,0,0,0.5); }
        .section-title { font-size: 1.5em; color: #00ff7f; text-transform: uppercase; margin: 0 0 20px 0; display: flex; justify-content: space-between; align-items: flex-end; }
        
        /* --- DECK ACTIF --- */
        .deck-with-legend { display: flex; gap: 16px; align-items: stretch; }
        .legend-left {
            width: 118px;
            background: rgba(0,0,0,0.28);
            border: 1px solid rgba(0,255,127,0.25);
            border-radius: 14px;
            padding: 10px 8px;
            flex-shrink: 0;
        }
        .legend-left-title {
            text-align: center;
            color: #ffcc80;
            font-weight: bold;
            font-size: 0.9em;
            margin-bottom: 8px;
            letter-spacing: 1px;
        }
        .legend-circle-list { display:flex; flex-direction:column; gap:10px; align-items:center; }
        .legend-circle {
            width: 72px; height: 72px; border-radius: 50%;
            border: 2px solid #666; background: rgba(255,255,255,0.08);
            overflow: hidden; padding: 0; cursor: pointer;
        }
        .legend-circle.active { border-color: #00ff7f; box-shadow: 0 0 16px rgba(0,255,127,0.45); }
        .legend-circle img { width: 100%; height: 100%; object-fit: cover; display:block; }
        .legend-name-mini { font-size: 0.7em; color:#bbb; text-align:center; width: 100%; line-height: 1.1; }
        .deck-grid {
            display: flex;
            gap: 12px;
            min-height: 140px;
            flex: 1;
            overflow-x: auto;
            overflow-y: hidden;
            padding: 2px 2px 8px;
        }
        .deck-slot {
            width: 112px;
            min-width: 112px;
            height: 157px;
            background: rgba(0,0,0,0.4);
            border: 2px dashed rgba(0, 255, 127, 0.4);
            border-radius: 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            position: relative;
            transition: 0.3s;
            box-sizing: border-box;
            overflow: hidden;
        }
        .deck-slot.drag-over { border-color: #00ff7f; background: rgba(0, 255, 127, 0.2); transform: scale(1.05); box-shadow: 0 0 15px rgba(0, 255, 127, 0.5); }
        .equipped-card { width: 100%; height: 100%; border-radius: 8px; overflow: hidden; cursor: pointer; border: 2px solid #00ff7f; box-shadow: 0 0 10px rgba(0, 255, 127, 0.3); transition: 0.2s; box-sizing: border-box; }
        .equipped-card:hover { transform: scale(1.05); border-color: #ff4d4d; box-shadow: 0 0 15px rgba(255, 77, 77, 0.5); }
        .equipped-card img { width: 100%; height: 100%; object-fit: cover; }
        .equipped-card:hover::after { content: 'DÉSACTIVER'; position: absolute; top:0; left:0; width:100%; height:100%; background: rgba(231, 76, 60, 0.85); color: #fff; font-size: 1.2em; font-weight: bold; display: flex; justify-content: center; align-items: center; text-align: center; }
        
        /* --- COLLECTION --- */
        .collection-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 25px; }
        .unit-card { background: rgba(40, 40, 60, 0.8); border: 2px solid #555; border-radius: 15px; padding: 12px; text-align: center; cursor: grab; transition: 0.3s; position: relative; box-shadow: 0 5px 15px rgba(0,0,0,0.5); }
        .unit-card:hover { transform: translateY(-8px); border-color: #00ff7f; box-shadow: 0 15px 30px rgba(0, 255, 127, 0.2); }
        .unit-card:active { cursor: grabbing; transform: scale(0.95); }
        .unit-card.can-upgrade { border-color: #ffd700; background: rgba(255, 215, 0, 0.05); box-shadow: 0 0 15px rgba(255, 215, 0, 0.2); }
        .unit-card.can-upgrade:hover { box-shadow: 0 15px 30px rgba(255, 215, 0, 0.4); }
        
        .upgrade-badge { position: absolute; top: -12px; right: -12px; width: 35px; height: 35px; background: linear-gradient(135deg, #ffd700, #ffaa00); color: #1e1e2d; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.2em; box-shadow: 0 0 15px rgba(255, 215, 0, 0.8); animation: pulseUpgrade 1.5s infinite; z-index: 10; }
        @keyframes pulseUpgrade { 0% { transform: scale(1); box-shadow: 0 0 10px rgba(255, 215, 0, 0.5); } 50% { transform: scale(1.15); box-shadow: 0 0 25px rgba(255, 215, 0, 0.9); } 100% { transform: scale(1); box-shadow: 0 0 10px rgba(255, 215, 0, 0.5); } }
        
        .card-img-wrapper { position: relative; width: 100%; aspect-ratio: 1/1; border-radius: 10px; overflow: hidden; margin-bottom: 10px; border: 1px solid rgba(255,255,255,0.1); background: #000; }
        .card-img-wrapper img { width: 100%; height: 100%; object-fit: cover; transition: 0.3s; }
        .unit-card:hover .card-img-wrapper img { transform: scale(1.1); filter: brightness(1.2); }
        
        .lvl-tag { position: absolute; bottom: 0; right: 0; background: rgba(0,0,0,0.85); border-left: 1px solid #00ff7f; border-top: 1px solid #00ff7f; color: #00ff7f; padding: 4px 10px; font-size: 0.9em; font-weight: bold; border-top-left-radius: 10px; backdrop-filter: blur(5px); }
        .unit-name { font-weight: bold; font-size: 1.1em; color: #fff; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 1px; }
        
        .progress-bar { background: rgba(0,0,0,0.6); height: 8px; border-radius: 4px; border: 1px solid #444; overflow: hidden; margin-top: 5px; position: relative; }
        .progress-fill { height: 100%; background: linear-gradient(90deg, #00ff7f, #00b359); box-shadow: 0 0 10px rgba(0, 255, 127, 0.5); transition: width 0.3s; }
        .unit-card.can-upgrade .progress-fill { background: linear-gradient(90deg, #ffd700, #ff9900); box-shadow: 0 0 10px rgba(255, 215, 0, 0.5); }
        .card-count { font-size: 0.85em; color: #ccc; margin-top: 4px; font-weight: bold; }

        /* --- TERMINAL (MODAL) --- */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 200; backdrop-filter: blur(10px); justify-content: center; align-items: center; }
        .modal-panel { background: rgba(20, 20, 30, 0.95); border: 2px solid #ffd700; border-radius: 20px; padding: 40px; width: 90%; max-width: 400px; text-align: center; position: relative; box-shadow: 0 0 50px rgba(255, 215, 0, 0.15), inset 0 0 30px rgba(255, 215, 0, 0.05); }
        .modal-img { width: 140px; height: 140px; border-radius: 15px; border: 3px solid #ffd700; object-fit: cover; margin-bottom: 20px; box-shadow: 0 0 25px rgba(255, 215, 0, 0.4); }
        .stat-row { display: flex; justify-content: center; align-items: center; font-size: 1.2em; margin-bottom: 15px; background: rgba(0,0,0,0.4); padding: 12px; border-radius: 10px; border: 1px solid #444; }
        .arrow { color: #00ff7f; margin: 0 15px; font-size: 1.2em; animation: slideRight 1s infinite alternate; }
        @keyframes slideRight { from { transform: translateX(-3px); } to { transform: translateX(3px); } }
        
        .btn-upgrade { width: 100%; padding: 15px; font-size: 1.2em; font-family: 'Rajdhani', sans-serif; font-weight: bold; border: none; border-radius: 10px; cursor: pointer; text-transform: uppercase; transition: 0.3s; margin-top: 25px; letter-spacing: 2px; }
        .btn-gold { background: linear-gradient(90deg, #ffcc00, #ff9900); color: #1e1e2d; box-shadow: 0 0 20px rgba(255, 204, 0, 0.4); }
        .btn-gold:hover { transform: scale(1.02); filter: brightness(1.2); box-shadow: 0 0 30px rgba(255, 204, 0, 0.6); }
        .btn-disabled { background: rgba(255,255,255,0.1); color: #888; border: 1px solid #555; cursor: not-allowed; }
        
        .close-btn { position: absolute; top: 15px; right: 20px; font-size: 2.5em; color: #888; cursor: pointer; transition: 0.2s; line-height: 1; }
        .close-btn:hover { color: #ff4d4d; transform: scale(1.2); text-shadow: 0 0 10px #ff4d4d; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="top-bar">
        <a href="game_lobby.php" class="btn-back">⬅ RETOUR LOBBY</a>
        <h1 class="page-title">SYSTÈME <span>ARMURERIE</span></h1>
        <div class="gold-pill"><span>💰</span> <span><?= number_format($user_gold) ?></span></div>
    </div>

    <div class="container">
        <?php if($message): ?>
            <div class="alert <?= $message_type ?>"><?= $message ?></div>
        <?php endif; ?>

        <div class="glass-panel">
            <h2 class="section-title">
                <span>DECK ACTIF (<?= count($deck_raw) ?>/8)</span>
                <span style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; justify-content:flex-end;">
                    <button type="button" class="btn-base-deck navigable" onclick="setBaseDeck()">Générer deck de base</button>
                    <span style="font-size:0.6em; color:#aaa; font-weight:normal; letter-spacing: 1px;">// Glissez les unités pour équiper</span>
                </span>
            </h2>
            <div class="deck-with-legend">
                <div class="legend-left">
                    <div class="legend-left-title">LÉGENDE</div>
                    <div class="legend-circle-list">
                        <form action="set_legend.php" method="post" style="margin:0;">
                            <input type="hidden" name="legend_id" value="0">
                            <input type="hidden" name="redirect_page" value="collection.php">
                            <button type="submit" class="legend-circle <?= $current_legend_id <= 0 ? 'active' : '' ?>" title="Aucune légende">
                                <img src="https://placehold.co/72x72/333/fff?text=?" alt="Aucune">
                            </button>
                            <div class="legend-name-mini">Aucune</div>
                        </form>
                        <?php foreach ($owned_legends as $legend): $lid = (int)$legend['ID_Legend']; ?>
                            <form action="set_legend.php" method="post" style="margin:0;">
                                <input type="hidden" name="legend_id" value="<?= $lid ?>">
                                <input type="hidden" name="redirect_page" value="collection.php">
                                <button type="submit" class="legend-circle <?= $current_legend_id === $lid ? 'active' : '' ?>" title="<?= htmlspecialchars((string)$legend['legend_name']) ?>">
                                    <img src="<?= htmlspecialchars((string)$legend['image_src']) ?>" alt="<?= htmlspecialchars((string)$legend['legend_name']) ?>"
                                         onerror="this.onerror=null;this.src='https://placehold.co/72x72/444/fff?text=IMG';">
                                </button>
                                <div class="legend-name-mini"><?= htmlspecialchars((string)$legend['legend_name']) ?></div>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="deck-grid">
                    <?php for ($i = 1; $i <= 8; $i++): $card = $my_deck[$i] ?? null; ?>
                        <div class="deck-slot" data-slot="<?= $i ?>" ondrop="drop(event)" ondragover="allowDrop(event)">
                            <?php if ($card): ?>
                                <div class="equipped-card" onclick="removeFromDeck(<?= $card['ID_Unit'] ?>)">
                                    <img src="<?= htmlspecialchars((string)($card['unit_img_src'] ?? '')) ?>" loading="lazy" decoding="async">
                                </div>
                            <?php else: ?>
                                <span style="font-size:2em; color:rgba(255,255,255,0.1); font-weight:bold;"><?= $i ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        </div>

        <div class="glass-panel" style="background: rgba(20, 20, 30, 0.85); border-color: rgba(255,255,255,0.05);">
            <h2 class="section-title" style="color:#fff;">BASE DE DONNÉES : <span style="color:#00ff7f; margin-left: 10px;">COLLECTION</span></h2>
            <div class="collection-grid">
                <?php foreach ($collection as $unit): 
                    $safe_next_cards = max(1, $unit['next_cards']);
                    $progress = min(100, ($unit['Card_Count'] / $safe_next_cards) * 100);
                ?>
                    <div class="unit-card <?= $unit['can_upgrade'] ? 'can-upgrade' : '' ?>" 
                         draggable="true" 
                         ondragstart="drag(event)" 
                         data-id="<?= $unit['ID_Unit'] ?>"
                         onclick="openModal(this)"
                         data-name="<?= htmlspecialchars($unit['Name']) ?>"
                         data-img="<?= htmlspecialchars((string)($unit['unit_img_src'] ?? '')) ?>"
                         data-level="<?= $unit['Level'] ?>"
                         data-atk="<?= $unit['calc_atk'] ?>"
                         data-cost="<?= $unit['next_cost'] ?>"
                         data-cards="<?= $unit['next_cards'] ?>"
                         data-count="<?= $unit['Card_Count'] ?>"
                         data-can-upgrade="<?= $unit['can_upgrade'] ? '1' : '0' ?>"
                         data-unit-id="<?= $unit['ID_Unit'] ?>">
                        
                        <?php if($unit['can_upgrade']): ?><div class="upgrade-badge">⬆</div><?php endif; ?>

                        <div class="card-img-wrapper">
                            <img src="<?= htmlspecialchars((string)($unit['unit_img_src'] ?? '')) ?>" loading="lazy" decoding="async">
                            <div class="lvl-tag">NV. <?= $unit['Level'] ?></div>
                        </div>

                        <div class="unit-name"><?= htmlspecialchars($unit['Name']) ?></div>
                        <div class="progress-bar"><div class="progress-fill" style="width: <?= $progress ?>%"></div></div>
                        <div class="card-count"><?= $unit['Card_Count'] ?> / <?= $unit['next_cards'] ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div id="upgradeModal" class="modal-overlay" onclick="if(event.target===this) closeModal()">
        <div class="modal-panel">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <h2 id="mName" style="color:#ffd700; text-transform:uppercase; margin:0 0 20px 0; letter-spacing: 2px;">NOM</h2>
            <img id="mImg" src="" class="modal-img">
            
            <div class="stat-row">
                <div style="color:#aaa;">NIVEAU <span id="mLvl" style="color:#fff; font-weight:bold; margin-left:10px;"></span></div>
                <span class="arrow">➔</span>
                <div style="color:#00ff7f; font-weight:bold;" id="mNextLvl"></div>
            </div>
            
            <div class="stat-row">
                <div style="color:#aaa;">ATTAQUE <span id="mAtk" style="color:#fff; font-weight:bold; margin-left:10px;"></span></div>
                <span class="arrow">➔</span>
                <div style="color:#00ff7f; font-weight:bold;" id="mNextAtk"></div>
            </div>

            <div style="background:rgba(0,0,0,0.6); padding:20px; border-radius:15px; margin-top:25px; border: 1px solid #444;">
                <div style="margin-bottom:15px; color:#aaa; font-size:0.9em; text-transform:uppercase; letter-spacing:1px;">Ressources Requises :</div>
                <div style="display:flex; justify-content:space-around; align-items:center; font-size: 1.2em; font-weight:bold;">
                    <div id="mCostDisplay"></div>
                    <div style="width: 2px; height: 30px; background: #444;"></div>
                    <div id="mCardsDisplay"></div>
                </div>
            </div>

            <form method="POST" id="upgradeForm">
                <input type="hidden" name="action" value="upgrade_card">
                <input type="hidden" name="unit_id" id="mUnitId">
                <button type="submit" id="mBtn" class="btn-upgrade">MISE À JOUR SYSTÈME</button>
            </form>
        </div>
    </div>

    <script src="audio_manager.js"></script>
    <script>
        // DRAG AND DROP
        function allowDrop(ev) { ev.preventDefault(); ev.currentTarget.classList.add('drag-over'); }
        function drag(ev) { ev.dataTransfer.setData("text", ev.currentTarget.dataset.id); }
        function drop(ev) {
            ev.preventDefault(); ev.currentTarget.classList.remove('drag-over');
            var unitId = ev.dataTransfer.getData("text");
            updateDeck(unitId, 'add');
        }
        document.querySelectorAll('.deck-slot').forEach(slot => { slot.addEventListener('dragleave', () => slot.classList.remove('drag-over')); });
        function removeFromDeck(unitId) { updateDeck(unitId, 'remove'); }
        function updateDeck(unitId, action) {
            const fd = new FormData(); fd.append('unit_id', unitId); fd.append('action', action);
            fetch('manage_deck.php', { method: 'POST', body: fd }).then(r => r.json()).then(d => { if(d.success) location.reload(); });
        }
        function setBaseDeck() {
            if (!confirm('Remplacer tout le deck actuel par le deck de base (cartes par défaut possédées) ?')) return;
            const fd = new FormData();
            fd.append('action', 'set_base_deck');
            fetch('manage_deck.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (!d.success) {
                        alert(d.message || "Impossible d'appliquer le deck de base.");
                        return;
                    }
                    if (d.message) alert(d.message);
                    location.reload();
                });
        }

        // TERMINAL AMÉLIORATION
        const modal = document.getElementById('upgradeModal');
        const userGold = <?= $user_gold ?>;

        function openModal(element) {
            if(document.querySelector('.unit-card:active')) return;
            const data = element.dataset;
            document.getElementById('mName').innerText = data.name;
            document.getElementById('mImg').src = data.img;
            document.getElementById('mLvl').innerText = data.level;
            document.getElementById('mNextLvl').innerText = parseInt(data.level) + 1;
            document.getElementById('mAtk').innerText = data.atk;
            document.getElementById('mNextAtk').innerText = parseInt(data.atk) + 2;
            document.getElementById('mUnitId').value = data.unitId;

            const costDiv = document.getElementById('mCostDisplay');
            const cardDiv = document.getElementById('mCardsDisplay');
            costDiv.innerHTML = `💰 ${data.cost}`;
            costDiv.style.color = (userGold >= parseInt(data.cost)) ? '#ffd700' : '#ff4d4d';
            cardDiv.innerHTML = `🃏 ${data.count} / ${data.cards}`;
            cardDiv.style.color = (parseInt(data.count) >= parseInt(data.cards)) ? '#00ff7f' : '#ff4d4d';

            const btn = document.getElementById('mBtn');
            if (data.canUpgrade === '1') {
                btn.disabled = false; btn.innerText = "MISE À JOUR SYSTÈME"; btn.className = "btn-upgrade btn-gold";
            } else {
                btn.disabled = true; btn.innerText = "RESSOURCES INSUFFISANTES"; btn.className = "btn-upgrade btn-disabled";
            }
            modal.style.display = 'flex';
        }
        function closeModal() { modal.style.display = 'none'; }
    </script>
</body>
</html>