<?php
// En-tete: fichier PHP du projet CyberRush.
ini_set('display_errors', '0');
error_reporting(E_ALL);
session_start();
require_once 'init_lang.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Classement - RushData</title>
  <?php require_once __DIR__ . '/background_media_head.php'; ?>
  <style>
    body{ margin:0; font-family:'Rajdhani', sans-serif; color:#fff; background:#1e1e2d; padding-top:110px; }
    .container{ max-width: 980px; margin:0 auto; padding: 20px; position:relative; z-index:1; }
    .top{ display:flex; justify-content:space-between; align-items:center; gap:12px; }
    .title{ font-size:2.1em; font-weight:900; letter-spacing:2px; text-transform:uppercase; }
    .tabs{ display:flex; gap:10px; }
    .tab{ padding:10px 16px; border-radius:999px; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.06); color:#fff; cursor:pointer; font-weight:800; letter-spacing:1px; }
    .tab.active{ background:rgba(0,255,127,0.16); border-color:rgba(0,255,127,0.5); box-shadow:0 0 18px rgba(0,255,127,0.18); }
    .panel{ margin-top:18px; background:rgba(30,30,45,0.86); border:1px solid rgba(255,255,255,0.08); border-radius:18px; overflow:hidden; }
    .row{ display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid rgba(255,255,255,0.06); }
    .row:last-child{ border-bottom:none; }
    .left{ display:flex; align-items:center; gap:12px; }
    .rank{ width:34px; height:34px; border-radius:10px; display:flex; align-items:center; justify-content:center; background:rgba(255,204,0,0.10); border:1px solid rgba(255,204,0,0.22); font-weight:900; }
    .name{ font-weight:900; letter-spacing:1px; }
    .wave{ font-weight:900; color:#00ff7f; }
    .sub{ color:#bbb; margin-top:8px; }
    .btn-back{ text-decoration:none; color:#ffcc00; font-weight:900; }
  </style>
</head>
<body>
  <?php require_once __DIR__ . '/background_media_body.php'; ?>
  <div class="container">
    <div class="top">
      <div>
        <div class="title">Classement</div>
        <div class="sub">Meilleure vague atteinte</div>
      </div>
      <div class="tabs">
        <button class="tab active" id="tab-global">Global</button>
        <button class="tab" id="tab-friends">Amis</button>
      </div>
      <a class="btn-back" href="game_lobby.php">⬅ Retour</a>
    </div>

    <div class="panel" id="board"></div>
  </div>

  <script>
    const board = document.getElementById('board');
    const tabGlobal = document.getElementById('tab-global');
    const tabFriends = document.getElementById('tab-friends');
    let scope = 'global';

    async function load() {
      const res = await fetch(`leaderboard_data.php?scope=${encodeURIComponent(scope)}&limit=50`, { cache: 'no-store' });
      const data = await res.json();
      if (!data || !data.success) { board.innerHTML = '<div class="row">Erreur chargement.</div>'; return; }
      const rows = data.rows || [];
      if (!rows.length) { board.innerHTML = '<div class="row">Aucune donnée.</div>'; return; }
      board.innerHTML = rows.map((r, i) => `
        <div class="row">
          <div class="left">
            <div class="rank">${i+1}</div>
            <div class="name">${escapeHtml(r.Pseudo || 'Joueur')}</div>
          </div>
          <div class="wave">Vague ${Number(r.best_wave || 0)}</div>
        </div>
      `).join('');
    }

    function escapeHtml(s){
      return String(s).replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    tabGlobal.onclick = () => { scope = 'global'; tabGlobal.classList.add('active'); tabFriends.classList.remove('active'); load(); };
    tabFriends.onclick = () => { scope = 'friends'; tabFriends.classList.add('active'); tabGlobal.classList.remove('active'); load(); };
    load();
  </script>
</body>
</html>

