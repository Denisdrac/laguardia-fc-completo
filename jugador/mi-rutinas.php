<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$user_name = $_SESSION['user_name'] ?? 'Jugador';
$user_id = $_SESSION['user_id'];

// DEBUG: Muestra el ID con el que entraste (puedes borrar esto luego)
// echo "Tu ID es: " . $user_id;

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    // 1. Buscar la rutina activa de ESTE usuario
    // Usamos una consulta más simple primero para verificar que existe
    $stmt = $pdo->prepare("SELECT * FROM gym_asignaciones WHERE user_id = ? AND estado = 'Activa' ORDER BY fecha_inicio DESC LIMIT 1");
    $stmt->execute(array($user_id));
    $asignacion = $stmt->fetch();
    
    $rutina_activa = null;
    $ejercicios_rutina = array();
    
    if ($asignacion) {
        $rutina_id = $asignacion['rutina_id'];
        
        // 2. Obtener datos de la rutina
        $stmt = $pdo->prepare("SELECT * FROM gym_rutinas WHERE id = ?");
        $stmt->execute(array($rutina_id));
        $rutina_activa = $stmt->fetch();
        
        if ($rutina_activa) {
            // 3. Obtener los ejercicios de esa rutina
            $stmt = $pdo->prepare("
                SELECT rd.*, e.nombre, e.grupo_muscular, e.nivel_dificultad
                FROM gym_rutina_detalle rd
                JOIN gym_ejercicios e ON rd.ejercicio_id = e.id
                WHERE rd.rutina_id = ?
                ORDER BY rd.orden_ejecucion ASC
            ");
            $stmt->execute(array($rutina_id));
            $ejercicios_rutina = $stmt->fetchAll();
        }
    }
    
    // Frase motivacional
    $stmt = $pdo->query("SELECT texto FROM frases_motivacionales ORDER BY RAND() LIMIT 1");
    $frase = $stmt->fetch();
    
    // Racha
    $stmt = $pdo->prepare("SELECT fecha FROM gym_asistencia WHERE user_id = ? AND completado = 1 ORDER BY fecha DESC");
    $stmt->execute(array($user_id));
    $fechas = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $racha = 0;
    $hoy = date('Y-m-d');
    // Lógica simple de racha (si hay actividad hoy o ayer)
    if (!empty($fechas)) {
        $ultima_fecha = $fechas[0];
        if ($ultima_fecha >= date('Y-m-d', strtotime('-1 day'))) {
            $racha = 1; // Al menos fue ayer o hoy
        }
    }
    
} catch (Exception $e) {
    // echo "Error SQL: " . $e->getMessage(); 
    $rutina_activa = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mi Rutina - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* MISMOS ESTILOS QUE ANTERIORMENTE (Copia los estilos del archivo anterior aquí) */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); min-height: 100vh; }
        .mobile-header { display: none; position: fixed; top: 0; left: 0; right: 0; height: 60px; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: white; padding: 0 15px; display: flex; align-items: center; justify-content: space-between; z-index: 1000; box-shadow: 0 2px 10px rgba(0,0,0,0.2); }
        .mobile-header .menu-btn { background: none; border: none; color: white; font-size: 24px; cursor: pointer; padding: 10px; }
        .mobile-header .logo { font-size: 18px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 1001; opacity: 0; transition: opacity 0.3s; }
        .sidebar-overlay.active { display: block; opacity: 1; }
        .sidebar { position: fixed; left: 20px; top: 20px; bottom: 20px; width: 280px; background: #ffffff; border-radius: 20px; padding: 30px 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.2); overflow-y: auto; z-index: 1002; transition: transform 0.3s ease; display: flex; flex-direction: column; }
        .close-sidebar { display: none; position: absolute; top: 15px; right: 15px; background: none; border: none; color: #718096; font-size: 20px; cursor: pointer; }
        .brand { text-align: center; margin-bottom: 35px; padding-bottom: 25px; border-bottom: 2px solid #e2e8f0; }
        .brand-icon { width: 70px; height: 70px; background: linear-gradient(135deg, #1e3c72, #2a5298); border-radius: 16px; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: #1e3c72; margin-bottom: 4px; }
        .brand p { color: #718096; font-size: 11px; }
        .nav-menu { list-style: none; margin-bottom: 25px; flex: 1; }
        .nav-item { margin-bottom: 6px; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: #4a5568; text-decoration: none; border-radius: 10px; transition: all 0.3s; font-weight: 600; font-size: 14px; }
        .nav-link:hover, .nav-link.active { background: #1e3c72; color: white; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .logout-btn { margin-top: auto; padding-top: 20px; border-top: 2px solid #e2e8f0; }
        .logout-btn .nav-link { background: #e53e3e; color: white; justify-content: center; }
        .main-content { margin-left: 320px; padding: 35px 40px; }
        .page-header { margin-bottom: 30px; }
        .page-header h1 { font-size: 28px; color: white; font-weight: 700; margin-bottom: 6px; }
        .page-header p { color: rgba(255,255,255,0.9); font-size: 14px; }
        .frase-box { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 16px; text-align: center; box-shadow: 0 4px 15px rgba(0,0,0,0.2); margin-bottom: 25px; }
        .frase-box i { font-size: 28px; margin-bottom: 10px; opacity: 0.9; }
        .frase-box p { font-size: 15px; font-style: italic; line-height: 1.5; }
        .card { background: #ffffff; border-radius: 16px; padding: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); margin-bottom: 24px; }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 12px; border-bottom: 2px solid #e2e8f0; }
        .card-title { font-size: 18px; font-weight: 700; color: #1e3c72; }
        .card-subtitle { font-size: 13px; color: #718096; margin-top: 4px; }
        .stats-row { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 20px; }
        .stat-mini { background: #f7fafc; padding: 15px; border-radius: 12px; text-align: center; }
        .stat-mini-value { font-size: 24px; font-weight: 700; color: #1e3c72; }
        .stat-mini-label { font-size: 12px; color: #718096; margin-top: 4px; }
        .btn-checkin { width: 100%; padding: 16px; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: white; border: none; border-radius: 12px; font-size: 16px; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 10px; box-shadow: 0 4px 15px rgba(30,60,114,0.3); transition: all 0.3s; text-decoration: none; }
        .btn-checkin:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(30,60,114,0.4); }
        .ejercicio-item { background: #f8fafc; border-radius: 12px; padding: 16px; margin-bottom: 12px; border-left: 4px solid #1e3c72; }
        .ejercicio-nombre { font-weight: 700; color: #2d3748; font-size: 15px; margin-bottom: 6px; }
        .ejercicio-grupo { display: inline-block; background: #e2e8f0; padding: 3px 10px; border-radius: 12px; font-size: 11px; color: #4a5568; margin-bottom: 10px; }
        .ejercicio-meta { display: flex; gap: 15px; margin-top: 10px; font-size: 13px; color: #4a5568; flex-wrap: wrap; }
        .ejercicio-meta span { display: flex; align-items: center; gap: 5px; }
        .btn-youtube { display: inline-flex; align-items: center; gap: 6px; background: #FF0000; color: white; padding: 6px 12px; border-radius: 20px; font-size: 12px; text-decoration: none; margin-top: 10px; }
        .btn-youtube:hover { background: #cc0000; }
        .empty-state { text-align: center; padding: 40px 20px; color: #718096; }
        .empty-state i { font-size: 64px; margin-bottom: 16px; opacity: 0.3; }
        @media(max-width: 1024px) {
            .mobile-header { display: flex; }
            .sidebar { left: 0; top: 0; bottom: 0; width: 280px; border-radius: 0; transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .close-sidebar { display: block; }
            .main-content { margin-left: 0; margin-top: 60px; padding: 20px 15px; }
            .stats-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <header class="mobile-header">
        <button class="menu-btn" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-futbol"></i> La Guardia FC</div>
    </header>
    <div class="sidebar-overlay" id="overlay" onclick="toggleMenu()"></div>

    <aside class="sidebar" id="sidebar">
        <button class="close-sidebar" onclick="toggleMenu()"><i class="fas fa-times"></i></button>
        <div class="brand">
            <div class="brand-icon"><i class="fas fa-futbol"></i></div>
            <h1>La Guardia FC</h1>
            <p>Panel del Jugador</p>
        </div>
        <ul class="nav-menu">
            <li class="nav-item"><a href="index.php" class="nav-link"><i class="fas fa-home"></i> Inicio</a></li>
            <li class="nav-item"><a href="entrenamientos.php" class="nav-link"><i class="fas fa-dumbbell"></i> Rutina</a></li>
            <li class="nav-item"><a href="evaluaciones.php" class="nav-link"><i class="fas fa-clipboard-check"></i> Evaluaciones</a></li>
            <li class="nav-item"><a href="mi-dieta.php" class="nav-link"><i class="fas fa-apple-alt"></i> Dieta</a></li>
            <li class="nav-item"><a href="mi-rutinas.php" class="nav-link active"><i class="fas fa-dumbbell"></i> Rutina</a></li>
            <li class="nav-item"><a href="mi-progreso.php" class="nav-link"><i class="fas fa-chart-line"></i> Progreso</a></li>
            <li class="nav-item"><a href="mensajes.php" class="nav-link"><i class="fas fa-envelope"></i> Mensajes</a></li>
            <li class="nav-item"><a href="perfil.php" class="nav-link"><i class="fas fa-user"></i> Perfil</a></li>
        </ul>
        <div class="logout-btn"><a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesion</a></div>
    </aside>

    <main class="main-content">
        <div class="page-header">
            <h1>Mi Rutina de Gimnasio</h1>
            <p>¡Vamos con todo, <?php echo htmlspecialchars($user_name); ?>!</p>
        </div>

        <?php if(!empty($frase['texto'])): ?>
        <div class="frase-box">
            <i class="fas fa-quote-left"></i>
            <p><?php echo htmlspecialchars($frase['texto']); ?></p>
        </div>
        <?php endif; ?>

        <?php if(!$rutina_activa): ?>
        <div class="card">
            <div class="empty-state">
                <i class="fas fa-dumbbell"></i>
                <h3>No tienes una rutina asignada</h3>
                <p>El entrenador te asignara una rutina pronto. ID Usuario: <?php echo $user_id; ?></p>
            </div>
        </div>
        <?php else: ?>
        
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><?php echo htmlspecialchars($rutina_activa['nombre']); ?></div>
                    <div class="card-subtitle">Asignada el: <?php echo date('d/m/Y', strtotime($asignacion['fecha_inicio'])); ?></div>
                </div>
                <div style="text-align: right;">
                    <div style="font-size: 28px; font-weight: 700; color: #38a169;"><?php echo $racha; ?></div>
                    <div style="font-size: 11px; color: #718096;">dias de racha</div>
                </div>
            </div>

            <div class="stats-row">
                <div class="stat-mini">
                    <div class="stat-mini-value"><?php echo count($ejercicios_rutina); ?></div>
                    <div class="stat-mini-label">Ejercicios</div>
                </div>
                <div class="stat-mini">
                    <div class="stat-mini-value"><?php echo $racha; ?></div>
                    <div class="stat-mini-label">Dias consecutivos</div>
                </div>
            </div>

            <a href="checkin.php?asignacion=<?php echo $asignacion['id']; ?>" class="btn-checkin">
                <i class="fas fa-check-circle"></i>
                Llegue al Gym - Iniciar Entrenamiento
            </a>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-title">Ejercicios de la Rutina</div>
            </div>

            <?php if(empty($ejercicios_rutina)): ?>
            <div class="empty-state"><i class="fas fa-list"></i><p>No hay ejercicios en esta rutina</p></div>
            <?php else: ?>
                <?php foreach($ejercicios_rutina as $index => $ej): ?>
                <div class="ejercicio-item">
                    <div class="ejercicio-nombre"><?php echo ($index + 1); ?>. <?php echo htmlspecialchars($ej['nombre']); ?></div>
                    <span class="ejercicio-grupo"><?php echo htmlspecialchars($ej['grupo_muscular']); ?></span>
                    <div class="ejercicio-meta">
                        <span><i class="fas fa-layer-group" style="color:#1e3c72;"></i> <?php echo $ej['series']; ?> series</span>
                        <span><i class="fas fa-repeat" style="color:#38a169;"></i> <?php echo htmlspecialchars($ej['repeticiones']); ?> reps</span>
                    </div>
                    <a href="https://www.youtube.com/results?search_query=<?php echo urlencode($ej['nombre'] . ' tecnica correcta'); ?>" target="_blank" class="btn-youtube">
                        <i class="fab fa-youtube"></i> Ver Video
                    </a>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php endif; ?>
    </main>

    <script>
        function toggleMenu() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }
    </script>
</body>
</html>