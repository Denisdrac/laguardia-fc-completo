<?php
/**
 * Configuración de YouTube Data API
 */

// Tu API Key de YouTube
define('YOUTUBE_API_KEY', 'AIzaSyCZ4DjUfKEY4tlR2pUHBC0eccNhbnOjz88'); // ← PEGA TU API KEY AQUÍ

// Configuración
define('YOUTUBE_MAX_RESULTS', 5); // Cuántos videos mostrar por búsqueda
define('YOUTUBE_CACHE_TIME', 86400); // Caché de 24 horas (en segundos)

// Función para buscar videos
function searchYouTubeVideos($query) {
    $apiKey = YOUTUBE_API_KEY;
    $maxResults = YOUTUBE_MAX_RESULTS;
    
    // URL de la API
    $url = "https://www.googleapis.com/youtube/v3/search?" . http_build_query([
        'part' => 'snippet',
        'maxResults' => $maxResults,
        'q' => $query,
        'type' => 'video',
        'videoEmbeddable' => 'true',
        'key' => $apiKey
    ]);
    
    // Hacer la petición
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 200) {
        return json_decode($response, true);
    }
    
    return false;
}

// Función para obtener ID de video de URL
function getYouTubeVideoId($url) {
    preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $url, $matches);
    return $matches[1] ?? null;
}

// Función para verificar si un video existe
function checkYouTubeVideoExists($videoId) {
    $apiKey = YOUTUBE_API_KEY;
    $url = "https://www.googleapis.com/youtube/v3/videos?" . http_build_query([
        'part' => 'snippet',
        'id' => $videoId,
        'key' => $apiKey
    ]);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    $data = json_decode($response, true);
    return isset($data['items']) && count($data['items']) > 0;
}
?>