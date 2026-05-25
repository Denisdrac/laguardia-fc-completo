<?php
header('Content-Type: application/json');
require_once '../config/config.php';
require_once '../config/youtube_config.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$query = $data['query'] ?? '';

if (empty($query)) {
    echo json_encode(['success' => false, 'error' => 'Query vacía']);
    exit;
}

// Buscar en YouTube
$results = searchYouTubeVideos($query);

if ($results) {
    echo json_encode([
        'success' => true,
        'items' => $results['items'] ?? []
    ]);
} else {
    echo json_encode([
        'success' => false,
        'error' => 'Error en la API de YouTube'
    ]);
}
?>