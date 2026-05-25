<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$player_name = $_SESSION['user_name'] ?? 'Jugador';

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $user_id = $_SESSION['user_id'];
    
    $stmt = $pdo->prepare("SELECT id FROM players WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $player = $stmt->fetch();
    if (!$player) { header('Location: ../login.php'); exit; }
    $player_id = $player['id'];

    // Métricas Corporales
    $stmt = $pdo->prepare("SELECT * FROM body_metrics WHERE user_id = ? ORDER BY fecha DESC LIMIT 1");
    $stmt->execute([$user_id]);
    $metrica_actual = $stmt->fetch();

    // Calendario - CORREGIDO: year por defecto es el año actual si no hay GET
    $month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
    $year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
    $filter_cat = isset($_GET['categoria']) ? $_GET['categoria'] : 'all';

    // Validar rango de meses y años
    if ($month < 1 || $month > 12) $month = (int)date('n');
    if ($year < 2020 || $year > 2030) $year = (int)date('Y');

    // Entrenamientos del mes
    $stmt = $pdo->prepare("
        SELECT wl.*, r.nombre as rutina_nombre, r.objetivo as categoria
        FROM workout_logs wl
        LEFT JOIN routines r ON wl.routine_id = r.id
        WHERE wl.player_id = ? AND MONTH(wl.date) = ? AND YEAR(wl.date) = ?
        ORDER BY wl.date ASC, wl.time ASC
    ");
    $stmt->execute([$player_id, $month, $year]);
    $all_logs = $stmt->fetchAll();
    // Filtrar
    $filtered_logs = array();
    if ($filter_cat === 'all') {
        $filtered_logs = $all_logs;
    } else {
        foreach ($all_logs as $log) {
            if (strtolower($log['categoria']) === strtolower($filter_cat)) {
                $filtered_logs[] = $log;
            }
        }
    }

    // Agrupar por fecha
    $logs_by_date = array();
    foreach ($filtered_logs as $log) {
        $date_key = date('Y-m-d', strtotime($log['date']));
        if (!isset($logs_by_date[$date_key])) {
            $logs_by_date[$date_key] = array();
        }
        $logs_by_date[$date_key][] = $log;
    }

} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $metrica_actual = null;
    $logs_by_date = array();
    $month = (int)date('n');
    $year = (int)date('Y');
}

