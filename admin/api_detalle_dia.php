<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$fecha = $_GET['fecha'] ?? date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    echo json_encode(['error' => 'Fecha inválida']);
    exit;
}

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    
    // Obtener todos los logs del día con información del usuario
    $stmt = $pdo->prepare("
        SELECT 
            wl.id,
            wl.user_id,
            wl.fecha,
            wl.hora_inicio,
            wl.hora_fin,
            wl.duracion_min,
            wl.tipo_rutina,
            u.nombre,
            u.apellido
        FROM workout_logs wl
        JOIN users u ON wl.user_id = u.id
        WHERE wl.fecha = ?
        ORDER BY wl.hora_inicio ASC
    ");
    $stmt->execute([$fecha]);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Obtener ejercicios para cada log
    $actividades = [];
    foreach ($logs as $log) {
        // Obtener ejercicios de este log
        $stmt = $pdo->prepare("
            SELECT 
                exercise_name,
                sets_done,
                reps_done,
                weight_kg,
                rest_seconds
            FROM workout_exercises
            WHERE workout_log_id = ?
        ");
        $stmt->execute([$log['id']]);
        $ejercicios = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $actividades[] = [
            'nombre' => $log['nombre'],
            'apellido' => $log['apellido'],
            'hora_inicio' => $log['hora_inicio'] ?? '00:00',
            'hora_fin' => $log['hora_fin'] ?? '00:00',
            'duracion_min' => (int)($log['duracion_min'] ?? 0),
            'rutina' => $log['tipo_rutina'] ?? 'General',
            'ejercicios' => $ejercicios
        ];
    }
    
    // Calcular estadísticas
    $total_alumnos = count($actividades);
    
    // Hora pico (la hora con más actividad)
    $hora_pico = '-';
    if ($total_alumnos > 0) {
        $horas = array_column($actividades, 'hora_inicio');
        $hora_pico = $horas[0];
    }
    
    // Promedio de duración
    $promedio_duracion = 0;
    if ($total_alumnos > 0) {
        $duraciones = array_column($actividades, 'duracion_min');
        $promedio_duracion = round(array_sum($duraciones) / count($duraciones));
    }
    
    echo json_encode([
        'total_alumnos' => $total_alumnos,
        'hora_pico' => $hora_pico,
        'promedio_duracion' => $promedio_duracion,
        'actividades' => $actividades
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'error' => 'Error: ' . $e->getMessage(),
        'total_alumnos' => 0,
        'hora_pico' => '-',
        'promedio_duracion' => 0,
        'actividades' => []
    ], JSON_UNESCAPED_UNICODE);
}
?>