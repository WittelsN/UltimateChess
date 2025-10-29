<?php
require __DIR__.'/config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['uid'])) { echo json_encode(['success'=>false,'message'=>'not authenticated']); exit; }

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$old = (string)($in['old_password'] ?? '');
$new = (string)($in['new_password'] ?? '');
$confirm = (string)($in['confirm'] ?? '');

if (strlen($new) < 6 || $new !== $confirm) {
  echo json_encode(['success'=>false,'message'=>'invalid or mismatched password']); exit;
}

$st = $pdo->prepare('SELECT password_hash FROM users WHERE id=?');
$st->execute([$_SESSION['uid']]);
$row = $st->fetch();
if(!$row || !password_verify($old, $row['password_hash'])) {
  echo json_encode(['success'=>false,'message'=>'current password incorrect']); exit;
}

$hash = password_hash($new, PASSWORD_BCRYPT);
$up = $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?');
$up->execute([$hash, $_SESSION['uid']]);

echo json_encode(['success'=>true,'message'=>'password updated']);
