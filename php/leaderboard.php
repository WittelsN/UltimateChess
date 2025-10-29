<?php
// File: php/leaderboard.php
require __DIR__ . '/config.php';
header('Content-Type: application/json');

try {
  // Join users and player_stats, order by elo descending
  $sql = '
    SELECT 
      u.username,
      COALESCE(ps.elo, 1200)   AS elo,
      COALESCE(ps.wins, 0)     AS wins,
      COALESCE(ps.losses, 0)   AS losses,
      (COALESCE(ps.wins, 0) + COALESCE(ps.losses, 0)) AS matches
    FROM users u
    LEFT JOIN player_stats ps ON ps.user_id = u.id
    ORDER BY elo DESC, u.username ASC
  ';
  
  $st = $pdo->query($sql);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

  echo json_encode(['success' => true, 'players' => $rows]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
