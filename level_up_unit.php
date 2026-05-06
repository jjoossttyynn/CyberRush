<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SERVER["REQUEST_METHOD"] != "POST") {
    echo json_encode(['success' => false, 'message' => 'Accès non autorisé']);
    exit();
}

define('CARDS_NEEDED', 5);
define('LEVEL_UP_COST', 250); // Coût en Gold pour évoluer

$user_id = $_SESSION['user_id'];
$unit_id = intval($_POST['unit_id']);

try {
    $pdo->beginTransaction();

    // 1. Vérifier les infos de la carte du joueur
    $stmt_card = $pdo->prepare("SELECT Level, Card_Count FROM player_units WHERE ID_Users = ? AND ID_Unit = ? FOR UPDATE");
    $stmt_card->execute([$user_id, $unit_id]);
    $card = $stmt_card->fetch(PDO::FETCH_ASSOC);

    if (!$card) { throw new Exception("Carte non trouvée."); }
    if ($card['Card_Count'] < CARDS_NEEDED) { throw new Exception("Pas assez d'exemplaires pour évoluer."); }

    // 2. Vérifier l'or du joueur
    $stmt_user = $pdo->prepare("SELECT Gold FROM users WHERE ID_Users = ? FOR UPDATE");
    $stmt_user->execute([$user_id]);
    $user_gold = $stmt_user->fetchColumn();

    if ($user_gold < LEVEL_UP_COST) { throw new Exception("Pas assez d'or pour évoluer ! Coût : " . LEVEL_UP_COST . " G."); }

    // 3. Appliquer les modifications
    // Retirer les exemplaires et augmenter le niveau
    $new_card_count = $card['Card_Count'] - CARDS_NEEDED;
    $new_level = $card['Level'] + 1;
    $stmt_update_card = $pdo->prepare("UPDATE player_units SET Level = ?, Card_Count = ? WHERE ID_Users = ? AND ID_Unit = ?");
    $stmt_update_card->execute([$new_level, $new_card_count, $user_id, $unit_id]);

    // Retirer l'or
    $stmt_update_gold = $pdo->prepare("UPDATE users SET Gold = Gold - ? WHERE ID_Users = ?");
    $stmt_update_gold->execute([LEVEL_UP_COST, $user_id]);

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Évolution réussie ! Votre carte est maintenant niveau ' . $new_level]);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>