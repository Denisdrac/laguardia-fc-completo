<?php
header('Content-Type: text/html; charset=utf-8');
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') { 
    header('Location: ../login.php'); 
    exit; 
}

require_once '../config/config.php';
$pdo = getDBConnection();

$success = '';
$error = '';

// Procesar acciones
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['user_id'])) {
    $user_id = (int)$_POST['user_id'];
    
    try {
        $pdo->beginTransaction();
        
        if ($_POST['action'] === 'approve') {
            // Activar usuario y jugador
            $pdo->prepare("UPDATE users SET activo = 1 WHERE id = ? AND role = 'player'")->execute([$user_id]);
            $pdo->prepare("UPDATE jugadores SET estado = 'activo' WHERE user_id = ?")->execute([$user_id]);
            $success = "âœ… Jugador aprobado correctamente.";
        } elseif ($_POST['action'] === 'reject') {
            // Eliminar jugador y usuario
            $pdo->prepare("DELETE FROM jugadores WHERE user_id = ?")->execute([$user_id]);
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$user_id]);
            $success = "ðŸ—‘ï¸ Solicitud rechazada.";
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Error: " . $e->getMessage();
    }
}

// Obtener pendientes
$stmt = $pdo->query("
    SELECT u.id, u.nombre, u.apellido, u.email, u.telefono, u.created_at, 
           j.posiciones as posicion, j.numero_camiseta
    FROM users u
    LEFT JOIN jugadores j ON u.id = j.user_id
    WHERE u.activo = 0 AND u.role = 'player'
    ORDER BY u.created_at DESC
");
$pendientes = $stmt->fetchAll();
?>
<?php
$page_title = 'Pendientes';
$current_file = 'pendientes';
include 'includes/header.php';
?>
<style>

        :root { --primary: #1e3c72; --secondary: #2a5298; --bg-gradient: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); }
        
        body { font-family: 'Segoe UI', Arial, sans-serif; background: var(--bg-gradient); min-height: 100vh; color: #333; }
        
        .mobile-logo { color: white; font-weight: 700; font-size: 18px; }
        .mobile-avatar { width: 35px; height: 35px; background: rgba(255,255,255,0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; }
        
        .page-title { color: white; font-size: 24px; font-weight: 800; }
        .btn-back { background: white; color: var(--primary); padding: 10px 20px; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; }

        .pending-card { background: white; border-radius: 16px; padding: 20px; margin-bottom: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); border-left: 5px solid #dd6b20; }
        .pending-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .pending-info h3 { font-size: 18px; color: #1a202c; margin-bottom: 5px; }
        .pending-info p { font-size: 13px; color: #718096; margin: 2px 0; }
        .pending-meta { text-align: right; font-size: 12px; color: #a0aec0; }
        .pending-actions { display: flex; gap: 10px; margin-top: 15px; }
        .btn-approve { flex: 1; background: #38a169; color: white; border: none; padding: 12px; border-radius: 10px; font-weight: 600; cursor: pointer; }
        .btn-reject { flex: 1; background: #e53e3e; color: white; border: none; padding: 12px; border-radius: 10px; font-weight: 600; cursor: pointer; }
        .btn-approve:hover { background: #2f855a; }
        .btn-reject:hover { background: #c53030; }

        .empty-state { text-align: center; padding: 60px 20px; color: rgba(255,255,255,0.8); }
        .empty-state i { font-size: 60px; margin-bottom: 15px; opacity: 0.5; }

</style>

        <div class="page-header">
            <h2 class="page-title">ðŸ“‹ Solicitudes Pendientes</h2>
            <a href="index.php" class="btn-back"><i class="fas fa-arrow-left"></i> Volver</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show"><?= $success ?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?= $error ?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <?php if (empty($pendientes)): ?>
            <div class="empty-state">
                <i class="fas fa-check-circle"></i>
                <h3>No hay solicitudes pendientes</h3>
                <p>Todos los registros han sido revisados.</p>
            </div>
        <?php else: ?>
            <?php foreach ($pendientes as $p): ?>
            <div class="pending-card">
                <div class="pending-header">
                    <div class="pending-info">
                        <h3><?= htmlspecialchars($p['nombre']) ?> <?= htmlspecialchars($p['apellido']) ?></h3>
                        <p><i class="fas fa-envelope me-2"></i><?= htmlspecialchars($p['email']) ?></p>
                        <p><i class="fas fa-phone me-2"></i><?= htmlspecialchars($p['telefono'] ?: 'No registrado') ?></p>
                        <p><i class="fas fa-futbol me-2"></i>PosiciÃ³n: <?= ucfirst(htmlspecialchars($p['posicion'] ?: 'No especificada')) ?> <?= $p['numero_camiseta'] ? '(#' . $p['numero_camiseta'] . ')' : '' ?></p>
                    </div>
                    <div class="pending-meta">
                        <div><i class="fas fa-clock me-1"></i> <?= date('d/m/Y H:i', strtotime($p['created_at'])) ?></div>
                        <span class="badge bg-warning text-dark mt-2">Pendiente</span>
                    </div>
                </div>
                <div class="pending-actions">
                    <form method="POST" style="flex:1; margin-right:5px;" id="formAprobar_<?= $p['id'] ?>">
                        <input type="hidden" name="action" value="approve">
                        <input type="hidden" name="user_id" value="<?= $p['id'] ?>">
                        <button type="button" class="btn-approve" onclick="confirmarAccion(<?= $p['id'] ?>, 'approve')">
                            <i class="fas fa-check me-2"></i> Aprobar
                        </button>
                    </form>
                    <form method="POST" style="flex:1; margin-left:5px;" id="formRechazar_<?= $p['id'] ?>">
                        <input type="hidden" name="action" value="reject">
                        <input type="hidden" name="user_id" value="<?= $p['id'] ?>">
                        <button type="button" class="btn-reject" onclick="confirmarAccion(<?= $p['id'] ?>, 'reject')">
                            <i class="fas fa-trash me-2"></i> Rechazar
                        </button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    
<!-- Modal Confirmar -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3 id="confirmarTitulo">Confirmar</h3>
      <button class="modal-close" onclick="closeModal('modalConfirmar')">&times;</button>
    </div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i id="confirmarIcono" class="fas fa-question-circle" style="font-size:48px;margin-bottom:15px;display:block;"></i>
      <p id="confirmarMensaje" style="color:#475569;margin-bottom:24px;font-size:15px;">¿Estás seguro?</p>
      <div style="display:flex;gap:10px;justify-content:center;">
        <button class="btn btn-outline" onclick="closeModal('modalConfirmar')">Cancelar</button>
        <button class="btn" id="confirmarBtn" onclick="ejecutarAccion()">Confirmar</button>
      </div>
    </div>
  </div>
</div>
<script>
var accionPendiente = null;
function confirmarAccion(userId, tipo) {
  accionPendiente = { userId: userId, tipo: tipo };
  if (tipo === 'approve') {
    document.getElementById('confirmarTitulo').textContent = 'Aprobar jugador';
    document.getElementById('confirmarMensaje').textContent = '¿Activar la cuenta de este jugador?';
    document.getElementById('confirmarIcono').style.color = '#22c55e';
    document.getElementById('confirmarIcono').className = 'fas fa-check-circle';
    document.getElementById('confirmarBtn').className = 'btn btn-success';
    document.getElementById('confirmarBtn').innerHTML = '<i class="fas fa-check"></i> Aprobar';
  } else {
    document.getElementById('confirmarTitulo').textContent = 'Rechazar solicitud';
    document.getElementById('confirmarMensaje').textContent = '¿Eliminar esta solicitud permanentemente?';
    document.getElementById('confirmarIcono').style.color = '#ef4444';
    document.getElementById('confirmarIcono').className = 'fas fa-times-circle';
    document.getElementById('confirmarBtn').className = 'btn btn-danger';
    document.getElementById('confirmarBtn').innerHTML = '<i class="fas fa-trash"></i> Rechazar';
  }
  openModal('modalConfirmar');
}
function ejecutarAccion() {
  if (!accionPendiente) return;
  var formId = accionPendiente.tipo === 'approve' ? 'formAprobar' : 'formRechazar';
  document.getElementById(formId + '_' + accionPendiente.userId).submit();
}
</script>
<?php include 'includes/footer.php'; ?>
