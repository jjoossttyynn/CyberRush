<?php
// Fichier : init_lang.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// On a besoin de la BDD ici
require_once 'db_connect.php';

// Définir la langue par défaut
if (!isset($_SESSION['lang'])) {
    $_SESSION['lang'] = 'fr'; 
}

$current_lang = $_SESSION['lang'];

// Initialiser le tableau de langue
$lang = [];

try {
    // On récupère TOUTES les traductions pour la langue choisie
    $stmt = $pdo->prepare("SELECT key_name, text_value FROM translations WHERE lang_code = ?");
    $stmt->execute([$current_lang]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // On remplit le tableau $lang
    // Cela va créer : $lang['lobby_title'] = 'Lobby du jeu'; etc.
    foreach ($results as $row) {
        $lang[$row['key_name']] = $row['text_value'];
    }

    // Fallback : Si une traduction manque, on peut charger le français par défaut pour compléter
    // (Optionnel mais recommandé pour éviter les trous)
    if ($current_lang !== 'fr') {
         $stmt_fr = $pdo->prepare("SELECT key_name, text_value FROM translations WHERE lang_code = 'fr'");
         $stmt_fr->execute();
         $results_fr = $stmt_fr->fetchAll(PDO::FETCH_ASSOC);
         foreach ($results_fr as $row) {
             // Si la clé n'existe pas encore dans la langue choisie, on met le français
             if (!isset($lang[$row['key_name']])) {
                 $lang[$row['key_name']] = $row['text_value'];
             }
         }
    }

} catch (PDOException $e) {
    // En cas d'erreur BDD, on met un message d'erreur générique pour éviter que le site plante totalement
    $lang['lobby_title'] = 'Erreur Chargement Langue';
    // Vous pourriez aussi charger le fichier lang/fr.php ici en secours absolu
}
?>