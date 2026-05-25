<?php
// FORZAR UTF-8 - PARA EVITAR SIMBOLOS RAROS
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$coach_name = $_SESSION['user_name'] ?? 'Entrenador';

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    // 1. Estadisticas por categoria
    $stmt = $pdo->query("SELECT dt.tipo, COUNT(da.id) as total FROM diet_templates dt LEFT JOIN diet_assignments da ON dt.id=da.template_id AND da.estado='activa' GROUP BY dt.tipo");
    $stats = [];
    foreach($stmt->fetchAll() as $r) $stats[$r['tipo']] = $r['total'];
    
    // 2. Total activos
    $stmt = $pdo->query("SELECT COUNT(*) FROM diet_assignments WHERE estado='activa'");
    $total_activas = (int)$stmt->fetchColumn();
    
    // 3. Total jugadores
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role='player' AND activo=1");
    $total_jugadores = (int)$stmt->fetchColumn();
    
    $adherencia_promedio = 85; // Valor por defecto
    
    // 4. Alertas
    $alertas_criticas = [];
    $alertas_advertencia = [];
    
    $stmt = $pdo->query("SELECT da.id, u.nombre, u.apellido, DATEDIFF(da.fecha_fin, CURDATE()) as dias FROM diet_assignments da JOIN users u ON da.player_id=u.id WHERE da.estado='activa'");
    foreach($stmt->fetchAll() as $a) {
        if($a['dias'] <= 3) {
            $alertas_criticas[] = ['msg'=>'Dieta de '.$a['nombre'].' '.$a['apellido'].' vence en '.$a['dias'].' dias','id'=>$a['id']];
        } elseif($a['dias'] <= 7) {
            $alertas_advertencia[] = ['msg'=>'Dieta de '.$a['nombre'].' '.$a['apellido'].' vence en '.$a['dias'].' dias','id'=>$a['id']];
        }
    }
    
    // 5. Dietas activas (Lista principal)
    $stmt = $pdo->query("SELECT da.id, da.dias_totales, da.peso_inicial, da.peso_actual, da.template_id, da.fecha_inicio, da.fecha_fin, DATEDIFF(da.fecha_fin, CURDATE()) as dias_restantes, u.nombre, u.apellido, dt.nombre as template_nombre, dt.tipo as tipo_dieta FROM diet_assignments da JOIN users u ON da.player_id=u.id JOIN diet_templates dt ON da.template_id=dt.id WHERE da.estado='activa' ORDER BY da.fecha_inicio DESC");
    $dietas_activas = $stmt->fetchAll();    
    
    // 6. TODOS LOS JUGADORES
    $stmt = $pdo->query("SELECT u.id as user_id, u.nombre, u.apellido, u.email, da.id as diet_id, da.dias_totales, da.peso_inicial, da.peso_actual, da.estado, dt.nombre as diet_nombre, dt.tipo, DATEDIFF(da.fecha_fin, CURDATE()) as dias_restantes FROM users u LEFT JOIN diet_assignments da ON u.id=da.player_id AND da.estado='activa' LEFT JOIN diet_templates dt ON da.template_id=dt.id WHERE u.role='player' AND u.activo=1 ORDER BY u.nombre");
    $todos_jugadores = $stmt->fetchAll();
    
    // Contar solicitudes pendientes para badge
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
    
} catch(Exception $e) {
    $error_msg = "Error del sistema: ".$e->getMessage();
    $dietas_activas = []; $stats = []; $total_activas = 0;
    $total_jugadores = 0; $adherencia_promedio = 0;
    $todos_jugadores = [];
    $alertas_criticas = []; $alertas_advertencia = [];
    $pendientes_count = 0;
}

