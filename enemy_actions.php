<?php
// enemy_actions.php - GESTION DES VAGUES, BOSS ET SÉPARATION DES CAMPS
ini_set('display_errors', 0);
error_reporting(E_ALL);
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$game_id = $input['game_id'] ?? 0;
$action = $input['action'] ?? null;
$user_id = $_SESSION['user_id'] ?? 0;
if(!$game_id || !$user_id) die(json_encode(['success'=>false]));

// --- IDENTIFICATION DU CAMP DU JOUEUR ---
$stmt_player = $pdo->prepare("SELECT Player1_ID, Player2_ID, Player1_Legend, Player2_Legend, Player1_Ready, Player2_Ready, Player1_Wave, Player2_Wave FROM game_sessions WHERE ID_Game = ?");
$stmt_player->execute([$game_id]);
$session_data = $stmt_player->fetch(PDO::FETCH_ASSOC);
// On détermine si on doit afficher les ennemis qui ciblent P1 ou P2
$my_target_col = ($session_data && $session_data['Player1_ID'] == $user_id) ? 'Player1_HP' : 'Player2_HP';

// --- CHEMIN : CONTOUR EXTÉRIEUR (Bas-Gauche vers Bas-Droite) ---
$path = [
    ['R'=>4, 'C'=>-1], // Départ
    ['R'=>3,'C'=>-1], ['R'=>2,'C'=>-1], ['R'=>1,'C'=>-1], ['R'=>0,'C'=>-1], ['R'=>-1,'C'=>-1],
    ['R'=>-1,'C'=>0], ['R'=>-1,'C'=>1], ['R'=>-1,'C'=>2], ['R'=>-1,'C'=>3],
    ['R'=>-1,'C'=>4], ['R'=>-1,'C'=>5], ['R'=>-1,'C'=>6], ['R'=>-1,'C'=>7],
    ['R'=>-1,'C'=>8],
    ['R'=>0,'C'=>8], ['R'=>1,'C'=>8], ['R'=>2,'C'=>8], ['R'=>3,'C'=>8],
    ['R'=>4,'C'=>8], // Arrivée
];
$end_step = count($path) - 1;

