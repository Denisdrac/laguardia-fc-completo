<?php
// FORZAR UTF-8 - SOLO LETRAS CORRECTAS
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$coach_name = $_SESSION['user_name'] ?? 'Entrenador';
$coach_id = $_SESSION['user_id'];

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");

    // Verificar tablas
    $stmt = $pdo->query("SHOW TABLES LIKE 'evaluation_%'");
    $tables_check = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (count($tables_check) < 3) {
        $error_msg = "Faltan tablas de evaluaciones. Ejecuta el SQL primero.";
        $asignaciones = array();
        $tipos_eval = array();
        $jugadores = array();
        $total_completados = 0;
        $total_pendientes = 0;
        $estadisticas_coach = array();
    } else {
        // Obtener asignaciones activas con filtros
        $filtro_tipo = isset($_GET['filtro_tipo']) ? $_GET['filtro_tipo'] : '';
        $filtro_estado = isset($_GET['filtro_estado']) ? $_GET['filtro_estado'] : '';
        $busqueda = isset($_GET['busqueda']) ? $_GET['busqueda'] : '';
        
        $sql = "
            SELECT ea.*, et.nombre as tipo_nombre, u.nombre as coach_nombre,
                   COUNT(eap.id) as total_players,
                   SUM(CASE WHEN eap.estado='completado' THEN 1 ELSE 0 END) as completados,
                   SUM(CASE WHEN eap.estado='pendiente' THEN 1 ELSE 0 END) as pendientes,
                   SUM(CASE WHEN eap.estado='vencido' THEN 1 ELSE 0 END) as vencidos
            FROM evaluation_assignments ea
            JOIN evaluation_types et ON ea.type_id = et.id
            JOIN users u ON ea.coach_id = u.id
            LEFT JOIN evaluation_assignment_players eap ON ea.id = eap.assignment_id
            WHERE ea.estado='activa'
        ";
        
        if (!empty($filtro_tipo)) {
            $sql .= " AND ea.type_id = " . (int)$filtro_tipo;
        }
        
        if (!empty($busqueda)) {
            $sql .= " AND (ea.titulo LIKE '%" . $pdo->quote($busqueda) . "%' OR et.nombre LIKE '%" . $pdo->quote($busqueda) . "%')";
        }
        
        $sql .= " GROUP BY ea.id ORDER BY ea.fecha_limite ASC";
        
        $stmt = $pdo->query($sql);
        $asignaciones = $stmt->fetchAll();
        
        // Tipos de evaluacion
        $stmt = $pdo->query("SELECT * FROM evaluation_types WHERE activo=1 ORDER BY categoria, nombre");
        $tipos_eval = $stmt->fetchAll();
        
        // Jugadores
        $stmt = $pdo->query("SELECT id, nombre, apellido FROM users WHERE role='player' AND activo=1 ORDER BY apellido");
        $jugadores = $stmt->fetchAll();
        
        // Calcular totales
        $total_completados = 0;
        $total_pendientes = 0;
        $total_vencidos = 0;
        foreach($asignaciones as $a) {
            $total_completados += $a['completados'];
            $total_pendientes += $a['pendientes'];
            $total_vencidos += $a['vencidos'];
        }
        
        // EstadÃƒÂ­sticas del coach
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(DISTINCT ea.id) as total_asignaciones,
                AVG(CASE WHEN eap.estado='completado' THEN TIMESTAMPDIFF(HOUR, eap.fecha_asignado, eap.fecha_completado) END) as avg_horas_respuesta,
                COUNT(DISTINCT eap.player_id) as jugadores_evaluados
            FROM evaluation_assignments ea
            LEFT JOIN evaluation_assignment_players eap ON ea.id = eap.assignment_id
            WHERE ea.coach_id = ?
        ");
        $stmt->execute(array($coach_id));
        $estadisticas_coach = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Datos para grÃƒÂ¡ficos
        $stmt = $pdo->query("
            SELECT et.nombre, COUNT(eap.id) as total
            FROM evaluation_types et
            LEFT JOIN evaluation_assignments ea ON et.id = ea.type_id
            LEFT JOIN evaluation_assignment_players eap ON ea.id = eap.assignment_id
            WHERE eap.estado='completado'
            GROUP BY et.id, et.nombre
            ORDER BY total DESC
            LIMIT 5
        ");
        $grafico_tipos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Manejo POST
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        try {
            if ($_POST['action'] === 'create_assignment') {
                $type_id = (int)$_POST['type_id'];
                $titulo = $_POST['titulo'];
                $instrucciones = isset($_POST['instrucciones']) ? $_POST['instrucciones'] : '';
                $duracion_horas = (int)$_POST['duracion_horas'];
                $player_ids = isset($_POST['player_ids']) ? $_POST['player_ids'] : array();
                
                if (empty($player_ids)) {
                    throw new Exception("Selecciona al menos un jugador");
                }
                
                $fecha_limite = date('Y-m-d H:i:s', strtotime('+' . $duracion_horas . ' hours'));
                
                $pdo->beginTransaction();
                
                $stmt = $pdo->prepare("INSERT INTO evaluation_assignments (coach_id, type_id, titulo, instrucciones, fecha_limite, duracion_horas, estado) VALUES (?, ?, ?, ?, ?, ?, 'activa')");
                $stmt->execute(array($coach_id, $type_id, $titulo, $instrucciones, $fecha_limite, $duracion_horas));
                $assignment_id = $pdo->lastInsertId();
                
                $stmt_player = $pdo->prepare("INSERT INTO evaluation_assignment_players (assignment_id, player_id, estado) VALUES (?, ?, 'pendiente')");
                foreach($player_ids as $player_id) {
                    $stmt_player->execute(array($assignment_id, (int)$player_id));
                }
                
                $pdo->commit();
                $success_msg = "Evaluacion asignada correctamente a " . count($player_ids) . " jugadores";
                
            } elseif ($_POST['action'] === 'complete_assignment') {
                $assignment_player_id = (int)$_POST['assignment_player_id'];
                $valor = (float)$_POST['valor'];
                $comentario = isset($_POST['comentario']) ? $_POST['comentario'] : '';
                
                $pdo->beginTransaction();
                
                $stmt = $pdo->prepare("UPDATE evaluation_assignment_players SET estado='completado', fecha_completado=NOW(), resultado_valor=?, comentario_coach=? WHERE id=?");
                $stmt->execute(array($valor, $comentario, $assignment_player_id));
                
                $stmt = $pdo->prepare("SELECT assignment_id, player_id FROM evaluation_assignment_players WHERE id=?");
                $stmt->execute(array($assignment_player_id));
                $data = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $stmt_hist = $pdo->prepare("INSERT INTO evaluation_history (player_id, type_id, assignment_id, valor, fecha) SELECT player_id, type_id, ?, ?, NOW() FROM evaluation_assignments WHERE id=?");
                $stmt_hist->execute(array($data['assignment_id'], $valor, $data['assignment_id']));
                
                $pdo->commit();
                echo json_encode(array('success' => true));
                exit;
                
            } elseif ($_POST['action'] === 'cancel_assignment') {
                $assignment_id = (int)$_POST['assignment_id'];
                $stmt = $pdo->prepare("UPDATE evaluation_assignments SET estado='cancelada' WHERE id=?");
                $stmt->execute(array($assignment_id));
                $success_msg = "Asignacion cancelada";
                
            } elseif ($_POST['action'] === 'bulk_cancel') {
                $ids = isset($_POST['selected_ids']) ? $_POST['selected_ids'] : array();
                if (empty($ids)) throw new Exception("Selecciona al menos una asignacion");
                
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $pdo->prepare("UPDATE evaluation_assignments SET estado='cancelada' WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $success_msg = count($ids) . " asignaciones canceladas";
            }
        } catch(Exception $e) {
            if($pdo->inTransaction()) $pdo->rollBack();
            $error_msg = "Error: " . $e->getMessage();
        }
    }

    // API
    if (isset($_GET['api'])) {
        header('Content-Type: application/json; charset=utf-8');
        
        if ($_GET['api'] === 'assignment_detail') {
            $assignment_id = (int)$_GET['id'];
            
            $stmt = $pdo->prepare("
                SELECT ea.*, et.nombre as tipo_nombre, u.nombre as coach_nombre,
                       COUNT(eap.id) as total_players,
                       SUM(CASE WHEN eap.estado='completado' THEN 1 ELSE 0 END) as completados
                FROM evaluation_assignments ea
                JOIN evaluation_types et ON ea.type_id = et.id
                JOIN users u ON ea.coach_id = u.id
                LEFT JOIN evaluation_assignment_players eap ON ea.id = eap.assignment_id
                WHERE ea.id = ?
                GROUP BY ea.id
            ");
            $stmt->execute(array($assignment_id));
            $assignment = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $stmt = $pdo->prepare("
                SELECT eap.*, u.nombre, u.apellido,
                       TIMESTAMPDIFF(HOUR, eap.fecha_asignado, eap.fecha_completado) as horas_tardanza
                FROM evaluation_assignment_players eap
                JOIN users u ON eap.player_id = u.id
                WHERE eap.assignment_id = ?
                ORDER BY 
                    CASE eap.estado 
                        WHEN 'completado' THEN 1 
                        WHEN 'pendiente' THEN 2 
                        WHEN 'vencido' THEN 3 
                    END,
                    u.apellido
            ");
            $stmt->execute(array($assignment_id));
            $players = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode(array('success' => true, 'assignment' => $assignment, 'players' => $players), JSON_UNESCAPED_UNICODE);
            exit;
            
        } elseif ($_GET['api'] === 'players_with_status') {
            $search = isset($_GET['search']) ? $_GET['search'] : '';
            
            $sql = "
                SELECT u.id, u.nombre, u.apellido,
                       COUNT(eap.id) as total_evals,
                       SUM(CASE WHEN eap.estado='completado' THEN 1 ELSE 0 END) as completados,
                       SUM(CASE WHEN eap.estado='pendiente' THEN 1 ELSE 0 END) as pendientes,
                       SUM(CASE WHEN eap.estado='vencido' THEN 1 ELSE 0 END) as vencidos
                FROM users u
                LEFT JOIN evaluation_assignment_players eap ON u.id = eap.player_id
                WHERE u.role='player' AND u.activo=1
            ";
            
            if (!empty($search)) {
                $sql .= " AND (u.nombre LIKE '%" . $search . "%' OR u.apellido LIKE '%" . $search . "%')";
            }
            
            $sql .= " GROUP BY u.id ORDER BY u.apellido";
            
            $stmt = $pdo->query($sql);
            $players = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode(array('success' => true, 'players' => $players), JSON_UNESCAPED_UNICODE);
            exit;
            
        } elseif ($_GET['api'] === 'export_excel') {
            header('Content-Type: application/vnd.ms-excel; charset=utf-8');
            header('Content-Disposition: attachment; filename="evaluaciones_' . date('Y-m-d') . '.xls"');
            
            echo "Jugador\tTipo\tTitulo\tEstado\tValor\tFecha Completado\n";
            
            $stmt = $pdo->query("
                SELECT u.nombre, u.apellido, et.nombre as tipo, ea.titulo, eap.estado, eap.resultado_valor, eap.fecha_completado
                FROM evaluation_assignment_players eap
                JOIN evaluation_assignments ea ON eap.assignment_id = ea.id
                JOIN evaluation_types et ON ea.type_id = et.id
                JOIN users u ON eap.player_id = u.id
                ORDER BY eap.fecha_completado DESC
            ");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach($rows as $row) {
                echo $row['nombre'] . ' ' . $row['apellido'] . "\t";
                echo $row['tipo'] . "\t";
                echo $row['titulo'] . "\t";
                echo $row['estado'] . "\t";
                echo $row['resultado_valor'] . "\t";
                echo $row['fecha_completado'] . "\n";
            }
            exit;
        }
    }

} catch(Exception $e) {
    $error_msg = $e->getMessage();
    $asignaciones = array();
    $tipos_eval = array();
    $jugadores = array();
    $total_completados = 0;
    $total_pendientes = 0;
    $estadisticas_coach = array();
    $grafico_tipos = array();
}

$success_msg = isset($_GET['msg']) ? $_GET['msg'] : (isset($success_msg) ? $success_msg : '');
$error_msg = isset($error_msg) ? $error_msg : '';
?>
<?php
$page_title = 'Evaluaciones';
$current_file = 'evaluaciones';
include 'includes/header.php';
?>
<style>

        
        

        
        .page-header {
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .page-title {
            font-size: 28px;
            color: white;
            font-weight: 700;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
            font-size: 14px;
        }
        .btn-primary {
            background: #38a169;
            color: white;
        }
        .btn-primary:hover { background: #2f855a; transform: translateY(-2px); }
        .btn-view { background: #ebf8ff; color: #3182ce; }
        .btn-view:hover { background: #bee3f8; }
        .btn-danger { background: #fff5f5; color: #e53e3e; }
        .btn-danger:hover { background: #fed7d7; }
        .btn-success { background: #38a169; color: white; }
        .btn-success:hover { background: #2f855a; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-warning:hover { background: #d97706; }
        
        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .alert-warning { background: #fffbeb; color: #975a16; border: 1px solid #fcd34d; }
        
        /* Metrics */
        .metrics {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .metric {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            transition: all 0.3s;
            border-top: 3px solid;
            cursor: pointer;
        }
        .metric:hover { transform: translateY(-5px); box-shadow: 0 8px 30px rgba(0,0,0,0.12); }
        .metric:nth-child(1) { border-top-color: #1e3c72; }
        .metric:nth-child(2) { border-top-color: #38a169; }
        .metric:nth-child(3) { border-top-color: #dd6b20; }
        .metric:nth-child(4) { border-top-color: #3182ce; }
        .metric-info h3 {
            font-size: 32px;
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 4px;
        }
        .metric-info p {
            color: #718096;
            font-size: 12px;
            font-weight: 500;
        }
        .metric-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }
        .metric-icon.blue { background: #ebf4ff; color: #1e3c72; }
        .metric-icon.green { background: #f0fff4; color: #38a169; }
        .metric-icon.orange { background: #fffaf0; color: #dd6b20; }
        .metric-icon.red { background: #e6fffa; color: #3182ce; }
        
        /* Cards */
        .card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 24px;
        }
        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
            padding-bottom: 12px;
            border-bottom: 2px solid #e2e8f0;
            flex-wrap: wrap;
            gap: 10px;
        }
        .card-title {
            font-size: 16px;
            font-weight: 700;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .card-title i { color: #1e3c72; }
        
        /* Filters */
        .filters-bar {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 12px;
        }
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        .filter-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #4a5568;
            margin-bottom: 6px;
        }
        .filter-group select, .filter-group input {
            width: 100%;
            padding: 8px 12px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 13px;
        }
        
        /* Forms */
        .form-group { margin-bottom: 20px; }
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
            color: #4a5568;
        }
        .form-control, .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
        }
        .form-control:focus, .form-select:focus {
            border-color: #1e3c72;
            outline: none;
        }
        .search-box {
            position: relative;
            margin-bottom: 15px;
        }
        .search-box input {
            width: 100%;
            padding: 12px 15px 12px 40px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
        }
        .search-box i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #718096;
        }
        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
            max-height: 300px;
            overflow-y: auto;
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
        }
        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px;
            border-radius: 6px;
        }
        .checkbox-item:hover { background: #f8fafc; }
        .checkbox-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .modal.active { display: flex; }
        .modal-content {
            background: white;
            border-radius: 16px;
            width: 100%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 60px rgba(0,0,0,0.3);
        }
        .modal-header {
            padding: 24px;
            border-bottom: 2px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-title { font-size: 20px; font-weight: 700; color: #1a202c; }
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #718096;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }
        .modal-close:hover { background: #e2e8f0; color: #e53e3e; }
        .modal-body { padding: 24px; }
        
        /* Player List */
        .player-list-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            margin-bottom: 8px;
        }
        .player-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-green { background: #d1fae5; color: #22543d; }
        .badge-yellow { background: #fef3c7; color: #975a16; }
        .badge-red { background: #fee2e2; color: #c53030; }
        
        .btn-submit {
            width: 100%;
            padding: 14px;
            background: #1e3c72;
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 700;
            cursor: pointer;
            font-size: 15px;
            margin-top: 10px;
        }
        .btn-submit:hover { background: #162e5a; }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #718096;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.3;
        }
        
        /* Table Styles */
        .table-container {
            overflow-x: auto;
            margin-top: 20px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        th {
            background: #f8fafc;
            font-weight: 700;
            color: #4a5568;
            font-size: 12px;
            text-transform: uppercase;
            cursor: pointer;
        }
        th:hover { background: #e2e8f0; }
        tr:hover { background: #f8fafc; }
        
        /* Chart Container */
        .chart-container {
            position: relative;
            height: 300px;
            margin: 20px 0;
        }
        
        /* Bulk Actions */
        .bulk-actions {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
            align-items: center;
        }
        .bulk-actions input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        /* Rating Badge */
        .rating-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
        }
        .rating-excellent { background: #d1fae5; color: #22543d; }
        .rating-good { background: #dbeafe; color: #1e40af; }
        .rating-regular { background: #fef3c7; color: #975a16; }
        .rating-poor { background: #fee2e2; color: #c53030; }
        
        /* Notification Badge */
        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #ef4444;
            color: white;
            font-size: 10px;
            padding: 2px 6px;
            border-radius: 10px;
            font-weight: 700;
        }
        
        /* Responsive Mobile */
        @media(max-width: 1024px) {
            .metrics { grid-template-columns: 1fr; }
            .page-header { flex-direction: column; align-items: flex-start; }
            .btn { width: 100%; justify-content: center; }
            .filters-bar { flex-direction: column; }
            .filter-group { min-width: 100%; }
            table { font-size: 12px; }
            th, td { padding: 8px; }
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-clipboard-check"></i> Evaluaciones Tecnicas</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button class="btn btn-success" onclick="exportToExcel()">
                    <i class="fas fa-file-excel"></i> Exportar Excel
                </button>
                <button class="btn btn-primary" onclick="openNewAssignmentModal()">
                    <i class="fas fa-plus"></i> Nueva Asignacion
                </button>
            </div>
        </div>

        <?php if(isset($error_msg) && $error_msg): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>
        
        <?php if($success_msg): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>

        <!-- METRICS -->
        <div class="metrics">
            <div class="metric" onclick="showActiveAssignments()">
                <div class="metric-info">
                    <h3><?php echo count($asignaciones); ?></h3>
                    <p>Asignaciones Activas</p>
                </div>
                <div class="metric-icon blue"><i class="fas fa-list"></i></div>
            </div>
            
            <div class="metric" onclick="showCompletedAssignments()">
                <div class="metric-info">
                    <h3><?php echo $total_completados; ?></h3>
                    <p>Completadas</p>
                </div>
                <div class="metric-icon green"><i class="fas fa-check-circle"></i></div>
            </div>
            
            <div class="metric" onclick="showPendingAssignments()">
                <div class="metric-info">
                    <h3><?php echo $total_pendientes; ?></h3>
                    <p>Pendientes</p>
                </div>
                <div class="metric-icon orange"><i class="fas fa-clock"></i></div>
            </div>
            
            <div class="metric" onclick="showExamTypes()">
                <div class="metric-info">
                    <h3><?php echo count($tipos_eval); ?></h3>
                    <p>Tipos de Examenes</p>
                </div>
                <div class="metric-icon red"><i class="fas fa-vial"></i></div>
            </div>
        </div>

        <!-- COACH STATS -->
        <?php if(!empty($estadisticas_coach)): ?>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title"><i class="fas fa-chart-bar"></i> Mis Estadisticas</h2>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                <div style="text-align: center; padding: 16px; background: #f8fafc; border-radius: 12px;">
                    <div style="font-size: 28px; font-weight: 700; color: #1e3c72; margin-bottom: 4px;">
                        <?php echo $estadisticas_coach['total_asignaciones']; ?>
                    </div>
                    <div style="font-size: 12px; color: #718096;">Total Asignaciones</div>
                </div>
                <div style="text-align: center; padding: 16px; background: #f8fafc; border-radius: 12px;">
                    <div style="font-size: 28px; font-weight: 700; color: #38a169; margin-bottom: 4px;">
                        <?php echo round($estadisticas_coach['avg_horas_respuesta'] ?? 0, 1); ?>h
                    </div>
                    <div style="font-size: 12px; color: #718096;">Tiempo Promedio Respuesta</div>
                </div>
                <div style="text-align: center; padding: 16px; background: #f8fafc; border-radius: 12px;">
                    <div style="font-size: 28px; font-weight: 700; color: #dd6b20; margin-bottom: 4px;">
                        <?php echo $estadisticas_coach['jugadores_evaluados']; ?>
                    </div>
                    <div style="font-size: 12px; color: #718096;">Jugadores Evaluados</div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- CHART -->
        <?php if(!empty($grafico_tipos)): ?>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title"><i class="fas fa-chart-pie"></i> Evaluaciones por Tipo</h2>
            </div>
            <div class="chart-container">
                <canvas id="evalChart"></canvas>
            </div>
        </div>
        <?php endif; ?>

        <!-- FILTERS -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title"><i class="fas fa-filter"></i> Filtros</h2>
            </div>
            <form method="GET" action="" class="filters-bar">
                <div class="filter-group">
                    <label>Tipo de Evaluacion</label>
                    <select name="filtro_tipo" onchange="this.form.submit()">
                        <option value="">Todos los tipos</option>
                        <?php foreach($tipos_eval as $t): ?>
                        <option value="<?php echo $t['id']; ?>" <?php echo (isset($_GET['filtro_tipo']) && $_GET['filtro_tipo'] == $t['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($t['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Buscar</label>
                    <input type="text" name="busqueda" placeholder="Buscar por titulo o tipo..." value="<?php echo isset($_GET['busqueda']) ? htmlspecialchars($_GET['busqueda'], ENT_QUOTES, 'UTF-8') : ''; ?>" onkeyup="if(event.key==='Enter') this.form.submit()">
                </div>
                <div class="filter-group" style="display: flex; align-items: flex-end;">
                    <button type="submit" class="btn btn-primary" style="flex: 1;">
                        <i class="fas fa-search"></i> Aplicar Filtros
                    </button>
                </div>
            </form>
        </div>

        <!-- BULK ACTIONS -->
        <form method="POST" id="bulkActionForm">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title"><i class="fas fa-list"></i> Asignaciones Activas</h2>
                    <div class="bulk-actions">
                        <input type="checkbox" id="selectAll" onchange="toggleSelectAll()">
                        <label for="selectAll" style="font-weight: 600; cursor: pointer;">Seleccionar todas</label>
                        <button type="button" class="btn btn-danger" onclick="bulkCancel()" style="padding: 6px 12px; font-size: 12px;">
                            <i class="fas fa-times"></i> Cancelar Seleccionadas
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <?php if(empty($asignaciones)): ?>
                    <div class="empty-state">
                        <i class="fas fa-list"></i>
                        <p>No hay asignaciones activas</p>
                        <button type="button" class="btn btn-primary" onclick="openNewAssignmentModal()" style="margin-top: 20px;">
                            <i class="fas fa-plus"></i> Crear Primera Asignacion
                        </button>
                    </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width: 40px;"><input type="checkbox" id="headerCheckbox" onchange="toggleAllCheckboxes()"></th>
                                        <th onclick="sortTable('titulo')">Titulo <i class="fas fa-sort"></i></th>
                                        <th onclick="sortTable('tipo')">Tipo <i class="fas fa-sort"></i></th>
                                        <th onclick="sortTable('fecha_limite')">Vence <i class="fas fa-sort"></i></th>
                                        <th>Progreso</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($asignaciones as $a): 
                                        $porcentaje = $a['total_players'] > 0 ? round(($a['completados'] / $a['total_players']) * 100) : 0;
                                        $vence_pronto = strtotime($a['fecha_limite']) < (time() + 86400); // Menos de 24h
                                    ?>
                                    <tr>
                                        <td><input type="checkbox" name="selected_ids[]" value="<?php echo $a['id']; ?>" class="row-checkbox"></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($a['titulo'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                            <?php if($vence_pronto): ?>
                                            <span style="display: inline-flex; align-items: center; gap: 4px; font-size: 11px; color: #e53e3e; margin-left: 8px;">
                                                <i class="fas fa-exclamation-triangle"></i> Vence pronto
                                            </span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($a['tipo_nombre'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($a['fecha_limite'])); ?></td>
                                        <td>
                                            <div style="background: #e2e8f0; height: 8px; border-radius: 4px; overflow: hidden; width: 100px;">
                                                <div style="background: <?php echo $porcentaje >= 80 ? '#38a169' : ($porcentaje >= 50 ? '#f59e0b' : '#e53e3e'); ?>; height: 100%; width: <?php echo $porcentaje; ?>%; transition: width 0.3s;"></div>
                                            </div>
                                            <div style="font-size: 11px; color: #718096; margin-top: 4px;">
                                                <?php echo $a['completados']; ?> de <?php echo $a['total_players']; ?> (<?php echo $porcentaje; ?>%)
                                            </div>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-view" onclick="viewAssignmentDetail(<?php echo $a['id']; ?>)" style="padding: 6px 10px; font-size: 12px;">
                                                <i class="fas fa-eye"></i> Ver
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    
<!-- Modal Nueva Evaluación -->
<div id="modalNuevaEvaluacion" class="modal">
  <div class="modal-content" style="max-width:500px;">
    <div class="modal-header">
      <h3><i class="fas fa-plus-circle"></i> Nueva Evaluación</h3>
      <button class="modal-close" onclick="closeModal('modalNuevaEvaluacion')">&times;</button>
    </div>
    <div class="modal-body" style="padding:24px;">
      <form method="POST">
        <input type="hidden" name="action" value="crear_asignacion">
        <div class="form-group">
          <label class="form-label">Título</label>
          <input type="text" name="titulo" class="form-control" required placeholder="Ej: Evaluación mensual">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Tipo de evaluación</label>
            <select name="type_id" class="form-select" required>
              <option value="">Seleccionar...</option>
              <?php
              try {
                $tipos = $pdo->query("SELECT id, nombre FROM evaluation_types WHERE activo=1 ORDER BY nombre");
                while ($t = $tipos->fetch(PDO::FETCH_ASSOC)) {
                  echo '<option value="'.$t['id'].'">'.htmlspecialchars($t['nombre'], ENT_QUOTES, 'UTF-8').'</option>';
                }
              } catch(Exception $e) {}
              ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Fecha límite</label>
            <input type="date" name="fecha_limite" class="form-control">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Instrucciones</label>
          <textarea name="instrucciones" class="form-control" rows="3" placeholder="Instrucciones para los evaluadores..."></textarea>
        </div>
        <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px;">
          <button type="button" class="btn btn-outline" onclick="closeModal('modalNuevaEvaluacion')">Cancelar</button>
          <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Crear</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Detalle Evaluación -->
<div id="modalDetalle" class="modal">
  <div class="modal-content" style="max-width:500px;">
    <div class="modal-header">
      <h3><i class="fas fa-clipboard-check"></i> Detalle de Evaluación</h3>
      <button class="modal-close" onclick="closeModal('modalDetalle')">&times;</button>
    </div>
    <div class="modal-body" id="detalleBody" style="padding:24px;text-align:center;color:#64748b;">
      Cargando...
    </div>
  </div>
</div>

<script>
function exportToExcel() { showToast('Exportando a Excel...', 'info'); }
function openNewAssignmentModal() { openModal('modalNuevaEvaluacion'); }
function showActiveAssignments() {
  document.querySelectorAll('#tabla-asignaciones tbody tr').forEach(function(r) {
    r.style.display = r.cells[3] && r.cells[3].textContent.trim() === 'activa' ? '' : 'none';
  });
  showToast('Mostrando activas', 'info');
}
function showCompletedAssignments() {
  document.querySelectorAll('#tabla-asignaciones tbody tr').forEach(function(r) {
    r.style.display = r.cells[3] && r.cells[3].textContent.trim() === 'completada' ? '' : 'none';
  });
  showToast('Mostrando completadas', 'info');
}
function showPendingAssignments() {
  showToast('Mostrando pendientes', 'info');
}
function showExamTypes() {
  showToast('Mostrando tipos de examen', 'info');
}
function bulkCancel() {
  if (confirm('¿Cancelar todas las evaluaciones activas?')) {
    document.getElementById('bulkCancelForm').submit();
  }
}
var sortDir = {};
function sortTable(col) {
  var t = document.querySelector('#tabla-asignaciones tbody');
  if (!t) return;
  var dir = sortDir[col] === 'asc' ? 'desc' : 'asc';
  sortDir[col] = dir;
  var rows = Array.from(t.querySelectorAll('tr'));
  rows.sort(function(a, b) {
    var va = a.cells[col === 'titulo' ? 0 : col === 'tipo' ? 1 : 2].textContent.trim();
    var vb = b.cells[col === 'titulo' ? 0 : col === 'tipo' ? 1 : 2].textContent.trim();
    if (col === 'fecha_limite') { va = new Date(va); vb = new Date(vb); }
    return dir === 'asc' ? (va > vb ? 1 : -1) : (va < vb ? 1 : -1);
  });
  rows.forEach(function(r) { t.appendChild(r); });
  showToast('Ordenado por ' + col, 'info');
}
function viewAssignmentDetail(id) {
  var b = document.getElementById('detalleBody');
  b.innerHTML = '<i class="fas fa-spinner fa-spin" style="font-size:32px;color:#3b82f6;"></i><p style="margin-top:12px;">Cargando detalle...</p>';
  openModal('modalDetalle');
  fetch('?ajax=detail&id=' + id).then(function(r) { return r.json(); }).then(function(d) {
    if (d.error) { b.innerHTML = '<p style="color:#ef4444;">' + d.error + '</p>'; return; }
    b.innerHTML = '<div style="text-align:left;">' +
      '<h4 style="color:#0f172a;margin-bottom:8px;">' + d.titulo + '</h4>' +
      '<p style="color:#64748b;font-size:13px;margin-bottom:16px;">' + (d.instrucciones || 'Sin instrucciones') + '</p>' +
      '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px;">' +
      '<div style="background:#f8fafc;border-radius:10px;padding:12px;text-align:center;"><div style="font-size:20px;font-weight:700;color:#0f172a;">' + d.total_jugadores + '</div><div style="font-size:11px;color:#64748b;">Jugadores</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:12px;text-align:center;"><div style="font-size:20px;font-weight:700;color:#22c55e;">' + d.completados + '</div><div style="font-size:11px;color:#64748b;">Completados</div></div>' +
      '</div>' +
      '<p style="color:#64748b;font-size:12px;">Fecha límite: ' + (d.fecha_limite || 'Sin fecha') + '</p>' +
      '</div>';
  }).catch(function() { b.innerHTML = '<p style="color:#ef4444;">Error al cargar detalle</p>'; });
}
</script>
<?php include 'includes/footer.php'; ?>
