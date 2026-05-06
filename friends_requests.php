<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = '';

// Accepter une demande
if (isset($_GET['accept']) && is_numeric($_GET['accept'])) {
    $sender_id = $_GET['accept'];
    try {
        $stmt = $pdo->prepare("UPDATE friends SET Status = 'Accepted' WHERE Sender_ID = ? AND Receiver_ID = ?");
        $stmt->execute([$sender_id, $user_id]);
        $message = "La demande a été acceptée !";
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
    }
}

// Refuser une demande
if (isset($_GET['decline']) && is_numeric($_GET['decline'])) {
    $sender_id = $_GET['decline'];
    try {
        $stmt = $pdo->prepare("DELETE FROM friends WHERE Sender_ID = ? AND Receiver_ID = ?");
        $stmt->execute([$sender_id, $user_id]);
        $message = "La demande a été refusée !";
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
    }
}

// Récupérer les demandes en attente
$stmt = $pdo->prepare("SELECT f.Sender_ID, u.Pseudo FROM friends f 
                       JOIN users u ON f.Sender_ID = u.ID_Users
                       WHERE f.Receiver_ID = ? AND f.Status = 'Pending'");
$stmt->execute([$user_id]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Demandes d'ami</title>
<?php require_once __DIR__ . '/background_media_head.php'; ?>
<style>
body { font-family: Arial, sans-serif; background: #1e1e2d; color: #fff; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; text-align: center; }
.container { background: #2a2a3e; padding: 40px; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.5); width: 80%; max-width: 500px; }
h2 { color: #ff9900; margin-bottom: 20px; }
.request { display: flex; justify-content: space-between; align-items: center; margin: 10px 0; padding: 10px; background: #3c3c5a; border-radius: 10px; }
.request a { padding: 8px 15px; color: #1e1e2d; text-decoration: none; border-radius: 8px; font-weight: bold; margin-left: 5px; }
.accept { background: #00ff7f; }
.accept:hover { background: #00e06e; transform: translateY(-2px); }
.decline { background: #ff4d4d; }
.decline:hover { background: #e03a3a; transform: translateY(-2px); }
.message { margin-bottom: 20px; padding: 10px; border-radius: 10px; background: #3a4a5e; color: #fff; }
.back-link { display: block; margin-top: 20px; color: #ff9900; text-decoration: none; font-weight: bold; }
.back-link:hover { color: #ffcc00; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/background_media_body.php'; ?>
<div class="container">
<h2>Demandes d'ami</h2>

<?php if ($message): ?>
    <div class="message"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php if (count($requests) > 0): ?>
    <?php foreach ($requests as $req): ?>
        <div class="request">
            <span><?= htmlspecialchars($req['Pseudo']) ?></span>
            <div>
                <a href="friends_requests.php?accept=<?= $req['Sender_ID'] ?>" class="accept">Accepter</a>
                <a href="friends_requests.php?decline=<?= $req['Sender_ID'] ?>" class="decline">Refuser</a>
            </div>
        </div>
    <?php endforeach; ?>
<?php else: ?>
    <p>Aucune demande en attente.</p>
<?php endif; ?>

<a href="add_friend.php" class="back-link">Retour à ajouter un ami</a>
</div>
</body>
</html>
