<!-- En-tete: page PHP/HTML du projet CyberRush. -->
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Prealpha CyberRush</title>
<?php require_once __DIR__ . '/background_media_head.php'; ?>
<style>
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: radial-gradient(ellipse at center, #1e1e2d 0%, #12121f 100%);
    overflow: hidden;
    color: #fff;
}

.arena {
    position: relative;
    width: 100%;
    height: 100vh;
}

/* Grille */
.grid {
    position: absolute;
    display: grid;
    grid-template-columns: repeat(8, 60px);
    grid-template-rows: repeat(4, 60px);
    gap: 10px;
    background: linear-gradient(135deg, #1a1a2e, #2a2a3e);
    border: 2px solid #00ff7f;
    box-shadow: 0 0 10px #00ff7f, 0 0 20px #00ff7f inset;
    padding: 10px;
}

.player-grid { bottom: 120px; left: 50%; transform: translateX(-50%); }
.opponent-grid { top: 120px; left: 50%; transform: translateX(-50%) rotate(180deg); }

.cell {
    width: 60px;
    height: 60px;
    background: #2a2a3e;
    border-radius: 10px;
    box-shadow: 0 0 5px #00ff7f inset;
}

/* Unités */
.unit-bar {
    position: absolute;
    display: flex;
    gap: 15px;
}

.player-units { bottom: 40px; left: 50%; transform: translateX(-50%); }
.opponent-units { top: 40px; left: 50%; transform: translateX(-50%) rotate(180deg); }

.unit {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #00ff7f, #00cc5f);
    border-radius: 10px;
    box-shadow: 0 0 10px #00ff7f;
    display: flex;
    justify-content: center;
    align-items: center;
    font-weight: bold;
    color: #1e1e2d;
    cursor: pointer;
    transition: transform 0.2s, box-shadow 0.2s;
}

.unit:hover {
    transform: scale(1.1);
    box-shadow: 0 0 15px #00ff7f, 0 0 25px #00ff7f inset;
}

/* Waves */
.wave {
    position: absolute;
    width: 20px;
    height: 20px;
    background: radial-gradient(circle, #ff4444, #990000);
    border-radius: 50%;
    box-shadow: 0 0 10px #ff4444, 0 0 20px #ff0000 inset;
}

/* Texte central */
.center-text {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    color: #ff9900;
    text-shadow: 0 0 10px #ff9900, 0 0 20px #ffcc00;
    background: rgba(0,0,0,0.3);
    padding: 8px 20px;
    border-radius: 10px;
    font-size: 1.5em;
}
</style>
</head>
<body>
<?php require_once __DIR__ . '/background_media_body.php'; ?>
<div class="arena">
    <!-- Grilles -->
    <div class="grid player-grid">
        <?php for($i=0;$i<32;$i++): ?>
            <div class="cell"></div>
        <?php endfor; ?>
    </div>
    <div class="grid opponent-grid">
        <?php for($i=0;$i<32;$i++): ?>
            <div class="cell"></div>
        <?php endfor; ?>
    </div>

    <!-- Barre d'unités -->
    <div class="unit-bar player-units">
        <?php for($i=1;$i<=6;$i++): ?>
            <div class="unit">U<?=$i?></div>
        <?php endfor; ?>
    </div>
    <div class="unit-bar opponent-units">
        <?php for($i=1;$i<=6;$i++): ?>
            <div class="unit">U<?=$i?></div>
        <?php endfor; ?>
    </div>

    <!-- Texte central -->
    <div class="center-text">00:30</div>
</div>

<script>
const arena = document.querySelector('.arena');
const playerGrid = document.querySelector('.player-grid');
const gridRect = playerGrid.getBoundingClientRect();

function createWave() {
    const wave = document.createElement('div');
    wave.className = 'wave';
    arena.appendChild(wave);

    // Positions initiales (en bas à gauche en dehors de la grille)
    let x = gridRect.left - 30; // marge extérieure
    let y = gridRect.bottom + 10; // juste en dessous de la grille
    wave.style.left = x + 'px';
    wave.style.top = y + 'px';

    let step = 2;
    let phase = 0;

    function move() {
        if(phase===0) {
            // Monter le long du côté gauche
            y -= step;
            if(y <= gridRect.top - 10) phase++;
        } else if(phase===1) {
            // Aller à droite en haut
            x += step;
            if(x >= gridRect.right + 10 - 20) phase++;
        } else if(phase===2) {
            // Descendre le long du côté droit
            y += step;
            if(y >= gridRect.bottom + 10 - 20) phase++;
        }
        wave.style.left = x + 'px';
        wave.style.top = y + 'px';
        if(phase<3) requestAnimationFrame(move);
    }
    move();
}

// Générer des vagues toutes les 2s
setInterval(createWave, 2000);
</script>
</body>
</html>
