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
$alineaciones = [];
$equipo_seleccionado = $_GET['equipo'] ?? 'local';

$partido_id = $_GET['id'] ?? null;
if (!$partido_id) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo = getDBConnection();
        $pdo->beginTransaction();
        
        $equipo_id = $_POST['equipo_id'] ?? null;
        $jugadores_data = $_POST['jugadores'] ?? [];
        
        if (!$equipo_id || empty($jugadores_data)) {
            throw new Exception('Debe seleccionar un equipo y asignar condiciones a los jugadores');
        }
        
        $stmt = $pdo->prepare("DELETE FROM alineaciones WHERE partido_id = ? AND equipo_id = ?");
        $stmt->execute([$partido_id, $equipo_id]);
        
        $stmt = $pdo->prepare("
            INSERT INTO alineaciones (partido_id, jugador_id, equipo_id, condicion, minuto_ingreso, minuto_salida, minutos_jugados, dorsal)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        foreach ($jugadores_data as $jugador_id => $data) {
            $condicion = $data['condicion'] ?? 'no_convocado';
            if ($condicion === 'no_convocado') continue;
            
            $minutos = (int)($data['minutos'] ?? 0);
            $dorsal = (int)($data['dorsal'] ?? 0);
            $min_ingreso = ($condicion === 'titular') ? 0 : 45;            $min_salida = ($condicion === 'titular' && $minutos < 90) ? $minutos : null;
            
            $stmt->execute([$partido_id, $jugador_id, $equipo_id, $condicion, $min_ingreso, $min_salida, $minutos, $dorsal]);
        }
        
        $pdo->commit();
        $success_msg = "Alineación guardada exitosamente";
        header("Refresh: 2; URL=alineaciones.php?id=$partido_id&equipo=$equipo_seleccionado");
        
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
    
    $equipo_id = ($equipo_seleccionado === 'local') ? $partido['equipo_local_id'] : ($partido['equipo_visitante_id'] ?? null);
    
    if ($equipo_id) {
        $stmt = $pdo->prepare("
            SELECT u.id, u.nombre, u.apellido, u.avatar, p.posicion, p.numero_camiseta
            FROM users u
            LEFT JOIN players p ON u.id = p.user_id
            LEFT JOIN jugador_categorias jc ON u.id = jc.jugador_id
            WHERE jc.categoria_id = ? AND u.activo = 1 AND u.role = 'player'
            ORDER BY u.apellido, u.nombre
        ");
        $stmt->execute([$partido['categoria_id']]);
        $jugadores = $stmt->fetchAll();
    }
    
    $stmt = $pdo->prepare("SELECT * FROM alineaciones WHERE partido_id = ?");
    $stmt->execute([$partido_id]);    $alineacion_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($alineacion_rows as $row) {
        $alineacion_actual[$row['jugador_id']] = $row;
    }
    
} catch (Exception $e) {
    $error_msg = "Error al cargar datos: " . $e->getMessage();
    $jugadores = [];
    $alineacion_actual = [];
}
?>
<?php
$page_title = 'Alineaciones';
$current_file = 'alineaciones';
$base_path = '../';
include '../includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: #1e293b; min-height: 100vh; }
        .page-title { font-size: 28px; color: white; font-weight: 700; margin-bottom: 8px; display: flex; align-items: center; gap: 12px; }
        .page-subtitle { color: rgba(255,255,255,0.9); font-size: 14px; }
        .form-container { background: white; border-radius: 20px; padding: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); }
        .alert { padding: 15px 20px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #d1fae5; color: #065f46; border: 2px solid #34d399; }
        .alert-danger { background: #fee2e2; color: #991b1b; border: 2px solid #f87171; }
        .team-selector { display: flex; gap: 15px; margin-bottom: 25px; justify-content: center; }
        .team-btn { padding: 12px 24px; border: 2px solid #e2e8f0; background: white; border-radius: 10px; font-weight: 700; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; gap: 8px; }
        .team-btn:hover { border-color: #1e3c72; background: #f7fafc; }
        .team-btn.active { background: #1e3c72; color: white; border-color: #1e3c72; }
        .players-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .player-card { background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 12px; padding: 16px; transition: all 0.3s; }
        .player-card:hover { border-color: #cbd5e0; transform: translateY(-2px); }
        .player-card.titular { border-color: #38a169; background: #f0fff4; }
        .player-card.suplente { border-color: #dd6b20; background: #fffaf0; }
        .player-header { display: flex; align-items: center; gap: 12px; margin-bottom: 15px; }
        .player-avatar { width: 45px; height: 45px; border-radius: 50%; background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 16px; flex-shrink: 0; }
        .player-info { flex: 1; min-width: 0; }
        .player-name { font-weight: 700; color: #2d3748; font-size: 15px; }
        .player-pos { font-size: 12px; color: #718096; }
        .form-group { margin-bottom: 12px; }
        .form-label { font-size: 12px; font-weight: 600; color: #4a5568; text-transform: uppercase; margin-bottom: 6px; display: block; }
        .form-control, .form-select { width: 100%; padding: 10px 12px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 13px; transition: all 0.3s; }
        .form-control:focus, .form-select:focus { border-color: #1e3c72; outline: none; box-shadow: 0 0 0 3px rgba(30,60,114,0.1); }
        .stats-row { display: flex; gap: 15px; margin-top: 15px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #718096; }
        .stats-row div { display: flex; align-items: center; gap: 5px; }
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
            <h1 class="page-title"><i class="fas fa-users-cog"></i> Gestion de Alineaciones</h1>
            <p class="page-subtitle"><?php if ($partido) { echo htmlspecialchars($partido['categoria'] . ' | ' . date('d/m/Y', strtotime($partido['fecha_partido']))); } ?></p>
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
                <div class="team-selector">
                    <?php if ($partido['equipo_local_id']): ?>
                    <button type="button" class="team-btn <?php echo $equipo_seleccionado === 'local' ? 'active' : ''; ?>" onclick="window.location.href='alineaciones.php?id=<?php echo $partido_id; ?>&equipo=local'">
                        <i class="fas fa-shield-alt"></i> <?php echo htmlspecialchars($partido['equipo_local']); ?>
                    </button>
                    <?php endif; ?>
                    <?php if ($partido['equipo_visitante_id']): ?>
                    <button type="button" class="team-btn <?php echo $equipo_seleccionado === 'visitante' ? 'active' : ''; ?>" onclick="window.location.href='alineaciones.php?id=<?php echo $partido_id; ?>&equipo=visitante'">
                        <i class="fas fa-user-friends"></i> <?php echo htmlspecialchars($partido['equipo_visitante']); ?>
                    </button>
                    <?php endif; ?>
                    <?php if ($partido['rival_nombre']): ?>
                    <div class="team-btn" style="opacity: 0.6; cursor: not-allowed;"><i class="fas fa-globe"></i> <?php echo htmlspecialchars($partido['rival_nombre']); ?> (Externo)</div>
                    <?php endif; ?>
                </div>
                <input type="hidden" name="equipo_id" value="<?php echo ($equipo_seleccionado === 'local') ? $partido['equipo_local_id'] : $partido['equipo_visitante_id']; ?>">
                <div class="players-grid">
                    <?php if (empty($jugadores)): ?>
                    <div style="grid-column: 1/-1; text-align: center; padding: 40px; color: #718096;">
                        <i class="fas fa-users-slash" style="font-size: 48px; margin-bottom: 15px; opacity: 0.3;"></i>
                        <p>No se encontraron jugadores para este equipo/categoria</p>
                    </div>
                    <?php else: ?>
                        <?php foreach ($jugadores as $jugador):                             $jugador_id = $jugador['id'];
                            $data = $alineacion_actual[$jugador_id] ?? [];
                            $condicion = $data['condicion'] ?? 'no_convocado';
                            $minutos = $data['minutos_jugados'] ?? 0;
                            $dorsal = $data['dorsal'] ?? $jugador['numero_camiseta'];
                        ?>
                        <div class="player-card <?php echo $condicion; ?>" id="card-<?php echo $jugador_id; ?>">
                            <div class="player-header">
                                <div class="player-avatar"><?php echo strtoupper(substr($jugador['nombre'],0,1) . substr($jugador['apellido'],0,1)); ?></div>
                                <div class="player-info">
                                    <div class="player-name"><?php echo htmlspecialchars($jugador['nombre'] . ' ' . $jugador['apellido']); ?></div>
                                    <div class="player-pos"><?php echo ucfirst($jugador['posicion'] ?? 'Jugador'); ?></div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Condición</label>
                                <select name="jugadores[<?php echo $jugador_id; ?>][condicion]" class="form-select" onchange="updateCardColor(this)">
                                    <option value="no_convocado" <?php echo $condicion === 'no_convocado' ? 'selected' : ''; ?>>No Convocado</option>
                                    <option value="titular" <?php echo $condicion === 'titular' ? 'selected' : ''; ?>>Titular</option>
                                    <option value="suplente" <?php echo $condicion === 'suplente' ? 'selected' : ''; ?>>Suplente</option>
                                </select>
                            </div>
                            <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <div class="form-group">
                                    <label class="form-label">Dorsal</label>
                                    <input type="number" name="jugadores[<?php echo $jugador_id; ?>][dorsal]" class="form-control" value="<?php echo $dorsal; ?>" min="1" max="99">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Minutos</label>
                                    <input type="number" name="jugadores[<?php echo $jugador_id; ?>][minutos]" class="form-control" value="<?php echo $minutos; ?>" min="0" max="120">
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="btn-group">
                    <a href="index.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancelar</a>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar Alineación</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    
<?php include '../includes/footer.php'; ?>
