<?php
require __DIR__.'/config.php';
header('Content-Type: application/json');

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['uid'])) { echo json_encode(['success'=>false,'message'=>'not authenticated']); exit; }

$in  = json_decode(file_get_contents('php://input'), true) ?: [];
$mid = (int)($in['match_id'] ?? 0);
$fen = trim((string)($in['fen'] ?? ''));

if ($mid <= 0 || $fen==='') { echo json_encode(['success'=>false,'message'=>'bad input']); exit; }

try {
  $pdo->beginTransaction();

  $st = $pdo->prepare('SELECT * FROM matches WHERE id=? FOR UPDATE');
  $st->execute([$mid]);
  $m = $st->fetch(PDO::FETCH_ASSOC);

  if (!$m) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>'no match']); exit; }
  if (($m['status'] ?? '') !== 'active') { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>'inactive']); exit; }

  $uid     = (int)$_SESSION['uid'];
  $whiteId = (int)$m['white_id'];
  $blackId = (int)$m['black_id'];

  $myColor = ($whiteId === $uid) ? 'w' : (($blackId === $uid) ? 'b' : null);
  if (!$myColor) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>'not player']); exit; }

  $dbTurn = strtolower(trim($m['turn'] ?? 'w'));
  $dbTurn = ($dbTurn === 'b') ? 'b' : 'w';
  if ($dbTurn !== $myColor) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>'turn']); exit; }

  // Recompute clocks
  $w_ms = (int)($m['w_time_ms'] ?? 900000);
  $b_ms = (int)($m['b_time_ms'] ?? 900000);
  if ($w_ms <= 0) $w_ms = 900000;
  if ($b_ms <= 0) $b_ms = 900000;

  $now       = new DateTimeImmutable('now');
  $lastMove  = !empty($m['last_move_at']) ? new DateTimeImmutable($m['last_move_at']) : $now;
  $elapsedMs = max(0, ($now->getTimestamp() - $lastMove->getTimestamp()) * 1000);

  if ($dbTurn === 'w') $w_ms = max(0, $w_ms - $elapsedMs);
  else                 $b_ms = max(0, $b_ms - $elapsedMs);

  // Timeout check
  if ($w_ms <= 0 || $b_ms <= 0) {
    $loserId  = ($w_ms <= 0) ? $whiteId : $blackId;
    $winnerId = ($loserId === $whiteId) ? $blackId : $whiteId;

    $pdo->prepare('UPDATE matches
                     SET status="finished", result="timeout", winner_id=?, w_time_ms=?, b_time_ms=?, updated_at=NOW()
                   WHERE id=?')->execute([$winnerId,$w_ms,$b_ms,$mid]);

    $pdo->prepare('UPDATE users SET elo = COALESCE(elo,1200) + 300 WHERE id=?')->execute([$winnerId]);
    $pdo->prepare('UPDATE users SET elo = COALESCE(elo,1200) - 100 WHERE id=?')->execute([$loserId]);

    $pdo->prepare('INSERT INTO player_stats (user_id,matches,wins,losses)
                   VALUES (?,1,1,0)
                   ON DUPLICATE KEY UPDATE matches=matches+1,wins=wins+1')->execute([$winnerId]);

    $pdo->prepare('INSERT INTO player_stats (user_id,matches,wins,losses)
                   VALUES (?,1,0,1)
                   ON DUPLICATE KEY UPDATE matches=matches+1,losses=losses+1')->execute([$loserId]);

    $pdo->commit();
    echo json_encode(['success'=>true,'finished'=>true,'result'=>'timeout','winner_id'=>$winnerId,'loser_id'=>$loserId,'w_ms'=>$w_ms,'b_ms'=>$b_ms]);
    exit;
  }

  // Apply move
  $next = ($dbTurn === 'w') ? 'b' : 'w';
  $pdo->prepare('UPDATE matches SET fen=?, turn=?, w_time_ms=?, b_time_ms=?, last_move_at=NOW(), updated_at=NOW() WHERE id=?')
      ->execute([$fen, $next, $w_ms, $b_ms, $mid]);

  $pdo->commit();
  echo json_encode(['success'=>true,'finished'=>false,'w_ms'=>$w_ms,'b_ms'=>$b_ms,'next'=>$next]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  echo json_encode(['success'=>false,'message'=>'server']);
}
