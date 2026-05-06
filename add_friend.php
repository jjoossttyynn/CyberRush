<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

// Redirection si l'utilisateur n'est pas connecté
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = '';
$search_results = [];
$pending_requests = [];
$friends_list = [];

try {
    // --- Gérer l'envoi d'une demande d'ami ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_request_to'])) {
        $target_user_id = intval($_POST['send_request_to']);

        // Vérifications de base
        if ($target_user_id === $user_id) {
            $message = "Vous ne pouvez pas vous ajouter vous-même.";
        } else {
            // Vérifier si la demande existe déjà (envoyée ou reçue)
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM friend_requests WHERE 
                                  (sender_id = ? AND receiver_id = ?) OR 
                                  (sender_id = ? AND receiver_id = ?)");
            $stmt->execute([$user_id, $target_user_id, $target_user_id, $user_id]);
            if ($stmt->fetchColumn() > 0) {
                $message = "Une demande d'ami existe déjà avec cet utilisateur ou vous êtes déjà amis.";
            } else {
                // Vérifier si déjà amis
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM friends WHERE 
                                      (user1_id = ? AND user2_id = ?) OR 
                                      (user1_id = ? AND user2_id = ?)");
                $stmt->execute([$user_id, $target_user_id, $target_user_id, $user_id]);
                if ($stmt->fetchColumn() > 0) {
                    $message = "Vous êtes déjà amis avec cet utilisateur.";
                } else {
                    // Envoyer la demande d'ami
                    $stmt = $pdo->prepare("INSERT INTO friend_requests (sender_id, receiver_id) VALUES (?, ?)");
                    if ($stmt->execute([$user_id, $target_user_id])) {
                        $message = "Demande d'ami envoyée !";
                    } else {
                        $message = "Erreur lors de l'envoi de la demande.";
                    }
                }
            }
        }
    }

    // --- Gérer la recherche d'utilisateurs ---
    if (isset($_GET['search_query']) && !empty($_GET['search_query'])) {
        $search_query = '%' . $_GET['search_query'] . '%';
        // Exclure l'utilisateur actuel et les amis existants ou demandes en attente
        $stmt = $pdo->prepare("
            SELECT ID_Users, Pseudo 
            FROM users 
            WHERE Pseudo LIKE ? 
            AND ID_Users != ?
            AND ID_Users NOT IN (SELECT receiver_id FROM friend_requests WHERE sender_id = ?)
            AND ID_Users NOT IN (SELECT sender_id FROM friend_requests WHERE receiver_id = ?)
            AND ID_Users NOT IN (SELECT user2_id FROM friends WHERE user1_id = ?)
            AND ID_Users NOT IN (SELECT user1_id FROM friends WHERE user2_id = ?)
        ");
        $stmt->execute([$search_query, $user_id, $user_id, $user_id, $user_id, $user_id]);
        $search_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // --- Récupérer les demandes d'amis en attente (reçues) ---
    $stmt = $pdo->prepare("
        SELECT fr.request_id, u.ID_Users, u.Pseudo 
        FROM friend_requests fr
        JOIN users u ON fr.sender_id = u.ID_Users
        WHERE fr.receiver_id = ?
    ");
    $stmt->execute([$user_id]);
    $pending_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // --- Gérer les actions sur les demandes d'amis (accepter/refuser) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_request'])) {
        $request_id = intval($_POST['request_id']);
        $action = $_POST['action_request'];

        if ($action === 'accept') {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT sender_id, receiver_id FROM friend_requests WHERE request_id = ? AND receiver_id = ?");
            $stmt->execute([$request_id, $user_id]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($request) {
                // Ajouter à la table friends
                $stmt = $pdo->prepare("INSERT INTO friends (user1_id, user2_id) VALUES (?, ?)");
                $stmt->execute([$request['sender_id'], $request['receiver_id']]);
                
                // Supprimer la demande
                $stmt = $pdo->prepare("DELETE FROM friend_requests WHERE request_id = ?");
                $stmt->execute([$request_id]);
                $pdo->commit();
                $message = "Demande d'ami acceptée !";
            } else {
                $pdo->rollBack();
                $message = "Demande introuvable ou vous n'êtes pas le destinataire.";
            }
        } elseif ($action === 'decline') {
            $stmt = $pdo->prepare("DELETE FROM friend_requests WHERE request_id = ? AND receiver_id = ?");
            if ($stmt->execute([$request_id, $user_id])) {
                $message = "Demande d'ami refusée.";
            } else {
                $message = "Erreur lors du refus de la demande.";
            }
        }
    }

    // --- Récupérer la liste d'amis actuelle ---
    $stmt = $pdo->prepare("
        SELECT u.ID_Users, u.Pseudo 
        FROM friends f
        JOIN users u ON u.ID_Users = CASE 
            WHEN f.user1_id = ? THEN f.user2_id 
            ELSE f.user1_id 
        END
        WHERE f.user1_id = ? OR f.user2_id = ?
    ");
    $stmt->execute([$user_id, $user_id, $user_id]);
    $friends_list = $stmt->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {
    $message = "Erreur de base de données : " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Gérer mes Amis</title>
    <link rel="stylesheet" href="style.css">
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        body { font-family: Arial, sans-serif; background-color: #2c3e50; color: #ecf0f1; margin: 0; padding: 20px; }
        .container { max-width: 800px; margin: 30px auto; background-color: #34495e; padding: 25px; border-radius: 8px; box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2); }
        h1, h2 { color: #ecf0f1; border-bottom: 2px solid #3498db; padding-bottom: 10px; margin-bottom: 20px; }
        .message { padding: 10px; margin-bottom: 20px; border-radius: 5px; background-color: #27ae60; color: white; }
        .error { background-color: #e74c3c; }
        form { display: flex; gap: 10px; margin-bottom: 20px; }
        input[type="text"], input[type="submit"], button { padding: 10px 15px; border-radius: 5px; border: none; }
        input[type="text"] { flex-grow: 1; background-color: #4a667e; color: #ecf0f1; }
        input[type="submit"], button { cursor: pointer; background-color: #3498db; color: white; transition: background-color 0.2s; }
        input[type="submit"]:hover, button:hover { background-color: #2980b9; }
        .user-item { background-color: #4a667e; padding: 10px; border-radius: 5px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; }
        .user-item form { margin: 0; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <div class="container">
        <h1>Gérer mes Amis</h1>

        <p><a href="dashboard.php" style="color: #3498db; text-decoration: none;">Retour au tableau de bord</a></p>

        <?php if ($message): ?>
            <div class="message <?= strpos($message, 'Erreur') !== false || strpos($message, 'Pas assez') !== false || strpos($message, 'existe déjà') !== false ? 'error' : '' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <h2>Rechercher un utilisateur</h2>
        <form action="add_friend.php" method="GET">
            <input type="text" name="search_query" placeholder="Pseudo de l'utilisateur" required>
            <input type="submit" value="Rechercher">
        </form>

        <?php if (!empty($search_results)): ?>
            <h3>Résultats de la recherche :</h3>
            <?php foreach ($search_results as $user): ?>
                <div class="user-item">
                    <span><?= htmlspecialchars($user['Pseudo']) ?></span>
                    <form action="add_friend.php" method="POST">
                        <input type="hidden" name="send_request_to" value="<?= $user['ID_Users'] ?>">
                        <button type="submit">Envoyer une demande</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php elseif (isset($_GET['search_query']) && empty($search_results)): ?>
            <p>Aucun utilisateur trouvé pour "<?= htmlspecialchars($_GET['search_query']) ?>".</p>
        <?php endif; ?>

        <h2>Demandes d'amis reçues</h2>
        <?php if (!empty($pending_requests)): ?>
            <?php foreach ($pending_requests as $request): ?>
                <div class="user-item">
                    <span><?= htmlspecialchars($request['Pseudo']) ?> veut être votre ami</span>
                    <form action="add_friend.php" method="POST">
                        <input type="hidden" name="request_id" value="<?= $request['request_id'] ?>">
                        <button type="submit" name="action_request" value="accept">Accepter</button>
                        <button type="submit" name="action_request" value="decline">Refuser</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p>Aucune demande d'ami en attente.</p>
        <?php endif; ?>

        <h2>Mes Amis</h2>
        <?php if (!empty($friends_list)): ?>
            <?php foreach ($friends_list as $friend): ?>
                <div class="user-item">
                    <span><?= htmlspecialchars($friend['Pseudo']) ?></span>
                    </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p>Vous n'avez pas encore d'amis.</p>
        <?php endif; ?>

    </div>
</body>
</html>