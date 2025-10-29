<?php
// File: leave_queue.php
header('Content-Type: application/json');
require __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['uid'])) { echo json_encode(['success'=>false]); exit; }
$uid = (int)$_SESSION['uid'];

try { $pdo->prepare('DELETE FROM match_queue WHERE user_id = ?')->execute([$uid]); } catch (Throwable $e) {}

unset($_SESSION['play_intent']);

echo json_encode(['success'=>true]);
