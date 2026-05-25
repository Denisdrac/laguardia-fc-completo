<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

$admin_name = $_SESSION['user_name'] ?? 'Administrador';
require_once '../../config/config.php';

$success_msg = '';
$error_msg = '';

// ==========================================
// 🔹 PROCESAMIENTO DE IA (SUBIDA DE IMAGEN)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        $pdo = getDBConnection();
        
        if ($_POST['action'] === 'scan_image') {
            // Configuración de Google Vision API
            define('GOOGLE_API_KEY', 'TU_API_KEY_AQUI'); // ← CAMBIA ESTO
            
            if (!isset($_FILES['calendar_image']) || $_FILES['calendar_image']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Por favor selecciona una imagen válida");
            }
            
            $image_content = file_get_contents($_FILES['calendar_image']['tmp_name']);
            $base64_image = base64_encode($image_content);
            
            // Llamada a API de Google Vision
            $url = 'https://vision.googleapis.com/v1/images:annotate?key=' . GOOGLE_API_KEY;
            $payload = json_encode([
                'requests' => [[
                    'image' => ['content' => $base64_image],
                    'features' => [['type' => 'TEXT_DETECTION', 'maxResults' => 100]]
                ]]
            ]);
            
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            
            $response = curl_exec($ch);
            $result = json_decode($response, true);
            curl_close($ch);
                        if (isset($result['responses'][0]['textAnnotations'])) {
                $full_text = $result['responses'][0]['textAnnotations'][0]['description'];
                $detected_matches = parse_calendar_text($full_text);
                
                if (!empty($detected_matches)) {
                    $_SESSION['detected_matches'] = $detected_matches;
                    $success_msg = "✅ IA detectó " . count($detected_matches) . " partidos. Revisa y confirma abajo.";
                } else {
                    $error_msg = "No se pudieron detectar partidos en la imagen. Intenta con otra foto.";
                }
            } else {
                $error_msg = "Error al procesar la imagen. Verifica tu API Key.";
            }
        }
        
        // Guardar partidos detectados
        elseif ($_POST['action'] === 'save_detected_matches') {
            $matches = json_decode($_POST['matches_json'], true);
            $torneo_id = $_POST['torneo_id'] ?? null;
            $categoria = $_POST['categoria'] ?? null;
            
            $guardados = 0;
            foreach ($matches as $match) {
                if (!isset($match['seleccionado']) || $match['seleccionado'] !== 'on') continue;
                
                // Parsear fecha
                $fecha = DateTime::createFromFormat('d/m/Y', $match['fecha']);
                if (!$fecha) continue;
                
                $stmt = $pdo->prepare("
                    INSERT INTO partidos (
                        torneo_id, categoria, equipo_local, equipo_visitante,
                        fecha_partido, hora_partido, estado, created_by
                    ) VALUES (?, ?, 'La Guardia FC', ?, ?, ?, 'programado', ?)
                ");
                
                $stmt->execute([
                    $torneo_id,
                    $categoria,
                    $match['visitante'],
                    $fecha->format('Y-m-d'),
                    $match['hora'],
                    $_SESSION['user_id']
                ]);
                
                $guardados++;
            }
            
            unset($_SESSION['detected_matches']);
            $success_msg = "✅ $guardados partidos guardados exitosamente.";        }
        
        // Crear partido manual
        elseif ($_POST['action'] === 'create_manual_match') {
            $equipo_local = $_POST['equipo_local'];
            $equipo_visitante = $_POST['equipo_visitante'];
            $fecha = $_POST['fecha'];
            $hora = $_POST['hora'];
            $cancha = $_POST['cancha'] ?? '';
            $torneo_id = $_POST['torneo_id'] ?? null;
            $categoria = $_POST['categoria'] ?? '';
            
            $stmt = $pdo->prepare("
                INSERT INTO partidos (
                    torneo_id, categoria, equipo_local, equipo_visitante,
                    fecha_partido, hora_partido, cancha, estado, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'programado', ?)
            ");
            
            $stmt->execute([
                $torneo_id, $categoria, $equipo_local, $equipo_visitante,
                $fecha, $hora, $cancha, $_SESSION['user_id']
            ]);
            
            $success_msg = "✅ Partido creado exitosamente.";
        }
        
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

// Función para parsear texto de calendario
function parse_calendar_text($text) {
    $matches = [];
    $lines = explode("\n", $text);
    
    // Patrones comunes en calendarios
    foreach ($lines as $line) {
        // Buscar patrones de fecha y hora
        if (preg_match('/(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})\s+(\d{1,2}:\d{2})\s+(.+)/i', $line, $m)) {
            $matches[] = [
                'fecha' => $m[1] . '/' . $m[2] . '/' . $m[3],
                'hora' => $m[4],
                'visitante' => trim($m[5]),
                'seleccionado' => 'on'
            ];
        }
    }
        return array_unique($matches, SORT_REGULAR);
}

// Obtener datos para formularios
try {
    $pdo = getDBConnection();
    $stmt = $pdo->query("SELECT * FROM temporadas WHERE activa = 1");
    $temporadas = $stmt->fetchAll();
    
    $stmt = $pdo->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY nombre");
    $categorias = $stmt->fetchAll();
    
    $stmt = $pdo->query("SELECT * FROM torneos ORDER BY fecha_creacion DESC");
    $torneos = $stmt->fetchAll();
    
    $stmt = $pdo->query("SELECT nombre FROM equipos WHERE estado = 'activo' ORDER BY nombre");
    $equipos = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
} catch (Exception $e) {
    $temporadas = []; $categorias = []; $torneos = []; $equipos = [];
}

$detected_matches = $_SESSION['detected_matches'] ?? [];
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear Partido - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #f0f4f8 0%, #d9e2ec 100%); min-height: 100vh; padding: 20px; }
        .container { max-width: 1000px; margin: 0 auto; }
        .header { text-align: center; margin-bottom: 30px; }
        .header h1 { color: #1e3c72; font-size: 32px; margin-bottom: 10px; }
        .header p { color: #64748b; }
        .btn-back { display: inline-flex; align-items: center; gap: 8px; color: #64748b; text-decoration: none; margin-bottom: 20px; font-weight: 600; }
        .btn-back:hover { color: #1e3c72; }
        
        .alert { padding: 15px; border-radius: 12px; margin-bottom: 20px; font-weight: 600; }
        .alert-success { background: #d1fae5; color: #065f46; border: 2px solid #6ee7b7; }
        .alert-danger { background: #fee2e2; color: #991b1b; border: 2px solid #fca5a5; }
        
        .section { background: white; border-radius: 20px; padding: 30px; margin-bottom: 25px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        .section-title { font-size: 22px; font-weight: 700; color: #1e3c72; margin-bottom: 20px; display: flex; align-items: center; gap: 12px; }
        
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px; }        .form-group { display: flex; flex-direction: column; gap: 8px; }
        .form-label { font-size: 13px; font-weight: 600; color: #475569; text-transform: uppercase; }
        .form-control, .form-select { padding: 12px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 14px; font-family: inherit; }
        .form-control:focus, .form-select:focus { border-color: #1e3c72; outline: none; }
        
        .ia-upload { border: 3px dashed #10b981; border-radius: 16px; padding: 40px; text-align: center; cursor: pointer; transition: all 0.3s; background: #f0fdf4; }
        .ia-upload:hover { background: #dcfce7; border-color: #059669; transform: translateY(-2px); }
        .ia-upload i { font-size: 48px; color: #10b981; margin-bottom: 15px; }
        .ia-upload h3 { color: #065f46; margin-bottom: 8px; }
        .ia-upload p { color: #047857; font-size: 14px; }
        #fileInput { display: none; }
        
        .match-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .match-table th { background: #1e3c72; color: white; padding: 12px; text-align: left; font-size: 12px; text-transform: uppercase; }
        .match-table td { padding: 12px; border-bottom: 1px solid #e2e8f0; }
        .match-table tr:hover { background: #f8fafc; }
        .match-table input[type="text"] { width: 100%; padding: 8px; border: 1px solid #e2e8f0; border-radius: 6px; }
        
        .btn { padding: 12px 24px; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; }
        .btn-primary { background: #1e3c72; color: white; }
        .btn-primary:hover { background: #162e5a; transform: translateY(-2px); }
        .btn-success { background: #10b981; color: white; }
        .btn-success:hover { background: #059669; }
        .btn-secondary { background: #e2e8f0; color: #475569; }
        
        @media(max-width: 768px) { .form-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="container">
        <a href="crear.php" class="btn-back"><i class="fas fa-arrow-left"></i> Volver al Centro de Control</a>
        
        <div class="header">
            <h1><i class="fas fa-plus-circle"></i> Crear Partido</h1>
            <p>Añade partidos manualmente o importa desde una imagen</p>
        </div>

        <?php if ($success_msg): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_msg); ?></div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_msg); ?></div>
        <?php endif; ?>

        <!-- SECCIÓN 1: IMPORTAR CON IA -->
        <div class="section">
            <h2 class="section-title"><i class="fas fa-camera" style="color: #10b981;"></i> Importar Calendario con IA</h2>
            <p style="color: #64748b; margin-bottom: 20px;">Sube una foto del calendario y la IA detectará automáticamente los partidos</p>
            
            <form method="POST" enctype="multipart/form-data">                <input type="hidden" name="action" value="scan_image">
                <div class="ia-upload" onclick="document.getElementById('fileInput').click()">
                    <input type="file" id="fileInput" name="calendar_image" accept="image/*" onchange="this.form.submit()" style="display: none;">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <h3>Arrastra una imagen o haz click para seleccionar</h3>
                    <p>Formatos: JPG, PNG, PDF (Máx. 10MB)</p>
                </div>
            </form>
            
            <?php if (!empty($detected_matches)): ?>
            <form method="POST" style="margin-top: 25px;">
                <input type="hidden" name="action" value="save_detected_matches">
                <input type="hidden" name="matches_json" id="matchesJson">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Torneo (Opcional)</label>
                        <select name="torneo_id" class="form-select">
                            <option value="">Sin torneo</option>
                            <?php foreach ($torneos as $t): ?>
                            <option value="<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Categoría</label>
                        <select name="categoria" class="form-select">
                            <option value="ACF - Primera B">ACF - Primera B</option>
                            <?php foreach ($categorias as $c): ?>
                            <option value="<?php echo htmlspecialchars($c['nombre']); ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <table class="match-table">
                    <thead>
                        <tr>
                            <th style="width: 40px;"><input type="checkbox" id="selectAll" checked></th>
                            <th>Fecha</th>
                            <th>Hora</th>
                            <th>Rival (Visitante)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($detected_matches as $index => $match): ?>
                        <tr>
                            <td><input type="checkbox" name="matches[<?php echo $index; ?>][seleccionado]" checked></td>
                            <td><input type="text" name="matches[<?php echo $index; ?>][fecha]" value="<?php echo htmlspecialchars($match['fecha']); ?>"></td>
                            <td><input type="text" name="matches[<?php echo $index; ?>][hora]" value="<?php echo htmlspecialchars($match['hora']); ?>"></td>                            <td><input type="text" name="matches[<?php echo $index; ?>][visitante]" value="<?php echo htmlspecialchars($match['visitante']); ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <button type="button" class="btn btn-success" onclick="saveDetectedMatches()" style="margin-top: 20px;">
                    <i class="fas fa-save"></i> Guardar Partidos Seleccionados
                </button>
            </form>
            <?php endif; ?>
        </div>

        <!-- SECCIÓN 2: CREAR MANUALMENTE -->
        <div class="section">
            <h2 class="section-title"><i class="fas fa-edit" style="color: #f59e0b;"></i> Crear Partido Manualmente</h2>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="create_manual_match">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Equipo Local</label>
                        <select name="equipo_local" class="form-select" required>
                            <option value="La Guardia FC" selected>La Guardia FC</option>
                            <?php foreach ($equipos as $eq): ?>
                            <option value="<?php echo htmlspecialchars($eq); ?>"><?php echo htmlspecialchars($eq); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Equipo Visitante</label>
                        <input type="text" name="equipo_visitante" class="form-control" placeholder="Nombre del rival" required list="equiposList">
                        <datalist id="equiposList">
                            <?php foreach ($equipos as $eq): ?>
                            <option value="<?php echo htmlspecialchars($eq); ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Fecha del Partido</label>
                        <input type="date" name="fecha" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Hora</label>                        <input type="time" name="hora" class="form-control" required>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Cancha/Estadio</label>
                        <input type="text" name="cancha" class="form-control" placeholder="Ej: Estadio Municipal">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Torneo (Opcional)</label>
                        <select name="torneo_id" class="form-select">
                            <option value="">Sin torneo</option>
                            <?php foreach ($torneos as $t): ?>
                            <option value="<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label">Categoría</label>
                    <select name="categoria" class="form-select">
                        <option value="ACF - Primera B">ACF - Primera B</option>
                        <?php foreach ($categorias as $c): ?>
                        <option value="<?php echo htmlspecialchars($c['nombre']); ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-plus-circle"></i> Crear Partido
                </button>
            </form>
        </div>
    </div>

    <script>
        function saveDetectedMatches() {
            const matches = [];
            const rows = document.querySelectorAll('.match-table tbody tr');
            
            rows.forEach((row, index) => {
                const checkbox = row.querySelector('input[type="checkbox"]');
                if (checkbox.checked) {
                    const inputs = row.querySelectorAll('input[type="text"]');
                    matches.push({
                        seleccionado: 'on',
                        fecha: inputs[0].value,                        hora: inputs[1].value,
                        visitante: inputs[2].value
                    });
                }
            });
            
            if (matches.length === 0) {
                alert('Selecciona al menos un partido');
                return;
            }
            
            document.getElementById('matchesJson').value = JSON.stringify(matches);
            document.querySelector('button[onclick="saveDetectedMatches()"]').closest('form').submit();
        }
        
        document.getElementById('selectAll').addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.match-table tbody input[type="checkbox"]');
            checkboxes.forEach(cb => cb.checked = this.checked);
        });
    </script>
</body>
</html>