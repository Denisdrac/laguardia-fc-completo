<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$player_name = $_SESSION['user_name'] ?? 'Jugador';
$user_id = $_SESSION['user_id'];

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    
    // 1. Obtener mensajes recibidos
    $stmt = $pdo->prepare("
        SELECT m.*, u.nombre as sender_name, u.apellido as sender_last, u.role as sender_role
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE m.receiver_id = ?
        ORDER BY m.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $mensajes_recibidos = $stmt->fetchAll();
    
    // 2. Obtener mensajes enviados
    $stmt = $pdo->prepare("
        SELECT m.*, u.nombre as receiver_name, u.apellido as receiver_last, u.role as receiver_role
        FROM messages m
        JOIN users u ON m.receiver_id = u.id
        WHERE m.sender_id = ?
        ORDER BY m.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $mensajes_enviados = $stmt->fetchAll();
    
    // 3. Procesar envío de nuevo mensaje
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_message') {
        $receiver_id = (int)$_POST['receiver_id'];
        $subject = trim($_POST['subject']);
        $message = trim($_POST['message']);
        
        if (!empty($receiver_id) && !empty($subject) && !empty($message)) {
            $stmt = $pdo->prepare("
                INSERT INTO messages (sender_id, receiver_id, subject, message, is_read)
                VALUES (?, ?, ?, ?, 0)
            ");
            $stmt->execute([$user_id, $receiver_id, $subject, $message]);
            
            header("Location: mensajes.php?status=sent");            exit;
        }
    }
    
    // 4. Marcar como leído
    if (isset($_GET['mark_read'])) {
        $msg_id = (int)$_GET['mark_read'];
        $stmt = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE id = ? AND receiver_id = ?");
        $stmt->execute([$msg_id, $user_id]);
        header("Location: mensajes.php");
        exit;
    }
    
    // Obtener lista de usuarios para enviar mensajes (Entrenadores/Admins)
    $stmt_users = $pdo->query("SELECT id, nombre, apellido FROM users WHERE role IN ('admin', 'coach') ORDER BY nombre ASC");
    $usuarios_disponibles = $stmt_users->fetchAll();

} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $mensajes_recibidos = [];
    $mensajes_enviados = [];
    $usuarios_disponibles = [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mensajes - La Guardia FC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            min-height: 100vh;
        }

        /* Mobile Header */
        .mobile-header {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 60px;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            padding: 0 15px;
            display: flex;            align-items: center;
            justify-content: space-between;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        .mobile-header .menu-btn { background: none; border: none; color: white; font-size: 24px; cursor: pointer; padding: 10px; }
        .mobile-header .logo { font-size: 18px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .mobile-header .user-avatar { width: 36px; height: 36px; border-radius: 50%; background: rgba(255,255,255,0.2); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; }

        /* Overlay */
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 1001; opacity: 0; transition: opacity 0.3s; }
        .sidebar-overlay.active { display: block; opacity: 1; }

        /* Sidebar */
        .sidebar {
            position: fixed; left: 20px; top: 20px; bottom: 20px; width: 280px;
            background: #ffffff; border-radius: 20px; padding: 30px 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1); overflow-y: auto; z-index: 1002;
            transition: transform 0.3s ease;
        }
        .close-sidebar { display: none; position: absolute; top: 15px; right: 15px; background: none; border: none; color: #718096; font-size: 20px; cursor: pointer; }
        .brand { text-align: center; margin-bottom: 35px; padding-bottom: 25px; border-bottom: 2px solid #e2e8f0; }
        .brand-icon { width: 70px; height: 70px; background: linear-gradient(135deg, #1e3c72, #2a5298); border-radius: 16px; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: #1e3c72; margin-bottom: 4px; }
        .brand p { color: #718096; font-size: 11px; }
        .nav-menu { list-style: none; margin-bottom: 25px; }
        .nav-item { margin-bottom: 6px; position: relative; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: #4a5568; text-decoration: none; border-radius: 10px; transition: all 0.3s; font-weight: 600; font-size: 14px; }
        .nav-link:hover, .nav-link.active { background: #1e3c72; color: white; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .logout-btn { position: absolute; bottom: 25px; left: 20px; right: 20px; }
        .logout-btn .nav-link { background: #e53e3e; color: white; justify-content: center; }

        /* Main Content */
        .main-content { margin-left: 320px; padding: 35px 40px; }
        
        .page-header { margin-bottom: 30px; color: white; display: flex; justify-content: space-between; align-items: center; }
        .page-header h2 { font-size: 28px; font-weight: 700; }
        .page-header p { opacity: 0.9; }
        
        .btn-new-msg {
            background: white; color: #1e3c72; border: none;
            padding: 10px 20px; border-radius: 10px; font-weight: 600;
            cursor: pointer; display: inline-flex; align-items: center; gap: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); transition: all 0.3s;
        }
        .btn-new-msg:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.15); }
        
        /* Tabs */        .msg-tabs { display: flex; gap: 10px; margin-bottom: 20px; }
        .msg-tab {
            background: rgba(255,255,255,0.1); color: white; border: none;
            padding: 8px 16px; border-radius: 8px; cursor: pointer; font-weight: 600;
            transition: all 0.3s;
        }
        .msg-tab.active { background: white; color: #1e3c72; }
        
        /* Message Cards */
        .msg-list { list-style: none; padding: 0; }
        .msg-item {
            background: white; border-radius: 12px;
            padding: 20px; margin-bottom: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: all 0.3s; cursor: pointer;
            border-left: 4px solid transparent;
        }
        .msg-item:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
        .msg-item.unread { border-left-color: #1e3c72; background: #f8f9ff; }
        
        .msg-header { display: flex; justify-content: space-between; margin-bottom: 10px; }
        .msg-sender { font-weight: 700; color: #1a202c; font-size: 16px; }
        .msg-date { font-size: 12px; color: #718096; }
        .msg-subject { font-weight: 600; color: #2d3748; margin-bottom: 5px; }
        .msg-preview { color: #718096; font-size: 13px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        
        .msg-actions { margin-top: 10px; display: flex; gap: 10px; }
        .btn-action-sm {
            font-size: 12px; padding: 4px 10px; border-radius: 6px;
            background: #edf2f7; color: #4a5568; border: none; cursor: pointer;
        }
        .btn-action-sm:hover { background: #e2e8f0; }
        
        .empty-state { text-align: center; padding: 40px; color: rgba(255,255,255,0.7); background: rgba(255,255,255,0.05); border-radius: 16px; }

        /* Responsive */
        @media(max-width: 1024px) {
            .mobile-header { display: flex; }
            .sidebar { left: 0; top: 0; bottom: 0; width: 280px; border-radius: 0; transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .close-sidebar { display: block; }
            .main-content { margin-left: 0; margin-top: 60px; padding: 20px 15px; }
        }
    </style>
</head>
<body>
    <!-- Mobile Header -->
    <header class="mobile-header">
        <button class="menu-btn" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-futbol"></i> La Guardia FC</div>        <div class="user-avatar"><?= strtoupper(substr($player_name, 0, 1)) ?></div>
    </header>
    
    <div class="sidebar-overlay" id="overlay" onclick="toggleMenu()"></div>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <button class="close-sidebar" onclick="toggleMenu()"><i class="fas fa-times"></i></button>
        
        <div class="brand">
            <div class="brand-icon"><i class="fas fa-futbol"></i></div>
            <h1>La Guardia FC</h1>
            <p>Panel del Jugador</p>
        </div>
        <ul class="nav-menu">
            <li class="nav-item"><a href="index.php" class="nav-link"><i class="fas fa-home"></i> Mi Panel</a></li>
            <li class="nav-item"><a href="mis-rutinas.php" class="nav-link"><i class="fas fa-dumbbell"></i> Mis Rutinas</a></li>
            <li class="nav-item"><a href="mi-dieta.php" class="nav-link"><i class="fas fa-apple-alt"></i> Mi Dieta</a></li>
            <li class="nav-item"><a href="mi-progreso.php" class="nav-link"><i class="fas fa-chart-line"></i> Mi Progreso</a></li>
            <li class="nav-item"><a href="mensajes.php" class="nav-link active"><i class="fas fa-envelope"></i> Mensajes</a></li>
            <li class="nav-item"><a href="perfil.php" class="nav-link"><i class="fas fa-user"></i> Mi Perfil</a></li>
        </ul>
        <div class="logout-btn">
            <a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesión</a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <div class="page-header">
            <div>
                <h2>💬 Mis Mensajes</h2>
                <p>Comunicación directa con tu entrenador</p>
            </div>
            <button class="btn-new-msg" data-bs-toggle="modal" data-bs-target="#newMessageModal">
                <i class="fas fa-pen"></i> Nuevo Mensaje
            </button>
        </div>

        <?php if (isset($_GET['status']) && $_GET['status'] === 'sent'): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i> Mensaje enviado correctamente.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="msg-tabs">
            <button class="msg-tab active" onclick="switchTab('inbox', this)"><i class="fas fa-inbox me-2"></i>Recibidos</button>
            <button class="msg-tab" onclick="switchTab('sent', this)"><i class="fas fa-paper-plane me-2"></i>Enviados</button>
        </div>
        <!-- Bandeja de Entrada -->
        <div id="inbox-tab" class="tab-content">
            <?php if (empty($mensajes_recibidos)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox fa-3x mb-3"></i>
                    <h3>No tienes mensajes</h3>
                    <p>Tu bandeja de entrada está vacía.</p>
                </div>
            <?php else: ?>
                <ul class="msg-list">
                    <?php foreach ($mensajes_recibidos as $msg): ?>
                        <li class="msg-item <?= $msg['is_read'] ? '' : 'unread' ?>" onclick="openMessage('<?= htmlspecialchars($msg['sender_name']) ?>', '<?= htmlspecialchars($msg['subject']) ?>', '<?= nl2br(htmlspecialchars($msg['message'])) ?>', <?= $msg['id'] ?>, true)">
                            <div class="msg-header">
                                <span class="msg-sender">
                                    <i class="fas fa-user-circle me-2"></i>
                                    <?= htmlspecialchars($msg['sender_name']) ?> <?= htmlspecialchars($msg['sender_last']) ?>
                                </span>
                                <span class="msg-date"><?= date('d/m/Y H:i', strtotime($msg['created_at'])) ?></span>
                            </div>
                            <div class="msg-subject"><?= htmlspecialchars($msg['subject']) ?></div>
                            <div class="msg-preview"><?= htmlspecialchars($msg['message']) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <!-- Mensajes Enviados -->
        <div id="sent-tab" class="tab-content" style="display: none;">
            <?php if (empty($mensajes_enviados)): ?>
                <div class="empty-state">
                    <i class="fas fa-paper-plane fa-3x mb-3"></i>
                    <h3>No has enviado mensajes</h3>
                    <p>Tus mensajes enviados aparecerán aquí.</p>
                </div>
            <?php else: ?>
                <ul class="msg-list">
                    <?php foreach ($mensajes_enviados as $msg): ?>
                        <li class="msg-item" onclick="openMessage('Para: <?= htmlspecialchars($msg['receiver_name']) ?>', '<?= htmlspecialchars($msg['subject']) ?>', '<?= nl2br(htmlspecialchars($msg['message'])) ?>', 0, false)">
                            <div class="msg-header">
                                <span class="msg-sender">
                                    <i class="fas fa-user-check me-2"></i>
                                    <?= htmlspecialchars($msg['receiver_name']) ?> <?= htmlspecialchars($msg['receiver_last']) ?>
                                </span>
                                <span class="msg-date"><?= date('d/m/Y H:i', strtotime($msg['created_at'])) ?></span>
                            </div>
                            <div class="msg-subject"><?= htmlspecialchars($msg['subject']) ?></div>
                            <div class="msg-preview"><?= htmlspecialchars($msg['message']) ?></div>
                        </li>                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </main>

    <!-- Modal Nuevo Mensaje -->
    <div class="modal fade" id="newMessageModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 16px; border: none;">
                <div class="modal-header" style="background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; border-radius: 16px 16px 0 0;">
                    <h5 class="modal-title"><i class="fas fa-pen me-2"></i>Nuevo Mensaje</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <form method="POST">
                        <input type="hidden" name="action" value="send_message">
                        <div class="mb-3">
                            <label class="form-label">Para:</label>
                            <select name="receiver_id" class="form-select" required>
                                <option value="">Seleccionar destinatario...</option>
                                <?php foreach ($usuarios_disponibles as $u): ?>
                                    <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['nombre']) ?> <?= htmlspecialchars($u['apellido']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Asunto:</label>
                            <input type="text" name="subject" class="form-control" required placeholder="Motivo del mensaje">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mensaje:</label>
                            <textarea name="message" class="form-control" rows="5" required placeholder="Escribe tu mensaje aquí..."></textarea>
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary" style="background: #1e3c72; border: none; border-radius: 10px; padding: 10px;">
                                <i class="fas fa-paper-plane me-2"></i>Enviar Mensaje
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Ver Mensaje -->
    <div class="modal fade" id="viewMessageModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 16px; border: none;">
                <div class="modal-header" style="background: white; border-bottom: 1px solid #e2e8f0;">                    <h5 class="modal-title" id="viewSubject"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <small class="text-muted"><i class="fas fa-user me-1"></i> <span id="viewSender"></span></small>
                    </div>
                    <div id="viewBody" class="mb-4" style="line-height: 1.6; color: #2d3748;"></div>
                    <div class="d-grid gap-2">
                        <?php if(isset($_GET['mark_read'])): ?>
                        <button class="btn btn-success" onclick="markAsRead()" id="btnMarkRead" style="display:none; border-radius: 10px;">
                            <i class="fas fa-check me-2"></i>Marcar como leído
                        </button>
                        <?php endif; ?>
                        <button class="btn btn-outline-primary" style="border-radius: 10px;" onclick="replyMessage()">
                            <i class="fas fa-reply me-2"></i>Responder
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleMenu() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }

        function switchTab(tabName, btn) {
            document.querySelectorAll('.tab-content').forEach(el => el.style.display = 'none');
            document.querySelectorAll('.msg-tab').forEach(el => el.classList.remove('active'));
            
            document.getElementById(tabName + '-tab').style.display = 'block';
            btn.classList.add('active');
        }

        let currentMsgId = 0;

        function openMessage(sender, subject, body, msgId, isReceived) {
            document.getElementById('viewSender').textContent = sender;
            document.getElementById('viewSubject').textContent = subject;
            document.getElementById('viewBody').innerHTML = body;
            currentMsgId = msgId;

            const btnMarkRead = document.getElementById('btnMarkRead');
            if (isReceived && msgId > 0) {                btnMarkRead.style.display = 'block';
            } else {
                btnMarkRead.style.display = 'none';
            }

            new bootstrap.Modal(document.getElementById('viewMessageModal')).show();
        }

        function markAsRead() {
            if (currentMsgId > 0) {
                window.location.href = `mensajes.php?mark_read=${currentMsgId}`;
            }
        }

        function replyMessage() {
            // Cierra modal actual y abre el de nuevo mensaje
            bootstrap.Modal.getInstance(document.getElementById('viewMessageModal')).hide();
            setTimeout(() => {
                new bootstrap.Modal(document.getElementById('newMessageModal')).show();
            }, 500);
        }
    </script>
</body>
</html>