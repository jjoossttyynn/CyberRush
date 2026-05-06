<?php
// À inclure juste après <body> de chaque page.
// Musique + vidéo de fond (autoplay peut être bloqué: un clic / touche déclenchera la lecture).
?>

<audio id="background-music" src="assets/sounds/background_music.mp3" loop></audio>

<video autoplay muted loop playsinline id="background-video">
  <source src="assets/Fond.mp4" type="video/mp4">
</video>
<div class="overlay"></div>

<script>
  (function () {
    if (window.__cyberrush_bgmedia_init) return;
    window.__cyberrush_bgmedia_init = true;

    function readVol(key, fallback) {
      try {
        const v = localStorage.getItem(key);
        if (v === null || v === '') return fallback;
        const n = parseFloat(v);
        return Number.isFinite(n) ? n : fallback;
      } catch (_) {
        return fallback;
      }
    }

    function clamp01(x) { return Math.max(0, Math.min(1, x)); }

    const BGM_TRACKS = {
      'background_music.mp3': 'assets/sounds/background_music.mp3',
      'background_music2.mp3': 'assets/sounds/background_music2.mp3'
    };

    function readBgmTrack() {
      try {
        const key = localStorage.getItem('bgm_track') || 'background_music.mp3';
        return BGM_TRACKS[key] ? key : 'background_music.mp3';
      } catch (_) {
        return 'background_music.mp3';
      }
    }

    function applySelectedBgmSource(bgMusic) {
      if (!bgMusic) return 'background_music.mp3';
      const trackKey = readBgmTrack();
      const wantedSrc = BGM_TRACKS[trackKey];
      const currentSrc = bgMusic.getAttribute('src') || '';
      if (currentSrc !== wantedSrc) {
        bgMusic.setAttribute('src', wantedSrc);
        try { bgMusic.load(); } catch (_) {}
      }
      return trackKey;
    }

    function applyVolume() {
      const vMaster = readVol('volMaster', 1.0);
      const vMusic = readVol('volMusic', 1.0);

      const bgMusic = document.getElementById('background-music');
      if (bgMusic) bgMusic.volume = clamp01(vMaster * vMusic);

      const bgVideo = document.getElementById('background-video');
      if (bgVideo) bgVideo.muted = true;
    }

    function initMusic() {
      const bgMusic = document.getElementById('background-music');
      if (!bgMusic) return;
      const trackKey = applySelectedBgmSource(bgMusic);

      try {
        const savedTime = localStorage.getItem('bgm_time_' + trackKey);
        if (savedTime) bgMusic.currentTime = parseFloat(savedTime) || 0;
      } catch (_) {}

      const play = () => {
        applyVolume();
        const p = bgMusic.play();
        if (p && typeof p.catch === 'function') p.catch(() => {});
      };

      play();
      document.addEventListener('click', play, { once: true });
      document.addEventListener('keydown', play, { once: true });

      setInterval(() => {
        if (!bgMusic.paused) {
          try {
            const key = readBgmTrack();
            localStorage.setItem('bgm_time_' + key, String(bgMusic.currentTime));
          } catch (_) {}
        }
      }, 1000);
    }

    function ensureToastStack() {
      let stack = document.getElementById('ux-toast-stack');
      if (!stack) {
        stack = document.createElement('div');
        stack.id = 'ux-toast-stack';
        stack.setAttribute('aria-live', 'polite');
        stack.setAttribute('aria-atomic', 'false');
        document.body.appendChild(stack);
      }
      return stack;
    }

    function showUxToast(message, type) {
      if (!message) return;
      const stack = ensureToastStack();
      const toast = document.createElement('div');
      toast.className = 'ux-toast' + (type ? (' ' + type) : '');
      toast.textContent = String(message);
      stack.appendChild(toast);
      setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(-4px)';
        setTimeout(() => { try { toast.remove(); } catch (_) {} }, 220);
      }, 2800);
    }

    function enhanceA11yLabels() {
      const nodes = document.querySelectorAll('button, a, input[type="submit"], input[type="button"]');
      nodes.forEach((el) => {
        if (el.getAttribute('aria-label')) return;
        const title = (el.getAttribute('title') || '').trim();
        const txt = ('value' in el ? (el.value || '') : '') || (el.textContent || '');
        const cleaned = (title || txt || '').trim().replace(/\s+/g, ' ');
        if (cleaned) el.setAttribute('aria-label', cleaned);
      });
    }

    function setupMessageAutoHide() {
      const messages = document.querySelectorAll('.message, .alert, .toast');
      messages.forEach((el) => {
        const txt = (el.textContent || '').trim();
        if (!txt) return;
        const t = setTimeout(() => {
          el.style.transition = 'opacity .25s ease';
          el.style.opacity = '0';
          setTimeout(() => { try { el.remove(); } catch (_) {} }, 260);
        }, 6500);
        el.addEventListener('mouseenter', () => clearTimeout(t), { once: true });
      });
    }

    function setupFormSubmitGuard() {
      document.querySelectorAll('form').forEach((form) => {
        if (form.dataset.uxGuard === '1') return;
        form.dataset.uxGuard = '1';
        form.addEventListener('submit', () => {
          form.setAttribute('aria-busy', 'true');
          const submitters = form.querySelectorAll('button[type="submit"], input[type="submit"]');
          submitters.forEach((btn) => {
            if (btn.disabled) return;
            if (!btn.dataset.originalLabel) {
              btn.dataset.originalLabel = ('value' in btn) ? String(btn.value || '') : String(btn.innerText || '');
            }
            btn.disabled = true;
            if ('value' in btn) btn.value = 'Chargement...';
            else btn.innerText = 'Chargement...';
          });
          // Sécurité anti-blocage si une soumission est annulée côté JS.
          setTimeout(() => {
            if (document.contains(form)) {
              form.removeAttribute('aria-busy');
              submitters.forEach((btn) => {
                if (btn.dataset.originalLabel) {
                  if ('value' in btn) btn.value = btn.dataset.originalLabel;
                  else btn.innerText = btn.dataset.originalLabel;
                }
                btn.disabled = false;
              });
            }
          }, 8000);
        });
      });
    }

    function setupKeyboardUX() {
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          const modal = document.querySelector('[aria-modal="true"], .modal.show, .popup.show');
          if (modal && typeof modal.blur === 'function') modal.blur();
        }
      });
    }

    function getUxBtnVariant(el) {
      const cls = String(el.className || '').toLowerCase();
      const txt = String((el.textContent || '') + ' ' + (el.getAttribute('title') || '')).toLowerCase();
      const blob = cls + ' ' + txt;
      if (/(quit|danger|delete|remove|decline|cancel|abandon|logout|supprimer|annuler|rejeter)/.test(blob)) return 'danger';
      if (/(back|retour|secondary|close|fermer)/.test(blob)) return 'secondary';
      return 'primary';
    }

    function shouldButtonize(el) {
      const cls = String(el.className || '').toLowerCase();
      if (/header-banner-link|nav-item|legend-btn|close-btn/.test(cls)) return false;
      if (el.tagName === 'BUTTON') return true;
      if (el.tagName === 'INPUT') {
        const t = String(el.getAttribute('type') || '').toLowerCase();
        return t === 'submit' || t === 'button';
      }
      if (el.tagName === 'A') {
        return /(btn|button|back|lobby-btn|test-play-button|main-play-button|action-btn|remove-btn|add-btn|evolve-button)/.test(cls);
      }
      return false;
    }

    function setupButtonHomogeneity() {
      const nodes = document.querySelectorAll('a,button,input[type="submit"],input[type="button"]');
      nodes.forEach((el) => {
        if (!shouldButtonize(el)) return;
        el.classList.add('ux-btn');
        el.classList.remove('ux-btn-primary', 'ux-btn-secondary', 'ux-btn-danger');
        el.classList.add('ux-btn-' + getUxBtnVariant(el));
      });
    }

    function setupLayoutRemix() {
      const page = String((location.pathname || '').split('/').pop() || '').toLowerCase();
      // Le lobby possède son propre layout (CTA centré + dock bas).
      // On n'applique pas le remix global pour éviter un UI cassé sur machine vierge.
      if (!page || page === 'game.php' || page === 'game_lobby.php') return;
      document.body.setAttribute('data-page', page);

      const mark = (selector, cls) => {
        document.querySelectorAll(selector).forEach((el) => el.classList.add(cls));
      };

      // Boutons retour flottants (position homogène)
      mark('.lobby-btn, .btn-back, .back-link, .btn-retour', 'ux-pin-back');

      // CTA par page (position bas-droite, pile verticale)
      if (page === 'game_lobby.php') {
        mark('.main-play-button', 'ux-pin-cta');
        mark('.test-play-button', 'ux-pin-cta-2');
      } else if (page === 'choose_opponent.php') {
        mark('.btn-random', 'ux-pin-cta');
        mark('.btn-invite', 'ux-pin-cta-2');
      } else if (page === 'settings.php') {
        mark('.logout-button', 'ux-pin-cta');
      } else if (page === 'profile.php') {
        mark('.btn-save', 'ux-pin-cta');
        mark('.btn-delete', 'ux-pin-cta-2');
      } else if (page === 'friends.php') {
        mark('.add-btn', 'ux-pin-cta');
      }
    }

    document.addEventListener('DOMContentLoaded', () => {
      applyVolume();
      initMusic();
      enhanceA11yLabels();
      setupMessageAutoHide();
      setupFormSubmitGuard();
      setupKeyboardUX();
      // Désactivé par défaut: ces remixes globaux peuvent casser le layout
      // de pages gameplay (boutons déplacés, styles inattendus).
      const enableUxRemix = false;
      if (enableUxRemix) {
        setupButtonHomogeneity();
        setupLayoutRemix();
      }
      window.showUxToast = showUxToast;
    });
  })();
</script>

