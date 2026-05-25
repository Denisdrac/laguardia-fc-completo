<?php
session_start();
header('Content-Type: application/json');
require_once '../../config/config.php';

// Verificar autenticación
if(!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

try {
    $pdo = getDBConnection();
    $pdo->beginTransaction();

    $player_id = $_SESSION['user_id'];
    $assignment_id = (int)$_POST['assignment_id'];
    $valor = (float)$_POST['valor'];

    // Verificar que la asignación pertenezca a este jugador
    $stmt_check = $pdo->prepare("SELECT id FROM evaluation_assignment_players WHERE assignment_id=? AND player_id=?");
    $stmt_check->execute([$assignment_id, $player_id]);
    
    if(!$stmt_check->fetch()) {
        throw new Exception("Esta evaluación no te pertenece");
    }

    // Actualizar estado
    $stmt = $pdo->prepare("
        UPDATE evaluation_assignment_players 
        SET estado = 'completado', 
            fecha_completado = NOW(), 
            resultado_valor = ? 
        WHERE assignment_id = ? AND player_id = ?
    ");
    $stmt->execute([$valor, $assignment_id, $player_id]);

    // Guardar en historial
    $stmt_type = $pdo->prepare("SELECT type_id FROM evaluation_assignments WHERE id = ?");
    $stmt_type->execute([$assignment_id]);
    $type_id = $stmt_type->fetchColumn();

    $stmt_hist = $pdo->prepare("
        INSERT INTO evaluation_history (player_id, type_id, assignment_id, valor, fecha)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $stmt_hist->execute([$player_id, $type_id, $assignment_id, $valor]);

    $pdo->commit();
    echo json_encode(['success' => true]);

} catch(Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>