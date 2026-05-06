<?php
// En-tete: même principe que unit_image_utils / légendes en collection — data URI si BLOB en BDD.

/**
 * @param array<string,mixed> $row Ligne avatars (ID_Avatar, Image_Data, Image_MimeType, …)
 */
function cyberrush_avatar_img_src_from_row(array $row): string
{
    $id = (int)($row['ID_Avatar'] ?? $row['id_avatar'] ?? 0);
    if ($id <= 0) {
        return '';
    }
    $mime = trim((string)($row['Image_MimeType'] ?? ''));
    if ($mime === '' || strtolower($mime) === 'none') {
        $mime = 'image/jpeg';
    }
    $blob = $row['Image_Data'] ?? null;
    if (is_resource($blob)) {
        $blob = stream_get_contents($blob);
    }
    if (is_string($blob) && $blob !== '') {
        return 'data:' . $mime . ';base64,' . base64_encode($blob);
    }
    return 'avatar_image.php?id=' . urlencode((string)$id);
}

/**
 * @param int[] $ids ID_Avatar
 * @return array<int,string>
 */
function cyberrush_avatar_src_map_by_ids(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($v) {
        return $v > 0;
    })));
    if ($ids === []) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT ID_Avatar, Image_Data, Image_MimeType FROM avatars WHERE ID_Avatar IN ($ph)");
    $stmt->execute($ids);
    $out = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $out[(int)$r['ID_Avatar']] = cyberrush_avatar_img_src_from_row($r);
    }
    return $out;
}

/**
 * @param array<int,string> $map
 */
function cyberrush_avatar_src_lookup(array $map, $avatarId): string
{
    $id = (int)$avatarId;
    if ($id <= 0) {
        return '';
    }
    return $map[$id] ?? ('avatar_image.php?id=' . urlencode((string)$id));
}
