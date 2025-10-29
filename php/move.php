<?php
require __DIR__.'/config.php';
header('Content-Type: application/json');

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$in = json_decode(file_get_contents('php://input'), true);
if (!isset($_SESSION['uid'], $in['match_id'], $in['fen'])) {
  echo json_encode(['success'=>false,'message'=>'bad input']); exit;
}
$uid = (int)$_SESSION['uid'];
$mid = (int)$in['match_id'];
$fen = trim($in['fen']);

try {
  $pdo->beginTransaction();

  $st = $pdo->prepare("SELECT * FROM matches WHERE id=? FOR UPDATE");
  $st->execute([$mid]);
  $m = $st->fetch(PDO::FETCH_ASSOC);
  // after you SELECT the match row into $m and before any updates:
  $myColor = ($m['white_id'] == $uid ? 'w' : ($m['black_id'] == $uid ? 'b' : null));
  if (!$myColor) { echo json_encode(['success'=>false,'message'=>'not player']); exit; }

$dbTurn = strtolower($m['turn'] ?? 'w');
if ($dbTurn !== $myColor) { echo json_encode(['success'=>false,'message'=>'turn']); exit; }


  if (!$m) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>'no match']); exit; }
  if (($m['status'] ?? '') !== 'active') { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>'inactive']); exit; }

  $dbTurn = strtolower(trim($m['turn'] ?? 'w'));
  $dbTurn = ($dbTurn === 'b') ? 'b' : 'w';

  $myColor = ((int)$m['white_id'] === $uid) ? 'w' : (((int)$m['black_id'] === $uid) ? 'b' : null);
  if (!$myColor) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>'not player']); exit; }
  if ($dbTurn !== $myColor) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>'turn']); exit; }

  $w_ms = (int)($m['w_time_ms'] ?? 900000);
  $b_ms = (int)($m['b_time_ms'] ?? 900000);
  if ($w_ms <= 0) $w_ms = 900000;
  if ($b_ms <= 0) $b_ms = 900000;

  $now  = new DateTimeImmutable('now');
  $last = !empty($m['last_move_at']) ? new DateTimeImmutable($m['last_move_at']) : $now;
  $elapsed_ms = max(0, ($now->getTimestamp() - $last->getTimestamp()) * 1000);

  if ($dbTurn === 'w') { $w_ms = max(0, $w_ms - $elapsed_ms); }
  else                 { $b_ms = max(0, $b_ms - $elapsed_ms); }

if ($w_ms <= 0 || $b_ms <= 0) {
  // TIMEOUT: finish match, ELO, stats
  $whiteId = (int)$m['white_id'];
  $blackId = (int)$m['black_id'];
  $loserId  = ($w_ms <= 0) ? $whiteId : $blackId;
  $winnerId = ($loserId === $whiteId) ? $blackId : $whiteId;

  $pdo->prepare("UPDATE matches
                   SET status='finished', result='timeout', winner_id=?, w_time_ms=?, b_time_ms=?, updated_at=NOW()
                 WHERE id=?")->execute([$winnerId,$w_ms,$b_ms,$mid]);

  $pdo->prepare("UPDATE users SET elo = elo + 300 WHERE id=?")->execute([$winnerId]);
  $pdo->prepare("UPDATE users SET elo = elo - 100 WHERE id=?")->execute([$loserId]);

  $pdo->prepare("INSERT INTO player_stats (user_id,matches,wins,losses)
                 VALUES (?,1,1,0)
                 ON DUPLICATE KEY UPDATE matches=matches+1,wins=wins+1")->execute([$winnerId]);

  $pdo->prepare("INSERT INTO player_stats (user_id,matches,wins,losses)
                 VALUES (?,1,0,1)
                 ON DUPLICATE KEY UPDATE matches=matches+1,losses=losses+1")->execute([$loserId]);

  $pdo->commit();
echo json_encode([
    'success'=>true,
    'finished'=>true,
    'result'=>'timeout',
    'winner_id'=>$winnerId,
    'loser_id'=>$loserId
  ]);
  exit;
}


  $next = ($dbTurn === 'w') ? 'b' : 'w';
  $upd = $pdo->prepare("UPDATE matches SET fen=?, turn=?, w_time_ms=?, b_time_ms=?, last_move_at=NOW(), updated_at=NOW() WHERE id=?");
  $upd->execute([$fen, $next, $w_ms, $b_ms, $mid]);

  $pdo->commit();
  echo json_encode(['success'=>true,'finished'=>false,'w_ms'=>$w_ms,'b_ms'=>$b_ms,'next'=>$next]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  echo json_encode(['success'=>false,'message'=>'server']);
}
