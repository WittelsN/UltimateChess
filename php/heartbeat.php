<?php
// File: heartbeat.php
header('Content-Type: application/json');
require __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['uid'])) { echo json_encode(['success'=>false]); exit; }

try {
  // optional presence ping
  $pdo->prepare('UPDATE users SET last_seen = NOW() WHERE id = ?')->execute([$_SESSION['uid']]);

  // gentle cleanup only (no inserts)
  $pdo->prepare('DELETE FROM match_queue WHERE queued_at < NOW() - INTERVAL 2 MINUTE')->execute();

  echo json_encode(['success'=>true,'ts'=>time()]);
} catch (Throwable $e) {
  echo json_encode(['success'=>false]);
}
