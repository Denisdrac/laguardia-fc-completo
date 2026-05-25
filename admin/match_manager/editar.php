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

$success_msg = '';
$error_msg = '';
$partido = null;

$partido_id = $_GET['id'] ?? null;
if (!$partido_id) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo = getDBConnection();
        $pdo->beginTransaction();
        
        $temporada_id = $_POST['temporada_id'] ?? null;
        $categoria_id = $_POST['categoria_id'] ?? null;
        $equipo_local_id = $_POST['equipo_local_id'] ?? null;
        $equipo_visitante_id = $_POST['equipo_visitante_id'] ?? null;
        $rival_nombre = trim($_POST['rival_nombre'] ?? '');
        $jornada = trim($_POST['jornada'] ?? '');
        $fecha_partido = $_POST['fecha_partido'] ?? null;
        $hora_partido = $_POST['hora_partido'] ?? null;
        $sede = trim($_POST['sede'] ?? '');
        $goles_local = (int)($_POST['goles_local'] ?? 0);
        $goles_visitante = (int)($_POST['goles_visitante'] ?? 0);
        $estado = $_POST['estado'] ?? 'programado';
        $observaciones_finales = trim($_POST['observaciones_finales'] ?? '');
        
        if (in_array($estado, ['finalizado', 'validado']) && empty($observaciones_finales)) {
            throw new Exception('Las observaciones finales son obligatorias para finalizar o validar un partido');
        }
        
        if (!empty($rival_nombre)) { $equipo_visitante_id = null; }
        
        $stmt = $pdo->prepare("
            UPDATE partidos SET
                temporada_id = ?, categoria_id = ?, equipo_local_id = ?, equipo_visitante_id = ?,
                rival_nombre = ?, jornada = ?, fecha_partido = ?, hora_partido = ?, sede = ?,                goles_local = ?, goles_visitante = ?, estado = ?, observaciones_finales = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $temporada_id, $categoria_id, $equipo_local_id, $equipo_visitante_id,
            $rival_nombre, $jornada, $fecha_partido, $hora_partido, $sede,
            $goles_local, $goles_visitante, $estado, $observaciones_finales,
            $partido_id
        ]);
        
        $pdo->commit();
        $success_msg = "Partido actualizado exitosamente";
        header("Refresh: 2; URL=index.php");
        
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error_msg = "Error: " . $e->getMessage();
    }
}

