<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];
$game_id = isset($_GET['game_id']) ? intval($_GET['game_id']) : 0;
if (!$game_id) { die("Erreur : Aucune partie spécifiée."); }

try {
    // 1. Infos Partie
    $stmt_game = $pdo->prepare("SELECT * FROM game_sessions WHERE ID_Game = ?");
    $stmt_game->execute([$game_id]);
    $game = $stmt_game->fetch(PDO::FETCH_ASSOC);
    $opponent_id = ($game['Player1_ID'] == $user_id) ? $game['Player2_ID'] : $game['Player1_ID'];

    // 2. Data & Elixir
    if (!isset($_SESSION['game_data'][$game_id])) {
        $_SESSION['game_data'][$game_id] = [
            'elixir' => 5, 'max_elixir' => 999, 'elixir_regen_rate' => 2, 'tower_cost' => 10, 'last_update_timestamp' => time()
        ];
    }
    $game_data = &$_SESSION['game_data'][$game_id];
    
    $current_time = time();
    $last_update = $game_data['last_update_timestamp'] ?? $current_time;
    $time_elapsed = $current_time - $last_update;
    if ($time_elapsed > 0) {
        $add = floor($time_elapsed * $game_data['elixir_regen_rate']);
        $game_data['elixir'] = min($game_data['max_elixir'], $game_data['elixir'] + $add);
        $game_data['last_update_timestamp'] = $current_time;
    }

    // 3. Deck
    $stmt_deck = $pdo->prepare("SELECT u.Image_Path FROM user_deck ud JOIN units u ON ud.ID_Unit = u.ID_Unit WHERE ud.ID_Users = ?");
    $stmt_deck->execute([$user_id]);
    $deck = $stmt_deck->fetchAll(PDO::FETCH_ASSOC);

    // --- FONCTION CHARGEMENT GRILLE ---
    function loadVRGrid($pdo, $uid, $gid) {
        $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
        $stmt_grid->execute([$uid, $gid]);
        $grid_json = $stmt_grid->fetchColumn();
        $grid_state = $grid_json ? json_decode($grid_json, true) : array_fill(0, 32, null);
        $display_grid = array_fill(0, 32, null);
        $unit_ids = [];
        foreach($grid_state as $cell) {
            if(is_array($cell)) $unit_ids[] = $cell['id'] ?? null;
            elseif($cell) $unit_ids[] = $cell;
        }
        $unit_ids = array_filter(array_unique($unit_ids));
        if (!empty($unit_ids)) {
            $ph = implode(',', array_fill(0, count($unit_ids), '?'));
            $stmt_u = $pdo->prepare("SELECT ID_Unit, Image_Path FROM units WHERE ID_Unit IN ($ph)");
            $stmt_u->execute(array_values($unit_ids));
            $u_infos = $stmt_u->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($grid_state as $k => $val) {
                $uid = is_array($val) ? ($val['id'] ?? null) : $val;
                $lvl = is_array($val) ? ($val['level'] ?? 1) : 1;
                if ($uid && isset($u_infos[$uid])) {
                    $display_grid[$k] = ['image' => $u_infos[$uid], 'level' => $lvl];
                }
            }
        }
        return $display_grid;
    }

    $my_grid = loadVRGrid($pdo, $user_id, $game_id);
    $opp_grid = loadVRGrid($pdo, $opponent_id, $game_id);

} catch (Exception $e) { die("Erreur BDD: " . $e->getMessage()); }
?>

