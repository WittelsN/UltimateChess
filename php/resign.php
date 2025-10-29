<?php
require __DIR__.'/config.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
if (!isset($_SESSION['uid'],$input['match_id'])) { echo json_encode(['success'=>false]); exit; }
$uid=(int)$_SESSION['uid']; $mid=(int)$input['match_id'];

$pdo->beginTransaction();
$st = $pdo->prepare("SELECT * FROM matches WHERE id=? FOR UPDATE");
$st->execute([$mid]);
$m = $st->fetch(PDO::FETCH_ASSOC);
if(!$m || $m['status']!=='active'){ $pdo->rollBack(); echo json_encode(['success'=>false]); exit; }

$whiteId=(int)$m['white_id']; $blackId=(int)$m['black_id'];
$loserId = ($whiteId===$uid) ? $whiteId : $blackId;
$winnerId = ($loserId===$whiteId) ? $blackId : $whiteId;

$pdo->prepare("UPDATE matches SET status='finished', result='resign', winner_id=?, updated_at=NOW() WHERE id=?")
    ->execute([$winnerId,$mid]);

$pdo->prepare("UPDATE users SET elo = elo + 300 WHERE id=?")->execute([$winnerId]);
$pdo->prepare("UPDATE users SET elo = elo - 100 WHERE id=?")->execute([$loserId]);

$pdo->commit();
echo json_encode(['success'=>true,'winner_id'=>$winnerId,'loser_id'=>$loserId]);