try {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("
        SELECT p.*, t.nombre as temporada, c.nombre as categoria, c.grupo,
               e_local.nombre as equipo_local, e_visitante.nombre as equipo_visitante
        FROM partidos p
        LEFT JOIN temporadas t ON p.temporada_id = t.id
        LEFT JOIN categorias c ON p.categoria_id = c.id
        LEFT JOIN equipos e_local ON p.equipo_local_id = e_local.id
        LEFT JOIN equipos e_visitante ON p.equipo_visitante_id = e_visitante.id
        WHERE p.id = ?
    ");
    $stmt->execute([$partido_id]);
    $partido = $stmt->fetch();
    
    if (!$partido) { header('Location: index.php'); exit; }
    
    $stmt = $pdo->query("SELECT * FROM temporadas ORDER BY anio_inicio DESC");
    $temporadas = $stmt->fetchAll();
    
    $stmt = $pdo->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY grupo, edad_min");
    $categorias = $stmt->fetchAll();
    
    $stmt = $pdo->query("SELECT e.*, c.nombre as categoria_nombre, c.grupo 
                         FROM equipos e 
                         LEFT JOIN categorias c ON e.categoria_id = c.id 
                         WHERE e.estado = 'activo' 
                         ORDER BY c.grupo, c.nombre, e.nombre");
    $equipos = $stmt->fetchAll();    
} catch (Exception $e) {
    $error_msg = "Error al cargar datos: " . $e->getMessage();
    $partido = null;
}
?>
<?php
$page_title = 'Editar Partido';
$current_file = 'editar';
$base_path = '../';
include '../includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: #1e293b; min-height: 100vh; }
        .page-title { font-size: 28px; color: white; font-weight: 700; margin-bottom: 8px; display: flex; align-items: center; gap: 12px; }
        .page-subtitle { color: rgba(255,255,255,0.9); font-size: 14px; }        .form-container { background: white; border-radius: 20px; padding: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); }
        .alert { padding: 15px 20px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #d1fae5; color: #065f46; border: 2px solid #34d399; }
        .alert-danger { background: #fee2e2; color: #991b1b; border: 2px solid #f87171; }
        .form-section { margin-bottom: 30px; padding-bottom: 25px; border-bottom: 2px solid #e2e8f0; }
        .form-section:last-child { border-bottom: none; }
        .section-title { font-size: 18px; font-weight: 700; color: #1e3c72; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .section-title i { color: #f59e0b; }
        .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .form-group { display: flex; flex-direction: column; gap: 6px; }
        .form-label { font-size: 13px; font-weight: 600; color: #4a5568; text-transform: uppercase; letter-spacing: 0.3px; }
        .form-label .required { color: #e53e3e; }
        .form-control, .form-select, textarea.form-control { padding: 12px 15px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 14px; transition: all 0.3s; }
        textarea.form-control { resize: vertical; min-height: 100px; }
        .form-control:focus, .form-select:focus, textarea.form-control:focus { border-color: #1e3c72; outline: none; box-shadow: 0 0 0 3px rgba(30,60,114,0.1); }
        .form-hint { font-size: 11px; color: #718096; margin-top: 4px; }
        .score-inputs { display: flex; align-items: center; gap: 20px; justify-content: center; margin: 20px 0; padding: 20px; background: #f7fafc; border-radius: 12px; }
        .score-input { text-align: center; }
        .score-input input { width: 80px; font-size: 24px; font-weight: 700; text-align: center; }
        .vs-divider { font-size: 24px; font-weight: 700; color: #1e3c72; }
        .estado-badge { display: inline-block; padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 700; margin-bottom: 15px; }
        .estado-programado { background: #ebf4ff; color: #1e3c72; }
        .estado-en_juego { background: #dbeafe; color: #1e40af; }
        .estado-finalizado { background: #d1fae5; color: #065f46; }
        .estado-validado { background: #d1fae5; color: #047857; }
        .estado-anulado { background: #fee2e2; color: #991b1b; }
        .btn-group { display: flex; gap: 15px; justify-content: flex-end; margin-top: 30px; padding-top: 25px; border-top: 2px solid #e2e8f0; }
        .btn { padding: 12px 28px; border: none; border-radius: 10px; font-weight: 700; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; text-decoration: none; }
        .btn-primary { background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(30,60,114,0.3); }
        .btn-secondary { background: #e2e8f0; color: #4a5568; }
        .btn-secondary:hover { background: #cbd5e0; }
        @media(max-width: 1024px) {
            .btn-group { flex-direction: column; }
            .btn { width: 100%; justify-content: center; }
        }
    
</style>

        <div class="page-header">
            <h1 class="page-title"><i class="fas fa-edit"></i> Editar Partido</h1>
            <p class="page-subtitle"><?php if ($partido) { echo htmlspecialchars($partido['categoria'] . ' - ' . $partido['equipo_local'] . ' vs ' . ($partido['rival_nombre'] ?: $partido['equipo_visitante'])); } ?></p>
        </div>
        <div class="form-container">
            <?php if ($success_msg): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_msg); ?></div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_msg); ?></div>
            <?php endif; ?>
            <?php if ($partido): ?>
            <form method="POST" action="">
                <div class="form-section">
                    <h2 class="section-title"><i class="fas fa-info-circle"></i> Estado del Partido</h2>
                    <div>
                        <span class="estado-badge estado-<?php echo $partido['estado']; ?>">
                            <?php 
                            $estados = ['programado' => 'Programado', 'en_preparacion' => 'En Preparación', 'en_juego' => 'En Juego', 'finalizado' => 'Finalizado', 'validado' => 'Validado', 'anulado' => 'Anulado'];
                            echo $estados[$partido['estado']] ?? $partido['estado'];
                            ?>
                        </span>
                    </div>
                    <div class="form-row" style="margin-top: 20px;">
                        <div class="form-group">
                            <label class="form-label">Cambiar Estado</label>
                            <select name="estado" class="form-select" required>
                                <option value="programado" <?php echo $partido['estado'] === 'programado' ? 'selected' : ''; ?>>Programado</option>
                                <option value="en_preparacion" <?php echo $partido['estado'] === 'en_preparacion' ? 'selected' : ''; ?>>En Preparación</option>
                                <option value="en_juego" <?php echo $partido['estado'] === 'en_juego' ? 'selected' : ''; ?>>En Juego</option>
                                <option value="finalizado" <?php echo $partido['estado'] === 'finalizado' ? 'selected' : ''; ?>>Finalizado</option>
                                <option value="validado" <?php echo $partido['estado'] === 'validado' ? 'selected' : ''; ?>>Validado</option>
                                <option value="anulado" <?php echo $partido['estado'] === 'anulado' ? 'selected' : ''; ?>>Anulado</option>
                            </select>
                            <div class="form-hint">Solo los estados "Finalizado" y "Validado" actualizan estadísticas</div>
                        </div>
                    </div>
                </div>
                <div class="form-section">
                    <h2 class="section-title"><i class="fas fa-scoreboard"></i> Marcador</h2>                    <div class="score-inputs">
                        <div class="score-input">
                            <label class="form-label"><?php echo htmlspecialchars($partido['equipo_local']); ?></label>
                            <input type="number" name="goles_local" class="form-control" min="0" value="<?php echo $partido['goles_local']; ?>" required>
                        </div>
                        <div class="vs-divider">VS</div>
                        <div class="score-input">
                            <label class="form-label"><?php echo htmlspecialchars($partido['rival_nombre'] ?: $partido['equipo_visitante']); ?></label>
                            <input type="number" name="goles_visitante" class="form-control" min="0" value="<?php echo $partido['goles_visitante']; ?>" required>
                        </div>
                    </div>
                </div>
                <div class="form-section">
                    <h2 class="section-title"><i class="fas fa-info-circle"></i> Información General</h2>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Temporada</label>
                            <select name="temporada_id" class="form-select" required>
                                <?php foreach ($temporadas as $temp): ?>
                                    <option value="<?php echo $temp['id']; ?>" <?php echo $partido['temporada_id'] == $temp['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($temp['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Categoría</label>
                            <select name="categoria_id" class="form-select" required>
                                <?php foreach ($categorias as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>" <?php echo $partido['categoria_id'] == $cat['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cat['grupo'] . ' - ' . $cat['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Jornada</label>
                            <input type="text" name="jornada" class="form-control" value="<?php echo htmlspecialchars($partido['jornada']); ?>" placeholder="Ej: Fecha 1">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Sede / Cancha</label>
                            <input type="text" name="sede" class="form-control" value="<?php echo htmlspecialchars($partido['sede']); ?>" placeholder="Ej: Cancha Principal">
                        </div>
                    </div>
                </div>
                <div class="form-section">
                    <h2 class="section-title"><i class="fas fa-calendar-check"></i> Fecha y Hora</h2>
                    <div class="form-row">                        <div class="form-group">
                            <label class="form-label">Fecha del Partido</label>
                            <input type="date" name="fecha_partido" class="form-control" value="<?php echo $partido['fecha_partido']; ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Hora del Partido</label>
                            <input type="time" name="hora_partido" class="form-control" value="<?php echo $partido['hora_partido']; ?>" required>
                        </div>
                    </div>
                </div>
                <div class="form-section">
                    <h2 class="section-title"><i class="fas fa-comment-alt"></i> Observaciones Finales</h2>
                    <div class="form-group">
                        <textarea name="observaciones_finales" class="form-control" placeholder="Ingrese observaciones sobre el partido (obligatorio para finalizar o validar)..."><?php echo htmlspecialchars($partido['observaciones_finales']); ?></textarea>
                        <div class="form-hint">Este campo es obligatorio cuando el estado es "Finalizado" o "Validado"</div>
                    </div>
                </div>
                <div class="btn-group">
                    <a href="index.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancelar</a>
                    <a href="alineaciones.php?id=<?php echo $partido_id; ?>" class="btn btn-primary" style="background: #38a169;"><i class="fas fa-users"></i> Gestionar Alineaciones</a>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar Cambios</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    
<?php include '../includes/footer.php'; ?>
