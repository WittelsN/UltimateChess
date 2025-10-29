<?php
// Database connection
$DB_HOST = 'ballast.proxy.rlwy.net';
$DB_PORT = '42736';
$DB_NAME = 'railway';
$DB_USER = 'root';
$DB_PASS = 'BMWFgtcHQnBuEIdHEzaHdoaSQcNIzmEN';

$dsn = "mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4";
$options = [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES => false,
];

try {
  $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
} catch (Throwable $e) {
  http_response_code(500);
  header('Content-Type: application/json');
  echo json_encode(['success'=>false,'message'=>'Database connection failed']);
  exit;
}

session_name('uc_session');
if (session_status() !== PHP_SESSION_ACTIVE) {
  session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',       // must be root so all /ultimate_chess pages share it
    'domain' => '',      // leave blank for localhost
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax'
  ]);
  session_start();
}
date_default_timezone_set('UTC');


// --- FIX ENDS HERE ---

date_default_timezone_set('UTC');

// Helper function for redirects and JSON
function respond($ok, $msg, $redirectOk, $redirectErr) {
  $isJson = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
  if ($isJson) {
    header('Content-Type: application/json');
    echo json_encode(['success'=>$ok,'message'=>$msg]);
    exit;
  } else {
    $dest = $ok ? $redirectOk : $redirectErr . rawurlencode($msg);
    header('Location: ' . $dest);
    exit;
  }
}