// ACCIONES POST (Asignar, Peso, Finalizar)
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])) {
    try {
        if($_POST['action']==='assign') {
            $pid = (int)$_POST['player_id'];
            $tid = (int)$_POST['template_id'];
            $fi = $_POST['fecha_inicio'];
            $pi = (float)$_POST['peso_inicial'];
            
            $stmt = $pdo->prepare("SELECT duracion_dias FROM diet_templates WHERE id=?");
            $stmt->execute(array($tid));
            $dias = $stmt->fetchColumn();
            $ff = date('Y-m-d', strtotime($fi." +".$dias." days"));
            
            $stmt = $pdo->prepare("SELECT id FROM diet_assignments WHERE player_id=? AND estado='activa'");
            $stmt->execute(array($pid));
            if($stmt->fetch()) {
                $error_msg = "El jugador ya tiene una dieta activa";
            } else {
                $stmt = $pdo->prepare("INSERT INTO diet_assignments (player_id, coach_id, template_id, dias_totales, fecha_inicio, fecha_fin, peso_inicial, peso_actual, estado) VALUES (?,?,?,?,?,?,?,?,'activa')");
                $stmt->execute(array($pid, $_SESSION['user_id'], $tid, $dias, $fi, $ff, $pi, $pi));
                header("Location: dietas.php?msg=asignada"); exit;
            }
        }
        elseif($_POST['action']==='update_weight') {
            $id = (int)$_POST['assignment_id'];
            $peso = (float)$_POST['nuevo_peso'];
            $stmt = $pdo->prepare("SELECT player_id FROM diet_assignments WHERE id=?");
            $stmt->execute(array($id));
            $pid = $stmt->fetchColumn();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE diet_assignments SET peso_actual=? WHERE id=?");
            $stmt->execute(array($peso, $id));
            $stmt = $pdo->prepare("UPDATE players SET peso_actual=? WHERE user_id=?");
            $stmt->execute(array($peso, $pid));
            $pdo->commit();
            header("Location: dietas.php?msg=peso_ok"); exit;
        }
        elseif($_POST['action']==='finish') {
            $id = (int)$_POST['assignment_id'];
            $stmt = $pdo->prepare("UPDATE diet_assignments SET estado='completada' WHERE id=?");
            $stmt->execute(array($id));
            header("Location: dietas.php?msg=finalizada"); exit;
        }
    } catch(Exception $e) { $error_msg = "Error: ".$e->getMessage(); }
}

// API para obtener detalles de dieta (JSON)
if(isset($_GET['api']) && $_GET['api']==='diet_detail') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $diet_id = (int)$_GET['id'];
        
        $stmt = $pdo->prepare("SELECT da.*, u.nombre, u.apellido, dt.nombre as template_nombre, dt.tipo, dt.calorias_objetivo, dt.proteinas_objetivo FROM diet_assignments da JOIN users u ON da.player_id=u.id JOIN diet_templates dt ON da.template_id=dt.id WHERE da.id=?");
        $stmt->execute(array($diet_id));
        $diet = $stmt->fetch();
        
        if($diet) {
            $stmt = $pdo->prepare("SELECT dmp.dia_numero, m1.nombre as desayuno, m2.nombre as almuerzo, m3.nombre as merienda, m4.nombre as cena FROM daily_meal_plans dmp LEFT JOIN meal_library m1 ON dmp.desayuno_id=m1.id LEFT JOIN meal_library m2 ON dmp.almuerzo_id=m2.id LEFT JOIN meal_library m3 ON dmp.merienda_id=m3.id LEFT JOIN meal_library m4 ON dmp.cena_id=m4.id WHERE dmp.template_id=? ORDER BY dmp.dia_numero LIMIT 7");
            $stmt->execute(array($diet['template_id']));
            $meals = $stmt->fetchAll();
            
            // Logica de semaforos
            $stmt = $pdo->prepare("SELECT dia_numero, desayuno_completado, almuerzo_completado, merienda_completado, cena_completado FROM diet_daily_log WHERE assignment_id=?");
            $stmt->execute(array($diet_id));
            $logs_raw = $stmt->fetchAll();
            $logs = array();
            foreach($logs_raw as $log) $logs[$log['dia_numero']] = $log;
            
            $meals_with_status = array();
            foreach($meals as $meal) {
                $dia = $meal['dia_numero'];
                $log = isset($logs[$dia]) ? $logs[$dia] : null;
                $total = $log ? ($log['desayuno_completado']+$log['almuerzo_completado']+$log['merienda_completado']+$log['cena_completado']) : 0;
                $pct = round(($total/4)*100);
                $meal['status'] = $pct>=75?'ok':($pct>=40?'warn':'fail');
                $meal['percentage'] = $pct;
                $meals_with_status[] = $meal;
            }
            
            echo json_encode(array('success'=>true, 'diet'=>$diet, 'meals'=>$meals_with_status), JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(array('success'=>false, 'error'=>'Dieta no encontrada'));
        }
    } catch(Exception $e) {
        echo json_encode(array('success'=>false, 'error'=>$e->getMessage()));
    }
    exit;
}

