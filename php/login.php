<?php
require __DIR__ . '/config.php';

$isJson = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
$in = $isJson ? (json_decode(file_get_contents('php://input'), true) ?: []) : $_POST;

$u = trim((string)($in['username'] ?? ''));
$p = (string)($in['password'] ?? '');

if ($u === '' || $p === '') {
  respond(false, 'invalid credentials', '../index.html?login=ok', '../login.html?err=');
}

try {
  $st = $pdo->prepare('SELECT id,username,email,password_hash FROM users WHERE username=?');
  $st->execute([$u]);
  $row = $st->fetch();

  if (!$row || !password_verify($p, $row['password_hash'])) {
    respond(false, 'invalid credentials', '../index.html?login=ok', '../login.html?err=');
  }

  $_SESSION['uid'] = (int)$row['id'];
  respond(true, 'ok', '../index.html?login=ok', '../login.html?err=');
} catch (Throwable $ex) {
  respond(false, 'server error', '../index.html?login=ok', '../login.html?err=');
}
