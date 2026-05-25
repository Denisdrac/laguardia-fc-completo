<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$coach_name = $_SESSION['user_name'] ?? 'Administrador';
$fecha = isset($_GET['fecha']) ? $_GET['fecha'] : date('Y-m-d');

// Validar formato de fecha
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    header('Location: calendario.php');
    exit;
}

$fecha_formateada = date('d/m/Y', strtotime($fecha));
$dia_semana = date('l', strtotime($fecha));
$dia_semana_es = ['Sunday'=>'Domingo','Monday'=>'Lunes','Tuesday'=>'Martes','Wednesday'=>'Miércoles','Thursday'=>'Jueves','Friday'=>'Viernes','Saturday'=>'Sábado'][$dia_semana];
?>
<?php
$page_title = 'Detalle del Día';
$current_file = 'detalle_dia';
include 'includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); min-height: 100vh; }
        .page-header h2 { color: #1a202c; margin-bottom: 5px; }
        .page-header p { color: #718096; margin: 0; }
        .stats-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 25px; }
        .stat-card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); text-align: center; }
        .stat-value { font-size: 28px; font-weight: 700; color: #1e3c72; margin-bottom: 5px; }
        .stat-label { color: #718096; font-size: 13px; }
        .timeline-container { background: white; border-radius: 15px; padding: 25px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        .timeline-item { 
            padding: 20px; border-left: 3px solid #1e3c72; 
            margin-bottom: 20px; background: #f7fafc; 
            border-radius: 0 10px 10px 0;
            position: relative;
        }
        .timeline-time { 
            position: absolute; left: -12px; top: 20px;
            width: 24px; height: 24px;
            background: #1e3c72; color: white;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 12px; font-weight: 700;
        }
        .timeline-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 10px; }
        .player-name { font-size: 18px; font-weight: 700; color: #1a202c; }
        .duration-badge { background: #38a169; color: white; padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; }
        .routine-info { background: white; padding: 15px; border-radius: 8px; margin-top: 12px; }
        .routine-title { font-weight: 700; color: #1e3c72; margin-bottom: 10px; }
        .exercise-list { list-style: none; }
        .exercise-list li { padding: 6px 0; border-bottom: 1px solid #e2e8f0; font-size: 13px; }
        .exercise-list li:last-child { border-bottom: none; }
        .exercise-list li i { color: #38a169; margin-right: 8px; }
        .fab-container { position: fixed; bottom: 20px; right: 20px; display: flex; flex-direction: column; gap: 10px; z-index: 999; }
        .fab { width: 40px; height: 40px; border-radius: 10px; border: none; cursor: pointer; font-size: 16px; box-shadow: 0 3px 12px rgba(0,0,0,0.3); transition: all 0.3s; display: flex; align-items: center; justify-content: center; color: white; text-decoration: none; }
        .fab:hover { transform: translateY(-2px); }
        .fab-primary { background: #1e3c72; }
        .fab-success { background: #38a169; }
        .loading { text-align: center; padding: 40px; color: #718096; }
        .loading i { font-size: 48px; margin-bottom: 15px; animation: spin 1s linear infinite; }
        @keyframes spin { 100% { transform: rotate(360deg); } }
        @media(max-width: 1024px) {
    
</style>

        <div class="page-header">
            <h2><i class="fas fa-calendar-day me-2"></i><?= $dia_semana_es ?> <?= $fecha_formateada ?></h2>
            <p>Registro detallado de entrenamientos</p>
        </div>

        <div class="stats-row" id="statsContainer">
            <div class="stat-card">
                <div class="stat-value" id="totalAlumnos">-</div>
                <div class="stat-label">Total Alumnos</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" id="horaPico">-</div>
                <div class="stat-label">Hora Pico</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" id="promedioDuracion">-</div>
                <div class="stat-label">Promedio Duración</div>
            </div>
        </div>

        <div class="timeline-container">
            <h4 class="mb-4"><i class="fas fa-clock me-2"></i>Línea de Tiempo del Día</h4>
            <div id="timelineContent" class="loading">
                <i class="fas fa-spinner"></i>
                <p>Cargando datos...</p>
            </div>
        </div>
    
<?php include 'includes/footer.php'; ?>
