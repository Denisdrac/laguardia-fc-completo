<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

require_once '../../config/config.php';

$partido_id = $_GET['id'] ?? null;
if (!$partido_id) { header('Location: index.php'); exit; }

$partido = null;
$error_msg = '';

try {
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $stmt = $pdo->prepare("SELECT id, estado, fecha_partido, equipo_local_id FROM partidos WHERE id = ?");
    $stmt->execute([$partido_id]);
    $partido = $stmt->fetch();
    
    if (!$partido) {
        $error_msg = "El partido no existe.";
    } elseif ($partido['estado'] === 'validado') {
        $error_msg = "No se pueden eliminar partidos ya validados. Contacte al administrador.";
    }
} catch (Exception $e) {
    $error_msg = "Error de conexión: " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error_msg) {
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("DELETE FROM partidos WHERE id = ?");
        $stmt->execute([$partido_id]);
        
        $stmt = $pdo->prepare("
            INSERT INTO auditoria (user_id, accion, tabla_afectada, registro_id, valor_anterior, ip_address)
            VALUES (?, 'eliminar', 'partidos', ?, ?, ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'], 
            $partido_id,             json_encode(['estado' => $partido['estado'], 'fecha' => $partido['fecha_partido']]),
            $_SERVER['REMOTE_ADDR']
        ]);
        
        $pdo->commit();
        header('Location: index.php?msg=partido_eliminado');
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $error_msg = "Error al eliminar: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Eliminar Partido - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .mobile-header { display: none; position: fixed; top: 0; left: 0; right: 0; height: 60px; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: white; padding: 0 15px; display: flex; align-items: center; justify-content: space-between; z-index: 1000; }
        .mobile-header .menu-btn { background: none; border: none; color: white; font-size: 24px; cursor: pointer; }
        .mobile-header .logo { font-size: 18px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999; opacity: 0; transition: opacity 0.3s; }
        .sidebar-overlay.active { display: block; opacity: 1; }
        .sidebar { position: fixed; left: 20px; top: 20px; bottom: 20px; width: 280px; background: #ffffff; border-radius: 20px; padding: 30px 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.1); overflow-y: auto; z-index: 1000; transition: transform 0.3s ease; }
        .close-sidebar { display: none; position: absolute; top: 15px; right: 15px; background: none; border: none; color: #718096; font-size: 20px; cursor: pointer; }
        .brand { text-align: center; margin-bottom: 35px; padding-bottom: 25px; border-bottom: 2px solid #e2e8f0; }
        .brand-icon { width: 70px; height: 70px; background: linear-gradient(135deg, #1e3c72, #2a5298); border-radius: 16px; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: #1e3c72; margin-bottom: 4px; }
        .brand p { color: #718096; font-size: 11px; }
        .nav-menu { list-style: none; margin-bottom: 25px; }
        .nav-item { margin-bottom: 6px; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: #4a5568; text-decoration: none; border-radius: 10px; transition: all 0.3s; font-weight: 600; font-size: 14px; }
        .nav-link:hover, .nav-link.active { background: #1e3c72; color: white; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .nav-link.has-submenu { justify-content: space-between; }
        .nav-link .arrow { transition: transform 0.3s; font-size: 12px; }
        .nav-link.active .arrow { transform: rotate(180deg); }
        .submenu { list-style: none; max-height: 0; overflow: hidden; transition: max-height 0.3s ease; margin-left: 0; }
        .submenu.open { max-height: 200px; }
        .submenu .nav-link { padding-left: 48px; font-size: 13px; font-weight: 500; background: #f7fafc; }
        .submenu .nav-link:hover { background: #cbd5e0; }
        .submenu .nav-link.active { background: #1e3c72; color: white; }
        .logout-section { margin-top: auto; padding-top: 20px; border-top: 2px solid #e2e8f0; }        .logout-btn { display: flex; align-items: center; justify-content: center; gap: 8px; padding: 12px; background: #ff4757; color: white; border-radius: 10px; text-decoration: none; font-weight: 600; margin-bottom: 10px; }
        .logout-btn:hover { background: #ff3344; }
        .main-wrapper { margin-left: 320px; min-height: 100vh; }
        .modal-container { background: white; border-radius: 20px; padding: 40px; max-width: 500px; width: 90%; box-shadow: 0 10px 40px rgba(0,0,0,0.2); text-align: center; }
        .icon-danger { width: 80px; height: 80px; background: #fee2e2; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px; color: #dc2626; font-size: 36px; }
        h1 { color: #1e293b; margin-bottom: 10px; font-size: 24px; }
        p { color: #64748b; margin-bottom: 25px; line-height: 1.6; }
        .btn-group { display: flex; gap: 12px; justify-content: center; }
        .btn { padding: 12px 24px; border-radius: 10px; font-weight: 700; cursor: pointer; transition: all 0.3s; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-danger { background: #dc2626; color: white; border: none; }
        .btn-danger:hover { background: #b91c1c; }
        .btn-secondary { background: #e2e8f0; color: #475569; border: none; }
        .btn-secondary:hover { background: #cbd5e1; }
        .alert { background: #fee2e2; color: #991b1b; border: 2px solid #f87171; padding: 15px; border-radius: 10px; margin-bottom: 20px; text-align: left; }
        @media(max-width: 1024px) {
            .mobile-header { display: flex; }
            .sidebar { left: 0; top: 0; bottom: 0; width: 280px; border-radius: 0; transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .close-sidebar { display: block; }
            .main-wrapper { margin-left: 0; margin-top: 70px; }
        }
    </style>
</head>
<body>
    <header class="mobile-header">
        <button class="menu-btn" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-futbol"></i> La Guardia FC</div>
        <div style="width:36px"></div>
    </header>
    <div class="sidebar-overlay" id="overlay" onclick="toggleMenu()"></div>
    <aside class="sidebar" id="sidebar">
        <button class="close-sidebar" onclick="toggleMenu()"><i class="fas fa-times"></i></button>
        <div class="brand">
            <div class="brand-icon"><i class="fas fa-futbol"></i></div>
            <h1>La Guardia FC</h1>
            <p>Panel del Entrenador</p>
        </div>
        <ul class="nav-menu">
            <li class="nav-item"><a href="../../admin/index.php" class="nav-link"><i class="fas fa-home"></i> Dashboard</a></li>
            <li class="nav-item"><a href="../../admin/jugadores.php" class="nav-link"><i class="fas fa-users"></i> Jugadores</a></li>
            <li class="nav-item">
                <a href="javascript:void(0)" class="nav-link has-submenu active" onclick="toggleSubmenu('partidos-submenu', this)">
                    <div style="display:flex;align-items:center;gap:12px;"><i class="fas fa-futbol"></i> Partidos</div>
                    <i class="fas fa-chevron-down arrow"></i>
                </a>
                <ul class="submenu open" id="partidos-submenu">
                    <li><a href="index.php" class="nav-link">Calendario</a></li>
                    <li><a href="posiciones.php" class="nav-link">Posiciones</a></li>
                    <li><a href="crear.php" class="nav-link">Crear Partido</a></li>
                    <li><a href="eventos.php" class="nav-link">Eventos en Vivo</a></li>                    <li><a href="alineaciones.php" class="nav-link">Alineaciones</a></li>
                    <li><a href="estadisticas.php" class="nav-link">Estadísticas</a></li>
                    <li><a href="editar.php" class="nav-link">Editar Partido</a></li>
                    <li><a href="eliminar.php" class="nav-link active">Eliminar</a></li>
                </ul>
            </li>
        </ul>
        <div class="logout-section"><a href="../../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Cerrar Sesion</a></div>
    </aside>
    <div class="main-wrapper">
        <div class="modal-container">
            <?php if ($error_msg): ?>
            <div class="alert"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error_msg); ?></div>
            <div class="btn-group"><a href="index.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Volver</a></div>
            <?php else: ?>
            <div class="icon-danger"><i class="fas fa-trash-alt"></i></div>
            <h1>¿Eliminar este partido?</h1>
            <p>Esta acción no se puede deshacer. Se eliminarán también las alineaciones, eventos y permisos asociados a este partido.<br><br><strong>¿Está completamente seguro?</strong></p>
            <form method="POST" action="">
                <div class="btn-group">
                    <a href="index.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancelar</a>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> Sí, Eliminar</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <script>
        function toggleMenu() { document.getElementById('sidebar').classList.toggle('open'); document.getElementById('overlay').classList.toggle('active'); }
        function toggleSubmenu(submenuId, linkElement) {
            document.querySelectorAll('.submenu').forEach(sm => { if(sm.id !== submenuId) sm.classList.remove('open'); });
            document.querySelectorAll('.nav-link.has-submenu').forEach(lnk => { if(lnk !== linkElement) lnk.classList.remove('active'); });
            document.getElementById(submenuId).classList.toggle('open');
            linkElement.classList.toggle('active');
        }
    </script>
</body>
</html>