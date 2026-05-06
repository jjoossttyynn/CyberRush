<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
require_once 'grid_utils.php';
require_once __DIR__ . '/unit_image_utils.php';

header('Content-Type: text/html; charset=utf-8');

if (!isset($_SESSION['user_id'])) { http_response_code(401); exit(); }
$user_id = (int)$_SESSION['user_id'];

$game_id = isset($_GET['game_id']) ? (int)$_GET['game_id'] : 0;
$side = isset($_GET['side']) ? (string)$_GET['side'] : 'player'; // player | opponent
if (!$game_id) { http_response_code(400); exit(); }

try {
    $stmt = $pdo->prepare("SELECT Player1_ID, Player2_ID FROM game_sessions WHERE ID_Game = ?");
    $stmt->execute([$game_id]);
    $g = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$g) { http_response_code(404); exit(); }

    $p1 = (int)($g['Player1_ID'] ?? 0);
    $p2 = (int)($g['Player2_ID'] ?? 0);
    $opp_id = ($p1 === $user_id) ? $p2 : $p1;

    $target_user = $user_id;
    if ($side === 'opponent') $target_user = $opp_id;

    if (!$target_user) {
        // Solo: pas d'adversaire
        echo str_repeat('<div class="cell"></div>', 32);
        exit();
    }

    $stmt_grid = $pdo->prepare("SELECT Grid_State FROM player_grids WHERE ID_Users = ? AND ID_Game = ?");
    $stmt_grid->execute([$target_user, $game_id]);
    $grid_json = $stmt_grid->fetchColumn();
    $gridRaw = $grid_json ? json_decode($grid_json, true) : null;
    $grid = $gridRaw ? grid_normalize($gridRaw) : grid_empty_2d();

    // Pour les visuels spéciaux (Zone de Quarantaine)
    $unitNameById = [];
    $ids = [];
    for ($r = 0; $r < 4; $r++) {
        for ($c = 0; $c < 8; $c++) {
            $cell = $grid[$r][$c] ?? null;
            if (is_array($cell) && !empty($cell['id'])) $ids[] = (int)$cell['id'];
        }
    }
    $ids = array_values(array_unique(array_filter($ids)));
    $unitTowerImgSrc = [];
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtU = $pdo->prepare("SELECT ID_Unit, Name FROM units WHERE ID_Unit IN ($placeholders)");
        $stmtU->execute($ids);
        $unitNameById = $stmtU->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $stmtImg = $pdo->prepare("SELECT ID_Unit, Image_Data, Image_MimeType FROM units WHERE ID_Unit IN ($placeholders)");
        $stmtImg->execute($ids);
        while ($urow = $stmtImg->fetch(PDO::FETCH_ASSOC)) {
            $unitTowerImgSrc[(int)$urow['ID_Unit']] = cyberrush_unit_img_src_from_row($urow);
        }
    }

    $is_player_side = ($side !== 'opponent');

    for ($idx = 0; $idx < 32; $idx++) {
        [$r, $c] = grid_index_to_rc($idx);
        $cellData = $grid[$r][$c] ?? null;
        $img = '';
        $level = 1;
        $unitId = 0;
        $isDisabled = false;
        if (is_array($cellData)) {
            if (isset($cellData['level'])) $level = (int)$cellData['level'];
            if (isset($cellData['id'])) $unitId = (int)$cellData['id'];
            // (format 2D officiel: id/level seulement)
        }
        if ($unitId > 0) {
            $img = $unitTowerImgSrc[$unitId] ?? ('unit_image.php?id=' . urlencode((string)$unitId));
        }

        $unitName = $unitId && isset($unitNameById[$unitId]) ? (string)$unitNameById[$unitId] : '';
        $isQuarantine = (stripos($unitName, 'Zone de Quarantaine') !== false);

        $classes = ['cell'];
        if ($level >= 2) $classes[] = 'merged-tower-style';
        if ($isQuarantine) $classes[] = 'quarantine';

        if ($is_player_side) {
            echo '<div class="' . htmlspecialchars(implode(' ', $classes)) . '" data-index="' . (int)$idx . '" ondrop="drop(event)" ondragover="allowDrop(event)">';
        } else {
            echo '<div class="' . htmlspecialchars(implode(' ', $classes)) . '" data-index="' . (int)$idx . '">';
        }
        if ($img !== '') {
            if ($is_player_side) {
                echo '<img src="' . htmlspecialchars($img) . '" draggable="true" ondragstart="drag(event)" data-from="' . (int)$idx . '" data-unit-id="' . (int)$unitId . '" loading="lazy" decoding="async">';
            } else {
                echo '<img src="' . htmlspecialchars($img) . '" draggable="false" data-unit-id="' . (int)$unitId . '" loading="lazy" decoding="async">';
            }
            echo '<div class="level-tag">Nv. ' . (int)$level . '</div>';
        }
        echo '</div>';
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo '';
}
?>

