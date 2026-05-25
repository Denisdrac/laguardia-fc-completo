<?php
// FORZAR UTF-8 - SOLO LETRAS CORRECTAS
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$admin_name = $_SESSION['user_name'] ?? 'Administrador';
$admin_id = $_SESSION['user_id'];

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    // Obtener solicitudes pendientes (users no activos con role=player)
    $stmt = $pdo->query("
        SELECT u.*, 
               jc.categoria_id as categoria_base_id,
               c.nombre as categoria_base_nombre,
               c.tipo as categoria_base_grupo,
               j.numero_camiseta
        FROM users u
        LEFT JOIN jugadores j ON u.id = j.user_id
        LEFT JOIN jugador_categorias jc ON u.id = jc.jugador_id AND jc.tipo_asignacion = 'base'
        LEFT JOIN categorias c ON jc.categoria_id = c.id
        WHERE u.role = 'player' AND (u.activo = 0 OR u.activo IS NULL)
        ORDER BY u.created_at DESC
    ");
    $solicitudes = $stmt->fetchAll();
    
    // Obtener todas las categorias activas
    $stmt = $pdo->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY tipo, edad_min");
    $categorias = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $solicitudes = array();
    $categorias = array();
}

// Procesar acciones
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if ($_POST['action'] === 'aprobar') {
            $user_id = (int)$_POST['user_id'];
            $categoria_base = (int)$_POST['categoria_base'];
            $categoria_refuerzo = isset($_POST['categoria_refuerzo']) && $_POST['categoria_refuerzo'] !== '' ? (int)$_POST['categoria_refuerzo'] : null;
            $numero_camiseta = (int)$_POST['numero_camiseta'];
            
            $pdo->beginTransaction();
            
            // Actualizar estado del usuario y numero de camiseta
            $stmt = $pdo->prepare("UPDATE users SET activo = 1 WHERE id = ?");
            $stmt->execute(array($user_id));
            $stmt = $pdo->prepare("UPDATE jugadores SET numero_camiseta = ? WHERE user_id = ?");
            $stmt->execute(array($numero_camiseta, $user_id));
            
            // Actualizar categoria base
            $stmt = $pdo->prepare("UPDATE jugador_categorias SET categoria_id = ? WHERE jugador_id = ? AND tipo_asignacion = 'base'");
            $stmt->execute(array($categoria_base, $user_id));
            
            // Agregar refuerzo si se especifico
            if($categoria_refuerzo) {
                // Verificar si ya existe
                $stmt = $pdo->prepare("SELECT id FROM jugador_categorias WHERE jugador_id = ? AND categoria_id = ? AND tipo_asignacion = 'refuerzo'");
                $stmt->execute(array($user_id, $categoria_refuerzo));
                if(!$stmt->fetch()) {
                    $stmt = $pdo->prepare("INSERT INTO jugador_categorias (jugador_id, categoria_id, tipo_asignacion, fecha_asignacion) VALUES (?, ?, 'refuerzo', NOW())");
                    $stmt->execute(array($user_id, $categoria_refuerzo));
                }
            }
            
            $pdo->commit();
            $success_msg = "Solicitud aprobada correctamente. El jugador ya puede acceder al sistema.";
            
        } elseif ($_POST['action'] === 'rechazar') {
            $user_id = (int)$_POST['user_id'];
            $stmt = $pdo->prepare("UPDATE users SET activo = 0 WHERE id = ?");
            $stmt->execute(array($user_id));
            $success_msg = "Solicitud rechazada.";
        }
    } catch (Exception $e) {
        if($pdo->inTransaction()) $pdo->rollBack();
        $error_msg = "Error: " . $e->getMessage();
    }
}

