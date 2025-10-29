<?php
// File: php/queue_join.php
// Behavior:
// 1) On click, enqueue the user.
// 2) If an opponent is already queued, atomically:
//    - Remove ANY existing active game involving either user (and its moves)
//    - Create ONE new match (first-in-queue = White, later clicker = Black)
//    - Remove both queue rows
// 3) Return JSON for the client. Polling on play.html will show the board.

header('Content-Type: application/json');
require __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['uid'])) { echo json_encode(['success'=>false,'message'=>'unauth']); exit; }
$uid = (int)$_SESSION['uid'];

try {
  $INIT_MS   = 15 * 60 * 1000; // 900000 per side
  $START_FEN = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w - - 0 1';

  $pdo->beginTransaction();

  // Enqueue caller (idempotent if match_queue.user_id is UNIQUE/PK)
  $pdo->prepare('INSERT IGNORE INTO match_queue (user_id, queued_at) VALUES (?, NOW())')->execute([$uid]);

  // Lock my row and read queued_at
  $meStmt = $pdo->prepare('SELECT user_id, queued_at FROM match_queue WHERE user_id = ? FOR UPDATE');
  $meStmt->execute([$uid]);
  $me = $meStmt->fetch(PDO::FETCH_ASSOC);
  if (!$me) { $pdo->commit(); echo json_encode(['success'=>true,'queued'=>true,'matched'=>false]); exit; }

  // Lock earliest opponent row
  $oppStmt = $pdo->prepare('
    SELECT user_id, queued_at
    FROM match_queue
    WHERE user_id <> ?
    ORDER BY queued_at ASC, user_id ASC
    LIMIT 1
    FOR UPDATE
  ');
  $oppStmt->execute([$uid]);
  $opp = $oppStmt->fetch(PDO::FETCH_ASSOC);

  if (!$opp) {
    // Nobody else queued → remain queued
    $pdo->commit();
    echo json_encode(['success'=>true,'queued'=>true,'matched'=>false]);
    exit;
  }

  // Only the later joiner creates the match
  $myQA  = strtotime($me['queued_at']);
  $oppQA = strtotime($opp['queued_at']);
  $iAmLater = ($myQA > $oppQA) || ($myQA === $oppQA && $uid > (int)$opp['user_id']);
  if (!$iAmLater) {
    $pdo->commit();
    echo json_encode(['success'=>true,'queued'=>true,'matched'=>false]);
    exit;
  }

  // === CLEANUP: remove any existing ACTIVE match for either user ===
  $u1 = (int)$opp['user_id']; // earliest (will be White)
  $u2 = $uid;                  // later  (will be Black)

  $oldIds = [];
  $oldSel = $pdo->prepare('
    SELECT id
    FROM matches
    WHERE status = "active"
      AND (white_id IN (?, ?) OR black_id IN (?, ?))
  ');
  $oldSel->execute([$u1, $u2, $u1, $u2]);
  while ($row = $oldSel->fetch(PDO::FETCH_ASSOC)) $oldIds[] = (int)$row['id'];

  if ($oldIds) {
    // Delete dependent moves first, then matches
    $in = implode(',', array_fill(0, count($oldIds), '?'));
    $delMoves = $pdo->prepare("DELETE FROM moves WHERE match_id IN ($in)");
    $delMoves->execute($oldIds);

    $delMatches = $pdo->prepare("DELETE FROM matches WHERE id IN ($in)");
    $delMatches->execute($oldIds);
  }

  // === CREATE the new match (first-in-queue = White) ===
  $whiteId = $u1;
  $blackId = $u2;

  $ins = $pdo->prepare('
    INSERT INTO matches
      (white_id, black_id, status, turn, fen, w_time_ms, b_time_ms, created_at, updated_at, last_move_at)
    VALUES
      (?,       ?,        "active", "w",  ?,   ?,         ?,         NOW(),      NOW(),      NOW())
  ');
  $ins->execute([$whiteId, $blackId, $START_FEN, $INIT_MS, $INIT_MS]);
  $matchId = (int)$pdo->lastInsertId();

  // Remove both from queue
  $pdo->prepare('DELETE FROM match_queue WHERE user_id IN (?, ?)')->execute([$whiteId, $blackId]);

  $pdo->commit();

  // Client polling of game_state will detect the new match and show the board
  echo json_encode([
    'success'  => true,
    'queued'   => false,
    'matched'  => true,
    'match_id' => $matchId,
    'color'    => 'b' // later joiner
  ]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  echo json_encode(['success'=>false,'message'=>'server_error']);
}