$month_names = array('', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre');
$days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$first_day = date('w', strtotime("$year-$month-01"));

$category_colors = array(
    'fuerza' => '#1e3c72', 'potencia' => '#dd6b20', 'velocidad' => '#38a169',
    'hipertrofia' => '#805ad5', 'resistencia' => '#3182ce', 'tecnica' => '#d69e2e',
    'tactica' => '#e53e3e', 'recuperacion' => '#718096', 'default' => '#4a5568'
);

$category_icons = array(
    'fuerza' => '💪', 'potencia' => '⚡', 'velocidad' => '🏃',
    'hipertrofia' => '🏋️', 'resistencia' => '❤️', 'tecnica' => '🎯',
    'tactica' => '📋', 'recuperacion' => '🧘'
);

// Color del día actual
$today = date('Y-m-d');
$todayColor = '#1e3c72';$todayBg = 'rgba(30,60,114,0.08)';
if (isset($logs_by_date[$today]) && count($logs_by_date[$today]) > 0) {
    $firstLog = $logs_by_date[$today][0];
    $cat = strtolower(isset($firstLog['categoria']) ? $firstLog['categoria'] : 'default');
    if (isset($category_colors[$cat])) {
        $todayColor = $category_colors[$cat];
        $hex = ltrim($todayColor, '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $todayBg = 'rgba('.$r.','.$g.','.$b.',0.1)';
    }
}

$logs_json = json_encode($logs_by_date, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$colors_json = json_encode($category_colors);
$icons_json = json_encode($category_icons);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mi Progreso - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); min-height: 100vh; }
        
        .mobile-header { display: none; position: fixed; top: 0; left: 0; right: 0; height: 60px; background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; padding: 0 15px; align-items: center; justify-content: space-between; z-index: 1000; box-shadow: 0 2px 10px rgba(0,0,0,0.3); }
        .mobile-header .menu-btn { background: none; border: none; color: white; font-size: 24px; cursor: pointer; padding: 10px; }
        .mobile-header .logo { font-size: 18px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .mobile-header .user-avatar { width: 36px; height: 36px; border-radius: 50%; background: rgba(255,255,255,0.2); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; }
        
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 1001; }
        .sidebar-overlay.active { display: block; }
        
        .sidebar { position: fixed; left: 20px; top: 20px; bottom: 20px; width: 280px; background: #ffffff; border-radius: 20px; padding: 30px 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.15); overflow-y: auto; z-index: 1002; transition: transform 0.3s ease; }
        .close-sidebar { display: none; position: absolute; top: 15px; right: 15px; background: none; border: none; color: #718096; font-size: 20px; cursor: pointer; }
        .brand { text-align: center; margin-bottom: 35px; padding-bottom: 25px; border-bottom: 2px solid #e2e8f0; }
        .brand-icon { width: 70px; height: 70px; background: linear-gradient(135deg, #1e3c72, #2a5298); border-radius: 16px; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: #1e3c72; margin-bottom: 4px; }
        .brand p { color: #718096; font-size: 11px; }
        .nav-menu { list-style: none; margin-bottom: 25px; }
        .nav-item { margin-bottom: 6px; position: relative; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: #4a5568; text-decoration: none; border-radius: 10px; transition: all 0.3s; font-weight: 600; font-size: 14px; }
        .nav-link:hover, .nav-link.active { background: #1e3c72; color: white; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .logout-btn { position: absolute; bottom: 25px; left: 20px; right: 20px; }        .logout-btn .nav-link { background: #e53e3e; color: white; justify-content: center; }

        .main-content { margin-left: 320px; padding: 35px 40px; }
        
        .metrics-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 15px; margin-bottom: 30px; }
        .metric-card { background: white; border-radius: 16px; padding: 18px; text-align: center; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .metric-value { font-size: 26px; font-weight: 800; color: #1e3c72; margin-bottom: 4px; }
        .metric-label { font-size: 11px; color: #718096; text-transform: uppercase; letter-spacing: 0.5px; }
        
        .calendar-wrapper { background: white; border-radius: 24px; padding: 24px; box-shadow: 0 10px 40px rgba(0,0,0,0.15); margin-bottom: 30px; }
        
        .legend-box { background: #f8fafc; border-radius: 16px; padding: 16px; margin-bottom: 20px; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
        .legend-title { font-size: 13px; font-weight: 700; color: #1a202c; margin-right: 8px; }
        .legend-item { display: flex; align-items: center; gap: 6px; font-size: 11px; color: #4a5568; font-weight: 600; }
        .legend-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
        
        /* Selector de Mes Mejorado */
        .month-selector-container { display: flex; justify-content: center; margin-bottom: 20px; }
        .month-selector-btn {
            display: inline-flex; align-items: center; gap: 12px;
            padding: 14px 32px; background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white; border: none; border-radius: 16px; cursor: pointer;
            font-size: 22px; font-weight: 800; transition: all 0.3s ease;
            box-shadow: 0 6px 20px rgba(30, 60, 114, 0.3); user-select: none;
        }
        .month-selector-btn:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(30, 60, 114, 0.4); }
        .month-selector-btn:active { transform: translateY(-1px); }
        .month-selector-btn i { font-size: 16px; opacity: 0.8; }

        /* Modal Selector de Mes */
        .month-modal-overlay {
            display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.6); z-index: 4000; align-items: center;
            justify-content: center; padding: 20px;
        }
        .month-modal-overlay.active { display: flex; }
        .month-modal-content {
            background: white; border-radius: 24px; width: 100%; max-width: 400px;
            max-height: 85vh; overflow-y: auto; animation: modalSlideIn 0.3s ease;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        @keyframes modalSlideIn { from { opacity: 0; transform: scale(0.9) translateY(20px); } to { opacity: 1; transform: scale(1) translateY(0); } }
        .month-modal-header {
            padding: 20px 24px; border-bottom: 2px solid #e2e8f0;
            display: flex; justify-content: space-between; align-items: center;
            background: linear-gradient(135deg, #1e3c72, #2a5298); border-radius: 24px 24px 0 0;
        }
        .month-modal-title { font-size: 18px; font-weight: 700; color: white; }
        .month-modal-close {
            background: rgba(255, 255, 255, 0.2); border: none; width: 32px; height: 32px;            border-radius: 50%; cursor: pointer; display: flex; align-items: center;
            justify-content: center; color: white; font-size: 14px; transition: all 0.2s;
        }
        .month-modal-close:hover { background: rgba(255, 255, 255, 0.3); }
        
        .month-modal-year-selector {
            display: flex; justify-content: center; align-items: center; gap: 16px;
            padding: 16px 24px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;
        }
        .year-nav-btn {
            background: #1e3c72; border: none; width: 40px; height: 40px;
            border-radius: 10px; cursor: pointer; display: flex; align-items: center;
            justify-content: center; color: white; font-size: 16px; transition: all 0.2s;
        }
        .year-nav-btn:hover { background: #2a5298; transform: translateY(-2px); }
        .year-display { font-size: 28px; font-weight: 800; color: #1e3c72; min-width: 80px; text-align: center; }
        
        .month-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; padding: 20px 24px; }
        .month-grid-item {
            padding: 16px 8px; text-align: center; border-radius: 12px;
            cursor: pointer; font-weight: 600; font-size: 14px; color: #4a5568;
            background: #f8fafc; border: 2px solid transparent; transition: all 0.2s;
            text-decoration: none; display: block;
        }
        .month-grid-item:hover { background: #ebf4ff; border-color: #1e3c72; color: #1e3c72; transform: translateY(-2px); }
        .month-grid-item.active {
            background: linear-gradient(135deg, #1e3c72, #2a5298); color: white;
            border-color: #1e3c72; box-shadow: 0 4px 12px rgba(30, 60, 114, 0.25);
        }

        /* Filtros */
        .filter-scroll { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 12px; margin-bottom: 16px; -ms-overflow-style: none; scrollbar-width: none; }
        .filter-scroll::-webkit-scrollbar { display: none; }
        .filter-chip { padding: 10px 18px; border-radius: 20px; border: 2px solid #e2e8f0; background: white; color: #4a5568; font-size: 13px; font-weight: 600; cursor: pointer; white-space: nowrap; transition: all 0.2s; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .filter-chip.active { border-color: #1e3c72; background: #1e3c72; color: white; }
        .filter-chip:hover { border-color: #1e3c72; }
        
        .day-names-row { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; margin-bottom: 10px; }
        .day-name-pill { text-align: center; font-size: 11px; font-weight: 700; color: white; padding: 8px 0; text-transform: uppercase; background: #1e3c72; border-radius: 10px; letter-spacing: 0.5px; }
        
        .calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; }
        .calendar-day-card { aspect-ratio: 1; background: #ffffff; border: 2px solid #e8ecf1; border-radius: 14px; display: flex; flex-direction: column; align-items: center; justify-content: center; font-size: 15px; font-weight: 700; color: #a0aec0; cursor: default; position: relative; min-height: 55px; }
        .calendar-day-card.has-data { cursor: pointer; color: #1a202c; border-color: #e2e8f0; }
        .calendar-day-card:active { transform: scale(0.95); background: #f7fafc; }
        .calendar-day-card .day-number { font-size: 15px; margin-bottom: 3px; z-index: 1; }
        
        .day-badge { display: inline-flex; align-items: center; justify-content: center; padding: 2px 6px; border-radius: 8px; font-size: 9px; font-weight: 700; color: white; max-width: 85%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-height: 16px; }
        
        /* Modal Entrenamientos */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 3000; align-items: center; justify-content: center; padding: 20px; }        .modal-overlay.active { display: flex; }
        .modal-content { background: white; border-radius: 20px; width: 100%; max-width: 500px; max-height: 80vh; overflow-y: auto; animation: fadeIn 0.2s ease; }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.9); } to { opacity: 1; transform: scale(1); } }
        .modal-header { padding: 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; }
        .modal-date { font-size: 18px; font-weight: 800; color: #1a202c; }
        .modal-close { background: #f1f5f9; border: none; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; color: #4a5568; font-size: 14px; }
        .modal-body { padding: 20px; }
        .workout-card { background: #f8fafc; border-radius: 14px; padding: 16px; margin-bottom: 12px; border-left: 4px solid #1e3c72; }
        .workout-card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .workout-name { font-weight: 700; color: #1a202c; font-size: 15px; }
        .workout-time { font-size: 12px; color: #718096; font-weight: 600; }
        .workout-details { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
        .detail-pill { background: white; padding: 5px 10px; border-radius: 8px; font-size: 11px; color: #4a5568; font-weight: 600; }
        .workout-notes { font-size: 12px; color: #718096; margin-top: 10px; font-style: italic; padding-top: 8px; border-top: 1px dashed #e2e8f0; }
        .empty-modal { text-align: center; padding: 30px; color: #a0aec0; }

        @media(max-width: 1024px) {
            .mobile-header { display: flex; }
            .sidebar { left: 0; top: 0; bottom: 0; width: 280px; border-radius: 0; transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .close-sidebar { display: block; }
            .main-content { margin-left: 0; margin-top: 60px; padding: 20px 15px; }
            .calendar-wrapper { padding: 16px; border-radius: 20px; }
            .calendar-day-card { min-height: 48px; border-radius: 12px; }
            .calendar-day-card .day-number { font-size: 14px; }
            .day-badge { font-size: 8px; padding: 2px 5px; }
            .day-names-row { gap: 4px; }
            .day-name-pill { font-size: 10px; padding: 6px 0; border-radius: 8px; }
            .filter-chip { padding: 8px 14px; font-size: 12px; }
            .month-selector-btn { padding: 12px 24px; font-size: 18px; border-radius: 14px; }
            .month-grid { grid-template-columns: repeat(3, 1fr); gap: 8px; padding: 16px; }
            .month-grid-item { padding: 12px 6px; font-size: 13px; }
        }
        @media(max-width: 480px) {
            .calendar-grid { gap: 4px; }
            .calendar-day-card { border-radius: 10px; min-height: 42px; }
            .calendar-day-card .day-number { font-size: 13px; }
            .day-badge { font-size: 7px; padding: 1px 4px; min-height: 14px; }
            .month-selector-btn { padding: 10px 20px; font-size: 16px; border-radius: 12px; gap: 8px; }
            .month-modal-content { border-radius: 20px; max-width: 100%; }
            .month-grid { gap: 6px; padding: 12px; }
            .month-grid-item { padding: 10px 4px; font-size: 12px; }
        }
    </style>
</head>
<body>
    <header class="mobile-header">
        <button class="menu-btn" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-futbol"></i> La Guardia FC</div>
        <div class="user-avatar"><?php echo strtoupper(substr($player_name, 0, 1)); ?></div>    </header>
    
    <div class="sidebar-overlay" id="overlay" onclick="toggleMenu()"></div>
    <aside class="sidebar" id="sidebar">
        <button class="close-sidebar" onclick="toggleMenu()"><i class="fas fa-times"></i></button>
        <div class="brand">
            <div class="brand-icon"><i class="fas fa-futbol"></i></div>
            <h1>La Guardia FC</h1>
            <p>Panel del Jugador</p>
        </div>
        <ul class="nav-menu">
            <li class="nav-item"><a href="index.php" class="nav-link"><i class="fas fa-home"></i> Mi Panel</a></li>
            <li class="nav-item"><a href="mis-rutinas.php" class="nav-link"><i class="fas fa-dumbbell"></i> Mis Rutinas</a></li>
            <li class="nav-item"><a href="mi-dieta.php" class="nav-link"><i class="fas fa-apple-alt"></i> Mi Dieta</a></li>
            <li class="nav-item"><a href="mi-progreso.php" class="nav-link active"><i class="fas fa-chart-line"></i> Mi Progreso</a></li>
            <li class="nav-item"><a href="mensajes.php" class="nav-link"><i class="fas fa-envelope"></i> Mensajes</a></li>
            <li class="nav-item"><a href="perfil.php" class="nav-link"><i class="fas fa-user"></i> Mi Perfil</a></li>
        </ul>
        <div class="logout-btn"><a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesión</a></div>
    </aside>

    <main class="main-content">
        <div class="metrics-row">
            <?php if($metrica_actual): ?>
                <div class="metric-card"><div class="metric-value"><?php echo htmlspecialchars($metrica_actual['peso_kg']); ?></div><div class="metric-label">Peso (kg)</div></div>
                <?php if(isset($metrica_actual['brazo_cm']) && $metrica_actual['brazo_cm']): ?><div class="metric-card"><div class="metric-value"><?php echo htmlspecialchars($metrica_actual['brazo_cm']); ?></div><div class="metric-label">Brazo (cm)</div></div><?php endif; ?>
                <?php if(isset($metrica_actual['pecho_cm']) && $metrica_actual['pecho_cm']): ?><div class="metric-card"><div class="metric-value"><?php echo htmlspecialchars($metrica_actual['pecho_cm']); ?></div><div class="metric-label">Pecho (cm)</div></div><?php endif; ?>
                <?php if(isset($metrica_actual['pierna_cm']) && $metrica_actual['pierna_cm']): ?><div class="metric-card"><div class="metric-value"><?php echo htmlspecialchars($metrica_actual['pierna_cm']); ?></div><div class="metric-label">Pierna (cm)</div></div><?php endif; ?>
            <?php else: ?>
                <div class="metric-card" style="grid-column: 1/-1; padding: 30px;"><div style="color:#718096;">📏 Pide a tu entrenador que registre tus medidas corporales</div></div>
            <?php endif; ?>
        </div>

        <div class="calendar-wrapper">
            <div class="legend-box">
                <span class="legend-title"><i class="fas fa-palette"></i> Actividad:</span>
                <div class="legend-item"><div class="legend-dot" style="background:#1e3c72"></div>Fuerza</div>
                <div class="legend-item"><div class="legend-dot" style="background:#dd6b20"></div>Potencia</div>
                <div class="legend-item"><div class="legend-dot" style="background:#38a169"></div>Velocidad</div>
                <div class="legend-item"><div class="legend-dot" style="background:#805ad5"></div>Hipertrofia</div>
                <div class="legend-item"><div class="legend-dot" style="background:#3182ce"></div>Resistencia</div>
                <div class="legend-item"><div class="legend-dot" style="background:#d69e2e"></div>Técnica</div>
                <div class="legend-item"><div class="legend-dot" style="background:#e53e3e"></div>Táctica</div>
                <div class="legend-item"><div class="legend-dot" style="background:#718096"></div>Recuperación</div>
            </div>

            <div class="month-selector-container">
                <button class="month-selector-btn" onclick="openMonthModal()">
                    <i class="fas fa-calendar-alt"></i>
                    <?php echo $month_names[$month]; ?> <?php echo $year; ?>                    <i class="fas fa-chevron-down" style="font-size: 14px; opacity: 0.6;"></i>
                </button>
            </div>

            <div class="filter-scroll">
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=all" class="filter-chip <?php echo $filter_cat==='all'?'active':'' ?>"><i class="fas fa-th"></i> Todo</a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=Fuerza" class="filter-chip <?php echo $filter_cat==='Fuerza'?'active':'' ?>">💪 Fuerza</a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=Potencia" class="filter-chip <?php echo $filter_cat==='Potencia'?'active':'' ?>">⚡ Potencia</a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=Velocidad" class="filter-chip <?php echo $filter_cat==='Velocidad'?'active':'' ?>">🏃 Velocidad</a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=Hipertrofia" class="filter-chip <?php echo $filter_cat==='Hipertrofia'?'active':'' ?>">🏋️ Hipertrofia</a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=Resistencia" class="filter-chip <?php echo $filter_cat==='Resistencia'?'active':'' ?>">❤️ Resistencia</a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=Tecnica" class="filter-chip <?php echo $filter_cat==='Tecnica'?'active':'' ?>">🎯 Técnica</a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=Tactica" class="filter-chip <?php echo $filter_cat==='Tactica'?'active':'' ?>">📋 Táctica</a>
                <a href="?month=<?php echo $month; ?>&year=<?php echo $year; ?>&categoria=Recuperacion" class="filter-chip <?php echo $filter_cat==='Recuperacion'?'active':'' ?>">🧘 Recuperación</a>
            </div>

            <div class="day-names-row">
                <div class="day-name-pill">Dom</div>
                <div class="day-name-pill">Lun</div>
                <div class="day-name-pill">Mar</div>
                <div class="day-name-pill">Mié</div>
                <div class="day-name-pill">Jue</div>
                <div class="day-name-pill">Vie</div>
                <div class="day-name-pill">Sáb</div>
            </div>

            <div class="calendar-grid">
                <?php
                for ($i = 0; $i < $first_day; $i++) echo '<div class="calendar-day-card"></div>';
                
                for ($day = 1; $day <= $days_in_month; $day++) {
                    $date_str = sprintf('%d-%02d-%02d', $year, $month, $day);
                    $isToday = ($date_str == $today) ? 'today' : '';
                    $hasData = isset($logs_by_date[$date_str]) ? 'has-data' : '';
                    
                    $todayStyle = '';
                    if ($isToday) {
                        $todayStyle = 'style="border-color:'.$todayColor.'; background:'.$todayBg.'; color:'.$todayColor.';"';
                    }
                    
                    $badgeHtml = '';
                    if ($hasData) {
                        $count = count($logs_by_date[$date_str]);
                        $firstLog = $logs_by_date[$date_str][0];
                        $cat = strtolower(isset($firstLog['categoria']) ? $firstLog['categoria'] : 'default');
                        $color = isset($category_colors[$cat]) ? $category_colors[$cat] : $category_colors['default'];
                        $icon = isset($category_icons[$cat]) ? $category_icons[$cat] : '📅';
                        $badgeHtml = '<div class="day-badge" style="background:'.$color.'">'.$icon.' '.$count.'</div>';
                    }
                                        echo '<div class="calendar-day-card '.$isToday.' '.$hasData.'" '.$todayStyle.' onclick="openDayModal(\''.$date_str.'\')">';
                    echo '<div class="day-number">'.$day.'</div>';
                    echo $badgeHtml;
                    echo '</div>';
                }
                
                $total_cells = $first_day + $days_in_month;
                $remaining = ($total_cells % 7 === 0) ? 0 : 7 - ($total_cells % 7);
                for ($i = 0; $i < $remaining; $i++) echo '<div class="calendar-day-card"></div>';
                ?>
            </div>
        </div>
    </main>

    <!-- Modal Selector de Mes -->
    <div class="month-modal-overlay" id="monthModal">
        <div class="month-modal-content">
            <div class="month-modal-header">
                <div class="month-modal-title">Seleccionar Mes</div>
                <button class="month-modal-close" onclick="closeMonthModal()"><i class="fas fa-times"></i></button>
            </div>
            
            <div class="month-modal-year-selector">
                <button class="year-nav-btn" onclick="changeYear(-1)"><i class="fas fa-chevron-left"></i></button>
                <div class="year-display" id="yearDisplay"><?php echo $year; ?></div>
                <button class="year-nav-btn" onclick="changeYear(1)"><i class="fas fa-chevron-right"></i></button>
            </div>
            
            <div class="month-grid" id="monthGrid">
                <?php
                $filter_encoded = urlencode($filter_cat);
                for ($m = 1; $m <= 12; $m++) {
                    $activeClass = ($m == $month) ? 'active' : '';
                    $url = '?month='.$m.'&year='.$year.'&categoria='.$filter_encoded;
                    echo '<a href="'.$url.'" class="month-grid-item '.$activeClass.'" data-month="'.$m.'">'.$month_names[$m].'</a>';
                }
                ?>
            </div>
        </div>
    </div>

    <!-- Modal Entrenamientos -->
    <div class="modal-overlay" id="modal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-date" id="modalDate"></div>
                <button class="modal-close" onclick="closeModal()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body" id="modalBody"></div>
        </div>    </div>

    <script>
        var logsData = <?php echo $logs_json; ?>;
        var categoryColors = <?php echo $colors_json; ?>;
        var categoryIcons = <?php echo $icons_json; ?>;
        var currentYear = <?php echo $year; ?>;
        var currentMonth = <?php echo $month; ?>;
        var filterCat = '<?php echo addslashes($filter_cat); ?>';
        
        function toggleMenu() {
            document.getElementById('sidebar').classList.toggle('open');
            document.getElementById('overlay').classList.toggle('active');
        }

        function openMonthModal() {
            document.getElementById('monthModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeMonthModal() {
            document.getElementById('monthModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        function changeYear(delta) {
            currentYear += delta;
            document.getElementById('yearDisplay').textContent = currentYear;
            updateMonthLinks();
        }

        function updateMonthLinks() {
            var items = document.querySelectorAll('.month-grid-item');
            var filterEncoded = encodeURIComponent(filterCat);
            
            for (var i = 0; i < items.length; i++) {
                var m = items[i].getAttribute('data-month');
                var url = '?month=' + m + '&year=' + currentYear + '&categoria=' + filterEncoded;
                items[i].href = url;
                
                // Mantener clase active si es el mes actual
                if (parseInt(m) === currentMonth && currentYear === <?php echo $year; ?>) {
                    items[i].classList.add('active');
                } else {
                    items[i].classList.remove('active');
                }
            }
        }

        function openDayModal(date) {            if (!logsData[date] || logsData[date].length === 0) {
                var modal = document.getElementById('modal');
                var modalDate = document.getElementById('modalDate');
                var modalBody = document.getElementById('modalBody');
                
                var parts = date.split('-');
                var meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
                modalDate.textContent = parseInt(parts[2]) + ' de ' + meses[parseInt(parts[1])-1] + ' de ' + parts[0];
                modalBody.innerHTML = '<div class="empty-modal"><i class="fas fa-bed fa-3x" style="margin-bottom:15px;color:#cbd5e0;"></i><p>No hay entrenamientos registrados para este día.</p></div>';
                modal.classList.add('active');
                document.body.style.overflow = 'hidden';
                return;
            }
            
            var modal = document.getElementById('modal');
            var modalDate = document.getElementById('modalDate');
            var modalBody = document.getElementById('modalBody');
            
            var parts = date.split('-');
            var meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
            modalDate.textContent = parseInt(parts[2]) + ' de ' + meses[parseInt(parts[1])-1] + ' de ' + parts[0];
            
            var html = '';
            for (var i = 0; i < logsData[date].length; i++) {
                var log = logsData[date][i];
                var cat = log.categoria || 'General';
                var color = categoryColors[cat.toLowerCase()] || '#4a5568';
                var icon = categoryIcons[cat.toLowerCase()] || '📅';
                var rating = '';
                if (log.rating && parseInt(log.rating) > 0) {
                    var r = parseInt(log.rating);
                    for (var s = 0; s < r; s++) rating += '⭐';
                }
                
                html += '<div class="workout-card" style="border-left-color:' + color + '">';
                html += '<div class="workout-card-header">';
                html += '<div class="workout-name">' + icon + ' ' + (log.rutina_nombre || 'Entrenamiento') + '</div>';
                html += '<div class="workout-time"><i class="fas fa-clock"></i> ' + (log.time || '--:--') + '</div>';
                html += '</div>';
                html += '<div class="workout-details">';
                html += '<span class="detail-pill" style="color:' + color + ';border:1px solid ' + color + '20;background:' + color + '10">' + cat + '</span>';
                html += '<span class="detail-pill">⏱ ' + (log.duration_min || 0) + ' min</span>';
                if (rating) html += '<span class="detail-pill">' + rating + '</span>';
                html += '</div>';
                if (log.notes) html += '<div class="workout-notes">"' + log.notes + '"</div>';
                html += '</div>';
            }
            
            modalBody.innerHTML = html;
            modal.classList.add('active');            document.body.style.overflow = 'hidden';
        }

        function closeModal() {
            document.getElementById('modal').classList.remove('active');
            document.body.style.overflow = '';
        }

        document.getElementById('monthModal').addEventListener('click', function(e) {
            if (e.target === this) closeMonthModal();
        });

        document.getElementById('modal').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
    </script>
</body>
</html>