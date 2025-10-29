// File: php/timeout.php
<?php
require __DIR__.'/config.php';
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if(!isset($_SESSION['uid'])){ echo json_encode(['success'=>false]); exit; }
$uid = (int)$_SESSION['uid'];

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$mid = (int)($in['match_id'] ?? 0);
if($mid<=0){ echo json_encode(['success'=>false]); exit; }

try{
  $pdo->beginTransaction();

  $st=$pdo->prepare("SELECT * FROM matches WHERE id=? FOR UPDATE");
  $st->execute([$mid]);
  $m=$st->fetch(PDO::FETCH_ASSOC);
  if(!$m){
    $pdo->rollBack();
    echo json_encode(['success'=>false]); exit;
  }

  // Idempotent: if already finished, return current result
  if(($m['status'] ?? '') === 'finished'){
    $pdo->rollBack();
    echo json_encode(['success'=>true,'already_finished'=>true,'result'=>$m['result'] ?? null,'winner_id'=>$m['winner_id'] ?? null]);
    exit;
  }

  // Only players can trigger
  $whiteId=(int)$m['white_id']; $blackId=(int)$m['black_id'];
  if($uid!==$whiteId && $uid!==$blackId){
    $pdo->rollBack(); echo json_encode(['success'=>false]); exit;
  }

  // Recompute clocks on server
  $w_ms = (int)($m['w_time_ms'] ?? 900000);
  $b_ms = (int)($m['b_time_ms'] ?? 900000);
  $last = !empty($m['last_move_at']) ? strtotime($m['last_move_at']) : time();
  $elapsed = max(0, time() - $last) * 1000;

  if(($m['turn'] ?? 'w') === 'w'){ $w_ms = max(0, $w_ms - $elapsed); }
  else                           { $b_ms = max(0, $b_ms - $elapsed); }

  // If no actual timeout, persist updated clocks and return
  if($w_ms > 0 && $b_ms > 0){
    $pdo->prepare("UPDATE matches SET w_time_ms=?, b_time_ms=?, updated_at=NOW() WHERE id=?")
        ->execute([$w_ms,$b_ms,$mid]);
    $pdo->commit();
    echo json_encode(['success'=>true,'no_timeout'=>true,'w_ms'=>$w_ms,'b_ms'=>$b_ms]);
    exit;
  }

 // Finish on timeout, update ELO and player_stats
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
echo json_encode(['success'=>true,'result'=>'timeout','winner_id'=>$winnerId,'loser_id'=>$loserId,'w_ms'=>$w_ms,'b_ms'=>$b_ms]);
exit;

}catch(Throwable $e){
  if($pdo->inTransaction()) $pdo->rollBack();
  echo json_encode(['success'=>false]);
}
