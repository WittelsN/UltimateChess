<?php
require __DIR__ . '/config.php';

$isJson = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
$in = $isJson ? (json_decode(file_get_contents('php://input'), true) ?: []) : $_POST;

$u = trim((string)($in['username'] ?? ''));
$e = trim((string)($in['email'] ?? ''));
$p = (string)($in['password'] ?? '');
$c = (string)($in['confirm'] ?? $p);

if (strlen($u) < 3 || !filter_var($e, FILTER_VALIDATE_EMAIL) || strlen($p) < 6) {
  respond(false, 'invalid fields', '../login.html?reg=ok', '../register.html?err=');
}
if ($p !== $c) {
  respond(false, 'passwords do not match', '../login.html?reg=ok', '../register.html?err=');
}

// Ensure table has a 'username' column. If your table uses 'name', rename it once:
// ALTER TABLE users CHANGE name username VARCHAR(100) NOT NULL;

try {
  $st = $pdo->prepare('SELECT 1 FROM users WHERE username=? OR email=?');
  $st->execute([$u, $e]);
  if ($st->fetch()) {
    respond(false, 'username or email taken', '../login.html?reg=ok', '../register.html?err=');
  }

  $hash = password_hash($p, PASSWORD_BCRYPT);
  $ins = $pdo->prepare('INSERT INTO users (username,email,password_hash) VALUES (?,?,?)');
  $ins->execute([$u, $e, $hash]);

  respond(true, 'ok', '../login.html?reg=ok', '../register.html?err=');
} catch (Throwable $ex) {
  respond(false, 'server error', '../login.html?reg=ok', '../register.html?err=');
}
