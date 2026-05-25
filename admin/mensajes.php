<?php
// FORZAR UTF-8
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$coach_name = $_SESSION['user_name'] ?? 'Entrenador';

require_once '../config/config.php';

try {
    $pdo = getDBConnection();
    $user_id = $_SESSION['user_id'];
    
    // Obtener jugadores activos
    $stmt = $pdo->prepare("
        SELECT u.id, u.nombre, u.apellido 
        FROM users u
        WHERE u.role = 'player' AND u.activo = 1
        ORDER BY u.nombre, u.apellido
    ");
    $stmt->execute();
    $jugadores = $stmt->fetchAll();
    
    // Obtener mensajes enviados por el admin
    $stmt = $pdo->prepare("
        SELECT 
            m.*,
            u.nombre as receiver_nombre,
            u.apellido as receiver_apellido
        FROM messages m
        JOIN users u ON m.receiver_id = u.id
        WHERE m.sender_id = ?
        ORDER BY m.created_at DESC
    ");
    $stmt->execute(array($user_id));
    $mensajes_enviados = $stmt->fetchAll();
    
    // Obtener mensajes recibidos
    $stmt = $pdo->prepare("
        SELECT 
            m.*,
            u.nombre as sender_nombre,
            u.apellido as sender_apellido
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE m.receiver_id = ?
        ORDER BY m.created_at DESC
    ");
    $stmt->execute(array($user_id));
    $mensajes_recibidos = $stmt->fetchAll();
    
    // Contar no leÃƒÂ­dos
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total 
        FROM messages 
        WHERE receiver_id = ? AND is_read = 0
    ");
    $stmt->execute(array($user_id));
    $no_leidos = $stmt->fetch()['total'];
    
    // Contar solicitudes pendientes para badge
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $jugadores = array();
    $mensajes_enviados = array();
    $mensajes_recibidos = array();
    $no_leidos = 0;
    $pendientes_count = 0;
}

// Procesar envÃƒÂ­o de mensaje
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send') {
    $receiver_id = (int)$_POST['receiver_id'];
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    
    if (empty($receiver_id) || empty($subject) || empty($message)) {
        $error_msg = "Por favor completa todos los campos.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO messages (sender_id, receiver_id, subject, message, is_read)
                VALUES (?, ?, ?, ?, 0)
            ");
            $stmt->execute(array($user_id, $receiver_id, $subject, $message));
            $success_msg = "Mensaje enviado correctamente";
            
            // Recargar mensajes
            $stmt = $pdo->prepare("
                SELECT m.*, u.nombre as receiver_nombre, u.apellido as receiver_apellido
                FROM messages m
                JOIN users u ON m.receiver_id = u.id
                WHERE m.sender_id = ?
                ORDER BY m.created_at DESC
            ");
            $stmt->execute(array($user_id));
            $mensajes_enviados = $stmt->fetchAll();
            
        } catch (Exception $e) {
            $error_msg = "Error al enviar: " . $e->getMessage();
        }
    }
}

// Marcar como leÃƒÂ­do
if (isset($_GET['mark_read']) && isset($_GET['id'])) {
    $msg_id = (int)$_GET['id'];
    try {
        $stmt = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE id = ? AND receiver_id = ?");
        $stmt->execute(array($msg_id, $user_id));
        header("Location: mensajes.php");
        exit;
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}
?>
<?php
$page_title = 'Mensajes';
$current_file = 'mensajes';
include 'includes/header.php';
?>
<style>

        
        

        
        .page-header {
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .page-title {
            font-size: 28px;
            color: white;
            font-weight: 700;
        }
        
        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        
        /* Message Card */
        .message-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 24px;
        }
        .card-title {
            font-size: 18px;
            font-weight: 700;
            color: #1e3c72;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-label {
            font-weight: 600;
            color: #4a5568;
            font-size: 14px;
            margin-bottom: 8px;
            display: block;
        }
        .form-control, .form-select {
            width: 100%;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 14px;
            font-family: inherit;
        }
        .form-control:focus, .form-select:focus {
            border-color: #1e3c72;
            outline: none;
        }
        
        .btn-send {
            background: #1e3c72;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            text-decoration: none;
        }
        .btn-send:hover {
            background: #162e5a;
            transform: translateY(-2px);
        }
        
        .message-list {
            list-style: none;
            padding: 0;
        }
        .message-item {
            background: #f8fafc;
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 12px;
            border-left: 4px solid #1e3c72;
            transition: all 0.2s;
        }
        .message-item:hover {
            background: #f1f5f9;
            transform: translateX(4px);
        }
        .message-item.unread {
            background: #ebf4ff;
            border-left-color: #3182ce;
        }
        .message-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .message-subject {
            font-weight: 700;
            color: #1a202c;
            font-size: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .message-meta {
            font-size: 12px;
            color: #718096;
        }
        .message-preview {
            color: #4a5568;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .message-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn-action {
            padding: 6px 12px;
            border-radius: 8px;
            border: none;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-read { background: #38a169; color: white; }
        .btn-read:hover { background: #2f855a; }
        .btn-view { background: #ebf8ff; color: #3182ce; }
        .btn-view:hover { background: #bee3f8; }
        
        .badge-unread {
            background: #e53e3e;
            color: white;
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 10px;
            font-weight: 700;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #718096;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.3;
        }
        
        /* Responsive Mobile */
        @media(max-width: 1024px) {
            .page-header { flex-direction: column; align-items: flex-start; }
            .message-header { flex-direction: column; align-items: flex-start; }
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-envelope"></i> Mensajes</h2>
        </div>

        <?php if (isset($error_msg) && $error_msg): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($success_msg) && $success_msg): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <!-- Enviar Mensaje -->
        <div class="message-card">
            <h3 class="card-title"><i class="fas fa-paper-plane"></i> Enviar Mensaje</h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="send">
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Para:</label>
                    <select name="receiver_id" class="form-select" required>
                        <option value="">Seleccionar jugador...</option>
                        <?php foreach ($jugadores as $jugador): ?>
                            <option value="<?php echo $jugador['id']; ?>">
                                <?php echo htmlspecialchars($jugador['nombre'] . ' ' . $jugador['apellido'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Asunto:</label>
                    <input type="text" name="subject" class="form-control" required placeholder="Asunto del mensaje">
                </div>
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Mensaje:</label>
                    <textarea name="message" class="form-control" rows="5" required placeholder="Escribe tu mensaje aqui..."></textarea>
                </div>
                
                <button type="submit" class="btn-send">
                    <i class="fas fa-paper-plane"></i> Enviar Mensaje
                </button>
            </form>
        </div>

        <!-- Historial -->
        <div class="message-card">
            <h3 class="card-title"><i class="fas fa-inbox"></i> Historial</h3>
            
            <?php if (empty($mensajes_enviados) && empty($mensajes_recibidos)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>No hay mensajes aun</p>
                </div>
            <?php else: ?>
                <ul class="message-list">
                    <?php foreach ($mensajes_recibidos as $msg): ?>
                        <li class="message-item <?php echo $msg['is_read'] ? '' : 'unread'; ?>">
                            <div class="message-header">
                                <div class="message-subject">
                                    <i class="fas fa-user"></i>
                                    <?php echo htmlspecialchars($msg['sender_nombre'] . ' ' . $msg['sender_apellido'], ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if (!$msg['is_read']): ?>
                                        <span class="badge-unread">Nuevo</span>
                                    <?php endif; ?>
                                </div>
                                <div class="message-meta">
                                    <i class="fas fa-clock"></i> <?php echo date('d/m/Y H:i', strtotime($msg['created_at'])); ?>
                                </div>
                            </div>
                            <div class="message-preview">
                                <strong><?php echo htmlspecialchars($msg['subject'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                                <?php echo htmlspecialchars(substr($msg['message'], 0, 100), ENT_QUOTES, 'UTF-8'); ?>...
                            </div>
                            <div class="message-actions">
                                <?php if (!$msg['is_read']): ?>
                                    <a href="mensajes.php?mark_read=1&id=<?php echo $msg['id']; ?>" class="btn-action btn-read">
                                        <i class="fas fa-check"></i> Marcar como leido
                                    </a>
                                <?php endif; ?>
                                <button class="btn-action btn-view" data-subject="<?php echo htmlspecialchars($msg['subject'], ENT_QUOTES, 'UTF-8'); ?>" data-message="<?php echo htmlspecialchars($msg['message'], ENT_QUOTES, 'UTF-8'); ?>" onclick="verMensaje(this)">
                                    <i class="fas fa-eye"></i> Ver completo
                                </button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    
                    <?php foreach ($mensajes_enviados as $msg): ?>
                        <li class="message-item">
                            <div class="message-header">
                                <div class="message-subject">
                                    <i class="fas fa-user-check"></i>
                                    <?php echo htmlspecialchars($msg['receiver_nombre'] . ' ' . $msg['receiver_apellido'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <div class="message-meta">
                                    <i class="fas fa-clock"></i> <?php echo date('d/m/Y H:i', strtotime($msg['created_at'])); ?>
                                </div>
                            </div>
                            <div class="message-preview">
                                <strong><?php echo htmlspecialchars($msg['subject'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                                <?php echo htmlspecialchars(substr($msg['message'], 0, 100), ENT_QUOTES, 'UTF-8'); ?>...
                            </div>
                            <div class="message-actions">
                                <button class="btn-action btn-view" data-subject="<?php echo htmlspecialchars($msg['subject'], ENT_QUOTES, 'UTF-8'); ?>" data-message="<?php echo htmlspecialchars($msg['message'], ENT_QUOTES, 'UTF-8'); ?>" onclick="verMensaje(this)">
                                    <i class="fas fa-eye"></i> Ver completo
                                </button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    
<!-- Modal Ver Mensaje -->
<div id="modalVerMensaje" class="modal">
  <div class="modal-content" style="max-width:500px;">
    <div class="modal-header">
      <h3><i class="fas fa-envelope-open-text"></i> <span id="verAsunto"></span></h3>
      <button class="modal-close" onclick="closeModal('modalVerMensaje')">&times;</button>
    </div>
    <div class="modal-body" style="padding:24px;">
      <div id="verCuerpo" style="color:#334155;line-height:1.7;white-space:pre-wrap;"></div>
    </div>
  </div>
</div>
<script>
function verMensaje(el) {
  document.getElementById('verAsunto').textContent = el.getAttribute('data-subject');
  document.getElementById('verCuerpo').textContent = el.getAttribute('data-message');
  openModal('modalVerMensaje');
}
</script>
<?php include 'includes/footer.php'; ?>
