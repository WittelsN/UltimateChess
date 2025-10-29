<?php
require __DIR__.'/config.php';
header('Content-Type: application/json');


if (!isset($_SESSION['uid'])) {
  echo json_encode(['auth'=>false]); exit;
}

$st = $pdo->prepare('SELECT id, username, email, created_at, elo FROM users WHERE id=?');
$st->execute([$_SESSION['uid']]);
$u = $st->fetch();

if (!$u) { echo json_encode(['auth'=>false]); exit; }

// Pull stats from player_stats (no `matches` column in table)
$ps = $pdo->prepare('
  SELECT
    COALESCE(wins,0)   AS wins,
    COALESCE(losses,0) AS losses,
    COALESCE(elo,1200) AS elo
  FROM player_stats
  WHERE user_id = ?
  LIMIT 1
');
$ps->execute([$_SESSION['uid']]);
$stats = $ps->fetch(PDO::FETCH_ASSOC) ?: ['wins'=>0,'losses'=>0,'elo'=>($u['elo'] ?? 1200)];

$u['wins']    = (int)$stats['wins'];
$u['losses']  = (int)$stats['losses'];
$u['matches'] = $u['wins'] + $u['losses'];
$u['elo']     = (int)($stats['elo'] ?? ($u['elo'] ?? 1200));


echo json_encode(['auth'=>true,'user'=>$u]);


