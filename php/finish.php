<?php
// File: php/finish.php
header('Content-Type: application/json');
require __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['uid'])) { echo json_encode(['success'=>false,'message'=>'unauth']); exit; }

try {
  $in = json_decode(file_get_contents('php://input'), true) ?: [];
  $matchId = isset($in['match_id']) ? (int)$in['match_id'] : 0;
  $result  = isset($in['result']) ? strtolower(trim($in['result'])) : '';
  $loser   = isset($in['loser']) ? strtolower(trim($in['loser'])) : null; // 'w'|'b' for decisive results

  if ($matchId <= 0 || !in_array($result, ['checkmate','timeout','resign','stalemate'], true)) {
    echo json_encode(['success'=>false,'message'=>'bad_request']); exit;
  }

  // Load match (lock row)
  $st = $pdo->prepare('SELECT id, white_id, black_id, status FROM matches WHERE id = ? LIMIT 1');
  $st->execute([$matchId]);
  $m = $st->fetch(PDO::FETCH_ASSOC);
  if (!$m || ($m['status'] !== 'active' && $m['status'] !== 'waiting')) {
    echo json_encode(['success'=>false,'message'=>'not_active']); exit;
  }

  $whiteId = (int)$m['white_id'];
  $blackId = (int)$m['black_id'];

  // Helper: ensure player_stats rows exist for both players
  $pdo->prepare('INSERT IGNORE INTO player_stats (user_id, elo, wins, losses, updated_at) VALUES (?, 1200, 0, 0, NOW())')->execute([$whiteId]);
  $pdo->prepare('INSERT IGNORE INTO player_stats (user_id, elo, wins, losses, updated_at) VALUES (?, 1200, 0, 0, NOW())')->execute([$blackId]);

  // Compute winner/loser for decisive results
  $winnerId = null; $loserId = null;
  if ($result === 'stalemate') {
    // draw: no winner, no Elo change
  } elseif ($result === 'resign' || $result === 'timeout' || $result === 'checkmate') {
    if ($loser !== 'w' && $loser !== 'b') { echo json_encode(['success'=>false,'message'=>'loser_required']); exit; }
    $winnerId = ($loser === 'w') ? $blackId : $whiteId;
    $loserId  = ($loser === 'w') ? $whiteId : $blackId;
  }

  // Apply result
  if ($result === 'resign') {
    // For resign: update Elo + stats, then hard-delete match and its moves
    $pdo->beginTransaction();

    if ($winnerId) {
      // users table Elo
      $pdo->prepare('UPDATE users SET elo = elo + 300 WHERE id = ?')->execute([$winnerId]);
      $pdo->prepare('UPDATE users SET elo = elo - 100 WHERE id = ?')->execute([$loserId]);

      // player_stats Elo and W/L
      $pdo->prepare('UPDATE player_stats SET elo = elo + 300, wins = wins + 1, updated_at = NOW() WHERE user_id = ?')->execute([$winnerId]);
      $pdo->prepare('UPDATE player_stats SET elo = elo - 100, losses = losses + 1, updated_at = NOW() WHERE user_id = ?')->execute([$loserId]);
    }

    // Delete dependent records then match
    $pdo->prepare('DELETE FROM moves WHERE match_id = ?')->execute([$matchId]);
    $pdo->prepare('DELETE FROM matches WHERE id = ?')->execute([$matchId]);

    $pdo->commit();

    unset($_SESSION['play_intent']);
    echo json_encode(['success'=>true, 'result'=>'resign', 'winner_id'=>$winnerId, 'loser_id'=>$loserId, 'deleted'=>true]);
    exit;
  }

  // Non-resign: mark finished (keep row), update Elo/Stats if decisive
  $pdo->beginTransaction();

  $pdo->prepare('UPDATE matches SET status="finished", result=?, winner_id=?, updated_at=NOW() WHERE id=?')
      ->execute([$result, $winnerId, $matchId]);

  if ($winnerId) {
    // users Elo
    $pdo->prepare('UPDATE users SET elo = elo + 300 WHERE id = ?')->execute([$winnerId]);
    $pdo->prepare('UPDATE users SET elo = elo - 100 WHERE id = ?')->execute([$loserId]);

    // player_stats Elo and W/L
    $pdo->prepare('UPDATE player_stats SET elo = elo + 300, wins = wins + 1, updated_at = NOW() WHERE user_id = ?')->execute([$winnerId]);
    $pdo->prepare('UPDATE player_stats SET elo = elo - 100, losses = losses + 1, updated_at = NOW() WHERE user_id = ?')->execute([$loserId]);
  } else {
    // stalemate: no Elo change, no W/L change
  }

  $pdo->commit();

  unset($_SESSION['play_intent']);
  echo json_encode(['success'=>true, 'result'=>$result, 'winner_id'=>$winnerId, 'deleted'=>false]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  echo json_encode(['success'=>false,'message'=>'server_error','details'=>$e->getMessage()]);
}
