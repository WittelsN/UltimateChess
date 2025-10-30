// File: php/ack_result.php
<?php
require __DIR__.'/config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['uid'])) { echo json_encode(['success'=>false]); exit; }

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$mid = (int)($in['match_id'] ?? 0);
if ($mid <= 0) { echo json_encode(['success'=>true]); exit; }

$st = $pdo->prepare("SELECT white_id, black_id FROM matches WHERE id=?");
$st->execute([$mid]);
$m = $st->fetch(PDO::FETCH_ASSOC);
if(!$m){ echo json_encode(['success'=>true]); exit; }

$uid = (int)$_SESSION['uid'];
$col = ($uid == (int)$m['white_id']) ? 'white_ack' : (($uid == (int)$m['black_id']) ? 'black_ack' : null);

try{
  if($col){
    $pdo->prepare("UPDATE matches SET $col=1 WHERE id=?")->execute([$mid]);
  }
}catch(Throwable $e){}

echo json_encode(['success'=>true]);
