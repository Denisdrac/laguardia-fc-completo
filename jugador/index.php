<?php
// FORZAR UTF-8 - SOLO LETRAS CORRECTAS
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
ob_start();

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
        SELECT p.*, u.nombre, u.apellido, u.avatar, u.email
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
    
    $player_id = $player['id'];
    
    // SISTEMA DE EVALUACIONES
    // Obtener evaluaciones pendientes del jugador
    $stmt = $pdo->prepare("
        SELECT 
            ea.id as assignment_id,
            ea.titulo,
            ea.fecha_limite,
            et.nombre as tipo_nombre,
            et.categoria,
            DATEDIFF(ea.fecha_limite, NOW()) as dias_restantes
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
    
    $total_evaluaciones_pendientes = count($evaluaciones_pendientes);
    // FIN SISTEMA DE EVALUACIONES
    
    // SISTEMA DE DIETAS
    
    // Dieta activa asignada
    $stmt = $pdo->prepare("
        SELECT 
            da.*,
            dt.nombre as template_nombre,
            dt.tipo as tipo_dieta,
            dt.calorias_objetivo,
            DATEDIFF(da.fecha_fin, CURDATE()) as dias_restantes,
            DATEDIFF(CURDATE(), da.fecha_inicio) as dias_transcurridos
        FROM diet_assignments da
        JOIN diet_templates dt ON da.template_id = dt.id
        WHERE da.player_id = ? AND da.estado = 'activa'
        ORDER BY da.fecha_inicio DESC
        LIMIT 1
    ");
    $stmt->execute([$player_id]);
    $dieta_activa = $stmt->fetch();
    
    // Plan de comidas de hoy
    $comidas_hoy = [];
    $agua_recomendada = 2.5;
    $dia_actual_num = 1;
    
    if ($dieta_activa) {
        $dia_actual_num = min($dieta_activa['dias_transcurridos'] + 1, $dieta_activa['dias_totales']);
        
        $stmt = $pdo->prepare("
            SELECT dmp.dia_numero,
                   m1.nombre as desayuno, m1.id as desayuno_id,
                   m2.nombre as almuerzo, m2.id as almuerzo_id,
                   m3.nombre as merienda, m3.id as merienda_id,
                   m4.nombre as cena, m4.id as cena_id,
                   dmp.agua_litros
            FROM daily_meal_plans dmp
            LEFT JOIN meal_library m1 ON dmp.desayuno_id = m1.id
            LEFT JOIN meal_library m2 ON dmp.almuerzo_id = m2.id
            LEFT JOIN meal_library m3 ON dmp.merienda_id = m3.id
            LEFT JOIN meal_library m4 ON dmp.cena_id = m4.id
            WHERE dmp.template_id = ? AND dmp.dia_numero = ?
        ");
        $stmt->execute([$dieta_activa['template_id'], $dia_actual_num]);
        $comidas_hoy = $stmt->fetch();
        $agua_recomendada = $comidas_hoy['agua_litros'] ?? 2.5;
    }
    
    // Tracking de agua hoy
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(agua_litros), 0) as total_agua
        FROM diet_daily_log
        WHERE assignment_id = ? AND fecha = CURDATE()
    ");
    $stmt->execute([$dieta_activa['id'] ?? 0]);
    $agua_hoy = $stmt->fetchColumn() ?? 0;
    
    // Estado de comidas hoy
    $comidas_estado = ['desayuno' => false, 'almuerzo' => false, 'merienda' => false, 'cena' => false];
    if ($dieta_activa) {
        $stmt = $pdo->prepare("
            SELECT desayuno_completado, almuerzo_completado, merienda_completado, cena_completado
            FROM diet_daily_log
            WHERE assignment_id = ? AND dia_numero = ? AND fecha = CURDATE()
        ");
        $stmt->execute([$dieta_activa['id'], $dia_actual_num]);
        $log = $stmt->fetch();
        if ($log) {
            $comidas_estado['desayuno'] = (bool)$log['desayuno_completado'];
            $comidas_estado['almuerzo'] = (bool)$log['almuerzo_completado'];
            $comidas_estado['merienda'] = (bool)$log['merienda_completado'];
            $comidas_estado['cena'] = (bool)$log['cena_completado'];
        }
    }
    
    // Ultimos registros de peso
    $stmt = $pdo->prepare("
        SELECT fecha, peso_kg
        FROM weight_tracking
        WHERE player_id = ? AND nota NOT LIKE '%agua%'
        ORDER BY fecha DESC
        LIMIT 5
    ");
    $stmt->execute([$player_id]);
    $peso_historial = $stmt->fetchAll();
    
    // Rutina activa
    $stmt = $pdo->prepare("
        SELECT r.*, COUNT(re.exercise_id) as total_ejercicios
        FROM routines r
        LEFT JOIN routine_exercises re ON r.id = re.routine_id
        WHERE r.player_id = ? AND r.activa = 1
        GROUP BY r.id
        LIMIT 1
    ");
    $stmt->execute([$player_id]);
    $rutina_activa = $stmt->fetch();
    
    // Ultimos entrenamientos
    $stmt = $pdo->prepare("
        SELECT * FROM workout_logs
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $ultimos_entrenamientos = $stmt->fetchAll();
    
    // Mensajes no leidos
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM messages
        WHERE receiver_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    $mensajes_nuevos = $stmt->fetch()['total'];
    
    // Estadisticas del mes
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_entrenamientos,
            SUM(duracion_min) as total_minutos,
            AVG(rating) as promedio_rating
        FROM workout_logs
        WHERE user_id = ?
        AND MONTH(created_at) = MONTH(CURDATE())
        AND YEAR(created_at) = YEAR(CURDATE())
    ");
    $stmt->execute([$user_id]);
    $stats_mes = $stmt->fetch();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $player = null;
    $dieta_activa = null;
    $comidas_hoy = [];
    $rutina_activa = null;
    $ultimos_entrenamientos = [];
    $mensajes_nuevos = 0;
    $stats_mes = ['total_entrenamientos' => 0, 'total_minutos' => 0, 'promedio_rating' => 0];
    $peso_historial = [];
    $agua_hoy = 0;
    $agua_recomendada = 2.5;
    $comidas_estado = ['desayuno' => false, 'almuerzo' => false, 'merienda' => false, 'cena' => false];
    $evaluaciones_pendientes = [];
    $total_evaluaciones_pendientes = 0;
}

// PROCESAR ACCIONES

// Marcar comida como completada
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'complete_meal') {
    try {
        $meal_type = $_POST['meal_type'];
        $dia = (int)$_POST['dia'];
        $valid_fields = ['desayuno', 'almuerzo', 'merienda', 'cena'];
        
        if (!in_array($meal_type, $valid_fields) || !$dieta_activa) {
            throw new Exception("Datos no validos");
        }
        
        $stmt = $pdo->prepare("SELECT id FROM diet_daily_log WHERE assignment_id = ? AND dia_numero = ? AND fecha = CURDATE()");
        $stmt->execute([$dieta_activa['id'], $dia]);
        $log = $stmt->fetch();
        
        if ($log) {
            $stmt = $pdo->prepare("UPDATE diet_daily_log SET {$meal_type}_completado = 1 WHERE id = ?");
            $stmt->execute([$log['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO diet_daily_log (assignment_id, dia_numero, fecha, {$meal_type}_completado) VALUES (?, ?, CURDATE(), 1)");
            $stmt->execute([$dieta_activa['id'], $dia]);
        }
        
        header("Location: index.php?msg=comida_completada");
        exit;
        
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

// Registrar agua
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_water') {
    try {
        $litros = (float)$_POST['litros'];
        if (!$dieta_activa) throw new Exception("No tienes dieta activa");
        
        $dia_actual = min($dieta_activa['dias_transcurridos'] + 1, $dieta_activa['dias_totales']);
        
        $stmt = $pdo->prepare("SELECT id FROM diet_daily_log WHERE assignment_id = ? AND dia_numero = ? AND fecha = CURDATE()");
        $stmt->execute([$dieta_activa['id'], $dia_actual]);
        $log = $stmt->fetch();
        
        if ($log) {
            $stmt = $pdo->prepare("UPDATE diet_daily_log SET agua_litros = agua_litros + ? WHERE id = ?");
            $stmt->execute([$litros, $log['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO diet_daily_log (assignment_id, dia_numero, fecha, agua_litros) VALUES (?, ?, CURDATE(), ?)");
            $stmt->execute([$dieta_activa['id'], $dia_actual, $litros]);
        }
        
        header("Location: index.php?msg=agua_registrada");
        exit;
        
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

// Registrar peso
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_weight') {
    try {
        $nuevo_peso = (float)$_POST['peso'];
        $stmt = $pdo->prepare("INSERT INTO weight_tracking (player_id, fecha, peso_kg, nota) VALUES (?, CURDATE(), ?, 'Peso registrado')");
        $stmt->execute([$player_id, $nuevo_peso]);
        $stmt = $pdo->prepare("UPDATE players SET peso_actual = ? WHERE user_id = ?");
        $stmt->execute([$nuevo_peso, $user_id]);
        
        header("Location: index.php?msg=peso_actualizado");
        exit;
        
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

$success_msg = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mi Panel - La Guardia FC</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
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
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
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
            line-height: 1.5;
        }

        /* Mobile Header */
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
            box-shadow: var(--shadow);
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

        /* Overlay */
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

        /* Sidebar */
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
        .welcome-section { margin-bottom: 30px; }
        .welcome-section h2 { font-size: 28px; color: white; font-weight: 700; margin-bottom: 6px; }
        .welcome-section p { color: rgba(255,255,255,0.9); font-size: 14px; }
        
        /* Quick Actions */
        .quick-actions { display: flex; gap: 12px; margin-bottom: 30px; flex-wrap: wrap; }
        .quick-btn {
            display: flex; align-items: center; gap: 8px;
            padding: 10px 18px; background: rgba(255,255,255,0.95);
            border-radius: var(--radius-sm); border: none; cursor: pointer;
            font-weight: 600; color: var(--text-primary); font-size: 13px;
            box-shadow: var(--shadow);
            transition: all 0.2s; text-decoration: none;
        }
        .quick-btn:hover { transform: translateY(-2px); box-shadow: var(--shadow-lg); }
        .quick-btn.primary { background: var(--primary); color: white; }
        .quick-btn.success { background: var(--success); color: white; }
        
        /* Stats Grid */
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px; margin-bottom: 30px;
        }
        .stat-card {
            background: var(--card-bg); border-radius: var(--radius);
            padding: 24px; box-shadow: var(--shadow);
            transition: all 0.3s;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-lg); }
        .stat-value { font-size: 32px; font-weight: 700; color: var(--primary); margin-bottom: 4px; }
        .stat-label { color: var(--text-secondary); font-size: 12px; font-weight: 500; }
        .stat-icon {
            width: 50px; height: 50px; border-radius: var(--radius-sm);
            display: flex; align-items: center; justify-content: center;
            font-size: 22px; margin-bottom: 15px;
        }
        .stat-icon.blue { background: #ebf4ff; color: var(--primary); }
        .stat-icon.green { background: #f0fff4; color: var(--success); }
        .stat-icon.orange { background: #fffaf0; color: var(--warning); }
        
        /* Content Grid */
        .content-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
            gap: 20px; margin-bottom: 30px;
        }
        .card {
            background: var(--card-bg); border-radius: var(--radius);
            padding: 24px; box-shadow: var(--shadow);
        }
        .card-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 18px; padding-bottom: 12px; border-bottom: 2px solid var(--border);
        }
        .card-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; color: var(--text-primary); }
        .card-title i { color: var(--primary); }
        
        /* Diet Card - Elegant */
        .diet-card {
            background: var(--card-bg); border-radius: var(--radius);
            padding: 24px; box-shadow: var(--shadow);
        }
        .diet-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
        }
        .diet-title {
            font-size: 18px; font-weight: 700; color: var(--text-primary);
        }
        .diet-badge {
            padding: 4px 12px; border-radius: 20px;
            font-size: 11px; font-weight: 700; text-transform: uppercase;
        }
        .badge-fuerza { background: #dbeafe; color: #1e40af; }
        .badge-potencia { background: #fff7ed; color: #c2410c; }
        .badge-bajar_peso { background: #fef2f2; color: #b91c1c; }
        
        .diet-progress {
            margin-bottom: 20px;
        }
        .diet-progress-info {
            display: flex; justify-content: space-between;
            font-size: 13px; color: var(--text-secondary);
            margin-bottom: 8px;
        }
        .progress-bar {
            height: 6px; background: var(--border);
            border-radius: 3px; overflow: hidden;
        }
        .progress-fill {
            height: 100%; background: var(--success);
            border-radius: 3px; transition: width 0.3s ease;
        }
        
        /* Meals List */
        .meals-list { display: flex; flex-direction: column; gap: 12px; }
        .meal-item {
            display: flex; align-items: center; justify-content: space-between;
            padding: 14px 16px; background: #f8fafc;
            border-radius: var(--radius-sm);
            transition: all 0.2s;
            border-left: 3px solid var(--border);
        }
        .meal-item:hover { background: #f1f5f9; }
        .meal-item.completed {
            border-left-color: var(--success);
            background: #f0fdf4;
        }
        .meal-info { display: flex; align-items: center; gap: 12px; }
        .meal-icon {
            width: 40px; height: 40px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px;
        }
        .meal-icon.desayuno { background: #fef3c7; color: #d97706; }
        .meal-icon.almuerzo { background: #dcfce7; color: #16a34a; }
        .meal-icon.merienda { background: #fce7f3; color: #db2777; }
        .meal-icon.cena { background: #dbeafe; color: #2563eb; }
        .meal-name { font-weight: 600; font-size: 14px; color: var(--text-primary); }
        .meal-type { font-size: 12px; color: var(--text-secondary); }
        
        .btn-meal {
            width: 32px; height: 32px; border-radius: 50%;
            border: 2px solid var(--border);
            background: white; color: var(--text-secondary);
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; transition: all 0.2s;
            font-size: 14px;
        }
        .btn-meal:hover {
            border-color: var(--primary); color: var(--primary);
            transform: scale(1.1);
        }
        .btn-meal.completed {
            background: var(--success); border-color: var(--success);
            color: white; cursor: default;
        }
        
        /* Water Tracker */
        .water-tracker {
            margin-top: 20px; padding-top: 20px;
            border-top: 1px solid var(--border);
        }
        .water-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 12px;
        }
        .water-title {
            font-weight: 600; color: var(--text-primary);
            display: flex; align-items: center; gap: 8px;
        }
        .water-title i { color: var(--water); }
        .water-stats {
            font-size: 13px; color: var(--text-secondary);
        }
        .water-stats strong { color: var(--water); font-weight: 600; }
        
        .water-bar {
            height: 8px; background: var(--border);
            border-radius: 4px; overflow: hidden;
            margin-bottom: 12px;
        }
        .water-fill {
            height: 100%; background: var(--water);
            border-radius: 4px; transition: width 0.3s ease;
        }
        
        .btn-water {
            width: 100%; padding: 10px;
            background: var(--water); color: white;
            border: none; border-radius: var(--radius-sm);
            font-weight: 600; font-size: 13px;
            cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 6px;
        }
        .btn-water:hover { background: #0284c7; transform: translateY(-1px); }
        
        /* Weight Card */
        .weight-card { text-align: center; }
        .weight-display {
            font-size: 48px; font-weight: 800; color: var(--primary);
            margin: 10px 0;
        }
        .weight-display span { font-size: 18px; color: var(--text-secondary); font-weight: 400; }
        .weight-change {
            font-size: 14px; margin-bottom: 20px;
        }
        .weight-change.positive { color: var(--success); font-weight: 600; }
        .weight-change.negative { color: var(--danger); font-weight: 600; }
        
        .btn-weight {
            width: 100%; padding: 12px;
            background: var(--primary); color: white;
            border: none; border-radius: var(--radius-sm);
            font-weight: 600; font-size: 14px;
            cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-weight:hover { background: var(--primary-dark); transform: translateY(-1px); }
        
        .weight-history {
            margin-top: 20px; padding-top: 20px;
            border-top: 1px solid var(--border);
        }
        .weight-history-title {
            font-size: 12px; font-weight: 600; color: var(--text-secondary);
            text-transform: uppercase; margin-bottom: 12px;
        }
        .weight-item {
            display: flex; justify-content: space-between;
            padding: 8px 0; font-size: 14px;
            border-bottom: 1px solid var(--border);
        }
        .weight-item:last-child { border-bottom: none; }
        .weight-date { color: var(--text-secondary); }
        .weight-value { font-weight: 600; color: var(--primary); }
        
        /* Routine Card */
        .routine-info { display: flex; align-items: center; gap: 12px; }
        .routine-icon {
            width: 48px; height: 48px; border-radius: var(--radius-sm);
            background: linear-gradient(135deg, var(--success), var(--success-dark));
            color: white; display: flex; align-items: center; justify-content: center;
            font-size: 20px;
        }
        .routine-name { font-weight: 600; color: var(--text-primary); }
        .routine-meta { font-size: 13px; color: var(--text-secondary); }
        
        /* Training History */
        .list-item {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 0; border-bottom: 1px solid var(--border);
        }
        .list-item:last-child { border-bottom: none; }
        .item-info { display: flex; align-items: center; gap: 12px; }
        .item-avatar {
            width: 40px; height: 40px; border-radius: var(--radius-sm);
            background: var(--bg-gradient);
            color: white; display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 14px;
        }
        .item-name { font-weight: 600; margin-bottom: 2px; color: var(--text-primary); font-size: 14px; }
        .item-meta { font-size: 12px; color: var(--text-secondary); }
        .badge {
            padding: 4px 10px; border-radius: 12px;
            font-size: 11px; font-weight: 700;
        }
        .badge-success { background: #dcfce7; color: #166534; }
        
        .empty-state {
            text-align: center; padding: 40px 20px; color: var(--text-secondary);
        }
        .empty-state i { font-size: 48px; margin-bottom: 15px; opacity: 0.3; }
        
        /* Alerts */
        .alert {
            padding: 14px 18px; border-radius: var(--radius-sm);
            margin-bottom: 20px; font-size: 14px;
        }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        
        /* Modals - Elegant */
        .modal {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6);
            backdrop-filter: blur(4px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
            opacity: 0;
            transition: opacity 0.2s ease;
        }
        .modal.active { display: flex; opacity: 1; }
        
        .modal-content {
            background: var(--card-bg);
            border-radius: var(--radius-lg);
            width: 100%; max-width: 420px;
            max-height: 90vh; overflow-y: auto;
            box-shadow: var(--shadow-lg);
            transform: translateY(20px);
            transition: transform 0.3s ease;
        }
        .modal.active .modal-content { transform: translateY(0); }
        
        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border);
            display: flex; justify-content: space-between; align-items: center;
        }
        .modal-title {
            font-size: 18px; font-weight: 700; color: var(--text-primary);
            display: flex; align-items: center; gap: 10px;
        }
        .modal-close {
            width: 32px; height: 32px; border-radius: 50%;
            background: var(--border); border: none;
            color: var(--text-secondary); cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: all 0.2s;
        }
        .modal-close:hover { background: var(--danger); color: white; }
        
        .modal-body { padding: 24px; }
        
        /* Meal Modal */
        .meal-detail { text-align: center; margin-bottom: 24px; }
        .meal-detail-icon {
            width: 64px; height: 64px; border-radius: var(--radius);
            margin: 0 auto 16px;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px;
        }
        .meal-detail-name {
            font-size: 20px; font-weight: 700; color: var(--text-primary);
            margin-bottom: 4px;
        }
        .meal-detail-type {
            font-size: 13px; color: var(--text-secondary);
            text-transform: uppercase; font-weight: 600;
        }
        
        .meal-nutrition {
            display: grid; grid-template-columns: repeat(3, 1fr);
            gap: 12px; margin-bottom: 20px;
        }
        .nutrition-item {
            text-align: center; padding: 12px;
            background: #f8fafc; border-radius: var(--radius-sm);
        }
        .nutrition-value {
            font-size: 18px; font-weight: 700; color: var(--primary);
        }
        .nutrition-label {
            font-size: 11px; color: var(--text-secondary);
            text-transform: uppercase;
        }
        
        .meal-time {
            text-align: center; padding: 12px;
            background: #f1f5f9; border-radius: var(--radius-sm);
            margin-bottom: 24px; font-size: 14px; color: var(--text-primary);
        }
        .meal-time i { color: var(--warning); margin-right: 6px; }
        
        .modal-actions {
            display: flex; gap: 12px;
        }
        .btn-modal {
            flex: 1; padding: 12px; border-radius: var(--radius-sm);
            font-weight: 600; font-size: 14px; cursor: pointer;
            transition: all 0.2s; border: none;
            display: flex; align-items: center; justify-content: center; gap: 6px;
        }
        .btn-modal.secondary {
            background: var(--border); color: var(--text-primary);
        }
        .btn-modal.secondary:hover { background: #cbd5e1; }
        .btn-modal.success {
            background: var(--success); color: white;
        }
        .btn-modal.success:hover { background: var(--success-dark); }
        .btn-modal.danger {
            background: #fef2f2; color: var(--danger);
        }
        .btn-modal.danger:hover { background: #fecaca; }
        
        /* Water Modal */
        .water-modal-content { text-align: center; }
        .water-goal {
            font-size: 14px; color: var(--text-secondary);
            margin-bottom: 20px;
        }
        .water-goal strong { color: var(--water); font-weight: 700; }
        
        .water-progress-large {
            margin-bottom: 24px;
        }
        .water-progress-large .water-bar {
            height: 12px; margin-bottom: 8px;
        }
        .water-progress-text {
            font-size: 13px; color: var(--text-secondary);
        }
        
        .water-options {
            display: grid; grid-template-columns: repeat(3, 1fr);
            gap: 10px; margin-bottom: 24px;
        }
        .btn-water-option {
            padding: 12px; border-radius: var(--radius-sm);
            background: #f1f5f9; border: 2px solid var(--border);
            color: var(--text-primary); font-weight: 600;
            cursor: pointer; transition: all 0.2s;
        }
        .btn-water-option:hover, .btn-water-option.selected {
            border-color: var(--water); background: #f0f9ff;
            color: var(--water);
        }
        
        /* Weight Modal */
        .form-group { margin-bottom: 20px; }
        .form-label {
            display: block; font-weight: 600; color: var(--text-primary);
            margin-bottom: 8px; font-size: 14px;
        }
        .form-control {
            width: 100%; padding: 12px 14px;
            border: 2px solid var(--border); border-radius: var(--radius-sm);
            font-size: 15px; font-family: inherit;
            transition: all 0.2s;
        }
        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(30,60,114,0.1);
            outline: none;
        }
        .form-hint {
            font-size: 12px; color: var(--text-secondary);
            margin-top: 4px;
        }
        
        .btn-submit {
            width: 100%; padding: 14px;
            background: var(--primary); color: white;
            border: none; border-radius: var(--radius-sm);
            font-size: 15px; font-weight: 600;
            cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-submit:hover { background: var(--primary-dark); transform: translateY(-1px); }
        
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
        }
        
        @media (max-width: 768px) {
            .stats-grid, .content-grid { grid-template-columns: 1fr; }
            .quick-actions { flex-direction: column; }
            .quick-btn { justify-content: center; }
            .diet-header { flex-direction: column; gap: 10px; text-align: center; }
            .meal-item { flex-direction: column; align-items: flex-start; gap: 10px; }
            .modal-content { max-width: 100%; margin: 10px; }
            .water-options { grid-template-columns: 1fr; }
            .meal-nutrition { grid-template-columns: 1fr; }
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
            <li class="nav-item"><a href="index.php" class="nav-link active"><i class="fas fa-home"></i> Mi Panel</a></li>
            <li class="nav-item"><a href="mi-rutinas.php" class="nav-link"><i class="fas fa-dumbbell"></i> Mi Rutinas</a></li>
            <li class="nav-item"><a href="mi-dieta.php" class="nav-link"><i class="fas fa-apple-alt"></i> Mi Dieta</a></li>
            <li class="nav-item"><a href="mi-progreso.php" class="nav-link"><i class="fas fa-chart-line"></i> Mi Progreso</a></li>
            <li class="nav-item">
                <a href="evaluaciones.php" class="nav-link">
                    <i class="fas fa-clipboard-check"></i> Evaluaciones
                    <?php if($total_evaluaciones_pendientes > 0): ?>
                        <span class="badge-notif"><?= $total_evaluaciones_pendientes ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item"><a href="mensajes.php" class="nav-link">
                <i class="fas fa-envelope"></i> Mensajes
                <?php if($mensajes_nuevos > 0): ?>
                    <span class="badge-notif"><?= $mensajes_nuevos ?></span>
                <?php endif; ?>
            </a></li>
            <li class="nav-item"><a href="perfil.php" class="nav-link"><i class="fas fa-user"></i> Mi Perfil</a></li>
        </ul>
        <div class="logout-btn">
            <a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesion</a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <div class="welcome-section">
            <h2>¡Hola, <?= htmlspecialchars($player['nombre']) ?>!</h2>
            <p>Aqui esta tu resumen de hoy</p>
        </div>

        <?php if (isset($error_msg)): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error_msg) ?></div>
        <?php endif; ?>
        <?php if ($success_msg === 'comida_completada'): ?>
            <div class="alert alert-success">¡Comida marcada como completada!</div>
        <?php elseif ($success_msg === 'agua_registrada'): ?>
            <div class="alert alert-success">¡Agua registrada correctamente!</div>
        <?php elseif ($success_msg === 'peso_actualizado'): ?>
            <div class="alert alert-success">¡Peso actualizado!</div>
        <?php endif; ?>

        <!-- CARD DE EVALUACIONES PENDIENTES -->
        <?php if($total_evaluaciones_pendientes > 0): ?>
        <div class="card" style="margin-bottom: 30px; border-left: 4px solid var(--warning);">
            <div class="card-header">
                <div class="card-title">
                    <i class="fas fa-clipboard-check" style="color: var(--warning);"></i>
                    Evaluaciones Pendientes (<?= $total_evaluaciones_pendientes ?>)
                </div>
                <span style="font-size: 12px; color: var(--text-secondary);">
                    Completa tus evaluaciones a tiempo
                </span>
            </div>
            
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php foreach($evaluaciones_pendientes as $eval): ?>
                <div style="display: flex; align-items: center; justify-content: space-between; padding: 16px; background: #fffbeb; border: 1px solid #fcd34d; border-radius: var(--radius-sm);">
                    <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                        <div style="width: 44px; height: 44px; background: var(--warning); border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; color: white; font-size: 20px;">
                            <i class="fas <?= $eval['categoria'] == 'cognitiva' ? 'fa-brain' : ($eval['categoria'] == 'fisica' ? 'fa-running' : 'fa-chart-line') ?>"></i>
                        </div>
                        <div style="flex: 1;">
                            <div style="font-weight: 700; color: var(--text-primary); margin-bottom: 4px;">
                                <?= htmlspecialchars($eval['titulo']) ?>
                            </div>
                            <div style="font-size: 12px; color: var(--text-secondary);">
                                <?= htmlspecialchars($eval['tipo_nombre']) ?> • 
                                <?php if($eval['dias_restantes'] <= 1): ?>
                                    <span style="color: var(--danger); font-weight: 600;">
                                        ¡Vence hoy!
                                    </span>
                                <?php else: ?>
                                    Vence en <?= $eval['dias_restantes'] ?> dias
                                <?php endif; ?>
                            </div>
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
                    
                    <a href="<?= $test_file ?>?assignment_id=<?= $eval['assignment_id'] ?>" 
                       class="btn" 
                       style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; background: var(--warning); color: white; text-decoration: none; border-radius: var(--radius-sm); font-weight: 600; font-size: 13px; white-space: nowrap;">
                        <i class="fas fa-play"></i> Comenzar
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <!-- FIN EVALUACIONES PENDIENTES -->

        <div class="quick-actions">
            <a href="mi-rutinas.php" class="quick-btn primary"><i class="fas fa-dumbbell"></i> Ver Rutinas</a>
            <a href="mi-dieta.php" class="quick-btn success"><i class="fas fa-utensils"></i> Mi Dieta</a>
            <a href="mi-progreso.php" class="quick-btn"><i class="fas fa-chart-bar"></i> Mi Progreso</a>
            <?php if($total_evaluaciones_pendientes > 0): ?>
            <a href="evaluaciones.php" class="quick-btn" style="background: #fef3c7; color: #92400e;">
                <i class="fas fa-clipboard-list"></i> Mis Evaluaciones
            </a>
            <?php endif; ?>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fas fa-dumbbell"></i></div>
                <div class="stat-value"><?= $stats_mes['total_entrenamientos'] ?? 0 ?></div>
                <div class="stat-label">Entrenamientos este mes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-clock"></i></div>
                <div class="stat-value"><?= round(($stats_mes['total_minutos'] ?? 0) / 60, 1) ?></div>
                <div class="stat-label">Horas entrenadas</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange"><i class="fas fa-star"></i></div>
                <div class="stat-value"><?= number_format($stats_mes['promedio_rating'] ?? 0, 1) ?>/5</div>
                <div class="stat-label">Promedio de esfuerzo</div>
            </div>
        </div>

        <div class="content-grid">
            <!-- MI DIETA HOY -->
            <div class="diet-card">
                <div class="diet-header">
                    <div>
                        <div class="diet-title">Mi Dieta Hoy</div>
                        <?php if ($dieta_activa): ?>
                            <span class="diet-badge badge-<?= htmlspecialchars($dieta_activa['tipo_dieta']) ?>">
                                <?= ucfirst(str_replace('_', ' ', $dieta_activa['tipo_dieta'])) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($dieta_activa): ?>
                        <div style="text-align: right;">
                            <div style="font-weight: 700; color: var(--primary);"><?= $dieta_activa['dias_restantes'] ?> dias</div>
                            <div style="font-size: 11px; color: var(--text-secondary);">restantes</div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php if ($dieta_activa): ?>
                    <div class="diet-progress">
                        <div class="diet-progress-info">
                            <span>Dia <?= $dia_actual_num ?> de <?= $dieta_activa['dias_totales'] ?></span>
                            <span><?= round(($dia_actual_num / $dieta_activa['dias_totales']) * 100) ?>% completado</span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?= round(($dia_actual_num / $dieta_activa['dias_totales']) * 100) ?>%"></div>
                        </div>
                    </div>
                    
                    <?php if ($comidas_hoy): ?>
                        <div class="meals-list">
                            <?php foreach (['desayuno' => ['icon' => 'fa-coffee', 'label' => 'Desayuno'], 'almuerzo' => ['icon' => 'fa-utensils', 'label' => 'Almuerzo'], 'merienda' => ['icon' => 'fa-cookie', 'label' => 'Merienda'], 'cena' => ['icon' => 'fa-moon', 'label' => 'Cena']] as $key => $meal): ?>
                                <div class="meal-item <?= $comidas_estado[$key] ? 'completed' : '' ?>">
                                    <div class="meal-info">
                                        <div class="meal-icon <?= $key ?>">
                                            <i class="fas <?= $meal['icon'] ?>"></i>
                                        </div>
                                        <div>
                                            <div class="meal-name"><?= htmlspecialchars($comidas_hoy[$key] ?? 'No definido') ?></div>
                                            <div class="meal-type"><?= $meal['label'] ?></div>
                                        </div>
                                    </div>
                                    <button class="btn-meal <?= $comidas_estado[$key] ? 'completed' : '' ?>" 
                                            onclick="openMealModal('<?= $key ?>', '<?= htmlspecialchars($comidas_hoy[$key] ?? '') ?>')"
                                            <?= $comidas_estado[$key] ? 'disabled' : '' ?>>
                                        <?php if ($comidas_estado[$key]): ?>
                                            <i class="fas fa-check"></i>
                                        <?php else: ?>
                                            <i class="fas fa-ellipsis-h"></i>
                                        <?php endif; ?>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Water Tracker -->
                        <div class="water-tracker">
                            <div class="water-header">
                                <div class="water-title">
                                    <i class="fas fa-tint"></i> Agua Hoy
                                </div>
                                <div class="water-stats">
                                    <strong><?= number_format($agua_hoy, 1) ?></strong> / <?= number_format($agua_recomendada, 1) ?> L
                                </div>
                            </div>
                            <div class="water-bar">
                                <div class="water-fill" style="width: <?= min(100, ($agua_hoy / $agua_recomendada) * 100) ?>%"></div>
                            </div>
                            <button class="btn-water" onclick="openWaterModal()">
                                <i class="fas fa-plus"></i> Agregar Agua
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar"></i>
                            <p>Esperando inicio de dieta...</p>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-apple-alt"></i>
                        <p>No tienes una dieta activa</p>
                        <p style="font-size: 12px; margin-top: 5px;">Contacta a tu entrenador</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- MI PESO -->
            <div class="card weight-card">
                <div class="card-header">
                    <div class="card-title"><i class="fas fa-weight"></i> Mi Peso</div>
                </div>
                
                <div class="weight-display">
                    <?= number_format($player['peso_actual'] ?? 0, 1) ?> <span>kg</span>
                </div>
                
                <?php if (!empty($peso_historial) && count($peso_historial) >= 2): ?>
                    <?php 
                    $diff = $peso_historial[0]['peso_kg'] - $peso_historial[1]['peso_kg'];
                    $sign = $diff > 0 ? '-' : '+';
                    $class = $diff > 0 ? 'positive' : 'negative';
                    ?>
                    <div class="weight-change <?= $class ?>">
                        <?= $sign ?><?= number_format(abs($diff), 1) ?> kg esta semana
                    </div>
                <?php else: ?>
                    <div class="weight-change" style="color: var(--text-secondary);">
                        Ultimo: <?= date('d/m/Y', strtotime($peso_historial[0]['fecha'] ?? 'now')) ?>
                    </div>
                <?php endif; ?>
                
                <button class="btn-weight" onclick="openWeightModal()">
                    <i class="fas fa-edit"></i> Registrar Peso
                </button>
                
                <?php if (!empty($peso_historial)): ?>
                    <div class="weight-history">
                        <div class="weight-history-title">Historial</div>
                        <?php foreach ($peso_historial as $p): ?>
                        <div class="weight-item">
                            <span class="weight-date"><?= date('d/m/Y', strtotime($p['fecha'])) ?></span>
                            <span class="weight-value"><?= number_format($p['peso_kg'], 1) ?> kg</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- RUTINA ACTIVA -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fas fa-dumbbell"></i> Rutina Activa</div>
                </div>
                <?php if ($rutina_activa): ?>
                    <div class="routine-info">
                        <div class="routine-icon">
                            <i class="fas fa-dumbbell"></i>
                        </div>
                        <div>
                            <div class="routine-name"><?= htmlspecialchars($rutina_activa['nombre']) ?></div>
                            <div class="routine-meta"><?= $rutina_activa['total_ejercicios'] ?> ejercicios • <?= ucfirst($rutina_activa['objetivo'] ?? '') ?></div>
                        </div>
                    </div>
                    <div style="margin-top: 16px;">
                        <a href="mi-rutinas.php" class="btn-weight" style="text-decoration: none;">Ver rutina completa</a>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-dumbbell"></i>
                        <p>No tienes rutinas activas</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ULTIMOS ENTRENAMIENTOS -->
            <div class="card" style="grid-column: 1 / -1;">
                <div class="card-header">
                    <div class="card-title"><i class="fas fa-history"></i> Ultimos Entrenamientos</div>
                    <a href="mi-entrenamientos.php" style="color: var(--primary); text-decoration: none; font-weight: 600; font-size: 13px;">Ver todos</a>
                </div>
                <?php if (empty($ultimos_entrenamientos)): ?>
                    <div class="empty-state">
                        <i class="fas fa-history"></i>
                        <p>No has registrado entrenamientos aun</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($ultimos_entrenamientos as $ent): ?>
                    <div class="list-item">
                        <div class="item-info">
                            <div class="item-avatar">
                                <i class="fas fa-dumbbell"></i>
                            </div>
                            <div>
                                <div class="item-name"><?= htmlspecialchars($ent['tipo_rutina'] ?? 'Entrenamiento') ?></div>
                                <div class="item-meta"><?= date('d/m/Y', strtotime($ent['created_at'])) ?> • <?= $ent['duracion_min'] ?> min</div>
                            </div>
                        </div>
                        <div>
                            <?php if ($ent['rating']): ?>
                                <span class="badge badge-success">
                                    <i class="fas fa-star"></i> <?= $ent['rating'] ?>/5
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- MODAL: COMIDA -->
    <div class="modal" id="mealModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title" id="mealModalTitle">
                    <i class="fas fa-utensils"></i> <span id="mealModalName">Almuerzo</span>
                </div>
                <button class="modal-close" onclick="closeModals()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <div class="meal-detail">
                    <div class="meal-detail-icon" id="mealModalIcon">
                        <i class="fas fa-utensils"></i>
                    </div>
                    <div class="meal-detail-name" id="mealModalDish">Pique Macho</div>
                    <div class="meal-detail-type" id="mealModalType">Almuerzo</div>
                </div>
                
                <div class="meal-nutrition">
                    <div class="nutrition-item">
                        <div class="nutrition-value">750</div>
                        <div class="nutrition-label">Kcal</div>
                    </div>
                    <div class="nutrition-item">
                        <div class="nutrition-value">45g</div>
                        <div class="nutrition-label">Proteina</div>
                    </div>
                    <div class="nutrition-item">
                        <div class="nutrition-value">65g</div>
                        <div class="nutrition-label">Carbos</div>
                    </div>
                </div>
                
                <div class="meal-time">
                    <i class="fas fa-clock"></i> Hora sugerida: <strong id="mealModalTime">12:30</strong>
                </div>
                
                <form method="POST" id="mealForm">
                    <input type="hidden" name="action" value="complete_meal">
                    <input type="hidden" name="meal_type" id="mealTypeInput">
                    <input type="hidden" name="dia" id="mealDayInput">
                    
                    <div class="modal-actions">
                        <button type="button" class="btn-modal danger" onclick="closeModals()">
                            <i class="fas fa-times"></i> No la come
                        </button>
                        <button type="submit" class="btn-modal success">
                            <i class="fas fa-check"></i> Completar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL: AGUA -->
    <div class="modal" id="waterModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-tint"></i> Registrar Agua
                </div>
                <button class="modal-close" onclick="closeModals()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <div class="water-modal-content">
                    <div class="water-goal">
                        Meta hoy: <strong><?= number_format($agua_recomendada, 1) ?> L</strong>
                    </div>
                    
                    <div class="water-progress-large">
                        <div class="water-bar">
                            <div class="water-fill" id="waterModalFill" style="width: <?= min(100, ($agua_hoy / $agua_recomendada) * 100) ?>%"></div>
                        </div>
                        <div class="water-progress-text">
                            <strong id="waterModalCurrent"><?= number_format($agua_hoy, 1) ?></strong> / <?= number_format($agua_recomendada, 1) ?> L consumidos
                        </div>
                    </div>
                    
                    <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 16px;">Agregar:</div>
                    <div class="water-options">
                        <button class="btn-water-option" onclick="selectWaterAmount(0.25)">0.25 L</button>
                        <button class="btn-water-option selected" onclick="selectWaterAmount(0.5)">0.5 L</button>
                        <button class="btn-water-option" onclick="selectWaterAmount(1)">1 L</button>
                    </div>
                    
                    <form method="POST" id="waterForm">
                        <input type="hidden" name="action" value="add_water">
                        <input type="hidden" name="litros" id="waterAmountInput" value="0.5">
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-check"></i> Registrar
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: PESO -->
    <div class="modal" id="weightModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-weight"></i> Registrar Peso
                </div>
                <button class="modal-close" onclick="closeModals()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="weightForm">
                    <input type="hidden" name="action" value="update_weight">
                    
                    <div class="form-group">
                        <label class="form-label">Peso Actual</label>
                        <div style="font-size: 24px; font-weight: 700; color: var(--primary); margin-bottom: 8px;">
                            <?= number_format($player['peso_actual'] ?? 0, 1) ?> kg
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Nuevo Peso</label>
                        <input type="number" step="0.1" name="peso" class="form-control" 
                               placeholder="Ej: 72.5" 
                               value="<?= number_format($player['peso_actual'] ?? 0, 1) ?>" required>
                        <div class="form-hint">Ingresa tu peso en kilogramos</div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Nota (opcional)</label>
                        <input type="text" name="nota" class="form-control" 
                               placeholder="Ej: Despues de entrenar">
                    </div>
                    
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-save"></i> Guardar Peso
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Sidebar toggle
        function toggleMenu() {
            document.getElementById('sidebar').classList.toggle('open');
            document.getElementById('overlay').classList.toggle('active');
        }
        
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeModals() {
            document.querySelectorAll('.modal').forEach(m => m.classList.remove('active'));
            document.body.style.overflow = '';
        }
        
        // Close modal on backdrop click
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', (e) => {
                if (e.target === modal) closeModals();
            });
        });
        
        // Meal modal
        function openMealModal(type, name) {
            const icons = {
                desayuno: { icon: 'fa-coffee', color: '#d97706', bg: '#fef3c7' },
                almuerzo: { icon: 'fa-utensils', color: '#16a34a', bg: '#dcfce7' },
                merienda: { icon: 'fa-cookie', color: '#db2777', bg: '#fce7f3' },
                cena: { icon: 'fa-moon', color: '#2563eb', bg: '#dbeafe' }
            };
            const times = { desayuno: '07:00', almuerzo: '12:30', merienda: '16:00', cena: '19:30' };
            
            document.getElementById('mealModalTitle').innerHTML = `<i class="fas ${icons[type].icon}"></i> <span>${name}</span>`;
            document.getElementById('mealModalName').textContent = name;
            document.getElementById('mealModalDish').textContent = name;
            document.getElementById('mealModalType').textContent = type.charAt(0).toUpperCase() + type.slice(1);
            document.getElementById('mealModalIcon').innerHTML = `<i class="fas ${icons[type].icon}"></i>`;
            document.getElementById('mealModalIcon').style.cssText = `background: ${icons[type].bg}; color: ${icons[type].color}`;
            document.getElementById('mealModalTime').textContent = times[type];
            
            document.getElementById('mealTypeInput').value = type;
            document.getElementById('mealDayInput').value = <?= $dia_actual_num ?>;
            
            openModal('mealModal');
        }
        
        // Water modal
        let selectedWater = 0.5;
        
        function openWaterModal() {
            document.getElementById('waterModalCurrent').textContent = '<?= number_format($agua_hoy, 1) ?>';
            document.getElementById('waterModalFill').style.width = '<?= min(100, ($agua_hoy / $agua_recomendada) * 100) ?>%';
            selectWaterAmount(0.5);
            openModal('waterModal');
        }
        
        function selectWaterAmount(amount) {
            selectedWater = amount;
            document.getElementById('waterAmountInput').value = amount;
            document.querySelectorAll('.btn-water-option').forEach(btn => btn.classList.remove('selected'));
            event.target.classList.add('selected');
        }
        
        // Weight modal
        function openWeightModal() {
            document.querySelector('#weightForm input[name="peso"]').value = '<?= number_format($player['peso_actual'] ?? 0, 1) ?>';
            openModal('weightModal');
        }
        
        // Form submission feedback
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function(e) {
                const btn = this.querySelector('button[type="submit"]');
                const originalText = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Procesando...';
                btn.disabled = true;
                
                // Allow form to submit normally (backend handles redirect)
                setTimeout(() => {
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }, 3000);
            });
        });
        
        // Close modals on Escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeModals();
        });
    </script>
</body>
</html>