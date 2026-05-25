<?php
header('Content-Type: application/json');
require_once '../../config/config.php';

try {
    $pdo = getDBConnection();
    
    $player_id = isset($_GET['player_id']) ? (int)$_GET['player_id'] : 0;
    $torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
    $tipo = isset($_GET['tipo']) ? $_GET['tipo'] : 'goleador';
    
    if (!$player_id || !$torneo_id) {
        echo json_encode(['success' => false, 'message' => 'Parámetros inválidos']);
        exit;
    }
    
    // Obtener información del jugador
    $stmt = $pdo->prepare("SELECT nombre, apellido FROM users WHERE id = ?");
    $stmt->execute([$player_id]);
    $jugador = $stmt->fetch();
    
    if (!$jugador) {
        echo json_encode(['success' => false, 'message' => 'Jugador no encontrado']);
        exit;
    }
    
    // Obtener estadísticas generales
    if ($tipo === 'goleador') {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM eventos_partido ep
            JOIN partidos p ON ep.partido_id = p.id
            WHERE ep.jugador_id = ? 
            AND p.torneo_id = ?
            AND ep.tipo_evento = 'gol_a_favor'
        ");
    } else {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM eventos_partido ep
            JOIN partidos p ON ep.partido_id = p.id
            WHERE ep.jugador_relacionado_id = ? 
            AND p.torneo_id = ?
            AND ep.tipo_evento = 'gol_a_favor'
        ");
    }
    $stmt->execute([$player_id, $torneo_id]);
    $stats = $stmt->fetch();
    
    // Obtener partidos jugados    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT partido_id) as partidos 
        FROM eventos_partido 
        WHERE jugador_id = ? OR jugador_relacionado_id = ?
    ");
    $stmt->execute([$player_id, $player_id]);
    $partidos_data = $stmt->fetch();
    
    // Obtener detalles por partido
    if ($tipo === 'goleador') {
        $stmt = $pdo->prepare("
            SELECT 
                p.fecha_partido,
                p.fase,
                ep.minuto,
                CASE 
                    WHEN p.equipo_local = 'La Guardia FC' THEN p.equipo_visitante
                    ELSE p.equipo_local
                END as rival,
                u2.nombre as asistidor_nombre,
                u2.apellido as asistidor_apellido
            FROM eventos_partido ep
            JOIN partidos p ON ep.partido_id = p.id
            LEFT JOIN users u2 ON ep.jugador_relacionado_id = u2.id
            WHERE ep.jugador_id = ? 
            AND p.torneo_id = ?
            AND ep.tipo_evento = 'gol_a_favor'
            ORDER BY p.fecha_partido DESC, ep.minuto ASC
        ");
    } else {
        $stmt = $pdo->prepare("
            SELECT 
                p.fecha_partido,
                p.fase,
                ep.minuto,
                CASE 
                    WHEN p.equipo_local = 'La Guardia FC' THEN p.equipo_visitante
                    ELSE p.equipo_local
                END as rival,
                u2.nombre as goleador_nombre,
                u2.apellido as goleador_apellido
            FROM eventos_partido ep
            JOIN partidos p ON ep.partido_id = p.id
            JOIN users u2 ON ep.jugador_id = u2.id
            WHERE ep.jugador_relacionado_id = ? 
            AND p.torneo_id = ?
            AND ep.tipo_evento = 'gol_a_favor'
            ORDER BY p.fecha_partido DESC, ep.minuto ASC
        ");
    }    $stmt->execute([$player_id, $torneo_id]);
    $detalles = $stmt->fetchAll();
    
    $detalles_formateados = [];
    foreach ($detalles as $d) {
        $detalles_formateados[] = [
            'fecha' => date('d/m/Y', strtotime($d['fecha_partido'])),
            'fase' => $d['fase'] ?? 'Amistoso',
            'rival' => $d['rival'],
            'minuto' => $d['minuto'],
            'asistencia' => $tipo === 'goleador' ? ($d['asistidor_nombre'] ? $d['asistidor_nombre'] . ' ' . $d['asistidor_apellido'] : null) : ($d['goleador_nombre'] ? $d['goleador_nombre'] . ' ' . $d['goleador_apellido'] : null)
        ];
    }
    
    echo json_encode([
        'success' => true,
        'data' => [
            'nombre' => $jugador['nombre'] . ' ' . $jugador['apellido'],
            'total' => (int)$stats['total'],
            'partidos_jugados' => (int)$partidos_data['partidos'],
            'detalles' => $detalles_formateados
        ]
    ]);
    
} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>