<?php
// game_actions.php
session_start();
require_once 'db_connect.php';
require_once 'grid_utils.php';
header('Content-Type: application/json');
// Point d'entrée API: toutes les actions de partie transitent par ce routeur.

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';
$game_id = $input['game_id'] ?? 0;
$user_id = $_SESSION['user_id'];
$force_lose = !empty($input['force_lose']);

if (!$user_id || !$game_id) {
    echo json_encode(['success' => false, 'message' => 'Erreur de session ou de partie.']);
    exit();
}

// Anti-abus: rate limit + vérif participant.
$spectator = false;
$minInterval = 0.25;
if ($action === 'generate_tower') $minInterval = 0.4;
if ($action === 'move_or_merge') $minInterval = 0.25;
if ($action === 'check_status') $minInterval = 0.3;
if ($action === 'submit_death') $minInterval = 1.0;
if ($action === 'disable_balatro_card') $minInterval = 1.5;
if ($action === 'disable_jokers_laugh_card') $minInterval = 1.5;
if ($action === 'explosion_destroy_random_unit') $minInterval = 1.0;
if ($action === 'cleanup_solo_enemies') $minInterval = 1.0;
if ($action === 'set_wave_progress') $minInterval = 0.6;
if ($action === 'get_wave_sync') $minInterval = 0.6;
if ($action === 'consume_enemy_wave_bonus') $minInterval = 0.4;

if (!isset($_SESSION['__rl_game_actions'][$user_id])) $_SESSION['__rl_game_actions'][$user_id] = [];
$nowTs = microtime(true);
$lastTs = (float)($_SESSION['__rl_game_actions'][$user_id][$game_id][$action] ?? 0.0);
if (($nowTs - $lastTs) < $minInterval) {
    echo json_encode(['success' => false, 'message' => 'Rate limit']);
    exit();
}
$_SESSION['__rl_game_actions'][$user_id][$game_id][$action] = $nowTs;

// Vérifie que le joueur fait bien partie de la partie (robustesse / anti-forge).
$stmtPart = $pdo->prepare("SELECT Player1_ID, Player2_ID, Status FROM game_sessions WHERE ID_Game = ?");
$stmtPart->execute([$game_id]);
$g = $stmtPart->fetch(PDO::FETCH_ASSOC);
if (!$g) { echo json_encode(['success'=>false,'message'=>'Partie introuvable']); exit(); }
$p1 = (int)($g['Player1_ID'] ?? 0);
$p2 = (int)($g['Player2_ID'] ?? 0);
if ($user_id !== $p1 && $user_id !== $p2) { echo json_encode(['success'=>false,'message'=>'Non autorisé']); exit(); }

if ($action === 'get_legend_state') $minInterval = 0.2;
if ($action === 'activate_legend') $minInterval = 0.8;

function __legend_cols($user_id, $p1) {
    $isP1 = ((int)$user_id === (int)$p1);
    return [
        'is_p1' => $isP1,
        'wave_col' => $isP1 ? 'Player1_Wave' : 'Player2_Wave',
        'ready_col' => $isP1 ? 'Player1_Ready' : 'Player2_Ready',
        'legend_col' => $isP1 ? 'Player1_Legend' : 'Player2_Legend',
        'opp_legend_col' => $isP1 ? 'Player2_Legend' : 'Player1_Legend',
        'opp_ready_col' => $isP1 ? 'Player2_Ready' : 'Player1_Ready',
    ];
}

function __load_grid_2d($pdo, $uid, $gid) {
    $stmt = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
    $stmt->execute([(int)$uid, (int)$gid]);
    $raw = json_decode($stmt->fetchColumn(), true);
    return grid_normalize($raw);
}

function __save_grid_2d($pdo, $uid, $gid, $grid) {
    $stmt = $pdo->prepare("UPDATE player_grids SET Grid_State = ? WHERE ID_Users = ? AND ID_Game = ?");
    $stmt->execute([json_encode($grid), (int)$uid, (int)$gid]);
}

function __legend_apply_azir_wave($pdo, $game_id, $user_id, $waveNum) {
    $grid = __load_grid_2d($pdo, $user_id, $game_id);

    // Azir ne doit pas saturer la grille: on retire ses anciennes invocations avant d'en créer une nouvelle.
    for ($i = 0; $i < 32; $i++) {
        [$rr, $cc] = grid_index_to_rc($i);
        $cell = $grid[$rr][$cc] ?? null;
        if (is_array($cell) && !empty($cell['azir_spawned'])) {
            $grid[$rr][$cc] = null;
        }
    }

    $empty = [];
    for ($i = 0; $i < 32; $i++) {
        [$r, $c] = grid_index_to_rc($i);
        if (empty($grid[$r][$c])) $empty[] = $i;
    }
    if (empty($empty)) return false;

    $stmtDeck = $pdo->prepare("SELECT ID_Unit FROM user_deck WHERE ID_Users = ?");
    $stmtDeck->execute([(int)$user_id]);
    $deck = $stmtDeck->fetchAll(PDO::FETCH_COLUMN);
    $deck = array_values(array_map('intval', is_array($deck) ? $deck : []));
    if (empty($deck)) return false;

    $idx = (int)$empty[array_rand($empty)];
    $unitId = (int)$deck[array_rand($deck)];
    $level = min(5, 2 + (int)floor(max(0, $waveNum - 1) / 20));

    [$r, $c] = grid_index_to_rc($idx);
    $grid[$r][$c] = ['id' => $unitId, 'level' => $level, 'azir_spawned' => 1];
    __save_grid_2d($pdo, $user_id, $game_id, $grid);
    return true;
}

