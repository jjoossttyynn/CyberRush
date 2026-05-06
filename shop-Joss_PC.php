<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once 'legend_utils.php';
require_once __DIR__ . '/unit_image_utils.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];

try {
    $stmt_gold = $pdo->prepare("SELECT Gold FROM users WHERE ID_Users = ?");
    $stmt_gold->execute([$user_id]);
    $user_gold = $stmt_gold->fetchColumn();

    $stmt_units = $pdo->prepare("
        SELECT u.*, IFNULL(pu.Card_Count, 0) as owned_count, IFNULL(pu.Level, 0) as current_level
        FROM units u
        LEFT JOIN player_units pu ON u.ID_Unit = pu.ID_Unit AND pu.ID_Users = ?
        ORDER BY u.Price ASC
    ");
    $stmt_units->execute([$user_id]);
    $shop_items = $stmt_units->fetchAll(PDO::FETCH_ASSOC);

    $stmt_legends = $pdo->prepare("
        SELECT l.ID_Legend, l.legend_name, l.Image_MimeType,
               TO_BASE64(l.Image_Data) AS Image_B64,
               CASE WHEN pl.ID_Legend IS NULL THEN 0 ELSE 1 END AS owned
        FROM legend l
        LEFT JOIN player_legends pl
          ON pl.ID_Legend = l.ID_Legend AND pl.ID_Users = ?
        WHERE 1=1
        ORDER BY l.ID_Legend ASC
    ");
    $stmt_legends->execute([$user_id]);
    $legend_items = $stmt_legends->fetchAll(PDO::FETCH_ASSOC);
    foreach ($legend_items as &$legend) {
        $mime = trim((string)($legend['Image_MimeType'] ?? ''));
        if ($mime === '' || strtolower($mime) === 'none') $mime = 'image/jpeg';
        $b64 = (string)($legend['Image_B64'] ?? '');
        if ($b64 !== '') {
            $legend['image_src'] = 'data:' . $mime . ';base64,' . $b64;
        } else {
            $legend['image_src'] = 'https://placehold.co/110x110/444/fff?text=IMG';
        }
        unset($legend['Image_B64'], $legend['Image_MimeType']);
    }
    unset($legend);
} catch (PDOException $e) { die("Erreur: " . $e->getMessage()); }
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Marché Noir - Boutique</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { 
            font-family: 'Rajdhani', sans-serif; 
            background: #1e1e2d; color: #fff; margin:0; 
            display: flex; flex-direction: column; min-height: 100vh;
            overflow-x: hidden; padding-bottom: 50px;
            padding-top: 110px;
        }

        #background-video { position: fixed; right: 0; bottom: 0; min-width: 100%; min-height: 100%; width: auto; height: auto; z-index: -2; object-fit: cover; opacity: 0.3; }
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: radial-gradient(circle, rgba(30,30,45,0.7) 0%, rgba(10,10,20,0.95) 100%); z-index: -1; }

        /* --- HEADER FIXE --- */
        .header { 
            position: fixed; top: 0; left: 0; width: 100%; z-index: 100;
            background: rgba(30, 30, 45, 0.85); padding: 15px 40px; 
            border-bottom: 2px solid #00ff7f; 
            display: flex; align-items: center; justify-content: space-between; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.7); 
            backdrop-filter: blur(15px);
            box-sizing: border-box;
        }
        .header h1 { margin: 0; font-size: 2em; color: #fff; text-transform: uppercase; letter-spacing: 2px; }
        .header h1 span { color: #00ff7f; text-shadow: 0 0 10px rgba(0, 255, 127, 0.5); }
        
        .gold-display { 
            display: flex; align-items: center; gap: 10px; 
            background: rgba(0,0,0,0.6); padding: 8px 20px; border-radius: 20px; border: 1px solid #ffd700; 
            box-shadow: 0 0 10px rgba(255, 215, 0, 0.2);
        }
        .gold-val { font-size: 1.3em; font-weight: bold; color: #ffd700; }

        .lobby-btn { 
            text-decoration: none; color: #fff; font-weight: bold; font-size: 1.1em;
            padding: 10px 20px; border: 1px solid #555; border-radius: 8px; 
            background: rgba(255, 255, 255, 0.1); transition: all 0.3s; 
            text-transform: uppercase;
        }
        .lobby-btn:hover { background: rgba(231, 76, 60, 0.2); border-color: #e74c3c; color: #e74c3c; box-shadow: 0 0 15px rgba(231, 76, 60, 0.4); }

        /* --- ALERTE --- */
        .message-container { max-width: 1100px; margin: 0 auto; width: 95%; position: relative; z-index: 10;}
        .message { text-align: center; padding: 15px; margin-bottom: 30px; border-radius: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; animation: slideDown 0.3s ease-out; }
        .success { background: rgba(0, 255, 127, 0.1); color: #00ff7f; border: 1px solid #00ff7f; box-shadow: 0 0 15px rgba(0, 255, 127, 0.2); } 
        .error { background: rgba(231, 76, 60, 0.1); color: #e74c3c; border: 1px solid #e74c3c; box-shadow: 0 0 15px rgba(231, 76, 60, 0.2); }
        @keyframes slideDown { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }

        /* --- CONTENT --- */
        .container { max-width: 1100px; margin: 0 auto; width: 95%; position: relative; z-index: 1; }

        .shop-grid { 
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 25px; 
        }
        @media (max-width: 1000px) { .shop-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 600px) { .shop-grid { grid-template-columns: 1fr; } }

        .unit-card { 
            background: rgba(30, 30, 45, 0.7); border-radius: 15px; padding: 20px; 
            text-align: center; border: 2px solid rgba(0, 255, 127, 0.3); position: relative;
            display: flex; flex-direction: column; justify-content: space-between; 
            transition: transform 0.3s, box-shadow 0.3s; backdrop-filter: blur(10px);
            box-shadow: inset 0 0 20px rgba(0, 255, 127, 0.05), 0 10px 30px rgba(0,0,0,0.5);
        }
        .unit-card:hover { transform: translateY(-8px); box-shadow: 0 15px 30px rgba(0, 255, 127, 0.2); border-color: #00ff7f; }

        .card-img { 
            width: 110px; height: 110px; object-fit: cover; margin: 0 auto 15px; 
            border-radius: 50%; border: 3px solid #00ff7f; background: #000; 
            box-shadow: 0 0 15px rgba(0, 255, 127, 0.3); transition: 0.3s;
        }
        .unit-card:hover .card-img { transform: scale(1.05); filter: brightness(1.2); box-shadow: 0 0 25px rgba(0, 255, 127, 0.6); }

        .unit-name { font-size: 1.3em; font-weight: bold; color: #fff; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .unit-desc { font-size: 0.9em; color: #aaa; min-height: 40px; margin-bottom: 15px; font-style: italic; line-height: 1.3; }
        
        .stats-row { display: flex; justify-content: center; gap: 15px; font-size: 1em; color: #ddd; margin-bottom: 20px; }
        .stat { background: rgba(0,0,0,0.4); padding: 5px 10px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.1); font-weight: bold; }

        .owned-badge {
            position: absolute; top: -10px; right: -10px;
            background: linear-gradient(135deg, #ffd700, #ffaa00); color: #1e1e2d; font-weight: bold;
            padding: 5px 12px; border-radius: 20px; font-size: 0.8em;
            box-shadow: 0 0 10px rgba(255, 215, 0, 0.8);
            border: 2px solid #fff;
            text-transform: uppercase;
        }

        .buy-button { 
            padding: 12px; border: none; border-radius: 10px; 
            background: linear-gradient(180deg, #ffcc00, #ff9900); 
            color: #1e1e2d; font-size: 1.1em; font-weight: bold; 
            cursor: pointer; width: 100%; text-transform: uppercase; font-family: 'Rajdhani', sans-serif;
            transition: 0.3s; letter-spacing: 1px;
            box-shadow: 0 0 15px rgba(255, 204, 0, 0.4);
        }
        .buy-button:hover:not(:disabled) { transform: scale(1.03); filter: brightness(1.2); box-shadow: 0 0 25px rgba(255, 204, 0, 0.7); }
        .buy-button:disabled { background: rgba(255,255,255,0.1); color: #888; border: 1px solid #555; cursor: not-allowed; box-shadow: none; }
        .section-title {
            margin: 18px 0 14px;
            color: #ff9900;
            font-size: 1.45em;
            text-transform: uppercase;
            letter-spacing: 2px;
        }
        .legend-card .card-img { border-radius: 12px; object-fit: cover; }

        .navigable.focused { outline: none; box-shadow: 0 0 0 3px #ffcc00, 0 0 20px #ffcc00; transform: scale(1.05); z-index: 5; border-radius: 10px; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="header">
        <h1>Marché <span>Noir</span></h1>
        <div class="gold-display">
            <span>💰</span> <span class="gold-val"><?= htmlspecialchars($user_gold) ?> G</span>
        </div>
        <a href="game_lobby.php" class="lobby-btn navigable">⬅ RETOUR LOBBY</a>
    </div>

    <div class="message-container">
        <?php if(isset($_GET['status'])): ?>
            <div class="message <?= $_GET['status'] == 'success' ? 'success' : 'error' ?>">
                <?= htmlspecialchars($_GET['message']) ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="container">
        <div class="section-title">Tours</div>
        <div class="shop-grid">
            <?php foreach ($shop_items as $unit): 
                $can_afford = $user_gold >= $unit['Price'];
                $img = cyberrush_unit_img_src_from_row($unit);
                $owned = $unit['owned_count'] > 0;
            ?>
                <div class="unit-card">
                    <?php if($owned): ?>
                        <div class="owned-badge">POSSÉDÉ: <?= $unit['owned_count'] ?></div>
                    <?php endif; ?>

                    <img src="<?= htmlspecialchars($img) ?>" class="card-img" alt="Unit" loading="lazy" decoding="async">
                    
                    <div class="unit-name"><?= htmlspecialchars($unit['Name']) ?></div>
                    <div class="unit-desc"><?= htmlspecialchars($unit['SpecialEffect'] ?: 'Aucun effet spécial détecté.') ?></div>

                    <div class="stats-row">
                        <span class="stat">⚔️ <?= $unit['Attack'] ?></span>
                        <span class="stat">⚡ <?= $unit['Attack_Speed'] ?></span>
                    </div>

                    <form action="buy_unit.php" method="post">
                        <input type="hidden" name="unit_id" value="<?= $unit['ID_Unit'] ?>">
                        <input type="hidden" name="unit_price" value="<?= $unit['Price'] ?>">
                        <input type="hidden" name="redirect_page" value="shop.php">
                        
                        <button type="submit" class="buy-button navigable" <?= !$can_afford ? 'disabled' : '' ?>>
                            <?php if(!$can_afford): ?>
                                MANQUE DE CRÉDITS
                            <?php else: ?>
                                <?= $owned ? '+1 COPIE' : 'DÉBLOQUER' ?> (<?= $unit['Price'] ?> G)
                            <?php endif; ?>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="section-title" style="margin-top:30px;">Légendes (5000 Gold)</div>
        <div class="shop-grid">
            <?php foreach ($legend_items as $legend):
                $owned = ((int)$legend['owned'] === 1);
                $can_afford = ((int)$user_gold >= 5000);
                $img = (string)($legend['image_src'] ?? 'https://placehold.co/110x110/444/fff?text=IMG');
            ?>
                <div class="unit-card legend-card">
                    <?php if($owned): ?>
                        <div class="owned-badge">POSSÉDÉ</div>
                    <?php endif; ?>

                    <img src="<?= htmlspecialchars($img) ?>" class="card-img" alt="Legend" loading="lazy" decoding="async"
                         onerror="this.onerror=null;this.src='https://placehold.co/110x110/444/fff?text=IMG';">
                    <div class="unit-name"><?= htmlspecialchars((string)$legend['legend_name']) ?></div>
                    <div class="unit-desc">Héros spécial utilisable en partie.</div>
                    <div class="stats-row">
                        <span class="stat">💰 5000</span>
                        <span class="stat"><?= $owned ? 'UNIQUE' : 'ACHAT' ?></span>
                    </div>

                    <form action="buy_legend.php" method="post">
                        <input type="hidden" name="legend_id" value="<?= (int)$legend['ID_Legend'] ?>">
                        <button type="submit" class="buy-button navigable" <?= ($owned || !$can_afford) ? 'disabled' : '' ?>>
                            <?php if ($owned): ?>
                                DÉJÀ POSSÉDÉ
                            <?php elseif (!$can_afford): ?>
                                MANQUE DE CRÉDITS
                            <?php else: ?>
                                ACHETER (5000 G)
                            <?php endif; ?>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <script src="audio_manager.js"></script>
    <script src="gamepad_nav.js"></script>
</body>
</html>