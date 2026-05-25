<?php
header('Content-Type: application/json');
header('Content-Type: text/html; charset=utf-8');

session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

require_once '../../config/config.php';

try {
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $stmt = $pdo->query("
        SELECT 
            u.id,
            u.nombre,
            u.apellido,
            CONCAT(LEFT(u.nombre, 1), LEFT(u.apellido, 1)) as inicial,
            u.email,
            u.telefono,
            u.estado_registro as estado,
            u.fecha_nacimiento,
            u.created_at as fecha_registro,
            u.grupo,
            p.numero_camiseta,
            p.posicion,
            c.nombre as categoria,
            c.id as categoria_id
        FROM users u
        LEFT JOIN players p ON u.id = p.user_id
        LEFT JOIN jugador_categorias jc ON u.id = jc.jugador_id AND jc.tipo_asignacion = 'base'
        LEFT JOIN categorias c ON jc.categoria_id = c.id
        WHERE u.role = 'player'
        ORDER BY u.apellido, u.nombre
    ");
    
    $players = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'players' => $players
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>