function __legend_tick_and_state($pdo, $game_id, $user_id, $p1, $p2) {
    $cols = __legend_cols($user_id, $p1);
    $stmt = $pdo->prepare("SELECT {$cols['legend_col']} AS legend_id, {$cols['ready_col']} AS ready_val, {$cols['wave_col']} AS my_wave FROM game_sessions WHERE ID_Game = ? LIMIT 1");
    $stmt->execute([(int)$game_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['legend_id' => 0, 'ready' => 0, 'cd_left' => 0, 'name' => null, 'actif' => null, 'passive' => null, 'cooldown' => 0, 'my_wave' => 1];

    $legendId = (int)($row['legend_id'] ?? 0);
    $ready = (int)($row['ready_val'] ?? 0);
    $myWave = max(1, (int)($row['my_wave'] ?? 1));
    if ($legendId <= 0) {
        return ['legend_id' => 0, 'ready' => 0, 'cd_left' => 0, 'name' => null, 'actif' => null, 'passive' => null, 'cooldown' => 0, 'my_wave' => $myWave];
    }

    $stmtLegend = $pdo->prepare("SELECT legend_name, passive, actif, cooldown FROM legend WHERE ID_Legend = ? LIMIT 1");
    $stmtLegend->execute([$legendId]);
    $legend = $stmtLegend->fetch(PDO::FETCH_ASSOC);
    if (!$legend) {
        return ['legend_id' => 0, 'ready' => 0, 'cd_left' => 0, 'name' => null, 'actif' => null, 'passive' => null, 'cooldown' => 0, 'my_wave' => $myWave];
    }

    if (!isset($_SESSION['legend_cd'])) $_SESSION['legend_cd'] = [];
    if (!isset($_SESSION['legend_cd'][$game_id])) $_SESSION['legend_cd'][$game_id] = [];
    if (!isset($_SESSION['legend_cd'][$game_id][$user_id])) $_SESSION['legend_cd'][$game_id][$user_id] = 0;
    if (!isset($_SESSION['legend_last_wave'])) $_SESSION['legend_last_wave'] = [];
    if (!isset($_SESSION['legend_last_wave'][$game_id])) $_SESSION['legend_last_wave'][$game_id] = [];
    if (!isset($_SESSION['legend_last_wave'][$game_id][$user_id])) $_SESSION['legend_last_wave'][$game_id][$user_id] = $myWave;

    $prevWave = (int)$_SESSION['legend_last_wave'][$game_id][$user_id];
    $delta = max(0, $myWave - $prevWave);
    $cdLeft = (int)$_SESSION['legend_cd'][$game_id][$user_id];
    if ($ready === -1) {
        $kw = (int)($_SESSION['legend_kindred_wave'][$game_id][$user_id] ?? $myWave);
        if ($myWave > $kw) {
            $ready = 0;
            $pdo->prepare("UPDATE game_sessions SET {$cols['ready_col']} = 0 WHERE ID_Game = ?")->execute([$game_id]);
        }
    }

    if ($delta > 0 && $cdLeft > 0) {
        $cdLeft = max(0, $cdLeft - $delta);
        $_SESSION['legend_cd'][$game_id][$user_id] = $cdLeft;
        if ($cdLeft === 0) {
            $pdo->prepare("UPDATE game_sessions SET {$cols['ready_col']} = 1 WHERE ID_Game = ?")->execute([$game_id]);
            $ready = 1;
        }
    }
    // Robustesse: si la partie démarre avec ready=0 mais aucun cooldown actif,
    // on débloque l'actif pour éviter un état bloqué "CD 0".
    if ($ready === 0 && $cdLeft <= 0) {
        $pdo->prepare("UPDATE game_sessions SET {$cols['ready_col']} = 1 WHERE ID_Game = ?")->execute([$game_id]);
        $ready = 1;
    }
    $_SESSION['legend_last_wave'][$game_id][$user_id] = $myWave;

    // Passif Azir: création d'une unité à chaque manche.
    // Important: on applique aussi à l'initialisation (premier poll) pour éviter "Azir ne fait rien" en solo.
    $lname = (string)($legend['legend_name'] ?? '');
    if (strcasecmp($lname, 'Azir') === 0) {
        if (!isset($_SESSION['legend_azir_last_wave'][$game_id][$user_id])) {
            $_SESSION['legend_azir_last_wave'][$game_id][$user_id] = max(0, $myWave - 1);
        }
        $lastApplied = (int)($_SESSION['legend_azir_last_wave'][$game_id][$user_id] ?? 0);
        for ($w = $lastApplied + 1; $w <= $myWave; $w++) {
            __legend_apply_azir_wave($pdo, $game_id, $user_id, $w);
        }
        $_SESSION['legend_azir_last_wave'][$game_id][$user_id] = $myWave;
    }

    return [
        'legend_id' => $legendId,
        'ready' => (int)$ready,
        'cd_left' => (int)$_SESSION['legend_cd'][$game_id][$user_id],
        'name' => (string)($legend['legend_name'] ?? ''),
        'actif' => (string)($legend['actif'] ?? ''),
        'passive' => (string)($legend['passive'] ?? ''),
        'cooldown' => (int)($legend['cooldown'] ?? 0),
        'my_wave' => $myWave,
    ];
}

// ==========================================
// ACTION 1 : GÉNÉRER UNE TOUR
// ==========================================
if($action === 'generate_tower') {
    try {
        // --- ÉCONOMIE ÉLIXIR (server-side) ---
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
        $dt = $now - ($_SESSION['game_data'][$game_id]['last_update'] ?? $now);
        if ($dt > 0) {
            $regen = ($_SESSION['game_data'][$game_id]['regen_per_sec'] ?? 2.0) * $dt;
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
            $_SESSION['game_data'][$game_id]['tower_cost_last_decay'] = (float)($_SESSION['game_data'][$game_id]['tower_cost_last_decay'] ?? $now) + $elapsedDecaySec;
        }

        $towerCost = (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? 10);
        $inc = (int)($_SESSION['game_data'][$game_id]['tower_cost_increment'] ?? 10);

        if (($_SESSION['game_data'][$game_id]['elixir'] ?? 0) < $towerCost) {
            echo json_encode([
                'success' => false,
                'message' => 'Pas assez d’élixir.',
                'elixir' => (int)floor($_SESSION['game_data'][$game_id]['elixir']),
                'max_elixir' => (int)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999),
                'tower_cost' => $towerCost,
            ]);
            exit();
        }

        $stmt_deck = $pdo->prepare("SELECT ID_Unit FROM user_deck WHERE ID_Users = ?");
        $stmt_deck->execute([$user_id]);
        $deck = $stmt_deck->fetchAll(PDO::FETCH_ASSOC);

        // Cartes désactivées (Balatro)
        $disabled = $_SESSION['disabled_deck_units'][$game_id][$user_id] ?? [];
        if (!empty($disabled)) {
            $deck = array_values(array_filter($deck, function ($u) use ($disabled) {
                return !in_array((int)$u['ID_Unit'], $disabled, true);
            }));
        }

        if(empty($deck)) {
            echo json_encode(['success'=>false, 'message'=>'Votre deck est vide !']);
            exit();
        }

        $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users=? AND ID_Game=?");
        $stmt_grid->execute([$user_id, $game_id]);
        $gridRaw = json_decode($stmt_grid->fetchColumn(), true);
        $grid = grid_normalize($gridRaw);
        
        $empty_indices = [];
        for ($i = 0; $i < 32; $i++) {
            [$r, $c] = grid_index_to_rc($i);
            if (empty($grid[$r][$c])) $empty_indices[] = $i;
        }

        if(count($empty_indices) > 0) {
            $randomIndex = $empty_indices[array_rand($empty_indices)];
            $randomUnit = $deck[array_rand($deck)];

            [$rr, $cc] = grid_index_to_rc((int)$randomIndex);
            $grid[$rr][$cc] = [
                'id' => (int)$randomUnit['ID_Unit'],
                'level' => 1,
            ];

            $new_json = json_encode($grid);
            $pdo->prepare("UPDATE player_grids SET Grid_State=? WHERE ID_Users=? AND ID_Game=?")->execute([$new_json, $user_id, $game_id]);

            // Débit élixir + augmentation du coût de génération pour la prochaine tour.
            $_SESSION['game_data'][$game_id]['elixir'] -= $towerCost;
            $nextTowerCost = max($softCap, $towerCost + $inc);
            $_SESSION['game_data'][$game_id]['tower_generation_cost'] = $nextTowerCost;
            
            echo json_encode([
                'success'=>true,
                'action_type'=>'generated',
                'elixir' => (int)floor($_SESSION['game_data'][$game_id]['elixir']),
                'max_elixir' => (int)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999),
                'tower_cost' => (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? $nextTowerCost),
            ]);
        } else {
            echo json_encode(['success'=>false, 'message'=>'Grille pleine !']);
        }
    } catch(Exception $e) {
        echo json_encode(['success'=>false, 'message'=>$e->getMessage()]);
    }
} 
// ==========================================
// ACTION 2 : DÉPLACER, ÉCHANGER OU FUSIONNER
// ==========================================
elseif ($action === 'move_or_merge') {
    try {
        $from = isset($input['from']) ? intval($input['from']) : -1;
        $to = isset($input['to']) ? intval($input['to']) : -1;

        if ($from < 0 || $from > 31 || $to < 0 || $to > 31 || $from === $to) {
            echo json_encode(['success' => false, 'message' => 'Positions invalides.']);
            exit();
        }

        $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users=? AND ID_Game=?");
        $stmt_grid->execute([$user_id, $game_id]);
        $grid_json = $stmt_grid->fetchColumn();

        if (!$grid_json) {
            echo json_encode(['success' => false, 'message' => 'Grille introuvable.']);
            exit();
        }

        $grid = json_decode($grid_json, true);
        $grid = grid_normalize($grid);

        [$fr, $fc] = grid_index_to_rc((int)$from);
        [$tr, $tc] = grid_index_to_rc((int)$to);

        if (empty($grid[$fr][$fc])) {
            echo json_encode(['success' => false, 'message' => 'Case vide.']);
            exit();
        }

        $source = $grid[$fr][$fc];
        $target = $grid[$tr][$tc] ?? null;

        // Les invocations d'Azir sont fixes: interdit de les déplacer/échanger/fusionner.
        if (!empty($source['azir_spawned']) || (!empty($target) && !empty($target['azir_spawned']))) {
            echo json_encode(['success' => false, 'message' => "L'invocation d'Azir ne peut pas être déplacée ni fusionnée."]);
            exit();
        }
        
        $action_taken = '';

        if (empty($target)) {
            $grid[$tr][$tc] = $source;
            $grid[$fr][$fc] = null;
            $action_taken = 'moved';
        } 
        elseif (isset($source['id'], $target['id']) && $source['id'] == $target['id'] && 
                isset($source['level'], $target['level']) && $source['level'] == $target['level']) {
            
            $grid[$tr][$tc]['level'] += 1;
            if (!empty($source['azir_spawned']) || !empty($target['azir_spawned'])) {
                $grid[$tr][$tc]['azir_spawned'] = 1;
            }
            $grid[$fr][$fc] = null;
            $action_taken = 'merged';

            // Reset du cooldown de la case fusionnée pour éviter l'impression de "tour inactive".
            if (!isset($_SESSION['tower_cooldowns'][$game_id][$user_id])) {
                $_SESSION['tower_cooldowns'][$game_id][$user_id] = [];
            }
            $_SESSION['tower_cooldowns'][$game_id][$user_id][$to] = 0.0;
            unset($_SESSION['tower_cooldowns'][$game_id][$user_id][$from]);
        } 
        else {
            $grid[$tr][$tc] = $source;
            $grid[$fr][$fc] = $target;
            $action_taken = 'swapped';
        }

        $new_json = json_encode($grid);
        $pdo->prepare("UPDATE player_grids SET Grid_State=? WHERE ID_Users=? AND ID_Game=?")->execute([$new_json, $user_id, $game_id]);

        echo json_encode(['success' => true, 'action_type' => $action_taken]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 3 : VÉRIFIER L'ÉTAT DU JEU (RÉCOMPENSES)
// ==========================================
elseif ($action === 'check_status') {
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM game_sessions WHERE ID_Game = ? FOR UPDATE");
        $stmt->execute([$game_id]);
        $game = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($game) {
            $my_hp = ($game['Player1_ID'] == $user_id) ? $game['Player1_HP'] : $game['Player2_HP'];
            $opp_hp = ($game['Player1_ID'] == $user_id) ? $game['Player2_HP'] : $game['Player1_HP'];
            
            $is_finished = ($game['Status'] === 'finished');
            $is_winner = false;
            $reward_gold = 0;

            // Si quelqu'un est mort et que la partie n'est pas encore cloturée
            if (!$is_finished && ($my_hp <= 0 || $opp_hp <= 0)) {
                
                // Déterminer qui gagne (celui qui a des HP > 0)
                $winner_id = ($game['Player1_HP'] > 0) ? $game['Player1_ID'] : (($game['Player2_HP'] > 0) ? $game['Player2_ID'] : 0);
                $loser_id = ($game['Player1_HP'] <= 0) ? $game['Player1_ID'] : (($game['Player2_HP'] <= 0) ? $game['Player2_ID'] : 0);

                // Donner les récompenses (150 pour la victoire, 30 pour la défaite).
                if ($winner_id) {
                    $pdo->prepare("UPDATE users SET Gold = Gold + 150 WHERE ID_Users = ?")->execute([$winner_id]);
                }
                if ($loser_id) {
                    $pdo->prepare("UPDATE users SET Gold = Gold + 30 WHERE ID_Users = ?")->execute([$loser_id]);
                }

                // Clôturer la partie
                $pdo->prepare("UPDATE game_sessions SET Status = 'finished' WHERE ID_Game = ?")->execute([$game_id]);
                $is_finished = true;
            }

            $pdo->commit();

            // Si la partie est finie, on informe l'interface de notre statut
            if ($is_finished) {
                if ($my_hp > 0 && $opp_hp <= 0) {
                    $is_winner = true;
                    $reward_gold = 150;
                } else {
                    $is_winner = false;
                    $reward_gold = 30;
                }
            }

            echo json_encode([
                'success' => true, 
                'my_hp' => intval($my_hp), 
                'status' => $is_finished ? 'finished' : 'playing',
                'is_winner' => $is_winner,
                'reward_gold' => $reward_gold
            ]);

        } else {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Partie introuvable.']);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 4 : SOUMETTRE SA MORT (1 SEULE ÉCRITURE EN FIN)
// ==========================================
elseif ($action === 'submit_death') {
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT * FROM game_sessions WHERE ID_Game = ? FOR UPDATE");
        $stmt->execute([$game_id]);
        $game = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$game) { $pdo->rollBack(); echo json_encode(['success'=>false, 'message'=>'Partie introuvable.']); exit(); }

        $p1 = (int)($game['Player1_ID'] ?? 0);
        $p2 = (int)($game['Player2_ID'] ?? 0);
        $myCol = ((int)$user_id === $p1) ? 'Player1_HP' : 'Player2_HP';
        $oppCol = ($myCol === 'Player1_HP') ? 'Player2_HP' : 'Player1_HP';
        $myLegendCol = ((int)$user_id === $p1) ? 'Player1_Legend' : 'Player2_Legend';
        $myLegendId = (int)($game[$myLegendCol] ?? 0);

        // Si déjà fini, renvoyer l'état
        $is_finished = (($game['Status'] ?? '') === 'finished');
        if (!$is_finished) {
            // Passif Karthus: empêche la mort une fois par partie.
            if (!$force_lose && $myLegendId > 0) {
                $stmtL = $pdo->prepare("SELECT legend_name FROM legend WHERE ID_Legend = ? LIMIT 1");
                $stmtL->execute([$myLegendId]);
                $lname = (string)($stmtL->fetchColumn() ?: '');
                if (strcasecmp($lname, 'Karthus') === 0) {
                    if (!isset($_SESSION['legend_karthus_revive_used'][$game_id][$user_id])) {
                        $_SESSION['legend_karthus_revive_used'][$game_id][$user_id] = false;
                    }
                    if (!$_SESSION['legend_karthus_revive_used'][$game_id][$user_id]) {
                        $_SESSION['legend_karthus_revive_used'][$game_id][$user_id] = true;
                        $pdo->prepare("UPDATE game_sessions SET $myCol = GREATEST($myCol, 1) WHERE ID_Game = ?")->execute([$game_id]);
                        $pdo->commit();
                        echo json_encode([
                            'success' => true,
                            'my_hp' => 1,
                            'status' => 'playing',
                            'is_winner' => false,
                            'reward_gold' => 0,
                            'karthus_revive' => true
                        ]);
                        exit();
                    }
                }
            }

            // Met mon HP à 0 (idempotent)
            $pdo->prepare("UPDATE game_sessions SET $myCol = 0 WHERE ID_Game = ?")->execute([$game_id]);

            // Re-fetch pour déterminer le gagnant proprement
            $stmt2 = $pdo->prepare("SELECT Player1_ID, Player2_ID, Player1_HP, Player2_HP, Status FROM game_sessions WHERE ID_Game = ? FOR UPDATE");
            $stmt2->execute([$game_id]);
            $g2 = $stmt2->fetch(PDO::FETCH_ASSOC);

            $p1hp = (int)($g2['Player1_HP'] ?? 0);
            $p2hp = (int)($g2['Player2_HP'] ?? 0);
            $winner_id = ($p1hp > 0) ? (int)($g2['Player1_ID'] ?? 0) : (($p2hp > 0) ? (int)($g2['Player2_ID'] ?? 0) : 0);
            $loser_id = ($p1hp <= 0 && $p2hp > 0) ? (int)($g2['Player1_ID'] ?? 0) : (($p2hp <= 0 && $p1hp > 0) ? (int)($g2['Player2_ID'] ?? 0) : (int)$user_id);

            if ($winner_id) {
                $pdo->prepare("UPDATE users SET Gold = Gold + 150 WHERE ID_Users = ?")->execute([$winner_id]);
            }
            if ($loser_id) {
                $pdo->prepare("UPDATE users SET Gold = Gold + 30 WHERE ID_Users = ?")->execute([$loser_id]);
            }
            $pdo->prepare("UPDATE game_sessions SET Status = 'finished' WHERE ID_Game = ?")->execute([$game_id]);
            $is_finished = true;
        }

        // Etat final pour ce joueur
        $stmtF = $pdo->prepare("SELECT Player1_ID, Player2_ID, Player1_HP, Player2_HP, Status FROM game_sessions WHERE ID_Game = ?");
        $stmtF->execute([$game_id]);
        $gf = $stmtF->fetch(PDO::FETCH_ASSOC);
        $my_hp = ((int)$user_id === (int)($gf['Player1_ID'] ?? 0)) ? (int)($gf['Player1_HP'] ?? 0) : (int)($gf['Player2_HP'] ?? 0);
        $opp_hp = ((int)$user_id === (int)($gf['Player1_ID'] ?? 0)) ? (int)($gf['Player2_HP'] ?? 0) : (int)($gf['Player1_HP'] ?? 0);
        $is_winner = ($my_hp > 0 && $opp_hp <= 0);
        $reward_gold = $is_winner ? 150 : 30;

        $pdo->commit();
        echo json_encode([
            'success' => true,
            'my_hp' => $my_hp,
            'status' => (($gf['Status'] ?? '') === 'finished') ? 'finished' : 'playing',
            'is_winner' => $is_winner,
            'reward_gold' => $reward_gold,
        ]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 4 : BALATRO (désactive 1 carte deck)
// ==========================================
elseif ($action === 'disable_balatro_card') {
    try {
        if (!isset($_SESSION['disabled_deck_units'][$game_id][$user_id])) {
            $_SESSION['disabled_deck_units'][$game_id][$user_id] = [];
        }
        $disabled = $_SESSION['disabled_deck_units'][$game_id][$user_id];
        $disabledSet = array_flip(array_map('intval', is_array($disabled) ? $disabled : []));

        $stmt_deck = $pdo->prepare("SELECT ID_Unit FROM user_deck WHERE ID_Users = ?");
        $stmt_deck->execute([$user_id]);
        $deckIds = $stmt_deck->fetchAll(PDO::FETCH_COLUMN);
        $deckIds = array_map('intval', is_array($deckIds) ? $deckIds : []);

        $available = array_values(array_filter($deckIds, function($id) use ($disabledSet) {
            return !isset($disabledSet[(int)$id]);
        }));

        if (empty($available)) {
            echo json_encode(['success' => true, 'applied' => false, 'disabled_unit_id' => null]);
            exit();
        }

        $pick = $available[array_rand($available)];
        $_SESSION['disabled_deck_units'][$game_id][$user_id][] = (int)$pick;

        echo json_encode(['success' => true, 'applied' => true, 'disabled_unit_id' => (int)$pick]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 5 : JOKERLAUGH (une seule carte total)
// ==========================================
elseif ($action === 'disable_jokers_laugh_card') {
    try {
        if (!isset($_SESSION['joker_laugh_disabled_done'][$game_id][$user_id])) {
            $_SESSION['joker_laugh_disabled_done'][$game_id][$user_id] = false;
        }
        $done = (bool)$_SESSION['joker_laugh_disabled_done'][$game_id][$user_id];
        if ($done) {
            echo json_encode(['success' => true, 'applied' => false, 'disabled_unit_id' => null]);
            exit();
        }

        if (!isset($_SESSION['disabled_deck_units'][$game_id][$user_id])) {
            $_SESSION['disabled_deck_units'][$game_id][$user_id] = [];
        }
        $disabled = $_SESSION['disabled_deck_units'][$game_id][$user_id];
        $disabledSet = array_flip(array_map('intval', is_array($disabled) ? $disabled : []));

        $stmt_deck = $pdo->prepare("SELECT ID_Unit FROM user_deck WHERE ID_Users = ?");
        $stmt_deck->execute([$user_id]);
        $deckIds = $stmt_deck->fetchAll(PDO::FETCH_COLUMN);
        $deckIds = array_map('intval', is_array($deckIds) ? $deckIds : []);

        $available = array_values(array_filter($deckIds, function($id) use ($disabledSet) {
            return !isset($disabledSet[(int)$id]);
        }));

        $pick = null;
        if (!empty($available)) {
            $pick = $available[array_rand($available)];
            $_SESSION['disabled_deck_units'][$game_id][$user_id][] = (int)$pick;
        }

        // Selon la règle 2.B: une seule désactivation au total
        // (même si aucune carte n'était disponible au moment du tirage).
        $_SESSION['joker_laugh_disabled_done'][$game_id][$user_id] = true;

        echo json_encode([
            'success' => true,
            'applied' => $pick !== null,
            'disabled_unit_id' => $pick !== null ? (int)$pick : null,
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 6 : EXPLOSION (détruit 1 unité au hasard)
// ==========================================
elseif ($action === 'explosion_destroy_random_unit') {
    try {
        $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users=? AND ID_Game=?");
        $stmt_grid->execute([$user_id, $game_id]);
        $grid_json = $stmt_grid->fetchColumn();
        $gridRaw = $grid_json ? json_decode($grid_json, true) : null;
        $grid = $gridRaw ? grid_normalize($gridRaw) : null;
        if (!is_array($grid)) {
            echo json_encode(['success' => true, 'applied' => false, 'destroyed_index' => null]);
            exit();
        }

        $occupied = [];
        for ($i = 0; $i < 32; $i++) {
            [$r, $c] = grid_index_to_rc($i);
            $cell = $grid[$r][$c] ?? null;
            if (!empty($cell) && is_array($cell) && !empty($cell['id'])) $occupied[] = (int)$i;
        }
        if (empty($occupied)) {
            echo json_encode(['success' => true, 'applied' => false, 'destroyed_index' => null]);
            exit();
        }

        $killIdx = $occupied[array_rand($occupied)];
        [$kr, $kc] = grid_index_to_rc((int)$killIdx);
        $grid[$kr][$kc] = null;

        $new_json = json_encode($grid);
        $pdo->prepare("UPDATE player_grids SET Grid_State=? WHERE ID_Users=? AND ID_Game=?")
            ->execute([$new_json, $user_id, $game_id]);

        echo json_encode(['success' => true, 'applied' => true, 'destroyed_index' => (int)$killIdx]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 7 : CLEANUP SOLO (purge ennemis BDD)
// ==========================================
elseif ($action === 'cleanup_solo_enemies') {
    try {
        // Vérifie que la partie est bien en solo
        $stmt = $pdo->prepare("SELECT Player1_ID, Player2_ID FROM game_sessions WHERE ID_Game = ?");
        $stmt->execute([$game_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { echo json_encode(['success'=>false,'message'=>'Partie introuvable']); exit(); }

        $p2 = (int)($row['Player2_ID'] ?? 0);
        if ($p2 !== 0) {
            echo json_encode(['success'=>false,'message'=>'Not solo']);
            exit();
        }

        // Purge des ennemis stockés en BDD pour cette partie
        $pdo->prepare("DELETE FROM game_enemies WHERE ID_Game = ?")->execute([$game_id]);

        // Nettoyage session lié à cette partie (évite accumulation mémoire)
        unset($_SESSION['enemy_debuffs'][$game_id]);
        unset($_SESSION['enemy_last_move_f'][$game_id]);
        unset($_SESSION['enemy_firewall_hits'][$game_id]);
        unset($_SESSION['enemy_base_speed'][$game_id]);
        unset($_SESSION['firewall_trap_by_uid'][$game_id]);
        unset($_SESSION['disabled_deck_units'][$game_id][$user_id]);
        unset($_SESSION['joker_laugh_disabled_done'][$game_id][$user_id]);
        unset($_SESSION['tower_cooldowns'][$game_id][$user_id]);
        unset($_SESSION['tower_aura_last'][$game_id][$user_id]);
        unset($_SESSION['game_wave'][$game_id]);
        unset($_SESSION['game_data'][$game_id]);

        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 8 : WAVE SYNC (écrire sa wave/state)
// ==========================================
elseif ($action === 'set_wave_progress') {
    try {
        $wave = isset($input['wave']) ? (int)$input['wave'] : 1;
        if ($wave < 1) $wave = 1;

        $stmt = $pdo->prepare("SELECT Player1_ID, Player2_ID, Player1_Legend, Player2_Legend FROM game_sessions WHERE ID_Game = ?");
        $stmt->execute([$game_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { echo json_encode(['success'=>false,'message'=>'Partie introuvable']); exit(); }

        $p1id = (int)($row['Player1_ID'] ?? 0);
        $p2id = (int)($row['Player2_ID'] ?? 0);
        $isP1 = ((int)$user_id === $p1id);
        $myLegendId = (int)($isP1 ? ($row['Player1_Legend'] ?? 0) : ($row['Player2_Legend'] ?? 0));
        $oppUserId = (int)($isP1 ? $p2id : $p1id);
        if ((int)$user_id === $p1id) {
            $pdo->prepare("UPDATE game_sessions SET Player1_Wave = ? WHERE ID_Game = ?")->execute([$wave, $game_id]);
        } else {
            $pdo->prepare("UPDATE game_sessions SET Player2_Wave = ? WHERE ID_Game = ?")->execute([$wave, $game_id]);
        }

        // Passif Mordekaiser: toutes les 5 vagues, ajoute définitivement +3 dans Add_Enemies adverse.
        if ($oppUserId > 0 && $myLegendId > 0 && ($wave % 5) === 0) {
            $stmtLegend = $pdo->prepare("SELECT legend_name FROM legend WHERE ID_Legend = ? LIMIT 1");
            $stmtLegend->execute([$myLegendId]);
            $myLegendName = (string)($stmtLegend->fetchColumn() ?: '');
            if (strcasecmp($myLegendName, 'Mordekaiser') === 0) {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS game_morde_passive_ticks (
                        ID INT AUTO_INCREMENT PRIMARY KEY,
                        ID_Game INT NOT NULL,
                        ID_Player INT NOT NULL,
                        Wave_At INT NOT NULL,
                        UNIQUE KEY uniq_tick (ID_Game, ID_Player, Wave_At),
                        KEY idx_game (ID_Game)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                ");

                $stmtTick = $pdo->prepare("
                    INSERT IGNORE INTO game_morde_passive_ticks (ID_Game, ID_Player, Wave_At)
                    VALUES (?, ?, ?)
                ");
                $stmtTick->execute([$game_id, $user_id, $wave]);

                // Une seule fois par palier de vague.
                if ($stmtTick->rowCount() > 0) {
                    // Cible principale demandée par toi: table game_enemies (ID_Game, ID_Player, Add_Enemies).
                    $hasLegacyCols = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE()
                          AND TABLE_NAME = 'game_enemies'
                          AND COLUMN_NAME IN ('ID_Player', 'Add_Enemies')
                    ");
                    $hasLegacyCols->execute();
                    $hasLegacy = ((int)$hasLegacyCols->fetchColumn() >= 2);
                    if ($hasLegacy) {
                        $stmtUpdLegacy = $pdo->prepare("
                            UPDATE game_enemies
                            SET Add_Enemies = COALESCE(Add_Enemies, 0) + 3
                            WHERE ID_Game = ? AND ID_Player = ?
                        ");
                        $stmtUpdLegacy->execute([$game_id, $oppUserId]);
                        if ($stmtUpdLegacy->rowCount() <= 0) {
                            $stmtInsLegacy = $pdo->prepare("
                                INSERT INTO game_enemies (ID_Game, ID_Player, Add_Enemies)
                                VALUES (?, ?, 3)
                            ");
                            $stmtInsLegacy->execute([$game_id, $oppUserId]);
                        }
                    }

                    // Miroir de compatibilité pour les instances qui utilisent encore game_enemy_bonus.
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
                    $stmtBonus = $pdo->prepare("
                        INSERT INTO game_enemy_bonus (ID_Game, ID_Player, Add_Enemies)
                        VALUES (?, ?, 3)
                        ON DUPLICATE KEY UPDATE Add_Enemies = COALESCE(Add_Enemies, 0) + 3
                    ");
                    $stmtBonus->execute([$game_id, $oppUserId]);
                }
            }
        }
        echo json_encode(['success'=>true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 9 : WAVE SYNC (lire wave/state adverse)
// ==========================================
elseif ($action === 'get_wave_sync') {
    try {
        $stmt = $pdo->prepare("SELECT Player1_ID, Player2_ID, Player1_Wave, Player2_Wave FROM game_sessions WHERE ID_Game = ?");
        $stmt->execute([$game_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { echo json_encode(['success'=>false,'message'=>'Partie introuvable']); exit(); }

        $p1id = (int)($row['Player1_ID'] ?? 0);
        $p2id = (int)($row['Player2_ID'] ?? 0);
        $isP1 = ((int)$user_id === $p1id);

        $my_wave = (int)($isP1 ? ($row['Player1_Wave'] ?? 0) : ($row['Player2_Wave'] ?? 0));
        $opp_wave = (int)($isP1 ? ($row['Player2_Wave'] ?? 0) : ($row['Player1_Wave'] ?? 0));

        // Solo: pas d'adversaire => on considère opp_wave = my_wave (ne bloque pas)
        if (empty($p2id)) {
            $opp_wave = $my_wave;
        }

        echo json_encode([
            'success' => true,
            'my_wave' => $my_wave,
            'opp_wave' => $opp_wave,
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 10 : BONUS DE VAGUE (lire Add_Enemies courant)
// ==========================================
elseif ($action === 'consume_enemy_wave_bonus') {
    try {
        $pdo->beginTransaction();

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

        $stmtMain = $pdo->prepare("
            SELECT Add_Enemies
            FROM game_enemy_bonus
            WHERE ID_Game = ? AND ID_Player = ?
            FOR UPDATE
        ");
        $stmtMain->execute([$game_id, $user_id]);
        $mainVal = $stmtMain->fetchColumn();
        $mainExtra = max(0, (int)($mainVal ?? 0));
        if ($mainVal === false) {
            $pdo->prepare("
                INSERT INTO game_enemy_bonus (ID_Game, ID_Player, Add_Enemies)
                VALUES (?, ?, NULL)
            ")->execute([$game_id, $user_id]);
        }

        $hasLegacyCols = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'game_enemies'
              AND COLUMN_NAME IN ('ID_Player', 'Add_Enemies')
        ");
        $hasLegacyCols->execute();
        $hasLegacy = ((int)$hasLegacyCols->fetchColumn() >= 2);

        $legacyExtra = 0;
        if ($hasLegacy) {
            $stmtLegacy = $pdo->prepare("
                SELECT Add_Enemies
                FROM game_enemies
                WHERE ID_Game = ? AND ID_Player = ?
                FOR UPDATE
            ");
            $stmtLegacy->execute([$game_id, $user_id]);
            $legacyRows = $stmtLegacy->fetchAll(PDO::FETCH_COLUMN);
            foreach ($legacyRows as $legacyVal) {
                $legacyExtra += max(0, (int)($legacyVal ?? 0));
            }
        }

        $extra = ($mainExtra > 0) ? $mainExtra : $legacyExtra;

        $pdo->commit();
        echo json_encode(['success' => true, 'add_enemies' => (int)$extra]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage(), 'add_enemies' => 0]);
    }
}
// ==========================================
// ACTION 11 : LÉGENDE (état/cooldown)
// ==========================================
elseif ($action === 'get_legend_state') {
    try {
        $state = __legend_tick_and_state($pdo, $game_id, $user_id, $p1, $p2);
        if ($state['legend_id'] <= 0) {
            echo json_encode(['success' => true, 'has_legend' => false]);
            exit();
        }
        echo json_encode([
            'success' => true,
            'has_legend' => true,
            'legend_id' => (int)$state['legend_id'],
            'legend_name' => (string)$state['name'],
            'ready' => (int)$state['ready'],
            'cooldown_left' => (int)$state['cd_left'],
            'my_wave' => (int)$state['my_wave'],
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
// ==========================================
// ACTION 12 : LÉGENDE (activation actif)
// ==========================================
elseif ($action === 'activate_legend') {
    try {
        $state = __legend_tick_and_state($pdo, $game_id, $user_id, $p1, $p2);
        if ($state['legend_id'] <= 0) {
            echo json_encode(['success' => false, 'message' => 'Aucune légende équipée']);
            exit();
        }
        if ((int)$state['ready'] !== 1) {
            echo json_encode(['success' => false, 'message' => 'Compétence en recharge', 'cooldown_left' => (int)$state['cd_left']]);
            exit();
        }

        $legendName = (string)$state['name'];
        $cols = __legend_cols($user_id, $p1);
        $oppUserId = ((int)$user_id === (int)$p1) ? (int)$p2 : (int)$p1;
        $effect = null;
        $applied = false;

        if (!isset($_SESSION['legend_cd'][$game_id][$user_id])) $_SESSION['legend_cd'][$game_id][$user_id] = 0;
        $_SESSION['legend_cd'][$game_id][$user_id] = (int)$state['cooldown'];
        $nextReadyValue = 0;

        if (strcasecmp($legendName, 'Kindred') === 0) {
            $_SESSION['legend_kindred_wave'][$game_id][$user_id] = (int)$state['my_wave'];
            $nextReadyValue = -1; // Immunité active pour la vague en cours.
            $effect = 'immunity_wave';
            $applied = true;
        } elseif (strcasecmp($legendName, 'Mordekaiser') === 0) {
            // Mordekaiser est désormais passif uniquement (plus d'activation active).
            $_SESSION['legend_cd'][$game_id][$user_id] = 0;
            $nextReadyValue = 1;
            $effect = 'passive_only';
            $applied = false;
        } elseif (strcasecmp($legendName, 'Karthus') === 0) {
            if ($oppUserId > 0) {
                $grid = __load_grid_2d($pdo, $oppUserId, $game_id);
                $occupied = [];
                for ($i = 0; $i < 32; $i++) {
                    [$r, $c] = grid_index_to_rc($i);
                    if (!empty($grid[$r][$c])) $occupied[] = $i;
                }
                if (!empty($occupied)) {
                    $kill = (int)$occupied[array_rand($occupied)];
                    [$rr, $cc] = grid_index_to_rc($kill);
                    $grid[$rr][$cc] = null;
                    __save_grid_2d($pdo, $oppUserId, $game_id, $grid);
                    $effect = 'destroy_enemy_tower';
                    $applied = true;
                }
            }
        } elseif (strcasecmp($legendName, 'Ornn') === 0) {
            $grid = __load_grid_2d($pdo, $user_id, $game_id);
            $occupied = [];
            for ($i = 0; $i < 32; $i++) {
                [$r, $c] = grid_index_to_rc($i);
                if (!empty($grid[$r][$c])) $occupied[] = $i;
            }
            if (!empty($occupied)) {
                $pick = (int)$occupied[array_rand($occupied)];
                [$rr, $cc] = grid_index_to_rc($pick);
                $curLvl = (int)($grid[$rr][$cc]['level'] ?? 1);
                $grid[$rr][$cc]['level'] = $curLvl + 1;
                __save_grid_2d($pdo, $user_id, $game_id, $grid);
                $effect = 'upgrade_ally_tower';
                $applied = true;
            }
        } else {
            $effect = 'no_active_effect';
        }

        $pdo->prepare("UPDATE game_sessions SET {$cols['ready_col']} = ? WHERE ID_Game = ?")->execute([$nextReadyValue, $game_id]);

        echo json_encode([
            'success' => true,
            'applied' => $applied,
            'effect' => $effect,
            'legend_name' => $legendName,
            'cooldown_left' => (int)$_SESSION['legend_cd'][$game_id][$user_id],
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
else {
    echo json_encode(['success'=>false, 'message'=>'Action non reconnue.']);
}
?>