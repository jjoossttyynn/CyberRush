<?php
// En-tete: même principe que collection.php pour les légendes (data URI si BLOB en BDD).

/**
 * @param array<string,mixed> $unitRow Ligne avec ID_Unit et idéalement Image_Data / Image_MimeType (ex. u.*)
 */
function cyberrush_unit_img_src_from_row(array $unitRow): string
{
    $id = isset($unitRow['ID_Unit']) ? (int)$unitRow['ID_Unit'] : 0;
    if ($id <= 0) {
        return '';
    }
    $mime = trim((string)($unitRow['Image_MimeType'] ?? ''));
    if ($mime === '' || strtolower($mime) === 'none') {
        $mime = 'image/jpeg';
    }
    $blob = $unitRow['Image_Data'] ?? null;
    if (is_resource($blob)) {
        $blob = stream_get_contents($blob);
    }
    if (is_string($blob) && $blob !== '') {
        return 'data:' . $mime . ';base64,' . base64_encode($blob);
    }
    return 'unit_image.php?id=' . urlencode((string)$id);
}
