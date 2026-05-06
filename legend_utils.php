<?php
// En-tete: utilitaires légendes (sans modification de schéma).

function get_user_legend_id(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare("SELECT Legend FROM users WHERE ID_Users = ? LIMIT 1");
    $stmt->execute([$userId]);
    return (int)($stmt->fetchColumn() ?: 0);
}

function get_legend_row(PDO $pdo, int $legendId): ?array
{
    if ($legendId <= 0) return null;
    $stmt = $pdo->prepare("SELECT ID_Legend, legend_name, passive, actif, cooldown FROM legend WHERE ID_Legend = ? LIMIT 1");
    $stmt->execute([$legendId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function user_owns_legend(PDO $pdo, int $userId, int $legendId): bool
{
    if ($userId <= 0 || $legendId <= 0) return false;
    $stmt = $pdo->prepare("SELECT 1 FROM player_legends WHERE ID_Users = ? AND ID_Legend = ? LIMIT 1");
    $stmt->execute([$userId, $legendId]);
    return (bool)$stmt->fetchColumn();
}

function legend_image_url(int $legendId): string
{
    if ($legendId <= 0) return 'https://placehold.co/90x90/333/fff?text=?';
    return 'legend_image.php?id=' . urlencode((string)$legendId);
}

