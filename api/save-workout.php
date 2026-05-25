<?php
require_once '../config/config.php';
header('Content-Type: application/json');
if(!isLoggedIn()) die(json_encode(['error'=>'Auth']));

$data = json_decode(file_get_contents('php://input'), true);
$hora = date('H:i:s');

// Registrar entrenamiento con hora exacta (para el coach)
$stmt = $pdo->prepare("INSERT INTO workout_logs (user_id, fecha, hora_inicio, hora_fin, duracion_min, tipo_rutina, ejercicios_completados, hidratacion_ml) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->execute([$_SESSION['user_id'], date('Y-m-d'), $hora, $hora, $data['duracion'], $data['tipo'], $data['completados'], $data['agua']]);

echo json_encode(['ok'=>true]);
?>