$success_msg = isset($success_msg) ? $success_msg : '';
$error_msg = isset($error_msg) ? $error_msg : '';
?>
<?php
$page_title = 'Solicitudes';
$current_file = 'solicitudes';
include 'includes/header.php';
?>
<style>

        
        

        
        .page-header {
            margin-bottom: 30px;
        }
        .page-title {
            font-size: 28px;
            color: white;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .page-subtitle {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
        }
        
        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        
        /* Solicitud Cards */
        .solicitud-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            border: 2px solid #e2e8f0;
            transition: all 0.3s;
        }
        .solicitud-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
            border-color: #1e3c72;
        }
        .solicitud-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e2e8f0;
        }
        .solicitud-title {
            font-size: 18px;
            font-weight: 700;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .solicitud-date {
            font-size: 12px;
            color: #718096;
        }
        
        .datos-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }
        .dato-item {
            background: #f7fafc;
            padding: 12px;
            border-radius: 10px;
        }
        .dato-label {
            font-size: 11px;
            color: #718096;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .dato-value {
            font-weight: 600;
            color: #2d3748;
            font-size: 14px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }
        .form-group { margin-bottom: 16px; }
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 14px;
            color: #4a5568;
        }
        .form-control, .form-select {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
        }
        .form-control:focus, .form-select:focus {
            border-color: #1e3c72;
            outline: none;
        }
        
        .btn-group {
            display: flex;
            gap: 12px;
            margin-top: 20px;
            flex-wrap: wrap;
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
            transition: all 0.3s;
            font-size: 14px;
            text-decoration: none;
        }
        .btn-success { background: #38a169; color: white; }
        .btn-success:hover { background: #2f855a; transform: translateY(-2px); }
        .btn-danger { background: #e53e3e; color: white; }
        .btn-danger:hover { background: #c53030; transform: translateY(-2px); }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: rgba(255,255,255,0.8);
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.3;
        }
        
        /* Responsive Mobile */
        @media(max-width: 1024px) {
            .form-row { grid-template-columns: 1fr; }
            .btn-group { flex-direction: column; }
            .btn { width: 100%; justify-content: center; }
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-user-clock"></i> Solicitudes de Registro</h2>
            <p class="page-subtitle">Aprueba o rechaza las solicitudes de nuevos jugadores</p>
        </div>

        <?php if($success_msg): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>
        
        <?php if($error_msg): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>

        <?php if(empty($solicitudes)): ?>
        <div class="solicitud-card">
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <p>No hay solicitudes pendientes</p>
                <p style="font-size: 12px; margin-top: 8px; color: #718096;">Cuando un jugador se registre, aparecera aqui</p>
            </div>
        </div>
        <?php else: ?>
            <?php foreach($solicitudes as $sol): ?>
            <div class="solicitud-card">
                <div class="solicitud-header">
                    <h3 class="solicitud-title">
                        <i class="fas fa-user"></i>
                        <?php echo htmlspecialchars($sol['nombre'], ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars($sol['apellido'], ENT_QUOTES, 'UTF-8'); ?>
                    </h3>
                    <span class="solicitud-date"><?php echo date('d/m/Y H:i', strtotime($sol['created_at'])); ?></span>
                </div>
                
                <div class="datos-grid">
                    <div class="dato-item">
                        <div class="dato-label">Edad</div>
                        <div class="dato-value">
                            <?php 
                            $fecha_nac = new DateTime($sol['fecha_nacimiento']);
                            $hoy = new DateTime();
                            echo $hoy->diff($fecha_nac)->y . ' aÃ¯Â¿Â½Ã¯Â¿Â½Ã¯Â¿Â½os';
                            ?>
                        </div>
                    </div>
                    <div class="dato-item">
                        <div class="dato-label">Grupo Seleccionado</div>
                        <div class="dato-value"><?php echo htmlspecialchars($sol['grupo'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="dato-item">
                        <div class="dato-label">Camiseta</div>
                        <div class="dato-value">#<?php echo htmlspecialchars($sol['numero_camiseta'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="dato-item">
                        <div class="dato-label">Posicion</div>
                        <div class="dato-value"><?php echo htmlspecialchars($sol['posicion'] ?? 'No especificada', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="dato-item">
                        <div class="dato-label">Telefono</div>
                        <div class="dato-value"><?php echo htmlspecialchars($sol['telefono_contacto'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="dato-item">
                        <div class="dato-label">Correo</div>
                        <div class="dato-value"><?php echo htmlspecialchars($sol['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="action" value="aprobar">
                    <input type="hidden" name="user_id" value="<?php echo $sol['id']; ?>">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Categoria Base</label>
                            <select name="categoria_base" class="form-select" required>
                                <option value="">Seleccionar categoria</option>
                                <?php foreach($categorias as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>" <?php echo $cat['id'] == $sol['categoria_base_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['nombre'], ENT_QUOTES, 'UTF-8'); ?> - <?php echo htmlspecialchars($cat['tipo'], ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Categoria Refuerzo (Opcional)</label>
                            <select name="categoria_refuerzo" class="form-select">
                                <option value="">Sin refuerzo</option>
                                <?php foreach($categorias as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>">
                                    <?php echo htmlspecialchars($cat['nombre'], ENT_QUOTES, 'UTF-8'); ?> - <?php echo htmlspecialchars($cat['tipo'], ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Numero de Camiseta</label>
                            <input type="number" name="numero_camiseta" class="form-control" value="<?php echo $sol['numero_camiseta']; ?>" min="1" max="99" required>
                        </div>
                    </div>
                    
                    <div class="btn-group">
                        <button type="button" class="btn btn-success" onclick="confirmAction(<?php echo $sol['id']; ?>, 'aprobar')">
                            <i class="fas fa-check"></i> Aprobar y Activar
                        </button>
                        <button type="button" class="btn btn-danger" onclick="confirmAction(<?php echo $sol['id']; ?>, 'rechazar')">
                            <i class="fas fa-times"></i> Rechazar
                        </button>
                    </div>
                </form>
                
                <form id="form_<?php echo $sol['id']; ?>" method="POST" style="display: none;">
                    <input type="hidden" name="action" value="">
                    <input type="hidden" name="user_id" value="<?php echo $sol['id']; ?>">
                </form>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    
<!-- Modal Confirmar AcciÃƒÂ³n -->
<div id="modalConfirm" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3 id="confirmTitle">Confirmar</h3>
      <button class="modal-close" onclick="closeModal('modalConfirm')">&times;</button>
    </div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i id="confirmIcon" class="fas fa-question-circle" style="font-size:48px;margin-bottom:15px;display:block;"></i>
      <p id="confirmMessage" style="color:#4a5568;margin-bottom:24px;font-size:15px;">Ã‚Â¿EstÃƒÂ¡s seguro?</p>
      <div style="display:flex;gap:10px;justify-content:center;">
        <button class="btn btn-outline" onclick="closeModal('modalConfirm')">Cancelar</button>
        <button class="btn" id="confirmBtn" onclick="executeAction()">Confirmar</button>
      </div>
    </div>
  </div>
</div>
<style>
.modal { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:2000; justify-content:center; align-items:center; }
.modal.active { display:flex; }
.modal-content { background:#fff; border-radius:16px; width:90%; max-height:80vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.3); }
.modal-header { display:flex; align-items:center; justify-content:space-between; padding:20px 24px; border-bottom:1px solid #e2e8f0; }
.modal-header h3 { font-size:18px; color:#1a202c; }
.modal-close { background:none; border:none; font-size:28px; color:#a0aec0; cursor:pointer; padding:0; line-height:1; }
.modal-close:hover { color:#e53e3e; }
.modal-body { padding:24px; }
.btn { display:inline-flex; align-items:center; gap:6px; padding:10px 20px; border-radius:10px; border:none; font-weight:600; font-size:13px; cursor:pointer; transition:all 0.2s; text-decoration:none; }
.btn-success { background:#38a169; color:#fff; }
.btn-success:hover { background:#2f855a; }
.btn-danger { background:#e53e3e; color:#fff; }
.btn-danger:hover { background:#c53030; }
.btn-outline { background:transparent; border:2px solid #e2e8f0; color:#4a5568; }
.btn-outline:hover { background:#f7fafc; }
</style>
<script>
var pendingAction = null;
function confirmAction(userId, actionType) {
  pendingAction = { userId: userId, actionType: actionType };
  var title = document.getElementById('confirmTitle');
  var msg = document.getElementById('confirmMessage');
  var icon = document.getElementById('confirmIcon');
  var btn = document.getElementById('confirmBtn');
  if (actionType === 'aprobar') {
    title.textContent = 'Aprobar Solicitud';
    msg.textContent = 'Ã‚Â¿EstÃƒÂ¡s seguro de aprobar y activar esta solicitud?';
    icon.style.color = '#38a169';
    icon.className = 'fas fa-check-circle';
    btn.className = 'btn btn-success';
    btn.innerHTML = '<i class="fas fa-check"></i> Aprobar';
  } else {
    title.textContent = 'Rechazar Solicitud';
    msg.textContent = 'Ã‚Â¿EstÃƒÂ¡s seguro de rechazar esta solicitud? Se eliminarÃƒÂ¡ permanentemente.';
    icon.style.color = '#e53e3e';
    icon.className = 'fas fa-times-circle';
    btn.className = 'btn btn-danger';
    btn.innerHTML = '<i class="fas fa-times"></i> Rechazar';
  }
  openModal('modalConfirm');
}
function executeAction() {
  if (!pendingAction) return;
  var form = document.getElementById('form_' + pendingAction.userId);
  form.querySelector('[name="action"]').value = pendingAction.actionType;
  form.submit();
}
</script>