$success_msg = isset($_GET['msg']) ? $_GET['msg'] : '';
?>
<?php
$page_title = 'Dietas';
$current_file = 'dietas';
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
        .btn-primary { background: #38a169; color: white; }
        .btn-primary:hover { background: #2f855a; transform: translateY(-2px); }
        .btn-pdf { background: #dc2626; color: white; }
        .btn-pdf:hover { background: #b91c1c; transform: translateY(-2px); }
        .btn-sm { padding: 8px 12px; border-radius: 8px; border: none; font-size: 11px; font-weight: 600; cursor: pointer; }
        .btn-view { background: #ebf8ff; color: #3182ce; }
        .btn-view:hover { background: #bee3f8; }
        .btn-cal { background: #dbeafe; color: #1e40af; }
        .btn-cal:hover { background: #bfdbfe; }
        
        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        
        /* Metrics */
        .metrics {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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
            text-align: center;
        }
        .metric:hover { transform: translateY(-5px); box-shadow: 0 8px 30px rgba(0,0,0,0.12); }
        .metric:nth-child(1) { border-top-color: #1e3c72; }
        .metric:nth-child(2) { border-top-color: #38a169; }
        .metric:nth-child(3) { border-top-color: #dd6b20; }
        .metric:nth-child(4) { border-top-color: #3182ce; }
        .metric-val { font-size: 32px; font-weight: 700; color: #1a202c; margin-bottom: 4px; }
        .metric-lbl { color: #718096; font-size: 12px; font-weight: 500; }
        
        /* Alerts Box */
        .alerts-box {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 24px;
        }
        .alerts-box h4 {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 15px;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .alert-item {
            padding: 12px;
            margin: 8px 0;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .alert-item:hover { transform: translateX(4px); }
        .alert-critical { background: #fee2e2; border-left: 4px solid #ef4444; color: #991b1b; }
        .alert-warning { background: #fef3c7; border-left: 4px solid #f59e0b; color: #92400e; }
        .alert-icon {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }
        .alert-critical .alert-icon { background: #ef4444; color: white; }
        .alert-warning .alert-icon { background: #f59e0b; color: white; }
        .alert-text { flex: 1; font-size: 13px; }
        
        /* Categories */
        .cats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .cat {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            display: flex;
            align-items: center;
            gap: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.3s;
        }
        .cat:hover { transform: translateY(-5px); box-shadow: 0 8px 30px rgba(0,0,0,0.12); }
        .cat.f:hover { border-color: #3b82f6; }
        .cat.p:hover { border-color: #f59e0b; }
        .cat.b:hover { border-color: #ef4444; }
        .cat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }
        .cat.f .cat-icon { background: #eff6ff; color: #3b82f6; }
        .cat.p .cat-icon { background: #fffbeb; color: #f59e0b; }
        .cat.b .cat-icon { background: #fef2f2; color: #ef4444; }
        .cat-info h3 { font-size: 16px; font-weight: 700; margin-bottom: 2px; color: #1a202c; }
        .cat-info p { font-size: 12px; color: #718096; }
        .cat-stat { margin-left: auto; text-align: right; }
        .cat-stat .num { font-size: 24px; font-weight: 800; color: #1e3c72; }
        .cat-stat .lbl { font-size: 10px; color: #718096; text-transform: uppercase; }
        
        /* List & Students */
        .list {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 24px;
        }
        .section-title {
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e2e8f0;
            color: #1a202c;
        }
        .student {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            margin-bottom: 12px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .student:hover { border-color: #1e3c72; background: #f8fafc; }
        .student-left { display: flex; align-items: center; gap: 15px; }
        .student-avatar {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }
        .student-name { font-weight: 700; color: #1a202c; }
        .student-meta { font-size: 12px; color: #718096; margin-top: 2px; }
        .badge { padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 10px; text-transform: uppercase; }
        .badge-f { background: #dbeafe; color: #1e40af; }
        .badge-p { background: #fef3c7; color: #92400e; }
        .badge-b { background: #fee2e2; color: #991b1b; }
        .student-right { display: flex; gap: 8px; }
        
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
            font-size: 28px;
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
        
        .type-sel { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        .type-opt {
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 16px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        .type-opt:hover { border-color: #1e3c72; }
        .type-opt.selected { border-color: #1e3c72; background: #ebf4ff; }
        .type-opt i { font-size: 24px; display: block; margin-bottom: 8px; color: #1e3c72; }
        
        .days-sel { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        .day-opt {
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            text-align: center;
            cursor: pointer;
            font-weight: 700;
            transition: all 0.2s;
        }
        .day-opt:hover { border-color: #1e3c72; }
        .day-opt.selected { background: #1e3c72; color: white; border-color: #1e3c72; }
        
        .player-list { max-height: 500px; overflow-y: auto; }
        .player-item {
            padding: 16px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .player-item:hover { background: #f8fafc; border-color: #1e3c72; }
        .player-left { display: flex; align-items: center; gap: 12px; }
        .player-avatar {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }
        .player-name { font-weight: 600; font-size: 14px; color: #1a202c; }
        .player-email { font-size: 12px; color: #718096; }
        
        /* Diet Detail */
        .diet-detail-box {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            margin-top: 15px;
        }
        .diet-detail-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e2e8f0;
        }
        .diet-detail-title { font-size: 18px; font-weight: 700; color: #1a202c; }
        .diet-detail-info {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        .diet-info-item {
            background: #ffffff;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        .diet-info-val { font-size: 24px; font-weight: 800; color: #1e3c72; }
        .diet-info-label { font-size: 11px; color: #718096; text-transform: uppercase; margin-top: 5px; }
        .diet-meals { margin-top: 20px; }
        .diet-meals h4 { font-size: 16px; font-weight: 700; margin-bottom: 15px; color: #1a202c; }
        .meal-day {
            background: #ffffff;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 10px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border-left: 4px solid #e2e8f0;
        }
        .meal-day.status-ok { border-left-color: #38a169; }
        .meal-day.status-warn { border-left-color: #f59e0b; }
        .meal-day.status-fail { border-left-color: #ef4444; }
        .meal-day-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding-bottom: 8px;
            border-bottom: 1px solid #e2e8f0;
        }
        .meal-day-title { font-weight: 700; color: #1e3c72; font-size: 14px; display: flex; align-items: center; gap: 8px; }
        .meal-status-badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
        }
        .status-ok .meal-status-badge { background: #d1fae5; color: #22543d; }
        .status-warn .meal-status-badge { background: #fef3c7; color: #975a16; }
        .status-fail .meal-status-badge { background: #fee2e2; color: #c53030; }
        .meal-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #e2e8f0;
            font-size: 13px;
        }
        .meal-item:last-child { border-bottom: none; }
        
        /* Calendar */
        .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 8px; margin-top: 15px; }
        .cal-h { text-align: center; font-weight: 700; font-size: 11px; color: #718096; padding: 8px; }
        .cal-d {
            aspect-ratio: 1;
            border-radius: 10px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            border: 2px solid #e2e8f0;
            font-weight: 600;
            transition: all 0.2s;
        }
        .cal-d:hover { transform: scale(1.05); }
        .cal-ok { background: #d1fae5; border-color: #38a169; color: #22543d; }
        .cal-warn { background: #fef3c7; border-color: #f59e0b; color: #975a16; }
        .cal-no { background: #f1f5f9; border-color: #e2e8f0; color: #718096; }
        .cal-n { font-size: 14px; }
        .cal-p { font-size: 10px; opacity: 0.8; }
        
        /* Reports Grid */
        .reports-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; }
        .report-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
            text-decoration: none;
            color: #1a202c;
        }
        .report-card:hover { transform: translateY(-3px); border-color: #1e3c72; }
        .report-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin: 0 auto 12px;
            color: white;
        }
        .report-icon.red { background: #dc2626; }
        .report-icon.blue { background: #2563eb; }
        .report-icon.green { background: #10b981; }
        .report-icon.orange { background: #f59e0b; }
        .report-title { font-weight: 700; margin-bottom: 6px; font-size: 14px; }
        .report-desc { font-size: 11px; color: #718096; }
        
        /* Utils */
        .empty { text-align: center; padding: 40px; color: #718096; }
        .empty i { font-size: 48px; margin-bottom: 15px; opacity: 0.3; }
        .loading { text-align: center; padding: 20px; }
        .loading i { font-size: 32px; color: #1e3c72; animation: spin 1s linear infinite; }
        @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
        
        /* Day Detail Modal */
        .day-detail-modal { padding: 20px; }
        .day-detail-header { text-align: center; margin-bottom: 20px; }
        .day-detail-circle {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            font-weight: 800;
            margin: 0 auto;
            color: white;
        }
        .day-detail-meals { background: #f8fafc; padding: 15px; border-radius: 12px; }
        .day-detail-meal {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px;
            background: #ffffff;
            border-radius: 8px;
            margin-bottom: 8px;
        }
        
        /* Responsive Mobile */
        @media(max-width: 1024px) {
            .metrics, .cats { grid-template-columns: 1fr; }
            .student { flex-direction: column; align-items: flex-start; }
            .student-right { width: 100%; margin-top: 10px; }
            .form-row { grid-template-columns: 1fr; }
            .btn-group { flex-direction: column; }
            .btn { width: 100%; justify-content: center; }
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-apple-alt"></i> Gestion de Dietas</h2>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button class="btn btn-pdf" onclick="openModal('modalReports')"><i class="fas fa-file-pdf"></i> Reportes PDF</button>
                <button class="btn btn-primary" onclick="openModal('modalAssign')"><i class="fas fa-plus"></i> Asignar Dieta</button>
            </div>
        </div>

        <?php if(isset($error_msg) && $error_msg): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>
        
        <?php if($success_msg==='asignada'): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            Dieta asignada correctamente
        </div>
        <?php endif; ?>
        <?php if($success_msg==='peso_ok'): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            Peso registrado
        </div>
        <?php endif; ?>
        <?php if($success_msg==='finalizada'): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            Dieta finalizada
        </div>
        <?php endif; ?>

        <!-- METRICS -->
        <div class="metrics">
            <div class="metric" onclick="showAllPlayers()">
                <div class="metric-val"><?php echo $total_jugadores; ?></div>
                <div class="metric-lbl">Jugadores</div>
            </div>
            <div class="metric">
                <div class="metric-val"><?php echo $total_activas; ?></div>
                <div class="metric-lbl">Activas</div>
            </div>
            <div class="metric">
                <div class="metric-val"><?php echo $adherencia_promedio; ?>%</div>
                <div class="metric-lbl">Adherencia</div>
            </div>
            <div class="metric" onclick="showAlerts()">
                <div class="metric-val" style="color:<?php echo count($alertas_criticas)>0?'#ef4444':(count($alertas_advertencia)>0?'#f59e0b':'#10b981'); ?>">
                    <?php echo count($alertas_criticas)+count($alertas_advertencia); ?>
                </div>
                <div class="metric-lbl">Alertas</div>
            </div>
        </div>

        <?php if(count($alertas_criticas)>0 || count($alertas_advertencia)>0): ?>
        <div class="alerts-box">
            <h4><i class="fas fa-exclamation-triangle" style="color:<?php echo count($alertas_criticas)>0?'#ef4444':'#f59e0b'; ?>"></i> Alertas</h4>
            <?php foreach($alertas_criticas as $a): ?>
            <div class="alert-item alert-critical" onclick="showPlayerDiet(<?php echo $a['id']; ?>)">
                <div class="alert-icon"><i class="fas fa-exclamation"></i></div>
                <div class="alert-text"><?php echo htmlspecialchars($a['msg'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <?php endforeach; ?>
            <?php foreach($alertas_advertencia as $a): ?>
            <div class="alert-item alert-warning" onclick="showPlayerDiet(<?php echo $a['id']; ?>)">
                <div class="alert-icon"><i class="fas fa-exclamation"></i></div>
                <div class="alert-text"><?php echo htmlspecialchars($a['msg'], ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- CATEGORIES -->
        <div class="cats">
            <div class="cat f" onclick="showCategory('fuerza')">
                <div class="cat-icon"><i class="fas fa-dumbbell"></i></div>
                <div class="cat-info">
                    <h3>Fuerza</h3>
                    <p>Alta proteina</p>
                </div>
                <div class="cat-stat">
                    <div class="num"><?php echo isset($stats['fuerza']) ? $stats['fuerza'] : 0; ?></div>
                    <div class="lbl">Activos</div>
                </div>
            </div>
            <div class="cat p" onclick="showCategory('potencia')">
                <div class="cat-icon"><i class="fas fa-bolt"></i></div>
                <div class="cat-info">
                    <h3>Potencia</h3>
                    <p>Balance energia</p>
                </div>
                <div class="cat-stat">
                    <div class="num"><?php echo isset($stats['potencia']) ? $stats['potencia'] : 0; ?></div>
                    <div class="lbl">Activos</div>
                </div>
            </div>
            <div class="cat b" onclick="showCategory('bajar_peso')">
                <div class="cat-icon"><i class="fas fa-fire"></i></div>
                <div class="cat-info">
                    <h3>Bajar Peso</h3>
                    <p>Deficit calorico</p>
                </div>
                <div class="cat-stat">
                    <div class="num"><?php echo isset($stats['bajar_peso']) ? $stats['bajar_peso'] : 0; ?></div>
                    <div class="lbl">Activos</div>
                </div>
            </div>
        </div>

        <!-- LIST -->
        <div class="list">
            <div class="section-title"><i class="fas fa-running"></i> Dietas en Progreso</div>
            <?php if(empty($dietas_activas)): ?>
            <div class="empty">
                <i class="fas fa-utensils"></i>
                <p>No hay dietas activas</p>
            </div>
            <?php else: ?>
                <?php foreach($dietas_activas as $d): 
                    $bc = 'badge-'.($d['tipo_dieta']=='fuerza'?'f':($d['tipo_dieta']=='potencia'?'p':'b'));
                ?>
                <div class="student" onclick="showPlayerDiet(<?php echo $d['id']; ?>)">
                    <div class="student-left">
                        <div class="student-avatar">
                            <?php echo strtoupper(substr($d['nombre'], 0, 1).substr($d['apellido'], 0, 1)); ?>
                        </div>
                        <div>
                            <div class="student-name"><?php echo htmlspecialchars($d['nombre'], ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars($d['apellido'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="student-meta">
                                <span class="badge <?php echo $bc; ?>"><?php echo strtoupper($d['tipo_dieta']); ?></span> Â6Â¦1 
                                <?php echo $d['dias_restantes']; ?> dias
                            </div>
                        </div>
                    </div>
                    <div class="student-right" onclick="event.stopPropagation()">
                        <button class="btn-sm btn-view" onclick="openWeight(<?php echo $d['id']; ?>,<?php echo $d['peso_actual']; ?>)">Peso</button>
                        <button class="btn-sm btn-cal" onclick="showCal(<?php echo $d['id']; ?>,<?php echo $d['dias_totales']; ?>,'<?php echo htmlspecialchars($d['nombre'].' '.$d['apellido'], ENT_QUOTES, 'UTF-8'); ?>')">Calendario</button>
                        <button class="btn-sm btn-view" onclick="finishDiet(<?php echo $d['id']; ?>)">Finalizar</button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    
<!-- Modal Peso -->
<div id="modalPeso" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3><i class="fas fa-weight"></i> Registrar Peso</h3>
      <button class="modal-close" onclick="closeModal('modalPeso')">&times;</button>
    </div>
    <div class="modal-body" style="padding:24px;">
      <form method="POST" id="formPeso">
        <input type="hidden" name="action" value="actualizar_peso">
        <input type="hidden" name="diet_id" id="pesoDietId" value="">
        <div class="form-group">
          <label class="form-label">Peso actual (kg)</label>
          <input type="number" step="0.1" name="peso_actual" id="pesoValor" class="form-control" required>
        </div>
        <div style="display:flex;gap:10px;margin-top:16px;">
          <button type="button" class="btn btn-outline" onclick="closeModal('modalPeso')" style="flex:1;">Cancelar</button>
          <button type="submit" class="btn btn-primary" style="flex:1;"><i class="fas fa-save"></i> Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Calendario Dieta -->
<div id="modalCalendario" class="modal">
  <div class="modal-content" style="max-width:500px;">
    <div class="modal-header">
      <h3><i class="fas fa-calendar-alt"></i> Calendario de Dieta</h3>
      <button class="modal-close" onclick="closeModal('modalCalendario')">&times;</button>
    </div>
    <div class="modal-body" id="calendarioBody" style="padding:24px;">
      <div style="text-align:center;padding:30px;color:#94a3b8;">Cargando...</div>
    </div>
  </div>
</div>

<!-- Modal Confirmar -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3 id="confirmarTitulo">Confirmar</h3>
      <button class="modal-close" onclick="closeModal('modalConfirmar')">&times;</button>
    </div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i id="confirmarIcono" class="fas fa-question-circle" style="font-size:48px;margin-bottom:15px;display:block;color:#3b82f6;"></i>
      <p id="confirmarMensaje" style="color:#475569;margin-bottom:24px;font-size:15px;">¿Estás seguro?</p>
      <form method="POST" id="confirmarForm" style="display:inline;">
        <input type="hidden" name="action" id="confirmarAccion" value="">
        <input type="hidden" name="diet_id" id="confirmarDietId" value="">
        <div style="display:flex;gap:10px;justify-content:center;">
          <button type="button" class="btn btn-outline" onclick="closeModal('modalConfirmar')">Cancelar</button>
          <button type="submit" class="btn" id="confirmarBtn">Confirmar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function showAllPlayers() {
  document.querySelector('.list').scrollIntoView({ behavior: 'smooth' });
  document.querySelectorAll('.student').forEach(function(s) { s.style.display = 'flex'; });
}
function showAlerts() {
  var a = document.querySelector('.alerts-box');
  if (a) a.scrollIntoView({ behavior: 'smooth' });
}
function showPlayerDiet(id) {
  showToast('Abriendo detalle de dieta...', 'info');
  window.location.href = '?detalle=' + id;
}
function showCategory(cat) {
  var nombres = { fuerza: 'Fuerza', potencia: 'Potencia', bajar_peso: 'Bajar Peso' };
  showToast('Filtrando por: ' + (nombres[cat] || cat), 'info');
  document.querySelectorAll('.student').forEach(function(s) {
    var badge = s.querySelector('.badge');
    if (badge) {
      s.style.display = badge.textContent.trim() === cat.toUpperCase() ? 'flex' : 'none';
    }
  });
  document.querySelectorAll('.cat').forEach(function(c) { c.classList.remove('active'); });
  event.currentTarget.classList.add('active');
}
function openWeight(id, peso) {
  document.getElementById('pesoDietId').value = id;
  document.getElementById('pesoValor').value = peso || '';
  openModal('modalPeso');
}
function showCal(id, dias, nombre) {
  document.getElementById('calendarioBody').innerHTML = '<div style="text-align:center;padding:20px;">' +
    '<h4 style="margin-bottom:16px;color:#0f172a;">' + nombre + '</h4>' +
    '<div style="display:grid;grid-template-columns:repeat(7,1fr);gap:4px;">' +
    '<div style="font-size:11px;color:#64748b;text-align:center;font-weight:600;">L</div>' +
    '<div style="font-size:11px;color:#64748b;text-align:center;font-weight:600;">M</div>' +
    '<div style="font-size:11px;color:#64748b;text-align:center;font-weight:600;">M</div>' +
    '<div style="font-size:11px;color:#64748b;text-align:center;font-weight:600;">J</div>' +
    '<div style="font-size:11px;color:#64748b;text-align:center;font-weight:600;">V</div>' +
    '<div style="font-size:11px;color:#64748b;text-align:center;font-weight:600;">S</div>' +
    '<div style="font-size:11px;color:#64748b;text-align:center;font-weight:600;">D</div>';
  for (var i = 1; i <= dias; i++) {
    var completado = i < Math.floor(dias / 2) ? ' style="background:#d1fae5;color:#16a34a;border-radius:6px;"' : '';
    document.getElementById('calendarioBody').innerHTML += '<div' + completado + ' style="text-align:center;padding:8px;font-size:12px;">' + i + '</div>';
  }
  document.getElementById('calendarioBody').innerHTML += '</div></div>';
  openModal('modalCalendario');
}
function finishDiet(id) {
  document.getElementById('confirmarTitulo').textContent = 'Finalizar dieta';
  document.getElementById('confirmarMensaje').textContent = '¿Marcar esta dieta como completada?';
  document.getElementById('confirmarIcono').style.color = '#22c55e';
  document.getElementById('confirmarIcono').className = 'fas fa-check-circle';
  document.getElementById('confirmarBtn').className = 'btn btn-success';
  document.getElementById('confirmarBtn').innerHTML = '<i class="fas fa-check"></i> Finalizar';
  document.getElementById('confirmarAccion').value = 'finalizar';
  document.getElementById('confirmarDietId').value = id;
  openModal('modalConfirmar');
}
</script>
<?php include 'includes/footer.php'; ?>
