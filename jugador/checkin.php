<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$user_name = $_SESSION['user_name'] ?? 'Jugador';
$asignacion_id = isset($_GET['asignacion']) ? (int)$_GET['asignacion'] : 0;

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $user_id = $_SESSION['user_id'];
    $hoy = date('Y-m-d');
    
    // Verificar si ya hizo check-in hoy
    $stmt = $pdo->prepare("
        SELECT * FROM gym_asistencia 
        WHERE user_id = ? AND fecha = ? AND asignacion_id = ?
    ");
    $stmt->execute(array($user_id, $hoy, $asignacion_id));
    $asistencia_existente = $stmt->fetch();
    
    // Obtener datos de la rutina
    $stmt = $pdo->prepare("
        SELECT r.nombre as rutina_nombre, a.id as asignacion_id
        FROM gym_asignaciones a
        JOIN gym_rutinas r ON a.rutina_id = r.id
        WHERE a.id = ? AND a.user_id = ?
    ");
    $stmt->execute(array($asignacion_id, $user_id));
    $rutina_data = $stmt->fetch();
    
    if (!$rutina_data) {
        header('Location: mi-rutinas.php');
        exit;
    }
    
    // Obtener ejercicios de la rutina
    $stmt = $pdo->prepare("
        SELECT rd.*, e.nombre, e.grupo_muscular
        FROM gym_rutina_detalle rd
        JOIN gym_ejercicios e ON rd.ejercicio_id = e.id
        WHERE rd.rutina_id IN (
            SELECT rutina_id FROM gym_asignaciones WHERE id = ?
        )
        ORDER BY rd.orden_ejecucion ASC
    ");
    $stmt->execute(array($asignacion_id));
    $ejercicios = $stmt->fetchAll();
    
    // Si viene del formulario (registrar ejercicios)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        if ($_POST['action'] === 'iniciar') {
            // Crear registro de asistencia si no existe
            if (!$asistencia_existente) {
                $stmt = $pdo->prepare("
                    INSERT INTO gym_asistencia (user_id, asignacion_id, fecha, hora_entrada)
                    VALUES (?, ?, ?, NOW())
                ");
                $stmt->execute(array($user_id, $asignacion_id, $hoy));
                $asistencia_id = $pdo->lastInsertId();
            } else {
                $asistencia_id = $asistencia_existente['id'];
            }
            header('Location: checkin.php?asignacion=' . $asignacion_id . '&asistencia=' . $asistencia_id);
            exit;
            
        } elseif ($_POST['action'] === 'finalizar') {
            $asistencia_id = (int)$_POST['asistencia_id'];
            
            // Registrar hora de salida
            $stmt = $pdo->prepare("
                UPDATE gym_asistencia 
                SET hora_salida = NOW(), completado = 1
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute(array($asistencia_id, $user_id));
            
            // Registrar ejercicios realizados
            if (isset($_POST['ejercicios']) && is_array($_POST['ejercicios'])) {
                foreach ($_POST['ejercicios'] as $ejercicio_id => $datos) {
                    if (isset($datos['completado']) && $datos['completado'] == 1) {
                        $series = isset($datos['series']) ? (int)$datos['series'] : 0;
                        $reps = isset($datos['reps']) ? trim($datos['reps']) : '';
                        $peso = isset($datos['peso']) ? floatval($datos['peso']) : 0;
                        $esfuerzo = isset($datos['esfuerzo']) ? (int)$datos['esfuerzo'] : 0;
                        $dolor = isset($datos['dolor']) ? trim($datos['dolor']) : '';
                        
                        // Verificar si ya existe el registro
                        $stmt = $pdo->prepare("SELECT id FROM gym_ejercicios_realizados WHERE asistencia_id = ? AND ejercicio_id = ?");
                        $stmt->execute(array($asistencia_id, $ejercicio_id));
                        $existente = $stmt->fetch();
                        
                        if ($existente) {
                            // Actualizar
                            $stmt = $pdo->prepare("
                                UPDATE gym_ejercicios_realizados 
                                SET series_hechas = ?, reps_hechas = ?, peso_usado = ?, esfuerzo_percibido = ?, dolor_molestias = ?
                                WHERE id = ?
                            ");
                            $stmt->execute(array($series, $reps, $peso, $esfuerzo, $dolor, $existente['id']));
                        } else {
                            // Insertar
                            $stmt = $pdo->prepare("
                                INSERT INTO gym_ejercicios_realizados 
                                (asistencia_id, ejercicio_id, series_hechas, reps_hechas, peso_usado, esfuerzo_percibido, dolor_molestias)
                                VALUES (?, ?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute(array($asistencia_id, $ejercicio_id, $series, $reps, $peso, $esfuerzo, $dolor));
                        }
                    }
                }
            }
            
            $_SESSION['success_msg'] = "¡Entrenamiento completado! ¡Buen trabajo!";
            header('Location: mi-rutinas.php');
            exit;
        }
    }
    
    $asistencia_id = isset($_GET['asistencia']) ? (int)$_GET['asistencia'] : 0;
    
    // Si ya existe asistencia, cargar ejercicios realizados
    $ejercicios_realizados = array();
    if ($asistencia_id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM gym_ejercicios_realizados WHERE asistencia_id = ?");
        $stmt->execute(array($asistencia_id));
        $ejercicios_realizados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Convertir a array asociativo por ejercicio_id
        $ejercicios_realizados = array_column($ejercicios_realizados, null, 'ejercicio_id');
    }
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $rutina_data = null;
    $ejercicios = array();
    $ejercicios_realizados = array();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Check-in - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            min-height: 100vh;
        }

        .mobile-header {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 60px;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            padding: 0 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        .mobile-header .menu-btn {
            background: none; border: none; color: white;
            font-size: 24px; cursor: pointer; padding: 10px;
        }
        .mobile-header .logo {
            font-size: 18px; font-weight: 700;
            display: flex; align-items: center; gap: 8px;
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1001;
            opacity: 0;
            transition: opacity 0.3s;
        }
        .sidebar-overlay.active { display: block; opacity: 1; }

        .sidebar {
            position: fixed;
            left: 20px; top: 20px; bottom: 20px;
            width: 280px;
            background: #ffffff;
            border-radius: 20px;
            padding: 30px 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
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
            color: #718096; font-size: 20px; cursor: pointer;
        }
        .brand { 
            text-align: center; 
            margin-bottom: 35px; 
            padding-bottom: 25px; 
            border-bottom: 2px solid #e2e8f0; 
        }
        .brand-icon {
            width: 70px; height: 70px;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            border-radius: 16px;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 12px;
        }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: #1e3c72; margin-bottom: 4px; }
        .brand p { color: #718096; font-size: 11px; }
        
        .nav-menu { list-style: none; margin-bottom: 25px; flex: 1; }
        .nav-item { margin-bottom: 6px; }
        .nav-link {
            display: flex; align-items: center; gap: 12px;
            padding: 12px 16px; color: #4a5568;
            text-decoration: none; border-radius: 10px;
            transition: all 0.3s; font-weight: 600; font-size: 14px;
        }
        .nav-link:hover, .nav-link.active {
            background: #1e3c72; color: white;
        }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        
        .logout-btn { 
            margin-top: auto; 
            padding-top: 20px; 
            border-top: 2px solid #e2e8f0; 
        }
        .logout-btn .nav-link {
            background: #e53e3e; color: white; justify-content: center;
        }

        .main-content { 
            margin-left: 320px; 
            padding: 35px 40px; 
        }
        .page-header {
            margin-bottom: 30px;
        }
        .page-header h1 {
            font-size: 28px;
            color: white;
            font-weight: 700;
            margin-bottom: 6px;
        }
        .page-header p {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
        }
        
        .card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            margin-bottom: 24px;
        }
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 12px;
            border-bottom: 2px solid #e2e8f0;
        }
        .card-title {
            font-size: 18px;
            font-weight: 700;
            color: #1e3c72;
        }
        
        .alert {
            padding: 14px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        .alert-info {
            background: #ebf8ff;
            color: #2c5282;
            border: 1px solid #90cdf4;
        }
        .alert-success {
            background: #f0fff4;
            color: #2f855a;
            border: 1px solid #9ae6b4;
        }
        
        .ejercicio-checkin {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 16px;
            border-left: 4px solid #1e3c72;
        }
        .ejercicio-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        .ejercicio-info h4 {
            font-size: 16px;
            color: #2d3748;
            margin-bottom: 5px;
        }
        .ejercicio-meta {
            font-size: 13px;
            color: #718096;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 12px;
            margin-bottom: 12px;
        }
        .form-group {
            margin-bottom: 12px;
        }
        .form-group label {
            display: block;
            font-size: 12px;
            color: #4a5568;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .form-control, .form-select {
            width: 100%;
            padding: 10px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
        }
        .form-control:focus, .form-select:focus {
            border-color: #1e3c72;
            outline: none;
        }
        
        .checkbox-custom {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }
        .checkbox-custom input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            text-decoration: none;
        }
        .btn-primary {
            background: #1e3c72;
            color: white;
        }
        .btn-success {
            background: #38a169;
            color: white;
        }
        .btn-block {
            width: 100%;
            justify-content: center;
            padding: 16px;
            font-size: 16px;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #718096;
        }
        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }
        
        @media(max-width: 1024px) {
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
        }
    </style>
</head>
<body>
    <!-- Mobile Header -->
    <header class="mobile-header">
        <button class="menu-btn" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-futbol"></i> La Guardia FC</div>
    </header>
    
    <div class="sidebar-overlay" id="overlay" onclick="toggleMenu()"></div>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <button class="close-sidebar" onclick="toggleMenu()"><i class="fas fa-times"></i></button>
        
        <div class="brand">
            <div class="brand-icon"><i class="fas fa-futbol"></i></div>
            <h1>La Guardia FC</h1>
            <p>Panel del Jugador</p>
        </div>
        
        <ul class="nav-menu">
            <li class="nav-item">
                <a href="index.php" class="nav-link">
                    <i class="fas fa-home"></i> Inicio
                </a>
            </li>
            <li class="nav-item">
                <a href="entrenamientos.php" class="nav-link">
                    <i class="fas fa-dumbbell"></i> Rutina
                </a>
            </li>
            <li class="nav-item">
                <a href="evaluaciones.php" class="nav-link">
                    <i class="fas fa-clipboard-check"></i> Evaluaciones
                </a>
            </li>
            <li class="nav-item">
                <a href="mi-dieta.php" class="nav-link">
                    <i class="fas fa-apple-alt"></i> Dieta
                </a>
            </li>
            <li class="nav-item">
                <a href="mi-rutinas.php" class="nav-link">
                    <i class="fas fa-dumbbell"></i> Rutina
                </a>
            </li>
            <li class="nav-item">
                <a href="mi-progreso.php" class="nav-link">
                    <i class="fas fa-chart-line"></i> Progreso
                </a>
            </li>
            <li class="nav-item">
                <a href="mensajes.php" class="nav-link">
                    <i class="fas fa-envelope"></i> Mensajes
                </a>
            </li>
            <li class="nav-item">
                <a href="perfil.php" class="nav-link">
                    <i class="fas fa-user"></i> Perfil
                </a>
            </li>
        </ul>
        
        <div class="logout-btn">
            <a href="../logout.php" class="nav-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesion
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <div class="page-header">
            <h1>Registro de Entrenamiento</h1>
            <p><?php echo htmlspecialchars($rutina_data['rutina_nombre']); ?> - <?php echo date('d/m/Y'); ?></p>
        </div>

        <?php if(isset($_SESSION['success_msg'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success_msg']; unset($_SESSION['success_msg']); ?>
        </div>
        <?php endif; ?>

        <?php if($asistencia_id == 0): ?>
        <!-- PASO 1: INICIAR ENTRENAMIENTO -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">¿Listo para entrenar?</div>
            </div>
            
            <div class="alert alert-info" style="margin-bottom: 20px;">
                <i class="fas fa-info-circle"></i> 
                Al hacer clic en "Iniciar Entrenamiento" se registrara la hora de entrada. 
                Luego podras registrar cada ejercicio que completes.
            </div>

            <form method="POST">
                <input type="hidden" name="action" value="iniciar">
                <button type="submit" class="btn btn-primary btn-block">
                    <i class="fas fa-play-circle"></i>
                    Iniciar Entrenamiento
                </button>
            </form>
            
            <div style="text-align: center; margin-top: 15px;">
                <a href="mi-rutinas.php" style="color: #718096; text-decoration: none;">
                    <i class="fas fa-arrow-left"></i> Volver a mi rutina
                </a>
            </div>
        </div>

        <?php else: ?>
        <!-- PASO 2: REGISTRAR EJERCICIOS -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">Registra tus ejercicios</div>
            </div>
            
            <div class="alert alert-info" style="margin-bottom: 20px;">
                <i class="fas fa-clock"></i> 
                Hora de inicio: <?php 
                    $stmt = $pdo->prepare("SELECT hora_entrada FROM gym_asistencia WHERE id = ?");
                    $stmt->execute(array($asistencia_id));
                    $hora = $stmt->fetch();
                    echo $hora ? date('H:i', strtotime($hora['hora_entrada'])) : ''; 
                ?>
            </div>

            <form method="POST">
                <input type="hidden" name="action" value="finalizar">
                <input type="hidden" name="asistencia_id" value="<?php echo $asistencia_id; ?>">

                <?php foreach($ejercicios as $index => $ej): 
                    $realizado = isset($ejercicios_realizados[$ej['ejercicio_id']]) ? $ejercicios_realizados[$ej['ejercicio_id']] : null;
                ?>
                <div class="ejercicio-checkin">
                    <div class="ejercicio-header">
                        <div class="ejercicio-info">
                            <h4><?php echo ($index + 1); ?>. <?php echo htmlspecialchars($ej['nombre']); ?></h4>
                            <div class="ejercicio-meta">
                                <?php echo htmlspecialchars($ej['grupo_muscular']); ?> | 
                                Objetivo: <?php echo $ej['series']; ?> series x <?php echo htmlspecialchars($ej['repeticiones']); ?> reps
                            </div>
                        </div>
                        <label class="checkbox-custom">
                            <input type="checkbox" name="ejercicios[<?php echo $ej['ejercicio_id']; ?>][completado]" value="1" 
                                   <?php echo ($realizado && $realizado['series_hechas'] > 0) ? 'checked' : ''; ?>>
                            <span>Completado</span>
                        </label>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Series realizadas</label>
                            <input type="number" name="ejercicios[<?php echo $ej['ejercicio_id']; ?>][series]" 
                                   class="form-control" 
                                   value="<?php echo $realizado ? $realizado['series_hechas'] : $ej['series']; ?>" 
                                   min="0" max="20">
                        </div>
                        <div class="form-group">
                            <label>Repeticiones</label>
                            <input type="text" name="ejercicios[<?php echo $ej['ejercicio_id']; ?>][reps]" 
                                   class="form-control" 
                                   value="<?php echo $realizado ? $realizado['reps_hechas'] : $ej['repeticiones']; ?>" 
                                   placeholder="Ej: 10">
                        </div>
                        <div class="form-group">
                            <label>Peso (kg)</label>
                            <input type="number" step="0.5" name="ejercicios[<?php echo $ej['ejercicio_id']; ?>][peso]" 
                                   class="form-control" 
                                   value="<?php echo $realizado ? $realizado['peso_usado'] : ''; ?>" 
                                   placeholder="0">
                        </div>
                        <div class="form-group">
                            <label>Esfuerzo (1-10)</label>
                            <select name="ejercicios[<?php echo $ej['ejercicio_id']; ?>][esfuerzo]" class="form-select">
                                <option value="">-</option>
                                <?php for($i=1; $i<=10; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo ($realizado && $realizado['esfuerzo_percibido'] == $i) ? 'selected' : ''; ?>>
                                    <?php echo $i; ?>
                                </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Dolor o molestias (opcional)</label>
                        <textarea name="ejercicios[<?php echo $ej['ejercicio_id']; ?>][dolor]" 
                                  class="form-control" 
                                  rows="2" 
                                  placeholder="Describe cualquier dolor o molestia..."><?php echo $realizado ? htmlspecialchars($realizado['dolor_molestias']) : ''; ?></textarea>
                    </div>
                </div>
                <?php endforeach; ?>

                <button type="submit" class="btn btn-success btn-block" style="margin-top: 20px;">
                    <i class="fas fa-check-circle"></i>
                    Finalizar Entrenamiento
                </button>
            </form>
            
            <div style="text-align: center; margin-top: 15px;">
                <a href="mi-rutinas.php" style="color: #718096; text-decoration: none;">
                    <i class="fas fa-times-circle"></i> Cancelar
                </a>
            </div>
        </div>
        <?php endif; ?>

    </main>

    <script>
        function toggleMenu() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }
    </script>
</body>
</html>