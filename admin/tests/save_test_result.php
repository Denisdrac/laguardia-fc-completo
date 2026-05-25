<?php
// Asegurar que solo se acceda por POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Metodo no permitido']);
    exit;
}

// Cargar configuracion y base de datos
require_once dirname(__DIR__) . '/../config/config.php';

try {
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $assignment_id = (int)$_POST['assignment_id'];
    $valor = (float)$_POST['valor'];
    
    // Validar datos basicos
    if ($assignment_id <= 0) {
        throw new Exception('ID de evaluacion invalido');
    }
    
    // 1. Actualizar el estado del jugador en la asignacion
    // Cambiamos a 'completado' y guardamos el resultado
    $stmt = $pdo->prepare("
        UPDATE evaluation_assignment_players 
        SET estado = 'completado', 
            fecha_completado = NOW(), 
            resultado_valor = ? 
        WHERE assignment_id = ? AND player_id = ?
    ");
    
    // Nota: Para seguridad, deberias pasar el player_id desde la sesion,
    // pero como los tests son archivos HTML sueltos, confiamos en la validacion del ID.
    // Idealmente, deberias iniciar sesion aqui tambien, pero para simplificar esta estructura
    // usamos una consulta que verifica si existe la asignacion.
    
    // Verificamos primero que exista la asignacion y obtengamos el player_id
    $check = $pdo->prepare("SELECT player_id FROM evaluation_assignment_players WHERE assignment_id = ?");
    $check->execute([$assignment_id]);
    $player = $check->fetch();
    
    if (!$player) {
        throw new Exception('Asignacion no encontrada');
    }
    
    $player_id = $player['player_id'];
    $stmt->execute([$valor, $assignment_id, $player_id]);
    
    // 2. Guardar en el historial general
    // Obtenemos el type_id de la asignacion para el historial
    $typeStmt = $pdo->prepare("SELECT type_id FROM evaluation_assignments WHERE id = ?");
    $typeStmt->execute([$assignment_id]);
    $type_id = $typeStmt->fetchColumn();
    
    if ($type_id) {
        $histStmt = $pdo->prepare("
            INSERT INTO evaluation_history (player_id, type_id, assignment_id, valor, fecha)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $histStmt->execute([$player_id, $type_id, $assignment_id, $valor]);
    }
    
    echo json_encode(['success' => true, 'message' => 'Resultado guardado']);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>