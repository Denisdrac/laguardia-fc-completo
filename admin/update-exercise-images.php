<?php
require_once '../config/config.php';
$pdo = getDBConnection();

// Mapeo de ejercicios a videos de YouTube
$youtube_videos = [
    'squat' => 'SW_DkZNKhZU',
    'deadlift' => 'op9juGp4khA',
    'bench press' => 'rT7DfMPZABc',
    'clean' => 'sdDveUfM_6k',
    'snatch' => 'dH_3lSpqOz4',
    'press' => 'qEwHVEmmcK4',
    'row' => 'KaFO_cDcp1Y',
    'lunge' => '2rsfuh_ec0s',
    'curl' => 'kwSbzMwkyOw',
    'swing' => 'uFnGHEYrVpA',
];

$exercises = $pdo->query("SELECT id, nombre as name FROM ejercicios")->fetchAll();

foreach ($exercises as $ex) {
    $video_id = '';
    $name_lower = strtolower($ex['name']);
    
    foreach ($youtube_videos as $keyword => $vid) {
        if (strpos($name_lower, $keyword) !== false) {
            $video_id = $vid;
            break;
        }
    }
    
    if ($video_id) {
        $stmt = $pdo->prepare("UPDATE ejercicios SET video_url = ? WHERE id = ?");
        $stmt->execute(["https://www.youtube.com/embed/$video_id", $ex['id']]);
    }
}

echo "✅ Imágenes actualizadas con videos de YouTube";
?>