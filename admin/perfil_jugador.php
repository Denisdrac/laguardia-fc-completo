<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

require_once '../config/config.php';
$pdo = getDBConnection();

$player_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$success = '';
$error = '';

// Obtener datos del jugador
if ($player_id > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                p.*,
                u.nombre, u.apellido, u.email, u.telefono,
                c.nombre as club_nombre
            FROM players p
            JOIN users u ON p.user_id = u.id
            LEFT JOIN clubs c ON p.club_id = c.id
            WHERE p.id = ?
        ");
        $stmt->execute([$player_id]);
        $player = $stmt->fetch();
        
        if (!$player) {
            header('Location: jugadores.php');
            exit;
        }
        
        // Obtener estadísticas CORREGIDO
        $stats = $pdo->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN completado = 1 THEN 1 ELSE 0 END) as completados
            FROM gym_asistencia
            WHERE user_id = ?
        ");
        $stats->execute([$player_id]);
        $player_stats = $stats->fetch();
        
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
} else {
    header('Location: jugadores.php');
    exit;
}

// Procesar actualización
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update') {
        try {
            $stmt = $pdo->prepare("
                UPDATE players SET
                    posicion = ?,
                    posicion_especifica = ?,
                    altura = ?,
                    peso_actual = ?,
                    pie_preferido = ?,
                    estado = ?,
                    numero_camiseta = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $_POST['posicion'],
                $_POST['posicion_especifica'],
                $_POST['altura'],
                $_POST['peso_actual'],
                $_POST['pie_preferido'],
                $_POST['estado'],
                $_POST['numero_camiseta'],
                $player_id
            ]);
            $success = "✅ Jugador actualizado correctamente";
            
            // Recargar datos
            $stmt = $pdo->prepare("SELECT * FROM players WHERE id = ?");
            $stmt->execute([$player_id]);
            $player = $stmt->fetch();
            
        } catch (Exception $e) {
            $error = "Error al actualizar: " . $e->getMessage();
        }
    }
}
?>
<?php
$page_title = 'Perfil del Jugador';
$current_file = 'perfil_jugador';
include 'includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); min-height: 100vh; }
        .page-header h2 { font-size: 28px; color: white; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; border-radius: 10px; text-decoration: none; font-weight: 600; cursor: pointer; border: none; transition: all 0.3s; }
        .btn-secondary { background: white; color: #1e3c72; }
        .btn-secondary:hover { background: #f7fafc; }
        .btn-primary { background: #38a169; color: white; }
        .btn-primary:hover { background: #2f855a; }
        
        .profile-container { display: grid; grid-template-columns: 350px 1fr; gap: 25px; }
        .profile-card { background: white; border-radius: 20px; padding: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .profile-header { text-align: center; margin-bottom: 25px; padding-bottom: 25px; border-bottom: 2px solid #e2e8f0; }
        .profile-avatar { width: 120px; height: 120px; border-radius: 50%; background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; display: flex; align-items: center; justify-content: center; font-size: 48px; font-weight: 700; margin: 0 auto 15px; }
        .profile-name { font-size: 24px; font-weight: 700; color: #1a202c; margin-bottom: 5px; }
        .profile-position { color: #718096; font-size: 14px; }
        
        .stats-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-top: 20px; }
        .stat-box { background: #f7fafc; padding: 15px; border-radius: 12px; text-align: center; }
        .stat-box .value { font-size: 24px; font-weight: 700; color: #1e3c72; }
        .stat-box .label { font-size: 12px; color: #718096; margin-top: 5px; }
        
        .form-section { background: white; border-radius: 20px; padding: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .section-title { font-size: 20px; font-weight: 700; color: #1a202c; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid #e2e8f0; }
        
        .form-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 25px; }
        .form-group { }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #4a5568; font-size: 14px; }
        .form-group input, .form-group select { width: 100%; padding: 12px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 14px; }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: #1e3c72; }
        
        .alert { padding: 15px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; }
        .alert-success { background: #c6f6d5; color: #22543d; }
        .alert-error { background: #fed7d7; color: #c53030; }
        
        @media(max-width: 1200px) {
    
</style>

        <div class="page-header">
            <h2>👤 Perfil de <?= htmlspecialchars($player['nombre']) ?></h2>
            <a href="jugadores.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Volver</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= $error ?></div>
        <?php endif; ?>

        <div class="profile-container">
            <!-- Tarjeta de Perfil -->
            <div class="profile-card">
                <div class="profile-header">
                    <div class="profile-avatar">
                        <?= strtoupper(substr($player['nombre'], 0, 1)) ?>
                    </div>
                    <div class="profile-name"><?= htmlspecialchars($player['nombre'] . ' ' . $player['apellido']) ?></div>
                    <div class="profile-position"><?= htmlspecialchars($player['posicion']) ?></div>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 10px; padding: 10px; background: #f7fafc; border-radius: 8px;">
                        <span style="color: #718096;">Email:</span>
                        <span style="font-weight: 600;"><?= htmlspecialchars($player['email']) ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 10px; padding: 10px; background: #f7fafc; border-radius: 8px;">
                        <span style="color: #718096;">Teléfono:</span>
                        <span style="font-weight: 600;"><?= htmlspecialchars($player['telefono'] ?? 'No registrado') ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 10px; padding: 10px; background: #f7fafc; border-radius: 8px;">
                        <span style="color: #718096;">Estado:</span>
                        <span style="font-weight: 600; color: <?= $player['estado'] === 'activo' ? '#38a169' : '#e53e3e' ?>">
                            <?= ucfirst($player['estado']) ?>
                        </span>
                    </div>
                </div>

                <div class="stats-grid">
                    <div class="stat-box">
                        <div class="value"><?= $player_stats['total'] ?? 0 ?></div>
                        <div class="label">Entrenamientos</div>
                    </div>
                    <div class="stat-box">
                        <div class="value"><?= $player_stats['completados'] ?? 0 ?></div>
                        <div class="label">Completados</div>
                    </div>
                </div>
            </div>

            <!-- Formulario de Edición -->
            <div class="form-section">
                <div class="section-title"><i class="fas fa-edit"></i> Editar Información</div>
                
                <form method="POST">
                    <input type="hidden" name="action" value="update">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Posición</label>
                            <select name="posicion" required>
                                <option value="portero" <?= $player['posicion'] === 'portero' ? 'selected' : '' ?>>Portero</option>
                                <option value="defensa" <?= $player['posicion'] === 'defensa' ? 'selected' : '' ?>>Defensa</option>
                                <option value="centrocampista" <?= $player['posicion'] === 'centrocampista' ? 'selected' : '' ?>>Centrocampista</option>
                                <option value="delantero" <?= $player['posicion'] === 'delantero' ? 'selected' : '' ?>>Delantero</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Posición Específica</label>
                            <input type="text" name="posicion_especifica" value="<?= htmlspecialchars($player['posicion_especifica'] ?? '') ?>" placeholder="Ej: Central, Lateral...">
                        </div>
                        
                        <div class="form-group">
                            <label>Altura (metros)</label>
                            <input type="number" step="0.01" name="altura" value="<?= htmlspecialchars($player['altura'] ?? '') ?>" placeholder="1.75">
                        </div>
                        
                        <div class="form-group">
                            <label>Peso Actual (kg)</label>
                            <input type="number" step="0.1" name="peso_actual" value="<?= htmlspecialchars($player['peso_actual'] ?? '') ?>" placeholder="70.5">
                        </div>
                        
                        <div class="form-group">
                            <label>Pie Preferido</label>
                            <select name="pie_preferido">
                                <option value="derecho" <?= $player['pie_preferido'] === 'derecho' ? 'selected' : '' ?>>Derecho</option>
                                <option value="izquierdo" <?= $player['pie_preferido'] === 'izquierdo' ? 'selected' : '' ?>>Izquierdo</option>
                                <option value="ambos" <?= $player['pie_preferido'] === 'ambos' ? 'selected' : '' ?>>Ambos</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Número de Camiseta</label>
                            <input type="text" name="numero_camiseta" value="<?= htmlspecialchars($player['numero_camiseta'] ?? '') ?>" placeholder="10">
                        </div>
                        
                        <div class="form-group">
                            <label>Estado</label>
                            <select name="estado">
                                <option value="activo" <?= $player['estado'] === 'activo' ? 'selected' : '' ?>>Activo</option>
                                <option value="lesionado" <?= $player['estado'] === 'lesionado' ? 'selected' : '' ?>>Lesionado</option>
                                <option value="sancionado" <?= $player['estado'] === 'sancionado' ? 'selected' : '' ?>>Sancionado</option>
                                <option value="inactivo" <?= $player['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                            </select>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 15px;">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar Cambios</button>
                        <a href="jugadores.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    
<?php include 'includes/footer.php'; ?>
