<?php

/**
 * Utilitaires de grille.
 *
 * Grille stockée en BDD (Grid_State): tableau 2D [4][8]
 * - case vide: null
 * - case occupée: ['id' => (int)ID_Unit, 'level' => (int)level]
 *
 * Ce fichier gère aussi la compatibilité avec l'ancien format (flat 32 + champs extras).
 */

function grid_empty_2d() {
    return array_fill(0, 4, array_fill(0, 8, null));
}

function grid_is_2d($grid) {
    if (!is_array($grid) || count($grid) !== 4) return false;
    for ($r = 0; $r < 4; $r++) {
        if (!is_array($grid[$r]) || count($grid[$r]) !== 8) return false;
    }
    return true;
}

function grid_index_to_rc($idx) {
    $idx = max(0, min(31, $idx));
    return [(int)floor($idx / 8), $idx % 8];
}

function grid_rc_to_index($r, $c) {
    return max(0, min(31, ($r * 8) + $c));
}

function grid_to_flat32($grid2d) {
    $flat = [];
    for ($r = 0; $r < 4; $r++) {
        for ($c = 0; $c < 8; $c++) {
            $flat[] = $grid2d[$r][$c] ?? null;
        }
    }
    return $flat;
}

function grid_from_flat32($flat) {
    $grid = grid_empty_2d();
    if (!is_array($flat)) return $grid;
    for ($i = 0; $i < 32; $i++) {
        [$r, $c] = grid_index_to_rc($i);
        $grid[$r][$c] = $flat[$i] ?? null;
    }
    return $grid;
}

function grid_normalize_cell($cell) {
    if (empty($cell) || !is_array($cell)) return null;
    $id = isset($cell['id']) ? (int)$cell['id'] : (isset($cell['ID_Unit']) ? (int)$cell['ID_Unit'] : 0);
    $level = isset($cell['level']) ? (int)$cell['level'] : (isset($cell['Level']) ? (int)$cell['Level'] : 1);
    if ($id <= 0) return null;
    if ($level <= 0) $level = 1;
    return ['id' => $id, 'level' => $level];
}

function grid_normalize($gridRaw) {
    // Déjà en 2D
    if (grid_is_2d($gridRaw)) {
        $g = grid_empty_2d();
        for ($r = 0; $r < 4; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $g[$r][$c] = grid_normalize_cell($gridRaw[$r][$c] ?? null);
            }
        }
        return $g;
    }

    // Ancien format: flat 32
    if (is_array($gridRaw) && count($gridRaw) === 32) {
        $g = grid_empty_2d();
        for ($i = 0; $i < 32; $i++) {
            [$r, $c] = grid_index_to_rc($i);
            $g[$r][$c] = grid_normalize_cell($gridRaw[$i] ?? null);
        }
        return $g;
    }

    return grid_empty_2d();
}

