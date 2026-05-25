<?php
require_once '../config/config.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$pdo = getDBConnection();

try {
    $stmt = $pdo->prepare("
        INSERT INTO cognitive_exams (player_id, coach_id, tipo, puntaje_total, tiempo_reaccion_ms, precision_porcentaje, detalles)
        SELECT id, ?, ?, ?, ?, ?, ?
        FROM players WHERE user_id = ?
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        $data['tipo'],
        $data['puntaje'],
        $data['tiempo_reaccion'] ?? 0,
        $data['precision'] ?? 0,
        json_encode($data),
        $_SESSION['user_id']
    ]);
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>