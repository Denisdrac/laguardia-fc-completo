<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

$admin_name = $_SESSION['user_name'] ?? 'Administrador';
require_once '../../config/config.php';

// ==========================================
// 🔹 CONFIGURACIÓN DE API (Elige una)
// ==========================================
// OPCIÓN 1: Google Cloud Vision (Recomendada - Más barata)
define('GOOGLE_API_KEY', 'TU_API_KEY_AQUI'); // Obtener en https://console.cloud.google.com/

// OPCIÓN 2: OpenAI GPT-4o Vision (Más inteligente)
define('OPENAI_API_KEY', 'TU_API_KEY_AQUI'); // Obtener en https://platform.openai.com/

// ==========================================
// 🔹 PROCESAMIENTO AJAX
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    try {
        if ($_POST['action'] === 'extract_from_image') {
            if (!isset($_FILES['calendar_image'])) {
                throw new Exception("No se ha subido ninguna imagen");
            }
            
            $file = $_FILES['calendar_image'];
            $image_data = file_get_contents($file['tmp_name']);
            $base64_image = base64_encode($image_data);
            
            // Usar Google Vision API (más económico)
            $extracted_data = extractWithGoogleVision($base64_image);
            
            echo json_encode([
                'success' => true, 
                'partidos' => $extracted_data,
                'message' => 'Se detectaron ' . count($extracted_data) . ' partidos'
            ]);
            exit;
            
        } elseif ($_POST['action'] === 'save_partidos') {
            $pdo = getDBConnection();
            $partidos = json_decode($_POST['partidos_json'], true);
            $categoria_id = (int)$_POST['categoria_id'];
            $temporada_id = (int)$_POST['temporada_id'];
            
            if (empty($partidos)) {
                throw new Exception("No hay partidos para guardar");
            }
            
            $pdo->beginTransaction();
            $guardados = 0;
            
            foreach ($partidos as $p) {
                if (!isset($p['seleccionado']) || $p['seleccionado'] !== 'on') {
                    continue;
                }
                
                // Parsear fecha
                $fecha = DateTime::createFromFormat('d/m/Y', $p['fecha']);
                if (!$fecha) continue;
                
                // Buscar o crear equipo visitante
                $stmt = $pdo->prepare("SELECT id FROM equipos WHERE nombre = ?");
                $stmt->execute([$p['rival']]);
                $equipo_visitante_id = $stmt->fetchColumn();
                
                if (!$equipo_visitante_id) {
                    $stmt = $pdo->prepare("INSERT INTO equipos (nombre, estado) VALUES (?, 'activo')");
                    $stmt->execute([$p['rival']]);
                    $equipo_visitante_id = $pdo->lastInsertId();
                }
                
                // Insertar partido
                $stmt = $pdo->prepare("
                    INSERT INTO partidos (
                        temporada_id, categoria_id, equipo_local_id, equipo_visitante_id,
                        fecha_partido, hora_partido, jornada, estado
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'programado')
                ");
                
                // Asumimos que La Guardia FC es el equipo local (ID 1 o configurable)
                $equipo_local_id = 1; // CAMBIAR POR EL ID CORRECTO
                
                $stmt->execute([
                    $temporada_id,
                    $categoria_id,
                    $equipo_local_id,
                    $equipo_visitante_id,
                    $fecha->format('Y-m-d'),
                    $p['hora'],
                    $p['jornada'] ?? null
                ]);
                
                $guardados++;
            }
            
            $pdo->commit();
            
            echo json_encode([
                'success' => true,
                'message' => "$guardados partidos guardados exitosamente"
            ]);
            exit;
        }
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// ==========================================
// 🔹 FUNCIONES DE IA
// ==========================================
function extractWithGoogleVision($base64_image) {
    $url = 'https://vision.googleapis.com/v1/images:annotate?key=' . GOOGLE_API_KEY;
    
    $payload = json_encode([
        'requests' => [[
            'image' => ['content' => $base64_image],
            'features' => [
                ['type' => 'TEXT_DETECTION', 'maxResults' => 100],
                ['type' => 'DOCUMENT_TEXT_DETECTION', 'maxResults' => 100]
            ]
        ]]
    ]);
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    $result = json_decode($response, true);
    
    if (!isset($result['responses'][0]['textAnnotations'])) {
        return [];
    }
    
    $text = $result['responses'][0]['textAnnotations'][0]['description'] ?? '';
    
    // Parsear texto extraído para encontrar partidos
    return parseCalendarText($text);
}

function parseCalendarText($text) {
    $partidos = [];
    $lines = explode("\n", $text);
    
    // Patrones comunes en calendarios de fútbol
    $patterns = [
        '/(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})\s+(\d{1,2}:\d{2})\s+(.+?)(?:\s+vs|\s+-|\s+contra|\s+VS)/i',
        '/(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})\s+(.+?)\s+(\d{1,2}:\d{2})/i',
        '/(\d{1,2}:\d{2})\s+(.+?)\s+(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})/i'
    ];
    
    foreach ($lines as $line) {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $line, $matches)) {
                $partido = [
                    'fecha' => '',
                    'hora' => '',
                    'rival' => '',
                    'jornada' => '',
                    'seleccionado' => 'on'
                ];
                
                // Determinar formato de fecha
                if (preg_match('/\d{1,2}:\d{2}/', $matches[0], $time_match)) {
                    $partido['hora'] = $time_match[0];
                }
                
                if (preg_match('/\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}/', $matches[0], $date_match)) {
                    $partido['fecha'] = $date_match[0];
                }
                
                // Extraer nombre del rival (limpiar texto)
                $rival = trim(preg_replace('/\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|\d{1,2}:\d{2}|vs|VS|-/i', '', $line));
                $rival = preg_replace('/\s+/', ' ', $rival);
                $partido['rival'] = trim($rival);
                
                // Extraer jornada si existe
                if (preg_match('/(fecha|jornada|jda|j)\s*#?\s*(\d+)/i', $line, $jornada_match)) {
                    $partido['jornada'] = 'Fecha ' . $jornada_match[2];
                }
                
                if (!empty($partido['rival']) && strlen($partido['rival']) > 3) {
                    $partidos[] = $partido;
                }
                
                break;
            }
        }
    }
    
    return array_unique($partidos, SORT_REGULAR);
}

