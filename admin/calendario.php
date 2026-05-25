<?php
// FORZAR UTF-8
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$coach_name = $_SESSION['user_name'] ?? 'Administrador';
$month = isset($_GET['month']) ? (int)$_GET['month'] : date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');

$month_names = array('', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre');
$days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$first_day = date('w', strtotime("$year-$month-01"));

$prev_m = $month == 1 ? 12 : $month - 1;
$prev_y = $month == 1 ? $year - 1 : $year;
$next_m = $month == 12 ? 1 : $month + 1;
$next_y = $month == 12 ? $year + 1 : $year;

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("
        SELECT DATE(fecha) as fecha, COUNT(DISTINCT user_id) as total
        FROM workout_logs
        WHERE MONTH(fecha) = ? AND YEAR(fecha) = ?
        GROUP BY DATE(fecha)
    ");
    $stmt->execute(array($month, $year));
    $activity_days = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // Contar solicitudes pendientes para badge
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
    
} catch (Exception $e) {
    $activity_days = array();
    $pendientes_count = 0;
}

function getDayColor($count) {
    if ($count == 0) return '#f8fafc';
    if ($count <= 2) return '#c6f6d5';
    if ($count <= 4) return '#fefcbf';
    if ($count <= 6) return '#fbd38d';
    if ($count <= 8) return '#fc8181';
    return '#e53e3e';
}
?>
<?php
$page_title = 'Calendario';
$current_file = 'calendario';
include 'includes/header.php';
?>
<style>

        
        

        
        
        /* Calendar Wrapper */
        .calendar-wrapper {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 24px;
        }
        
        /* Calendar Header */
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 20px;
            border-bottom: 2px solid #e2e8f0;
            flex-wrap: wrap;
            gap: 15px;
        }
        .calendar-title {
            font-size: 24px;
            font-weight: 700;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .calendar-title i { color: #1e3c72; }
        .calendar-month-year {
            display: flex; flex-direction: column;
        }
        .calendar-month { 
            color: #1e3c72; font-weight: 700; font-size: 20px;
        }
        .calendar-year { 
            color: #718096; font-weight: 600; font-size: 13px;
        }
        
        .nav-btn {
            background: #1e3c72;
            border: none; color: white;
            padding: 10px 20px; border-radius: 10px;
            font-weight: 600; cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex; align-items: center; gap: 8px;
            font-size: 14px;
        }
        .nav-btn:hover { 
            background: #162e5a; 
            transform: translateY(-2px); 
        }
        
        /* Legend */
        .legend-container {
            display: flex; flex-wrap: wrap; gap: 12px;
            margin-bottom: 25px; padding: 18px 20px;
            background: #f7fafc;
            border-radius: 12px; border-left: 4px solid #1e3c72;
        }
        .legend-item {
            display: flex; align-items: center; gap: 8px;
            font-size: 12px; font-weight: 600; color: #4a5568;
        }
        .legend-color {
            width: 20px; height: 20px; border-radius: 6px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        }
        .legend-title {
            font-weight: 700; color: #1e3c72;
            font-size: 13px; margin-right: 8px;
        }
        
        /* Calendar Grid */
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 8px;
        }
        .day-name {
            text-align: center; padding: 12px 8px;
            font-weight: 700; color: white;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            border-radius: 10px;
            font-size: 11px; text-transform: uppercase; letter-spacing: 1px;
        }
        .calendar-day {
            background: white; border-radius: 12px;
            padding: 12px 8px; min-height: 90px;
            cursor: pointer; transition: all 0.3s;
            position: relative;
            border: 2px solid transparent;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            display: flex; flex-direction: column;
            align-items: center; justify-content: flex-start;
        }
        .calendar-day:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
            border-color: #1e3c72;
            z-index: 1;
        }
        .calendar-day.other-month { opacity: 0.25; pointer-events: none; }
        .calendar-day.today {
            border: 3px solid #1e3c72;
            box-shadow: 0 0 0 4px rgba(30,60,114,0.15);
        }
        .calendar-day.has-activity {
            box-shadow: 0 4px 12px rgba(30,60,114,0.1);
        }
        .day-number {
            font-weight: 700; color: #1a202c;
            margin-bottom: 8px; font-size: 16px;
        }
        .calendar-day.today .day-number {
            color: #1e3c72;
            background: rgba(30,60,114,0.08);
            width: 30px; height: 30px;
            display: flex; align-items: center; justify-content: center;
            border-radius: 50%;
        }
        .day-count {
            padding: 4px 10px; border-radius: 20px;
            font-size: 11px; font-weight: 700;
            display: inline-flex; align-items: center; gap: 4px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        }
        
        /* Modal */
        .modal-overlay {
            display: none; position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 2000; align-items: center; justify-content: center;
            padding: 20px;
        }
        .modal-overlay.active { display: flex; }
        .modal-content {
            background: white; border-radius: 16px;
            max-width: 700px; width: 100%; max-height: 90vh;
            overflow-y: auto; box-shadow: 0 25px 60px rgba(0,0,0,0.3);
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
        
        .player-card-modal {
            background: #f8fafc; border-radius: 12px;
            padding: 18px; margin-bottom: 12px;
            cursor: pointer; transition: all 0.3s;
            border-left: 4px solid #1e3c72;
        }
        .player-card-modal:hover {
            background: #f1f5f9; transform: translateX(5px);
        }
        .exercise-detail {
            display: none; background: white;
            border-radius: 10px; padding: 18px;
            margin-top: 12px; border: 2px solid #e2e8f0;
        }
        .exercise-detail.active { display: block; }
        .exercise-item {
            display: flex; justify-content: space-between;
            align-items: center; padding: 10px 0;
            border-bottom: 1px solid #e2e8f0;
        }
        .exercise-item:last-child { border-bottom: none; }
        .exercise-name { font-weight: 700; color: #1a202c; font-size: 14px; }
        .exercise-stats { display: flex; gap: 8px; font-size: 12px; }
        .stat-badge {
            background: #1e3c72;
            color: white; padding: 4px 10px;
            border-radius: 20px; font-size: 11px; font-weight: 600;
        }
        
        /* FAB */
        .fab-container { 
            position: fixed; bottom: 20px; right: 20px; 
            display: flex; flex-direction: column; gap: 10px; 
            z-index: 999; 
        }
        .fab { 
            width: 45px; height: 45px; border-radius: 12px; 
            border: none; cursor: pointer; font-size: 18px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.3); 
            transition: all 0.3s; 
            display: flex; align-items: center; justify-content: center; 
            color: white; text-decoration: none; 
        }
        .fab:hover { transform: translateY(-3px); }
        .fab-primary { background: #1e3c72; }
        .fab-primary:hover { background: #162e5a; }
        .fab-success { background: #38a169; }
        .fab-success:hover { background: #2f855a; }
        
        /* Responsive Mobile */
        @media(max-width: 1024px) {
            .calendar-header { flex-direction: column; align-items: flex-start; }
            .nav-btn { width: 100%; justify-content: center; }
            .calendar-grid { gap: 6px; }
            .calendar-day { min-height: 70px; padding: 8px; }
            .day-name { font-size: 10px; padding: 8px 4px; }
            .calendar-title { font-size: 20px; }
        }
        @media(max-width: 768px) {
            .legend-container { gap: 8px; padding: 12px; }
            .legend-item { font-size: 10px; }
            .calendar-grid { gap: 4px; }
            .calendar-day { min-height: 60px; border-radius: 10px; }
            .day-number { font-size: 14px; margin-bottom: 4px; }
            .day-count { padding: 2px 6px; font-size: 9px; }
            .fab { width: 40px; height: 40px; }
        }
        @media(max-width: 480px) {
            .calendar-wrapper { padding: 15px; border-radius: 16px; }
            .calendar-day { min-height: 50px; padding: 6px; }
            .day-name { padding: 6px 2px; font-size: 9px; }
            .day-number { font-size: 13px; }
            .legend-grid { grid-template-columns: 1fr 1fr; }
        }
    
</style>

        <div class="calendar-wrapper">
            <!-- Header -->
            <div class="calendar-header">
                <a href="?month=<?php echo $prev_m; ?>&year=<?php echo $prev_y; ?>" class="nav-btn">
                    <i class="fas fa-chevron-left"></i> Anterior
                </a>
                <div class="calendar-title">
                    <i class="fas fa-calendar-alt"></i>
                    <div class="calendar-month-year">
                        <span class="calendar-month"><?php echo $month_names[$month]; ?></span>
                        <span class="calendar-year"><?php echo $year; ?></span>
                    </div>
                </div>
                <a href="?month=<?php echo $next_m; ?>&year=<?php echo $next_y; ?>" class="nav-btn">
                    Siguiente <i class="fas fa-chevron-right"></i>
                </a>
            </div>

            <!-- Legend -->
            <div class="legend-container">
                <span class="legend-title"><i class="fas fa-palette"></i> Actividad:</span>
                <div class="legend-item">
                    <div class="legend-color" style="background: #f8fafc;"></div>
                    <span>Sin actividad</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: #c6f6d5;"></div>
                    <span>1-2 alumnos</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: #fefcbf;"></div>
                    <span>3-4 alumnos</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: #fbd38d;"></div>
                    <span>5-6 alumnos</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: #fc8181;"></div>
                    <span>7-8 alumnos</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color" style="background: #e53e3e;"></div>
                    <span>9+ alumnos</span>
                </div>
            </div>

            <!-- Calendar Grid -->
            <div class="calendar-grid">
                <div class="day-name">Dom</div><div class="day-name">Lun</div><div class="day-name">Mar</div>
                <div class="day-name">Mie</div><div class="day-name">Jue</div><div class="day-name">Vie</div><div class="day-name">Sab</div>
                <?php
                $today = date('Y-m-d');
                for ($i = 0; $i < $first_day; $i++) {
                    echo '<div class="calendar-day other-month"></div>';
                }
                for ($day = 1; $day <= $days_in_month; $day++) {
                    $date = sprintf('%d-%02d-%02d', $year, $month, $day);
                    $count = isset($activity_days[$date]) ? $activity_days[$date] : 0;
                    $color = getDayColor($count);
                    $isToday = ($date == $today) ? 'today' : '';
                    $hasActivity = $count > 0 ? 'has-activity' : '';
                    
                    echo '<div class="calendar-day ' . $isToday . ' ' . $hasActivity . '" style="background: ' . $color . '" onclick="showDayActivity(\'' . $date . '\')">';
                    echo '<div class="day-number">' . $day . '</div>';
                    if ($count > 0) {
                        $badgeColor = $count > 6 ? '#e53e3e' : ($count > 3 ? '#dd6b20' : '#38a169');
                        $textColor = $count > 6 ? 'white' : '#1a202c';
                        echo '<span class="day-count" style="background: ' . $badgeColor . '; color: ' . $textColor . ';"><i class="fas fa-users"></i> ' . $count . '</span>';
                    }
                    echo '</div>';
                }
                $total = $first_day + $days_in_month;
                $remaining = ($total % 7 === 0) ? 0 : 7 - ($total % 7);
                for ($i = 0; $i < $remaining; $i++) {
                    echo '<div class="calendar-day other-month"></div>';
                }
                ?>
            </div>
        </div>
    
<!-- Modal Detalle del DÃƒÂ­a -->
<div id="modalDayActivity" class="modal">
  <div class="modal-content">
    <div class="modal-header">
      <h3 id="dayModalTitle"><i class="fas fa-calendar-day"></i> Actividad del dÃƒÂ­a</h3>
      <button class="modal-close" onclick="closeModal('modalDayActivity')">&times;</button>
    </div>
    <div class="modal-body" id="dayModalBody">
      <div style="text-align:center;padding:40px;color:#718096;">
        <i class="fas fa-calendar-day" style="font-size:48px;opacity:0.3;margin-bottom:15px;display:block;"></i>
        Selecciona un dÃƒÂ­a para ver detalles
      </div>
    </div>
  </div>
</div>
<style>
.modal { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:2000; justify-content:center; align-items:center; }
.modal.active { display:flex; }
.modal-content { background:#fff; border-radius:16px; max-width:600px; width:90%; max-height:80vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.3); }
.modal-header { display:flex; align-items:center; justify-content:space-between; padding:20px 24px; border-bottom:1px solid #e2e8f0; }
.modal-header h3 { font-size:18px; color:#1a202c; }
.modal-close { background:none; border:none; font-size:28px; color:#a0aec0; cursor:pointer; padding:0; line-height:1; }
.modal-close:hover { color:#e53e3e; }
.modal-body { padding:24px; }
.day-stats { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-bottom:20px; }
.day-stat { background:#f7fafc; border-radius:12px; padding:16px; text-align:center; }
.day-stat-value { display:block; font-size:24px; font-weight:700; color:#1a202c; }
.day-stat-label { font-size:12px; color:#718096; margin-top:4px; display:block; }
.day-players h4 { font-size:14px; color:#2d3748; margin-bottom:12px; border-bottom:1px solid #e2e8f0; padding-bottom:8px; }
.day-player { padding:12px; border-bottom:1px solid #f7fafc; }
.day-player:last-child { border-bottom:none; }
.player-name { font-weight:600; color:#2d3748; font-size:14px; }
.player-meta { font-size:12px; color:#718096; margin-top:4px; }
</style>
<script>
function showDayActivity(fecha) {
  var title = document.getElementById('dayModalTitle');
  var body = document.getElementById('dayModalBody');
  title.innerHTML = '<i class="fas fa-calendar-day"></i> Actividad del ' + fecha;
  body.innerHTML = '<div style="text-align:center;padding:40px;"><i class="fas fa-spinner fa-spin" style="font-size:32px;color:#1e3c72;"></i><p style="margin-top:12px;color:#718096;">Cargando...</p></div>';
  openModal('modalDayActivity');
  fetch('api_detalle_dia.php?fecha=' + fecha)
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.error) { body.innerHTML = '<p style="color:#e53e3e;">' + data.error + '</p>'; return; }
      var html = '<div class="day-stats">' +
        '<div class="day-stat"><span class="day-stat-value">' + data.total_alumnos + '</span><span class="day-stat-label">Alumnos</span></div>' +
        '<div class="day-stat"><span class="day-stat-value">' + data.promedio_duracion + ' min</span><span class="day-stat-label">Promedio</span></div>' +
        '<div class="day-stat"><span class="day-stat-value">' + data.hora_pico + '</span><span class="day-stat-label">Hora pico</span></div>' +
        '</div>';
      if (data.actividades && data.actividades.length) {
        html += '<div class="day-players"><h4><i class="fas fa-users"></i> Alumnos (' + data.actividades.length + ')</h4>';
        data.actividades.forEach(function(a) {
          html += '<div class="day-player">' +
            '<div class="player-name"><i class="fas fa-user-circle" style="color:#1e3c72;margin-right:8px;"></i>' + a.nombre + ' ' + a.apellido + '</div>' +
            '<div class="player-meta"><i class="fas fa-clock"></i> ' + a.hora_inicio + ' - ' + a.hora_fin + ' | <i class="fas fa-hourglass-half"></i> ' + a.duracion_min + ' min | <i class="fas fa-dumbbell"></i> ' + a.rutina + '</div>' +
            '</div>';
        });
        html += '</div>';
        if (data.actividades[0].ejercicios && data.actividades[0].ejercicios.length) {
          html += '<div style="margin-top:16px;"><h4><i class="fas fa-list"></i> Ejercicios</h4>';
          data.actividades[0].ejercicios.forEach(function(e) {
            html += '<div style="padding:8px 12px;background:#f7fafc;border-radius:8px;margin:4px 0;font-size:13px;">' +
              '<strong>' + e.exercise_name + '</strong> - ' + e.sets_done + 'x' + e.reps_done + ' @ ' + e.weight_kg + 'kg</div>';
          });
          html += '</div>';
        }
      } else {
        html += '<div style="text-align:center;padding:30px;color:#a0aec0;"><i class="fas fa-futbol" style="font-size:48px;opacity:0.3;display:block;margin-bottom:12px;"></i>Sin actividad registrada</div>';
      }
      body.innerHTML = html;
    })
    .catch(function() { body.innerHTML = '<p style="color:#e53e3e;">Error al cargar datos</p>'; });
}
</script>
<?php include 'includes/footer.php'; ?>
