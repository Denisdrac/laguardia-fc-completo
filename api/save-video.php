<?php
header('Content-Type: application/json');
require_once '../config/config.php';

if (!isLoggedIn()) {
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$exerciseId = $data['exercise_id'] ?? null;
$videoUrl = $data['video_url'] ?? null;

if (!$exerciseId || !$videoUrl) {
    echo json_encode(['error' => 'Datos incompletos']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE exercises SET videoUrl = ? WHERE id = ?");
    $stmt->execute([$videoUrl, $exerciseId]);
    echo json_encode(['ok' => true]);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>