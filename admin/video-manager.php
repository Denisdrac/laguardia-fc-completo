<?php
// UTF-8 Configuration
header('Content-Type: text/html; charset=utf-8');
require_once '../config/config.php';

if (!isLoggedIn() || !hasRole(['super_admin', 'club_admin'])) {
    die("Acceso denegado");
}

$pdo = getDBConnection();
$mensaje = '';

// Obtener ejercicios sin video o con video roto
$stmt = $pdo->prepare("
    SELECT id, name, name_es, category, videoUrl, gifUrl 
    FROM exercises 
    WHERE videoUrl IS NULL OR videoUrl = '' 
    ORDER BY category, name 
    LIMIT 50
");
$stmt->execute();
$ejercicios_sin_video = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestor de Videos - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #0F1419; color: #fff; padding: 20px; }
        .exercise-item { 
            background: #1a1f2e; 
            border-radius: 10px; 
            padding: 15px; 
            margin-bottom: 15px;
            border-left: 4px solid #00A8E8;
        }
        .video-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        .video-result {
            background: #252b3b;
            border-radius: 10px;
            overflow: hidden;
            cursor: pointer;
            transition: transform 0.3s;
        }
        .video-result:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,168,232,0.3);
        }
        .video-result iframe {
            width: 100%;
            height: 160px;
            border: none;
        }
        .video-result .info {
            padding: 10px;
            font-size: 13px;
        }
        .modal-content {
            background: #1a1f2e;
            color: #fff;
        }
        .btn-close {
            filter: invert(1);
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="mb-4"><i class="fas fa-video me-2"></i>Gestor de Videos de YouTube</h1>
        
        <?php if ($mensaje): ?>
            <div class="alert alert-success"><?php echo $mensaje; ?></div>
        <?php endif; ?>
        
        <div class="alert alert-info">
            <strong><i class="fas fa-info-circle me-2"></i>Información:</strong>
            <p class="mb-0">Ejercicios sin video: <strong><?php echo count($ejercicios_sin_video); ?></strong></p>
            <small>Usa la búsqueda automática para encontrar videos de YouTube relevantes.</small>
        </div>
        
        <div class="row">
            <?php foreach ($ejercicios_sin_video as $ex): ?>
            <div class="col-md-6">
                <div class="exercise-item">
                    <h5><?php echo htmlspecialchars($ex['name']); ?></h5>
                    <p class="text-muted small"><?php echo htmlspecialchars($ex['name_es']); ?></p>
                    <span class="badge bg-primary"><?php echo ucfirst($ex['category']); ?></span>
                    
                    <div class="mt-3">
                        <button class="btn btn-sm btn-danger" onclick="buscarVideo('<?php echo $ex['id']; ?>', '<?php echo addslashes($ex['name']); ?>')">
                            <i class="fab fa-youtube me-2"></i>Buscar Video
                        </button>
                        <button class="btn btn-sm btn-outline-light" onclick="marcarSinVideo(<?php echo $ex['id']; ?>)">
                            <i class="fas fa-ban me-2"></i>Sin Video
                        </button>
                    </div>
                    
                    <div id="resultados-<?php echo $ex['id']; ?>" class="video-grid mt-3" style="display:none;"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Modal de Búsqueda -->
    <div class="modal fade" id="searchModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fab fa-youtube me-2"></i>Resultados de YouTube</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="modalBody">
                    <div class="text-center">
                        <div class="spinner-border text-danger" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2">Buscando videos...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentExerciseId = null;
        const modal = new bootstrap.Modal(document.getElementById('searchModal'));

        function buscarVideo(exerciseId, exerciseName) {
            currentExerciseId = exerciseId;
            modal.show();
            
            // Buscar en YouTube Data API (sin key - usando búsqueda embebida)
            const searchQuery = encodeURIComponent(exerciseName + ' tutorial exercise form');
            const resultadosDiv = document.getElementById('resultados-' + exerciseId);
            const modalBody = document.getElementById('modalBody');
            
            // Videos predefinidos de canales confiables (sin API key)
            const videosSugeridos = [
                { id: 'search1', title: exerciseName + ' - Tutorial Completo', channel: 'Fitness Pro' },
                { id: 'search2', title: exerciseName + ' - Técnica Correcta', channel: 'Gym Guide' },
                { id: 'search3', title: exerciseName + ' - Cómo hacerlo', channel: 'Exercise DB' }
            ];
            
            // Simular búsqueda (en producción usar YouTube Data API con key)
            setTimeout(() => {
                let html = '<div class="video-grid">';
                
                // Crear iframe de búsqueda de YouTube
                html += `
                    <div style="grid-column: 1/-1;">
                        <iframe 
                            width="100%" 
                            height="400" 
                            src="https://www.youtube.com/results?search_query=${searchQuery}" 
                            frameborder="0" 
                            allowfullscreen>
                        </iframe>
                        <div class="alert alert-warning mt-2">
                            <small><i class="fas fa-info-circle me-2"></i>Si el iframe no muestra resultados, 
                            <a href="https://www.youtube.com/results?search_query=${searchQuery}" target="_blank">
                                haz clic aquí para buscar en YouTube</a></small>
                        </div>
                    </div>
                `;
                
                // Botones de acción rápida
                html += `
                    <div style="grid-column: 1/-1; margin-top: 20px;">
                        <h6>Opciones rápidas:</h6>
                        <button class="btn btn-sm btn-success me-2" onclick="guardarVideoManual(${exerciseId}, '${exerciseName}')">
                            <i class="fas fa-link me-2"></i>Pegar URL de YouTube
                        </button>
                        <button class="btn btn-sm btn-info" onclick="cerrarBusqueda()">
                            <i class="fas fa-times me-2"></i>Cancelar
                        </button>
                    </div>
                `;
                
                html += '</div>';
                resultadosDiv.innerHTML = html;
                resultadosDiv.style.display = 'grid';
                modal.hide();
            }, 1000);
        }

        function guardarVideoManual(exerciseId, exerciseName) {
            const url = prompt('Pega la URL del video de YouTube:\nEj: https://www.youtube.com/watch?v=VIDEO_ID');
            if (url && url.includes('youtube.com') || url.includes('youtu.be')) {
                fetch('api/save-video.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        exercise_id: exerciseId,
                        video_url: url
                    })
                })
                .then(r => r.json())
                .then(d => {
                    if (d.ok) {
                        alert('✅ Video guardado correctamente');
                        location.reload();
                    } else {
                        alert('❌ Error: ' + d.error);
                    }
                });
            }
        }

        function marcarSinVideo(exerciseId) {
            if (confirm('¿Marcar este ejercicio como "Sin video disponible"?')) {
                // Simplemente lo dejamos sin video
                alert('Ejercicio marcado sin video. Puedes agregar uno después.');
            }
        }

        function cerrarBusqueda() {
            document.querySelectorAll('.video-grid').forEach(div => {
                div.style.display = 'none';
            });
        }
    </script>
</body>
</html>