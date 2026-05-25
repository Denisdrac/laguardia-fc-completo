<?php
header('Content-Type: application/json');
require_once '../config/config.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$day = $data['day'] ?? null;
$player_id = $data['player_id'] ?? null;

if (!$day || !$player_id) {
    echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
    exit;
}

try {
    // Verificar si ya está completado
    $stmt = $pdo->prepare("SELECT id FROM workout_logs WHERE player_id = ? AND day_number = ?");
    $stmt->execute([$player_id, $day]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        echo json_encode(['success' => false, 'error' => 'Ya completado']);
        exit;
    }
    
    // Insertar registro
    $stmt = $pdo->prepare("
        INSERT INTO workout_logs (player_id, day_number, completed, completed_at) 
        VALUES (?, ?, 1, NOW())
    ");
    $stmt->execute([$player_id, $day]);
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>