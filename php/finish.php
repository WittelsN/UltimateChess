<?php
// Finalize a match. Handles resign, timeout, checkmate, stalemate.
header('Content-Type: application/json');
require __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['uid'])) { echo json_encode(['success'=>false,'message'=>'unauth']); exit; }

try {
  $in = json_decode(file_get_contents('php://input'), true) ?: [];
  $matchId = isset($in['match_id']) ? (int)$in['match_id'] : 0;
  $result  = isset($in['result']) ? strtolower(trim($in['result'])) : '';
  $loser   = isset($in['loser']) ? strtolower(trim($in['loser'])) : null; // 'w'|'b' for decisive

  if ($matchId <= 0 || !in_array($result, ['checkmate','timeout','resign','stalemate'], true)) {
    echo json_encode(['success'=>false,'message'=>'bad_request']); exit;
  }

  // Lock the match row to prevent double-finishes
  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT id, white_id, black_id, status FROM matches WHERE id = ? FOR UPDATE');
  $st->execute([$matchId]);
  $m = $st->fetch(PDO::FETCH_ASSOC);

  if (!$m || ($m['status'] !== 'active' && $m['status'] !== 'waiting')) {
    $pdo->rollBack();
    echo json_encode(['success'=>false,'message'=>'not_active']); exit;
  }

  $whiteId = (int)$m['white_id'];
  $blackId = (int)$m['black_id'];

  // Ensure player_stats exists for both players
  $mk = $pdo->prepare('INSERT IGNORE INTO player_stats (user_id, elo, wins, losses, updated_at) VALUES (?,1200,0,0,NOW())');
  $mk->execute([$whiteId]);
  $mk->execute([$blackId]);

  // Determine winner/loser for decisive results
  $winnerId = null; $loserId = null;
  if ($result !== 'stalemate') {
    if ($loser !== 'w' && $loser !== 'b') {
      $pdo->rollBack();
      echo json_encode(['success'=>false,'message'=>'loser_required']); exit;
    }
    $winnerId = ($loser === 'w') ? $blackId : $whiteId;
    $loserId  = ($loser === 'w') ? $whiteId : $blackId;
  }

  if ($result === 'resign') {
    // Update ELO and stats, then delete moves and match
    if ($winnerId) {
      $pdo->prepare('UPDATE users SET elo = COALESCE(elo,1200) + 300 WHERE id = ?')->execute([$winnerId]);
      $pdo->prepare('UPDATE users SET elo = COALESCE(elo,1200) - 100 WHERE id = ?')->execute([$loserId]);
      $pdo->prepare('UPDATE player_stats SET elo = elo + 300, wins = wins + 1, updated_at = NOW() WHERE user_id = ?')->execute([$winnerId]);
      $pdo->prepare('UPDATE player_stats SET elo = elo - 100, losses = losses + 1, updated_at = NOW() WHERE user_id = ?')->execute([$loserId]);
    }
    $pdo->prepare('DELETE FROM moves WHERE match_id = ?')->execute([$matchId]);
    $pdo->prepare('DELETE FROM matches WHERE id = ?')->execute([$matchId]);

    $pdo->commit();
    unset($_SESSION['play_intent']);
    echo json_encode(['success'=>true,'result'=>'resign','winner_id'=>$winnerId,'deleted'=>true]);
    exit;
  }

  // Non-resign: keep the match row and mark finished
  $pdo->prepare('UPDATE matches SET status="finished", result=?, winner_id=?, updated_at=NOW() WHERE id=?')
      ->execute([$result, $winnerId, $matchId]);

  if ($winnerId) {
    $pdo->prepare('UPDATE users SET elo = COALESCE(elo,1200) + 300 WHERE id = ?')->execute([$winnerId]);
    $pdo->prepare('UPDATE users SET elo = COALESCE(elo,1200) - 100 WHERE id = ?')->execute([$loserId]);
    $pdo->prepare('UPDATE player_stats SET elo = elo + 300, wins = wins + 1, updated_at = NOW() WHERE user_id = ?')->execute([$winnerId]);
    $pdo->prepare('UPDATE player_stats SET elo = elo - 100, losses = losses + 1, updated_at = NOW() WHERE user_id = ?')->execute([$loserId]);
  }

  $pdo->commit();
  unset($_SESSION['play_intent']);
  echo json_encode(['success'=>true,'result'=>$result,'winner_id'=>$winnerId,'deleted'=>false]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  echo json_encode(['success'=>false,'message'=>'server_error']);
}
