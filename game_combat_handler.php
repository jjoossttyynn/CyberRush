<?php
// game_combat_handler.php
ini_set('display_errors', 0);
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

$game_id = $_POST['game_id'] ?? 0;
$user_id = $_SESSION['user_id'] ?? 0;
if(!$game_id || !$user_id) die(json_encode(['success'=>false]));

$actions = [];

try {
    $pdo->beginTransaction();
    $now = microtime(true);

    // --- IDENTIFICATION DU JOUEUR ---
    $stmt_player = $pdo->prepare("SELECT Player1_ID FROM game_sessions WHERE ID_Game = ?");
    $stmt_player->execute([$game_id]);
    $session_data = $stmt_player->fetch(PDO::FETCH_ASSOC);
    
    if (!$session_data) throw new Exception("Partie introuvable");
    $my_target_col = ($session_data['Player1_ID'] == $user_id) ? 'Player1_HP' : 'Player2_HP';

    // 1. Récupération de la Grille du joueur
    $grid_req = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
    $grid_req->execute([$user_id, $game_id]);
    $grid_state = $grid_req->fetchColumn();
    $grid = $grid_state ? json_decode($grid_state, true) : null;

    // --- STATS DES TOURS DEPUIS LA BDD ---
    // On charge toutes les unités une seule fois pour ne pas spammer la base de données
    $units_req = $pdo->query("SELECT * FROM units");
    $units_db = $units_req->fetchAll(PDO::FETCH_ASSOC);
    
    // On crée un dictionnaire facile d'accès basé sur l'ID
    $units_stats = [];
    foreach($units_db as $u) {
        $units_stats[(int)$u['ID_Unit']] = $u;
    }

    // --- STATS DES ENNEMIS (HP / SPEED / REWARD / PASSIVE) ---
    $enemies_stats = [];
    $enemies_req2 = $pdo->query("SELECT ID_Enemy, Name, Base_HP, Movement_Speed, Reward_Elixir, Difficulty, Passive FROM enemies");
    foreach ($enemies_req2->fetchAll(PDO::FETCH_ASSOC) as $eRow) {
        $enemies_stats[(int)$eRow['ID_Enemy']] = $eRow;
    }

    // Lookup Virus (pour Spawn)
    $virus_id = null;
    foreach ($enemies_stats as $eid => $erow) {
        if (strcasecmp($erow['Name'] ?? '', 'Virus') === 0) { $virus_id = $eid; break; }
    }

    // 2. Récupération des Ennemis (Ton camp uniquement)
    $enemies_req = $pdo->prepare("SELECT * FROM game_enemies WHERE ID_Game = ? AND Target_Player_HP_Column = ? ORDER BY Current_Path_Step DESC");
    $enemies_req->execute([$game_id, $my_target_col]);
    $enemies = $enemies_req->fetchAll(PDO::FETCH_ASSOC);

    // Indexation pour faciliter le multi-cible / AOE
    $enemyOrder = [];
    $enemiesById = [];
    foreach ($enemies as $row) {
        $eid = (int)$row['ID_GameEnemy'];
        $enemyOrder[] = $eid;
        $enemiesById[$eid] = $row;
    }

    // Debuffs temporaires (ex: slow)
    if (!isset($_SESSION['enemy_debuffs'][$game_id])) {
        $_SESSION['enemy_debuffs'][$game_id] = [];
    }

    if($grid && count($enemyOrder) > 0) {
        foreach($grid as $idx => $cell) {
            
            // Si la case contient une tour et qu'il y a des ennemis
            if(!empty($cell) && count($enemyOrder) > 0) {
                // Unité désactivée (JokerLaugh / Balatro)
                if (!empty($cell['disabled'])) {
                    continue;
                }
                
                $tower_id = isset($cell['id']) ? (int)$cell['id'] : 0;
                $tower_level = isset($cell['level']) ? intval($cell['level']) : 1;
                $tower_type = '';
                $tower_special = '';
                $tower_name = '';
                
                // Dégâts / vitesse par défaut en cas de bug
                $damage = 1.0; 
                $attacks_per_sec = 1.0;
                
                // Si la tour existe bien dans la table `units`
                if ($tower_id && isset($units_stats[$tower_id])) {
                    $tower_name = (string)($units_stats[$tower_id]['Name'] ?? '');
                    $base_attack = floatval($units_stats[$tower_id]['Attack']);
                    $attack_growth = floatval($units_stats[$tower_id]['Attack_Growth']);
                    $base_as = floatval($units_stats[$tower_id]['Attack_Speed']);
                    $as_growth = floatval($units_stats[$tower_id]['ATS_Growth']);
                    $tower_type = (string)($units_stats[$tower_id]['Type'] ?? '');
                    $tower_special = (string)($units_stats[$tower_id]['SpecialEffect'] ?? '');
                    
                    // Calcul exact selon ta base de données !
                    $damage = $base_attack + ($attack_growth * ($tower_level - 1));
                    $attacks_per_sec = max(0.1, $base_as + ($as_growth * ($tower_level - 1)));
                }

                // Fusion: multiplicateurs additionnels (multiplicatifs)
                $fusionLevel = max(1, $tower_level);
                $damage *= pow(1.5, $fusionLevel - 1);
                $attacks_per_sec *= pow(1.2, $fusionLevel - 1);

                // --- Ciblage selon Type (BDD) ---
                $typeNorm = mb_strtolower(trim($tower_type));
                $targets = [];
                $nameNorm = mb_strtolower(trim($tower_name));
                $specialNorm = mb_strtolower($tower_special);
                $isQuarantineZone =
                    (strpos($nameNorm, 'zone de quarantaine') !== false) ||
                    (strpos($specialNorm, 'zone de quarantaine') !== false);

                if ($isQuarantineZone) {
                    // Aura: dégâts en continu autour de la tour (rayon 1)
                    if (!isset($_SESSION['tower_aura_last'][$game_id][$user_id])) {
                        $_SESSION['tower_aura_last'][$game_id][$user_id] = [];
                    }
                    $lastAura = (float)($_SESSION['tower_aura_last'][$game_id][$user_id][$idx] ?? 0.0);
                    $auraTick = 0.25; // 4 ticks/s (fluide et léger)
                    if (($now - $lastAura) < $auraTick) {
                        continue;
                    }
                    $_SESSION['tower_aura_last'][$game_id][$user_id][$idx] = $now;

                    // Convertit "dmg par tir" + cadence en DPS, puis en dmg par tick
                    $dps = $damage * max(0.1, $attacks_per_sec);
                    $tickDmg = $dps * $auraTick;

                    $towerR = intdiv((int)$idx, 8);
                    $towerC = ((int)$idx) % 8;
                    foreach ($enemyOrder as $eid) {
                        $er = (int)($enemiesById[(int)$eid]['Current_Path_Step_Row'] ?? 999);
                        $ec = (int)($enemiesById[(int)$eid]['Current_Path_Step_Col'] ?? 999);
                        if (abs($er - $towerR) <= 1 && abs($ec - $towerC) <= 1) {
                            $targets[] = (int)$eid;
                        }
                    }
                    if (empty($targets)) {
                        continue; // rien dans la zone
                    }

                    foreach ($targets as $targetId) {
                        $targetId = (int)$targetId;
                        if (!isset($enemiesById[$targetId])) continue;
                        $target = $enemiesById[$targetId];
                        $new_hp = (float)$target['Current_HP'] - $tickDmg;

                        // Feedback visuel léger (pas de laser)
                        $actions[] = ['type'=>'aura_hit', 'tower_index'=>$idx, 'enemy_id'=>$targetId];

                        if ($new_hp <= 0) {
                            $enemyType = (int)($target['ID_Enemy_Type'] ?? 0);
                            $passive = $enemies_stats[$enemyType]['Passive'] ?? null;
                            $reward = (int)($enemies_stats[$enemyType]['Reward_Elixir'] ?? 0);

                            // Morpho/MorphoA sur kill
                            if ($passive === 'Morpho' || $passive === 'MorphoA') {
                                $targetDiff = ($passive === 'MorphoA') ? 2 : 1;
                                $candidates = [];
                                foreach ($enemies_stats as $cid => $crow) {
                                    if ((int)($crow['Difficulty'] ?? 0) === $targetDiff && !in_array(($crow['Passive'] ?? ''), ['Morpho', 'MorphoA'], true)) {
                                        $candidates[] = $cid;
                                    }
                                }
                                if (!empty($candidates)) {
                                    $newType = $candidates[array_rand($candidates)];
                                    $baseHp2 = (int)($enemies_stats[$newType]['Base_HP'] ?? 50);
                                    $spd2 = (float)($enemies_stats[$newType]['Movement_Speed'] ?? 1.0);
                                    $hp2 = max(1, $baseHp2);
                                    $pdo->prepare("UPDATE game_enemies SET ID_Enemy_Type=?, Max_HP=?, Current_HP=?, Movement_Speed=? WHERE ID_GameEnemy=?")
                                        ->execute([$newType, $hp2, $hp2, $spd2, $targetId]);
                                    $actions[] = ['type' => 'enemy_transformed', 'enemy_id' => $targetId, 'new_type' => $newType];
                                    $enemiesById[$targetId]['ID_Enemy_Type'] = $newType;
                                    $enemiesById[$targetId]['Max_HP'] = $hp2;
                                    $enemiesById[$targetId]['Current_HP'] = $hp2;
                                    $enemiesById[$targetId]['Movement_Speed'] = $spd2;
                                    continue;
                                }
                            }

                            if (!isset($_SESSION['game_data'][$game_id])) {
                                $_SESSION['game_data'][$game_id] = ['elixir' => 50.0, 'max_elixir' => 999.0, 'regen_per_sec' => 2.0, 'last_update' => microtime(true), 'tower_generation_cost' => 10, 'tower_cost_increment' => 10, 'tower_cost_soft_cap' => 30, 'tower_cost_decay_per_sec' => 1, 'tower_cost_last_decay' => microtime(true)];
                            }
                            $_SESSION['game_data'][$game_id]['elixir'] = min(
                                $_SESSION['game_data'][$game_id]['max_elixir'] ?? 999.0,
                                ($_SESSION['game_data'][$game_id]['elixir'] ?? 0) + $reward
                            );

                            // Spawn sur kill
                            if ($passive === 'Spawn' && $virus_id) {
                                $vhp = (int)($enemies_stats[$virus_id]['Base_HP'] ?? 50);
                                $vspd = (float)($enemies_stats[$virus_id]['Movement_Speed'] ?? 1.0);
                                $pdo->prepare("INSERT INTO game_enemies (ID_Game, ID_Enemy_Type, Max_HP, Current_HP, Movement_Speed, Current_Path_Step, Current_Path_Step_Row, Current_Path_Step_Col, Last_Move_Time, Target_Player_HP_Column) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                                    ->execute([
                                        $game_id,
                                        $virus_id,
                                        max(1, $vhp),
                                        max(1, $vhp),
                                        $vspd,
                                        $target['Current_Path_Step'],
                                        $target['Current_Path_Step_Row'],
                                        $target['Current_Path_Step_Col'],
                                        time(),
                                        $my_target_col
                                    ]);
                                $actions[] = ['type' => 'enemy_spawned', 'at_enemy_id' => $targetId, 'enemy_type' => $virus_id];
                            }

                            if ($passive === 'Explosion' && $grid) {
                                $occupied = [];
                                foreach ($grid as $gIdx => $gCell) { if (!empty($gCell)) $occupied[] = $gIdx; }
                                if (!empty($occupied)) {
                                    $killIdx = $occupied[array_rand($occupied)];
                                    $grid[$killIdx] = null;
                                    $pdo->prepare("UPDATE player_grids SET Grid_State=? WHERE ID_Users=? AND ID_Game=?")
                                        ->execute([json_encode($grid), $user_id, $game_id]);
                                    $actions[] = ['type' => 'unit_destroyed', 'grid_index' => (int)$killIdx];
                                }
                            }

                            $pdo->prepare("DELETE FROM game_enemies WHERE ID_GameEnemy = ?")->execute([$targetId]);
                            unset($enemiesById[$targetId]);
                            $enemyOrder = array_values(array_filter($enemyOrder, fn($x) => (int)$x !== $targetId));
                        } else {
                            $pdo->prepare("UPDATE game_enemies SET Current_HP = ? WHERE ID_GameEnemy = ?")->execute([$new_hp, $targetId]);
                            $enemiesById[$targetId]['Current_HP'] = $new_hp;
                        }
                    }

                    continue; // important: l'aura ne doit pas faire la logique "tir" ci-dessous
                } else {
                    // Cadence: cooldown en session (tours classiques)
                    if (!isset($_SESSION['tower_cooldowns'][$game_id][$user_id])) {
                        $_SESSION['tower_cooldowns'][$game_id][$user_id] = [];
                    }
                    $lastShot = $_SESSION['tower_cooldowns'][$game_id][$user_id][$idx] ?? 0.0;
                    $cooldown = 1.0 / max(0.1, $attacks_per_sec);
                    if (($now - $lastShot) < $cooldown) {
                        continue;
                    }
                    $_SESSION['tower_cooldowns'][$game_id][$user_id][$idx] = $now;

                    if ($typeNorm === 'aoe') {
                        $targets = $enemyOrder; // tous
                    } elseif ($typeNorm === 'cible multiples' || $typeNorm === 'cible multiple' || $typeNorm === 'multi') {
                        $targets = array_slice($enemyOrder, 0, 3); // 3 cibles
                    } else {
                        $targets = [$enemyOrder[0]]; // Cible unique
                    }
                }

                $applySlow = (strpos($specialNorm, 'movement des ennemis') !== false) || (strpos($specialNorm, 'ralent') !== false) || (strpos($specialNorm, 'slow') !== false);

                foreach ($targets as $targetId) {
                    $targetId = (int)$targetId;
                    if (!isset($enemiesById[$targetId])) continue;
                    $target = $enemiesById[$targetId];

                    $new_hp = (float)$target['Current_HP'] - $damage;

                    // Action d'animation (une par cible)
                    $actions[] = ['type'=>'attack', 'tower_index'=>$idx, 'enemy_id'=>$targetId];

                    // SpecialEffect: ralentissement temporaire (2s, -30% speed)
                    if ($applySlow) {
                        $slowFactor = 0.7;
                        $until = $now + 2.0;
                        $prev = $_SESSION['enemy_debuffs'][$game_id][$targetId]['slow'] ?? null;
                        if (!$prev || ($prev['until'] ?? 0) < $until) {
                            $_SESSION['enemy_debuffs'][$game_id][$targetId]['slow'] = [
                                'orig' => (float)$target['Movement_Speed'],
                                'until' => $until,
                                'factor' => $slowFactor,
                            ];
                            $newSpd = max(0.1, (float)$target['Movement_Speed'] * $slowFactor);
                            $pdo->prepare("UPDATE game_enemies SET Movement_Speed = ? WHERE ID_GameEnemy = ?")->execute([$newSpd, $targetId]);
                            $enemiesById[$targetId]['Movement_Speed'] = $newSpd;
                        }
                    }

                    // Résultat du tir
                    if($new_hp <= 0) {
                        $enemyType = (int)($target['ID_Enemy_Type'] ?? 0);
                        $passive = $enemies_stats[$enemyType]['Passive'] ?? null;
                        $reward = (int)($enemies_stats[$enemyType]['Reward_Elixir'] ?? 0);

                        // Passif Morpho/MorphoA: transforme au lieu de mourir
                        if ($passive === 'Morpho' || $passive === 'MorphoA') {
                            $targetDiff = ($passive === 'MorphoA') ? 2 : 1;
                            $candidates = [];
                            foreach ($enemies_stats as $cid => $crow) {
                                if ((int)($crow['Difficulty'] ?? 0) === $targetDiff && !in_array(($crow['Passive'] ?? ''), ['Morpho', 'MorphoA'], true)) {
                                    $candidates[] = $cid;
                                }
                            }
                            if (!empty($candidates)) {
                                $newType = $candidates[array_rand($candidates)];
                                $baseHp2 = (int)($enemies_stats[$newType]['Base_HP'] ?? 50);
                                $spd2 = (float)($enemies_stats[$newType]['Movement_Speed'] ?? 1.0);
                                $hp2 = max(1, $baseHp2);
                                $pdo->prepare("UPDATE game_enemies SET ID_Enemy_Type=?, Max_HP=?, Current_HP=?, Movement_Speed=? WHERE ID_GameEnemy=?")
                                    ->execute([$newType, $hp2, $hp2, $spd2, $targetId]);
                                $actions[] = ['type' => 'enemy_transformed', 'enemy_id' => $targetId, 'new_type' => $newType];
                                // MAJ locale
                                $enemiesById[$targetId]['ID_Enemy_Type'] = $newType;
                                $enemiesById[$targetId]['Max_HP'] = $hp2;
                                $enemiesById[$targetId]['Current_HP'] = $hp2;
                                $enemiesById[$targetId]['Movement_Speed'] = $spd2;
                                continue;
                            }
                        }

                        // Récompense élixir (server-side)
                        if (!isset($_SESSION['game_data'][$game_id])) {
                            $_SESSION['game_data'][$game_id] = ['elixir' => 50.0, 'max_elixir' => 999.0, 'regen_per_sec' => 2.0, 'last_update' => microtime(true), 'tower_generation_cost' => 10, 'tower_cost_increment' => 10, 'tower_cost_soft_cap' => 30, 'tower_cost_decay_per_sec' => 1, 'tower_cost_last_decay' => microtime(true)];
                        }
                        $_SESSION['game_data'][$game_id]['elixir'] = min(
                            $_SESSION['game_data'][$game_id]['max_elixir'] ?? 999.0,
                            ($_SESSION['game_data'][$game_id]['elixir'] ?? 0) + $reward
                        );

                        // Passif Spawn: invoque 1 Virus sur place
                        if ($passive === 'Spawn' && $virus_id) {
                            $vhp = (int)($enemies_stats[$virus_id]['Base_HP'] ?? 50);
                            $vspd = (float)($enemies_stats[$virus_id]['Movement_Speed'] ?? 1.0);
                            $pdo->prepare("INSERT INTO game_enemies (ID_Game, ID_Enemy_Type, Max_HP, Current_HP, Movement_Speed, Current_Path_Step, Current_Path_Step_Row, Current_Path_Step_Col, Last_Move_Time, Target_Player_HP_Column) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                                ->execute([
                                    $game_id,
                                    $virus_id,
                                    max(1, $vhp),
                                    max(1, $vhp),
                                    $vspd,
                                    $target['Current_Path_Step'],
                                    $target['Current_Path_Step_Row'],
                                    $target['Current_Path_Step_Col'],
                                    time(),
                                    $my_target_col
                                ]);
                            $actions[] = ['type' => 'enemy_spawned', 'at_enemy_id' => $targetId, 'enemy_type' => $virus_id];
                        }

                        // Passif Explosion: détruit 1 unité alliée aléatoire
                        if ($passive === 'Explosion' && $grid) {
                            $occupied = [];
                            foreach ($grid as $gIdx => $gCell) {
                                if (!empty($gCell)) $occupied[] = $gIdx;
                            }
                            if (!empty($occupied)) {
                                $killIdx = $occupied[array_rand($occupied)];
                                $grid[$killIdx] = null;
                                $pdo->prepare("UPDATE player_grids SET Grid_State=? WHERE ID_Users=? AND ID_Game=?")
                                    ->execute([json_encode($grid), $user_id, $game_id]);
                                $actions[] = ['type' => 'unit_destroyed', 'grid_index' => (int)$killIdx];
                            }
                        }

                        // Mort normale
                        $pdo->prepare("DELETE FROM game_enemies WHERE ID_GameEnemy = ?")->execute([$targetId]);
                        unset($enemiesById[$targetId]);
                        $enemyOrder = array_values(array_filter($enemyOrder, fn($x) => (int)$x !== $targetId));
                    } else {
                        $pdo->prepare("UPDATE game_enemies SET Current_HP = ? WHERE ID_GameEnemy = ?")->execute([$new_hp, $targetId]);
                        $enemiesById[$targetId]['Current_HP'] = $new_hp;
                    }
                }
            }
        }
    }

    $pdo->commit();
    $elixirNow = isset($_SESSION['game_data'][$game_id]['elixir']) ? (int)floor($_SESSION['game_data'][$game_id]['elixir']) : null;
    $maxElixirNow = isset($_SESSION['game_data'][$game_id]['max_elixir']) ? (int)$_SESSION['game_data'][$game_id]['max_elixir'] : null;
    $towerCostNow = isset($_SESSION['game_data'][$game_id]['tower_generation_cost']) ? (int)$_SESSION['game_data'][$game_id]['tower_generation_cost'] : null;
    echo json_encode(['success'=>true, 'actions'=>$actions, 'elixir'=>$elixirNow, 'max_elixir'=>$maxElixirNow, 'tower_cost'=>$towerCostNow]);

} catch(Exception $e) {
    if($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success'=>false]);
}
?>