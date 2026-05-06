<?php
// enemy_actions_solo.php - tick ennemis 100% local (SESSION), aucune écriture BDD
ini_set('display_errors', 0);
error_reporting(E_ALL);
session_start();
require_once 'db_connect.php'; // lecture stats ennemis/units uniquement
require_once __DIR__ . '/grid_utils.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$game_id = (int)($input['game_id'] ?? 0);
$action = $input['action'] ?? null;
$user_id = (int)($_SESSION['user_id'] ?? 0);
if (!$game_id || !$user_id) die(json_encode(['success' => false]));

// --- Init état solo ---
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

// --- CHEMIN : identique au multi ---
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

try {
    $now = microtime(true);

    // --- Anti-concurrence ---
    if (!isset($_SESSION['__enemy_tick_lock'])) $_SESSION['__enemy_tick_lock'] = [];
    $lockKey = 'solo:' . $game_id;
    $lockTs = (float)($_SESSION['__enemy_tick_lock'][$lockKey] ?? 0.0);
    if (($now - $lockTs) < 0.08) {
        $lockOnly = true;
    } else {
        $_SESSION['__enemy_tick_lock'][$lockKey] = $now;
        $lockOnly = false;
    }

    // --- Économie élixir (session) ---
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
    $dt_el = $now - (float)($_SESSION['game_data'][$game_id]['last_update'] ?? $now);
    if ($dt_el > 0) {
        $regen = (float)($_SESSION['game_data'][$game_id]['regen_per_sec'] ?? 2.0) * $dt_el;
        $_SESSION['game_data'][$game_id]['elixir'] = min(
            (float)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999.0),
            (float)($_SESSION['game_data'][$game_id]['elixir'] ?? 0) + $regen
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

    $elixir_now = (int)floor((float)($_SESSION['game_data'][$game_id]['elixir'] ?? 0));
    $max_elixir_now = (int)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999);
    $tower_cost_now = (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? 10);

    // --- Stats ennemis cache ---
    $enemies_stats = [];
    $enemyIdsByDiff = [1 => [], 2 => [], 3 => []];
    $enemyIdsByDiffNoMorpho = [1 => [], 2 => [], 3 => []];
    $cacheTtl = 300.0;
    $cacheKey = '__enemy_stats_cache_v1';
    $cache = $_SESSION[$cacheKey] ?? null;
    $useCache = is_array($cache)
        && isset($cache['ts'], $cache['stats'], $cache['byDiff'], $cache['byDiffNoMorpho'])
        && (($now - (float)$cache['ts']) < $cacheTtl);

    if ($useCache) {
        $enemies_stats = (array)$cache['stats'];
        $enemyIdsByDiff = (array)$cache['byDiff'];
        $enemyIdsByDiffNoMorpho = (array)$cache['byDiffNoMorpho'];
    } else {
        $en_req = $pdo->query("SELECT ID_Enemy, Name, Base_HP, Movement_Speed, Difficulty, Passive FROM enemies");
        foreach ($en_req->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int)($row['ID_Enemy'] ?? 0);
            if ($id <= 0) continue;
            $enemies_stats[$id] = $row;
            $diff = (int)($row['Difficulty'] ?? 1);
            if (!isset($enemyIdsByDiff[$diff])) $enemyIdsByDiff[$diff] = [];
            $enemyIdsByDiff[$diff][] = $id;
            $pass = (string)($row['Passive'] ?? '');
            $isMorpho = in_array($pass, ['Morpho', 'MorphoA'], true);
            if (!$isMorpho) {
                if (!isset($enemyIdsByDiffNoMorpho[$diff])) $enemyIdsByDiffNoMorpho[$diff] = [];
                $enemyIdsByDiffNoMorpho[$diff][] = $id;
            }
        }
        $_SESSION[$cacheKey] = [
            'ts' => $now,
            'stats' => $enemies_stats,
            'byDiff' => $enemyIdsByDiff,
            'byDiffNoMorpho' => $enemyIdsByDiffNoMorpho,
        ];
    }

    $pickEnemyId = function (int $diff, bool $excludeMorpho = false) use ($enemyIdsByDiff, $enemyIdsByDiffNoMorpho): int {
        $arr = $excludeMorpho ? ($enemyIdsByDiffNoMorpho[$diff] ?? []) : ($enemyIdsByDiff[$diff] ?? []);
        if (empty($arr)) return 1;
        return (int)$arr[array_rand($arr)];
    };

    $balatro_id = null;
    foreach ($enemies_stats as $eid => $er) {
        if (strcasecmp($er['Name'] ?? '', 'Balatro') === 0) {
            $balatro_id = (int)$eid;
            break;
        }
    }

    // --- Vagues (session) ---
    if (!isset($_SESSION['game_wave'][$game_id])) {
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

    // --- Units cache (pour traps) ---
    $unitsKey = '__units_stats_cache_v1';
    if (
        !isset($_SESSION[$unitsKey]) || !is_array($_SESSION[$unitsKey])
        || empty($_SESSION[$unitsKey]['ts']) || empty($_SESSION[$unitsKey]['data'])
        || (($now - (float)$_SESSION[$unitsKey]['ts']) > 300.0)
    ) {
        $units = $pdo->query("SELECT ID_Unit, Name, Attack, Attack_Growth FROM units")->fetchAll(PDO::FETCH_ASSOC);
        $unitsById = [];
        foreach ($units as $u) $unitsById[(int)$u['ID_Unit']] = $u;
        $_SESSION[$unitsKey] = ['ts' => $now, 'data' => $unitsById];
    }
    $unitsById = (array)($_SESSION[$unitsKey]['data'] ?? []);

    // --- Traps depuis la grille SOLO (pas de BDD) ---
    $grid = is_array($solo['grid'] ?? null) ? (array)$solo['grid'] : grid_to_flat32(grid_empty_2d());
    $validSteps = [];
    foreach ($path as $step => $pos) {
        $r = (int)($pos['R'] ?? 999);
        $c = (int)($pos['C'] ?? 999);
        if ($r >= 0 && $r <= 3 && $c >= 0 && $c <= 7) $validSteps[] = (int)$step;
    }
    if (empty($validSteps)) $validSteps = [0];

    $myTraps = [];
    foreach ($grid as $idx => $cell) {
        if (empty($cell) || !is_array($cell) || empty($cell['id'])) continue;
        $unitId = (int)$cell['id'];
        $unit = $unitsById[$unitId] ?? null;
        if (!$unit) continue;
        $name = mb_strtolower((string)($unit['Name'] ?? ''));
        if (strpos($name, 'firewall') === false) continue;

        $level = isset($cell['level']) ? (int)$cell['level'] : 1;
        $baseAtk = (float)($unit['Attack'] ?? 1);
        $growAtk = (float)($unit['Attack_Growth'] ?? 0);
        $dmg = $baseAtk + ($growAtk * max(0, $level - 1));
        $dmg *= pow(1.5, max(1, $level) - 1);

        [$r, $c] = grid_index_to_rc((int)$idx);
        $bestStep = $validSteps[0];
        $bestDist = PHP_INT_MAX;
        foreach ($validSteps as $st) {
            $pos = $path[$st] ?? null;
            if (!$pos) continue;
            $pr = (int)($pos['R'] ?? 999);
            $pc = (int)($pos['C'] ?? 999);
            $d = abs($pr - $r) + abs($pc - $c);
            if ($d < $bestDist) { $bestDist = $d; $bestStep = (int)$st; }
        }

        $myTraps[] = [
            'tower_idx' => (int)$idx,
            'path_step' => $bestStep,
            'damage' => $dmg,
            'slow_factor' => 0.6,
        ];
    }

    // --- Ennemis en SESSION (solo lane unique) ---
    if (!isset($_SESSION['game_enemies_state'])) $_SESSION['game_enemies_state'] = [];
    if (!isset($_SESSION['game_enemies_state'][$game_id])) $_SESSION['game_enemies_state'][$game_id] = [];
    if (!isset($_SESSION['game_enemies_state'][$game_id]['solo'])) {
        $_SESSION['game_enemies_state'][$game_id]['solo'] = [
            'next_id' => 1,
            'enemies' => [],
        ];
    }
    $lane = &$_SESSION['game_enemies_state'][$game_id]['solo'];

    $spawnEnemy = function (int $diffMarker) use (&$lane, $enemies_stats, $pickEnemyId, $balatro_id, $now): void {
        $enemy_id = 1;
        $hpMult = 1.0;
        if ($diffMarker === 3 && $balatro_id) {
            $enemy_id = (int)$balatro_id;
        } else {
            $enemy_id = $pickEnemyId($diffMarker, false);
            $passive_pick = $enemies_stats[$enemy_id]['Passive'] ?? null;
            if (in_array($passive_pick, ['Morpho', 'MorphoA'], true)) {
                $targetDiff = ($passive_pick === 'MorphoA') ? 2 : 1;
                $copyId = $pickEnemyId($targetDiff, true);
                if ($copyId) { $enemy_id = (int)$copyId; $hpMult = 1.5; }
            }
        }
        $rowStats = $enemies_stats[$enemy_id] ?? null;
        $base_hp = (int)floor(((int)($rowStats['Base_HP'] ?? 50)) * $hpMult);
        $e_hp = max(1, $base_hp);
        $base_speed = (float)($rowStats['Movement_Speed'] ?? 1.0);

        $id = (int)($lane['next_id'] ?? 1);
        $lane['next_id'] = $id + 1;
        $lane['enemies'][(string)$id] = [
            'ID_GameEnemy' => $id,
            'ID_Enemy_Type' => (int)$enemy_id,
            'Max_HP' => $e_hp,
            'Current_HP' => $e_hp,
            'base_speed' => $base_speed,
            'Movement_Speed' => $base_speed,
            'Current_Path_Step' => 0,
            'Last_Move_Time_F' => $now,
            'firewall_hits' => [],
        ];
    };

    // --- MODE TEST: spawn manuel ---
    if ($action === 'test_spawn' && !$lockOnly) {
        $diffMarker = (int)($input['difficulty'] ?? 1);
        if ($diffMarker < 1 || $diffMarker > 3) $diffMarker = 1;
        $spawnEnemy($diffMarker);
    }

    // --- 1) Construire la vague si besoin ---
    $aliveAll = count((array)($lane['enemies'] ?? []));
    if (empty($w['spawn_queue'])) {
        if ($aliveAll === 0) {
            if (($w['next_wave_time'] ?? 0) <= 0) $w['next_wave_time'] = $now + 6.0;
            if ($now >= (float)$w['next_wave_time']) {
                $w['next_wave_time'] = 0.0;
                $w['wave'] = (int)($w['wave'] ?? 1);
                $waveNum = (int)$w['wave'];
                $queue = [];

                $baseCount = 1 + $waveNum;
                for ($i = 0; $i < $baseCount; $i++) $queue[] = 1;
                if ($waveNum % 25 === 0) $queue[] = 3;
                elseif ($waveNum % 5 === 0) $queue[] = 2;

                $w['spawn_queue'] = $queue;
                $w['current_wave'] = $waveNum;
                $w['wave'] = $waveNum + 1;
            }
        } else {
            $w['next_wave_time'] = 0.0;
        }
    }

    // --- 2) Spawns ---
    if (!empty($w['spawn_queue']) && !$lockOnly) {
        $waveNum = (int)($w['current_wave'] ?? 1);
        $spawnInterval = 1.5 * pow(0.95, max(0, $waveNum - 1));
        if (($now - (float)($w['last_spawn'] ?? 0.0)) >= $spawnInterval) {
            $diffMarker = (int)array_shift($w['spawn_queue']);
            $spawnEnemy($diffMarker);
            $w['last_spawn'] = $now;
        }
    }

    // --- 3) Tick mouvement + traps ---
    if (!isset($_SESSION['enemy_debuffs'][$game_id]) || !is_array($_SESSION['enemy_debuffs'][$game_id])) {
        $_SESSION['enemy_debuffs'][$game_id] = [];
    }
    $debuffs = &$_SESSION['enemy_debuffs'][$game_id];

    foreach (($lane['enemies'] ?? []) as $eidStr => $e) {
        $eid = (int)$eidStr;
        if ($eid <= 0 || !is_array($e)) continue;

        // Traps (firewall)
        $onTrap = false;
        foreach ($myTraps as $t) {
            if ((int)($e['Current_Path_Step'] ?? 0) === (int)($t['path_step'] ?? -1)) {
                $onTrap = true;
                $stepKey = (string)(int)$t['path_step'];
                if (empty($e['firewall_hits'][$stepKey])) {
                    $e['firewall_hits'][$stepKey] = true;
                    $e['Current_HP'] = (float)($e['Current_HP'] ?? 0) - (float)($t['damage'] ?? 0);
                    if ((float)$e['Current_HP'] <= 0) {
                        unset($lane['enemies'][$eidStr]);
                        continue 2;
                    }
                }
                $base = (float)($e['base_speed'] ?? ($e['Movement_Speed'] ?? 1.0));
                $spdTrap = max(0.1, $base * (float)($t['slow_factor'] ?? 0.6));
                if ((float)($e['Movement_Speed'] ?? 1.0) > $spdTrap + 1e-6) {
                    $e['Movement_Speed'] = $spdTrap;
                }
                break;
            }
        }
        if (!$onTrap) {
            $base = (float)($e['base_speed'] ?? ($e['Movement_Speed'] ?? 1.0));
            if (abs((float)($e['Movement_Speed'] ?? 1.0) - $base) > 1e-6) {
                $e['Movement_Speed'] = $base;
            }
        }

        // Mouvement déterministe via Last_Move_Time_F
        $lastF = (float)($e['Last_Move_Time_F'] ?? $now);
        $dt = $now - $lastF;
        $speed = max(0.1, (float)($e['Movement_Speed'] ?? 1.0));
        $threshold = 1.0 / $speed;
        if ($dt >= $threshold) {
            $stepsToMove = (int)floor($dt / $threshold);
            $curStep = (int)($e['Current_Path_Step'] ?? 0);
            $lastFNew = $lastF;
            for ($s = 0; $s < $stepsToMove; $s++) {
                $next = $curStep + 1;
                $lastFNew += $threshold;
                if ($next > $end_step) {
                    // dégâts sur HP (session)
                    $etype = (int)($e['ID_Enemy_Type'] ?? 0);
                    $diff = (int)($enemies_stats[$etype]['Difficulty'] ?? 1);
                    $damage = ($diff === 3) ? 3 : (($diff === 2) ? 2 : 1);
                    $solo['hp'] = max(0, (int)($solo['hp'] ?? 0) - $damage);
                    unset($lane['enemies'][$eidStr]);
                    $curStep = $next;
                    break;
                }
                $curStep = $next;
                $e['Current_Path_Step'] = $curStep;
            }
            $e['Last_Move_Time_F'] = $lastFNew;
        }

        $lane['enemies'][$eidStr] = $e;
    }

    // --- Réponse ---
    $res = [];
    foreach (($lane['enemies'] ?? []) as $eidStr => $e) {
        if (!is_array($e)) continue;
        $step = (int)($e['Current_Path_Step'] ?? 0);
        $pos = $path[$step] ?? ['R' => 4, 'C' => -1];
        $etype = (int)($e['ID_Enemy_Type'] ?? 0);
        $baseSpd = (float)($e['base_speed'] ?? ($e['Movement_Speed'] ?? 1.0));
        $curSpd = (float)($e['Movement_Speed'] ?? 1.0);
        $lastF = (float)($e['Last_Move_Time_F'] ?? $now);
        $pathPos = (float)$step;
        $threshold = 1.0 / max(0.1, $curSpd);
        if ($threshold > 0) {
            $frac = ($now - $lastF) / $threshold;
            if ($frac < 0) $frac = 0;
            if ($frac > 1) $frac = 1;
            $pathPos = (float)$step + (float)$frac;
        }
        $res[] = [
            'ID_GameEnemy' => (int)($e['ID_GameEnemy'] ?? 0),
            'ID_Enemy_Type' => $etype,
            'Max_HP' => (float)($e['Max_HP'] ?? 1),
            'Current_HP' => (float)($e['Current_HP'] ?? 0),
            'Movement_Speed' => $curSpd,
            'Current_Path_Step' => $step,
            'Path_Pos' => $pathPos,
            'Current_Path_Step_Row' => (int)($pos['R'] ?? 0),
            'Current_Path_Step_Col' => (int)($pos['C'] ?? 0),
            'Last_Move_Time' => (int)floor((float)($e['Last_Move_Time_F'] ?? $now)),
            'Image_URL' => ($etype > 0) ? ('enemy_image.php?id=' . $etype) : null,
            'Is_Slowed' => ($curSpd < ($baseSpd * 0.99)),
            'Last_Move_Time_F' => (float)($e['Last_Move_Time_F'] ?? $now),
        ];
    }

    $time_left = ((float)($w['next_wave_time'] ?? 0) > 0) ? max(0, (float)$w['next_wave_time'] - $now) : 0;
    $trapPayload = [];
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

    $my_hp = (int)($solo['hp'] ?? 0);
    echo json_encode([
        'success' => true,
        'wave_number' => (int)($w['current_wave'] ?? 1),
        'time_to_next_wave' => $time_left,
        'status' => ($my_hp <= 0) ? 'Finished' : 'Playing',
        'my_hp' => $my_hp,
        'opp_hp' => 0,
        'opponent_grid_units' => array_fill(0, 32, null),
        'enemies' => $res,
        'traps' => $trapPayload,
        'elixir' => $elixir_now,
        'max_elixir' => $max_elixir_now,
        'tower_cost' => $tower_cost_now,
        'events' => $events,
    ]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>

