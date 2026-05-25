<?php
require_once '../config/config.php';
header('Content-Type: application/json');
if(!isLoggedIn()) die(json_encode(['error'=>'Auth']));

$data = json_decode(file_get_contents('php://input'), true);
$stmt = $pdo->prepare("INSERT INTO body_metrics (user_id, fecha, peso_kg, brazo_cm, pecho_cm, pierna_cm) VALUES (?, ?, ?, ?, ?, ?)");
$stmt->execute([$_SESSION['user_id'], $data['fecha'], $data['peso'], $data['brazo'], $data['pecho'], $data['pierna']]);
echo json_encode(['ok'=>true]);
?>