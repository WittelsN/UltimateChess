<?php
// Railway-ready DB + sessions. Env-only, no hardcoded secrets.

// 1) Read env and fail fast if missing
$DB_HOST = getenv('MYSQLHOST');
$DB_PORT = getenv('MYSQLPORT');
$DB_NAME = getenv('MYSQLDATABASE');
$DB_USER = getenv('MYSQLUSER');
$DB_PASS = getenv('MYSQLPASSWORD');

if (!$DB_HOST || !$DB_PORT || !$DB_NAME || !$DB_USER || $DB_PASS === false) {
  http_response_code(500);
  header('Content-Type: application/json');
  echo json_encode(['success'=>false,'message'=>'Database env not set']);
  exit;
}

// 2) Connect PDO
$dsn = "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};charset=utf8mb4";
$options = [
  PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
  $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
} catch (Throwable $e) {
  http_response_code(500);
  header('Content-Type: application/json');
  echo json_encode(['success'=>false,'message'=>'Database connection failed']);
  exit;
}

// 3) Sessions behind Railway proxy
session_name('uc_session');
$isHttps = (
  (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
  (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
);

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  session_start();
}

date_default_timezone_set('UTC');

// 4) Helper for JSON/redirect responses
function respond($ok, $msg, $redirectOk, $redirectErr) {
  $isJson = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
  if ($isJson) {
    header('Content-Type: application/json');
    echo json_encode(['success'=>$ok,'message'=>$msg]);
    exit;
  }
  $dest = $ok ? $redirectOk : ($redirectErr . rawurlencode($msg));
  header('Location: ' . $dest);
  exit;
}
