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

$player_name = $_SESSION['user_name'] ?? 'Jugador';

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $user_id = $_SESSION['user_id'];
    
    // Obtener datos del jugador
    $stmt = $pdo->prepare("
        SELECT p.*, u.nombre, u.apellido
        FROM players p
        JOIN users u ON p.user_id = u.id
        WHERE p.user_id = ? AND u.activo = 1
    ");
    $stmt->execute([$user_id]);
    $player = $stmt->fetch();
    
    if (!$player) {
        header('Location: ../login.php');
        exit;
    }
    
    // LÍNEA 42 - CORREGIDO:
$player_id = $user_id;  // Antes: $player_id = $player['id'];
    
    // Evaluaciones pendientes
    $stmt = $pdo->prepare("
        SELECT 
            ea.id as assignment_id,
            ea.titulo,
            ea.fecha_limite,
            et.nombre as tipo_nombre,
            et.categoria,
            DATEDIFF(ea.fecha_limite, NOW()) as dias_restantes,
            HOUR(TIMEDIFF(ea.fecha_limite, NOW())) as horas_restantes
        FROM evaluation_assignments ea
        JOIN evaluation_types et ON ea.type_id = et.id
        JOIN evaluation_assignment_players eap ON ea.id = eap.assignment_id
        WHERE eap.player_id = ? 
        AND eap.estado = 'pendiente'
        AND ea.fecha_limite > NOW()
        AND ea.estado = 'activa'
        ORDER BY ea.fecha_limite ASC
    ");
    $stmt->execute([$player_id]);
    $evaluaciones_pendientes = $stmt->fetchAll();
    
    // Evaluaciones completadas
    $stmt = $pdo->prepare("
        SELECT 
            ea.titulo,
            ea.fecha_limite,
            et.nombre as tipo_nombre,
            et.categoria,
            eap.fecha_completado,
            eap.resultado_valor,
            TIMESTAMPDIFF(HOUR, ea.fecha_asignacion, eap.fecha_completado) as horas_respuesta
        FROM evaluation_assignments ea
        JOIN evaluation_types et ON ea.type_id = et.id
        JOIN evaluation_assignment_players eap ON ea.id = eap.assignment_id
        WHERE eap.player_id = ? 
        AND eap.estado = 'completado'
        ORDER BY eap.fecha_completado DESC
    ");
    $stmt->execute([$player_id]);
    $evaluaciones_completadas = $stmt->fetchAll();
    
    // Estadisticas
    $total_completadas = count($evaluaciones_completadas);
    $total_pendientes = count($evaluaciones_pendientes);
    $total_asignadas = $total_completadas + $total_pendientes;
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $evaluaciones_pendientes = [];
    $evaluaciones_completadas = [];
    $total_completadas = 0;
    $total_pendientes = 0;
    $total_asignadas = 0;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mis Evaluaciones - La Guardia FC</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #1e3c72;
            --primary-dark: #162e5a;
            --secondary: #2a5298;
            --success: #10b981;
            --success-dark: #059669;
            --water: #0ea5e9;
            --warning: #f59e0b;
            --danger: #ef4444;
            --bg-gradient: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            --card-bg: #ffffff;
            --text-primary: #1e293b;
            --text-secondary: #64748b;
            --border: #e2e8f0;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --radius: 16px;
            --radius-sm: 12px;
            --radius-lg: 24px;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: var(--bg-gradient);
            min-height: 100vh;
            color: var(--text-primary);
        }

        .mobile-header {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 60px;
            background: var(--bg-gradient);
            color: white;
            padding: 0 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            z-index: 1000;
        }
        .mobile-header .menu-btn {
            background: none; border: none; color: white;
            font-size: 24px; cursor: pointer; padding: 10px;
        }
        .mobile-header .logo {
            font-size: 18px; font-weight: 700;
            display: flex; align-items: center; gap: 8px;
        }
        .mobile-header .user-avatar {
            width: 36px; height: 36px; border-radius: 50%;
            background: rgba(255,255,255,0.2);
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 14px;
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1001;
        }
        .sidebar-overlay.active { display: block; }

        /* Sidebar Flotante Redondeado */
        .sidebar {
            position: fixed;
            left: 20px; top: 20px; bottom: 20px;
            width: 280px;
            background: var(--card-bg);
            border-radius: var(--radius-lg);
            padding: 30px 20px;
            box-shadow: var(--shadow-lg);
            overflow-y: auto;
            z-index: 1002;
            transition: transform 0.3s ease;
            display: flex;
            flex-direction: column;
        }
        .close-sidebar {
            display: none;
            position: absolute;
            top: 15px; right: 15px;
            background: none; border: none;
            color: var(--text-secondary); font-size: 20px; cursor: pointer;
        }
        .brand { text-align: center; margin-bottom: 35px; padding-bottom: 25px; border-bottom: 2px solid var(--border); }
        .brand-icon {
            width: 70px; height: 70px;
            background: var(--bg-gradient);
            border-radius: var(--radius);
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 12px;
        }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: var(--primary); margin-bottom: 4px; }
        .brand p { color: var(--text-secondary); font-size: 11px; }
        .nav-menu { list-style: none; margin-bottom: 25px; flex: 1; }
        .nav-item { margin-bottom: 6px; position: relative; }
        .nav-link {
            display: flex; align-items: center; gap: 12px;
            padding: 12px 16px; color: var(--text-secondary);
            text-decoration: none; border-radius: var(--radius-sm);
            transition: all 0.2s; font-weight: 600; font-size: 14px;
        }
        .nav-link:hover, .nav-link.active {
            background: var(--primary); color: white;
        }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .badge-notif {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            background: var(--danger);
            color: white;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 10px;
            min-width: 20px;
            text-align: center;
        }
        .logout-btn { margin-top: auto; }
        .logout-btn .nav-link {
            background: var(--danger); color: white; justify-content: center;
        }

        /* Main Content */
        .main-content { margin-left: 320px; padding: 40px; }
        
        .page-header {
            margin-bottom: 30px;
        }
        .page-header h1 {
            font-size: 28px;
            color: white;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .page-header p {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: var(--card-bg);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }
        .stat-info h3 {
            font-size: 32px;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 4px;
        }
        .stat-info p {
            font-size: 13px;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .stat-icon {
            width: 56px; height: 56px;
            border-radius: var(--radius-sm);
            display: flex; align-items: center; justify-content: center;
            font-size: 24px;
        }
        .stat-icon.blue { background: #dbeafe; color: var(--primary); }
        .stat-icon.green { background: #d1fae5; color: var(--success); }
        .stat-icon.orange { background: #fef3c7; color: var(--warning); }
        .stat-icon.red { background: #fee2e2; color: var(--danger); }
        
        /* Cards */
        .card {
            background: var(--card-bg);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            margin-bottom: 24px;
        }
        .card-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 20px; padding-bottom: 16px;
            border-bottom: 2px solid var(--border);
        }
        .card-title {
            font-size: 16px; font-weight: 700;
            display: flex; align-items: center; gap: 8px;
            color: var(--text-primary);
        }
        .card-title i { color: var(--primary); }
        
        /* Evaluation Items */
        .eval-item {
            display: flex; align-items: center; justify-content: space-between;
            padding: 16px;
            background: #f8fafc;
            border-radius: var(--radius-sm);
            margin-bottom: 12px;
            border-left: 4px solid var(--border);
            transition: all 0.2s;
        }
        .eval-item:hover {
            box-shadow: var(--shadow);
            transform: translateX(4px);
        }
        .eval-item.pendiente {
            background: #fffbeb;
            border-left-color: var(--warning);
        }
        .eval-item.completada {
            background: #f0fdf4;
            border-left-color: var(--success);
        }
        .eval-item.vencida {
            background: #fef2f2;
            border-left-color: var(--danger);
        }
        
        .eval-info {
            display: flex; align-items: center; gap: 16px;
            flex: 1;
        }
        .eval-icon {
            width: 48px; height: 48px;
            border-radius: var(--radius-sm);
            display: flex; align-items: center; justify-content: center;
            font-size: 20px; color: white;
            flex-shrink: 0;
        }
        .eval-icon.cognitiva { background: #8b5cf6; }
        .eval-icon.fisica { background: #f59e0b; }
        .eval-icon.tactica { background: #3b82f6; }
        .eval-icon.reaccion { background: #ef4444; }
        
        .eval-details h3 {
            font-size: 15px;
            font-weight: 700;
            margin-bottom: 4px;
            color: var(--text-primary);
        }
        .eval-details p {
            font-size: 13px;
            color: var(--text-secondary);
        }
        .eval-details .urgente {
            color: var(--danger);
            font-weight: 600;
        }
        
        .eval-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 10px 20px;
            border-radius: var(--radius-sm);
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
            font-size: 14px;
            white-space: nowrap;
        }
        .btn-primary {
            background: var(--success); color: white;
        }
        .btn-primary:hover {
            background: var(--success-dark);
            transform: translateY(-1px);
        }
        .btn-sm {
            padding: 8px 14px;
            font-size: 12px;
        }
        
        .eval-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }
        .badge-pendiente {
            background: #fef3c7; color: #92400e;
        }
        .badge-completada {
            background: #d1fae5; color: #065f46;
        }
        .badge-resultado {
            background: #dbeafe; color: #1e40af;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-secondary);
        }
        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }
        
        /* Alerts */
        .alert {
            padding: 14px 18px;
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
        }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        
        /* Responsive */
        @media (max-width: 1024px) {
            .mobile-header { display: flex; }
            .sidebar {
                left: 0; top: 0; bottom: 0;
                width: 280px; border-radius: 0;
                transform: translateX(-100%);
            }
            .sidebar.open { transform: translateX(0); }
            .close-sidebar { display: block; }
            .main-content {
                margin-left: 0;
                margin-top: 60px;
                padding: 20px 15px;
            }
            .stats-grid { grid-template-columns: 1fr 1fr; }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; }
            .eval-item { flex-direction: column; align-items: flex-start; gap: 12px; }
            .eval-actions { width: 100%; justify-content: flex-end; }
        }
    </style>
</head>
<body>
    <!-- Mobile Header -->
    <header class="mobile-header">
        <button class="menu-btn" onclick="toggleMenu()">
            <i class="fas fa-bars"></i>
        </button>
        <div class="logo">
            <i class="fas fa-futbol"></i>
            La Guardia FC
        </div>
        <div class="user-avatar">
            <?= strtoupper(substr($player_name, 0, 1)) ?>
        </div>
    </header>
    
    <!-- Overlay -->
    <div class="sidebar-overlay" id="overlay" onclick="toggleMenu()"></div>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <button class="close-sidebar" onclick="toggleMenu()">
            <i class="fas fa-times"></i>
        </button>
        
        <div class="brand">
            <div class="brand-icon"><i class="fas fa-futbol"></i></div>
            <h1>La Guardia FC</h1>
            <p>Panel del Jugador</p>
        </div>
        <ul class="nav-menu">
            <li class="nav-item"><a href="index.php" class="nav-link"><i class="fas fa-home"></i> Mi Panel</a></li>
            <li class="nav-item"><a href="mi-rutinas.php" class="nav-link"><i class="fas fa-dumbbell"></i> Mi Rutinas</a></li>
            <li class="nav-item"><a href="mi-dieta.php" class="nav-link"><i class="fas fa-apple-alt"></i> Mi Dieta</a></li>
            <li class="nav-item"><a href="mi-progreso.php" class="nav-link"><i class="fas fa-chart-line"></i> Mi Progreso</a></li>
            <li class="nav-item">
                <a href="evaluaciones.php" class="nav-link active">
                    <i class="fas fa-clipboard-check"></i> Evaluaciones
                    <?php if($total_pendientes > 0): ?>
                        <span class="badge-notif"><?= $total_pendientes ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item"><a href="mensajes.php" class="nav-link">
                <i class="fas fa-envelope"></i> Mensajes
            </a></li>
            <li class="nav-item"><a href="perfil.php" class="nav-link"><i class="fas fa-user"></i> Mi Perfil</a></li>
        </ul>
        <div class="logout-btn">
            <a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesion</a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <div class="page-header">
            <h1><i class="fas fa-clipboard-check"></i> Mis Evaluaciones</h1>
            <p>Revisa tus evaluaciones pendientes y tu historial completado</p>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-info">
                    <h3><?= $total_pendientes ?></h3>
                    <p>Pendientes</p>
                </div>
                <div class="stat-icon orange">
                    <i class="fas fa-clock"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h3><?= $total_completadas ?></h3>
                    <p>Completadas</p>
                </div>
                <div class="stat-icon green">
                    <i class="fas fa-check-circle"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h3><?= $total_asignadas ?></h3>
                    <p>Total Asignadas</p>
                </div>
                <div class="stat-icon blue">
                    <i class="fas fa-list-check"></i>
                </div>
            </div>
        </div>

        <!-- Evaluaciones Pendientes -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-clock" style="color: var(--warning);"></i>
                    Evaluaciones Pendientes
                </div>
            </div>
            
            <?php if(empty($evaluaciones_pendientes)): ?>
            <div class="empty-state">
                <i class="fas fa-check-circle" style="color: var(--success);"></i>
                <p>No tienes evaluaciones pendientes</p>
                <p style="font-size: 12px; margin-top: 8px;">Cuando tu entrenador te asigne una evaluacion, aparecera aqui</p>
            </div>
            <?php else: ?>
                <?php foreach($evaluaciones_pendientes as $eval): ?>
                <div class="eval-item pendiente">
                    <div class="eval-info">
                        <div class="eval-icon <?= $eval['categoria'] ?>">
                            <i class="fas <?= $eval['categoria'] == 'cognitiva' ? 'fa-brain' : ($eval['categoria'] == 'fisica' ? 'fa-running' : ($eval['categoria'] == 'reaccion' ? 'fa-bolt' : 'fa-chart-line')) ?>"></i>
                        </div>
                        <div class="eval-details">
                            <h3><?= htmlspecialchars($eval['titulo']) ?></h3>
                            <p>
                                <?= htmlspecialchars($eval['tipo_nombre']) ?> • 
                                <?php if($eval['dias_restantes'] == 0): ?>
                                    <span class="urgente"><i class="fas fa-exclamation-circle"></i> Vence hoy</span>
                                <?php elseif($eval['dias_restantes'] == 1): ?>
                                    <span class="urgente"><i class="fas fa-exclamation-circle"></i> Vence en 1 dia</span>
                                <?php else: ?>
                                    Vence en <?= $eval['dias_restantes'] ?> dias
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                    
                    <?php 
                    // Determinar archivo del test segun tipo
                    $test_file = '../admin/tests/test_stroop.html';
                    if(stripos($eval['tipo_nombre'], 'reaccion') !== false || stripos($eval['categoria'], 'reaccion') !== false) {
                        $test_file = '../admin/tests/test_reaccion.html';
                    } elseif(stripos($eval['tipo_nombre'], 'tapping') !== false) {
                        $test_file = '../admin/tests/test_tapping.html';
                    }
                    ?>
                    
                    <div class="eval-actions">
                        <a href="<?= $test_file ?>?assignment_id=<?= $eval['assignment_id'] ?>" class="btn btn-primary">
                            <i class="fas fa-play"></i> Comenzar Ahora
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Evaluaciones Completadas -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-check-circle" style="color: var(--success);"></i>
                    Historial de Evaluaciones
                </div>
            </div>
            
            <?php if(empty($evaluaciones_completadas)): ?>
            <div class="empty-state">
                <i class="fas fa-history"></i>
                <p>Aun no has completado ninguna evaluacion</p>
            </div>
            <?php else: ?>
                <?php foreach($evaluaciones_completadas as $eval): ?>
                <div class="eval-item completada">
                    <div class="eval-info">
                        <div class="eval-icon <?= $eval['categoria'] ?>">
                            <i class="fas <?= $eval['categoria'] == 'cognitiva' ? 'fa-brain' : ($eval['categoria'] == 'fisica' ? 'fa-running' : ($eval['categoria'] == 'reaccion' ? 'fa-bolt' : 'fa-chart-line')) ?>"></i>
                        </div>
                        <div class="eval-details">
                            <h3><?= htmlspecialchars($eval['titulo']) ?></h3>
                            <p>
                                <?= htmlspecialchars($eval['tipo_nombre']) ?> • 
                                Completado: <?= date('d/m/Y H:i', strtotime($eval['fecha_completado'])) ?>
                            </p>
                        </div>
                    </div>
                    
                    <div class="eval-actions">
                        <?php if($eval['resultado_valor'] !== null): ?>
                        <span class="eval-badge badge-resultado">
                            <?= htmlspecialchars($eval['resultado_valor']) ?>
                        </span>
                        <?php endif; ?>
                        <span class="eval-badge badge-completada">
                            <i class="fas fa-check"></i> Completado
                        </span>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <script>
        function toggleMenu() {
            document.getElementById('sidebar').classList.toggle('open');
            document.getElementById('overlay').classList.toggle('active');
        }
    </script>
</body>
</html>