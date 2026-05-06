<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once __DIR__ . '/grid_utils.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Crée un "game_id" local (aucune BDD)
$game_id = random_int(100000, 999999);

if (!isset($_SESSION['solo_local'])) $_SESSION['solo_local'] = [];
if (!isset($_SESSION['solo_local'][$game_id])) {
    $_SESSION['solo_local'][$game_id] = [
        'created_at' => microtime(true),
        'hp' => 30,
        'grid' => grid_to_flat32(grid_empty_2d()),
        'disabled_grid_units' => [],
        'disabled_deck_units' => [],
    ];
}

header("Location: game.php?game_id=" . urlencode((string)$game_id) . "&solo_local=1");
exit();
?>

