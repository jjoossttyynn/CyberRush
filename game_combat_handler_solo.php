<?php
// game_combat_handler_solo.php - combat 100% local (SESSION), aucune écriture BDD
ini_set('display_errors', 0);
session_start();
require_once 'db_connect.php'; // lecture stats uniquement
require_once __DIR__ . '/grid_utils.php';
header('Content-Type: application/json');

$game_id = (int)($_POST['game_id'] ?? 0);
$user_id = (int)($_SESSION['user_id'] ?? 0);
if (!$game_id || !$user_id) die(json_encode(['success' => false]));

// Init état solo
if (!isset($_SESSION['solo_local']) || !is_array($_SESSION['solo_local'])) $_SESSION['solo_local'] = [];
if (!isset($_SESSION['solo_local'][$game_id]) || !is_array($_SESSION['solo_local'][$game_id])) {
    $_SESSION['solo_local'][$game_id] = [
        'created_at' => microtime(true),
        'hp' => 30,
        'grid' => grid_to_flat32(grid_empty_2d()),
        'disabled_grid_units' => [],
        'disabled_deck_units' => [],
    ];
}
$solo = &$_SESSION['solo_local'][$game_id];

$actions = [];

try {
    $now = microtime(true);
    $laneKey = 'solo';

    // 1) Grille joueur depuis SESSION
    $grid = is_array($solo['grid'] ?? null) ? (array)$solo['grid'] : grid_to_flat32(grid_empty_2d());

    // Units cache
    $unitsKey = '__units_stats_cache_v1';
    if (
        !isset($_SESSION[$unitsKey]) || !is_array($_SESSION[$unitsKey])
        || empty($_SESSION[$unitsKey]['ts']) || empty($_SESSION[$unitsKey]['data'])
        || (($now - (float)$_SESSION[$unitsKey]['ts']) > 300.0)
    ) {
        $units = $pdo->query("SELECT * FROM units")->fetchAll(PDO::FETCH_ASSOC);
        $unitsById = [];
        foreach ($units as $u) $unitsById[(int)$u['ID_Unit']] = $u;
        $_SESSION[$unitsKey] = ['ts' => $now, 'data' => $unitsById];
    }
    $units_stats = (array)($_SESSION[$unitsKey]['data'] ?? []);

    // Enemies cache
    $enemies_stats = [];
    $enemyCacheKey = '__enemy_stats_cache_v1';
    $cache = $_SESSION[$enemyCacheKey] ?? null;
    $useCache = is_array($cache) && isset($cache['ts'], $cache['stats']) && (($now - (float)$cache['ts']) < 300.0);
    if ($useCache) {
        $enemies_stats = (array)($cache['stats'] ?? []);
    } else {
        $enemies_req2 = $pdo->query("SELECT ID_Enemy, Name, Base_HP, Movement_Speed, Reward_Elixir, Difficulty, Passive FROM enemies");
        foreach ($enemies_req2->fetchAll(PDO::FETCH_ASSOC) as $eRow) {
            $enemies_stats[(int)$eRow['ID_Enemy']] = $eRow;
        }
        $_SESSION[$enemyCacheKey] = array_merge((array)($_SESSION[$enemyCacheKey] ?? []), ['ts' => $now, 'stats' => $enemies_stats]);
    }

    // Lookup Virus (Spawn)
    $virus_id = null;
    foreach ($enemies_stats as $eid => $erow) {
        if (strcasecmp($erow['Name'] ?? '', 'Virus') === 0) { $virus_id = (int)$eid; break; }
    }

    // 2) Ennemis depuis SESSION
    if (!isset($_SESSION['game_enemies_state'][$game_id][$laneKey])) {
        echo json_encode(['success' => true, 'actions' => [], 'elixir' => null, 'max_elixir' => null, 'tower_cost' => null]);
        exit();
    }
    $lane = &$_SESSION['game_enemies_state'][$game_id][$laneKey];
    $enemies = array_values((array)($lane['enemies'] ?? []));

    // Path pour Row/Col
    $path = [
        ['R' => 4, 'C' => -1],
        ['R' => 3, 'C' => -1], ['R' => 2, 'C' => -1], ['R' => 1, 'C' => -1], ['R' => 0, 'C' => -1], ['R' => -1, 'C' => -1],
        ['R' => -1, 'C' => 0], ['R' => -1, 'C' => 1], ['R' => -1, 'C' => 2], ['R' => -1, 'C' => 3],
        ['R' => -1, 'C' => 4], ['R' => -1, 'C' => 5], ['R' => -1, 'C' => 6], ['R' => -1, 'C' => 7],
        ['R' => -1, 'C' => 8],
        ['R' => 0, 'C' => 8], ['R' => 1, 'C' => 8], ['R' => 2, 'C' => 8], ['R' => 3, 'C' => 8],
        ['R' => 4, 'C' => 8],
    ];
    $end_step = count($path) - 1;

    $enemyOrder = [];
    $enemiesById = [];
    foreach ($enemies as $row) {
        $eid = (int)($row['ID_GameEnemy'] ?? 0);
        if ($eid <= 0) continue;
        $step = (int)($row['Current_Path_Step'] ?? 0);
        $pos = $path[max(0, min($end_step, $step))] ?? ['R' => 4, 'C' => -1];
        $row['Current_Path_Step_Row'] = (int)($pos['R'] ?? 0);
        $row['Current_Path_Step_Col'] = (int)($pos['C'] ?? 0);
        $enemyOrder[] = $eid;
        $enemiesById[$eid] = $row;
    }
    usort($enemyOrder, function ($a, $b) use ($enemiesById) {
        return (int)($enemiesById[$b]['Current_Path_Step'] ?? 0) <=> (int)($enemiesById[$a]['Current_Path_Step'] ?? 0);
    });

    // Debuffs
    if (!isset($_SESSION['enemy_debuffs'][$game_id][$laneKey])) $_SESSION['enemy_debuffs'][$game_id][$laneKey] = [];

    $disabledIdx = $solo['disabled_grid_units'] ?? [];
    $disabledIdx = array_map('intval', is_array($disabledIdx) ? $disabledIdx : []);

    // Helper spawn
    $spawnEnemyAt = function (int $enemyTypeId, int $step) use (&$lane, $enemies_stats, $now): int {
        $rowStats = $enemies_stats[$enemyTypeId] ?? null;
        $base_hp = (int)($rowStats['Base_HP'] ?? 50);
        $e_hp = max(1, $base_hp);
        $base_speed = (float)($rowStats['Movement_Speed'] ?? 1.0);
        $id = (int)($lane['next_id'] ?? 1);
        $lane['next_id'] = $id + 1;
        $lane['enemies'][(string)$id] = [
            'ID_GameEnemy' => $id,
            'ID_Enemy_Type' => $enemyTypeId,
            'Max_HP' => $e_hp,
            'Current_HP' => $e_hp,
            'base_speed' => $base_speed,
            'Movement_Speed' => $base_speed,
            'Current_Path_Step' => max(0, $step),
            'Last_Move_Time_F' => $now,
            'firewall_hits' => [],
        ];
        return $id;
    };

    if ($grid && count($enemyOrder) > 0) {
        foreach ($grid as $idx => $cell) {
            if (empty($cell) || count($enemyOrder) <= 0) continue;
            if (in_array((int)$idx, $disabledIdx, true)) continue;

            $tower_id = isset($cell['id']) ? (int)$cell['id'] : 0;
            $tower_level = isset($cell['level']) ? (int)$cell['level'] : 1;

            $tower_type = '';
            $tower_special = '';
            $tower_name = '';
            $damage = 1.0;
            $attacks_per_sec = 1.0;

            if ($tower_id && isset($units_stats[$tower_id])) {
                $tower_name = (string)($units_stats[$tower_id]['Name'] ?? '');
                $base_attack = (float)($units_stats[$tower_id]['Attack'] ?? 1);
                $attack_growth = (float)($units_stats[$tower_id]['Attack_Growth'] ?? 0);
                $base_as = (float)($units_stats[$tower_id]['Attack_Speed'] ?? 1);
                $as_growth = (float)($units_stats[$tower_id]['ATS_Growth'] ?? 0);
                $tower_type = (string)($units_stats[$tower_id]['Type'] ?? '');
                $tower_special = (string)($units_stats[$tower_id]['SpecialEffect'] ?? '');
                $damage = $base_attack + ($attack_growth * ($tower_level - 1));
                $attacks_per_sec = max(0.1, $base_as + ($as_growth * ($tower_level - 1)));
            }

            $fusionLevel = max(1, $tower_level);
            $damage *= pow(1.5, $fusionLevel - 1);
            $attacks_per_sec *= pow(1.2, $fusionLevel - 1);

            $typeNorm = mb_strtolower(trim($tower_type));
            $nameNorm = mb_strtolower(trim($tower_name));
            $specialNorm = mb_strtolower((string)$tower_special);

            $targets = [];
            $isQuarantineZone =
                (strpos($nameNorm, 'zone de quarantaine') !== false) ||
                (strpos($specialNorm, 'zone de quarantaine') !== false);

            if ($isQuarantineZone) {
                if (!isset($_SESSION['tower_aura_last'][$game_id][$user_id])) $_SESSION['tower_aura_last'][$game_id][$user_id] = [];
                $lastAura = (float)($_SESSION['tower_aura_last'][$game_id][$user_id][$idx] ?? 0.0);
                $auraTick = 0.25;
                if (($now - $lastAura) < $auraTick) continue;
                $_SESSION['tower_aura_last'][$game_id][$user_id][$idx] = $now;

                $dps = $damage * max(0.1, $attacks_per_sec);
                $tickDmg = $dps * $auraTick;

                $towerR = intdiv((int)$idx, 8);
                $towerC = ((int)$idx) % 8;
                foreach ($enemyOrder as $eid) {
                    $er = (int)($enemiesById[(int)$eid]['Current_Path_Step_Row'] ?? 999);
                    $ec = (int)($enemiesById[(int)$eid]['Current_Path_Step_Col'] ?? 999);
                    if (abs($er - $towerR) <= 1 && abs($ec - $towerC) <= 1) $targets[] = (int)$eid;
                }
                if (empty($targets)) continue;

                foreach ($targets as $targetId) {
                    $targetId = (int)$targetId;
                    if (!isset($enemiesById[$targetId])) continue;
                    $target = $enemiesById[$targetId];
                    $new_hp = (float)($target['Current_HP'] ?? 0) - $tickDmg;
                    $actions[] = ['type' => 'aura_hit', 'tower_index' => (int)$idx, 'enemy_id' => $targetId];

                    if ($new_hp <= 0) {
                        $enemyType = (int)($target['ID_Enemy_Type'] ?? 0);
                        $passive = $enemies_stats[$enemyType]['Passive'] ?? null;
                        $reward = (int)($enemies_stats[$enemyType]['Reward_Elixir'] ?? 0);

                        if (!isset($_SESSION['game_data'][$game_id])) {
                            $_SESSION['game_data'][$game_id] = ['elixir' => 50.0, 'max_elixir' => 999.0, 'regen_per_sec' => 2.0, 'last_update' => microtime(true), 'tower_generation_cost' => 10, 'tower_cost_increment' => 10, 'tower_cost_soft_cap' => 30, 'tower_cost_decay_per_sec' => 1, 'tower_cost_last_decay' => microtime(true)];
                        }
                        $_SESSION['game_data'][$game_id]['elixir'] = min(
                            (float)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999.0),
                            (float)($_SESSION['game_data'][$game_id]['elixir'] ?? 0) + $reward
                        );

                        if ($passive === 'Spawn' && $virus_id) {
                            $newId = $spawnEnemyAt((int)$virus_id, (int)($target['Current_Path_Step'] ?? 0));
                            $actions[] = ['type' => 'enemy_spawned', 'at_enemy_id' => $targetId, 'enemy_type' => (int)$virus_id, 'new_enemy_id' => $newId];
                        }

                        if ($passive === 'Explosion' && $grid) {
                            $occupied = [];
                            foreach ($grid as $gIdx => $gCell) { if (!empty($gCell)) $occupied[] = $gIdx; }
                            if (!empty($occupied)) {
                                $killIdx = (int)$occupied[array_rand($occupied)];
                                $grid[$killIdx] = null;
                                $actions[] = ['type' => 'unit_destroyed', 'grid_index' => $killIdx];
                            }
                        }

                        unset($enemiesById[$targetId]);
                        $enemyOrder = array_values(array_filter($enemyOrder, fn($x) => (int)$x !== $targetId));
                    } else {
                        $enemiesById[$targetId]['Current_HP'] = $new_hp;
                    }
                }
                continue;
            }

            // Cooldown tours classiques
            if (!isset($_SESSION['tower_cooldowns'][$game_id][$user_id])) $_SESSION['tower_cooldowns'][$game_id][$user_id] = [];
            $lastShot = (float)($_SESSION['tower_cooldowns'][$game_id][$user_id][$idx] ?? 0.0);
            $cooldown = 1.0 / max(0.1, $attacks_per_sec);
            if (($now - $lastShot) < $cooldown) continue;
            $_SESSION['tower_cooldowns'][$game_id][$user_id][$idx] = $now;

            if ($typeNorm === 'aoe') $targets = $enemyOrder;
            elseif ($typeNorm === 'cible multiples' || $typeNorm === 'cible multiple' || $typeNorm === 'multi') $targets = array_slice($enemyOrder, 0, 3);
            else $targets = [$enemyOrder[0]];

            $applySlow = (strpos($specialNorm, 'movement des ennemis') !== false) || (strpos($specialNorm, 'ralent') !== false) || (strpos($specialNorm, 'slow') !== false);

            foreach ($targets as $targetId) {
                $targetId = (int)$targetId;
                if (!isset($enemiesById[$targetId])) continue;
                $target = $enemiesById[$targetId];

                $new_hp = (float)($target['Current_HP'] ?? 0) - $damage;
                $actions[] = ['type' => 'attack', 'tower_index' => (int)$idx, 'enemy_id' => $targetId];

                if ($applySlow) {
                    $slowFactor = 0.7;
                    $until = $now + 2.0;
                    $prev = $_SESSION['enemy_debuffs'][$game_id][$laneKey][$targetId]['slow'] ?? null;
                    if (!$prev || (float)($prev['until'] ?? 0) < $until) {
                        $_SESSION['enemy_debuffs'][$game_id][$laneKey][$targetId]['slow'] = [
                            'orig' => (float)($target['Movement_Speed'] ?? 1.0),
                            'until' => $until,
                            'factor' => $slowFactor,
                        ];
                        $newSpd = max(0.1, (float)($target['Movement_Speed'] ?? 1.0) * $slowFactor);
                        $enemiesById[$targetId]['Movement_Speed'] = $newSpd;
                    }
                }

                if ($new_hp <= 0) {
                    $enemyType = (int)($target['ID_Enemy_Type'] ?? 0);
                    $passive = $enemies_stats[$enemyType]['Passive'] ?? null;
                    $reward = (int)($enemies_stats[$enemyType]['Reward_Elixir'] ?? 0);

                    if (!isset($_SESSION['game_data'][$game_id])) {
                        $_SESSION['game_data'][$game_id] = ['elixir' => 50.0, 'max_elixir' => 999.0, 'regen_per_sec' => 2.0, 'last_update' => microtime(true), 'tower_generation_cost' => 10, 'tower_cost_increment' => 10, 'tower_cost_soft_cap' => 30, 'tower_cost_decay_per_sec' => 1, 'tower_cost_last_decay' => microtime(true)];
                    }
                    $_SESSION['game_data'][$game_id]['elixir'] = min(
                        (float)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999.0),
                        (float)($_SESSION['game_data'][$game_id]['elixir'] ?? 0) + $reward
                    );

                    if ($passive === 'Spawn' && $virus_id) {
                        $newId = $spawnEnemyAt((int)$virus_id, (int)($target['Current_Path_Step'] ?? 0));
                        $actions[] = ['type' => 'enemy_spawned', 'at_enemy_id' => $targetId, 'enemy_type' => (int)$virus_id, 'new_enemy_id' => $newId];
                    }

                    if ($passive === 'Explosion' && $grid) {
                        $occupied = [];
                        foreach ($grid as $gIdx => $gCell) { if (!empty($gCell)) $occupied[] = $gIdx; }
                        if (!empty($occupied)) {
                            $killIdx = (int)$occupied[array_rand($occupied)];
                            $grid[$killIdx] = null;
                            $actions[] = ['type' => 'unit_destroyed', 'grid_index' => $killIdx];
                        }
                    }

                    unset($enemiesById[$targetId]);
                    $enemyOrder = array_values(array_filter($enemyOrder, fn($x) => (int)$x !== $targetId));
                } else {
                    $enemiesById[$targetId]['Current_HP'] = $new_hp;
                }
            }
        }
    }

    // Persist ennemis
    $keep = [];
    foreach ($enemiesById as $eid => $erow) {
        $keep[(string)$eid] = array_merge((array)($lane['enemies'][(string)$eid] ?? []), (array)$erow);
    }
    $lane['enemies'] = $keep;

    // Persist grille solo (si explosion)
    $solo['grid'] = $grid;

    $elixirNow = isset($_SESSION['game_data'][$game_id]['elixir']) ? (int)floor((float)$_SESSION['game_data'][$game_id]['elixir']) : null;
    $maxElixirNow = isset($_SESSION['game_data'][$game_id]['max_elixir']) ? (int)$_SESSION['game_data'][$game_id]['max_elixir'] : null;
    $towerCostNow = isset($_SESSION['game_data'][$game_id]['tower_generation_cost']) ? (int)$_SESSION['game_data'][$game_id]['tower_generation_cost'] : null;
    echo json_encode(['success' => true, 'actions' => $actions, 'elixir' => $elixirNow, 'max_elixir' => $maxElixirNow, 'tower_cost' => $towerCostNow]);
} catch (Throwable $e) {
    echo json_encode(['success' => false]);
}
?>

