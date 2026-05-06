<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once 'grid_utils.php';
require_once 'legend_utils.php';
require_once __DIR__ . '/unit_image_utils.php';
require_once __DIR__ . '/avatar_image_utils.php';

// --- CONFIGURATION ---
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];
$game_id = isset($_GET['game_id']) ? intval($_GET['game_id']) : 0;
if (!$game_id) { header("Location: game_lobby.php"); exit(); }
$is_test_mode = !empty($_GET['test']);

try {
    $stmt = $pdo->prepare("SELECT * FROM game_sessions WHERE ID_Game = ?");
    $stmt->execute([$game_id]);
    $game = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$game) die("Partie introuvable.");

    $opp_id = ($game['Player1_ID'] == $user_id) ? $game['Player2_ID'] : $game['Player1_ID'];
    $my_initial_hp = ($game['Player1_ID'] == $user_id) ? $game['Player1_HP'] : $game['Player2_HP'];
    $my_legend_id = ($game['Player1_ID'] == $user_id) ? (int)($game['Player1_Legend'] ?? 0) : (int)($game['Player2_Legend'] ?? 0);
    $my_legend = $my_legend_id > 0 ? get_legend_row($pdo, $my_legend_id) : null;
    $my_legend_name = (string)($my_legend['legend_name'] ?? '');
    $my_legend_has_active = !empty($my_legend['actif']) && (strcasecmp($my_legend_name, 'Mordekaiser') !== 0);
    $opp_legend_id = ($game['Player1_ID'] == $user_id) ? (int)($game['Player2_Legend'] ?? 0) : (int)($game['Player1_Legend'] ?? 0);
    $opp_legend = $opp_legend_id > 0 ? get_legend_row($pdo, $opp_legend_id) : null;
    $opp_legend_name = (string)($opp_legend['legend_name'] ?? '');
    $my_legend_img = legend_image_url($my_legend_id);
    if ($my_legend_id > 0) {
        $stmtLegendImg = $pdo->prepare("SELECT Image_Data, Image_MimeType FROM legend WHERE ID_Legend = ? LIMIT 1");
        $stmtLegendImg->execute([$my_legend_id]);
        $legendImgRow = $stmtLegendImg->fetch(PDO::FETCH_ASSOC);
        if ($legendImgRow) {
            $blob = $legendImgRow['Image_Data'] ?? null;
            if (is_resource($blob)) $blob = stream_get_contents($blob);
            $mime = trim((string)($legendImgRow['Image_MimeType'] ?? ''));
            if ($mime === '' || strtolower($mime) === 'none') $mime = 'image/jpeg';
            if (is_string($blob) && $blob !== '') {
                $my_legend_img = 'data:' . $mime . ';base64,' . base64_encode($blob);
            }
        }
    }

    $stmt_u = $pdo->prepare("SELECT Pseudo, Avatar FROM users WHERE ID_Users = ?");
    $stmt_u->execute([$user_id]);
    $user = $stmt_u->fetch(PDO::FETCH_ASSOC);
    
    $avatar_path = 'https://placehold.co/100x100/333/fff?text=A';
    if (!empty($user['Avatar'])) {
        $amap = cyberrush_avatar_src_map_by_ids($pdo, [(int)$user['Avatar']]);
        $avatar_path = cyberrush_avatar_src_lookup($amap, $user['Avatar']);
    }

    if (!isset($_SESSION['game_data'][$game_id])) {
        $_SESSION['game_data'][$game_id] = [
            'elixir' => 50.0,
            'max_elixir' => 999.0,
            'regen_per_sec' => 2.0,
            'last_update' => microtime(true),
            'tower_generation_cost' => 10,
            'tower_cost_increment' => 10,
            'tower_cost_soft_cap' => 30,
            'tower_cost_decay_per_sec' => 1,
            'tower_cost_last_decay' => microtime(true),
        ];
    }

    $now = microtime(true);
    $dt = $now - $_SESSION['game_data'][$game_id]['last_update'];
    if ($dt > 0) {
        $regen = $_SESSION['game_data'][$game_id]['regen_per_sec'] * $dt;
        $_SESSION['game_data'][$game_id]['elixir'] = min(
            $_SESSION['game_data'][$game_id]['max_elixir'],
            $_SESSION['game_data'][$game_id]['elixir'] + $regen
        );
        $_SESSION['game_data'][$game_id]['last_update'] = $now;
    }
    $softCap = (int)($_SESSION['game_data'][$game_id]['tower_cost_soft_cap'] ?? 30);
    $decayPerSec = (int)($_SESSION['game_data'][$game_id]['tower_cost_decay_per_sec'] ?? 1);
    if (!isset($_SESSION['game_data'][$game_id]['tower_cost_last_decay'])) {
        $_SESSION['game_data'][$game_id]['tower_cost_last_decay'] = $now;
    }
    $elapsedDecaySec = (int)floor($now - (float)$_SESSION['game_data'][$game_id]['tower_cost_last_decay']);
    if ($elapsedDecaySec > 0 && $decayPerSec > 0) {
        $currentTowerCost = (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? 10);
        if ($currentTowerCost > $softCap) {
            $_SESSION['game_data'][$game_id]['tower_generation_cost'] = max($softCap, $currentTowerCost - ($elapsedDecaySec * $decayPerSec));
        }
        $_SESSION['game_data'][$game_id]['tower_cost_last_decay'] = (float)$_SESSION['game_data'][$game_id]['tower_cost_last_decay'] + $elapsedDecaySec;
    }
    $elixir = (int)floor($_SESSION['game_data'][$game_id]['elixir']);
    $max_elixir = (int)$_SESSION['game_data'][$game_id]['max_elixir'];
    $tower_generation_cost = (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? 10);

    $current_wave = isset($_SESSION['game_wave'][$game_id]['wave']) ? $_SESSION['game_wave'][$game_id]['wave'] : 1;

    $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
    $stmt_grid->execute([$user_id, $game_id]);
    $grid_json = $stmt_grid->fetchColumn();
    
    if (!$grid_json) {
        $empty = json_encode(grid_empty_2d());
        $pdo->prepare("INSERT INTO player_grids (ID_Users, ID_Game, Grid_State) VALUES (?, ?, ?)")->execute([$user_id, $game_id, $empty]);
        $grid = grid_empty_2d();
    } else {
        $gridRaw = json_decode($grid_json, true);
        $grid = grid_normalize($gridRaw);
        // Normalise / migre automatiquement vers le format 2D en BDD
        if (!grid_is_2d($gridRaw) || $gridRaw !== $grid) {
            $pdo->prepare("UPDATE player_grids SET Grid_State=? WHERE ID_Users=? AND ID_Game=?")
                ->execute([json_encode($grid), $user_id, $game_id]);
        }
    }

    // Noms des unités (pour visuels spéciaux, ex: Zone de Quarantaine)
    $unitNameById = [];
    $ids = [];
    if (grid_is_2d($grid)) {
        for ($r = 0; $r < 4; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $cell = $grid[$r][$c] ?? null;
                if (is_array($cell) && !empty($cell['id'])) $ids[] = (int)$cell['id'];
            }
        }
    }
    $ids = array_values(array_unique(array_filter($ids)));
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtU = $pdo->prepare("SELECT ID_Unit, Name FROM units WHERE ID_Unit IN ($placeholders)");
        $stmtU->execute($ids);
        $unitNameById = $stmtU->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    }

    $stmt_opp_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
    $stmt_opp_grid->execute([$opp_id, $game_id]);
    $opp_grid_json = $stmt_opp_grid->fetchColumn();
    $opp_grid_raw = $opp_grid_json ? json_decode($opp_grid_json, true) : null;
    $opp_grid = $opp_grid_raw ? grid_normalize($opp_grid_raw) : grid_empty_2d();

    $deck = $pdo->prepare("
        SELECT
            ud.ID_Unit,
            pu.Level,
            u.Name,
            u.Type,
            u.SpecialEffect,
            u.Attack,
            u.Attack_Growth,
            u.Attack_Speed,
            u.ATS_Growth
        FROM user_deck ud
        JOIN player_units pu ON ud.ID_Users = pu.ID_Users AND ud.ID_Unit = pu.ID_Unit
        LEFT JOIN units u ON u.ID_Unit = ud.ID_Unit
        WHERE ud.ID_Users = ?
    ");
    $deck->execute([$user_id]);
    $my_deck = $deck->fetchAll(PDO::FETCH_ASSOC);

    // Visuels tours : data URI base64 comme les légendes dans collection.php (évite unit_image.php + SW)
    $unitTowerImgSrc = [];
    $needUnitIds = [];
    foreach ($my_deck as $c) {
        $uid = (int)($c['ID_Unit'] ?? 0);
        if ($uid > 0) {
            $needUnitIds[$uid] = true;
        }
    }
    foreach ([$grid, $opp_grid] as $g2) {
        if (!grid_is_2d($g2)) {
            continue;
        }
        for ($r = 0; $r < 4; $r++) {
            for ($col = 0; $col < 8; $col++) {
                $cell = $g2[$r][$col] ?? null;
                if (is_array($cell) && !empty($cell['id'])) {
                    $needUnitIds[(int)$cell['id']] = true;
                }
            }
        }
    }
    $idListForImg = array_keys($needUnitIds);
    if (!empty($idListForImg)) {
        $ph = implode(',', array_fill(0, count($idListForImg), '?'));
        $stmtUnitImg = $pdo->prepare("SELECT ID_Unit, Image_Data, Image_MimeType FROM units WHERE ID_Unit IN ($ph)");
        $stmtUnitImg->execute($idListForImg);
        while ($uimg = $stmtUnitImg->fetch(PDO::FETCH_ASSOC)) {
            $unitTowerImgSrc[(int)$uimg['ID_Unit']] = cyberrush_unit_img_src_from_row($uimg);
        }
    }

    // Stats unités côté client
    // Important: on envoie TOUTES les unités pour que les détections (Firewall/Serveur/etc.)
    // fonctionnent même si une unité est générée après le chargement.
    $unitStatsById = [];
    $stmtUnits = $pdo->query("SELECT ID_Unit, Name, Type, SpecialEffect, Attack, Attack_Growth, Attack_Speed, ATS_Growth FROM units");
    foreach ($stmtUnits->fetchAll(PDO::FETCH_ASSOC) as $urow) {
        $uid = (int)$urow['ID_Unit'];
        $unitStatsById[$uid] = [
            'id' => $uid,
            'name' => (string)($urow['Name'] ?? ''),
            'type' => (string)($urow['Type'] ?? ''),
            'special' => (string)($urow['SpecialEffect'] ?? ''),
            'atk' => (float)($urow['Attack'] ?? 1),
            'atk_g' => (float)($urow['Attack_Growth'] ?? 0),
            'as' => (float)($urow['Attack_Speed'] ?? 1),
            'as_g' => (float)($urow['ATS_Growth'] ?? 0),
        ];
    }

    // Stats ennemis côté client (pour simulation locale)
    $enemyTypes = [];
    $stmtEn = $pdo->query("SELECT ID_Enemy, Name, Base_HP, Movement_Speed, Reward_Elixir, Difficulty, Passive, Image_Data, Image_MimeType FROM enemies");
    foreach ($stmtEn->fetchAll(PDO::FETCH_ASSOC) as $er) {
        $img = null;
        if (!empty($er['Image_Data'])) {
            $img = 'data:' . ($er['Image_MimeType'] ?? 'image/png') . ';base64,' . base64_encode($er['Image_Data']);
        }
        $eid = (int)$er['ID_Enemy'];
        $enemyTypes[$eid] = [
            'id' => $eid,
            'name' => (string)($er['Name'] ?? ''),
            'hp' => (int)($er['Base_HP'] ?? 50),
            'speed' => (float)($er['Movement_Speed'] ?? 1.0),
            'reward' => (int)($er['Reward_Elixir'] ?? 0),
            'diff' => (int)($er['Difficulty'] ?? 1),
            'passive' => (string)($er['Passive'] ?? ''),
            'img' => $img,
        ];
    }

    $show_game_chat = !empty($opp_id) && !empty($game['Player2_ID']) && (($game['Status'] ?? '') !== 'Finished');
} catch (Exception $e) { die($e->getMessage()); }
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Combat - RushData</title>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
    <?php require_once __DIR__ . '/sw_register_head.php'; ?>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { margin: 0; font-family: 'Rajdhani', sans-serif; background: #1e1e2d; color: #fff; overflow: hidden; display: flex; height: 100vh; }
        
        #background-video { position: fixed; right: 0; bottom: 0; min-width: 100%; min-height: 100%; width: auto; height: auto; z-index: -2; object-fit: cover; opacity: 0.4; }
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: radial-gradient(circle, rgba(30,30,45,0.5) 0%, rgba(10,10,20,0.9) 100%); z-index: -1; }

        .left-panel { width: 260px; background: rgba(30, 30, 45, 0.85); backdrop-filter: blur(10px); padding: 20px; display: flex; flex-direction: column; gap: 20px; border-right: 2px solid #00ff7f; position: relative; z-index: 1400; overflow-x: visible; overflow-y: auto; }
        .player-info { display: flex; align-items: center; gap: 10px; background: rgba(0,0,0,0.3); padding: 10px; border-radius: 10px; border: 1px solid #00ff7f; }
        .player-info img { width: 50px; height: 50px; border-radius: 50%; border: 2px solid #00ff7f; object-fit: cover; }
        
        .elixir-box { text-align: center; font-size: 1.5em; color: #d66dff; font-weight: bold; text-shadow: 0 0 10px #d66dff; }
        .elixir-bar { width: 100%; height: 8px; background: #222; border-radius: 4px; margin-top: 5px; border: 1px solid #d66dff; overflow: hidden; }
        .elixir-fill { height: 100%; background: #d66dff; width: 0%; transition: width 0.2s; }
        
        .deck-list { display: flex; flex-direction: column; gap: 10px; overflow: visible; flex: 1; align-items: center; width: 100%; }
        .deck-list .card {
            width: 70px;
            min-width: 70px;
            max-width: 70px;
            height: 90px;
            min-height: 90px;
            max-height: 90px;
            flex: 0 0 90px;
            background: rgba(60,60,80,0.8);
            border: 2px solid #00ff7f;
            border-radius: 8px;
            position: relative;
            overflow: visible;
            box-sizing: border-box;
        }
        .deck-list .card img { display: block; width: 100% !important; height: 100% !important; object-fit: cover; border-radius: 6px; }
        .deck-list .card.disabled-card { filter: grayscale(1); opacity: 0.5; border-color: #ff4d4d; box-shadow: 0 0 10px rgba(255, 77, 77, 0.4); }
        .deck-list .card .card-overlay {
            position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
            background: rgba(0,0,0,0.55); color: #ff4d4d; font-weight: bold; font-size: 1.4em;
            text-shadow: 0 0 10px rgba(255,77,77,0.9);
        }
        .tower-info-panel {
            position: absolute;
            left: calc(100% + 10px);
            top: 50%;
            transform: translateY(-50%) translateX(6px);
            width: 260px;
            background: rgba(10, 12, 22, 0.96);
            border: 1px solid rgba(0, 255, 127, 0.45);
            border-radius: 12px;
            box-shadow: 0 10px 28px rgba(0,0,0,0.65), 0 0 20px rgba(0,255,127,0.14);
            padding: 10px;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.16s ease, transform 0.16s ease;
            z-index: 1300;
            text-align: left;
        }
        .deck-list .card:hover .tower-info-panel,
        .deck-list .card:focus-within .tower-info-panel {
            opacity: 1;
            transform: translateY(-50%) translateX(0);
        }
        .tower-info-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
        }
        .tower-info-name {
            font-size: 0.95em;
            font-weight: bold;
            color: #f2fff8;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }
        .tower-info-level {
            font-size: 0.74em;
            border-radius: 999px;
            padding: 2px 8px;
            border: 1px solid rgba(0,255,127,0.45);
            background: rgba(0,255,127,0.10);
            color: #88ffd1;
            font-weight: bold;
        }
        .tower-info-row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 7px;
        }
        .tower-info-row:last-child { margin-bottom: 0; }
        .tower-tag {
            flex: 0 0 64px;
            text-align: center;
            border-radius: 8px;
            padding: 2px 6px;
            font-size: 0.68em;
            font-weight: 800;
            letter-spacing: 0.6px;
            border: 1px solid;
        }
        .tower-tag.stats { color: #8de5ff; border-color: rgba(110,210,255,0.55); background: rgba(110,210,255,0.12); }
        .tower-tag.desc { color: #ffcc80; border-color: rgba(255,204,128,0.50); background: rgba(255,204,128,0.10); }
        .tower-info-text { color: #d8f1e5; font-size: 0.78em; line-height: 1.25; }
        .tower-stat { font-weight: 700; letter-spacing: 0.2px; }
        .tower-stat.atk { color: #ff7f9f; text-shadow: 0 0 8px rgba(255,127,159,0.45); }
        .tower-stat.as { color: #7fd7ff; text-shadow: 0 0 8px rgba(127,215,255,0.45); }
        .tower-stat.dps { color: #ca9dff; text-shadow: 0 0 8px rgba(202,157,255,0.45); }

        .game-area { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; position: relative; gap: 30px; }
        #combat-canvas { position: absolute; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; z-index: 999; }

        .grid-container { position: relative; padding: 50px; background: rgba(255, 77, 77, 0.05); border: 2px dashed rgba(255, 77, 77, 0.5); border-radius: 20px; }
        .grid {
            display: grid; grid-template-columns: repeat(8, 80px); grid-template-rows: repeat(4, 80px);
            gap: 5px;
            background: linear-gradient(180deg, rgba(0, 20, 40, 0.55), rgba(0, 10, 22, 0.65));
            padding: 8px;
            border-radius: 14px;
            border: 2px solid rgba(0,255,127,0.8);
            box-shadow: 0 0 28px rgba(0,255,127,0.12), inset 0 0 30px rgba(0,0,0,0.25);
            backdrop-filter: blur(6px);
            position: relative;
            z-index: 10;
        }
        .grid-opponent { border-color: #ff4d4d; }

        .cell {
            width: 80px; height: 80px;
            background: rgba(255, 255, 255, 0.045);
            border: 1px dashed rgba(0, 255, 127, 0.28);
            border-radius: 10px;
            position: relative;
            display: flex;
            justify-content: center;
            align-items: center;
            overflow: hidden;
            transition: transform 0.12s ease, background 0.12s ease, border-color 0.12s ease, box-shadow 0.12s ease;
        }
        .cell:hover {
            background: rgba(0, 255, 127, 0.06);
            border-color: rgba(0, 255, 127, 0.5);
            box-shadow: 0 0 0 1px rgba(0,255,127,0.25) inset, 0 0 18px rgba(0,255,127,0.10);
        }
        .cell.drag-over { background: rgba(0, 255, 127, 0.18); border-color: #00ff7f; transform: scale(1.04); z-index: 20; box-shadow: 0 0 0 2px rgba(0,255,127,0.35) inset, 0 0 30px rgba(0,255,127,0.2); }
        .cell.drop-invalid { border-color: rgba(255,77,77,0.85) !important; box-shadow: 0 0 0 2px rgba(255,77,77,0.35) inset, 0 0 22px rgba(255,77,77,0.18); }
        .cell.drop-valid { border-color: rgba(0,255,127,0.85) !important; }
        .cell.drop-merge { border-color: rgba(214,109,255,0.9) !important; box-shadow: 0 0 0 2px rgba(214,109,255,0.35) inset, 0 0 26px rgba(214,109,255,0.20); }
        .cell.placed-pop { animation: placedPop 260ms ease-out; }
        @keyframes placedPop { 0%{ transform: scale(0.92);} 55%{ transform: scale(1.06);} 100%{ transform: scale(1);} }
        
        .cell img { max-width: 90%; max-height: 90%; object-fit: contain; cursor: grab; z-index: 2; }
        .cell img:active { cursor: grabbing; }
        .cell.unit-disabled img { filter: grayscale(1) brightness(0.7); opacity: 0.55; }
        .cell .disabled-overlay {
            position: absolute; inset: 0; display:flex; align-items:center; justify-content:center;
            background: rgba(0,0,0,0.45); z-index: 9; pointer-events:none;
            font-size: 1.4em; color: #ff4d4d; text-shadow: 0 0 10px rgba(255,77,77,0.8);
        }
        .cell.flash-disabled { animation: flashDisabled 800ms ease-out; }
        @keyframes flashDisabled {
            0% { box-shadow: 0 0 0 0 rgba(255,77,77,0.0); transform: scale(1); }
            30% { box-shadow: 0 0 25px 6px rgba(255,77,77,0.65); transform: scale(1.08); }
            100% { box-shadow: 0 0 0 0 rgba(255,77,77,0.0); transform: scale(1); }
        }
        .cell.flash-explosion { animation: flashExplosion 700ms ease-out; }
        @keyframes flashExplosion {
            0% { box-shadow: 0 0 0 0 rgba(255,153,0,0.0); }
            35% { box-shadow: 0 0 35px 10px rgba(255,153,0,0.75); }
            100% { box-shadow: 0 0 0 0 rgba(255,153,0,0.0); }
        }

        /* Toast effets */
        #effect-toast {
            position: fixed; top: 25px; left: 50%; transform: translateX(-50%);
            padding: 12px 18px; border-radius: 14px; background: rgba(0,0,0,0.65);
            border: 1px solid rgba(255,255,255,0.18); color: #fff; font-weight: bold;
            z-index: 20000; opacity: 0; pointer-events: none; transition: opacity 0.2s, transform 0.2s;
            backdrop-filter: blur(10px);
        }
        #effect-toast.show { opacity: 1; }

        .level-tag { position: absolute; bottom: 4px; right: 5px; background: rgba(0,0,0,0.75); color: #fff; padding: 2px 6px; font-size: 0.75em; font-weight: 800; border-radius: 8px; border: 1px solid rgba(255,255,255,0.18); z-index: 10; letter-spacing: 0.5px; backdrop-filter: blur(6px); }
        .merged-tower-style { border: 2px solid #b533ff !important; background: rgba(181, 51, 255, 0.05); box-shadow: 0 0 10px #b533ff, inset 0 0 5px rgba(181, 51, 255, 0.5); }
        .merged-tower-style .level-tag { color: #ffcc00; border-color: #ffcc00; }

        @keyframes mergeGlowAnim {
            0% { box-shadow: 0 0 10px #b533ff, inset 0 0 10px #b533ff; border-color: #b533ff; transform: scale(1); filter: brightness(1); }
            50% { box-shadow: 0 0 50px #d66dff, inset 0 0 30px #d66dff; border-color: #d66dff; transform: scale(1.15); filter: brightness(1.8); }
            100% { box-shadow: 0 0 10px #b533ff, inset 0 0 5px rgba(181, 51, 255, 0.5); border-color: #b533ff; transform: scale(1); filter: brightness(1); }
        }
        .merge-flash { animation: mergeGlowAnim 1.5s ease-out; z-index: 100; }
        
        /* DESIGN DES ENNEMIS (Barre de vie fixe, image rotative) */
        #enemy-layer { position: absolute; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; z-index: 50; }
        .enemy-unit { position: absolute; width: 60px; height: 60px; transform: translate(-50%, -50%); z-index: 100; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .enemy-unit.slowed { filter: drop-shadow(0 0 10px rgba(0,180,255,0.9)) drop-shadow(0 0 20px rgba(0,180,255,0.5)); }
        .enemy-unit.aura-flash { filter: drop-shadow(0 0 12px rgba(0,255,255,0.95)) drop-shadow(0 0 28px rgba(0,255,255,0.55)); }
        .sprite-container { width: 100%; height: 100%; position: absolute; display: flex; align-items: center; justify-content: center; }
        .enemy-sprite { width: 100%; height: 100%; background-size: cover; border-radius: 50%; border: 2px solid #ff4d4d; box-shadow: 0 0 15px rgba(255, 77, 77, 0.6); background-color: rgba(0,0,0,0.7); transition: transform 0.2s ease-out; }
        
        .hp-bar { width: 100%; height: 5px; background: red; margin-top: -15px; border:1px solid #000; z-index: 10; position: absolute; top: 0; border-radius: 3px; }
        .hp-fill { height: 100%; background: #00ff7f; width: 100%; border-radius: 2px; }

        /* VISUELS CAPACITÉS: pièges Firewall sur le chemin */
        #trap-layer { position: absolute; top: 0; left: 0; width: 100%; height: 100%; pointer-events: none; z-index: 40; }
        .trap-cell{
            position:absolute;
            width: 60px;
            height: 60px;
            transform: translate(-50%, -50%);
            border-radius: 14px;
            background: radial-gradient(circle at 30% 30%, rgba(0,255,127,0.35), rgba(0,255,127,0.05));
            border: 1px solid rgba(0,255,127,0.55);
            box-shadow: 0 0 18px rgba(0,255,127,0.35);
        }
        .trap-cell::after{
            content:"🔥";
            position:absolute;
            inset:0;
            display:flex;
            align-items:center;
            justify-content:center;
            font-size: 26px;
            opacity: 0.9;
            filter: drop-shadow(0 0 8px rgba(0,255,127,0.8));
        }
        .trap-pulse{ animation: trapPulse 1.2s ease-in-out infinite; }
        @keyframes trapPulse{
            0%,100%{ transform: translate(-50%, -50%) scale(1); opacity: 0.9; }
            50%{ transform: translate(-50%, -50%) scale(1.06); opacity: 1; }
        }

        /* VISUELS CAPACITÉS: aura carrée Zone de Quarantaine (rayon 1) */
        .cell.quarantine { z-index: 25; overflow: visible; }
        .cell.quarantine::before{
            content:"";
            position:absolute;
            left: 50%;
            top: 50%;
            width: 255px; /* 3*80 + 2*5 (gap) */
            height: 255px;
            transform: translate(-50%, -50%);
            border-radius: 14px;
            border: 2px solid rgba(0, 255, 255, 0.35);
            box-shadow:
                0 0 18px rgba(0,255,255,0.25),
                0 0 40px rgba(0,255,255,0.15),
                inset 0 0 18px rgba(0,255,255,0.18);
            background:
                radial-gradient(circle at 30% 30%, rgba(0,255,255,0.12), transparent 65%),
                radial-gradient(circle at 70% 70%, rgba(0,180,255,0.10), transparent 60%);
            pointer-events:none;
            animation: quarantinePulse 1.1s ease-in-out infinite;
            z-index: 1;
        }
        .cell.quarantine::after{
            content:"⚡";
            position:absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            font-size: 18px;
            opacity: 0.85;
            color: rgba(0,255,255,0.9);
            text-shadow: 0 0 12px rgba(0,255,255,0.8);
            pointer-events:none;
            z-index: 3;
        }
        @keyframes quarantinePulse{
            0%,100%{ opacity: 0.55; filter: brightness(1); }
            50%{ opacity: 0.95; filter: brightness(1.35); }
        }

        /* UI firewall: badge sur la tour indiquant le step */
        .cell.firewall-tower { outline: 2px solid rgba(0,255,127,0.55); box-shadow: 0 0 18px rgba(0,255,127,0.25); }
        .cell .firewall-badge{
            position:absolute;
            top: 4px;
            left: 4px;
            padding: 2px 6px;
            border-radius: 10px;
            background: rgba(0,0,0,0.75);
            border: 1px solid rgba(0,255,127,0.55);
            color: #00ff7f;
            font-weight: 800;
            font-size: 11px;
            z-index: 30;
            display:flex;
            align-items:center;
            gap:4px;
            pointer-events:none;
            text-shadow: 0 0 10px rgba(0,255,127,0.4);
        }
        .cell .firewall-badge .flame{ font-size: 12px; line-height: 1; }

        /* UI firewall: case du chemin affectée */
        .cell.firewall-path {
            box-shadow: 0 0 0 2px rgba(0,255,127,0.65) inset, 0 0 28px rgba(0,255,127,0.35);
            border-color: rgba(0,255,127,0.85) !important;
            background: radial-gradient(circle at 30% 30%, rgba(0,255,127,0.22), rgba(0,255,127,0.05));
            z-index: 15;
        }

        /* Feedback fusion: petite étincelle */
        .cell.drop-merge::before{
            content:"";
            position:absolute;
            inset:0;
            background: radial-gradient(circle at 35% 35%, rgba(214,109,255,0.18), transparent 55%);
            pointer-events:none;
        }
        .cell.firewall-path::after{
            content:"🔥";
            position:absolute;
            top: 6px;
            right: 6px;
            font-size: 16px;
            opacity: 0.9;
            filter: drop-shadow(0 0 10px rgba(0,255,127,0.8));
            pointer-events:none;
        }
        
        .bottom-bar { position: fixed; bottom: 30px; left: 50%; transform: translateX(-50%); min-width: 500px; height: 80px; background: rgba(30, 30, 45, 0.95); border: 2px solid #00ff7f; border-radius: 40px; display: flex; justify-content: center; align-items: center; gap: 30px; padding: 0 40px; z-index: 1000; box-shadow: 0 10px 30px rgba(0,0,0,0.8); backdrop-filter: blur(10px); }

        /* Chat in-game (multijoueur) */
        #game-chat-toggle {
            position: fixed; right: 18px; bottom: 128px; z-index: 11050;
            width: 48px; height: 48px; border-radius: 50%;
            border: 2px solid rgba(0, 255, 127, 0.75); background: rgba(18, 22, 38, 0.92);
            color: #00ff7f; font-size: 1.35em; cursor: pointer;
            box-shadow: 0 6px 20px rgba(0,0,0,0.45); backdrop-filter: blur(8px);
            display: flex; align-items: center; justify-content: center;
        }
        #game-chat-toggle:hover { border-color: #00ff7f; box-shadow: 0 0 18px rgba(0,255,127,0.35); }
        #game-chat-panel {
            position: fixed; right: 18px; bottom: 188px; z-index: 11040;
            width: min(340px, calc(100vw - 36px)); max-height: min(42vh, 320px);
            background: rgba(14, 16, 28, 0.94); border: 1px solid rgba(0, 255, 127, 0.45);
            border-radius: 14px; box-shadow: 0 12px 40px rgba(0,0,0,0.55);
            display: none; flex-direction: column; overflow: hidden; backdrop-filter: blur(12px);
        }
        #game-chat-panel.open { display: flex; }
        #game-chat-panel header {
            padding: 10px 12px; font-size: 0.85em; font-weight: 700; letter-spacing: 0.08em;
            text-transform: uppercase; color: #b8ffe0; border-bottom: 1px solid rgba(0,255,127,0.25);
            display: flex; justify-content: space-between; align-items: center;
        }
        #game-chat-close { background: transparent; border: none; color: #aaa; cursor: pointer; font-size: 1.2em; line-height: 1; padding: 4px 8px; }
        #game-chat-close:hover { color: #fff; }
        #game-chat-log {
            flex: 1; overflow-y: auto; padding: 10px 12px; font-size: 0.88em; line-height: 1.35;
            min-height: 120px; max-height: 220px;
        }
        #game-chat-log .gc-line { margin-bottom: 8px; word-break: break-word; }
        #game-chat-log .gc-me { color: #9defff; }
        #game-chat-log .gc-them { color: #e8e0ff; }
        #game-chat-log .gc-name { font-weight: 700; color: #00ff7f; margin-right: 6px; }
        #game-chat-log .gc-err { color: #ff8a8a; font-size: 0.85em; }
        #game-chat-form { display: flex; gap: 8px; padding: 10px; border-top: 1px solid rgba(255,255,255,0.08); }
        #game-chat-input {
            flex: 1; border-radius: 10px; border: 1px solid rgba(0,255,127,0.35);
            background: rgba(0,0,0,0.35); color: #fff; padding: 8px 10px; font-family: inherit; font-size: 0.9em;
        }
        #game-chat-send {
            border-radius: 10px; border: 1px solid #00ff7f; background: rgba(0,255,127,0.15);
            color: #00ff7f; font-weight: 700; padding: 8px 14px; cursor: pointer; font-family: inherit;
        }
        #game-chat-send:hover { background: rgba(0,255,127,0.28); }

        .wave-info { text-align: center; color: #fff; }
        .wave-num { font-size: 1.8em; color: #00ff7f; font-weight: bold; }
        .legend-cta { display: flex; flex-direction: column; align-items: center; gap: 4px; min-width: 92px; position: relative; }
        .legend-btn { width: 72px; height: 72px; border-radius: 10px; border: 2px solid #ffcc00; background: rgba(0,0,0,0.35); cursor: pointer; padding: 0; overflow: hidden; }
        .legend-btn img { width: 100%; height: 100%; object-fit: cover; }
        .legend-btn[disabled] { opacity: 0.45; cursor: not-allowed; border-color: #666; }
        .legend-cd { font-size: 0.78em; color: #ffcc80; text-align: center; min-height: 16px; }
        .legend-info-panel {
            position: absolute;
            left: 50%;
            bottom: calc(100% + 14px);
            transform: translateX(-50%) translateY(6px);
            width: 290px;
            background: rgba(12, 14, 24, 0.96);
            border: 1px solid rgba(255, 204, 0, 0.45);
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.65), 0 0 22px rgba(255,204,0,0.14);
            padding: 10px;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.16s ease, transform 0.16s ease;
            z-index: 1200;
        }
        .legend-cta:hover .legend-info-panel,
        .legend-cta:focus-within .legend-info-panel {
            opacity: 1;
            transform: translateX(-50%) translateY(0);
        }
        .legend-info-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
        }
        .legend-info-name {
            font-size: 0.96em;
            font-weight: bold;
            color: #fff;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .legend-info-state {
            font-size: 0.72em;
            font-weight: bold;
            border-radius: 999px;
            padding: 2px 8px;
            border: 1px solid rgba(255,255,255,0.2);
            background: rgba(255,255,255,0.07);
            color: #ddd;
        }
        .legend-info-state.ready {
            color: #00ff7f;
            border-color: rgba(0,255,127,0.55);
            background: rgba(0,255,127,0.12);
        }
        .legend-info-row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 7px;
        }
        .legend-info-row:last-child { margin-bottom: 0; }
        .legend-tag {
            flex: 0 0 58px;
            text-align: center;
            border-radius: 8px;
            padding: 2px 6px;
            font-size: 0.7em;
            font-weight: 800;
            letter-spacing: 0.6px;
            border: 1px solid;
        }
        .legend-tag.passive { color: #00e1ff; border-color: rgba(0,225,255,0.45); background: rgba(0,225,255,0.10); }
        .legend-tag.active { color: #ffcc80; border-color: rgba(255,204,128,0.45); background: rgba(255,204,128,0.10); }
        .legend-info-text {
            color: #d8d8d8;
            font-size: 0.78em;
            line-height: 1.25;
        }
        #legend-vfx-overlay {
            position: fixed;
            inset: 0;
            pointer-events: none;
            opacity: 0;
            z-index: 1600;
        }
        #legend-vfx-layer {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 1605;
            overflow: hidden;
        }
        #legend-vfx-overlay.show { animation: legendOverlayFlash 560ms ease-out; }
        @keyframes legendOverlayFlash {
            0% { opacity: 0; }
            22% { opacity: 1; }
            100% { opacity: 0; }
        }
        .legend-theme-kindred { box-shadow: 0 0 0 2px rgba(240,240,255,0.5) inset, 0 0 35px rgba(180,220,255,0.35) inset; }
        .legend-theme-azir { box-shadow: 0 0 0 2px rgba(255,220,100,0.45) inset, 0 0 45px rgba(255,186,60,0.32) inset; }
        .legend-theme-morde { box-shadow: 0 0 0 2px rgba(180,90,255,0.4) inset, 0 0 48px rgba(140,60,220,0.35) inset; }
        .legend-theme-karthus { box-shadow: 0 0 0 2px rgba(190,120,255,0.42) inset, 0 0 60px rgba(120,40,160,0.40) inset; }
        .legend-theme-ornn { box-shadow: 0 0 0 2px rgba(255,170,80,0.5) inset, 0 0 50px rgba(255,120,40,0.35) inset; }
        .legend-theme-briar { box-shadow: 0 0 0 2px rgba(255,90,120,0.45) inset, 0 0 58px rgba(220,40,90,0.40) inset; }
        .legend-particle {
            position: fixed;
            border-radius: 999px;
            pointer-events: none;
            will-change: transform, opacity;
            mix-blend-mode: screen;
        }
        .legend-ring {
            position: fixed;
            border-radius: 999px;
            pointer-events: none;
            border: 2px solid rgba(255,255,255,0.7);
            box-shadow: 0 0 20px rgba(255,255,255,0.35);
            mix-blend-mode: screen;
            will-change: transform, opacity;
        }
        .legend-streak {
            position: fixed;
            width: 3px;
            height: 60px;
            border-radius: 999px;
            pointer-events: none;
            opacity: 0.9;
            filter: blur(0.2px);
            mix-blend-mode: screen;
            will-change: transform, opacity;
        }
        .player-grid.legend-azir-wave { animation: legendGridPulseAzir 900ms ease-out; }
        .player-grid.legend-ornn-wave { animation: legendGridPulseOrnn 900ms ease-out; }
        .bottom-bar.legend-kindred-shield { animation: legendKindredShield 820ms ease-out; }
        .bottom-bar.legend-briar-rage { box-shadow: 0 10px 30px rgba(0,0,0,0.8), 0 0 24px rgba(255,65,110,0.65), inset 0 0 10px rgba(255,65,110,0.25); border-color: rgba(255,80,130,0.95); }
        @keyframes legendGridPulseAzir {
            0% { box-shadow: 0 0 0 rgba(255,200,80,0.0); }
            35% { box-shadow: 0 0 35px rgba(255,200,80,0.65), inset 0 0 28px rgba(255,180,30,0.35); }
            100% { box-shadow: 0 0 0 rgba(255,200,80,0.0); }
        }
        @keyframes legendGridPulseOrnn {
            0% { box-shadow: 0 0 0 rgba(255,140,60,0.0); }
            35% { box-shadow: 0 0 40px rgba(255,140,60,0.60), inset 0 0 24px rgba(255,110,40,0.32); }
            100% { box-shadow: 0 0 0 rgba(255,140,60,0.0); }
        }
        @keyframes legendKindredShield {
            0% { box-shadow: 0 10px 30px rgba(0,0,0,0.8), 0 0 0 rgba(180,220,255,0.0); }
            45% { box-shadow: 0 10px 30px rgba(0,0,0,0.8), 0 0 30px rgba(180,220,255,0.72), inset 0 0 20px rgba(180,220,255,0.22); }
            100% { box-shadow: 0 10px 30px rgba(0,0,0,0.8), 0 0 0 rgba(180,220,255,0.0); }
        }
        
        .btn { padding: 12px 30px; font-family: 'Rajdhani'; font-size: 1.1em; font-weight: bold; border: none; border-radius: 25px; cursor: pointer; text-transform: uppercase; text-decoration: none; display:flex; align-items:center; justify-content:center; }
        .btn-gen { background: linear-gradient(180deg, #ffcc00, #ff9900); color: #1e1e2d; box-shadow: 0 0 15px rgba(255, 204, 0, 0.4); }
        .btn-gen:disabled { background: #555; box-shadow: none; cursor: not-allowed; opacity: 0.7; }
        .btn-quit { background: rgba(231, 76, 60, 0.2); border: 1px solid #e74c3c; color: #e74c3c; }
        
        /* OVERLAY GAME OVER */
        .game-over-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.95); z-index: 9999; flex-direction: column; justify-content: center; align-items: center; backdrop-filter: blur(10px); }
        .game-over-text { font-size: 6em; font-weight: bold; text-transform: uppercase; margin-bottom: 10px; animation: pulse 1s infinite; }
        .reward-text { font-size: 2.5em; font-weight: bold; margin-bottom: 40px; background: rgba(0,0,0,0.5); padding: 15px 30px; border-radius: 20px; border: 2px solid; }
        .wheel-panel { min-width: 360px; text-align: center; }
        .wheel-wrap { position: relative; width: 150px; height: 150px; margin: 8px auto 10px auto; }
        .wheel-disc {
            width: 150px; height: 150px; border-radius: 50%;
            border: 3px solid rgba(255,255,255,0.25);
            background: conic-gradient(from -90deg, rgba(0,255,127,0.72) 0deg 10deg, rgba(255,255,255,0.10) 10deg 360deg);
            box-shadow: 0 0 24px rgba(170,120,255,0.45), inset 0 0 24px rgba(255,255,255,0.12);
            transform: rotate(0deg);
            transition: transform 3.2s cubic-bezier(.12,.68,.08,1), box-shadow .2s ease;
        }
        .wheel-pointer {
            position: absolute; top: -10px; left: 50%; transform: translateX(-50%);
            width: 0; height: 0;
            border-left: 10px solid transparent;
            border-right: 10px solid transparent;
            border-bottom: 16px solid #fff;
            filter: drop-shadow(0 0 8px rgba(255,255,255,0.7));
        }
        .wheel-percent {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            font-size: 1.15em;
            font-weight: 800;
            color: #00ff7f;
            text-shadow: 0 0 10px rgba(0,255,127,0.75);
            pointer-events: none;
        }
        .wheel-status { font-size: 0.85em; color: #e7d7ff; }
        @keyframes pulse { 0% { transform: scale(1); } 50% { transform: scale(1.05); } 100% { transform: scale(1); } }
    </style>
    <style id="void-pulsar-theme">
        :root {
            --void-bg: #08060f;
            --void-panel: rgba(15, 10, 28, 0.78);
            --void-panel-strong: rgba(12, 8, 24, 0.9);
            --void-border: rgba(146, 102, 255, 0.5);
            --void-border-soft: rgba(146, 102, 255, 0.28);
            --void-text: #f1eaff;
            --void-muted: #b8a5da;
            --void-accent: #b06cff;
            --void-accent-2: #65d3ff;
            --void-danger: #ff5f9e;
            --void-glow: 0 0 30px rgba(120, 67, 230, 0.35);
        }

        body {
            background:
                radial-gradient(circle at 18% 18%, rgba(124, 75, 255, 0.18), transparent 36%),
                radial-gradient(circle at 80% 22%, rgba(70, 170, 255, 0.1), transparent 34%),
                radial-gradient(circle at 50% 100%, rgba(189, 90, 255, 0.12), transparent 44%),
                var(--void-bg);
            color: var(--void-text);
        }

        .overlay {
            background:
                radial-gradient(circle at 35% 40%, rgba(102, 60, 200, 0.18), transparent 45%),
                radial-gradient(circle at 70% 20%, rgba(30, 0, 80, 0.2), transparent 34%),
                linear-gradient(180deg, rgba(4, 4, 14, 0.76), rgba(3, 3, 10, 0.95));
        }

        .left-panel {
            background: linear-gradient(180deg, rgba(20, 12, 38, 0.9), rgba(8, 7, 20, 0.88));
            border-right: 1px solid var(--void-border);
            box-shadow: inset -1px 0 0 rgba(200, 170, 255, 0.1), 0 0 30px rgba(82, 36, 178, 0.2);
        }

        .player-info {
            background: var(--void-panel);
            border: 1px solid var(--void-border);
            box-shadow: var(--void-glow);
        }

        .player-info img {
            border-color: rgba(170, 112, 255, 0.85);
            box-shadow: 0 0 22px rgba(149, 86, 255, 0.45);
        }

        .elixir-box {
            color: var(--void-accent);
            text-shadow: 0 0 12px rgba(176, 108, 255, 0.85);
        }

        .elixir-bar {
            background: rgba(8, 8, 20, 0.95);
            border: 1px solid rgba(173, 120, 255, 0.55);
        }

        .elixir-fill {
            background: linear-gradient(90deg, #8f56ff, #d47bff);
            box-shadow: 0 0 22px rgba(170, 95, 255, 0.55);
        }

        .deck-list .card {
            background: linear-gradient(180deg, rgba(43, 22, 76, 0.95), rgba(20, 12, 40, 0.92));
            border: 1px solid rgba(176, 122, 255, 0.7);
            box-shadow: 0 0 16px rgba(115, 63, 216, 0.34);
            border-radius: 12px;
        }

        .deck-list .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0 20px rgba(164, 105, 255, 0.5);
        }

        .game-area {
            background:
                radial-gradient(circle at 50% 35%, rgba(139, 95, 255, 0.06), transparent 45%),
                radial-gradient(circle at 50% 95%, rgba(74, 26, 170, 0.2), transparent 55%);
        }

        .grid-container {
            background: linear-gradient(180deg, rgba(34, 19, 65, 0.5), rgba(15, 10, 28, 0.75));
            border: 1px solid var(--void-border-soft);
            box-shadow: inset 0 0 24px rgba(140, 90, 235, 0.2), 0 0 34px rgba(45, 20, 90, 0.45);
        }

        .grid {
            background: linear-gradient(180deg, rgba(15, 10, 28, 0.82), rgba(7, 6, 18, 0.92));
            border: 2px solid rgba(163, 112, 255, 0.7);
            box-shadow: 0 0 30px rgba(95, 52, 193, 0.35), inset 0 0 42px rgba(36, 20, 69, 0.6);
        }

        .grid-opponent {
            border-color: rgba(120, 196, 255, 0.58);
            box-shadow: 0 0 28px rgba(72, 154, 230, 0.3), inset 0 0 35px rgba(16, 33, 65, 0.55);
        }

        .cell {
            background: rgba(255, 255, 255, 0.025);
            border: 1px dashed rgba(180, 126, 255, 0.35);
        }

        .cell:hover {
            background: rgba(170, 115, 255, 0.08);
            border-color: rgba(190, 140, 255, 0.64);
            box-shadow: 0 0 0 1px rgba(195, 145, 255, 0.25) inset, 0 0 22px rgba(140, 92, 228, 0.28);
        }

        .cell.drag-over {
            background: rgba(176, 115, 255, 0.2);
            border-color: rgba(226, 183, 255, 0.95);
            box-shadow: 0 0 0 2px rgba(215, 171, 255, 0.45) inset, 0 0 35px rgba(151, 98, 255, 0.34);
        }

        #effect-toast {
            background: rgba(9, 8, 22, 0.76);
            border: 1px solid rgba(178, 125, 255, 0.55);
            box-shadow: 0 0 28px rgba(130, 78, 232, 0.4);
            color: var(--void-text);
        }

        .enemy-sprite {
            border: 2px solid rgba(108, 200, 255, 0.7);
            box-shadow: 0 0 18px rgba(80, 158, 255, 0.45);
            background-color: rgba(4, 7, 18, 0.82);
        }

        .hp-bar {
            background: rgba(50, 8, 31, 0.9);
            border: 1px solid rgba(255, 104, 174, 0.3);
        }

        .hp-fill {
            background: linear-gradient(90deg, #7aebff, #a66bff);
        }

        .bottom-bar {
            background: linear-gradient(180deg, rgba(21, 12, 43, 0.94), rgba(10, 8, 23, 0.95));
            border: 1px solid var(--void-border);
            box-shadow: 0 12px 34px rgba(0, 0, 0, 0.8), 0 0 38px rgba(94, 52, 190, 0.36);
            border-radius: 999px;
        }

        .wave-num {
            color: #d9b5ff;
            text-shadow: 0 0 12px rgba(206, 150, 255, 0.75);
        }

        .legend-btn {
            border: 1px solid rgba(196, 150, 255, 0.85);
            background: rgba(16, 10, 33, 0.75);
            box-shadow: 0 0 16px rgba(120, 70, 222, 0.45);
            border-radius: 14px;
        }

        .legend-cd {
            color: #e8d7ff;
            text-shadow: 0 0 10px rgba(170, 120, 255, 0.55);
        }

        .legend-info-panel {
            background: linear-gradient(180deg, rgba(20, 11, 38, 0.97), rgba(10, 7, 24, 0.98));
            border: 1px solid rgba(177, 127, 255, 0.6);
            box-shadow: 0 14px 32px rgba(0, 0, 0, 0.65), 0 0 26px rgba(122, 72, 220, 0.33);
        }

        .legend-info-name { color: #f4ecff; }
        .legend-info-text { color: #d8c4f3; }
        .legend-tag.passive { color: #8de5ff; border-color: rgba(110, 210, 255, 0.55); background: rgba(110, 210, 255, 0.12); }
        .legend-tag.active { color: #edc2ff; border-color: rgba(205, 134, 255, 0.58); background: rgba(205, 134, 255, 0.12); }

        .btn {
            border-radius: 999px;
            letter-spacing: 0.8px;
            transition: transform 0.14s ease, box-shadow 0.16s ease, filter 0.16s ease;
        }

        .btn:hover {
            transform: translateY(-1px);
            filter: brightness(1.05);
        }

        .btn-gen {
            background: linear-gradient(180deg, #dcb8ff, #9a58ff);
            color: #150b2a;
            box-shadow: 0 0 20px rgba(154, 88, 255, 0.5);
        }

        .btn-gen:disabled {
            background: linear-gradient(180deg, #4c3a66, #352746);
            color: rgba(255, 255, 255, 0.7);
            box-shadow: none;
        }

        .btn-quit {
            background: rgba(255, 95, 158, 0.12);
            border: 1px solid rgba(255, 95, 158, 0.65);
            color: #ff9ac4;
            box-shadow: 0 0 14px rgba(255, 95, 158, 0.28);
        }

        .game-over-overlay {
            background:
                radial-gradient(circle at 50% 18%, rgba(140, 90, 255, 0.2), transparent 35%),
                rgba(3, 3, 10, 0.94);
        }

        .game-over-text {
            text-shadow: 0 0 26px rgba(166, 101, 255, 0.7);
        }

        .reward-text {
            background: rgba(16, 10, 34, 0.76);
            border-color: rgba(182, 131, 255, 0.8);
            box-shadow: 0 0 26px rgba(122, 66, 225, 0.34);
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <div id="effect-toast"></div>
    <div id="legend-vfx-overlay"></div>
    <div id="legend-vfx-layer"></div>
    <audio id="sfx-lowhp" src="assets/lowhp.mp3" preload="auto"></audio>

    <div id="loading-overlay" style="position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:30000; display:flex; align-items:center; justify-content:center; backdrop-filter: blur(8px);">
        <div style="width:min(520px, 90vw); background:rgba(18,10,36,0.88); border:1px solid rgba(175,124,255,0.45); border-radius:18px; padding:24px; box-shadow:0 0 40px rgba(120,70,220,0.24);">
            <div style="font-weight:800; letter-spacing:2px; text-transform:uppercase; color:#fff; margin-bottom:10px;">Chargement…</div>
            <div id="loading-sub" style="color:#bbb; font-size:0.95em; margin-bottom:14px;">Préparation des ressources</div>
            <div style="height:10px; background:rgba(255,255,255,0.12); border-radius:999px; overflow:hidden; border:1px solid rgba(206,164,255,0.22);">
                <div id="loading-bar" style="height:100%; width:0%; background:linear-gradient(90deg,#8f56ff,#6bcfff); box-shadow:0 0 18px rgba(143,86,255,0.45); transition: width 0.15s;"></div>
            </div>
            <div id="loading-txt" style="margin-top:12px; color:#ddd; font-size:0.9em;">0%</div>
        </div>
    </div>
    
    <div id="game-over-screen" class="game-over-overlay">
        <div id="game-over-title" class="game-over-text">FIN DE PARTIE</div>
        <div id="game-over-subtitle" style="font-size: 1.5em; color: #fff; margin-bottom: 30px;">...</div>
        <div id="game-over-reward" class="reward-text"></div>
        <div id="game-over-wheel" class="reward-text wheel-panel" style="display:none; font-size:1.4em; margin-top: 12px;">
            <div class="wheel-wrap">
                <div id="wheel-disc" class="wheel-disc"></div>
                <div class="wheel-pointer"></div>
                <div id="wheel-percent" class="wheel-percent">1%</div>
            </div>
            <div id="wheel-status" class="wheel-status">ROUE ENGRAMME : en attente...</div>
        </div>
        <a href="game_lobby.php" class="btn btn-gen" style="font-size: 1.5em; padding: 15px 40px;">RETOURNER AU LOBBY</a>
    </div>

    <div class="left-panel">
        <div class="player-info">
            <img src="<?= htmlspecialchars($avatar_path) ?>">
            <div>
                <div style="font-weight:bold; color:#e7d2ff; text-shadow:0 0 8px rgba(176,108,255,0.55);"><?= htmlspecialchars($user['Pseudo']) ?></div>
                <div style="color:#ffa2c9;">HP: <span id="player-hp-display"><?= $my_initial_hp ?></span></div>
            </div>
        </div>
        
        <div class="elixir-box">
            ⚡ <span id="elixir-display"><?= $elixir ?></span>
            <div class="elixir-bar"><div id="elixir-fill" class="elixir-fill" style="width: <?= ($max_elixir > 0 ? (($elixir/$max_elixir)*100) : 0) ?>%"></div></div>
        </div>

        <div class="deck-list">
            <?php
                $disabledDeck = $_SESSION['disabled_deck_units'][$game_id][$user_id] ?? [];
                $disabledDeck = array_map('intval', is_array($disabledDeck) ? $disabledDeck : []);
            ?>
            <?php foreach($my_deck as $c):
                $unitId = (int)$c['ID_Unit'];
                $isDisabled = in_array($unitId, $disabledDeck, true);
                $lvl = max(1, (int)($c['Level'] ?? 1));
                $unitNameDeck = (string)($c['Name'] ?? ('Tour #' . $unitId));
                $unitTypeDeck = trim((string)($c['Type'] ?? ''));
                $specialDeck = trim((string)($c['SpecialEffect'] ?? ''));
                $specialDeck = $specialDeck !== '' ? $specialDeck : 'Aucune description.';
                $atkBaseDeck = (float)($c['Attack'] ?? 1);
                $atkGrowthDeck = (float)($c['Attack_Growth'] ?? 0);
                $asBaseDeck = (float)($c['Attack_Speed'] ?? 1);
                $asGrowthDeck = (float)($c['ATS_Growth'] ?? 0);
                $atkAtLevel = ($atkBaseDeck + ($atkGrowthDeck * max(0, $lvl - 1))) * pow(1.5, max(0, $lvl - 1));
                $asAtLevel = max(0.1, $asBaseDeck + ($asGrowthDeck * max(0, $lvl - 1)));
                $dpsAtLevel = $atkAtLevel * $asAtLevel;
                $atkText = number_format($atkAtLevel, 1, '.', '');
                $asText = number_format($asAtLevel, 2, '.', '');
                $dpsText = number_format($dpsAtLevel, 1, '.', '');
            ?>
                <div class="card <?= $isDisabled ? 'disabled-card' : '' ?>" data-unit-id="<?= (int)$c['ID_Unit'] ?>">
                    <img src="<?= htmlspecialchars($unitTowerImgSrc[$unitId] ?? ('unit_image.php?id=' . urlencode((string)$unitId))) ?>">
                    <?php if($isDisabled): ?><div class="card-overlay">✖</div><?php endif; ?>
                    <div class="tower-info-panel">
                        <div class="tower-info-head">
                            <div class="tower-info-name"><?= htmlspecialchars($unitNameDeck) ?></div>
                            <div class="tower-info-level">Nv. <?= (int)$lvl ?></div>
                        </div>
                        <div class="tower-info-row">
                            <div class="tower-tag stats">STATS</div>
                            <div class="tower-info-text">
                                <span class="tower-stat atk">ATK <?= htmlspecialchars($atkText) ?></span>
                                &nbsp;|&nbsp;
                                <span class="tower-stat as">AS <?= htmlspecialchars($asText) ?></span>
                                &nbsp;|&nbsp;
                                <span class="tower-stat dps">DPS <?= htmlspecialchars($dpsText) ?></span>
                                <?php if ($unitTypeDeck !== ''): ?>
                                    <br>Type: <?= htmlspecialchars($unitTypeDeck) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="tower-info-row">
                            <div class="tower-tag desc">DESC</div>
                            <div class="tower-info-text"><?= htmlspecialchars($specialDeck) ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="game-area">
        <canvas id="combat-canvas"></canvas>
        
        <div class="grid grid-opponent" id="grid-opponent" style="opacity:0.7; transform: rotate(180deg);">
            <?php
                for ($idx = 0; $idx < 32; $idx++):
                    [$r, $c] = grid_index_to_rc($idx);
                    $cellData = $opp_grid[$r][$c] ?? null;
                    $level = 1;
                    $unitId = 0;
                    if (is_array($cellData)) {
                        if (isset($cellData['level'])) $level = (int)$cellData['level'];
                        if (isset($cellData['id'])) $unitId = (int)$cellData['id'];
                    }
                    $img = $unitId ? ($unitTowerImgSrc[$unitId] ?? ('unit_image.php?id=' . urlencode((string)$unitId))) : '';
            ?>
                <div class="cell <?= $level >= 2 ? 'merged-tower-style' : '' ?>" data-index="<?= (int)$idx ?>">
                    <?php if($img): ?>
                        <img src="<?= htmlspecialchars($img) ?>" draggable="false" loading="lazy" decoding="async" data-unit-id="<?= (int)$unitId ?>">
                        <div class="level-tag">Nv. <?= (int)$level ?></div>
                    <?php endif; ?>
                </div>
            <?php endfor; ?>
        </div>

        <div class="grid-container">
            <div class="grid player-grid">
                <?php
                    for ($idx = 0; $idx < 32; $idx++):
                        [$r, $c] = grid_index_to_rc($idx);
                        $cellData = $grid[$r][$c] ?? null;
                        $level = 1;
                        $unitId = 0;
                        if (is_array($cellData)) {
                            if (isset($cellData['level'])) $level = (int)$cellData['level'];
                            if (isset($cellData['id'])) $unitId = (int)$cellData['id'];
                        }
                        $img = $unitId ? ($unitTowerImgSrc[$unitId] ?? ('unit_image.php?id=' . urlencode((string)$unitId))) : '';
                        $unitName = $unitId && isset($unitNameById[$unitId]) ? (string)$unitNameById[$unitId] : '';
                        $isQuarantine = (stripos($unitName, 'Zone de Quarantaine') !== false);
                ?>
                    <div class="cell <?= $level >= 2 ? 'merged-tower-style' : '' ?> <?= $isQuarantine ? 'quarantine' : '' ?>" data-index="<?= (int)$idx ?>" ondrop="drop(event)" ondragover="allowDrop(event)">
                        <?php if($img): ?>
                            <img src="<?= htmlspecialchars($img) ?>" draggable="true" ondragstart="drag(event)" data-from="<?= (int)$idx ?>" data-unit-id="<?= (int)$unitId ?>"
                                 onerror="this.onerror=null; this.src='https://cdn-icons-png.flaticon.com/512/2919/2919521.png';">
                            <div class="level-tag">Nv. <?= (int)$level ?></div>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
            <div id="trap-layer"></div>
            <div id="enemy-layer"></div>
        </div>
    </div>

    <div class="bottom-bar">
        <div class="wave-info">VAGUE <br><span class="wave-num" id="wave-num"><?= $current_wave ?></span><div id="wave-timer" style="font-size:0.8em; color:#ccc">--s</div></div>
        <?php if ($my_legend_id > 0): ?>
            <div class="legend-cta">
                <button type="button" id="legend-btn" class="legend-btn" onclick="activateLegend()" <?= $my_legend_has_active ? '' : 'disabled' ?> title="<?= htmlspecialchars($my_legend_name ?: 'Légende') ?>">
                    <img src="<?= htmlspecialchars($my_legend_img) ?>" alt="Legend">
                </button>
                <div id="legend-cd" class="legend-cd"><?= $my_legend_has_active ? 'Chargement...' : 'Passif seulement' ?></div>
                <div class="legend-info-panel" id="legend-info-panel">
                    <div class="legend-info-head">
                        <div class="legend-info-name" id="legend-info-name"><?= htmlspecialchars($my_legend_name ?: 'Légende') ?></div>
                        <div class="legend-info-state" id="legend-info-state">...</div>
                    </div>
                    <div class="legend-info-row">
                        <div class="legend-tag passive">PASSIF</div>
                        <div class="legend-info-text" id="legend-passive-text"></div>
                    </div>
                    <div class="legend-info-row">
                        <div class="legend-tag active">ACTIF</div>
                        <div class="legend-info-text" id="legend-active-text"></div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <button type="button" class="btn btn-gen" id="btn-gen" onclick="generateTower()">GÉNÉRER (<?= $tower_generation_cost ?>)</button>
        <?php if ($is_test_mode): ?>
            <button type="button" class="btn btn-gen" id="btn-test-spawn" onclick="spawnTestEnemy()">TESTER (SPAWN)</button>
        <?php endif; ?>
        <a href="game_lobby.php" class="btn btn-quit" onclick="return quitGame(event)">ABANDONNER</a>
    </div>

    <?php if (!empty($show_game_chat)): ?>
    <button type="button" id="game-chat-toggle" title="Chat avec l'adversaire" aria-expanded="false" aria-controls="game-chat-panel">💬</button>
    <div id="game-chat-panel" role="dialog" aria-label="Chat de la partie" aria-hidden="true">
        <header><span>Canal duel</span><button type="button" id="game-chat-close" aria-label="Fermer le chat">×</button></header>
        <div id="game-chat-log"></div>
        <form id="game-chat-form" autocomplete="off">
            <input type="text" id="game-chat-input" maxlength="280" placeholder="Message à l'adversaire…" />
            <button type="submit" id="game-chat-send">Envoyer</button>
        </form>
    </div>
    <?php endif; ?>

    <script src="image_cache_warmup.js"></script>
    <script src="audio_manager.js"></script>
    <script>
        const gameId = <?= $game_id ?>;
        const isTestMode = <?= $is_test_mode ? 'true' : 'false' ?>;
        const IS_SOLO = <?= empty($opp_id) ? 'true' : 'false' ?>;
        const MY_USER_ID = <?= (int)$user_id ?>;
        const HAS_GAME_CHAT = <?= !empty($show_game_chat) ? 'true' : 'false' ?>;
        const UNIT_STATS = <?= json_encode($unitStatsById, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const ENEMY_TYPES = <?= json_encode($enemyTypes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const OPP_LEGEND_NAME = <?= json_encode($opp_legend_name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const MY_LEGEND = <?= json_encode([
            'id' => (int)$my_legend_id,
            'name' => $my_legend_name,
            'hasActive' => (bool)$my_legend_has_active,
            'cooldown' => (int)($my_legend['cooldown'] ?? 0),
            'passiveRaw' => (string)($my_legend['passive'] ?? ''),
            'activeRaw' => (string)($my_legend['actif'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

        let gameChatPollTimer = null;
        let gameChatSince = 0;
        let gameChatInitDone = false;
        let gameChatSetupDone = false;
        let gameChatWarned = false;

        const LEGEND_VISUALS = {
            azir: {
                passive: "A chaque nouvelle vague, invoque automatiquement une unité aléatoire de votre deck sur une case vide.",
                active: "Pas d'actif: Azir joue uniquement sur l'invocation continue."
            },
            kindred: {
                passive: "La première fois que vous devriez mourir sur la vague protégée, les dégâts sont annulés.",
                active: "Rend votre Nexus immunisé jusqu'a la fin de la vague en cours."
            },
            mordekaiser: {
                passive: "Passif cumulatif: toutes les 5 vagues, ajoute definitivement +3 ennemis supplementaires aux vagues adverses.",
                active: "Aucun actif: Mordekaiser joue uniquement sur son passif."
            },
            karthus: {
                passive: "Si vos HP tombent a 0, vous ressuscitez une fois a 1 HP.",
                active: "Detruit aleatoirement une tour ennemie."
            },
            ornn: {
                passive: "Scaling forge: ideal pour les compo qui montent vite en niveau.",
                active: "Ameliore de +1 niveau une de vos tours aleatoirement."
            },
            briar: {
                passive: "Plus vos HP sont bas, plus vos tours infligent de degats.",
                active: "Pas d'actif: Briar mise tout sur son passif de rage."
            }
        };

        let isGameOver = false;
        let gameStarted = false;
        let localMyHp = <?= (int)$my_initial_hp ?>;
        let localOppHpUnknown = true; // on ne simule pas l'adversaire; on ne fait que détecter sa mort via serveur (rare)
        let winnerKnown = false;
        let victoryWheelResolved = false;
        let legendState = { ready: false, cooldownLeft: 0, myWave: 1, kindredImmuneWave: 0, karthusReviveUsed: false };
        const legendFxState = { briarRageOn: false };

        function pulseLegendOverlay(themeClass, ms = 620) {
            const overlay = document.getElementById('legend-vfx-overlay');
            if (!overlay) return;
            overlay.className = '';
            void overlay.offsetWidth;
            overlay.classList.add(themeClass, 'show');
            setTimeout(() => {
                overlay.classList.remove(themeClass, 'show');
            }, ms);
        }

        function pulseGridClass(cls, ms = 900) {
            const gridEl = document.querySelector('.player-grid');
            if (!gridEl) return;
            gridEl.classList.add(cls);
            setTimeout(() => gridEl.classList.remove(cls), ms);
        }

        function pulseBottomBarClass(cls, ms = 850) {
            const bar = document.querySelector('.bottom-bar');
            if (!bar) return;
            bar.classList.add(cls);
            setTimeout(() => bar.classList.remove(cls), ms);
        }

        function getVfxLayer() {
            return document.getElementById('legend-vfx-layer');
        }

        function getRectCenter(el) {
            if (!el) return { x: window.innerWidth / 2, y: window.innerHeight / 2 };
            const r = el.getBoundingClientRect();
            return { x: r.left + (r.width / 2), y: r.top + (r.height / 2) };
        }

        function spawnParticle(x, y, color, size, dx, dy, duration, blurPx = 0) {
            const layer = getVfxLayer();
            if (!layer) return;
            const p = document.createElement('div');
            p.className = 'legend-particle';
            p.style.left = `${x - (size / 2)}px`;
            p.style.top = `${y - (size / 2)}px`;
            p.style.width = `${size}px`;
            p.style.height = `${size}px`;
            p.style.background = color;
            p.style.boxShadow = `0 0 ${Math.max(8, size * 2)}px ${color}`;
            if (blurPx > 0) p.style.filter = `blur(${blurPx}px)`;
            layer.appendChild(p);
            p.animate([
                { transform: 'translate(0px, 0px) scale(0.9)', opacity: 0.95 },
                { transform: `translate(${dx}px, ${dy}px) scale(0.2)`, opacity: 0.0 }
            ], { duration, easing: 'cubic-bezier(.08,.67,.2,1)', fill: 'forwards' }).onfinish = () => p.remove();
        }

        function spawnRing(x, y, size, color, duration = 700) {
            const layer = getVfxLayer();
            if (!layer) return;
            const ring = document.createElement('div');
            ring.className = 'legend-ring';
            ring.style.left = `${x - (size / 2)}px`;
            ring.style.top = `${y - (size / 2)}px`;
            ring.style.width = `${size}px`;
            ring.style.height = `${size}px`;
            ring.style.borderColor = color;
            ring.style.boxShadow = `0 0 20px ${color}`;
            layer.appendChild(ring);
            ring.animate([
                { transform: 'scale(0.4)', opacity: 0.85 },
                { transform: 'scale(1.45)', opacity: 0.0 }
            ], { duration, easing: 'ease-out', fill: 'forwards' }).onfinish = () => ring.remove();
        }

        function spawnStreak(x, y, color, dy = 180, duration = 700) {
            const layer = getVfxLayer();
            if (!layer) return;
            const s = document.createElement('div');
            s.className = 'legend-streak';
            s.style.left = `${x}px`;
            s.style.top = `${y}px`;
            s.style.background = `linear-gradient(180deg, ${color}, transparent)`;
            s.style.boxShadow = `0 0 12px ${color}`;
            layer.appendChild(s);
            s.animate([
                { transform: 'translateY(-30px)', opacity: 0 },
                { transform: `translateY(${dy}px)`, opacity: 1, offset: 0.25 },
                { transform: `translateY(${dy + 40}px)`, opacity: 0 }
            ], { duration, easing: 'ease-out', fill: 'forwards' }).onfinish = () => s.remove();
        }

        function getPlayerGridCenter() {
            return getRectCenter(document.querySelector('.player-grid'));
        }

        function getOpponentGridCenter() {
            return getRectCenter(document.getElementById('grid-opponent'));
        }

        function playAzirSummonVfx() {
            const c = getPlayerGridCenter();
            spawnRing(c.x, c.y, 210, 'rgba(255,199,90,0.88)', 860);
            for (let i = 0; i < 28; i++) {
                const a = Math.random() * Math.PI * 2;
                const r = 26 + (Math.random() * 120);
                const dx = Math.cos(a) * r;
                const dy = Math.sin(a) * r - (Math.random() * 45);
                spawnParticle(c.x, c.y, 'rgba(255,200,100,0.95)', 4 + (Math.random() * 4), dx, dy, 640 + (Math.random() * 260));
            }
        }

        function playKindredShieldVfx() {
            const btn = document.getElementById('legend-btn');
            const c = getRectCenter(btn);
            spawnRing(c.x, c.y, 120, 'rgba(200,235,255,0.9)', 760);
            spawnRing(c.x, c.y, 168, 'rgba(170,210,255,0.75)', 860);
            for (let i = 0; i < 16; i++) {
                const a = (i / 16) * Math.PI * 2;
                spawnParticle(c.x, c.y, 'rgba(200,240,255,0.9)', 5, Math.cos(a) * 58, Math.sin(a) * 58, 620);
            }
        }

        function playMordeInvasionVfx() {
            const area = document.querySelector('.game-area');
            const rect = area ? area.getBoundingClientRect() : { left: 0, top: 0, width: window.innerWidth, height: window.innerHeight };
            for (let i = 0; i < 18; i++) {
                const x = rect.left + (Math.random() * rect.width);
                const y = rect.top - 30 - (Math.random() * 100);
                setTimeout(() => spawnStreak(x, y, 'rgba(172,93,255,0.95)', rect.height * 0.72, 640 + Math.random() * 260), i * 24);
            }
        }

        function playKarthusRuinVfx() {
            const c = getOpponentGridCenter();
            spawnRing(c.x, c.y, 230, 'rgba(176,96,255,0.85)', 800);
            for (let i = 0; i < 26; i++) {
                const a = Math.random() * Math.PI * 2;
                const speed = 85 + (Math.random() * 130);
                spawnParticle(c.x, c.y, 'rgba(140,68,220,0.95)', 5 + Math.random() * 4, Math.cos(a) * speed, Math.sin(a) * speed, 700 + (Math.random() * 300));
            }
        }

        function playOrnnForgeVfx() {
            const cells = Array.from(document.querySelectorAll('.player-grid .cell img')).slice(0, 8);
            if (!cells.length) {
                const c = getPlayerGridCenter();
                spawnRing(c.x, c.y, 180, 'rgba(255,150,80,0.9)', 720);
                return;
            }
            for (let i = 0; i < Math.min(5, cells.length); i++) {
                const pick = cells[Math.floor(Math.random() * cells.length)];
                const c = getRectCenter(pick);
                spawnRing(c.x, c.y, 86, 'rgba(255,146,70,0.9)', 640);
                for (let s = 0; s < 10; s++) {
                    const a = Math.random() * Math.PI * 2;
                    spawnParticle(c.x, c.y, 'rgba(255,176,96,0.95)', 3 + Math.random() * 3, Math.cos(a) * (22 + Math.random() * 30), Math.sin(a) * (22 + Math.random() * 30), 500 + Math.random() * 240);
                }
            }
        }

        function playBriarRageVfx() {
            const bar = document.querySelector('.bottom-bar');
            const c = getRectCenter(bar);
            spawnRing(c.x, c.y, 250, 'rgba(255,90,130,0.8)', 740);
            for (let i = 0; i < 24; i++) {
                const a = Math.random() * Math.PI * 2;
                const d = 38 + (Math.random() * 105);
                spawnParticle(c.x, c.y, 'rgba(255,68,112,0.9)', 4 + Math.random() * 3, Math.cos(a) * d, Math.sin(a) * d, 520 + Math.random() * 200, 0.2);
            }
        }

        function updateLegendPassiveVfx() {
            const legendName = String(MY_LEGEND.name || '').toLowerCase();
            const bar = document.querySelector('.bottom-bar');
            if (!bar) return;
            if (legendName === 'briar') {
                const rageOn = localMyHp <= 2;
                if (rageOn !== legendFxState.briarRageOn) {
                    legendFxState.briarRageOn = rageOn;
                    bar.classList.toggle('legend-briar-rage', rageOn);
                    if (rageOn) {
                        pulseLegendOverlay('legend-theme-briar', 780);
                        playBriarRageVfx();
                        showToast('Briar: mode rage', '#ff4d7a');
                    }
                }
            } else if (legendFxState.briarRageOn) {
                legendFxState.briarRageOn = false;
                bar.classList.remove('legend-briar-rage');
            }
        }

        function playLegendEffectVfx(effectName) {
            const effect = String(effectName || '').toLowerCase();
            if (!effect) return;
            if (effect === 'immunity_wave') {
                pulseLegendOverlay('legend-theme-kindred', 760);
                pulseBottomBarClass('legend-kindred-shield', 900);
                playKindredShieldVfx();
            } else if (effect === 'send_5_diff1_next_wave') {
                pulseLegendOverlay('legend-theme-morde', 760);
                playMordeInvasionVfx();
            } else if (effect === 'destroy_enemy_tower') {
                pulseLegendOverlay('legend-theme-karthus', 760);
                playKarthusRuinVfx();
            } else if (effect === 'upgrade_ally_tower') {
                pulseLegendOverlay('legend-theme-ornn', 760);
                pulseGridClass('legend-ornn-wave', 980);
                playOrnnForgeVfx();
            }
        }
        
        document.addEventListener("DOMContentLoaded", () => {
            let mergedCellIdx = sessionStorage.getItem('merged_cell_index');
            if (mergedCellIdx !== null) {
                let targetCell = document.querySelector(`.player-grid .cell[data-index="${mergedCellIdx}"]`);
                if (targetCell) { targetCell.classList.add('merge-flash'); }
                sessionStorage.removeItem('merged_cell_index');
            }
        });

        let currentElixir = <?= $elixir ?>;
        let maxElixir = <?= $max_elixir ?>;
        let towerCost = <?= $tower_generation_cost ?>;
        const TOWER_COST_SOFT_CAP = 30;
        const TOWER_COST_DECAY_PER_SEC = 1;
        let towerCostDecayAccumulator = 0;
        
        function updateElixirUI() {
            document.getElementById('elixir-display').innerText = Math.floor(currentElixir);
            document.getElementById('elixir-fill').style.width = (currentElixir / maxElixir * 100) + '%';
            const btn = document.getElementById('btn-gen');
            btn.innerText = `GÉNÉRER (${towerCost})`;
            btn.disabled = currentElixir < towerCost;
        }
        updateElixirUI();
        updateLegendPassiveVfx();

        function renderLegendButton() {
            const btn = document.getElementById('legend-btn');
            const cd = document.getElementById('legend-cd');
            if (!btn || !cd || !MY_LEGEND || !MY_LEGEND.id) return;
            if (!MY_LEGEND.hasActive) {
                btn.disabled = true;
                cd.innerText = 'Passif seulement';
                renderLegendInfo();
                return;
            }
            btn.disabled = !legendState.ready;
            cd.innerText = legendState.ready ? 'PRÊT' : `CD: ${legendState.cooldownLeft}`;
            renderLegendInfo();
        }

        function getLegendVisualsByName(name) {
            const key = String(name || '').toLowerCase().trim();
            const mapped = LEGEND_VISUALS[key];
            if (mapped) return mapped;

            const passiveFallback = String(MY_LEGEND.passiveRaw || '').trim();
            const activeFallback = String(MY_LEGEND.activeRaw || '').trim();
            return {
                passive: passiveFallback !== '' ? passiveFallback : 'Passif disponible en partie.',
                active: MY_LEGEND.hasActive
                    ? ((activeFallback !== '' && activeFallback !== '1') ? activeFallback : 'Competence active disponible.')
                    : "Pas d'actif pour cette legende."
            };
        }

        function renderLegendInfo() {
            if (!MY_LEGEND || !MY_LEGEND.id) return;
            const nameEl = document.getElementById('legend-info-name');
            const stateEl = document.getElementById('legend-info-state');
            const passiveEl = document.getElementById('legend-passive-text');
            const activeEl = document.getElementById('legend-active-text');
            if (!nameEl || !stateEl || !passiveEl || !activeEl) return;

            const visual = getLegendVisualsByName(MY_LEGEND.name);
            nameEl.innerText = String(MY_LEGEND.name || 'Legende');
            passiveEl.innerText = visual.passive;
            activeEl.innerText = MY_LEGEND.hasActive ? visual.active : "Aucun actif (passif seulement).";

            if (!MY_LEGEND.hasActive) {
                stateEl.innerText = 'PASSIF';
                stateEl.classList.remove('ready');
                return;
            }
            if (legendState.ready) {
                stateEl.innerText = 'PRET';
                stateEl.classList.add('ready');
            } else {
                stateEl.innerText = `CD ${legendState.cooldownLeft}`;
                stateEl.classList.remove('ready');
            }
        }

        async function pollLegendState() {
            if (!MY_LEGEND || !MY_LEGEND.id) return;
            try {
                const prevWave = legendState.myWave || 1;
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'get_legend_state', game_id: gameId })
                });
                const data = await res.json();
                if (!data || !data.success || !data.has_legend) return;
                legendState.ready = Number(data.ready) === 1;
                legendState.cooldownLeft = Number(data.cooldown_left || 0);
                legendState.myWave = Number(data.my_wave || legendState.myWave || 1);
                renderLegendButton();
                const legendName = String(MY_LEGEND.name || '').toLowerCase();
                if (legendState.myWave > prevWave && legendName === 'azir') {
                    pulseLegendOverlay('legend-theme-azir', 720);
                    pulseGridClass('legend-azir-wave', 920);
                    playAzirSummonVfx();
                    fetchPlayerGrid();
                }
                if (legendState.myWave > prevWave && legendName === 'ornn') {
                    pulseLegendOverlay('legend-theme-ornn', 700);
                    playOrnnForgeVfx();
                }
                updateLegendPassiveVfx();
            } catch (e) {}
        }

        async function activateLegend() {
            if (!MY_LEGEND || !MY_LEGEND.id || !MY_LEGEND.hasActive || !legendState.ready) return;
            try {
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'activate_legend', game_id: gameId })
                });
                const data = await res.json();
                if (!data || !data.success) {
                    showToast((data && data.message) ? data.message : 'Activation impossible', '#ff4d4d');
                    return;
                }
                legendState.ready = false;
                legendState.cooldownLeft = Number(data.cooldown_left || MY_LEGEND.cooldown || 0);
                if (data.effect === 'immunity_wave') {
                    legendState.kindredImmuneWave = Number(legendState.myWave || 1);
                }
                renderLegendButton();
                showToast(`Légende: ${data.legend_name || MY_LEGEND.name}`, '#ffcc00');
                playLegendEffectVfx(data.effect || '');
                if (data.effect === 'upgrade_ally_tower' || data.effect === 'destroy_enemy_tower') {
                    fetchPlayerGrid();
                    fetchOpponentGrid();
                }
                setTimeout(() => pollLegendState(), 500);
            } catch (e) {}
        }

        function allowDrop(ev) { ev.preventDefault(); ev.currentTarget.classList.add('drag-over'); }
        function drag(ev) { ev.dataTransfer.setData("from_index", ev.target.dataset.from); }

        async function drop(ev) {
            ev.preventDefault();
            ev.currentTarget.classList.remove('drag-over');
            let fromIdx = ev.dataTransfer.getData("from_index");
            let toIdx = ev.currentTarget.dataset.index;
            if (fromIdx === toIdx || !fromIdx) return; 

            try {
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({action: 'move_or_merge', game_id: gameId, from: fromIdx, to: toIdx})
                });
                const data = await res.json();
                
                if (data.success) {
                    if (data.action_type === 'merged') sessionStorage.setItem('merged_cell_index', toIdx);
                    fetchPlayerGrid();
                }
            } catch (e) {}
        }

        bindGridInteractions();

        function renderGameOver(isWinner, rewardGold, endType = 'normal') {
            if (winnerKnown) return;
            winnerKnown = true;
            isGameOver = true;
            if (gameChatPollTimer) {
                clearInterval(gameChatPollTimer);
                gameChatPollTimer = null;
            }
            const screen = document.getElementById('game-over-screen');
            const title = document.getElementById('game-over-title');
            const subtitle = document.getElementById('game-over-subtitle');
            const rewardBox = document.getElementById('game-over-reward');
            const wheelBox = document.getElementById('game-over-wheel');

            if (isWinner) {
                title.innerText = "VICTOIRE";
                title.style.color = "#ffd700";
                title.style.textShadow = "0 0 30px #ffd700";
                subtitle.innerText = "SYSTÈME ADVERSE HORS SERVICE";
                rewardBox.innerHTML = `RÉCOMPENSE : 💰 +${rewardGold} G`;
                rewardBox.style.color = "#ffd700";
                rewardBox.style.borderColor = "#ffd700";
                if (wheelBox) {
                    wheelBox.style.display = 'block';
                    wheelBox.style.color = '#d6c3ff';
                    wheelBox.style.borderColor = '#a873ff';
                    const ws = document.getElementById('wheel-status');
                    if (ws) ws.textContent = 'ROUE ENGRAMME : préparation...';
                }
            } else if (endType === 'abandon') {
                title.innerText = "ABANDON";
                title.style.color = "#ff9900";
                title.style.textShadow = "0 0 30px #ff9900";
                subtitle.innerText = "VOUS AVEZ ABANDONNÉ LA PARTIE";
                rewardBox.innerHTML = `CONSOLATION : 💰 +${rewardGold} G`;
                rewardBox.style.color = "#ffcc80";
                rewardBox.style.borderColor = "#ff9900";
                if (wheelBox) wheelBox.style.display = 'none';
            } else {
                title.innerText = "DÉFAITE";
                title.style.color = "#ff4d4d";
                title.style.textShadow = "0 0 30px #ff4d4d";
                subtitle.innerText = "VOS POINTS DE VIE SONT TOMBÉS À 0";
                rewardBox.innerHTML = `CONSOLATION : 💰 +${rewardGold} G`;
                rewardBox.style.color = "#aaa";
                rewardBox.style.borderColor = "#aaa";
                if (wheelBox) wheelBox.style.display = 'none';
            }

            if (screen) screen.style.display = 'flex';
            if (isWinner && endType === 'normal' && !victoryWheelResolved) {
                runVictoryWheel();
            }
        }

        async function runVictoryWheel() {
            if (victoryWheelResolved) return;
            const wheelBox = document.getElementById('game-over-wheel');
            if (!wheelBox) return;

            // Compat: si le DOM ne contient pas encore la roue visuelle (cache/ancienne version),
            // on injecte la structure minimale pour garantir l'animation + le résultat.
            let wheelDisc = document.getElementById('wheel-disc');
            let wheelStatus = document.getElementById('wheel-status');
            if (!wheelDisc || !wheelStatus) {
                wheelBox.innerHTML = `
                    <div class="wheel-wrap">
                        <div id="wheel-disc" class="wheel-disc"></div>
                        <div class="wheel-pointer"></div>
                        <div id="wheel-percent" class="wheel-percent">1%</div>
                    </div>
                    <div id="wheel-status" class="wheel-status">ROUE ENGRAMME : en attente...</div>
                `;
                wheelDisc = document.getElementById('wheel-disc');
                wheelStatus = document.getElementById('wheel-status');
            }
            let wheelPercent = document.getElementById('wheel-percent');
            if (!wheelPercent) {
                const wrap = wheelBox.querySelector('.wheel-wrap');
                if (wrap) {
                    const p = document.createElement('div');
                    p.id = 'wheel-percent';
                    p.className = 'wheel-percent';
                    p.textContent = '1%';
                    wrap.appendChild(p);
                    wheelPercent = p;
                }
            }

            const applyChanceVisual = (chancePct) => {
                const pct = Math.max(0.01, Math.min(100, Number(chancePct || 1)));
                const chanceDeg = pct * 3.6;
                if (wheelDisc) {
                    wheelDisc.style.background = `conic-gradient(from -90deg, rgba(0,255,127,0.76) 0deg ${chanceDeg}deg, rgba(255,255,255,0.10) ${chanceDeg}deg 360deg)`;
                }
                if (wheelPercent) {
                    wheelPercent.textContent = `${pct.toFixed(2)}%`;
                    wheelPercent.style.color = '#00ff7f';
                }
                return chanceDeg;
            };

            if (wheelStatus) wheelStatus.textContent = 'ROUE ENGRAMME : tirage...';
            try {
                const ctrl = new AbortController();
                const timeout = setTimeout(() => ctrl.abort(), 9000);
                const res = await fetch('victory_wheel.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ game_id: gameId }),
                    signal: ctrl.signal
                });
                clearTimeout(timeout);
                const data = await res.json();
                victoryWheelResolved = true;
                if (!wheelBox) return;
                if (!data || !data.success) {
                    if (wheelStatus) wheelStatus.textContent = 'ROUE ENGRAMME : indisponible.';
                    wheelBox.style.color = '#ffcc80';
                    wheelBox.style.borderColor = '#ff9900';
                    return;
                }

                const before = Number(data.chance_before || 1).toFixed(2);
                const after = Number(data.chance_after || 1).toFixed(2);
                const chanceDeg = applyChanceVisual(Number(before));
                if (wheelStatus) wheelStatus.textContent = `ROUE ENGRAMME : chance ${before}%`;

                // Arrêt visuel cohérent: dans la zone si gagné, hors zone sinon.
                const turns = 6 + Math.floor(Math.random() * 3); // 6 à 8 tours
                let targetAngle;
                if (data.won_engram) {
                    targetAngle = Math.max(1, Math.min(chanceDeg - 1, chanceDeg * 0.5));
                } else {
                    const outside = 360 - chanceDeg;
                    targetAngle = (chanceDeg + Math.max(10, outside * 0.55)) % 360;
                }
                // Important: utiliser le même sens angulaire que le rendu CSS de la roue,
                // sinon on peut afficher "perdu" alors que la flèche semble dans la zone.
                const finalRotation = (turns * 360) + targetAngle;
                if (wheelDisc) {
                    wheelDisc.style.transform = 'rotate(0deg)';
                    void wheelDisc.offsetWidth;
                    wheelDisc.style.transform = `rotate(${finalRotation}deg)`;
                }

                await new Promise(r => setTimeout(r, 3300));
                if (data.won_engram) {
                    if (wheelStatus) wheelStatus.textContent = `ROUE ENGRAMME : 🎁 GAGNÉ ! (${before}% -> ${after}%)`;
                    wheelBox.style.color = '#9bffcf';
                    wheelBox.style.borderColor = '#00ff7f';
                    if (wheelDisc) wheelDisc.style.boxShadow = '0 0 26px rgba(0,255,127,0.75), inset 0 0 24px rgba(255,255,255,0.12)';
                } else {
                    if (wheelStatus) wheelStatus.textContent = `ROUE ENGRAMME : rien cette fois (${before}% -> ${after}%)`;
                    wheelBox.style.color = '#d6c3ff';
                    wheelBox.style.borderColor = '#a873ff';
                    if (wheelDisc) wheelDisc.style.boxShadow = '0 0 24px rgba(170,120,255,0.45), inset 0 0 24px rgba(255,255,255,0.12)';
                }
            } catch (e) {
                victoryWheelResolved = true;
                if (wheelBox) {
                    if (wheelStatus) wheelStatus.textContent = 'ROUE ENGRAMME : erreur réseau.';
                    wheelBox.style.color = '#ffcc80';
                    wheelBox.style.borderColor = '#ff9900';
                }
            }
        }

        // Ping serveur rare: uniquement pour savoir si l'autre joueur est mort + obtenir la récompense finale
        async function pollServerStatusRare() {
            if (isGameOver) return;
            try {
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ action: 'check_status', game_id: gameId })
                });
                const data = await res.json();
                if (data && data.success) {
                    // Ce HP vient du serveur (utile uniquement si l'autre a déjà fini / ou si on a soumis notre mort)
                    const hp = (typeof data.my_hp === 'number') ? data.my_hp : null;
                    if (hp !== null) {
                        // Le client gère les dégâts en temps réel.
                        // On refuse les "retours en arrière" serveur qui remontent les HP (ex: reset visuel à 5).
                        localMyHp = Math.max(0, Math.min(localMyHp, hp));
                        const hpEl = document.getElementById('player-hp-display');
                        if (hpEl) hpEl.innerText = String(localMyHp);
                        updateLegendPassiveVfx();
                    }
                    if (data.status === 'finished') {
                        renderGameOver(!!data.is_winner, (typeof data.reward_gold === 'number') ? data.reward_gold : 0);
                    }
                }
            } catch (e) {}
        }

        function gameChatAppendLine(msg, scrollBottom) {
            const log = document.getElementById('game-chat-log');
            if (!log) return;
            const div = document.createElement('div');
            div.className = 'gc-line ' + (Number(msg.sender_id) === MY_USER_ID ? 'gc-me' : 'gc-them');
            const nameSpan = document.createElement('span');
            nameSpan.className = 'gc-name';
            nameSpan.textContent = (msg.pseudo || '?') + ' :';
            div.appendChild(nameSpan);
            div.appendChild(document.createTextNode(' ' + (msg.text || '')));
            log.appendChild(div);
            if (scrollBottom) log.scrollTop = log.scrollHeight;
        }

        function gameChatShowErr(txt) {
            const log = document.getElementById('game-chat-log');
            if (!log) return;
            const div = document.createElement('div');
            div.className = 'gc-err';
            div.textContent = txt;
            log.appendChild(div);
            log.scrollTop = log.scrollHeight;
        }

        async function pollGameChat() {
            if (!HAS_GAME_CHAT || isGameOver) return;
            try {
                const url = gameChatInitDone
                    ? ('game_chat_poll.php?game_id=' + encodeURIComponent(String(gameId)) + '&since=' + encodeURIComponent(String(gameChatSince)))
                    : ('game_chat_poll.php?game_id=' + encodeURIComponent(String(gameId)) + '&init=1');
                const res = await fetch(url, { cache: 'no-store' });
                const data = await res.json();
                if (!data || !data.success) {
                    if (data && data.message && !gameChatWarned) {
                        gameChatWarned = true;
                        gameChatShowErr(data.message);
                    }
                    return;
                }
                gameChatInitDone = true;
                const list = data.messages || [];
                for (let i = 0; i < list.length; i++) {
                    gameChatAppendLine(list[i], true);
                    const id = Number(list[i].id);
                    if (id > gameChatSince) gameChatSince = id;
                }
                if (typeof data.last_id === 'number' && data.last_id > gameChatSince) {
                    gameChatSince = data.last_id;
                }
            } catch (e) {}
        }

        async function sendGameChatMessage(raw) {
            if (!HAS_GAME_CHAT || isGameOver) return;
            const msg = String(raw || '').trim();
            if (!msg) return;
            try {
                const res = await fetch('game_chat_send.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ game_id: gameId, message: msg })
                });
                const data = await res.json();
                if (!data || !data.success) {
                    gameChatShowErr(data && data.message ? data.message : 'Envoi impossible.');
                    return;
                }
                await pollGameChat();
            } catch (e) {
                gameChatShowErr('Réseau indisponible.');
            }
        }

        function setupGameChatUi() {
            if (!HAS_GAME_CHAT || gameChatSetupDone) return;
            gameChatSetupDone = true;
            const toggle = document.getElementById('game-chat-toggle');
            const panel = document.getElementById('game-chat-panel');
            const closeBtn = document.getElementById('game-chat-close');
            const form = document.getElementById('game-chat-form');
            const input = document.getElementById('game-chat-input');
            if (!toggle || !panel || !form || !input) return;

            const syncOpen = (open) => {
                panel.classList.toggle('open', open);
                panel.setAttribute('aria-hidden', open ? 'false' : 'true');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) {
                    input.focus();
                    pollGameChat();
                }
            };

            toggle.addEventListener('click', () => syncOpen(!panel.classList.contains('open')));
            if (closeBtn) closeBtn.addEventListener('click', () => syncOpen(false));
            form.addEventListener('submit', (ev) => {
                ev.preventDefault();
                sendGameChatMessage(input.value);
                input.value = '';
            });

            pollGameChat();
            gameChatPollTimer = setInterval(pollGameChat, 3200);
        }

        function bindGridInteractions() {
            document.querySelectorAll('.cell').forEach(slot => {
                slot.addEventListener('dragleave', () => slot.classList.remove('drag-over'));
            });
        }

        async function fetchPlayerGrid() {
            try {
                const res = await fetch(`grid_fragment.php?game_id=${encodeURIComponent(gameId)}&side=player`, { cache: 'no-store' });
                const html = await res.text();
                const cur = document.querySelector('.player-grid');
                if (cur) {
                    cur.innerHTML = html;
                    bindGridInteractions();
                }
            } catch(e) {}
        }

        async function fetchOpponentGrid() {
            if (IS_SOLO) return;
            try {
                const res = await fetch(`grid_fragment.php?game_id=${encodeURIComponent(gameId)}&side=opponent`, { cache: 'no-store' });
                const html = await res.text();
                const target = document.getElementById('grid-opponent');
                if (target) target.innerHTML = html;
            } catch (e) {}
        }

        // =========================
        // SIMULATION LOCALE ENNEMIS
        // =========================
        const ENEMY_PATH = [
            {R:4, C:-1},
            {R:3, C:-1}, {R:2, C:-1}, {R:1, C:-1}, {R:0, C:-1}, {R:-1, C:-1},
            {R:-1, C:0}, {R:-1, C:1}, {R:-1, C:2}, {R:-1, C:3},
            {R:-1, C:4}, {R:-1, C:5}, {R:-1, C:6}, {R:-1, C:7},
            {R:-1, C:8},
            {R:0, C:8}, {R:1, C:8}, {R:2, C:8}, {R:3, C:8},
            {R:4, C:8},
        ];
        const VALID_FIREWALL_STEPS = (() => {
            // On ne mappe que les steps visibles sur la grille (r=0..3, c=0..7)
            const steps = [];
            for (let i = 0; i < ENEMY_PATH.length; i++) {
                const p = ENEMY_PATH[i];
                if (!p) continue;
                const r = p.R; const c = p.C;
                if (typeof r === 'number' && typeof c === 'number' && r >= 0 && r <= 3 && c >= 0 && c <= 7) steps.push(i);
            }
            // Comportement compatible serveur: si aucun step valide n'existe, fallback sur 0
            return steps.length ? steps : [0];
        })();

        function clamp(v, a, b){ return Math.max(a, Math.min(b, v)); }
        function lerp(a, b, t){ return a + (b - a) * t; }

        // RNG déterministe (seed = gameId) pour que le jeu soit stable localement
        function makeRng(seed) {
            let x = (seed >>> 0) || 123456789;
            return () => {
                // xorshift32
                x ^= x << 13; x >>>= 0;
                x ^= x >> 17; x >>>= 0;
                x ^= x << 5;  x >>>= 0;
                return (x >>> 0) / 4294967296;
            };
        }
        const rng = makeRng((gameId * 2654435761) >>> 0);

        const localState = {
            wave: 1,
            currentWave: 1,
            spawnQueue: [],
            lastSpawnAt: 0,
            nextWaveAt: 0,
            enemies: [],
            nextEnemyId: 1,
            towerCooldowns: new Map(), // idx -> lastShotTime
            towerAuraLast: new Map(),  // idx -> lastAuraTime
            jokerLaughCardDisabledDone: false,
            // Firewall local: cellIdx -> step du chemin (aléatoire mais stable pendant la partie tant que la tour existe)
            firewallStepByCellIdx: {},
            // step -> dégâts totaux infligés à l'entrée (addition de tous les firewalls mappés sur ce step)
            firewallDamageByStep: {},
            lastFirewallScanAt: 0,
            // Sync waves multi (doit rester aligné sur l'adversaire)
            lastReportedWave: 0,
            firstWaveStarted: false,
            oppWave: 1,
            waitingOpponent: false,
            waitingOpponentSince: 0,
            // Empêche la transition "fin de wave" de tourner chaque frame
            postWaveHandledFor: 0,
            // Bonus lus depuis Add_Enemies (consommés au lancement de vague)
            pendingWaveBonus: 0,
            bonusWaveFetchedFor: 0,
            bonusWaveLoadingFor: 0,
        };

        async function setWaveProgress(waveNum) {
            // On envoie l'info au serveur (pour stats/suivi), mais on ne bloque plus la progression locale
            fetch('game_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'set_wave_progress', game_id: gameId, wave: waveNum })
            }).catch(() => {});
        }

        async function fetchWaveSync() {
            try {
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'get_wave_sync', game_id: gameId })
                });
                const data = await res.json();
                if (data && data.success) {
                    if (typeof data.opp_wave === 'number' && data.opp_wave > 0) localState.oppWave = data.opp_wave;
                }
            } catch (e) {}
        }

        async function consumeEnemyWaveBonus() {
            try {
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'consume_enemy_wave_bonus', game_id: gameId })
                });
                const data = await res.json();
                if (!data || !data.success) return 0;
                return Math.max(0, Number(data.add_enemies || 0));
            } catch (e) {
                return 0;
            }
        }

        function enemyPickByDifficulty(diff) {
            const ids = Object.keys(ENEMY_TYPES).map(k => parseInt(k, 10)).filter(id => (ENEMY_TYPES[id]?.diff || 1) === diff);
            if (!ids.length) return null;
            const pick = ids[Math.floor(rng() * ids.length)];
            return ENEMY_TYPES[pick] || null;
        }

        function enemyPickByDifficultyExcluding(diff, excludedPassives) {
            const excl = new Set((excludedPassives || []).map(s => String(s)));
            const ids = Object.keys(ENEMY_TYPES)
                .map(k => parseInt(k, 10))
                .filter(id => {
                    const t = ENEMY_TYPES[id];
                    if (!t) return false;
                    const pass = String(t.passive || '');
                    return (t.diff === diff) && !excl.has(pass);
                });
            if (!ids.length) return null;
            const pick = ids[Math.floor(rng() * ids.length)];
            return ENEMY_TYPES[pick] || null;
        }

        function applyMorphoPrototypeTransform(type) {
            if (!type) return type;
            const passive = String(type.passive || '');
            if (passive !== 'Morpho' && passive !== 'MorphoA') return type;

            const targetDiff = passive === 'MorphoA' ? 2 : 1;
            const copy = enemyPickByDifficultyExcluding(targetDiff, ['Morpho', 'MorphoA']);
            if (!copy) return type;

            // HP = HP copié +50% (arrondi au sol)
            return {
                ...copy,
                hp: Math.max(1, Math.floor((copy.hp || 50) * 1.5)),
            };
        }

        function setDeckCardDisabled(unitId) {
            if (unitId === null || typeof unitId === 'undefined') return;
            const card = document.querySelector(`.deck-list .card[data-unit-id="${unitId}"]`);
            if (!card) return;
            card.classList.add('disabled-card');
            let overlay = card.querySelector('.card-overlay');
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.className = 'card-overlay';
                overlay.textContent = '✖';
                card.appendChild(overlay);
            }
        }

        function destroyAllyCellLocal(cellIdx) {
            const cell = document.querySelector(`.player-grid .cell[data-index="${cellIdx}"]`);
            if (!cell) return;
            cell.classList.remove('merged-tower-style', 'unit-disabled', 'quarantine');
            // Enlève tout contenu interne (img, level-tag, overlays)
            cell.innerHTML = '';
        }

        function enemyTypeByName(name) {
            name = String(name || '').toLowerCase();
            for (const k of Object.keys(ENEMY_TYPES)) {
                const t = ENEMY_TYPES[parseInt(k, 10)];
                if (t && String(t.name || '').toLowerCase() === name) return t;
            }
            return null;
        }

        function getWaveScaledEnemyHp(type, waveNum, baseHpOverride = null) {
            const wave = Math.max(1, Number(waveNum || 1));
            const baseHpRaw = (baseHpOverride !== null && typeof baseHpOverride !== 'undefined')
                ? baseHpOverride
                : (type && typeof type.hp !== 'undefined' ? type.hp : 50);
            const baseHp = Math.max(1, parseInt(baseHpRaw || 50, 10));
            const diff = Math.max(1, parseInt((type && type.diff) ? type.diff : 1, 10));

            let mult = 1;
            if (diff === 1) mult = Math.pow(1.3, Math.max(0, wave - 1));
            else if (diff === 2) mult = Math.pow(1.1, Math.max(0, wave - 1));

            return Math.max(1, Math.floor(baseHp * mult));
        }

        function ensureWaveQueue(now) {
            if (localState.spawnQueue.length > 0) return;

            // Si des ennemis sont vivants, pas de downtime
            if (localState.enemies.length > 0) {
                localState.nextWaveAt = 0;
                const waveTimer = document.getElementById('wave-timer');
                if (waveTimer) waveTimer.innerText = "Combat !";
                return;
            }

            // Multi: ne lance pas une wave si l'adversaire n'est pas au même numéro
            if (!IS_SOLO && localState.waitingOpponent) {
                // Si l'adversaire est déjà devant (oppWave >= wave à lancer), on ne bloque pas: on rattrape.
                if (localState.oppWave >= localState.wave) {
                    localState.waitingOpponent = false;
                    localState.waitingOpponentSince = 0;
                } else {
                const waveTimer = document.getElementById('wave-timer');
                const waited = Math.max(0, Math.floor(now - (localState.waitingOpponentSince || now)));
                if (waveTimer) waveTimer.innerText = `En attente adversaire… (${waited}s)`;
                return;
                }
            }

            // Downtime de 10s avant le lancement de la prochaine wave (solo & multi)
            if (!localState.nextWaveAt) {
                localState.nextWaveAt = now + 10.0;
            }
            const remaining = Math.max(0, Math.floor(localState.nextWaveAt - now));
            const waveTimer = document.getElementById('wave-timer');
            if (waveTimer) waveTimer.innerText = "Vague ds " + remaining + "s";
            if (now < localState.nextWaveAt) return;
            localState.nextWaveAt = 0;

            const waveNum = localState.wave;
            if (localState.bonusWaveFetchedFor !== waveNum) {
                if (localState.bonusWaveLoadingFor !== waveNum) {
                    localState.bonusWaveLoadingFor = waveNum;
                    consumeEnemyWaveBonus()
                        .then((extra) => {
                            localState.pendingWaveBonus = Math.max(0, Number(extra || 0));
                            localState.bonusWaveFetchedFor = waveNum;
                        })
                        .catch(() => {
                            localState.pendingWaveBonus = 0;
                            localState.bonusWaveFetchedFor = waveNum;
                        })
                        .finally(() => {
                            if (localState.bonusWaveLoadingFor === waveNum) {
                                localState.bonusWaveLoadingFor = 0;
                            }
                        });
                }
                if (waveTimer) waveTimer.innerText = "Synchronisation bonus...";
                return;
            }

            localState.currentWave = waveNum;
            // Nouvelle wave => réautorise le traitement de fin de wave
            localState.postWaveHandledFor = 0;
            const waveNumEl = document.getElementById('wave-num');
            if (waveNumEl) waveNumEl.innerText = String(waveNum);
            if (waveTimer) waveTimer.innerText = "Combat !";

            // Début de wave: on écrit notre numéro de wave en BDD (utile aussi pour les légendes en solo)
            localState.lastReportedWave = waveNum;
            void setWaveProgress(waveNum);

            const queue = [];
            // Nombre d'ennemis de base: n pour la manche n
            const baseCount = Math.max(1, waveNum);
            const dbAddEnemies = Math.max(0, Number(localState.pendingWaveBonus || 0));
            const totalDiff1Count = baseCount + dbAddEnemies;
            for (let i = 0; i < totalDiff1Count; i++) queue.push(1);
            if (waveNum % 5 === 0) queue.push(2);
            if (waveNum % 25 === 0) queue.push(3);

            localState.spawnQueue = queue;
            localState.pendingWaveBonus = 0;
            localState.wave = waveNum + 1;
        }

        function spawnEnemy(diffMarker, now) {
            let type = null;
            if (diffMarker === 3) type = enemyTypeByName('Balatro') || enemyPickByDifficulty(3);
            else if (diffMarker === 2) type = enemyPickByDifficulty(2);
            else type = enemyPickByDifficulty(1);
            if (!type) return;

            // Prototype/IA (Morpho/MorphoA) : transformation avant entrée
            type = applyMorphoPrototypeTransform(type) || type;

            const id = localState.nextEnemyId++;
            const hp = getWaveScaledEnemyHp(type, localState.currentWave || localState.wave || 1);
            const speed = Math.max(0.1, parseFloat(type.speed || 1.0));
            localState.enemies.push({
                id,
                typeId: type.id,
                maxHp: hp,
                hp,
                baseSpeed: speed,
                // Facteurs multiplicatifs de vitesse (firewall et ralentissements temporaires)
                temporalSlowFactor: 1,
                firewallSlowFactor: 1,
                speed, // utilisé par l'update (synchronisation / debug)
                step: 0,
                lastMoveAt: now,
                slowedUntil: 0,
                lastFirewallHitStep: null,
            });

            // Passifs à l'apparition : Balatro / JokerLaugh
            const nameLower = String(type.name || '').toLowerCase();
            if (nameLower.includes('balatro')) {
                void fetch('game_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'disable_balatro_card', game_id: gameId })
                }).then(r => r.json()).then(data => {
                    if (data && data.success && data.applied && typeof data.disabled_unit_id === 'number') {
                        setDeckCardDisabled(data.disabled_unit_id);
                        flashDeckCard(data.disabled_unit_id);
                        showToast("Balatro: carte désactivée", "#d66dff");
                    }
                }).catch(() => {});
            }

            if (String(type.passive || '') === 'JokerLaugh') {
                if (!localState.jokerLaughCardDisabledDone) {
                    localState.jokerLaughCardDisabledDone = true;
                    void fetch('game_actions.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'disable_jokers_laugh_card', game_id: gameId })
                    }).then(r => r.json()).then(data => {
                        if (data && data.success && data.applied && typeof data.disabled_unit_id === 'number') {
                            setDeckCardDisabled(data.disabled_unit_id);
                            flashDeckCard(data.disabled_unit_id);
                            showToast("JokerLaugh: carte désactivée", "#ff4d4d");
                        }
                    }).catch(() => {});
                }
            }
        }

        function simulateEnemyMovement(now) {
            const endStep = ENEMY_PATH.length - 1;
            const alive = [];
            for (const e of localState.enemies) {
                // Slow temporaire expiré (ralentissement tour classique)
                if (e.slowedUntil && now >= e.slowedUntil) {
                    e.temporalSlowFactor = 1;
                    e.slowedUntil = 0;
                }

                // Firewall: si l'ennemi est sur le step ciblé, vitesse divisée par 2
                const curStep = e.step || 0;
                const hitDmg = localState.firewallDamageByStep[String(curStep)] || 0;
                e.firewallSlowFactor = hitDmg > 0 ? 0.5 : 1;

                const effectiveSpeed = Math.max(0.1, (e.baseSpeed || e.speed) * (e.temporalSlowFactor || 1) * (e.firewallSlowFactor || 1));
                e.speed = effectiveSpeed;

                const threshold = 1.0 / effectiveSpeed;
                const dt = now - (e.lastMoveAt || now);
                if (dt >= threshold) {
                    const prevStep = curStep;
                    e.step = (e.step || 0) + 1;
                    e.lastMoveAt = now;

                    // Dégâts + effet sur entrée dans la case
                    const newStep = e.step || 0;
                    const newHitDmg = localState.firewallDamageByStep[String(newStep)] || 0;
                    if (newHitDmg > 0 && e.lastFirewallHitStep !== newStep && newStep !== prevStep) {
                        e.hp -= newHitDmg;
                        e.lastFirewallHitStep = newStep;
                    }

                    // Appliquer immédiatement le slow en fonction du step "nouveau"
                    e.firewallSlowFactor = newHitDmg > 0 ? 0.5 : 1;
                    e.speed = Math.max(0.1, (e.baseSpeed || e.speed) * (e.temporalSlowFactor || 1) * (e.firewallSlowFactor || 1));
                }

                if ((e.step || 0) > endStep) {
                    // Arrivé -> dégâts sur le joueur (local)
                    const t = ENEMY_TYPES[e.typeId];
                    const diff = (t && t.diff) ? t.diff : 1;
                    const dmg = (diff === 3) ? 3 : ((diff === 2) ? 2 : 1);
                    const prevHp = localMyHp;
                    const kindredImmune = String(MY_LEGEND.name || '').toLowerCase() === 'kindred'
                        && (legendState.kindredImmuneWave === (localState.currentWave || 1));
                    if (!kindredImmune) {
                        localMyHp = Math.max(0, localMyHp - dmg);
                    } else {
                        pulseLegendOverlay('legend-theme-kindred', 560);
                        pulseBottomBarClass('legend-kindred-shield', 760);
                        playKindredShieldVfx();
                    }
                    if (String(MY_LEGEND.name || '').toLowerCase() === 'karthus' && localMyHp <= 0 && !legendState.karthusReviveUsed) {
                        legendState.karthusReviveUsed = true;
                        localMyHp = 1;
                        showToast('Karthus: résurrection', '#d66dff');
                        pulseLegendOverlay('legend-theme-karthus', 850);
                        playKarthusRuinVfx();
                    }
                    const hpEl = document.getElementById('player-hp-display');
                    if (hpEl) hpEl.innerText = String(localMyHp);
                    updateLegendPassiveVfx();
                    if (localMyHp < prevHp) {
                        playLowHpSfx();
                    }
                    continue; // ennemi supprimé
                }

                alive.push(e);
            }
            localState.enemies = alive;
        }

        function playLowHpSfx() {
            const el = document.getElementById('sfx-lowhp');
            if (!el) return;
            const vMaster = parseFloat(localStorage.getItem('volMaster')) || 1.0;
            const vSfx = parseFloat(localStorage.getItem('volSfx')) || 1.0;
            el.volume = vMaster * vSfx;
            try { el.currentTime = 0; } catch (e) {}
            el.play().catch(() => {});
        }

        function computeEnemyPos(step) {
            const s = clamp(step, 0, ENEMY_PATH.length - 1);
            const p0 = ENEMY_PATH[Math.floor(s)];
            const p1 = ENEMY_PATH[Math.min(Math.floor(s) + 1, ENEMY_PATH.length - 1)];
            const t = s - Math.floor(s);
            return { r: lerp(p0.R, p1.R, t), c: lerp(p0.C, p1.C, t) };
        }

        function renderEnemiesLocal() {
            const layer = document.getElementById('enemy-layer');
            if (!layer) return;
            const ids = localState.enemies.map(e => e.id);
            layer.querySelectorAll('.enemy-unit').forEach(el => {
                const id = parseInt(el.dataset.id || '0', 10);
                if (!ids.includes(id)) el.remove();
            });

            for (const e of localState.enemies) {
                let el = layer.querySelector(`.enemy-unit[data-id="${e.id}"]`);
                if (!el) {
                    el = document.createElement('div');
                    el.className = 'enemy-unit';
                    el.dataset.id = String(e.id);
                    const t = ENEMY_TYPES[e.typeId] || {};
                    const imgSrc = (t.img && String(t.img).startsWith('data:image')) ? t.img : 'https://cdn-icons-png.flaticon.com/512/1165/1165922.png';
                    el.innerHTML = `
                        <div class="hp-bar"><div class="hp-fill"></div></div>
                        <div class="sprite-container">
                            <div class="enemy-sprite" style="background-image: url('${imgSrc}');"></div>
                        </div>
                    `;
                    layer.appendChild(el);
                }
                const ratio = (e.maxHp > 0) ? (e.hp / e.maxHp) : 0;
                const hpFill = el.querySelector('.hp-fill');
                if (hpFill) hpFill.style.width = `${clamp(ratio, 0, 1) * 100}%`;

                const pos = computeEnemyPos(e.step || 0);
                const left = 97 + (pos.c * 85);
                const top = 97 + (pos.r * 85);
                el.style.left = left + 'px';
                el.style.top = top + 'px';
                const isSlowed = (e.temporalSlowFactor || 1) < 1 || (e.firewallSlowFactor || 1) < 1;
                if (isSlowed) el.classList.add('slowed'); else el.classList.remove('slowed');
            }
        }

        function getGridFromDom() {
            // Lecture DOM (rapide) pour savoir quelles tours existent et leurs niveaux
            const cells = Array.from(document.querySelectorAll('.player-grid .cell'));
            const grid = new Array(32).fill(null);
            for (const cell of cells) {
                const idx = parseInt(cell.dataset.index || '-1', 10);
                if (idx < 0 || idx > 31) continue;
                const img = cell.querySelector('img');
                if (!img) continue;
                const levelEl = cell.querySelector('.level-tag');
                const level = levelEl ? parseInt(String(levelEl.textContent || '').replace(/[^\d]/g, ''), 10) || 1 : 1;
                const unitId = (() => {
                    const du = img.getAttribute('data-unit-id');
                    if (du) return parseInt(du, 10) || 0;
                    const src = String(img.getAttribute('src') || '');
                    const m = src.match(/unit_image\.php\?id=([0-9]+)/i);
                    return m ? parseInt(m[1], 10) : 0;
                })();
                const disabled = cell.classList.contains('unit-disabled');
                grid[idx] = { id: unitId, level, disabled };
            }
            return grid;
        }

        function computeFirewallDamageForCell(cellIdx, cell) {
            const st = UNIT_STATS[cell.id];
            if (!st) return 0;
            const level = Math.max(1, cell.level || 1);
            const baseAtk = (st.atk || 1) + (st.atk_g || 0) * Math.max(0, level - 1);
            // Comme côté serveur: multiplier via fusion (x1.5^(level-1))
            const dmg = baseAtk * Math.pow(1.5, Math.max(1, level) - 1);
            return dmg;
        }

        function updateLocalFirewalls(now) {
            // Scan DOM pas à chaque frame
            if (now - localState.lastFirewallScanAt < 500) return;
            localState.lastFirewallScanAt = now;

            const grid = getGridFromDom();
            const newStepByCellIdx = {};
            const newDamageByStep = {};

            // Nettoyage: supprime les mappings qui n'existent plus
            const currentCellIdxs = [];

            for (let idx = 0; idx < grid.length; idx++) {
                const cell = grid[idx];
                if (!cell) continue;
                const st = UNIT_STATS[cell.id];
                if (!st) continue;

                const nameLower = String(st.name || '').toLowerCase();
                const specialLower = String(st.special || '').toLowerCase();
                // Firewall = ID fixe 1 (fiable) + fallback par nom/special
                const isFirewall =
                    (cell.id === 1) ||
                    nameLower.includes('firewall') ||
                    nameLower.includes('pare-feu') ||
                    nameLower.includes('pare feu') ||
                    specialLower.includes('firewall') ||
                    specialLower.includes('pare-feu') ||
                    specialLower.includes('pare feu');
                if (!isFirewall) continue;

                currentCellIdxs.push(idx);
                // Step aléatoire (mais stable tant que la tour existe au même idx)
                const existingStep = localState.firewallStepByCellIdx[idx];
                const step = (typeof existingStep === 'number') ? existingStep : VALID_FIREWALL_STEPS[Math.floor(rng() * VALID_FIREWALL_STEPS.length)];
                newStepByCellIdx[idx] = step;

                const dmg = computeFirewallDamageForCell(idx, cell);
                newDamageByStep[String(step)] = (newDamageByStep[String(step)] || 0) + dmg;
            }

            // Valider mappings
            localState.firewallStepByCellIdx = newStepByCellIdx;
            localState.firewallDamageByStep = newDamageByStep;

            // UI: badge sur les tours firewall + nettoyage des anciennes
            document.querySelectorAll('.player-grid .cell.firewall-tower').forEach(el => {
                const idx = parseInt(el.dataset.index || '-1', 10);
                if (!(String(idx) in newStepByCellIdx)) {
                    el.classList.remove('firewall-tower');
                    const b = el.querySelector('.firewall-badge');
                    if (b) b.remove();
                }
            });

            // UI: retire les highlights de chemin précédents
            document.querySelectorAll('.player-grid .cell.firewall-path').forEach(el => el.classList.remove('firewall-path'));

            Object.keys(newStepByCellIdx).forEach(idxStr => {
                const idx = parseInt(idxStr, 10);
                const step = newStepByCellIdx[idxStr];
                const el = document.querySelector(`.player-grid .cell[data-index="${idx}"]`);
                if (!el) return;
                el.classList.add('firewall-tower');
                let badge = el.querySelector('.firewall-badge');
                if (!badge) {
                    badge = document.createElement('div');
                    badge.className = 'firewall-badge';
                    badge.innerHTML = `<span class="flame">🔥</span><span class="txt"></span>`;
                    el.appendChild(badge);
                }
                const pos = ENEMY_PATH[step];
                const txt = badge.querySelector('.txt');
                if (txt && pos && typeof pos.R === 'number' && typeof pos.C === 'number') {
                    txt.textContent = `R${pos.R + 1} C${pos.C + 1}`;
                } else if (txt) {
                    txt.textContent = `step ${step}`;
                }

                // Highlight de la case du chemin sur la grille (si visible)
                if (pos && pos.R >= 0 && pos.R <= 3 && pos.C >= 0 && pos.C <= 7) {
                    const pathIdx = (pos.R * 8) + pos.C;
                    const pathCell = document.querySelector(`.player-grid .cell[data-index="${pathIdx}"]`);
                    if (pathCell) pathCell.classList.add('firewall-path');
                }
            });

            // Rendu visuel léger des firewalls sur le chemin (debug utile)
            const layer = document.getElementById('trap-layer');
            if (!layer) return;
            const activeIds = new Set(Object.keys(newDamageByStep).map(s => `firewall:${s}`));

            layer.querySelectorAll('.trap-cell').forEach(el => {
                const did = el.dataset.id;
                if (!activeIds.has(did)) el.remove();
            });

            Object.keys(newDamageByStep).forEach(stepStr => {
                const step = parseInt(stepStr, 10);
                const id = `firewall:${stepStr}`;
                let el = layer.querySelector(`.trap-cell[data-id="${id}"]`);
                if (!el) {
                    el = document.createElement('div');
                    el.className = 'trap-cell trap-pulse';
                    el.dataset.id = id;
                    el.title = `Firewall (aléatoire): -HP ${Math.round(newDamageByStep[stepStr])}, slow x0.5`;
                    layer.appendChild(el);
                }

                const pos = ENEMY_PATH[step];
                if (!pos || pos.R < 0 || pos.R > 3 || pos.C < 0 || pos.C > 7) return;
                const left = 97 + (pos.C * 85);
                const top = 97 + (pos.R * 85);
                el.style.left = left + 'px';
                el.style.top = top + 'px';
            });
        }

        function simulateCombat(now) {
            if (!localState.enemies.length) return;
            const grid = getGridFromDom();

            // Ciblage: ennemis les plus avancés d'abord
            const orderedEnemies = [...localState.enemies].sort((a, b) => (b.step || 0) - (a.step || 0));

            // --- Buff serveurs: +30% dégâts & vitesse dans un rayon de 1 case ---
            const buffFactorByIdx = new Array(32).fill(1);
            for (let idx = 0; idx < grid.length; idx++) {
                const cell = grid[idx];
                if (!cell) continue;
                const st = UNIT_STATS[cell.id];
                if (!st) continue;
                const nameNorm = String(st.name || '').toLowerCase();
                const typeNorm = String(st.type || '').toLowerCase();
                const isServer = nameNorm.includes('serveur') || nameNorm.includes('server') || typeNorm.includes('support');
                if (!isServer) continue;
                const baseBuff = 1.3;
                const r0 = Math.floor(idx / 8);
                const c0 = idx % 8;
                for (let dr = -1; dr <= 1; dr++) {
                    for (let dc = -1; dc <= 1; dc++) {
                        const rr = r0 + dr;
                        const cc = c0 + dc;
                        if (rr < 0 || rr > 3 || cc < 0 || cc > 7) continue;
                        const nIdx = rr * 8 + cc;
                        buffFactorByIdx[nIdx] = (buffFactorByIdx[nIdx] || 1) * baseBuff;
                    }
                }
            }

            for (let idx = 0; idx < grid.length; idx++) {
                const cell = grid[idx];
                if (!cell || cell.disabled) continue;
                const st = UNIT_STATS[cell.id];
                if (!st) continue;

                const level = Math.max(1, cell.level || 1);
                let damage = (st.atk || 1) + (st.atk_g || 0) * Math.max(0, level - 1);
                let aps = Math.max(0.1, (st.as || 1) + (st.as_g || 0) * Math.max(0, level - 1));
                damage *= Math.pow(1.5, level - 1);
                aps *= Math.pow(1.2, level - 1);
                if (String(MY_LEGEND.name || '').toLowerCase() === 'briar') {
                    const missingHp = Math.max(0, 5 - Math.max(0, localMyHp));
                    damage *= (1 + (missingHp * 0.12));
                }

                const nameNorm = String(st.name || '').toLowerCase();
                const specialNorm = String(st.special || '').toLowerCase();
                const typeNorm = String(st.type || '').toLowerCase().trim();
                const isServer = nameNorm.includes('serveur') || nameNorm.includes('server') || typeNorm.includes('support');

                // Applique le buff éventuel reçu d'un ou plusieurs serveurs
                const buff = buffFactorByIdx[idx] || 1;
                damage *= buff;
                aps *= buff;
                const isQuarantine = nameNorm.includes('zone de quarantaine') || specialNorm.includes('zone de quarantaine');

                // Serveur: ne tire jamais, ne fait qu'apporter le buff
                if (isServer) {
                    continue;
                }

                if (isQuarantine) {
                    const last = localState.towerAuraLast.get(idx) || 0;
                    const auraTick = 0.25;
                    if ((now - last) < auraTick) continue;
                    localState.towerAuraLast.set(idx, now);

                    const dps = damage * aps;
                    const tickDmg = dps * auraTick;
                    const towerR = Math.floor(idx / 8);
                    const towerC = idx % 8;

                    for (const e of orderedEnemies) {
                        const p = ENEMY_PATH[Math.max(0, Math.min(ENEMY_PATH.length - 1, Math.floor(e.step || 0)))];
                        const er = (p && typeof p.R === 'number') ? p.R : 999;
                        const ec = (p && typeof p.C === 'number') ? p.C : 999;
                        if (Math.abs(er - towerR) <= 1 && Math.abs(ec - towerC) <= 1) {
                            e.hp -= tickDmg;
                            flashEnemy(e.id);
                        }
                    }
                } else {
                    const lastShot = localState.towerCooldowns.get(idx) || 0;
                    const cd = 1.0 / Math.max(0.1, aps);
                    if ((now - lastShot) < cd) continue;
                    localState.towerCooldowns.set(idx, now);

                    let targets = [];
                    if (typeNorm === 'aoe') targets = orderedEnemies;
                    else if (typeNorm === 'cible multiples' || typeNorm === 'cible multiple' || typeNorm === 'multi') targets = orderedEnemies.slice(0, 3);
                    else targets = orderedEnemies.slice(0, 1);

                    const applySlow = specialNorm.includes('movement des ennemis') || specialNorm.includes('ralent') || specialNorm.includes('slow');
                    for (const e of targets) {
                        e.hp -= damage;
                        animateLaser(idx, e.id);
                        if (applySlow) {
                            e.slowedUntil = Math.max(e.slowedUntil || 0, now + 2.0);
                            e.temporalSlowFactor = 0.7; // ralentissement temporaire
                        }
                    }
                }
            }

            // Nettoyage morts + récompenses élixir locales (UI uniquement)
            const survivors = [];
            for (const e of localState.enemies) {
                if (e.hp <= 0) {
                    const t = ENEMY_TYPES[e.typeId];
                    if (t && typeof t.reward === 'number') {
                        currentElixir = Math.min(maxElixir, currentElixir + t.reward);
                        updateElixirUI();
                    }
                    const passive = String(t?.passive || '');

                    // Spawn passive: invoque 1 Virus à l'emplacement (local)
                    if (passive === 'Spawn') {
                        const virus = ENEMY_TYPES[1];
                        if (virus) {
                            const virusHp = getWaveScaledEnemyHp(virus, localState.currentWave || localState.wave || 1);
                            survivors.push({
                                id: localState.nextEnemyId++,
                                typeId: 1,
                                maxHp: virusHp,
                                hp: virusHp,
                                baseSpeed: Math.max(0.1, parseFloat(virus.speed || 1.0)),
                                step: (e.step || 0),
                                lastMoveAt: now,
                                slowedUntil: 0,
                                temporalSlowFactor: 1,
                                firewallSlowFactor: 1,
                                speed: Math.max(0.1, parseFloat(virus.speed || 1.0)),
                                lastFirewallHitStep: null,
                            });
                        }
                    }

                    // Explosion passive: détruit aléatoirement 1 unité alliée (serveur => grille cohérente)
                    if (passive === 'Explosion') {
                        void fetch('game_actions.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ action: 'explosion_destroy_random_unit', game_id: gameId })
                        }).then(r => r.json()).then(data => {
                            if (data && data.success && data.applied && typeof data.destroyed_index === 'number') {
                                destroyAllyCellLocal(data.destroyed_index);
                                showToast("Explosion: unité détruite", "#ff9900");
                                flashCell(data.destroyed_index, 'flash-explosion');
                            }
                        }).catch(() => {});
                    }

                    continue;
                }
                survivors.push(e);
            }
            localState.enemies = survivors;
        }

        async function submitDeathToServer() {
            try {
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ action: 'submit_death', game_id: gameId })
                });
                const data = await res.json();
                if (data && data.success && data.status === 'finished') {
                    renderGameOver(!!data.is_winner, (typeof data.reward_gold === 'number') ? data.reward_gold : 0);
                }
            } catch (e) {
                renderGameOver(false, 30);
            }
        }

        function startMainLoopLocal() {
            if (gameStarted) return;
            gameStarted = true;

            const FIXED_DT = 1 / 30; // 30 Hz simulation tick
            const MAX_CATCHUP_SEC = 20; // évite les "sauts" énormes au retour
            const MAX_STEPS_PER_ADVANCE = 600; // 20s à 30Hz

            let simNow = performance.now() / 1000;
            let lastReal = simNow;
            let accumulator = 0;
            let hiddenTimer = null;
            let visListenerInstalled = false;

            const cleanupLoop = () => {
                if (hiddenTimer) {
                    try { clearInterval(hiddenTimer); } catch (_) {}
                    hiddenTimer = null;
                }
                if (visListenerInstalled) {
                    try { document.removeEventListener('visibilitychange', onVis); } catch (_) {}
                    visListenerInstalled = false;
                }
            };

            const tickSimulation = (dt, now) => {
                // Elixir local: regen fluide
                const regenPerSec = 2.0;
                currentElixir = Math.min(maxElixir, currentElixir + Math.max(0, dt) * regenPerSec);
                towerCostDecayAccumulator += Math.max(0, dt) * TOWER_COST_DECAY_PER_SEC;
                if (towerCostDecayAccumulator >= 1) {
                    const decaySteps = Math.floor(towerCostDecayAccumulator);
                    if (towerCost > TOWER_COST_SOFT_CAP) {
                        towerCost = Math.max(TOWER_COST_SOFT_CAP, towerCost - decaySteps);
                    }
                    towerCostDecayAccumulator -= decaySteps;
                }
                updateElixirUI();

                // Firewall: dégâts + slow sur le chemin
                updateLocalFirewalls(now);

                ensureWaveQueue(now);
                if (localState.spawnQueue.length > 0) {
                    const waveNum = localState.currentWave || 1;
                    const spawnIntervalRaw = 1.5 * Math.pow(0.95, Math.max(0, waveNum - 1));
                    const spawnInterval = Math.max(1.0, spawnIntervalRaw);
                    if ((now - (localState.lastSpawnAt || 0)) >= spawnInterval) {
                        const diffMarker = localState.spawnQueue.shift();
                        spawnEnemy(diffMarker, now);
                        localState.lastSpawnAt = now;
                    }
                }

                simulateEnemyMovement(now);
                simulateCombat(now);

                // Fin de wave: queue vide + aucun ennemi vivant
                if (localState.spawnQueue.length === 0 && localState.enemies.length === 0) {
                    // Ne traiter qu'une fois par wave pour éviter de réinitialiser nextWaveAt en boucle
                    if (localState.postWaveHandledFor === (localState.currentWave || 1)) {
                        // rien
                    } else {
                        localState.postWaveHandledFor = (localState.currentWave || 1);
                        const nextWaveNum = (localState.currentWave || 1) + 1;
                        if (!IS_SOLO) {
                            if (nextWaveNum !== localState.lastReportedWave) {
                                localState.lastReportedWave = nextWaveNum;
                                setWaveProgress(nextWaveNum);
                            }
                            // Attend que l'adversaire soit aussi à nextWaveNum
                            // Si l'adversaire est en avance (oppWave > nextWaveNum), on n'attend pas: on rattrape.
                            if (localState.oppWave < nextWaveNum) {
                                localState.waitingOpponent = true;
                                if (!localState.waitingOpponentSince) localState.waitingOpponentSince = now;
                            } else {
                                localState.waitingOpponent = false;
                                localState.waitingOpponentSince = 0;
                                // Prépare la prochaine vague (downtime avant lancement géré par ensureWaveQueue)
                                localState.wave = nextWaveNum;
                                localState.nextWaveAt = 0;
                            }
                        } else {
                            // Solo: enchaîne
                            localState.wave = nextWaveNum;
                            localState.nextWaveAt = 0;
                        }
                    }
                }
            };

            const advanceSimulation = (dtReal, allowRender) => {
                if (isGameOver) return;
                const clamped = Math.min(Math.max(0, dtReal), MAX_CATCHUP_SEC);
                accumulator += clamped;

                let steps = 0;
                while (accumulator >= FIXED_DT && steps < MAX_STEPS_PER_ADVANCE && !isGameOver) {
                    simNow += FIXED_DT;
                    tickSimulation(FIXED_DT, simNow);
                    accumulator -= FIXED_DT;
                    steps++;
                }

                if (localMyHp <= 0) {
                    isGameOver = true; // stop local loop
                    cleanupLoop();
                    submitDeathToServer(); // 1 écriture serveur, fin de partie
                    return;
                }

                if (allowRender) {
                    renderEnemiesLocal();
                }
            };

            const step = () => {
                if (isGameOver) { cleanupLoop(); return; }
                const realNow = performance.now() / 1000;
                const dtReal = realNow - lastReal;
                lastReal = realNow;
                advanceSimulation(dtReal, !document.hidden);

                requestAnimationFrame(step);
            };
            requestAnimationFrame(step);

            // Secours quand l’onglet est en arrière-plan: les timers sont parfois throttlés,
            // mais ça permet quand même de progresser (ou de rattraper) sans dépendre uniquement de rAF.
            const onVis = () => {
                if (isGameOver) return;
                if (document.hidden) {
                    if (hiddenTimer) return;
                    hiddenTimer = setInterval(() => {
                        if (isGameOver) return;
                        const rn = performance.now() / 1000;
                        const dt = rn - lastReal;
                        lastReal = rn;
                        advanceSimulation(dt, false);
                    }, 250);
                } else {
                    if (hiddenTimer) {
                        clearInterval(hiddenTimer);
                        hiddenTimer = null;
                    }
                }
            };
            document.addEventListener('visibilitychange', onVis);
            visListenerInstalled = true;
            onVis();

            // Poll rare (toutes les 2.5s) uniquement pour détecter fin adverse
            setInterval(() => { pollServerStatusRare(); }, 2500);

            // Affichage tours adverses (léger): toutes les ~3.8s
            if (!IS_SOLO) {
                fetchOpponentGrid();
                setInterval(() => { fetchOpponentGrid(); }, 3800);
            }

            // Sync wave adverse: toutes les 1s
            if (!IS_SOLO) {
                fetchWaveSync();
                setInterval(() => { fetchWaveSync(); }, 1000);
            }

            if (HAS_GAME_CHAT) {
                setupGameChatUi();
            }

        }

        // Signale au serveur que ce joueur est prêt (table game_loading_ready)
        async function markReady() {
            try {
                await fetch('loading_status.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ action: 'mark_ready', game_id: gameId })
                });
            } catch (e) {
                // en cas d'erreur réseau, on ne bloque pas
            }
        }

        // Vérifie périodiquement si tous les joueurs sont prêts
        async function waitAllReady() {
            const sub = document.getElementById('loading-sub');
            while (true) {
                try {
                    const res = await fetch('loading_status.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({ action: 'all_ready', game_id: gameId })
                    });
                    const data = await res.json();
                    if (data && data.success) {
                        if (sub) sub.textContent = `Synchronisation joueurs (${data.ready_count}/${data.need})`;
                        if (data.all_ready) return true;
                    }
                } catch (e) {
                    // en cas d'erreur réseau, on arrête d'attendre
                    return false;
                }
                await new Promise(r => setTimeout(r, 450));
            }
        }

        async function boot() {
            if (window.CyberRushImageCache) {
                await CyberRushImageCache.ensureSw();
            }

            // 1) Construire la liste d’assets à précharger (avatar, deck, grilles, légende) — alimente le Cache Storage via sw.js
            const urls = [];
            const pushImg = (img) => {
                if (!img || !img.src) return;
                const s = String(img.src);
                if (s.startsWith('data:')) return;
                urls.push(s);
            };
            document.querySelectorAll('.player-info img, .deck-list img, .player-grid img, #grid-opponent img, #legend-btn img').forEach(pushImg);
            // Icône fallback ennemis
            urls.push('https://cdn-icons-png.flaticon.com/512/1165/1165922.png');

            const bar = document.getElementById('loading-bar');
            const txt = document.getElementById('loading-txt');
            const setPct = (p) => { if (bar) bar.style.width = `${p}%`; if (txt) txt.textContent = `${p}%`; };
            setPct(0);

            try {
                // 1) Préchargement local (avec progression réelle)
                if (window.CyberRushImageCache) {
                    await CyberRushImageCache.preloadUrls(urls, (p) => setPct(Math.min(85, p)), { globalTimeoutMs: 20000 });
                }
                setPct(90);

                // 2) On signale au serveur que ce joueur est prêt
                await Promise.race([
                    markReady(),
                    new Promise(resolve => setTimeout(resolve, 3000))
                ]);
                setPct(95);

                // 3) Attente que tous les joueurs soient prêts, mais jamais plus de 5s
                await Promise.race([
                    waitAllReady(),
                    new Promise(resolve => setTimeout(resolve, 5000))
                ]);
            } catch (e) {
                // en cas de problème, on ne bloque pas l'écran
            }

            setPct(100);
            const overlay = document.getElementById('loading-overlay');
            if (overlay) overlay.style.display = 'none';
            startMainLoopLocal();
        }

        // Ne démarre pas tant que la synchro n'est pas OK
        boot();
        if (MY_LEGEND && MY_LEGEND.id) {
            renderLegendButton();
            pollLegendState();
            setInterval(pollLegendState, 1000);
        }

        function showToast(text, accent = '#00ff7f') {
            const el = document.getElementById('effect-toast');
            if (!el) return;
            el.textContent = text;
            el.style.borderColor = accent;
            el.style.boxShadow = `0 0 25px ${accent}55`;
            el.classList.add('show');
            clearTimeout(window.__toastTimer);
            window.__toastTimer = setTimeout(() => el.classList.remove('show'), 1300);
        }

        function flashCell(idx, cls) {
            const cell = document.querySelector(`.player-grid .cell[data-index="${idx}"]`);
            if (!cell) return;
            cell.classList.add(cls);
            setTimeout(() => cell.classList.remove(cls), 900);
        }

        function flashDeckCard(unitId) {
            const card = document.querySelector(`.deck-list .card[data-unit-id="${unitId}"]`);
            if (!card) return;
            card.style.outline = '3px solid #ff4d4d';
            card.style.boxShadow = '0 0 25px rgba(255,77,77,0.8)';
            setTimeout(() => { card.style.outline = ''; card.style.boxShadow = ''; }, 1100);
        }

        // Note: le rendu ennemis est maintenant entièrement local (plus d'appels à enemy_actions.php / game_combat_handler.php)

        const canvas = document.getElementById('combat-canvas');
        const ctx = canvas.getContext('2d');
        function resizeCanvas() { if(canvas) { canvas.width = document.querySelector('.game-area').clientWidth; canvas.height = document.querySelector('.game-area').clientHeight; } }
        window.addEventListener('resize', resizeCanvas); setTimeout(resizeCanvas, 500);

        function flashEnemy(enemyId) {
            const el = document.querySelector(`.enemy-unit[data-id="${enemyId}"]`);
            if (!el) return;
            el.classList.add('aura-flash');
            setTimeout(() => el.classList.remove('aura-flash'), 120);
        }

        function animateLaser(towerIdx, enemyId) {
            const tower = document.querySelector(`.player-grid .cell[data-index="${towerIdx}"]`);
            const enemy = document.querySelector(`.enemy-unit[data-id="${enemyId}"]`);
            if(tower && enemy) {
                const tRect = tower.getBoundingClientRect();
                const eRect = enemy.getBoundingClientRect();
                const boardRect = document.querySelector('.game-area').getBoundingClientRect();
                
                const x1 = tRect.left + tRect.width/2 - boardRect.left;
                const y1 = tRect.top + tRect.height/2 - boardRect.top;
                const x2 = eRect.left + eRect.width/2 - boardRect.left;
                const y2 = eRect.top + eRect.height/2 - boardRect.top;
                
                ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2);
                ctx.strokeStyle = '#00ffff'; ctx.lineWidth = 3; ctx.shadowBlur = 10; ctx.shadowColor = '#00ffff'; ctx.stroke();
                setTimeout(() => ctx.clearRect(0,0,canvas.width, canvas.height), 100);
            }
        }

        async function quitGame(ev) {
            try { if (ev) ev.preventDefault(); } catch (e) {}
            let rewardGold = 30;
            // Abandon = défaite immédiate: HP joueur à 0 + fin de partie côté serveur
            try {
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    keepalive: true,
                    body: JSON.stringify({ action: 'submit_death', game_id: gameId, force_lose: true })
                });
                const data = await res.json();
                if (data && typeof data.reward_gold === 'number') {
                    rewardGold = data.reward_gold;
                }
            } catch (e) {}

            // En solo: on purge les ennemis en BDD pour éviter le bourrage
            if (IS_SOLO) {
                try {
                    await fetch('game_actions.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({ action: 'cleanup_solo_enemies', game_id: gameId })
                    });
                } catch (e) {}
            }
            renderGameOver(false, rewardGold, 'abandon');
            return false;
        }

        async function generateTower() {
            try {
                const res = await fetch('game_actions.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'generate_tower', game_id: gameId}) });
                const data = await res.json();
                if(data.success) {
                    if(typeof data.elixir === 'number') currentElixir = data.elixir;
                    if(typeof data.max_elixir === 'number') maxElixir = data.max_elixir;
                    if(typeof data.tower_cost === 'number') {
                        towerCost = data.tower_cost;
                        towerCostDecayAccumulator = 0;
                    }
                    updateElixirUI();
                    fetchPlayerGrid();
                }
            } catch(e) {}
        }

        async function spawnTestEnemy() {
            try {
                // Spawn test local (pas de serveur)
                const now = performance.now() / 1000;
                spawnEnemy(1, now);
            } catch(e) {
                showToast('Spawn test erreur réseau', '#ff4d4d');
            }
        }
    </script>
</body>
</html>