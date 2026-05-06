<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php'; // Inclure la connexion à la BDD si nécessaire pour d'autres mises à jour

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Requête invalide.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    $game_id = isset($data['game_id']) ? intval($data['game_id']) : 0;
    $tower_generation_cost = isset($data['tower_generation_cost']) ? intval($data['tower_generation_cost']) : null;

    if ($game_id && $tower_generation_cost !== null) {
        if (isset($_SESSION['game_data'][$game_id])) {
            $_SESSION['game_data'][$game_id]['tower_generation_cost'] = $tower_generation_cost;
            $response = ['status' => 'success', 'message' => 'Coût de la tour mis à jour.'];
        } else {
            $response['message'] = 'ID de jeu non trouvé dans la session.';
        }
    } else {
        $response['message'] = 'Données manquantes ou invalides.';
    }
}

echo json_encode($response);
?>