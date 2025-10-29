<?php
require __DIR__.'/config.php';
header('Content-Type: application/json');

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$name = trim($in['name'] ?? '');
$email = trim($in['email'] ?? '');
$message = trim($in['message'] ?? '');

if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($message) < 5) {
  echo json_encode(['success'=>false,'message'=>'Please fill in all fields correctly.']); exit;
}

try {
  $st = $pdo->prepare('CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
  $st->execute();

  $insert = $pdo->prepare('INSERT INTO contact_messages (name,email,message) VALUES (?,?,?)');
  $insert->execute([$name,$email,$message]);

  echo json_encode(['success'=>true,'message'=>'Message sent successfully!']);
} catch (Throwable $e) {
  echo json_encode(['success'=>false,'message'=>'Server error. Try again later.']);
}
