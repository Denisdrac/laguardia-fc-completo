<?php
header('Content-Type: application/json');
require_once '../config/config.php';

if (!isLoggedIn() || !hasRole(['super_admin', 'club_admin'])) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$exerciseId = $data['exercise_id'] ?? null;
$videoUrl = $data['video_url'] ?? null;

if (!$exerciseId || !$videoUrl) {
    echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE exercises SET videoUrl = ? WHERE id = ?");
    $stmt->execute([$videoUrl, $exerciseId]);
    
    // Limpiar caché del video
    if (function_exists('apcu_delete')) {
        $videoId = getYouTubeVideoId($videoUrl);
        if ($videoId) {
            apcu_delete('video_' . $videoId);
        }
    }
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>