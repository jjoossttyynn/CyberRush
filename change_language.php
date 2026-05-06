<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();

// Vérifie si le paramètre 'lang' est présent dans l'URL
if (isset($_GET['lang'])) {
    $new_lang = $_GET['lang'];
    // Liste des langues supportées
    $supported_langs = ['fr', 'en'];

    // Vérifie si la nouvelle langue est supportée
    if (in_array($new_lang, $supported_langs)) {
        // Met à jour la langue dans la session
        $_SESSION['lang'] = $new_lang;
    }
}

// Redirige l'utilisateur vers la page d'où il vient (précédente page)
header("Location: " . $_SERVER['HTTP_REFERER']);
exit();
?>
