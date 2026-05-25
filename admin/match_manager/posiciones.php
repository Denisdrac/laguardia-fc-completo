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
    
    if ($temporada_filter && $categoria_filter) {
        $stmt = $pdo->prepare("
            SELECT p.*, e_local.nombre as nombre_local, e_visitante.nombre as nombre_visitante
            FROM partidos p
            LEFT JOIN equipos e_local ON p.equipo_local_id = e_local.id
            LEFT JOIN equipos e_visitante ON p.equipo_visitante_id = e_visitante.id
            WHERE p.temporada_id = ? AND p.categoria_id = ? AND p.estado IN ('finalizado', 'validado') 
            AND p.estado != 'anulado' AND p.equipo_local_id IS NOT NULL AND p.equipo_visitante_id IS NOT NULL
            ORDER BY p.fecha_partido DESC
        ");
        $stmt->execute([$temporada_filter, $categoria_filter]);
        $partidos = $stmt->fetchAll();
    } else {
        $partidos = [];    }
    
    $tabla = [];
    foreach ($partidos as $m) {
        $local = $m['equipo_local_id'];
        $visitante = $m['equipo_visitante_id'];
        $gl = (int)($m['goles_local'] ?? 0);
        $gv = (int)($m['goles_visitante'] ?? 0);
        
        if (!isset($tabla[$local])) {
            $tabla[$local] = ['id' => $local, 'nombre' => $m['nombre_local'], 'pj'=>0, 'pg'=>0, 'pe'=>0, 'pp'=>0, 'gf'=>0, 'gc'=>0, 'pts'=>0];
        }
        if (!isset($tabla[$visitante])) {
            $tabla[$visitante] = ['id' => $visitante, 'nombre' => $m['nombre_visitante'], 'pj'=>0, 'pg'=>0, 'pe'=>0, 'pp'=>0, 'gf'=>0, 'gc'=>0, 'pts'=>0];
        }
        
        $tabla[$local]['pj']++; $tabla[$visitante]['pj']++;
        $tabla[$local]['gf'] += $gl; $tabla[$local]['gc'] += $gv;
        $tabla[$visitante]['gf'] += $gv; $tabla[$visitante]['gc'] += $gl;
        
        if ($gl > $gv) {
            $tabla[$local]['pg']++; $tabla[$local]['pts'] += 3;
            $tabla[$visitante]['pp']++;
        } elseif ($gl < $gv) {
            $tabla[$visitante]['pg']++; $tabla[$visitante]['pts'] += 3;
            $tabla[$local]['pp']++;
        } else {
            $tabla[$local]['pe']++; $tabla[$local]['pts'] += 1;
            $tabla[$visitante]['pe']++; $tabla[$visitante]['pts'] += 1;
        }
    }
    
    foreach ($tabla as &$eq) {
        $eq['dg'] = $eq['gf'] - $eq['gc'];
    }
    unset($eq);
    
    $tabla_ordenada = array_values($tabla);
    usort($tabla_ordenada, function($a, $b) {
        if ($a['pts'] != $b['pts']) return $b['pts'] - $a['pts'];
        if ($a['dg'] != $b['dg']) return $b['dg'] - $a['dg'];
        return $b['gf'] - $a['gf'];
    });
    
    foreach ($tabla_ordenada as $i => $eq) {
        $tabla_ordenada[$i]['pos'] = $i + 1;
    }
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();    $tabla_ordenada = [];
    $temporadas = [];
    $categorias = [];
}
?>
<?php
$page_title = 'Posiciones';
$current_file = 'posiciones';
$base_path = '../';
include '../includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: #1e293b; min-height: 100vh; }
        .page-title { font-size: 28px; color: white; font-weight: 700; margin-bottom: 8px; display: flex; align-items: center; gap: 12px; }
        .page-subtitle { color: rgba(255,255,255,0.9); font-size: 14px; }
        .filters-bar { background: white; border-radius: 16px; padding: 20px; margin-bottom: 20px; }        .filters-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end; }
        .form-group { display: flex; flex-direction: column; gap: 6px; }
        .form-label { font-size: 12px; font-weight: 600; color: #4a5568; text-transform: uppercase; }
        .form-select { padding: 10px 14px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 14px; }
        .form-select:focus { border-color: #1e3c72; outline: none; }
        .standings-container { background: white; border-radius: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); overflow: hidden; }
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; }
        thead { background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; }
        th { padding: 14px 12px; text-align: center; font-weight: 700; font-size: 12px; text-transform: uppercase; }
        th.team-col { text-align: left; }
        td { padding: 12px; border-bottom: 1px solid #e2e8f0; text-align: center; font-size: 14px; }
        td.team-name { text-align: left; font-weight: 600; color: #2d3748; }
        tbody tr:hover { background: #f8fafc; }
        tbody tr:first-child { background: #fffbeb; }
        tbody tr:first-child td { border-bottom: 2px solid #f59e0b; }
        .pos-badge { display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 50%; font-weight: 700; font-size: 13px; }
        .pos-1 { background: #f59e0b; color: white; }
        .pos-2 { background: #9ca3af; color: white; }
        .pos-3 { background: #b45309; color: white; }
        .pos-other { background: #e2e8f0; color: #4a5568; }
        .pts-cell { font-weight: 800; color: #1e3c72; font-size: 16px; }
        .diff-pos { color: #16a34a; font-weight: 600; }
        .diff-neg { color: #dc2626; font-weight: 600; }
        .empty-state { text-align: center; padding: 60px 20px; color: #718096; }
        .empty-state i { font-size: 64px; margin-bottom: 16px; opacity: 0.3; }
        @media(max-width: 1024px) {
        }
    
</style>

        <div class="page-header">
            <h1 class="page-title"><i class="fas fa-trophy"></i> Tabla de Posiciones</h1>
            <p class="page-subtitle">Clasificación oficial actualizada en tiempo real</p>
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
        <div class="standings-container">
            <div class="table-wrapper">
                <?php if (empty($tabla_ordenada)): ?>
                <div class="empty-state"><i class="fas fa-table"></i><h3>No hay datos disponibles</h3><p>Seleccione una temporada y categoría para ver la tabla de posiciones.</p></div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th style="width:60px;">Pos</th>
                            <th class="team-col">Equipo</th>
                            <th>PJ</th>
                            <th>PG</th>
                            <th>PE</th>
                            <th>PP</th>
                            <th>GF</th>
                            <th>GC</th>
                            <th>DG</th>
                            <th>PTS</th>
                        </tr>
                    </thead>                    <tbody>
                        <?php foreach ($tabla_ordenada as $team): ?>
                        <tr>
                            <td><span class="pos-badge <?php echo $team['pos'] <= 3 ? 'pos-'.$team['pos'] : 'pos-other'; ?>"><?php echo $team['pos']; ?></span></td>
                            <td class="team-name"><?php echo htmlspecialchars($team['nombre']); ?></td>
                            <td><?php echo $team['pj']; ?></td>
                            <td><?php echo $team['pg']; ?></td>
                            <td><?php echo $team['pe']; ?></td>
                            <td><?php echo $team['pp']; ?></td>
                            <td><?php echo $team['gf']; ?></td>
                            <td><?php echo $team['gc']; ?></td>
                            <td class="<?php echo $team['dg'] >= 0 ? 'diff-pos' : 'diff-neg'; ?>"><?php echo ($team['dg'] > 0 ? '+' : '') . $team['dg']; ?></td>
                            <td class="pts-cell"><?php echo $team['pts']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    
<?php include '../includes/footer.php'; ?>