// ==========================================
// 🔹 CARGA DE DATOS
// ==========================================
try {
    $pdo = getDBConnection();
    
    $stmt = $pdo->query("SELECT * FROM temporadas ORDER BY anio_inicio DESC");
    $temporadas = $stmt->fetchAll();
    
    $stmt = $pdo->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY grupo, edad_min");
    $categorias = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error_msg = $e->getMessage();
    $temporadas = [];
    $categorias = [];
}
?>
<?php
$page_title = 'Importar Calendario';
$current_file = 'importar_calendario';
$base_path = '../';
include '../includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); min-height: 100vh; }
        .page-title { font-size: 28px; color: white; font-weight: 700; margin-bottom: 8px; display: flex; align-items: center; gap: 12px; }
        .page-subtitle { color: rgba(255,255,255,0.9); font-size: 14px; }
        
        .upload-section { background: white; border-radius: 16px; padding: 40px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); text-align: center; margin-bottom: 30px; }
        .upload-area { border: 3px dashed #1e3c72; border-radius: 16px; padding: 60px 20px; cursor: pointer; transition: all 0.3s; background: #f8fafc; }
        .upload-area:hover { background: #ebf4ff; border-color: #2a5298; }
        .upload-area i { font-size: 64px; color: #1e3c72; margin-bottom: 20px; }
        .upload-area h3 { color: #1e3c72; margin-bottom: 10px; }
        .upload-area p { color: #718096; font-size: 14px; }
        #fileInput { display: none; }
        
        .config-section { background: white; border-radius: 16px; padding: 24px; margin-bottom: 30px; }
        .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .form-group { display: flex; flex-direction: column; gap: 6px; }
        .form-label { font-size: 12px; font-weight: 600; color: #4a5568; text-transform: uppercase; }
        .form-select { padding: 10px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 14px; }
        
        .preview-table { background: white; border-radius: 16px; padding: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #1e3c72; color: white; padding: 12px; text-align: left; font-weight: 700; font-size: 12px; text-transform: uppercase; }
        td { padding: 12px; border-bottom: 1px solid #e2e8f0; }
        tr:hover { background: #f8fafc; }
        .checkbox-cell { text-align: center; width: 50px; }
        .checkbox-cell input { width: 20px; height: 20px; cursor: pointer; }
        
        .btn { padding: 12px 24px; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; }
        .btn-primary { background: #1e3c72; color: white; }
        .btn-primary:hover { background: #162e5a; transform: translateY(-2px); }
        .btn-success { background: #38a169; color: white; }
        .btn-success:hover { background: #2f855a; }
        .btn-secondary { background: #e2e8f0; color: #4a5568; }
        
        .alert { padding: 15px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; }
        .alert-info { background: #ebf8ff; color: #2b6cb0; border: 1px solid #90cdf4; }
        .alert-success { background: #f0fff4; color: #276749; border: 1px solid #68d391; }
        .alert-danger { background: #fff5f5; color: #c53030; border: 1px solid #fc8181; }
        
        .loading { display: none; text-align: center; padding: 40px; }
        .loading.active { display: block; }
        .loading i { font-size: 48px; color: #1e3c72; animation: spin 1s linear infinite; }
        @keyframes spin { 100% { transform: rotate(360deg); } }
        
        .back-link { display: inline-flex; align-items: center; gap: 8px; color: rgba(255,255,255,0.8); text-decoration: none; margin-bottom: 15px; font-weight: 600; }
        .back-link:hover { color: white; }
        
        @media(max-width: 1024px) {
    
</style>

        <a href="index.php" class="back-link"><i class="fas fa-arrow-left"></i> Volver al Calendario</a>
        
        <div class="page-header">
            <h1 class="page-title"><i class="fas fa-camera"></i> Importar Calendario con IA</h1>
            <p class="page-subtitle">Sube una foto del calendario y la IA extraerá los partidos automáticamente</p>
        </div>

        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> 
            <strong>¿Cómo funciona?</strong> Sube una foto del calendario (PDF, JPG o PNG), la IA leerá la imagen y te mostrará los partidos detectados para que confirmes antes de guardar.
        </div>

        <div class="upload-section">
            <div class="upload-area" onclick="document.getElementById('fileInput').click()">
                <i class="fas fa-cloud-upload-alt"></i>
                <h3>Arrastra una imagen o haz click para seleccionar</h3>
                <p>Formatos soportados: JPG, PNG, PDF (Máx. 10MB)</p>
                <input type="file" id="fileInput" accept="image/*,.pdf" onchange="handleFileSelect(event)">
            </div>
        </div>

        <div id="loadingSection" class="loading">
            <i class="fas fa-spinner"></i>
            <h3 style="margin-top: 20px; color: #1e3c72;">Procesando imagen con IA...</h3>
            <p style="color: #718096;">Esto puede tomar unos segundos</p>
        </div>

        <?php if (!empty($temporadas) && !empty($categorias)): ?>
        <div class="config-section" id="configSection" style="display: none;">
            <h3 style="margin-bottom: 20px; color: #1e3c72;"><i class="fas fa-cog"></i> Configuración</h3>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Temporada</label>
                    <select id="temporadaSelect" class="form-select">
                        <option value="">Seleccionar...</option>
                        <?php foreach ($temporadas as $temp): ?>
                        <option value="<?php echo $temp['id']; ?>"><?php echo htmlspecialchars($temp['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Categoría</label>
                    <select id="categoriaSelect" class="form-select">
                        <option value="">Seleccionar...</option>
                        <?php foreach ($categorias as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['grupo'] . ' - ' . $cat['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="preview-table" id="previewSection" style="display: none;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="color: #1e3c72;"><i class="fas fa-list"></i> Partidos Detectados</h3>
                <button class="btn btn-success" onclick="savePartidos()">
                    <i class="fas fa-save"></i> Guardar Todos los Seleccionados
                </button>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th class="checkbox-cell"><input type="checkbox" id="selectAll" onchange="toggleSelectAll()"></th>
                        <th>Fecha</th>
                        <th>Hora</th>
                        <th>Rival</th>
                        <th>Jornada</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody id="partidosTableBody">
                </tbody>
            </table>
        </div>
    
<?php include '../includes/footer.php'; ?>
