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

try {
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $temporada_filter = $_GET['temporada'] ?? null;
    $categoria_filter = $_GET['categoria'] ?? null;
    
    if (!$temporada_filter) {
        $stmt = $pdo->query("SELECT id FROM temporadas WHERE activa = 1 LIMIT 1");
        $temporada_filter = $stmt->fetchColumn();
    }
    if (!$categoria_filter) {
        $stmt = $pdo->query("SELECT id FROM categorias WHERE activa = 1 ORDER BY grupo, edad_min LIMIT 1");
        $categoria_filter = $stmt->fetchColumn();
    }
    
    $stmt = $pdo->query("SELECT * FROM temporadas ORDER BY anio_inicio DESC");
    $temporadas = $stmt->fetchAll();
    $stmt = $pdo->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY grupo, edad_min");
    $categorias = $stmt->fetchAll();
    
    $jugadores = [];
    if ($temporada_filter && $categoria_filter) {
        $stmt = $pdo->prepare("
            SELECT u.id, u.nombre, u.apellido, p.posicion,
                   COUNT(DISTINCT a.partido_id) as pj,
                   SUM(CASE WHEN a.condicion = 'titular' THEN 1 ELSE 0 END) as titular,
                   SUM(CASE WHEN a.condicion = 'suplente' THEN 1 ELSE 0 END) as suplente,
                   COALESCE(SUM(a.minutos_jugados), 0) as minutos,
                   COALESCE(SUM(CASE WHEN e.tipo_evento = 'gol_a_favor' THEN 1 ELSE 0 END), 0) as goles,
                   COALESCE(SUM(CASE WHEN e.tipo_evento = 'cambio' AND e.jugador_relacionado_id = u.id THEN 1 ELSE 0 END), 0) as asistencias,
                   COALESCE(SUM(CASE WHEN e.tipo_evento = 'amarilla' THEN 1 ELSE 0 END), 0) as amarillas,
                   COALESCE(SUM(CASE WHEN e.tipo_evento = 'roja' THEN 1 ELSE 0 END), 0) as rojas
            FROM alineaciones a
            JOIN partidos p_match ON a.partido_id = p_match.id
            JOIN users u ON a.jugador_id = u.id
            LEFT JOIN players p ON u.id = p.user_id
            LEFT JOIN eventos_partido e ON a.partido_id = e.partido_id AND a.jugador_id = e.jugador_id
            WHERE p_match.temporada_id = ? AND p_match.categoria_id = ? AND p_match.estado IN ('finalizado', 'validado')
            GROUP BY u.id, u.nombre, u.apellido, p.posicion
            ORDER BY goles DESC, minutos DESC
        ");
        $stmt->execute([$temporada_filter, $categoria_filter]);
        $jugadores = $stmt->fetchAll();
    }
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $jugadores = []; $temporadas = []; $categorias = [];
}
?>
<?php
$page_title = 'Estadísticas';
$current_file = 'estadisticas';
$base_path = '../';
include '../includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: #1e293b; min-height: 100vh; }
        .page-title { font-size: 28px; color: white; font-weight: 700; margin-bottom: 8px; display: flex; align-items: center; gap: 12px; }
        .page-subtitle { color: rgba(255,255,255,0.9); font-size: 14px; }
        .filters-bar { background: white; border-radius: 16px; padding: 20px; margin-bottom: 20px; }
        .filters-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end; }
        .form-group { display: flex; flex-direction: column; gap: 6px; }
        .form-label { font-size: 12px; font-weight: 600; color: #4a5568; text-transform: uppercase; }
        .form-select { padding: 10px 14px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 14px; }
        .form-select:focus { border-color: #1e3c72; outline: none; }
        .table-container { background: white; border-radius: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); overflow: hidden; }
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 900px; }
        thead { background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; }
        th { padding: 14px 12px; text-align: center; font-weight: 700; font-size: 12px; text-transform: uppercase; }
        th.player-col { text-align: left; }
        td { padding: 14px 12px; border-bottom: 1px solid #e2e8f0; text-align: center; font-size: 13px; }
        td.player-name { text-align: left; font-weight: 600; color: #2d3748; }
        tbody tr:hover { background: #f8fafc; }
        .stat-val { font-weight: 800; font-size: 16px; }
        .stat-goal { color: #10b981; }
        .stat-card-y { color: #f59e0b; }
        .stat-card-r { color: #ef4444; }
        .stat-min { color: #3b82f6; }
        .empty-state { text-align: center; padding: 60px 20px; color: #718096; }
        .empty-state i { font-size: 64px; margin-bottom: 16px; opacity: 0.3; }
        @media(max-width: 1024px) {
        }
    
</style>

        <div class="page-header">
            <h1 class="page-title"><i class="fas fa-chart-bar"></i> Estadísticas por Jugador</h1>
            <p class="page-subtitle">Rendimiento individual filtrado por temporada y categoría</p>
        </div>
        <div class="filters-bar">
            <form method="GET" action="">
                <div class="filters-grid">
                    <div class="form-group">
                        <label class="form-label">Temporada</label>
                        <select name="temporada" class="form-select" onchange="this.form.submit()">
                            <option value="">Seleccionar...</option>
                            <?php foreach ($temporadas as $temp): ?>
                                <option value="<?php echo $temp['id']; ?>" <?php echo $temporada_filter == $temp['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($temp['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Categoria</label>
                        <select name="categoria" class="form-select" onchange="this.form.submit()">
                            <option value="">Seleccionar...</option>
                            <?php foreach ($categorias as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>" <?php echo $categoria_filter == $cat['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat['grupo'] . ' - ' . $cat['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </form>
        </div>
        <div class="table-container">
            <div class="table-wrapper">
                <?php if (empty($jugadores)): ?>
                <div class="empty-state"><i class="fas fa-chart-pie"></i><h3>No hay datos estadísticos</h3><p>Seleccione una temporada y categoría para ver el rendimiento de los jugadores.</p></div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th class="player-col">Jugador</th>
                            <th>Pos</th>
                            <th>PJ</th>
                            <th>TIT</th>
                            <th>SUP</th>
                            <th>MIN</th>
                            <th>GOLES</th>
                            <th>ASIS</th>
                            <th>🟨</th>
                            <th>🟥</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jugadores as $j): ?>
                        <tr>
                            <td class="player-name"><?php echo htmlspecialchars($j['nombre'] . ' ' . $j['apellido']); ?></td>
                            <td><?php echo ucfirst($j['posicion'] ?? '-'); ?></td>
                            <td><?php echo $j['pj']; ?></td>
                            <td><?php echo $j['titular']; ?></td>
                            <td><?php echo $j['suplente']; ?></td>
                            <td class="stat-val stat-min"><?php echo $j['minutos']; ?></td>
                            <td class="stat-val stat-goal"><?php echo $j['goles']; ?></td>
                            <td><?php echo $j['asistencias']; ?></td>
                            <td class="stat-val stat-card-y"><?php echo $j['amarillas']; ?></td>
                            <td class="stat-val stat-card-r"><?php echo $j['rojas']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    
<?php include '../includes/footer.php'; ?>
