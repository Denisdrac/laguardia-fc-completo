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

$player_name = $_SESSION['user_name'] ?? 'Jugador';
$dieta = null;
$dias_plan = [];
$stats = ['total_dias' => 0, 'completados' => 0, 'racha' => 0, 'adherencia' => 0];
$dias_totales = 0;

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
    if ($player_id) {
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
        
        if ($dieta) {
            $dias_totales = $dieta['dias_totales'];            
            // Obtener plan de comidas
            $stmt = $pdo->prepare("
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
                    $dia['agua_real'] = 0;                }
                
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
    }
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Dieta - La Guardia FC</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #1e3c72; --primary-dark: #162e5a;
            --success: #10b981; --warning: #f59e0b; --danger: #ef4444; --water: #0ea5e9;
            --bg-gradient: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            --card-bg: #ffffff; --text-primary: #1e293b; --text-secondary: #64748b;
            --border: #e2e8f0; --radius: 16px; --radius-sm: 12px;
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
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5); z-index: 1001; }
        .sidebar-overlay.active { display: block; }        .sidebar { position: fixed; left: 20px; top: 20px; bottom: 20px; width: 280px;
            background: var(--card-bg); border-radius: 24px; padding: 30px 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1); overflow-y: auto; z-index: 1002; }
        .close-sidebar { display: none; position: absolute; top: 15px; right: 15px;
            background: none; border: none; color: var(--text-secondary); font-size: 20px; cursor: pointer; }
        .brand { text-align: center; margin-bottom: 35px; padding-bottom: 25px; border-bottom: 2px solid var(--border); }
        .brand-icon { width: 70px; height: 70px; background: var(--bg-gradient); border-radius: 16px;
            display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: var(--primary); }
        .brand p { color: var(--text-secondary); font-size: 11px; }
        .nav-menu { list-style: none; }
        .nav-item { margin-bottom: 6px; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 12px 16px;
            color: var(--text-secondary); text-decoration: none; border-radius: 12px;
            font-weight: 600; font-size: 14px; }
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
        .calendar-nav { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 10px; margin-bottom: 20px; }
        .day-btn { flex: 0 0 auto; width: 48px; height: 48px; border-radius: 50%; border: 2px solid var(--border);
            background: var(--card-bg); color: var(--text-secondary); font-weight: 600; font-size: 14px;
            display: flex; align-items: center; justify-content: center; cursor: pointer; }
        .day-btn.completed { background: var(--success); border-color: var(--success); color: white; }
        .day-btn.today { position: relative; }
        .day-btn.today::after { content: ''; position: absolute; bottom: -4px; width: 6px; height: 6px;
            background: var(--warning); border-radius: 50%; }
        .days-list { display: flex; flex-direction: column; gap: 16px; }
        .day-card { background: var(--card-bg); border-radius: var(--radius); padding: 20px; }
        .day-card.completed { border-left: 4px solid var(--success); }
        .day-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
        .day-title { font-weight: 700; font-size: 16px; }
        .meals-preview { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
        .meal-preview { display: flex; align-items: center; gap: 10px; padding: 10px; background: #f8fafc; border-radius: var(--radius-sm); }
        .btn-detail { width: 100%; margin-top: 16px; padding: 10px; background: var(--border); border: none;
            border-radius: var(--radius-sm); font-weight: 600; cursor: pointer; }
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6);
            z-index: 2000; align-items: center; justify-content: center; padding: 20px; }
        .modal.active { display: flex; }
        .modal-content { background: var(--card-bg); border-radius: var(--radius); width: 100%; max-width: 450px;
            max-height: 90vh; overflow-y: auto; padding: 24px; }        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid var(--border); }
        .modal-title { font-size: 18px; font-weight: 700; }
        .modal-close { background: none; border: none; font-size: 24px; cursor: pointer; }
        .meal-row { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--border); }
        .meal-row:last-child { border-bottom: none; }
        .btn-toggle { padding: 6px 12px; border: 2px solid var(--border); background: white; border-radius: 20px; cursor: pointer; }
        .btn-toggle.active { background: var(--success); border-color: var(--success); color: white; }
        .empty-state { background: var(--card-bg); border-radius: var(--radius); padding: 60px 20px; text-align: center; }
        .empty-state i { font-size: 64px; color: var(--text-secondary); opacity: 0.3; margin-bottom: 20px; }
        .alert { padding: 14px; border-radius: 12px; margin-bottom: 20px; background: #f0fdf4; color: #166534; }
        .btn-submit { width: 100%; padding: 14px; background: var(--primary); color: white; border: none;
            border-radius: var(--radius-sm); font-weight: 600; margin-top: 20px; cursor: pointer; }
        @media (max-width: 1024px) {
            .mobile-header { display: flex; }
            .sidebar { left: 0; top: 0; bottom: 0; width: 280px; border-radius: 0; transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .close-sidebar { display: block; }
            .main-content { margin-left: 0; margin-top: 60px; padding: 20px 15px; }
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
        </div>
    </aside>

    <main class="main-content">        <div class="page-header">
            <h2><i class="fas fa-calendar-alt"></i> Mi Plan de Alimentacion</h2>
            <p>Seguimiento de tu dieta</p>
        </div>

        <?php if (isset($success_msg) && $success_msg === 'comida_actualizada'): ?>
            <div class="alert">Estado actualizado</div>
        <?php endif; ?>

        <?php if (!$dieta): ?>
            <div class="empty-state">
                <i class="fas fa-utensils"></i>
                <h3>Sin dieta activa</h3>
                <p>Contacta a tu entrenador para que te asigne una dieta</p>
            </div>
        <?php else: ?>
            <div class="stats-row">
                <div class="stat-mini"><div class="val"><?php echo $stats['adherencia']; ?>%</div><div class="label">Adherencia</div></div>
                <div class="stat-mini"><div class="val"><?php echo $stats['racha']; ?></div><div class="label">Dias Racha</div></div>
                <div class="stat-mini"><div class="val"><?php echo $stats['completados']; ?>/<?php echo $stats['total_dias']; ?></div><div class="label">Completados</div></div>
                <div class="stat-mini"><div class="val"><?php echo $dieta['dias_restantes']; ?></div><div class="label">Restantes</div></div>
            </div>

            <div class="calendar-nav">
                <?php for ($i = 1; $i <= $dias_totales; $i++): 
                    $d = isset($dias_plan[$i-1]) ? $dias_plan[$i-1] : null;
                    $status = $d && $d['completado'] >= 3 ? 'completed' : '';
                    $isToday = $i === ($dieta['dias_transcurridos'] + 1) ? 'today' : '';
                ?>
                    <button class="day-btn <?php echo $status; ?> <?php echo $isToday; ?>" onclick="scrollToDay(<?php echo $i; ?>)"><?php echo $i; ?></button>
                <?php endfor; ?>
            </div>

            <div class="days-list">
                <?php foreach ($dias_plan as $d): 
                    $statusClass = $d['completado'] >= 3 ? 'completed' : '';
                ?>
                <div class="day-card <?php echo $statusClass; ?>" id="day-<?php echo $d['dia_numero']; ?>">
                    <div class="day-header">
                        <div class="day-title">Dia <?php echo $d['dia_numero']; ?></div>
                        <span><?php echo $d['completado'] >= 3 ? '✓' : '○'; ?></span>
                    </div>
                    <div class="meals-preview">
                        <div class="meal-preview"><i class="fas fa-coffee"></i> <span><?php echo htmlspecialchars($d['desayuno'] ?? '-'); ?></span></div>
                        <div class="meal-preview"><i class="fas fa-utensils"></i> <span><?php echo htmlspecialchars($d['almuerzo'] ?? '-'); ?></span></div>
                        <div class="meal-preview"><i class="fas fa-cookie"></i> <span><?php echo htmlspecialchars($d['merienda'] ?? '-'); ?></span></div>
                        <div class="meal-preview"><i class="fas fa-moon"></i> <span><?php echo htmlspecialchars($d['cena'] ?? '-'); ?></span></div>
                    </div>
                    <button class="btn-detail" onclick="openModal(<?php echo $d['dia_numero']; ?>)">Ver detalle</button>
                </div>                <?php endforeach; ?>
            </div>

            <!-- MODAL -->
            <div class="modal" id="dayModal">
                <div class="modal-content">
                    <div class="modal-header">
                        <div class="modal-title" id="modalTitle">Dia 1</div>
                        <button class="modal-close" onclick="closeModal()">&times;</button>
                    </div>
                    <form method="POST" id="dayForm">
                        <input type="hidden" name="action" value="toggle_meal">
                        <input type="hidden" name="dieta_id" value="<?php echo $dieta['id']; ?>">
                        <input type="hidden" name="dia" id="modalDayNum">
                        
                        <div class="meal-row">
                            <span><i class="fas fa-coffee"></i> Desayuno</span>
                            <button type="button" class="btn-toggle" id="btn-desayuno" onclick="toggle('desayuno')">No</button>
                        </div>
                        <div class="meal-row">
                            <span><i class="fas fa-utensils"></i> Almuerzo</span>
                            <button type="button" class="btn-toggle" id="btn-almuerzo" onclick="toggle('almuerzo')">No</button>
                        </div>
                        <div class="meal-row">
                            <span><i class="fas fa-cookie"></i> Merienda</span>
                            <button type="button" class="btn-toggle" id="btn-merienda" onclick="toggle('merienda')">No</button>
                        </div>
                        <div class="meal-row">
                            <span><i class="fas fa-moon"></i> Cena</span>
                            <button type="button" class="btn-toggle" id="btn-cena" onclick="toggle('cena')">No</button>
                        </div>
                        
                        <button type="submit" class="btn-submit">Guardar</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script>
        function toggleMenu() {
            document.getElementById('sidebar').classList.toggle('open');
            document.getElementById('overlay').classList.toggle('active');
        }
        function scrollToDay(day) {
            var el = document.getElementById('day-' + day);
            if (el) el.scrollIntoView({ behavior: 'smooth' });
        }
        function openModal(day) {
            document.getElementById('modalTitle').textContent = 'Dia ' + day;            document.getElementById('modalDayNum').value = day;
            document.getElementById('dayModal').classList.add('active');
        }
        function closeModal() {
            document.getElementById('dayModal').classList.remove('active');
        }
        function toggle(meal) {
            var btn = document.getElementById('btn-' + meal);
            btn.classList.toggle('active');
            btn.textContent = btn.classList.contains('active') ? 'Si' : 'No';
        }
        document.getElementById('dayModal').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
    </script>
</body>
</html>