try {
    $pdo->beginTransaction();
    $legendNames = [];
    $legendIds = [];
    if (!empty($session_data['Player1_Legend'])) $legendIds[] = (int)$session_data['Player1_Legend'];
    if (!empty($session_data['Player2_Legend'])) $legendIds[] = (int)$session_data['Player2_Legend'];
    $legendIds = array_values(array_unique(array_filter($legendIds)));
    if (!empty($legendIds)) {
        $in = implode(',', array_fill(0, count($legendIds), '?'));
        $st = $pdo->prepare("SELECT ID_Legend, legend_name FROM legend WHERE ID_Legend IN ($in)");
        $st->execute($legendIds);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $lr) {
            $legendNames[(int)$lr['ID_Legend']] = (string)$lr['legend_name'];
        }
    }

    $now = microtime(true);
    // La colonne SQL Last_Move_Time est souvent en INT (32-bit) sur l'hébergeur:
    // un timestamp en millisecondes overflow. On stocke donc des secondes.
    $now_s = time();

    // --- Restaurer les debuffs temporaires (ex: slow) ---
    if (isset($_SESSION['enemy_debuffs'][$game_id]) && is_array($_SESSION['enemy_debuffs'][$game_id])) {
        foreach ($_SESSION['enemy_debuffs'][$game_id] as $enemyGameId => $effects) {
            $enemyGameId = (int)$enemyGameId;
            $slow = $effects['slow'] ?? null;
            if ($slow && isset($slow['until'], $slow['orig'])) {
                if ($now >= (float)$slow['until']) {
                    $pdo->prepare("UPDATE game_enemies SET Movement_Speed = ? WHERE ID_GameEnemy = ?")->execute([(float)$slow['orig'], $enemyGameId]);
                    unset($_SESSION['enemy_debuffs'][$game_id][$enemyGameId]['slow']);
                }
            }
        }
    }

    // --- ÉCONOMIE ÉLIXIR (server-side, tick léger) ---
    if (!isset($_SESSION['game_data'][$game_id])) {
        $_SESSION['game_data'][$game_id] = [
            'elixir' => 50.0,
            'max_elixir' => 999.0,
            'regen_per_sec' => 2.0,
            'last_update' => $now,
            'tower_generation_cost' => 10,
            'tower_cost_increment' => 10,
            'tower_cost_soft_cap' => 30,
            'tower_cost_decay_per_sec' => 1,
            'tower_cost_last_decay' => $now,
        ];
    }
    $dt_el = $now - ($_SESSION['game_data'][$game_id]['last_update'] ?? $now);
    if ($dt_el > 0) {
        $regen = ($_SESSION['game_data'][$game_id]['regen_per_sec'] ?? 2.0) * $dt_el;
        $_SESSION['game_data'][$game_id]['elixir'] = min(
            $_SESSION['game_data'][$game_id]['max_elixir'] ?? 999.0,
            ($_SESSION['game_data'][$game_id]['elixir'] ?? 0) + $regen
        );
        $_SESSION['game_data'][$game_id]['last_update'] = $now;
    }
    $softCap = (int)($_SESSION['game_data'][$game_id]['tower_cost_soft_cap'] ?? 30);
    $decayPerSec = (int)($_SESSION['game_data'][$game_id]['tower_cost_decay_per_sec'] ?? 1);
    if (!isset($_SESSION['game_data'][$game_id]['tower_cost_last_decay'])) {
        $_SESSION['game_data'][$game_id]['tower_cost_last_decay'] = $now;
    }
    $elapsedDecaySec = (int)floor($now - (float)($_SESSION['game_data'][$game_id]['tower_cost_last_decay'] ?? $now));
    if ($elapsedDecaySec > 0 && $decayPerSec > 0) {
        $currentTowerCost = (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? 10);
        if ($currentTowerCost > $softCap) {
            $_SESSION['game_data'][$game_id]['tower_generation_cost'] = max($softCap, $currentTowerCost - ($elapsedDecaySec * $decayPerSec));
        }
        $_SESSION['game_data'][$game_id]['tower_cost_last_decay'] = (float)($_SESSION['game_data'][$game_id]['tower_cost_last_decay'] + $elapsedDecaySec);
    }
    $elixir_now = (int)floor($_SESSION['game_data'][$game_id]['elixir'] ?? 0);
    $max_elixir_now = (int)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999);
    $tower_cost_now = (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? 10);

    // --- INFOS JOUEURS (pour effets type JokerLaugh/Balatro) ---
    $p1_id = $session_data['Player1_ID'] ?? null;
    $p2_id = $session_data['Player2_ID'] ?? null;
    if (!$p1_id) throw new Exception("Partie invalide");
    // Partie solo: pas de Player2_ID => on ne spawn pas côté P2
    $is_solo = empty($p2_id);
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS game_enemy_bonus (
            ID INT AUTO_INCREMENT PRIMARY KEY,
            ID_Game INT NOT NULL,
            ID_Player INT NOT NULL,
            Add_Enemies INT DEFAULT NULL,
            UNIQUE KEY uniq_game_player (ID_Game, ID_Player),
            KEY idx_game (ID_Game),
            CONSTRAINT fk_enemy_bonus_game FOREIGN KEY (ID_Game) REFERENCES game_sessions(ID_Game)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $legacyColsStmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'game_enemies'
          AND COLUMN_NAME IN ('ID_Player', 'Add_Enemies')
    ");
    $legacyColsStmt->execute();
    $hasLegacyBonusSchema = ((int)$legacyColsStmt->fetchColumn() >= 2);

    $consumeWaveBonus = function(int $pid) use ($pdo, $game_id, $hasLegacyBonusSchema): int {
        if ($pid <= 0) return 0;
        $stmt = $pdo->prepare("
            SELECT Add_Enemies
            FROM game_enemy_bonus
            WHERE ID_Game = ? AND ID_Player = ?
            FOR UPDATE
        ");
        $stmt->execute([$game_id, $pid]);
        $val = $stmt->fetchColumn();
        $mainExtra = max(0, (int)($val ?? 0));
        $legacyExtra = 0;

        if ($val === false) {
            $pdo->prepare("
                INSERT INTO game_enemy_bonus (ID_Game, ID_Player, Add_Enemies)
                VALUES (?, ?, NULL)
            ")->execute([$game_id, $pid]);
        }

        // Compat legacy: il peut y avoir plusieurs lignes pour un même joueur.
        // On somme donc toutes les valeurs non nulles.
        if ($hasLegacyBonusSchema) {
            $stmtLegacyRead = $pdo->prepare("
                SELECT Add_Enemies
                FROM game_enemies
                WHERE ID_Game = ? AND ID_Player = ?
                FOR UPDATE
            ");
            $stmtLegacyRead->execute([$game_id, $pid]);
            $legacyRows = $stmtLegacyRead->fetchAll(PDO::FETCH_COLUMN);
            foreach ($legacyRows as $legacyVal) {
                $legacyExtra += max(0, (int)($legacyVal ?? 0));
            }
        }

        // Evite le double comptage quand principal + legacy sont tenus en miroir.
        $extra = ($mainExtra > 0) ? $mainExtra : $legacyExtra;

        if ($extra > 0) {
            $pdo->prepare("
                UPDATE game_enemy_bonus
                SET Add_Enemies = 0
                WHERE ID_Game = ? AND ID_Player = ?
            ")->execute([$game_id, $pid]);

            // On garde la structure legacy synchronisée pour éviter les écarts visibles en BDD.
            if ($hasLegacyBonusSchema) {
                $pdo->prepare("
                    UPDATE game_enemies
                    SET Add_Enemies = 0
                    WHERE ID_Game = ? AND ID_Player = ?
                ")->execute([$game_id, $pid]);
            }
        }
        return $extra;
    };
    if ($is_solo) {
        // Nettoyage défensif: si des ennemis existent encore côté P2 d'une ancienne session
        $pdo->prepare("DELETE FROM game_enemies WHERE ID_Game = ? AND Target_Player_HP_Column = 'Player2_HP'")->execute([$game_id]);
    }

    // --- Stats ennemis en cache (pour passifs à l’apparition) ---
    $enemies_stats = [];
    $en_req = $pdo->query("SELECT ID_Enemy, Name, Base_HP, Movement_Speed, Difficulty, Passive FROM enemies");
    foreach ($en_req->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $enemies_stats[(int)$row['ID_Enemy']] = $row;
    }

    $balatro_id = null;
    foreach ($enemies_stats as $eid => $er) {
        if (strcasecmp($er['Name'] ?? '', 'Balatro') === 0) { $balatro_id = $eid; break; }
    }

    if(!isset($_SESSION['game_wave'][$game_id])) {
        $_SESSION['game_wave'][$game_id] = [
            'wave' => 1,
            'current_wave' => 1,
            'spawn_queue' => [],
            'last_spawn' => 0.0,
            'next_wave_time' => 0.0,
            'balatro_applied_wave' => 0,
        ];
    }
    $w = &$_SESSION['game_wave'][$game_id];
    $events = [];

    // Timestamp précis (float secondes) pour interpolation client
    if (!isset($_SESSION['enemy_last_move_f'][$game_id])) {
        $_SESSION['enemy_last_move_f'][$game_id] = [];
    }

    // --- FIREWALL: pose une "case" sur le chemin (piège) ---
    // On calcule une case de chemin la plus proche de chaque Firewall sur la grille du joueur.
    // Puis: quand un ennemi ENTRE sur cette case, il prend des dégâts et est ralenti tant qu'il y reste.
    $getPlayerTraps = function(int $pid) use ($pdo, $game_id, $path) : array {
        $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users=? AND ID_Game=?");
        $stmt_grid->execute([$pid, $game_id]);
        $grid_json = $stmt_grid->fetchColumn();
        $grid = $grid_json ? json_decode($grid_json, true) : null;
        if (!is_array($grid)) return [];

        $units = $pdo->query("SELECT ID_Unit, Name, Attack, Attack_Growth FROM units")->fetchAll(PDO::FETCH_ASSOC);
        $unitsById = [];
        foreach ($units as $u) $unitsById[(int)$u['ID_Unit']] = $u;

        // Liste des steps visibles (dans la grille 4x8)
        $validSteps = [];
        foreach ($path as $step => $pos) {
            $r = (int)($pos['R'] ?? 999);
            $c = (int)($pos['C'] ?? 999);
            if ($r >= 0 && $r <= 3 && $c >= 0 && $c <= 7) $validSteps[] = (int)$step;
        }
        if (empty($validSteps)) $validSteps = [0];

        // Mapping persistant: firewall_uid => path_step (NE BOUGE PAS si la tour est déplacée)
        if (!isset($_SESSION['firewall_trap_by_uid'][$game_id][$pid])) {
            $_SESSION['firewall_trap_by_uid'][$game_id][$pid] = [];
        }

        $activeUids = [];
        $traps = [];
        foreach ($grid as $idx => $cell) {
            if (empty($cell) || !is_array($cell) || empty($cell['id'])) continue;
            $unitId = (int)$cell['id'];
            $unit = $unitsById[$unitId] ?? null;
            if (!$unit) continue;
            $name = mb_strtolower((string)($unit['Name'] ?? ''));
            if (strpos($name, 'firewall') === false) continue;

            $towerUid = isset($cell['uid']) ? (string)$cell['uid'] : '';
            if ($towerUid === '') continue;
            $activeUids[$towerUid] = true;

            $level = isset($cell['level']) ? (int)$cell['level'] : 1;
            $baseAtk = (float)($unit['Attack'] ?? 1);
            $growAtk = (float)($unit['Attack_Growth'] ?? 0);
            $dmg = $baseAtk + ($growAtk * max(0, $level - 1));
            // Fusion multipliers (comme le combat)
            $dmg *= pow(1.5, max(1, $level) - 1);

            // Assigne une case aléatoire une fois, puis persiste via l'UID
            if (!isset($_SESSION['firewall_trap_by_uid'][$game_id][$pid][$towerUid])) {
                $_SESSION['firewall_trap_by_uid'][$game_id][$pid][$towerUid] = $validSteps[array_rand($validSteps)];
            }
            $bestStep = (int)$_SESSION['firewall_trap_by_uid'][$game_id][$pid][$towerUid];

            $traps[] = [
                'tower_idx' => (int)$idx,
                'tower_uid' => $towerUid,
                'path_step' => $bestStep,
                'damage' => $dmg,
                'slow_factor' => 0.6,
            ];
        }

        // Nettoyage: si un firewall n'existe plus, on retire son mapping UID
        foreach (array_keys($_SESSION['firewall_trap_by_uid'][$game_id][$pid]) as $knownUid) {
            if (empty($activeUids[$knownUid])) unset($_SESSION['firewall_trap_by_uid'][$game_id][$pid][$knownUid]);
        }
        return $traps;
    };

    // Traps par camp (P1/P2). En solo, uniquement P1.
    $trapsByTargetCol = [];
    if ($p1_id) $trapsByTargetCol['Player1_HP'] = $getPlayerTraps((int)$p1_id);
    if (!$is_solo && $p2_id) $trapsByTargetCol['Player2_HP'] = $getPlayerTraps((int)$p2_id);

    if (!isset($_SESSION['enemy_firewall_hits'][$game_id])) $_SESSION['enemy_firewall_hits'][$game_id] = [];
    if (!isset($_SESSION['enemy_base_speed'][$game_id])) $_SESSION['enemy_base_speed'][$game_id] = [];

    // Helper: désactiver une unité alliée aléatoire
    $disableRandomUnit = function(int $targetUserId) use ($pdo, $game_id) {
        $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users=? AND ID_Game=?");
        $stmt_grid->execute([$targetUserId, $game_id]);
        $grid_json = $stmt_grid->fetchColumn();
        if (!$grid_json) return null;
        $grid = json_decode($grid_json, true);
        if (!is_array($grid)) return null;
        $occupied = [];
        foreach ($grid as $i => $cell) {
            if (!empty($cell) && empty($cell['disabled'])) $occupied[] = $i;
        }
        if (empty($occupied)) return null;
        $idx = $occupied[array_rand($occupied)];
        $grid[$idx]['disabled'] = true;
        $pdo->prepare("UPDATE player_grids SET Grid_State=? WHERE ID_Users=? AND ID_Game=?")->execute([json_encode($grid), $targetUserId, $game_id]);
        return $idx;
    };

    // --- MODE TEST: spawn manuel (ignore le système de vagues) ---
    if ($action === 'test_spawn') {
        $diffMarker = (int)($input['difficulty'] ?? 1);
        if ($diffMarker < 1 || $diffMarker > 3) $diffMarker = 1;
        $hpMult = 1.0;

        $enemy_id = 1;
        if ($diffMarker === 3 && $balatro_id) {
            $enemy_id = (int)$balatro_id;
        } else {
            $stmt_enemy = $pdo->prepare("SELECT ID_Enemy, Passive FROM enemies WHERE Difficulty = ? ORDER BY RAND() LIMIT 1");
            $stmt_enemy->execute([$diffMarker]);
            $enemy_pick = $stmt_enemy->fetch(PDO::FETCH_ASSOC);
            $enemy_id = (int)($enemy_pick['ID_Enemy'] ?? 1);

            // Prototype / AI: transformation avant entrée (+50% hp)
            $passive_pick = $enemy_pick['Passive'] ?? null;
            if (in_array($passive_pick, ['Morpho', 'MorphoA'], true)) {
                $targetDiff = ($passive_pick === 'MorphoA') ? 2 : 1;
                $stmt2 = $pdo->prepare("SELECT ID_Enemy, Base_HP, Movement_Speed FROM enemies WHERE Difficulty = ? AND Passive NOT IN ('Morpho','MorphoA') ORDER BY RAND() LIMIT 1");
                $stmt2->execute([$targetDiff]);
                $copy = $stmt2->fetch(PDO::FETCH_ASSOC);
                if ($copy) {
                    $enemy_id = (int)$copy['ID_Enemy'];
                    $hpMult *= 1.5; // boost Morpho
                    $enemies_stats[$enemy_id]['Movement_Speed'] = (float)$copy['Movement_Speed'];
                    $enemies_stats[$enemy_id]['Passive'] = null;
                }
            }
        }

        $rowStats = $enemies_stats[$enemy_id] ?? null;
        $base_hp = (int)($rowStats['Base_HP'] ?? 50);
        $e_speed = (float)($rowStats['Movement_Speed'] ?? 1.0);
        $passive = $rowStats['Passive'] ?? null;
        $e_hp = max(1, (int)floor($base_hp * $hpMult));

        $start = $path[0];
        $stmtIns = $pdo->prepare("INSERT INTO game_enemies (ID_Game, ID_Enemy_Type, Max_HP, Current_HP, Movement_Speed, Current_Path_Step, Current_Path_Step_Row, Current_Path_Step_Col, Last_Move_Time, Target_Player_HP_Column) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?)");
        $stmtIns->execute([$game_id, $enemy_id, $e_hp, $e_hp, $e_speed, $start['R'], $start['C'], $now_s, $my_target_col]);
        $newEnemyId = (int)$pdo->lastInsertId();
        if ($newEnemyId) $_SESSION['enemy_last_move_f'][$game_id][$newEnemyId] = $now;

        if ($passive === 'JokerLaugh') {
            $targetUserId = ($my_target_col === 'Player1_HP') ? (int)$p1_id : (int)$p2_id;
            if ($targetUserId) {
                $disabledIdx = $disableRandomUnit($targetUserId);
                if ($targetUserId === (int)$user_id && $disabledIdx !== null) {
                    $events[] = ['type' => 'unit_disabled', 'grid_index' => (int)$disabledIdx];
                }
            }
        }
    }

    // --- 1) Construire la vague si besoin ---
    if (empty($w['spawn_queue'])) {
        // Si des ennemis sont encore vivants, on ne lance pas le timer de prochaine vague
        // IMPORTANT: on ne bloque que sur le couloir que le joueur voit
        $checkAlive = $pdo->prepare("SELECT COUNT(*) FROM game_enemies WHERE ID_Game = ? AND Target_Player_HP_Column = ?");
        $checkAlive->execute([$game_id, $my_target_col]);
        $aliveAll = (int)$checkAlive->fetchColumn();

        if ($aliveAll === 0) {
            // downtime de 10s après nettoyage complet
            if ($w['next_wave_time'] <= 0) {
                $w['next_wave_time'] = $now + 10.0;
            }
            if ($now >= $w['next_wave_time']) {
                $w['next_wave_time'] = 0.0;

                // Nouvelle vague
                $w['wave'] = (int)($w['wave'] ?? 1);
                $waveNum = (int)$w['wave'];
                // On ne pré-incrémente pas, on remplit pour la vague courante
                $queue = [];

                // Base: 1 ennemi + 1 par manche (même vague pour les 2 camps).
                $baseCount = 1 + $waveNum;
                for ($i = 0; $i < $baseCount; $i++) {
                    $queue[] = ['diff' => 1, 'target' => 'both'];
                }

                // Toutes les 5 manches: mini boss diff2 en plus
                if ($waveNum % 5 === 0) {
                    $queue[] = ['diff' => 2, 'target' => 'both'];
                }

                // Toutes les 25 manches: Balatro en plus de la wave
                if ($waveNum % 25 === 0) {
                    $queue[] = ['diff' => 3, 'target' => 'both'];
                }

                // Bonus ciblé (Mordekaiser): ajoute des ennemis uniquement au couloir du joueur ciblé.
                $extraP1 = $consumeWaveBonus((int)$p1_id);
                for ($i = 0; $i < $extraP1; $i++) {
                    $queue[] = ['diff' => 1, 'target' => 'Player1_HP'];
                }
                if (!$is_solo) {
                    $extraP2 = $consumeWaveBonus((int)$p2_id);
                    for ($i = 0; $i < $extraP2; $i++) {
                        $queue[] = ['diff' => 1, 'target' => 'Player2_HP'];
                    }
                }

                $w['spawn_queue'] = $queue;
                $w['current_wave'] = $waveNum;

                // On prépare la vague suivante (le compteur de vague représente la vague active)
                $w['wave'] = $waveNum + 1;

                // Appliquer l’effet Balatro: désactiver une carte de deck (par joueur), une seule fois par vague
                if (($waveNum % 25 === 0) && ($w['balatro_applied_wave'] !== $waveNum)) {
                    $w['balatro_applied_wave'] = $waveNum;
                    $targets = $is_solo ? [$p1_id] : [$p1_id, $p2_id];
                    foreach ($targets as $pid) {
                        $stmtDeck = $pdo->prepare("SELECT ud.ID_Unit FROM user_deck ud WHERE ud.ID_Users = ?");
                        $stmtDeck->execute([$pid]);
                        $cards = $stmtDeck->fetchAll(PDO::FETCH_COLUMN);
                        if (!empty($cards)) {
                            $pick = (int)$cards[array_rand($cards)];
                            if (!isset($_SESSION['disabled_deck_units'][$game_id][$pid])) $_SESSION['disabled_deck_units'][$game_id][$pid] = [];
                            if (!in_array($pick, $_SESSION['disabled_deck_units'][$game_id][$pid], true)) {
                                $_SESSION['disabled_deck_units'][$game_id][$pid][] = $pick;
                                if ((int)$pid === (int)$user_id) {
                                    $events[] = ['type' => 'deck_card_disabled', 'unit_id' => $pick];
                                }
                            }
                        }
                    }
                }
            }
        } else {
            // tant qu’il reste des ennemis, pas de timer
            $w['next_wave_time'] = 0.0;
        }
    }

    // --- 2) Spawns (interval 1.5s puis -5% multiplicatif par manche) ---
    if (!empty($w['spawn_queue'])) {
        $waveNum = (int)($w['current_wave'] ?? 1);
        $spawnInterval = 1.5 * pow(0.95, max(0, $waveNum - 1));
        if (($now - ($w['last_spawn'] ?? 0.0)) >= $spawnInterval) {
            $spawnItem = array_shift($w['spawn_queue']);
            if (is_array($spawnItem)) {
                $diffMarker = (int)($spawnItem['diff'] ?? 1);
                $targetSpawn = (string)($spawnItem['target'] ?? 'both');
            } else {
                // Compatibilité avec les anciennes sessions où la queue contient des int.
                $diffMarker = (int)$spawnItem;
                $targetSpawn = 'both';
            }
            if ($diffMarker < 1 || $diffMarker > 3) $diffMarker = 1;

            // Choix du type d’ennemi
            $enemy_id = 1;
            if ($diffMarker === 3 && $balatro_id) {
                $enemy_id = $balatro_id;
            } else {
                $stmt_enemy = $pdo->prepare("SELECT ID_Enemy, Name, Base_HP, Movement_Speed, Passive FROM enemies WHERE Difficulty = ? ORDER BY RAND() LIMIT 1");
                $stmt_enemy->execute([(int)$diffMarker]);
                $enemy_data = $stmt_enemy->fetch(PDO::FETCH_ASSOC);
                $enemy_id = (int)($enemy_data['ID_Enemy'] ?? 1);

                // Prototype / AI: transformation avant entrée (+50% hp)
                $passive = $enemy_data['Passive'] ?? null;
                if (in_array($passive, ['Morpho', 'MorphoA'], true)) {
                    $targetDiff = ($passive === 'MorphoA') ? 2 : 1;
                    $stmt2 = $pdo->prepare("SELECT ID_Enemy, Base_HP, Movement_Speed FROM enemies WHERE Difficulty = ? AND Passive NOT IN ('Morpho','MorphoA') ORDER BY RAND() LIMIT 1");
                    $stmt2->execute([$targetDiff]);
                    $copy = $stmt2->fetch(PDO::FETCH_ASSOC);
                    if ($copy) {
                        $enemy_id = (int)$copy['ID_Enemy'];
                        $enemy_data['Base_HP'] = (int)floor(((int)$copy['Base_HP']) * 1.5);
                        $enemy_data['Movement_Speed'] = (float)$copy['Movement_Speed'];
                        $enemy_data['Passive'] = null;
                    }
                }
            }

            // Stats (depuis BDD, sans scaling par vague)
            $rowStats = $enemies_stats[$enemy_id] ?? null;
            $base_hp = (int)($rowStats['Base_HP'] ?? 50);
            $e_speed = (float)($rowStats['Movement_Speed'] ?? 1.0);
            $passive = $rowStats['Passive'] ?? null;
            $e_hp = max(1, $base_hp);

            $start = $path[0];
            $stmtIns = $pdo->prepare("INSERT INTO game_enemies (ID_Game, ID_Enemy_Type, Max_HP, Current_HP, Movement_Speed, Current_Path_Step, Current_Path_Step_Row, Current_Path_Step_Col, Last_Move_Time, Target_Player_HP_Column) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?)");

            $shouldSpawnP1 = ($targetSpawn === 'both' || $targetSpawn === 'Player1_HP');
            $shouldSpawnP2 = (!$is_solo && ($targetSpawn === 'both' || $targetSpawn === 'Player2_HP'));

            if ($shouldSpawnP1) {
                $stmtIns->execute([$game_id, $enemy_id, $e_hp, $e_hp, $e_speed, $start['R'], $start['C'], $now_s, 'Player1_HP']);
                $eid1 = (int)$pdo->lastInsertId();
                if ($eid1) $_SESSION['enemy_last_move_f'][$game_id][$eid1] = $now;
                if ($passive === 'JokerLaugh') {
                    $disabledIdx = $disableRandomUnit((int)$p1_id);
                    if ((int)$p1_id === (int)$user_id && $disabledIdx !== null) {
                        $events[] = ['type' => 'unit_disabled', 'grid_index' => (int)$disabledIdx];
                    }
                }
            }

            if ($shouldSpawnP2) {
                $stmtIns->execute([$game_id, $enemy_id, $e_hp, $e_hp, $e_speed, $start['R'], $start['C'], $now_s, 'Player2_HP']);
                $eid2 = (int)$pdo->lastInsertId();
                if ($eid2) $_SESSION['enemy_last_move_f'][$game_id][$eid2] = $now;
                if ($passive === 'JokerLaugh') {
                    $disabledIdx = $disableRandomUnit((int)$p2_id);
                    if ((int)$p2_id === (int)$user_id && $disabledIdx !== null) {
                        $events[] = ['type' => 'unit_disabled', 'grid_index' => (int)$disabledIdx];
                    }
                }
            }

            $w['last_spawn'] = $now;
        }
    }

    // --- 3. MISE À JOUR DU MOUVEMENT ---
    $enemies = $pdo->prepare("SELECT * FROM game_enemies WHERE ID_Game = ?");
    $enemies->execute([$game_id]);
    $list = $enemies->fetchAll(PDO::FETCH_ASSOC);

    foreach($list as $e) {
        $enemyGameId = (int)$e['ID_GameEnemy'];
        $target_col = (string)($e['Target_Player_HP_Column'] ?? '');
        if (!isset($_SESSION['enemy_base_speed'][$game_id][$enemyGameId])) {
            $_SESSION['enemy_base_speed'][$game_id][$enemyGameId] = (float)($e['Movement_Speed'] ?? 1.0);
        }

        // FIREWALL: dégâts + slow sur la case piège
        $traps = $trapsByTargetCol[$target_col] ?? [];
        $onTrap = false;
        foreach ($traps as $t) {
            if ((int)$e['Current_Path_Step'] === (int)$t['path_step']) {
                $onTrap = true;
                // dégâts à l'entrée (une seule fois par ennemi et par case)
                if (empty($_SESSION['enemy_firewall_hits'][$game_id][$enemyGameId][(int)$t['path_step']])) {
                    $_SESSION['enemy_firewall_hits'][$game_id][$enemyGameId][(int)$t['path_step']] = true;
                    $newHp = (float)$e['Current_HP'] - (float)$t['damage'];
                    $pdo->prepare("UPDATE game_enemies SET Current_HP = ? WHERE ID_GameEnemy = ?")->execute([$newHp, $enemyGameId]);
                    $e['Current_HP'] = $newHp;
                    if ($newHp <= 0) {
                        $pdo->prepare("DELETE FROM game_enemies WHERE ID_GameEnemy = ?")->execute([$enemyGameId]);
                        continue 2; // next enemy
                    }
                }
                // slow tant qu'il est dans la case
                $base = (float)($_SESSION['enemy_base_speed'][$game_id][$enemyGameId] ?? (float)$e['Movement_Speed']);
                $spdTrap = max(0.1, $base * (float)$t['slow_factor']);
                if ((float)$e['Movement_Speed'] > $spdTrap + 1e-6) {
                    $pdo->prepare("UPDATE game_enemies SET Movement_Speed = ? WHERE ID_GameEnemy = ?")->execute([$spdTrap, $enemyGameId]);
                    $e['Movement_Speed'] = $spdTrap;
                }
                break;
            }
        }
        if (!$onTrap) {
            // Si plus sur trap et pas un slow temporaire actif, on restaure la vitesse de base.
            $slowTmp = $_SESSION['enemy_debuffs'][$game_id][$enemyGameId]['slow'] ?? null;
            if (!$slowTmp) {
                $base = (float)($_SESSION['enemy_base_speed'][$game_id][$enemyGameId] ?? (float)$e['Movement_Speed']);
                if (abs((float)$e['Movement_Speed'] - $base) > 1e-6) {
                    $pdo->prepare("UPDATE game_enemies SET Movement_Speed = ? WHERE ID_GameEnemy = ?")->execute([$base, $enemyGameId]);
                    $e['Movement_Speed'] = $base;
                }
            }
        }

        // dt doit utiliser le timestamp float précis stocké en session,
        // sinon Last_Move_Time (INT) basse résolution provoque des micro-sauts.
        $enemyGameId = (int)$e['ID_GameEnemy'];
        $lastF = $_SESSION['enemy_last_move_f'][$game_id][$enemyGameId] ?? null;
        $dt = $now - (float)($lastF !== null ? $lastF : (int)$e['Last_Move_Time']);
        $movement_threshold = 1.0 / max(0.1, $e['Movement_Speed']); 

        if($dt >= $movement_threshold) { 
            $next = $e['Current_Path_Step'] + 1;
            if($next > $end_step) {
                $pdo->prepare("DELETE FROM game_enemies WHERE ID_GameEnemy = ?")->execute([$e['ID_GameEnemy']]);
                $target_col = $e['Target_Player_HP_Column'];
                $diff = (int)($enemies_stats[(int)$e['ID_Enemy_Type']]['Difficulty'] ?? 1);
                $damage = ($diff === 3) ? 3 : (($diff === 2) ? 2 : 1);
                $isKindredImmune = false;
                if ($target_col === 'Player1_HP') {
                    $lid = (int)($session_data['Player1_Legend'] ?? 0);
                    $lname = $legendNames[$lid] ?? '';
                    $ready = (int)($session_data['Player1_Ready'] ?? 0);
                    $wave = (int)($session_data['Player1_Wave'] ?? 1);
                    if (strcasecmp($lname, 'Kindred') === 0 && $ready === -1 && $wave === (int)($w['current_wave'] ?? 1)) $isKindredImmune = true;
                } elseif ($target_col === 'Player2_HP') {
                    $lid = (int)($session_data['Player2_Legend'] ?? 0);
                    $lname = $legendNames[$lid] ?? '';
                    $ready = (int)($session_data['Player2_Ready'] ?? 0);
                    $wave = (int)($session_data['Player2_Wave'] ?? 1);
                    if (strcasecmp($lname, 'Kindred') === 0 && $ready === -1 && $wave === (int)($w['current_wave'] ?? 1)) $isKindredImmune = true;
                }
                if (!$isKindredImmune) {
                    $pdo->prepare("UPDATE game_sessions SET $target_col = GREATEST(0, $target_col - ?) WHERE ID_Game = ?")->execute([$damage, $game_id]);
                }
            } else {
                $pos = $path[$next];
                $pdo->prepare("UPDATE game_enemies SET Current_Path_Step=?, Current_Path_Step_Row=?, Current_Path_Step_Col=?, Last_Move_Time=? WHERE ID_GameEnemy=?")->execute([$next, $pos['R'], $pos['C'], $now_s, $e['ID_GameEnemy']]);
                $_SESSION['enemy_last_move_f'][$game_id][(int)$e['ID_GameEnemy']] = $now;
            }
        }
    }

    // --- 4. RÉPONSE FILTRÉE (UNIQUEMENT TES ENNEMIS) ---
    $final = $pdo->prepare("
        SELECT ge.*, e.Image_Data, e.Image_MimeType 
        FROM game_enemies ge
        LEFT JOIN enemies e ON ge.ID_Enemy_Type = e.ID_Enemy
        WHERE ge.ID_Game = ? AND ge.Target_Player_HP_Column = ?
    ");
    $final->execute([$game_id, $my_target_col]);
    $res = $final->fetchAll(PDO::FETCH_ASSOC);

    foreach ($res as &$enemy) {
        if (!empty($enemy['Image_Data'])) {
            $enemy['Image_Base64'] = 'data:' . $enemy['Image_MimeType'] . ';base64,' . base64_encode($enemy['Image_Data']);
        }
        // Indicateur visuel (client): ennemi ralenti ?
        $etype = (int)($enemy['ID_Enemy_Type'] ?? 0);
        $baseSpd = (float)($enemies_stats[$etype]['Movement_Speed'] ?? $enemy['Movement_Speed'] ?? 1.0);
        $curSpd = (float)($enemy['Movement_Speed'] ?? 1.0);
        $enemy['Is_Slowed'] = ($curSpd < ($baseSpd * 0.99));
        $gid = (int)($enemy['ID_GameEnemy'] ?? 0);
        if ($gid && isset($_SESSION['enemy_last_move_f'][$game_id][$gid])) {
            $enemy['Last_Move_Time_F'] = (float)$_SESSION['enemy_last_move_f'][$game_id][$gid];
        }
        unset($enemy['Image_Data']); 
    }

    $pdo->commit();
    $time_left = ($w['next_wave_time'] > 0) ? max(0, $w['next_wave_time'] - $now) : 0;

    // Traps à afficher pour le joueur (uniquement son couloir)
    $trapPayload = [];
    $myTraps = $trapsByTargetCol[$my_target_col] ?? [];
    foreach ($myTraps as $t) {
        $step = (int)($t['path_step'] ?? 0);
        $pos = $path[$step] ?? null;
        if (!$pos) continue;
        $trapPayload[] = [
            'type' => 'firewall',
            'path_step' => $step,
            'row' => (int)$pos['R'],
            'col' => (int)$pos['C'],
            'damage' => (float)($t['damage'] ?? 0),
            'slow_factor' => (float)($t['slow_factor'] ?? 0.6),
        ];
    }
    echo json_encode([
        'success'=>true,
        'wave_number'=>(int)($w['current_wave'] ?? 1),
        'time_to_next_wave'=>$time_left,
        'enemies'=>$res,
        'traps' => $trapPayload,
        'elixir' => $elixir_now,
        'max_elixir' => $max_elixir_now,
        'tower_cost' => $tower_cost_now,
        'events' => $events,
    ]);

} catch(Throwable $e) {
    if($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success'=>false, 'message'=>$e->getMessage()]);
}
?>