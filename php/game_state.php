<?php
// File: php/game_state.php
// Returns current user's queue status and, if present, the latest match.

header('Content-Type: application/json');
require __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['uid'])) { echo json_encode(['success'=>false,'message'=>'unauth']); exit; }
$uid = (int)$_SESSION['uid'];

try {
  // 1) Latest match for this user
  $st = $pdo->prepare('
    SELECT
      m.id, m.white_id, m.black_id, m.status, m.result, m.winner_id,
      m.turn, m.fen, m.w_time_ms, m.b_time_ms, m.updated_at,
      w.username AS white_username, b.username AS black_username
    FROM matches m
    LEFT JOIN users w ON w.id = m.white_id
    LEFT JOIN users b ON b.id = m.black_id
    WHERE (m.white_id = ? OR m.black_id = ?)
      AND m.status IN ("waiting","active")
    ORDER BY m.updated_at DESC
    LIMIT 1
  ');
  $st->execute([$uid,$uid]);
  $match = $st->fetch(PDO::FETCH_ASSOC) ?: null;
  if ($match) {
    $match['id']        = (int)$match['id'];
    $match['white_id']  = (int)$match['white_id'];
    $match['black_id']  = (int)$match['black_id'];
    $match['w_time_ms'] = (int)$match['w_time_ms'];
    $match['b_time_ms'] = (int)$match['b_time_ms'];
    if (isset($match['winner_id'])) $match['winner_id'] = $match['winner_id'] !== null ? (int)$match['winner_id'] : null;
  }

  // 2) Minimal state payload derived from matches table
  $state = null;
  $my_color = null;
  if ($match) {
    $state = [
      'fen'  => $match['fen']  ?: 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w - - 0 1',
      'turn' => $match['turn'] ?: 'w',
    ];
    // convenience opponent label
    $match['opponent_username'] =
      ($match['white_id'] === $uid) ? ($match['black_username'] ?? 'Opponent')
                                    : ($match['white_username'] ?? 'Opponent');
    // authoritative player color for client
    $my_color = ($match['white_id'] === $uid) ? 'w' : ( ($match['black_id'] === $uid) ? 'b' : null );
  }

  // 3) Queued flag only matters if no active/waiting match found
  $queued = false;
  if (!$match) {
    $q = $pdo->prepare('SELECT 1 FROM match_queue WHERE user_id = ? LIMIT 1');
    $q->execute([$uid]);
    $queued = (bool)$q->fetchColumn();
  }

  echo json_encode([
    'success'  => true,
    'me_id'    => $uid,
    'queued'   => $queued,
    'match'    => $match ?: null,
    'state'    => $state,
    'my_color' => $my_color,
  ]);
} catch (Throwable $e) {
  echo json_encode(['success'=>false,'message'=>'server_error']);
}
