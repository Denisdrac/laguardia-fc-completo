<?php
// FORZAR UTF-8 - SIN SÍMBOLOS RAROS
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
    
    // Obtener ID del jugador
    $stmt = $pdo->prepare("SELECT id FROM players WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $player_id = $stmt->fetchColumn();
    
    // Obtener dieta activa
    $stmt = $pdo->prepare("
        SELECT 
            da.*,
            dt.nombre as template_nombre,
            dt.tipo as tipo_dieta,
            DATEDIFF(da.fecha_fin, CURDATE()) as dias_restantes,
            DATEDIFF(CURDATE(), da.fecha_inicio) as dias_transcurridos
        FROM diet_assignments da
        JOIN diet_templates dt ON da.template_id = dt.id
        WHERE da.player_id = ? AND da.estado = 'activa'
        ORDER BY da.fecha_inicio DESC
        LIMIT 1
    ");
    $stmt->execute([$player_id]);
    $dieta = $stmt->fetch();
    
    $dias_plan = [];
    $stats = ['total_dias' => 0, 'completados' => 0, 'racha' => 0, 'adherencia' => 0];
    
    if ($dieta) {
        $dias_totales = $dieta['dias_totales'];
        
        // Obtener plan de comidas        $stmt = $pdo->prepare("
            SELECT dmp.dia_numero,
                   m1.nombre as desayuno,
                   m2.nombre as almuerzo,
                   m3.nombre as merienda,
                   m4.nombre as cena,
                   dmp.agua_litros as agua_meta
            FROM daily_meal_plans dmp
            LEFT JOIN meal_library m1 ON dmp.desayuno_id = m1.id
            LEFT JOIN meal_library m2 ON dmp.almuerzo_id = m2.id
            LEFT JOIN meal_library m3 ON dmp.merienda_id = m3.id
            LEFT JOIN meal_library m4 ON dmp.cena_id = m4.id
            WHERE dmp.template_id = ?
            ORDER BY dmp.dia_numero ASC
        ");
        $stmt->execute([$dieta['template_id']]);
        $dias_plan = $stmt->fetchAll();
        
        // Obtener logs
        $stmt = $pdo->prepare("
            SELECT dia_numero, desayuno_completado, almuerzo_completado, 
                   merienda_completado, cena_completado, agua_litros
            FROM diet_daily_log
            WHERE assignment_id = ?
        ");
        $stmt->execute([$dieta['id']]);
        $logs_raw = $stmt->fetchAll();
        
        $logs = [];
        foreach ($logs_raw as $log) {
            $logs[$log['dia_numero']] = $log;
        }
        
        // Fusionar datos
        $dias_completados_count = 0;
        $total_meals_completed = 0;
        
        foreach ($dias_plan as &$dia) {
            $dia_num = $dia['dia_numero'];
            $log = isset($logs[$dia_num]) ? $logs[$dia_num] : null;
            
            $dia['completado'] = 0;
            if ($log) {
                $dia['completado'] = $log['desayuno_completado'] + $log['almuerzo_completado'] + 
                                     $log['merienda_completado'] + $log['cena_completado'];
                $dia['agua_real'] = $log['agua_litros'];
            } else {
                $dia['agua_real'] = 0;
            }
                        if ($dia['completado'] >= 3) {
                $dias_completados_count++;
            }
            $total_meals_completed += $dia['completado'];
        }
        unset($dia);
        
        $total_meals = $dias_totales * 4;
        $adherencia = $total_meals > 0 ? round(($total_meals_completed / $total_meals) * 100) : 0;
        
        // Calcular racha
        $racha = 0;
        for ($i = $dias_totales; $i >= 1; $i--) {
            $d = isset($dias_plan[$i-1]) ? $dias_plan[$i-1] : null;
            if ($d && $d['completado'] >= 3) {
                $racha++;
            } else {
                break;
            }
        }
        
        $stats = [
            'total_dias' => $dias_totales,
            'completados' => $dias_completados_count,
            'racha' => $racha,
            'adherencia' => $adherencia
        ];
    }
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $dieta = null;
    $dias_plan = [];
    $stats = ['total_dias' => 0, 'completados' => 0, 'racha' => 0, 'adherencia' => 0];
}

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_meal' && $dieta) {
    try {
        $dia_num = (int)$_POST['dia'];
        $dieta_id = (int)$_POST['dieta_id'];
        
        $meals = ['desayuno', 'almuerzo', 'merienda', 'cena'];
        foreach ($meals as $meal) {
            $state = isset($_POST['state_' . $meal]) ? (int)$_POST['state_' . $meal] : 0;
            
            $stmt = $pdo->prepare("SELECT id FROM diet_daily_log WHERE assignment_id = ? AND dia_numero = ?");
            $stmt->execute([$dieta_id, $dia_num]);
            $log = $stmt->fetch();
                        if ($log) {
                $stmt = $pdo->prepare("UPDATE diet_daily_log SET {$meal}_completado = ? WHERE id = ?");
                $stmt->execute([$state, $log['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO diet_daily_log (assignment_id, dia_numero, fecha, {$meal}_completado) VALUES (?, ?, CURDATE(), ?)");
                $stmt->execute([$dieta_id, $dia_num, $state]);
            }
        }
        
        header("Location: mi-dieta.php?msg=comida_actualizada");
        exit;
        
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

$success_msg = isset($_GET['msg']) ? $_GET['msg'] : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mi Dieta - La Guardia FC</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #1e3c72; --primary-dark: #162e5a;
            --success: #10b981; --success-dark: #059669;
            --warning: #f59e0b; --danger: #ef4444; --water: #0ea5e9;
            --bg-gradient: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            --card-bg: #ffffff; --text-primary: #1e293b; --text-secondary: #64748b;
            --border: #e2e8f0; --shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            --radius: 16px; --radius-sm: 12px; --radius-lg: 24px;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--bg-gradient); min-height: 100vh; color: var(--text-primary);
        }
        .mobile-header { display: none; position: fixed; top: 0; left: 0; right: 0; height: 60px;
            background: var(--bg-gradient); color: white; padding: 0 15px; display: flex;
            align-items: center; justify-content: space-between; z-index: 1000; }
        .mobile-header .menu-btn { background: none; border: none; color: white; font-size: 24px; cursor: pointer; }
        .mobile-header .logo { font-size: 18px; font-weight: 700; }
        .mobile-header .user-avatar { width: 36px; height: 36px; border-radius: 50%; background: rgba(255,255,255,0.2);
            display: flex; align-items: center; justify-content: center; font-weight: 700; }
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;            background: rgba(0,0,0,0.5); z-index: 1001; }
        .sidebar-overlay.active { display: block; }
        .sidebar { position: fixed; left: 20px; top: 20px; bottom: 20px; width: 280px;
            background: var(--card-bg); border-radius: var(--radius-lg); padding: 30px 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1); overflow-y: auto; z-index: 1002; transition: transform 0.3s ease; }
        .close-sidebar { display: none; position: absolute; top: 15px; right: 15px;
            background: none; border: none; color: var(--text-secondary); font-size: 20px; cursor: pointer; }
        .brand { text-align: center; margin-bottom: 35px; padding-bottom: 25px; border-bottom: 2px solid var(--border); }
        .brand-icon { width: 70px; height: 70px; background: var(--bg-gradient); border-radius: var(--radius);
            display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: var(--primary); }
        .brand p { color: var(--text-secondary); font-size: 11px; }
        .nav-menu { list-style: none; }
        .nav-item { margin-bottom: 6px; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 12px 16px;
            color: var(--text-secondary); text-decoration: none; border-radius: var(--radius-sm);
            font-weight: 600; font-size: 14px; transition: all 0.2s; }
        .nav-link:hover, .nav-link.active { background: var(--primary); color: white; }
        .nav-link i { width: 20px; text-align: center; }
        .logout-btn { margin-top: 30px; }
        .logout-btn .nav-link { background: var(--danger); color: white; justify-content: center; }
        .main-content { margin-left: 320px; padding: 40px; }
        .page-header { margin-bottom: 30px; }
        .page-header h2 { font-size: 28px; color: white; font-weight: 700; margin-bottom: 6px; }
        .page-header p { color: rgba(255,255,255,0.9); font-size: 14px; }
        .stats-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 15px; margin-bottom: 30px; }
        .stat-mini { background: var(--card-bg); border-radius: var(--radius); padding: 16px; text-align: center; }
        .stat-mini .val { font-size: 24px; font-weight: 800; color: var(--primary); }
        .stat-mini .label { font-size: 12px; color: var(--text-secondary); margin-top: 4px; }
        
        /* CALENDARIO */
        .calendar-nav { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 10px; margin-bottom: 20px; scrollbar-width: none; }
        .calendar-nav::-webkit-scrollbar { display: none; }
        .day-btn { flex: 0 0 auto; width: 48px; height: 48px; border-radius: 50%; border: 2px solid var(--border);
            background: var(--card-bg); color: var(--text-secondary); font-weight: 600; font-size: 14px;
            display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; }
        .day-btn:hover { border-color: var(--primary); color: var(--primary); }
        .day-btn.active { background: var(--primary); border-color: var(--primary); color: white; }
        .day-btn.completed { background: var(--success); border-color: var(--success); color: white; }
        .day-btn.today { position: relative; }
        .day-btn.today::after { content: ''; position: absolute; bottom: -4px; width: 6px; height: 6px;
            background: var(--warning); border-radius: 50%; }
        
        .days-list { display: flex; flex-direction: column; gap: 16px; }
        .day-card { background: var(--card-bg); border-radius: var(--radius); padding: 20px; box-shadow: var(--shadow);
            transition: all 0.2s; border-left: 4px solid var(--border); }
        .day-card:hover { transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .day-card.completed { border-left-color: var(--success); }
        .day-card.partial { border-left-color: var(--warning); }        .day-card.missed { border-left-color: var(--danger); }
        
        .day-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
        .day-title { font-weight: 700; font-size: 16px; color: var(--text-primary); display: flex; align-items: center; gap: 8px; }
        .day-badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .badge-ok { background: #dcfce7; color: #166534; }
        .badge-warn { background: #fef3c7; color: #92400e; }
        .badge-fail { background: #fef2f2; color: #991b1b; }
        
        .meals-preview { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
        .meal-preview { display: flex; align-items: center; gap: 10px; padding: 10px; background: #f8fafc; border-radius: var(--radius-sm); }
        .meal-preview-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 14px; }
        .meal-preview-name { font-size: 13px; font-weight: 600; color: var(--text-primary); }
        .meal-preview-status { margin-left: auto; font-size: 12px; }
        .status-ok { color: var(--success); }
        .status-no { color: var(--border); }
        .btn-detail { width: 100%; margin-top: 16px; padding: 10px; background: var(--border); color: var(--text-primary);
            border: none; border-radius: var(--radius-sm); font-weight: 600; font-size: 13px; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 6px; transition: all 0.2s; }
        .btn-detail:hover { background: #cbd5e1; }
        
        /* MODALES */
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6);
            backdrop-filter: blur(4px); z-index: 2000; align-items: center; justify-content: center; padding: 20px; opacity: 0; transition: opacity 0.2s; }
        .modal.active { display: flex; opacity: 1; }
        .modal-content { background: var(--card-bg); border-radius: var(--radius-lg); width: 100%; max-width: 450px;
            max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1); transform: translateY(20px); transition: transform 0.3s; }
        .modal.active .modal-content { transform: translateY(0); }
        .modal-header { padding: 20px 24px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
        .modal-title { font-size: 18px; font-weight: 700; color: var(--text-primary); display: flex; align-items: center; gap: 10px; }
        .modal-close { width: 32px; height: 32px; border-radius: 50%; background: var(--border); border: none;
            color: var(--text-secondary); cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s; }
        .modal-close:hover { background: var(--danger); color: white; }
        .modal-body { padding: 24px; }
        
        .meal-detail-row { display: flex; justify-content: space-between; align-items: center; padding: 14px 0; border-bottom: 1px solid var(--border); }
        .meal-detail-row:last-child { border-bottom: none; }
        .meal-detail-left { display: flex; align-items: center; gap: 12px; }
        .meal-detail-icon { width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; }
        .meal-detail-name { font-weight: 600; font-size: 14px; }
        .meal-detail-type { font-size: 12px; color: var(--text-secondary); }
        .btn-toggle { padding: 6px 12px; border-radius: 20px; border: 2px solid var(--border); background: white;
            color: var(--text-secondary); font-size: 12px; font-weight: 600; cursor: pointer; transition: all 0.2s; }
        .btn-toggle:hover { border-color: var(--primary); color: var(--primary); }
        .btn-toggle.active { background: var(--success); border-color: var(--success); color: white; }
        .water-section { margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--border); }
        .water-bar { height: 8px; background: var(--border); border-radius: 4px; overflow: hidden; margin: 8px 0; }
        .water-fill { height: 100%; background: var(--water); border-radius: 4px; }
        
        .empty-state { background: var(--card-bg); border-radius: var(--radius); padding: 60px 20px; text-align: center; }        .empty-state i { font-size: 64px; color: var(--text-secondary); opacity: 0.3; margin-bottom: 20px; }
        .empty-state h3 { color: var(--text-primary); margin-bottom: 10px; }
        .empty-state p { color: var(--text-secondary); font-size: 14px; }
        .alert { padding: 14px 18px; border-radius: var(--radius-sm); margin-bottom: 20px; }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .btn-submit { width: 100%; padding: 14px; background: var(--primary); color: white; border: none;
            border-radius: var(--radius-sm); font-size: 15px; font-weight: 600; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 20px; }
        .btn-submit:hover { background: var(--primary-dark); transform: translateY(-1px); }
        
        @media (max-width: 1024px) {
            .mobile-header { display: flex; }
            .sidebar { left: 0; top: 0; bottom: 0; width: 280px; border-radius: 0; transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .close-sidebar { display: block; }
            .main-content { margin-left: 0; margin-top: 60px; padding: 20px 15px; }
        }
        @media (max-width: 768px) {
            .stats-row { grid-template-columns: repeat(2, 1fr); }
            .meals-preview { grid-template-columns: 1fr; }
            .modal-content { max-width: 100%; margin: 10px; }
        }
    </style>
</head>
<body>
    <header class="mobile-header">
        <button class="menu-btn" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-futbol"></i> La Guardia FC</div>
        <div class="user-avatar"><?php echo strtoupper(substr($player_name, 0, 1)); ?></div>
    </header>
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
            <li class="nav-item"><a href="mi-rutinas.php" class="nav-link"><i class="fas fa-dumbbell"></i> Mi Rutinas</a></li>
            <li class="nav-item"><a href="mi-dieta.php" class="nav-link active"><i class="fas fa-apple-alt"></i> Mi Dieta</a></li>
            <li class="nav-item"><a href="mi-progreso.php" class="nav-link"><i class="fas fa-chart-line"></i> Mi Progreso</a></li>
            <li class="nav-item"><a href="mensajes.php" class="nav-link"><i class="fas fa-envelope"></i> Mensajes</a></li>
            <li class="nav-item"><a href="perfil.php" class="nav-link"><i class="fas fa-user"></i> Mi Perfil</a></li>
        </ul>
        <div class="logout-btn">
            <a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesion</a>
        </div>    </aside>

    <main class="main-content">
        <div class="page-header">
            <h2><i class="fas fa-calendar-alt"></i> Mi Plan de Alimentacion</h2>
            <p>Seguimiento de tu dieta asignada</p>
        </div>

        <?php if (isset($success_msg) && $success_msg === 'comida_actualizada'): ?>
            <div class="alert alert-success">Estado actualizado correctamente</div>
        <?php endif; ?>

        <?php if (!$dieta): ?>
            <div class="empty-state">
                <i class="fas fa-utensils"></i>
                <h3>Sin dieta activa</h3>
                <p>No tienes un plan de alimentacion asignado.<br>Contacta a tu entrenador para que te asigne una dieta.</p>
            </div>
        <?php else: ?>
            <div class="stats-row">
                <div class="stat-mini">
                    <div class="val"><?php echo $stats['adherencia']; ?>%</div>
                    <div class="label">Adherencia</div>
                </div>
                <div class="stat-mini">
                    <div class="val"><?php echo $stats['racha']; ?></div>
                    <div class="label">Dias Racha</div>
                </div>
                <div class="stat-mini">
                    <div class="val"><?php echo $stats['completados']; ?>/<?php echo $stats['total_dias']; ?></div>
                    <div class="label">Dias Completados</div>
                </div>
                <div class="stat-mini">
                    <div class="val"><?php echo $dieta['dias_restantes']; ?></div>
                    <div class="label">Dias Restantes</div>
                </div>
            </div>

            <!-- NAVEGACION DE DIAS -->
            <div class="calendar-nav" id="dayNav">
                <?php for ($i = 1; $i <= $dias_totales; $i++): 
                    $d = isset($dias_plan[$i-1]) ? $dias_plan[$i-1] : null;
                    $status = $d ? ($d['completado'] >= 3 ? 'completed' : ($d['completado'] > 0 ? 'partial' : '')) : '';
                    $isToday = $i === ($dieta['dias_transcurridos'] + 1) ? 'today' : '';
                ?>
                    <button class="day-btn <?php echo $status; ?> <?php echo $isToday; ?>" onclick="scrollToDay(<?php echo $i; ?>)">
                        <?php echo $i; ?>
                    </button>
                <?php endfor; ?>
            </div>
            <!-- LISTA DE DIAS -->
            <div class="days-list">
                <?php foreach ($dias_plan as $idx => $d): 
                    $statusClass = $d['completado'] >= 3 ? 'completed' : ($d['completado'] > 0 ? 'partial' : 'missed');
                    $badgeText = $d['completado'] >= 3 ? 'Cumplido' : ($d['completado'] > 0 ? 'Parcial' : 'Pendiente');
                    $badgeClass = $d['completado'] >= 3 ? 'badge-ok' : ($d['completado'] > 0 ? 'badge-warn' : 'badge-fail');
                ?>
                <div class="day-card <?php echo $statusClass; ?>" id="day-<?php echo $d['dia_numero']; ?>">
                    <div class="day-header">
                        <div class="day-title">
                            <i class="fas fa-calendar-day" style="color: var(--primary);"></i>
                            Dia <?php echo $d['dia_numero']; ?>
                        </div>
                        <span class="day-badge <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span>
                    </div>
                    
                    <div class="meals-preview">
                        <div class="meal-preview">
                            <div class="meal-preview-icon" style="background: #fef3c7; color: #d97706;"><i class="fas fa-coffee"></i></div>
                            <div>
                                <div class="meal-preview-name"><?php echo htmlspecialchars($d['desayuno'] ?? '-'); ?></div>
                                <div class="meal-preview-status <?php echo ($d['completado'] >= 1 && $d['desayuno']) ? 'status-ok' : 'status-no'; ?>">
                                    <i class="fas <?php echo ($d['completado'] >= 1 && $d['desayuno']) ? 'fa-check-circle' : 'fa-circle'; ?>"></i>
                                </div>
                            </div>
                        </div>
                        <div class="meal-preview">
                            <div class="meal-preview-icon" style="background: #dcfce7; color: #16a34a;"><i class="fas fa-utensils"></i></div>
                            <div>
                                <div class="meal-preview-name"><?php echo htmlspecialchars($d['almuerzo'] ?? '-'); ?></div>
                                <div class="meal-preview-status <?php echo ($d['completado'] >= 2) ? 'status-ok' : 'status-no'; ?>">
                                    <i class="fas <?php echo ($d['completado'] >= 2) ? 'fa-check-circle' : 'fa-circle'; ?>"></i>
                                </div>
                            </div>
                        </div>
                        <div class="meal-preview">
                            <div class="meal-preview-icon" style="background: #fce7f3; color: #db2777;"><i class="fas fa-cookie"></i></div>
                            <div>
                                <div class="meal-preview-name"><?php echo htmlspecialchars($d['merienda'] ?? '-'); ?></div>
                                <div class="meal-preview-status <?php echo ($d['completado'] >= 3) ? 'status-ok' : 'status-no'; ?>">
                                    <i class="fas <?php echo ($d['completado'] >= 3) ? 'fa-check-circle' : 'fa-circle'; ?>"></i>
                                </div>
                            </div>
                        </div>
                        <div class="meal-preview">
                            <div class="meal-preview-icon" style="background: #dbeafe; color: #2563eb;"><i class="fas fa-moon"></i></div>
                            <div>
                                <div class="meal-preview-name"><?php echo htmlspecialchars($d['cena'] ?? '-'); ?></div>
                                <div class="meal-preview-status <?php echo ($d['completado'] >= 4) ? 'status-ok' : 'status-no'; ?>">                                    <i class="fas <?php echo ($d['completado'] >= 4) ? 'fa-check-circle' : 'fa-circle'; ?>"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <button class="btn-detail" onclick="openDayModal(<?php echo $d['dia_numero']; ?>, '<?php echo htmlspecialchars($d['desayuno'] ?? '', ENT_QUOTES); ?>', '<?php echo htmlspecialchars($d['almuerzo'] ?? '', ENT_QUOTES); ?>', '<?php echo htmlspecialchars($d['merienda'] ?? '', ENT_QUOTES); ?>', '<?php echo htmlspecialchars($d['cena'] ?? '', ENT_QUOTES); ?>', <?php echo $d['agua_meta']; ?>, <?php echo $d['agua_real']; ?>, <?php echo (int)$d['completado']; ?>)">
                        <i class="fas fa-ellipsis-h"></i> Ver detalle y marcar
                    </button>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- MODAL: DETALLE DEL DIA -->
    <div class="modal" id="dayModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title"><i class="fas fa-calendar-day"></i> <span id="modalDayTitle">Dia 1</span></div>
                <button class="modal-close" onclick="closeModals()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="dayForm">
                    <input type="hidden" name="action" value="toggle_meal">
                    <input type="hidden" name="dieta_id" value="<?php echo isset($dieta['id']) ? $dieta['id'] : 0; ?>">
                    <input type="hidden" name="dia" id="modalDayNum">
                    
                    <?php $meals = [
                        'desayuno' => ['icon' => 'fa-coffee', 'color' => '#d97706', 'bg' => '#fef3c7', 'label' => 'Desayuno'], 
                        'almuerzo' => ['icon' => 'fa-utensils', 'color' => '#16a34a', 'bg' => '#dcfce7', 'label' => 'Almuerzo'], 
                        'merienda' => ['icon' => 'fa-cookie', 'color' => '#db2777', 'bg' => '#fce7f3', 'label' => 'Merienda'], 
                        'cena' => ['icon' => 'fa-moon', 'color' => '#2563eb', 'bg' => '#dbeafe', 'label' => 'Cena']
                    ]; ?>
                    
                    <?php foreach ($meals as $key => $m): ?>
                    <div class="meal-detail-row">
                        <div class="meal-detail-left">
                            <div class="meal-detail-icon" style="background: <?php echo $m['bg']; ?>; color: <?php echo $m['color']; ?>;">
                                <i class="fas <?php echo $m['icon']; ?>"></i>
                            </div>
                            <div>
                                <div class="meal-detail-name" id="modal-<?php echo $key; ?>-name">Cargando...</div>
                                <div class="meal-detail-type"><?php echo $m['label']; ?></div>
                            </div>
                        </div>
                        <button type="button" class="btn-toggle" id="btn-<?php echo $key; ?>" onclick="toggleMeal('<?php echo $key; ?>')">
                            <i class="fas fa-circle"></i> No
                        </button>
                    </div>                    <?php endforeach; ?>
                    
                    <div class="water-section">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                            <strong><i class="fas fa-tint" style="color: var(--water);"></i> Agua</strong>
                            <span id="modal-water-text">0 / 2.5 L</span>
                        </div>
                        <div class="water-bar">
                            <div class="water-fill" id="modal-water-bar" style="width: 0%"></div>
                        </div>
                        <div style="font-size: 12px; color: var(--text-secondary); text-align: center; margin-top: 4px;">
                            Meta: <span id="modal-water-meta">2.5</span> L
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-save"></i> Guardar Cambios
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function toggleMenu() {
            document.getElementById('sidebar').classList.toggle('open');
            document.getElementById('overlay').classList.toggle('active');
        }
        function closeModals() {
            var modals = document.querySelectorAll('.modal');
            for (var i = 0; i < modals.length; i++) {
                modals[i].classList.remove('active');
            }
            document.body.style.overflow = '';
        }
        var modals = document.querySelectorAll('.modal');
        for (var i = 0; i < modals.length; i++) {
            modals[i].addEventListener('click', function(e) {
                if (e.target === this) closeModals();
            });
        }
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeModals();
        });

        function scrollToDay(day) {
            var el = document.getElementById('day-' + day);
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                el.style.transform = 'scale(1.02)';                setTimeout(function() { el.style.transform = ''; }, 300);
            }
        }

        function openDayModal(day, des, alm, mer, cen, waterMeta, waterReal, completedCount) {
            document.getElementById('modalDayTitle').textContent = 'Dia ' + day;
            document.getElementById('modalDayNum').value = day;
            
            document.getElementById('modal-desayuno-name').textContent = des || 'No definida';
            document.getElementById('modal-almuerzo-name').textContent = alm || 'No definida';
            document.getElementById('modal-merienda-name').textContent = mer || 'No definida';
            document.getElementById('modal-cena-name').textContent = cen || 'No definida';
            
            document.getElementById('modal-water-meta').textContent = waterMeta;
            document.getElementById('modal-water-text').textContent = waterReal + ' / ' + waterMeta + ' L';
            document.getElementById('modal-water-bar').style.width = Math.min(100, (waterReal / waterMeta) * 100) + '%';
            
            updateToggleButtons(completedCount);
            document.getElementById('dayModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        var currentCompletion = 0;
        function updateToggleButtons(count) {
            currentCompletion = count;
            var meals = ['desayuno', 'almuerzo', 'merienda', 'cena'];
            for (var i = 0; i < meals.length; i++) {
                var m = meals[i];
                var btn = document.getElementById('btn-' + m);
                var isDone = i < count;
                btn.className = 'btn-toggle' + (isDone ? ' active' : '');
                btn.innerHTML = isDone ? '<i class="fas fa-check"></i> Si' : '<i class="fas fa-circle"></i> No';
            }
        }

        function toggleMeal(type) {
            var meals = ['desayuno', 'almuerzo', 'merienda', 'cena'];
            var idx = -1;
            for (var i = 0; i < meals.length; i++) {
                if (meals[i] === type) { idx = i; break; }
            }
            if (idx === -1) return;
            
            if (currentCompletion > idx) {
                currentCompletion--;
            } else {
                currentCompletion = idx + 1;
            }
            updateToggleButtons(currentCompletion);
                        var form = document.getElementById('dayForm');
            var oldInputs = form.querySelectorAll('input[name^="state_"]');
            for (var i = 0; i < oldInputs.length; i++) {
                oldInputs[i].remove();
            }
            for (var i = 0; i < meals.length; i++) {
                var m = meals[i];
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'state_' + m;
                input.value = (i < currentCompletion) ? '1' : '0';
                form.appendChild(input);
            }
        }

        document.getElementById('dayForm').addEventListener('submit', function(e) {
            var btn = this.querySelector('button[type="submit"]');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Guardando...';
            btn.disabled = true;
        });
    </script>
</body>
</html>