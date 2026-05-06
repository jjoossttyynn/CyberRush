<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$scope = isset($_GET['scope']) ? (string)$_GET['scope'] : 'global'; // global | friends
$limit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 50;

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_competitive_stats (
            user_id INT NOT NULL PRIMARY KEY,
            best_wave INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    if ($scope === 'friends') {
        // Friends + moi
        $stmt = $pdo->prepare("
            SELECT u.ID_Users as user_id, u.Pseudo, COALESCE(s.best_wave, 0) as best_wave
            FROM users u
            LEFT JOIN user_competitive_stats s ON s.user_id = u.ID_Users
            WHERE u.ID_Users = :me OR u.ID_Users IN (
                SELECT CASE WHEN f.Sender_ID = :me THEN f.Receiver_ID ELSE f.Sender_ID END
                FROM friends f
                WHERE (f.Sender_ID = :me OR f.Receiver_ID = :me) AND f.Status = 'Accepted'
            )
            ORDER BY best_wave DESC, u.Pseudo ASC
            LIMIT $limit
        ");
        $stmt->execute(['me' => $user_id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $pdo->query("
            SELECT u.ID_Users as user_id, u.Pseudo, COALESCE(s.best_wave, 0) as best_wave
            FROM users u
            LEFT JOIN user_competitive_stats s ON s.user_id = u.ID_Users
            ORDER BY best_wave DESC, u.Pseudo ASC
            LIMIT $limit
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode(['success' => true, 'scope' => $scope, 'rows' => $rows]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>

