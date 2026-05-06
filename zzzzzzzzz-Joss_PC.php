<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once __DIR__ . '/avatar_image_utils.php';

// Debug
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// --- PHP (Start) ---
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];
$game_id = isset($_GET['game_id']) ? intval($_GET['game_id']) : 0;
if (!$game_id) { header("Location: game_lobby.php"); exit(); }

try {
    // Fetch Game
    $stmt_game = $pdo->prepare("SELECT * FROM game_sessions WHERE ID_Game = ? AND (Player1_ID = ? OR Player2_ID = ?)");
    $stmt_game->execute([$game_id, $user_id, $user_id]);
    $game = $stmt_game->fetch(PDO::FETCH_ASSOC);
    if (!$game) { header("Location: game_lobby.php"); exit(); }

    $opponent_id = ($game['Player1_ID'] == $user_id) ? $game['Player2_ID'] : $game['Player1_ID'];
    
    // Fetch Players
    $stmt_users = $pdo->prepare("
        SELECT u.ID_Users, u.Pseudo, u.Avatar
        FROM users u
        WHERE u.ID_Users IN (?, ?)
    ");
    $stmt_users->execute([$user_id, $opponent_id]);
    $players_raw = $stmt_users->fetchAll(PDO::FETCH_ASSOC);

    // Map players
    $p_map = [];
    foreach($players_raw as $p) $p_map[$p['ID_Users']] = $p;

    $zzzAvatarIds = [];
    foreach ($players_raw as $p) {
        if (!empty($p['Avatar'])) {
            $zzzAvatarIds[] = (int)$p['Avatar'];
        }
    }
    $zzzAvatarMap = cyberrush_avatar_src_map_by_ids($pdo, $zzzAvatarIds);
    
    // Default values
    $def_p = ['ID_Users'=>0, 'Pseudo'=>'Joueur', 'Avatar'=>null];
    $current_player = $p_map[$user_id] ?? $def_p;
    $zzz_current_avatar_src = !empty($current_player['Avatar'])
        ? cyberrush_avatar_src_lookup($zzzAvatarMap, $current_player['Avatar'])
        : 'https://placehold.co/100x100/333/fff?text=U';
    $opponent_player = $p_map[$opponent_id] ?? $def_p;

    // Initialize Elixir
    if (!isset($_SESSION['game_data'][$game_id])) {
        $_SESSION['game_data'][$game_id] = [
            'elixir' => 5, 
            'max_elixir' => 999, 
            'elixir_regen_rate' => 2,
            'tower_cost' => 10, 
            'last_update_timestamp' => time()
        ];
    }
    $game_data = &$_SESSION['game_data'][$game_id];
    $time_elapsed = time() - $game_data['last_update_timestamp'];
    if ($time_elapsed > 0) {
        $add = floor($time_elapsed * $game_data['elixir_regen_rate']);
        $game_data['elixir'] = min($game_data['max_elixir'], $game_data['elixir'] + $add);
        $game_data['last_update_timestamp'] = time();
    }

    // --- 1. LOAD GRIDS ---
    
    // A. Player Grid
    $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
    $stmt_grid->execute([$user_id, $game_id]);
    $grid_json = $stmt_grid->fetchColumn();
    $grid_state = $grid_json ? json_decode($grid_json, true) : array_fill(0, 32, null);

    if (!$grid_json) {
        $stmt_ins = $pdo->prepare("INSERT INTO player_grids (ID_Users, ID_Game, Grid_State) VALUES (?, ?, ?)");
        $stmt_ins->execute([$user_id, $game_id, json_encode(array_fill(0, 32, null))]);
    }

    // B. Opponent Grid
    $stmt_opp_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
    $stmt_opp_grid->execute([$opponent_id, $game_id]);
    $opp_grid_json = $stmt_opp_grid->fetchColumn();
    $opp_grid_state = $opp_grid_json ? json_decode($opp_grid_json, true) : array_fill(0, 32, null);

    // --- 2. FETCH IMAGES ---
    $display_grid = array_fill(0, 32, null);     // For you
    $opp_display_grid = array_fill(0, 32, null); // For opponent

    $all_unit_ids = array_unique(array_merge(
        array_filter($grid_state),     
        array_filter($opp_grid_state)  
    ));

    if (!empty($all_unit_ids)) {
        $ph = implode(',', array_fill(0, count($all_unit_ids), '?'));
        $stmt_u = $pdo->prepare("SELECT ID_Unit, Image_Path FROM units WHERE ID_Unit IN ($ph)");
        $stmt_u->execute(array_values($all_unit_ids));
        $u_infos = $stmt_u->fetchAll(PDO::FETCH_KEY_PAIR);

        foreach ($grid_state as $k => $uid) {
            if ($uid && isset($u_infos[$uid])) $display_grid[$k] = ['image' => $u_infos[$uid]];
        }
        foreach ($opp_grid_state as $k => $uid) {
            if ($uid && isset($u_infos[$uid])) $opp_display_grid[$k] = ['image' => $u_infos[$uid]];
        }
    }

    // Deck
    $stmt_d = $pdo->prepare("
        SELECT u.Name, u.Image_Path, pu.Level 
        FROM user_deck ud 
        JOIN units u ON ud.ID_Unit = u.ID_Unit 
        JOIN player_units pu ON ud.ID_Users = pu.ID_Users AND ud.ID_Unit = pu.ID_Unit 
        WHERE ud.ID_Users = ?
    ");
    $stmt_d->execute([$user_id]);
    $deck = $stmt_d->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) { die("Database Error: " . $e->getMessage()); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberRush - Partie</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { margin: 0; font-family: Arial, sans-serif; background: #1e1e2d; color: #fff; overflow: hidden; display: flex; height: 100vh; }
        
        .left-panel { width: 250px; background: rgba(42, 42, 62, 0.95); padding: 20px; display: flex; flex-direction: column; gap: 20px; border-right: 2px solid #004466; box-sizing: border-box; }
        .arena-panel { flex-grow: 1; position: relative; display: flex; flex-direction: column; }
        
        .deck-container { display: flex; flex-direction: column; gap: 10px; align-items: center; padding: 10px; background: rgba(0,0,0,0.3); border-radius: 10px; overflow-y: auto; flex-grow: 1; }
        .deck-card { width: 60px; height: 80px; background: #3c3c5a; border: 1px solid #00ff7f; border-radius: 5px; text-align: center; position: relative; cursor: grab; flex-shrink: 0; }
        .deck-card img { width: 50px; height: 50px; object-fit: cover; margin-top: 5px; }
        .deck-card-level { position: absolute; top: 2px; left: 2px; font-size: 0.7em; background: rgba(0,0,0,0.7); padding: 1px 3px; border-radius: 3px; color: #ffcc00; }
        
        .player-stats { background: rgba(0,0,0,0.3); padding: 15px; border-radius: 10px; display: flex; flex-direction: column; gap: 15px; }
        .player-info { display: flex; align-items: center; gap: 10px; }
        .player-info img { width: 40px; height: 40px; border-radius: 50%; }
        .hp-display { font-weight: bold; color: #ff4d4d; font-size: 1.1em; }

        .elixir-container { text-align: center; }
        .elixir-value { font-size: 1.5em; font-weight: bold; color: #d66dff; }
        .elixir-bar { width: 100%; height: 8px; background-color: #1a1a2e; border-radius: 4px; overflow: hidden; margin-top: 5px; border: 1px solid #b300ff; }
        .elixir-fill { height: 100%; background: #d66dff; width: 0%; transition: width 0.2s linear; }

        .game-board { flex-grow: 1; position: relative; display: flex; flex-direction: column; justify-content: center; align-items: center; background: #1a1a2e; padding: 20px; }
        
        .central-bar { width: 675px; height: 10px; background: linear-gradient(90deg, #e74c3c, #c0392b); border-radius: 5px; box-shadow: 0 0 10px #e74c3c; margin: 15px 0; }

        .grid { display: grid; grid-template-columns: repeat(8, 80px); grid-template-rows: repeat(4, 80px); gap: 5px; background: rgba(0, 68, 102, 0.3); border: 2px solid #004466; padding: 5px; border-radius: 10px; position: relative; }
        .opponent-grid { transform: rotate(180deg); opacity: 0.8; }
        .cell { width: 80px; height: 80px; background-color: rgba(0, 128, 128, 0.15); border: 1px dashed rgba(0, 255, 127, 0.3); border-radius: 5px; background-size: cover; background-position: center; transition: all 0.2s; }
        
        /* Drag & Drop Styles */
        .cell.draggable { cursor: grab; }
        .cell.dragging { opacity: 0.5; border: 2px solid yellow; }
        .cell.drag-over { background-color: rgba(255, 255, 255, 0.3); border: 2px dashed #fff; }

        #enemy-paths-and-enemies { position: absolute; width: 675px; height: 335px; top: 0; left: 0; pointer-events: none; z-index: 50; }
        .enemy-container { position: absolute; width: 80px; height: 80px; transform: translate(-50%, -50%); display: flex; align-items: center; justify-content: center; flex-direction: column; transition: left 1s linear, top 1s linear; z-index: 100; }
        .enemy { width: 50px; height: 50px; background-size: cover; border-radius: 50%; border: 2px solid red; box-shadow: 0 0 5px red; }
        .enemy-hp-bar { width: 60%; height: 4px; background: #333; margin-bottom: 2px; }
        .enemy-hp-fill { height: 100%; background: limegreen; width: 100%; transition: width 0.2s; }

        .bottom-controls { height: 120px; background: rgba(42, 42, 62, 0.95); border-top: 2px solid #004466; display: flex; justify-content: center; align-items: center; gap: 20px; }
        .generate-button { background: linear-gradient(180deg, #ffc900, #ff9900); color: #3d2a00; font-size: 1.5em; font-weight: bold; padding: 15px 40px; border-radius: 15px; border: 2px solid #fff; cursor: pointer; }
        .generate-button:disabled { background: #666; opacity: 0.7; }
        
        #vote-modal { display: none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #2a2a3e; padding: 30px; border: 3px solid #ffcc00; z-index: 200; text-align: center; }
        #vote-modal button { margin: 10px; padding: 10px 20px; }

        /* --- CSS ANIMATIONS DE COMBAT --- */
        .projectile {
            position: absolute;
            width: 4px;
            height: 4px;
            background: #00ffff; /* Cyan Néon */
            border-radius: 50%;
            box-shadow: 0 0 5px #00ffff, 0 0 10px #fff;
            pointer-events: none;
            z-index: 200;
            transition: all 0.2s linear; /* Vitesse du tir */
        }

        .impact-flash {
            animation: flashHit 0.2s ease-out;
        }

        @keyframes flashHit {
            0% { filter: brightness(5) sepia(1) hue-rotate(-50deg) saturate(5); transform: scale(1.2); }
            100% { filter: none; transform: scale(1); }
        }

        /* --- CSS AURA DORÉE (FUSION) --- */
        .golden-aura {
            position: relative;
        }
        .golden-aura::after {
            content: '';
            position: absolute;
            top: -5px; left: -5px; right: -5px; bottom: -5px;
            border-radius: 10px;
            box-shadow: 0 0 15px 5px #ffd700, inset 0 0 15px 5px #ffd700;
            opacity: 0;
            animation: auraPulse 2s ease-out infinite;
            pointer-events: none;
            z-index: 10;
        }

        @keyframes auraPulse {
            0% { opacity: 0.6; transform: scale(1); }
            50% { opacity: 1; transform: scale(1.05); box-shadow: 0 0 25px 10px #ffd700, inset 0 0 25px 10px #ffd700; }
            100% { opacity: 0.6; transform: scale(1); }
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <div class="left-panel">
        <div class="player-stats">
            <div class="player-info">
                <img src="<?= htmlspecialchars($zzz_current_avatar_src) ?>" alt="Avatar">
                <div>
                    <div><?= htmlspecialchars($current_player['Pseudo']) ?></div>
                    <div class="hp-display" id="player-hp">HP: <?= $game['Player1_ID'] == $user_id ? $game['Player1_HP'] : $game['Player2_HP'] ?>/5</div>
                </div>
            </div>
            <div class="elixir-container">
                <div>ÉLIXIR</div>
                <div id="elixir-counter" class="elixir-value"></div>
                <div class="elixir-bar"><div id="elixir-fill" class="elixir-fill"></div></div>
            </div>
        </div>
        <div class="deck-container">
            <?php foreach($deck as $card): ?>
                <div class="deck-card">
                    <span class="deck-card-level">Niv. <?= $card['Level'] ?></span>
                    <img src="<?= htmlspecialchars($card['Image_Path']) ?>">
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="arena-panel">
        <div class="game-board">
            
            <div class="grid opponent-grid">
                <?php for($i=0;$i<32;$i++):?>
                    <div class="cell" 
                         style="<?php if (isset($opp_display_grid[$i])) echo "background-image: url('".htmlspecialchars($opp_display_grid[$i]['image'])."'); transform: rotate(180deg);"; ?>">
                    </div>
                <?php endfor;?>
            </div>
            
            <div class="central-bar"></div>
            
            <div style="position: relative;">
                <div class="grid player-grid" id="player-grid">
                    <?php for($i=0;$i<32;$i++):?>
                        <div class="cell" 
                             data-cell-id="<?= $i ?>" 
                             draggable="<?= isset($display_grid[$i]) ? 'true' : 'false' ?>"
                             style="<?php if (isset($display_grid[$i])) echo "background-image: url('".htmlspecialchars($display_grid[$i]['image'])."');"; ?>">
                        </div>
                    <?php endfor;?>
                </div>
                <div id="enemy-paths-and-enemies"></div>
            </div>
        </div>

        <div class="bottom-controls">
            <div style="color: #00ff7f; text-align:center;">
                Vague <span id="wave-number">0</span><br>
                <span id="wave-timer">--</span>s
            </div>
            
            <button id="generate-tower-btn" class="generate-button">
                Générer (<span id="tower-cost"><?= $game_data['tower_cost'] ?></span>)
            </button>

            <a href="game_vr.php?game_id=<?= $game_id ?>" style="background:#7f00ff; color:white; padding:10px; border-radius:5px; text-decoration:none; font-weight:bold; display:flex; align-items:center; gap:5px; border:2px solid #a366ff;">
                🥽 VR
            </a>
            
            <button onclick="startEndGameVote()" style="background:#e74c3c; color:white; padding:10px 20px; border-radius:5px; border:2px solid #ff9999; cursor:pointer; font-weight:bold; display:flex; align-items:center; gap:5px;">
                🏳️ Se rendre
            </button>
        </div>
    </div>

    <div id="vote-modal">
        <p id="vote-message">Fin de partie proposée.</p>
        <button onclick="sendEndGameVote(true)">Oui</button>
        <button onclick="sendEndGameVote(false)">Non</button>
    </div>

<script>
    const gameId = <?= $game_id ?>;
    const currentUserId = <?= $user_id ?>;
    let elixir = <?= $game_data['elixir'] ?>;
    const maxElixir = <?= $game_data['max_elixir'] ?>;
    const elixirRegenRate = <?= $game_data['elixir_regen_rate'] ?>;
    let lastLocalTick = Date.now();
    let gameInProgress = true;
    let enemiesOnScreen = {};

    function getGridCoordinates(row, col) {
        const offset = 5; const cellSize = 80; const gap = 5;
        const x = offset + (col * (cellSize + gap)) + (cellSize / 2);
        const y = offset + (row * (cellSize + gap)) + (cellSize / 2);
        return { x, y };
    }

    function updateElixirDisplay() {
        if(!gameInProgress) return;
        document.getElementById('elixir-counter').textContent = Math.floor(elixir) + " / " + maxElixir;
        document.getElementById('elixir-fill').style.width = (elixir/maxElixir*100) + "%";
        document.getElementById('generate-tower-btn').disabled = elixir < parseInt(document.getElementById('tower-cost').innerText);
    }

    function regenerateElixir() {
        if(!gameInProgress) return;
        const now = Date.now();
        const delta = (now - lastLocalTick) / 1000;
        lastLocalTick = now;
        if(elixir < maxElixir) {
            elixir += delta * elixirRegenRate;
            if(elixir > maxElixir) elixir = maxElixir;
            updateElixirDisplay();
        }
    }

    function spawnEnemy(data) {
        const div = document.createElement('div');
        div.className = 'enemy-container';
        div.dataset.id = data.ID_GameEnemy;
        const pos = getGridCoordinates(data.Current_Path_Step_Row, data.Current_Path_Step_Col);
        div.style.left = pos.x + 'px';
        div.style.top = pos.y + 'px';
        div.innerHTML = `<div class="enemy-hp-bar"><div class="enemy-hp-fill"></div></div><div class="enemy" style="background-image: url('${data.Image_Path}')"></div>`;
        document.getElementById('enemy-paths-and-enemies').appendChild(div);
        enemiesOnScreen[data.ID_GameEnemy] = { el: div, data: data };
    }

    function updateEnemies(list) {
        for(let id in enemiesOnScreen) {
            if(!list.find(e => e.ID_GameEnemy == id)) {
                enemiesOnScreen[id].el.remove();
                delete enemiesOnScreen[id];
            }
        }
        list.forEach(e => {
            if(enemiesOnScreen[e.ID_GameEnemy]) {
                const obj = enemiesOnScreen[e.ID_GameEnemy];
                const pos = getGridCoordinates(e.Current_Path_Step_Row, e.Current_Path_Step_Col);
                obj.el.style.left = pos.x + 'px';
                obj.el.style.top = pos.y + 'px';
                obj.el.querySelector('.enemy-hp-fill').style.width = (e.Current_HP / e.Max_HP * 100) + '%';
            } else {
                spawnEnemy(e);
            }
        });
    }

    // --- DRAG & DROP LOGIC ---
    let draggedCellId = null;

    function initDragAndDrop() {
        const cells = document.querySelectorAll('.player-grid .cell');
        cells.forEach(cell => {
            // Remove old listeners to prevent duplicates if called multiple times
            cell.removeEventListener('dragstart', handleDragStart);
            cell.removeEventListener('dragover', handleDragOver);
            cell.removeEventListener('drop', handleDrop);
            cell.removeEventListener('dragend', handleDragEnd);
            cell.removeEventListener('dragleave', handleDragLeave);

            // Add listeners
            cell.addEventListener('dragstart', handleDragStart);
            cell.addEventListener('dragover', handleDragOver);
            cell.addEventListener('drop', handleDrop);
            cell.addEventListener('dragend', handleDragEnd);
            cell.addEventListener('dragleave', handleDragLeave);
        });
    }

    function handleDragStart(e) {
        if (!e.target.style.backgroundImage || e.target.style.backgroundImage === 'none') {
            e.preventDefault(); return;
        }
        draggedCellId = e.target.dataset.cellId;
        e.target.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
    }

    function handleDragOver(e) {
        e.preventDefault(); 
        if (e.target.dataset.cellId !== draggedCellId) {
            e.target.classList.add('drag-over');
        }
        return false;
    }

    function handleDragLeave(e) {
        e.target.classList.remove('drag-over');
    }

    function handleDragEnd(e) {
        e.target.classList.remove('dragging');
        document.querySelectorAll('.cell').forEach(c => c.classList.remove('drag-over'));
    }

    async function handleDrop(e) {
        e.preventDefault(); 
        const targetCell = e.target;
        const targetId = targetCell.dataset.cellId;

        if (draggedCellId && draggedCellId !== targetId) {
            try {
                const res = await fetch('game_actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'move_merge',
                        game_id: gameId,
                        from: draggedCellId,
                        to: targetId
                    })
                });
                const data = await res.json();

                if (data.success) {
                    const sourceCell = document.querySelector(`.cell[data-cell-id="${draggedCellId}"]`);
                    const destCell = document.querySelector(`.cell[data-cell-id="${targetId}"]`);

                    if (data.is_merge) {
                        destCell.style.backgroundImage = `url('${data.new_image}')`;
                        sourceCell.style.backgroundImage = 'none';
                        sourceCell.draggable = false;
                        
                        // Effet Doré
                        destCell.classList.add('golden-aura');
                        setTimeout(() => destCell.classList.remove('golden-aura'), 2000);
                    } else {
                        // Swap
                        const tempBg = destCell.style.backgroundImage;
                        destCell.style.backgroundImage = sourceCell.style.backgroundImage;
                        sourceCell.style.backgroundImage = tempBg;
                        
                        destCell.draggable = true;
                        sourceCell.draggable = (tempBg && tempBg !== 'none');
                    }
                } else {
                    console.log("Move failed:", data.message);
                }
            } catch (err) { console.error(err); }
        }
    }

    // --- ANIMATIONS COMBAT ---
    
    function getNearestTower(enemyRect) {
        const towers = document.querySelectorAll('.player-grid .cell');
        let nearest = null;
        let minDist = Infinity;
        
        const ex = enemyRect.left + enemyRect.width/2;
        const ey = enemyRect.top + enemyRect.height/2;

        towers.forEach(cell => {
            if(cell.style.backgroundImage && cell.style.backgroundImage !== 'none') {
                const rect = cell.getBoundingClientRect();
                const tx = rect.left + rect.width/2;
                const ty = rect.top + rect.height/2;
                
                const dist = Math.hypot(ex - tx, ey - ty);
                
                if(dist < 250 && dist < minDist) {
                    minDist = dist;
                    nearest = { x: tx, y: ty };
                }
            }
        });
        return nearest;
    }

    function createProjectile(startX, startY, endX, endY) {
        const p = document.createElement('div');
        p.className = 'projectile';
        p.style.left = startX + 'px';
        p.style.top = startY + 'px';
        document.body.appendChild(p);

        requestAnimationFrame(() => {
            p.style.left = endX + 'px';
            p.style.top = endY + 'px';
        });

        setTimeout(() => p.remove(), 200);
    }

    async function fetchEnemies() {
        if(!gameInProgress) return;
        try {
            const res = await fetch('enemy_actions.php', { method:'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({action:'get_enemies_state', game_id: gameId}) });
            const data = await res.json();
            if(data.success) {
                document.getElementById('wave-number').textContent = data.wave_number;
                document.getElementById('wave-timer').textContent = Math.floor(data.time_to_next_wave);
                updateEnemies(data.enemies);
            }
        } catch(e) {}
    }

    async function combatLoop() {
        if(!gameInProgress) return;
        try {
            const fd = new FormData(); fd.append('game_id', gameId);
            const res = await fetch('game_combat_handler.php', {method:'POST', body:fd});
            const data = await res.json();
            
            if(data.success && data.actions) {
                data.actions.forEach(act => {
                    if(act.type === 'death') {
                        elixir += 5; 
                        if(elixir > maxElixir) elixir = maxElixir;
                        updateElixirDisplay();
                    }
                    
                    if((act.type === 'damage' || act.type === 'death') && enemiesOnScreen[act.enemy_id]) {
                        const enemyEl = enemiesOnScreen[act.enemy_id].el;
                        const enemySprite = enemyEl.querySelector('.enemy');
                        
                        enemySprite.classList.remove('impact-flash');
                        void enemySprite.offsetWidth; 
                        enemySprite.classList.add('impact-flash');

                        const enemyRect = enemyEl.getBoundingClientRect();
                        const source = getNearestTower(enemyRect);
                        
                        if(source) {
                            createProjectile(
                                source.x, source.y, 
                                enemyRect.left + 40, enemyRect.top + 40
                            );
                        }
                    }
                });
            }
        } catch(e) {}
    }

    async function gameStatus() {
        if(!gameInProgress) return;
        try {
            const res = await fetch('game_status.php?game_id='+gameId);
            const data = await res.json();
            
            if(data.success) {
                if (data.opponent_grid) {
                    const opponentGridDiv = document.querySelector('.opponent-grid');
                    const cells = opponentGridDiv.children;
                    data.opponent_grid.forEach((imagePath, index) => {
                        if (cells[index]) {
                            if (imagePath) {
                                cells[index].style.backgroundImage = `url('${imagePath}')`;
                                cells[index].style.backgroundSize = 'cover';
                                cells[index].style.transform = 'rotate(180deg)'; 
                            } else {
                                cells[index].style.backgroundImage = 'none';
                            }
                        }
                    });
                }

                if(data.status === 'Finished') {
                    gameInProgress = false;
                    alert(data.message || "Partie terminée !");
                    window.location.href = 'game_summary.php?game_id='+gameId;
                }
                
                if (data.vote_status === 'proposed_by_opponent') {
                    const modal = document.getElementById('vote-modal');
                    if (modal.style.display !== 'flex') {
                        document.getElementById('vote-message').innerText = "L'adversaire veut abandonner. Acceptez-vous ?";
                        modal.style.display = 'flex';
                    }
                }
            }
        } catch(e) { console.error(e); }
    }

    // --- GENERATE ---
    document.getElementById('generate-tower-btn').addEventListener('click', async () => {
        const cost = parseInt(document.getElementById('tower-cost').innerText);
        if(elixir < cost) return;
        elixir -= cost;
        updateElixirDisplay();
        
        const res = await fetch('game_actions.php', { method:'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({action:'generate_tower', game_id: gameId}) });
        const data = await res.json();
        
        if(data.success) {
            const cell = document.querySelector(`.cell[data-cell-id="${data.cell_index}"]`);
            if(cell) {
                cell.style.backgroundImage = `url('${data.tower_image}')`;
                cell.draggable = true; // IMPORTANT: Enable dragging for new towers
            }
            document.getElementById('tower-cost').innerText = data.next_cost;
            elixir = data.current_elixir;
        } else {
            elixir += cost; 
            alert(data.message);
        }
    });

    setInterval(regenerateElixir, 100);
    setInterval(fetchEnemies, 1000);
    setInterval(combatLoop, 500);
    setInterval(gameStatus, 2000);

    // Initialise Drag and Drop
    initDragAndDrop();

    // --- VOTE FUNCTIONS ---
    function startEndGameVote() { 
        if (!confirm("Voulez-vous vraiment déclarer forfait ?")) return;
        
        fetch('vote_end_game.php', {
            method: 'POST', 
            headers: { 'Content-Type': 'application/json' }, 
            body: JSON.stringify({ action: 'propose', game_id: gameId })
        })
        .then(r => r.json())
        .then(data => { 
            if(data.success) {
                alert("Demande envoyée ! Attente de l'adversaire...");
            } else {
                alert("Erreur: " + data.message);
            }
        })
        .catch(err => {
            console.error("Erreur Fetch:", err);
            alert("Erreur de communication avec le serveur.");
        });
    }

    function sendEndGameVote(accept) { 
        document.getElementById('vote-modal').style.display = 'none';
        
        fetch('vote_end_game.php', {
            method: 'POST', 
            headers: { 'Content-Type': 'application/json' }, 
            body: JSON.stringify({ action: 'vote', game_id: gameId, vote: accept ? 'yes' : 'no' })
        })
        .then(r => r.json())
        .then(data => { 
            if(!data.success) alert("Erreur: " + data.message);
        })
        .catch(err => console.error("Erreur Fetch:", err));
    }
</script>
</body>
</html>