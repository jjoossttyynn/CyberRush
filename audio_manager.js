/**
 * AUDIO MANAGER GLOBAL (MULTI-CHANNEL)
 * Gère Master, Music et SFX séparément.
 */

// Application immédiate
applyGlobalVolume();

document.addEventListener("DOMContentLoaded", () => {
    applyGlobalVolume();
    initBackgroundMusic();
});

// --- 1. CALCUL ET APPLICATION DES VOLUMES ---
function applyGlobalVolume() {
    // Récupération des valeurs (Défaut 1.0 si vide)
    const vMaster = localStorage.getItem('volMaster') !== null ? parseFloat(localStorage.getItem('volMaster')) : 1.0;
    const vMusic = localStorage.getItem('volMusic') !== null ? parseFloat(localStorage.getItem('volMusic')) : 1.0;
    const vSfx = localStorage.getItem('volSfx') !== null ? parseFloat(localStorage.getItem('volSfx')) : 1.0;

    // Calcul des volumes effectifs
    const effectiveMusicVol = vMaster * vMusic;
    const effectiveSfxVol = vMaster * vSfx;

    // A. Appliquer à la musique de fond
    const bgMusic = document.getElementById('background-music');
    if (bgMusic) bgMusic.volume = effectiveMusicVol;

    // B. Appliquer aux SFX utilisés en jeu (ex: low HP)
    const lowHp = document.getElementById('sfx-lowhp');
    if (lowHp) lowHp.volume = effectiveSfxVol;

    // C. Appliquer à la vidéo de fond (Toujours muette)
    const bgVideo = document.getElementById('background-video');
    if (bgVideo) bgVideo.muted = true;
}

// --- 2. MUSIQUE DE FOND (Persistance) ---
function initBackgroundMusic() {
    const bgMusic = document.getElementById('background-music');
    if (!bgMusic) return;
    const trackToSrc = {
        'background_music.mp3': 'assets/sounds/background_music.mp3',
        'background_music2.mp3': 'assets/sounds/background_music2.mp3'
    };
    const trackKey = localStorage.getItem('bgm_track') || 'background_music.mp3';
    const targetSrc = trackToSrc[trackKey] || trackToSrc['background_music.mp3'];
    const currentSrc = bgMusic.getAttribute('src') || '';
    if (currentSrc !== targetSrc) {
        bgMusic.setAttribute('src', targetSrc);
        bgMusic.load();
    }

    // Reprise de la position
    const savedTime = localStorage.getItem('bgm_time_' + (trackToSrc[trackKey] ? trackKey : 'background_music.mp3'));
    if (savedTime) bgMusic.currentTime = parseFloat(savedTime);

    // Tentative de lecture
    const playPromise = bgMusic.play();
    if (playPromise !== undefined) {
        playPromise.catch(() => {
            console.log("Autoplay bloqué. Attente clic.");
            document.addEventListener('click', () => { bgMusic.play(); }, { once: true });
        });
    }

    // Sauvegarde régulière
    setInterval(() => {
        if (!bgMusic.paused) {
            const activeTrack = localStorage.getItem('bgm_track') || 'background_music.mp3';
            const key = trackToSrc[activeTrack] ? activeTrack : 'background_music.mp3';
            localStorage.setItem('bgm_time_' + key, bgMusic.currentTime);
        }
    }, 1000);
}

// Sons hover/click retirés à la demande.