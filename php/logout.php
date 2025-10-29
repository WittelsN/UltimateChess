<?php
// File: logout.php
require __DIR__ . '/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$uid = isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : 0;

if ($uid > 0) {
  try {
    // If user is in an active match, delete it (and moves)
    $st = $pdo->prepare('SELECT id FROM matches WHERE status="active" AND (white_id=? OR black_id=?) LIMIT 1');
    $st->execute([$uid,$uid]);
    if ($m = $st->fetch(PDO::FETCH_ASSOC)) {
      $mid = (int)$m['id'];
      $pdo->beginTransaction();
      $pdo->prepare('DELETE FROM moves WHERE match_id=?')->execute([$mid]);
      $pdo->prepare('DELETE FROM matches WHERE id=?')->execute([$mid]);
      $pdo->commit();
    }
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); }
}

// clear session
unset($_SESSION['play_intent'], $_SESSION['uid']);
$_SESSION = [];
if (ini_get('session.use_cookies')) {
  $p = session_get_cookie_params();
  setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

// ABSOLUTE redirect to your app root login page
header('Location: /ultimate_chess/login.html', true, 302);
exit;
