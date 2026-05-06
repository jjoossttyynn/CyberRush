<?php
// game_actions_solo.php - actions grille 100% local (SESSION), aucune écriture BDD
session_start();
require_once 'db_connect.php'; // lecture deck uniquement
require_once __DIR__ . '/grid_utils.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';
$game_id = (int)($input['game_id'] ?? 0);
$user_id = (int)($_SESSION['user_id'] ?? 0);

function grid_units_payload(array $gridFlat32): array {
    $out = array_fill(0, 32, null);
    for ($i = 0; $i < 32; $i++) {
        $cell = $gridFlat32[$i] ?? null;
        if (empty($cell) || !is_array($cell)) continue;
        $id = isset($cell['id']) ? (int)$cell['id'] : 0;
        if ($id <= 0) continue;
        $lvl = isset($cell['level']) ? (int)$cell['level'] : 1;
        $out[$i] = ['id' => $id, 'level' => max(1, $lvl)];
    }
    return $out;
}

if (!$user_id || !$game_id) {
    echo json_encode(['success' => false, 'message' => 'Erreur de session ou de partie.']);
    exit();
}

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

// Rate limit simple (évite double clic)
$minInterval = 0.25;
if ($action === 'generate_tower') $minInterval = 0.4;
if (!isset($_SESSION['__rl_game_actions'][$user_id])) $_SESSION['__rl_game_actions'][$user_id] = [];
$nowTs = microtime(true);
$lastTs = (float)($_SESSION['__rl_game_actions'][$user_id][$game_id][$action] ?? 0.0);
if (($nowTs - $lastTs) < $minInterval) {
    echo json_encode(['success' => false, 'message' => 'Rate limit']);
    exit();
}
$_SESSION['__rl_game_actions'][$user_id][$game_id][$action] = $nowTs;

// Économie élixir (session)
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

if ($action === 'generate_tower') {
    try {
        $now = microtime(true);
        $dt = $now - (float)($_SESSION['game_data'][$game_id]['last_update'] ?? $now);
        if ($dt > 0) {
            $regen = (float)($_SESSION['game_data'][$game_id]['regen_per_sec'] ?? 2.0) * $dt;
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
            $_SESSION['game_data'][$game_id]['tower_cost_last_decay'] = (float)($_SESSION['game_data'][$game_id]['tower_cost_last_decay'] ?? $now) + $elapsedDecaySec;
        }

        $towerCost = (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? 10);
        $inc = (int)($_SESSION['game_data'][$game_id]['tower_cost_increment'] ?? 10);

        if ((float)($_SESSION['game_data'][$game_id]['elixir'] ?? 0) < $towerCost) {
            echo json_encode([
                'success' => false,
                'message' => 'Pas assez d’élixir.',
                'elixir' => (int)floor((float)($_SESSION['game_data'][$game_id]['elixir'] ?? 0)),
                'max_elixir' => (int)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999),
                'tower_cost' => $towerCost,
            ]);
            exit();
        }

        // Deck depuis BDD (lecture seule)
        $stmt_deck = $pdo->prepare("SELECT ID_Unit FROM user_deck WHERE ID_Users = ?");
        $stmt_deck->execute([(int)$user_id]);
        $deck = $stmt_deck->fetchAll(PDO::FETCH_ASSOC);

        $disabled = $solo['disabled_deck_units'] ?? [];
        if (!empty($disabled)) {
            $deck = array_values(array_filter($deck, function ($u) use ($disabled) {
                return !in_array((int)($u['ID_Unit'] ?? 0), $disabled, true);
            }));
        }

        if (empty($deck)) {
            echo json_encode(['success' => false, 'message' => 'Votre deck est vide !']);
            exit();
        }

        $grid = is_array($solo['grid'] ?? null) ? (array)$solo['grid'] : grid_to_flat32(grid_empty_2d());
        $empty_indices = [];
        for ($i = 0; $i < 32; $i++) {
            if (empty($grid[$i])) $empty_indices[] = $i;
        }
        if (empty($empty_indices)) {
            echo json_encode(['success' => false, 'message' => 'Grille pleine !']);
            exit();
        }

        $randomIndex = (int)$empty_indices[array_rand($empty_indices)];
        $randomUnit = $deck[array_rand($deck)];
        $grid[$randomIndex] = [
            'id' => (int)($randomUnit['ID_Unit'] ?? 0),
            'level' => 1,
        ];
        $solo['grid'] = $grid;

        $_SESSION['game_data'][$game_id]['elixir'] = (float)($_SESSION['game_data'][$game_id]['elixir'] ?? 0) - $towerCost;
        $nextTowerCost = max($softCap, $towerCost + $inc);
        $_SESSION['game_data'][$game_id]['tower_generation_cost'] = $nextTowerCost;

        echo json_encode([
            'success' => true,
            'action_type' => 'generated',
            'elixir' => (int)floor((float)($_SESSION['game_data'][$game_id]['elixir'] ?? 0)),
            'max_elixir' => (int)($_SESSION['game_data'][$game_id]['max_elixir'] ?? 999),
            'tower_cost' => (int)($_SESSION['game_data'][$game_id]['tower_generation_cost'] ?? $nextTowerCost),
            'grid_units' => grid_units_payload($grid),
        ]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
} elseif ($action === 'move_or_merge') {
    try {
        $from = isset($input['from']) ? (int)$input['from'] : -1;
        $to = isset($input['to']) ? (int)$input['to'] : -1;

        if ($from < 0 || $from > 31 || $to < 0 || $to > 31 || $from === $to) {
            echo json_encode(['success' => false, 'message' => 'Positions invalides.']);
            exit();
        }

        $grid = is_array($solo['grid'] ?? null) ? (array)$solo['grid'] : grid_to_flat32(grid_empty_2d());
        if (empty($grid[$from])) {
            echo json_encode(['success' => false, 'message' => 'Case vide.']);
            exit();
        }

        $source = $grid[$from];
        $target = $grid[$to] ?? null;
        $action_taken = '';

        if (empty($target)) {
            $grid[$to] = $source;
            $grid[$from] = null;
            $action_taken = 'moved';
        } elseif (
            isset($source['id'], $target['id']) && $source['id'] == $target['id'] &&
            isset($source['level'], $target['level']) && $source['level'] == $target['level']
        ) {
            $grid[$to]['level'] = (int)($grid[$to]['level'] ?? 1) + 1;
            $grid[$from] = null;
            $action_taken = 'merged';

            if (!isset($_SESSION['tower_cooldowns'][$game_id][$user_id])) {
                $_SESSION['tower_cooldowns'][$game_id][$user_id] = [];
            }
            $_SESSION['tower_cooldowns'][$game_id][$user_id][$to] = 0.0;
            unset($_SESSION['tower_cooldowns'][$game_id][$user_id][$from]);
        } else {
            $grid[$to] = $source;
            $grid[$from] = $target;
            $action_taken = 'swapped';
        }

        $solo['grid'] = $grid;
        echo json_encode([
            'success' => true,
            'action_type' => $action_taken,
            'grid_units' => grid_units_payload($grid),
        ]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Action non reconnue.']);
    exit();
}

?>