<!DOCTYPE html>
<html>
<head>
    <title>CyberRush VR - Final V9</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <script src="https://aframe.io/releases/1.5.0/aframe.min.js"></script>
    <script src="https://unpkg.com/aframe-environment-component@1.3.3/dist/aframe-environment-component.min.js"></script>
    
    <script>
        // === 1. AUDIO UNLOCKER INTELLIGENT (Fix Reset Musique) ===
        let audioUnlocked = false; // Drapeau pour savoir si c'est déjà fait

        function unlockAudio() {
            if (audioUnlocked) return; // Si déjà débloqué, on ne fait RIEN (évite le reset)

            const context = AFRAME.scenes[0].audioListener.context;
            if (context.state === 'suspended') {
                context.resume().then(() => {
                    console.log('🔊 Audio Débloqué');
                    const ambient = document.querySelector('#ambient-entity');
                    // On ne lance playSound que si ça ne joue pas déjà
                    if(ambient && ambient.components.sound && !ambient.components.sound.isPlaying) {
                        ambient.components.sound.playSound();
                    }
                    audioUnlocked = true; // C'est fait, on ne repassera plus ici
                });
            } else {
                audioUnlocked = true;
            }
        }
        // On écoute les interactions
        ['click', 'touchstart', 'keydown', 'mousedown', 'enter-vr'].forEach(evt => {
            document.addEventListener(evt, unlockAudio);
        });


        AFRAME.registerComponent('auto-remove', {
            init: function () { setTimeout(() => { if(this.el.parentNode) this.el.parentNode.removeChild(this.el); }, 300); }
        });

        // Explosion
        AFRAME.registerComponent('particle-explosion', {
            schema: { color: {type: 'color', default: '#FFF'} },
            init: function() {
                const soundEl = document.querySelector('#snd-explosion');
                if(soundEl && soundEl.readyState >= 2) { 
                    this.el.setAttribute('sound', 'src: #snd-explosion; poolSize: 5; autoplay: true; volume: 0.5');
                }
                for(let i=0; i<8; i++) {
                    const p = document.createElement('a-box');
                    p.setAttribute('width', '0.05'); p.setAttribute('height', '0.05'); p.setAttribute('depth', '0.05');
                    p.setAttribute('color', this.data.color);
                    p.setAttribute('material', 'emissive: '+this.data.color+'; emissiveIntensity: 2');
                    const dir = {x: (Math.random()-0.5), y: (Math.random()-0.5), z: (Math.random()-0.5)};
                    p.setAttribute('animation', `property: position; to: ${dir.x} ${dir.y} ${dir.z}; dur: 300; easing: easeOutQuad`);
                    p.setAttribute('animation__scale', `property: scale; to: 0 0 0; dur: 300; easing: easeOutQuad`);
                    this.el.appendChild(p);
                }
                setTimeout(() => { if(this.el.parentNode) this.el.parentNode.removeChild(this.el); }, 500);
            }
        });

        // Manipulation Plateau
        AFRAME.registerComponent('move-parent', {
            init: function () {
                this.isDragging = false;
                this.controller = null;
                this.offset = new THREE.Vector3(); 
                this.el.addEventListener('mousedown', (e) => {
                    this.isDragging = true;
                    this.controller = e.detail.cursorEl; 
                    this.el.setAttribute('material', 'emissiveIntensity', 1.0); 
                    if(this.el.parentEl) {
                        const handPos = new THREE.Vector3();
                        this.controller.object3D.getWorldPosition(handPos);
                        const parentPos = this.el.parentEl.object3D.position;
                        this.offset.subVectors(parentPos, handPos);
                    }
                });
                this.el.addEventListener('mouseup', () => {
                    this.isDragging = false;
                    this.controller = null;
                    this.el.setAttribute('material', 'emissiveIntensity', 0.2);
                });
            },
            tick: function () {
                if (this.isDragging && this.controller && this.el.parentEl) {
                    const handPos = new THREE.Vector3();
                    this.controller.object3D.getWorldPosition(handPos);
                    const handRot = this.controller.object3D.rotation;
                    const newPos = new THREE.Vector3().addVectors(handPos, this.offset);
                    this.el.parentEl.object3D.position.copy(newPos);
                    this.el.parentEl.object3D.rotation.y = handRot.y; 
                }
            }
        });

        // --- ORAGE REPARÉ (Volume 15%) ---
        AFRAME.registerComponent('lightning-system', {
            init: function() {
                this.timer = 0;
                this.nextStrike = 3000;
            },
            tick: function(time, timeDelta) {
                this.timer += timeDelta;
                if(this.timer > this.nextStrike) {
                    this.spawnBolt();
                    this.timer = 0;
                    this.nextStrike = Math.random() * 5000 + 2000;
                }
            },
            spawnBolt: function() {
                const scene = this.el.sceneEl;
                
                // 1. SON DYNAMIQUE (Volume 0.15)
                const sfx = document.createElement('a-entity');
                sfx.setAttribute('sound', 'src: #snd-thunder; autoplay: true; volume: 0.15; positional: false'); 
                scene.appendChild(sfx);
                setTimeout(() => { if(sfx.parentNode) sfx.parentNode.removeChild(sfx); }, 5000);

                // 2. VISUELS
                const angle = Math.random() * Math.PI * 2;
                const dist = 40 + Math.random() * 20;
                const x = Math.cos(angle) * dist;
                const z = Math.sin(angle) * dist;

                const flash = document.createElement('a-entity');
                flash.setAttribute('light', 'type: ambient; color: #fff; intensity: 1.5');
                scene.appendChild(flash);
                setTimeout(() => { flash.setAttribute('light', 'intensity: 0'); setTimeout(() => scene.removeChild(flash), 100); }, 100);

                const bolt = document.createElement('a-entity');
                const points = [];
                let currY = 40; let currX = x; let currZ = z;
                while(currY > 0) {
                    points.push(`${currX} ${currY} ${currZ}`);
                    currY -= (Math.random() * 5 + 2); currX += (Math.random() * 2 - 1); currZ += (Math.random() * 2 - 1);
                }
                points.push(`${currX} 0 ${currZ}`);
                bolt.setAttribute('line', `start: ${x} 40 ${z}; path: ${points.join(',')}; color: #FFF; opacity: 1`);
                scene.appendChild(bolt);
                setTimeout(() => { if(bolt.parentNode) bolt.parentNode.removeChild(bolt); }, 150);
            }
        });

        // Ville
        AFRAME.registerComponent('cyber-city', {
            init: function() {
                const colors = ['#00d2ff', '#ff007f', '#7f00ff'];
                for(let i=0; i<20; i++) {
                    const angle = (Math.PI * 2 * i) / 20; const dist = 25 + Math.random() * 10;
                    const x = Math.cos(angle) * dist; const z = Math.sin(angle) * dist;
                    const h = 10 + Math.random() * 20; const w = 2 + Math.random() * 3;
                    const b = document.createElement('a-box');
                    b.setAttribute('position', `${x} ${h/2 - 5} ${z}`);
                    b.setAttribute('width', w); b.setAttribute('depth', w); b.setAttribute('height', h);
                    const c = colors[Math.floor(Math.random() * colors.length)];
                    b.setAttribute('material', `color: #050510; metalness: 0.8; roughness: 0.2; emissive: ${c}; emissiveIntensity: 0.2`);
                    this.el.appendChild(b);
                }
            }
        });
    </script>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>

    <a-scene webxr="optionalFeatures: hit-test, local-floor" renderer="antialias: true; colorManagement: true;">
        
        <a-assets timeout="10000">
            <?php foreach($deck as $index => $card): ?>
                <img id="card-tex-<?= $index ?>" src="<?= $card['Image_Path'] ?>">
            <?php endforeach; ?>
            
            <audio id="snd-ambient" src="assets/sounds/ambient.mp3" preload="auto" loop="true"></audio>
            <audio id="snd-laser" src="assets/sounds/laser.mp3" preload="auto"></audio>
            <audio id="snd-explosion" src="assets/sounds/explosion.mp3" preload="auto"></audio>
            <audio id="snd-thunder" src="assets/sounds/thunder.mp3" preload="auto"></audio>
        </a-assets>

        <a-entity id="ambient-entity" sound="src: #snd-ambient; autoplay: true; loop: true; volume: 0.3; positional: false"></a-entity>
        
        <a-entity environment="preset: tron; skyColor: #050510; horizonColor: #2a003e; groundColor: #000; fog: 0.8;"></a-entity>
        <a-entity lightning-system></a-entity>
        <a-entity cyber-city></a-entity>
        
        <a-entity light="type: ambient; color: #111; intensity: 0.6"></a-entity>
        <a-entity light="type: directional; color: #0055ff; intensity: 0.5" position="-5 10 -5"></a-entity>

        <a-entity id="rig" position="0 0 0">
            <a-camera position="0 1.6 0" look-controls="pointerLockEnabled: false">
                <a-cursor color="cyan" fuse="false"></a-cursor>
            </a-camera>
            <a-entity id="leftHand" oculus-touch-controls="hand: left">
                <a-entity position="0 0.05 0.05" rotation="-90 90 0" scale="0.1 0.1 0.1">
                    <a-plane width="3.5" height="6" color="#1a1a2e" opacity="0.9" material="shader: flat; transparent: true; border: 2px solid #00d2ff"></a-plane>
                    <a-text value="CyberRush" position="0 2.6 0.01" align="center" color="#00d2ff" width="10"></a-text>
                    <a-text id="vr-hp" value="HP: <?= $game['Player1_HP'] ?>/5" position="-1.4 2.0 0.01" color="#ff4d4d" width="8"></a-text>
                    <a-text value="ELIXIR" position="1.4 2.0 0.01" align="right" color="#d66dff" width="6"></a-text>
                    <a-text id="vr-elixir" value="<?= floor($game_data['elixir']) ?>" position="1.4 1.5 0.01" align="right" scale="2.5 2.5 2.5" color="#fff"></a-text>
                    <a-text value="VAGUE" position="0 0.8 0.01" align="center" color="#ffcc00" width="6"></a-text>
                    <a-text id="vr-wave" value="<?= $game['Wave'] ?? 0 ?>" position="0 0.3 0.01" align="center" scale="2 2 2" color="#fff"></a-text>
                    <a-entity position="0 -1.2 0.05">
                        <a-box id="btn-generate-vr" class="clickable" width="2.5" height="0.8" depth="0.1" color="#ff9900" material="emissive: #ff9900; emissiveIntensity: 0.3" animation__click="property: scale; from: 0.9 0.9 0.9; to: 1 1 1; startEvents: click; dur: 100"></a-box>
                        <a-text value="GENERER" align="center" position="0 0 0.06" color="#000" scale="1.2 1.2 1.2"></a-text>
                        <a-text id="vr-cost" value="(<?= $game_data['tower_cost'] ?>)" align="center" position="0 -0.5 0.06" scale="0.8 0.8 0.8" color="#000"></a-text>
                    </a-entity>
                    <a-entity position="0 -2.5 0.05"> 
                        <a-box id="btn-surrender-vr" class="clickable" width="2" height="0.6" depth="0.1" color="#e74c3c" animation__click="property: scale; from: 0.9 0.9 0.9; to: 1 1 1; startEvents: click; dur: 100"></a-box>
                        <a-text value="ABANDON" align="center" position="0 0 0.06" color="#FFF"></a-text>
                    </a-entity>
                </a-entity>
            </a-entity>
            <a-entity id="rightHand" oculus-touch-controls="hand: right" laser-controls="hand: right" raycaster="objects: .clickable; far: 10; showLine: true; lineColor: #00d2ff; interval: 100"></a-entity>
        </a-entity>

        <a-entity id="my-board-container" position="0 0.8 -1.5" rotation="15 0 0" scale="0.4 0.4 0.4">
            <a-box position="0 -0.2 0" width="7.5" height="0.2" depth="4.5" color="#0a0a12" material="metalness: 0.8; roughness: 0.2; emissive: #00d2ff; emissiveIntensity: 0.1"></a-box>
            <a-sphere class="clickable" move-parent radius="0.4" position="4.2 0 0" color="#00d2ff" material="emissive: #00d2ff; emissiveIntensity: 0.5">
                <a-text value="DEPLACER" align="center" position="0 0.6 0" color="#FFF" scale="2 2 2" look-at="#rig"></a-text>
            </a-sphere>
            <a-entity id="vr-grid">
                <?php 
                for($i=0; $i<32; $i++) {
                    $row = floor($i / 8); $col = $i % 8; $x = ($col * 0.9) - 3.2; $z = ($row * 0.9) - 1.5;
                    $color = "#1a1a2e"; $opacity = "0.3"; $src = ""; $height = "0.05"; $y = "0"; $aura = ""; 
                    $transparent = "true"; $alphaTest = "0"; $emissive = "#00d2ff";
                    if(isset($my_grid[$i])) {
                        $img = $my_grid[$i]['image']; $lvl = $my_grid[$i]['level'];
                        $src = "src: url($img);"; $color = "#FFF"; $opacity = "1"; $transparent = "false"; $alphaTest = "0.5"; 
                        $height = "0.4"; $y = "0.2";
                        if($lvl > 1) {
                            $aura = "<a-ring radius-inner='0.5' radius-outer='0.6' color='#ffd700' rotation='-90 0 0' position='0 -0.19 0' material='emissive: #ffd700; emissiveIntensity: 2' animation='property: rotation; to: -90 360 0; loop: true; dur: 3000; easing: linear'></a-ring><a-cylinder radius='0.5' height='0.5' color='#ffd700' material='transparent: true; opacity: 0.1' position='0 0 0'></a-cylinder>";
                        }
                    }
                    echo "<a-box id='cell-$i' class='clickable grid-cell' data-index='$i' position='$x $y $z' width='0.8' height='$height' depth='0.8' color='$color' material='transparent: $transparent; alphaTest: $alphaTest; opacity: $opacity; $src emissive: $emissive; emissiveIntensity: 0.2' animation__click='property: scale; from: 0.9 0.9 0.9; to: 1 1 1; startEvents: click; dur: 100'>$aura</a-box>";
                }
                ?>
            </a-entity>
            <a-box position="0 0 -2.5" width="7" height="0.05" depth="0.2" color="#ff0000" material="emissive: #ff0000; emissiveIntensity: 2"></a-box>
            <a-entity id="vr-enemies"></a-entity>
        </a-entity>

        <a-entity id="opp-board-container" position="0 2.1 -1.5" rotation="60 180 0" scale="0.4 0.4 0.4">
            <a-box position="0 -0.2 0" width="7.5" height="0.2" depth="4.5" color="#1a0a0a" material="metalness: 0.8; roughness: 0.2; emissive: #ff0000; emissiveIntensity: 0.1">
                 <a-text value="ADVERSAIRE" position="0 0.1 2.3" rotation="-90 0 0" align="center" color="#d77"></a-text>
            </a-box>
            <a-sphere class="clickable" move-parent radius="0.4" position="-4.2 0 0" color="#ff0000" material="emissive: #ff0000; emissiveIntensity: 0.5">
                 <a-text value="DEPLACER" align="center" position="0 0.6 0" color="#FFF" scale="2 2 2" look-at="#rig"></a-text>
            </a-sphere>
            <a-entity id="vr-opp-grid">
                <?php 
                for($i=0; $i<32; $i++) {
                    $row = floor($i / 8); $col = $i % 8; $x = ($col * 0.9) - 3.2; $z = ($row * 0.9) - 1.5;
                    $color = "#2e1a1a"; $opacity = "0.3"; $src = ""; $height = "0.05"; $y = "0"; $aura = ""; 
                    $transparent = "true"; $alphaTest = "0";
                    if(isset($opp_grid[$i])) {
                        $img = $opp_grid[$i]['image']; $lvl = $opp_grid[$i]['level'];
                        $src = "src: url($img);"; $color = "#ffcccc"; $opacity = "1"; $transparent = "false"; $alphaTest = "0.5"; 
                        $height = "0.4"; $y = "0.2";
                        if($lvl > 1) {
                            $aura = "<a-ring radius-inner='0.5' radius-outer='0.6' color='#ff4444' rotation='-90 0 0' position='0 -0.19 0' material='emissive: #ff4444; emissiveIntensity: 2'></a-ring>";
                        }
                    }
                    echo "<a-box position='$x $y $z' width='0.8' height='$height' depth='0.8' color='$color' material='transparent: $transparent; alphaTest: $alphaTest; opacity: $opacity; $src emissive: #ff0000; emissiveIntensity: 0.2'>$aura</a-box>";
                }
                ?>
            </a-entity>
        </a-entity>

    </a-scene>

    <script>
        const gameId = <?= $game_id ?>;
        let elixir = <?= $game_data['elixir'] ?>;
        const maxElixir = <?= $game_data['max_elixir'] ?>;
        const regenRate = <?= $game_data['elixir_regen_rate'] ?>;
        let enemiesOnScreen = {};

        // FUSION / DEPLACEMENT
        let selectedCellIndex = null;
        document.querySelectorAll('.grid-cell').forEach(cell => {
            cell.addEventListener('click', function(evt) {
                const index = this.getAttribute('data-index');
                if (selectedCellIndex === null) {
                    const mat = this.getAttribute('material');
                    if (mat && mat.src) {
                        selectedCellIndex = index;
                        this.setAttribute('material', 'emissive: #ffff00; emissiveIntensity: 1');
                    }
                } else {
                    const fromIndex = selectedCellIndex;
                    const toIndex = index;
                    document.getElementById('cell-' + fromIndex).setAttribute('material', 'emissive: #00d2ff; emissiveIntensity: 0.2');
                    selectedCellIndex = null; 
                    if (fromIndex !== toIndex) performActionVR(fromIndex, toIndex);
                }
            });
        });

        async function performActionVR(from, to) {
            const res = await fetch('game_actions.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({action: 'move_merge', game_id: gameId, from: from, to: to}) });
            const d = await res.json();
            if (d.success) setTimeout(() => location.reload(), 200); 
        }

        function getVRPos(row, col) { return { x: (col * 0.9) - 3.2, y: 0.5, z: (row * 0.9) - 1.5 }; }

        function shootLaserVR(startPos, endPos) {
            const container = document.getElementById('my-board-container');
            const laser = document.createElement('a-entity');
            laser.setAttribute('line', { start: `${startPos.x} ${startPos.y} ${startPos.z}`, end: `${endPos.x} ${endPos.y} ${endPos.z}`, color: '#00ffff', opacity: 1 });
            laser.setAttribute('auto-remove', ''); 
            
            const snd = document.querySelector('#snd-laser');
            if(snd) {
                laser.setAttribute('sound', 'src: #snd-laser; poolSize: 5; autoplay: true; volume: 0.4');
            }
            container.appendChild(laser);
        }

        function spawnExplosionVR(pos) {
            const container = document.getElementById('my-board-container');
            const exp = document.createElement('a-entity');
            exp.setAttribute('position', `${pos.x} ${pos.y} ${pos.z}`);
            exp.setAttribute('particle-explosion', 'color: #00ffff');
            container.appendChild(exp);
        }

        function getNearestTowerVR(enemyPos) {
            let nearest = null; let minSqDist = Infinity; 
            for(let i=0; i<32; i++) {
                const cell = document.getElementById('cell-' + i);
                if(cell && cell.getAttribute('height') > 0.1) {
                    const row = Math.floor(i / 8); const col = i % 8;
                    const tPos = { x: (col * 0.9) - 3.2, y: 0.4, z: (row * 0.9) - 1.5 }; 
                    const dist = (tPos.x - enemyPos.x)**2 + (tPos.z - enemyPos.z)**2;
                    if(dist < 9 && dist < minSqDist) { minSqDist = dist; nearest = tPos; }
                }
            }
            return nearest;
        }

        async function fetchEnemies() {
            try {
                const res = await fetch('enemy_actions.php', { method:'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({action:'get_enemies_state', game_id: gameId}) });
                const data = await res.json();
                if(data.success) {
                    if(data.wave_number) document.getElementById('vr-wave').setAttribute('value', data.wave_number);
                    const list = data.enemies;
                    const container = document.getElementById('vr-enemies');
                    for(let id in enemiesOnScreen) {
                        if(!list.find(e => e.ID_GameEnemy == id)) {
                            if(enemiesOnScreen[id].el.parentNode) enemiesOnScreen[id].el.parentNode.removeChild(enemiesOnScreen[id].el);
                            delete enemiesOnScreen[id];
                        }
                    }
                    list.forEach(e => {
                        const pos = getVRPos(e.Current_Path_Step_Row, e.Current_Path_Step_Col);
                        if(enemiesOnScreen[e.ID_GameEnemy]) {
                            enemiesOnScreen[e.ID_GameEnemy].el.setAttribute('animation', `property: position; to: ${pos.x} ${pos.y} ${pos.z}; dur: 900; easing: linear`);
                        } else {
                            const el = document.createElement('a-sphere');
                            el.setAttribute('radius', '0.25'); el.setAttribute('position', `${pos.x} ${pos.y} ${pos.z}`);
                            if(e.Image_Path) el.setAttribute('material', `src: url(${e.Image_Path}); color: #FFF; emissive: #ff0000; emissiveIntensity: 0.3`);
                            else el.setAttribute('material', 'color: #ff0000; emissive: #ff0000; emissiveIntensity: 0.5');
                            const hpBar = document.createElement('a-plane');
                            hpBar.setAttribute('width', '0.5'); hpBar.setAttribute('height', '0.05'); hpBar.setAttribute('color', '#00ff00');
                            hpBar.setAttribute('position', '0 0.4 0');
                            el.appendChild(hpBar);
                            container.appendChild(el);
                            enemiesOnScreen[e.ID_GameEnemy] = { el: el, hpBar: hpBar, maxHp: e.Max_HP };
                        }
                        if(enemiesOnScreen[e.ID_GameEnemy]) {
                            const ratio = e.Current_HP / e.Max_HP;
                            enemiesOnScreen[e.ID_GameEnemy].hpBar.setAttribute('scale', `${ratio} 1 1`);
                            enemiesOnScreen[e.ID_GameEnemy].hpBar.setAttribute('color', ratio < 0.3 ? '#ff0000' : '#00ff00');
                        }
                    });
                }
            } catch(e) {}
        }

        async function combatLoop() {
            try {
                const fd = new FormData(); fd.append('game_id', gameId);
                const res = await fetch('game_combat_handler.php', {method:'POST', body:fd});
                const data = await res.json();
                if(data.success && data.actions) {
                    data.actions.forEach(act => {
                        if(act.type === 'death') { elixir += 5; if(elixir > maxElixir) elixir = maxElixir; document.getElementById('vr-elixir').setAttribute('value', Math.floor(elixir)); }
                        if((act.type === 'damage' || act.type === 'death') && enemiesOnScreen[act.enemy_id]) {
                            const enemyEntity = enemiesOnScreen[act.enemy_id].el;
                            const enemyPos = enemyEntity.getAttribute('position');
                            const oldColor = enemyEntity.getAttribute('material').color;
                            enemyEntity.setAttribute('material', 'color: #FFF; emissiveIntensity: 2'); 
                            setTimeout(() => enemyEntity.setAttribute('material', `color: ${oldColor}; emissiveIntensity: 0.3`), 100);
                            const source = getNearestTowerVR(enemyPos);
                            if(source) shootLaserVR(source, enemyPos);
                            spawnExplosionVR(enemyPos);
                        }
                    });
                }
            } catch(e) {}
        }

        document.getElementById('btn-generate-vr').addEventListener('click', async () => {
            const costText = document.getElementById('vr-cost').getAttribute('value');
            const cost = parseInt(costText.replace(/[()]/g, ''));
            if(elixir < cost) return; 
            const res = await fetch('game_actions.php', { method:'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({action:'generate_tower', game_id: gameId}) });
            const data = await res.json();
            if(data.success) { setTimeout(() => location.reload(), 100); }
        });

        document.getElementById('btn-surrender-vr').addEventListener('click', function() {
            fetch('vote_end_game.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({action: 'propose', game_id: gameId}) }).then(res => res.json()).then(data => {
                const rig = document.getElementById('rig');
                const text = document.createElement('a-text');
                text.setAttribute('value', data.success ? "ENVOYEE" : "ERREUR");
                text.setAttribute('position', "0 1.5 -1"); text.setAttribute('align', "center"); text.setAttribute('scale', "2 2 2");
                text.setAttribute('color', data.success ? "#00ff00" : "#ff0000"); rig.appendChild(text); setTimeout(() => text.remove(), 3000);
            });
        });

        setInterval(() => { elixir += (regenRate / 10); if(elixir > maxElixir) elixir = maxElixir; document.getElementById('vr-elixir').setAttribute('value', Math.floor(elixir)); }, 100);
        setInterval(fetchEnemies, 1000); setInterval(combatLoop, 500); 
    </script>
</body>
</html>