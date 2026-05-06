<?php
// En-tete: fichier PHP du projet CyberRush.
session_start();
require_once 'db_connect.php'; // Assurez-vous que le chemin est correct

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
$user_id = $_SESSION['user_id'];

// Inclure ici le header commun si vous en avez un (header.php)
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quêtes</title>
    <?php require_once __DIR__ . '/background_media_head.php'; ?>
    <style>
        /* Styles de base pour la page des quêtes */
        body { font-family: Arial, sans-serif; background: #1e1e2d; color: #fff; padding: 20px; }
        .quest-container { background: #2a2a3e; padding: 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #444; }
        .quest-title { font-size: 1.4em; font-weight: bold; color: #ffcc00; margin-bottom: 5px; }
        .quest-description { margin-bottom: 10px; color: #ccc; }
        .progress-bar-container { background: #1a1a2e; border-radius: 5px; height: 10px; overflow: hidden; margin-bottom: 10px; border: 1px solid #555; }
        .progress-bar-fill { background: linear-gradient(90deg, #00ff7f, #00aa55); height: 100%; width: 0%; transition: width 0.5s ease; }
        .quest-progress-text { font-size: 0.9em; color: #aaa; margin-bottom: 10px; }
        .claim-button { background: #28a745; color: white; padding: 8px 15px; border: none; border-radius: 5px; cursor: pointer; font-weight: bold; }
        .claim-button:disabled { background: #6c757d; cursor: not-allowed; }
        .claimed-text { color: #00ff7f; font-weight: bold; }
        a.back-link { color: #ffcc00; text-decoration: none; display: block; margin-bottom: 20px; }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/background_media_body.php'; ?>
    <a href="game_lobby.php" class="back-link">&lt; Retour au Lobby</a>
    <h1>Vos Quêtes</h1>

    <div id="quests-list">
        <p>Chargement des quêtes...</p>
    </div>

    <script>
        const userId = <?= json_encode($user_id); ?>;

        async function fetchQuests() {
            try {
                const response = await fetch('get_player_quests.php'); // Appel au script backend
                const questsData = await response.json();
                const questsListDiv = document.getElementById('quests-list');
                questsListDiv.innerHTML = ''; // Vider le message de chargement

                if (questsData.success && questsData.quests.length > 0) {
                    questsData.quests.forEach(quest => {
                        const questDiv = document.createElement('div');
                        questDiv.className = 'quest-container';

                        const progressPercent = Math.min(100, (quest.current_value / quest.target_value) * 100);

                        questDiv.innerHTML = `
                            <div class="quest-title">${quest.title}</div>
                            <div class="quest-description">${quest.description}</div>
                            <div class="progress-bar-container">
                                <div class="progress-bar-fill" style="width: ${progressPercent}%;"></div>
                            </div>
                            <div class="quest-progress-text">${quest.current_value} / ${quest.target_value}</div>
                            <div class="quest-reward">Récompense : ${quest.reward_gold} Or, ${quest.reward_xp} XP</div>
                            <div id="status-${quest.id_quest}">
                                ${quest.status === 'Completed' ?
                                    `<button class="claim-button" onclick="claimReward(${quest.id_quest})">Récupérer</button>` :
                                 quest.status === 'Claimed' ?
                                    `<span class="claimed-text">Récupérée !</span>` :
                                    `<button class="claim-button" disabled>En cours</button>`
                                }
                            </div>
                        `;
                        questsListDiv.appendChild(questDiv);
                    });
                } else if (questsData.quests.length === 0) {
                    questsListDiv.innerHTML = '<p>Aucune quête disponible pour le moment.</p>';
                } else {
                     questsListDiv.innerHTML = `<p>Erreur: ${questsData.message || 'Impossible de charger les quêtes.'}</p>`;
                }
            } catch (error) {
                console.error("Erreur lors de la récupération des quêtes:", error);
                document.getElementById('quests-list').innerHTML = '<p>Erreur de communication avec le serveur.</p>';
            }
        }

        async function claimReward(questId) {
            const button = event.target;
            button.disabled = true;
            button.innerText = 'Traitement...';

            try {
                const response = await fetch('claim_quest_reward.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ quest_id: questId })
                });
                const result = await response.json();

                if (result.success) {
                    document.getElementById(`status-${questId}`).innerHTML = `<span class="claimed-text">Récupérée !</span>`;
                    // Optionnel : Mettre à jour l'affichage Or/XP dans le header si nécessaire
                    alert(`Récompense récupérée ! Vous avez gagné ${result.reward_gold} Or et ${result.reward_xp} XP.`);
                } else {
                    alert(`Erreur: ${result.message || 'Impossible de récupérer la récompense.'}`);
                    button.disabled = false;
                    button.innerText = 'Récupérer';
                }
            } catch (error) {
                console.error("Erreur lors de la récupération de la récompense:", error);
                alert('Erreur de communication avec le serveur.');
                button.disabled = false;
                button.innerText = 'Récupérer';
            }
        }

        // Charger les quêtes au chargement de la page
        document.addEventListener('DOMContentLoaded', fetchQuests);
    </script>
</body>
</html>