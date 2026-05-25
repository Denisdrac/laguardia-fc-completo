<?php
session_start();
header('Content-Type: application/json');
require_once '../../config/config.php';

// Verificar que esté logueado
if(!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$player_id = $_SESSION['user_id'];
$pdo = getDBConnection();

// Buscar asignaciones pendientes para este jugador
$stmt = $pdo->prepare("
    SELECT ea.id as assignment_id, ea.titulo, ea.fecha_limite, et.nombre as tipo_nombre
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
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($exams);
?>