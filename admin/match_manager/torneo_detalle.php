<?php
session_start();
// Activar errores para ver si algo falla (quitar en producción si quieres)
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

// Incluir configuración
if (file_exists('../../config/config.php')) {
    require_once '../../config/config.php';
} else {
    die("Error crítico: No se encuentra config.php en ../../config/");
}

try {
    // Conexión DB
    $pdo = getDBConnection();
    
    // Obtener ID del torneo
    $torneo_id = $_GET['id'] ?? 0;
    
    if ($torneo_id == 0) {
        header('Location: torneo_ver.php');
        exit;
    }
    
    // Consulta segura del torneo
    $stmt = $pdo->prepare("SELECT * FROM torneos WHERE id = ?");
    $stmt->execute([$torneo_id]);
    $torneo = $stmt->fetch();
    
    if (!$torneo) {
        die("Error: Torneo no encontrado.");
    }
    
    // Contar equipos (Seguro)
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM torneo_equipos WHERE torneo_id = ?");
    $stmt->execute([$torneo_id]);
    $total_equipos = $stmt->fetch()['total'] ?? 0;
    
    // Contar partidos (Seguro)
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM partidos WHERE torneo_id = ?");
    $stmt->execute([$torneo_id]);
    $total_partidos = $stmt->fetch()['total'] ?? 0;

} catch (Exception $e) {    die("Error de Base de Datos: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle Torneo - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; padding: 20px; }
        
        .header { margin-bottom: 30px; }
        .btn-back { color: #94a3b8; text-decoration: none; display: flex; align-items: center; gap: 8px; margin-bottom: 15px; width: fit-content; }
        .btn-back:hover { color: #38bdf8; }
        
        .card { background: #1e293b; border-radius: 12px; padding: 20px; margin-bottom: 20px; border: 1px solid #334155; }
        .card h2 { color: #38bdf8; margin-bottom: 15px; font-size: 20px; display: flex; align-items: center; gap: 10px; }
        
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; }
        .info-item { background: #0f172a; padding: 15px; border-radius: 8px; text-align: center; }
        .info-item h3 { font-size: 24px; color: white; margin-bottom: 5px; }
        .info-item p { color: #94a3b8; font-size: 12px; text-transform: uppercase; }
        
        .btn-action { display: block; width: 100%; padding: 15px; background: #10b981; color: white; text-align: center; text-decoration: none; border-radius: 10px; font-weight: bold; font-size: 16px; margin-top: 10px; }
        .btn-action:hover { background: #059669; }
        
        .status-badge { padding: 5px 10px; border-radius: 15px; font-size: 12px; font-weight: bold; background: #334155; color: #94a3b8; }
    </style>
</head>
<body>
    <a href="../torneos/detalle_temporada.php?id=<?php echo $torneo['temporada_id']; ?>" class="btn-back">
        <i class="fas fa-arrow-left"></i> Volver a la Temporada
    </a>
    
    <div class="header">
        <h1 style="font-size: 28px; margin-bottom: 5px;">
            <i class="fas fa-trophy" style="color: #38bdf8;"></i> 
            <?php echo htmlspecialchars($torneo['nombre']); ?>
        </h1>
        <p style="color: #94a3b8;">
            Estado: <span class="status-badge"><?php echo ucfirst($torneo['estado']); ?></span> | 
            Tipo: <?php echo ucfirst($torneo['tipo']); ?>
        </p>
    </div>

    <!-- DATOS RÁPIDOS -->
    <div class="card">        <h2><i class="fas fa-chart-pie"></i> Resumen</h2>
        <div class="info-grid">
            <div class="info-item">
                <h3><?php echo $total_equipos; ?></h3>
                <p>Equipos</p>
            </div>
            <div class="info-item">
                <h3><?php echo $total_partidos; ?></h3>
                <p>Partidos</p>
            </div>
        </div>
    </div>
    <!-- Botón para Editar -->
<div style="margin-bottom: 15px;">
    <a href="torneo_editar.php?id=<?php echo $torneo['id']; ?>" style="
        display: inline-flex; align-items: center; gap: 8px;
        background: #f59e0b; color: #0f172a; padding: 10px 20px;
        border-radius: 8px; text-decoration: none; font-weight: bold;
    ">
        <i class="fas fa-edit"></i> Editar Torneo
    </a>
</div>

    <!-- ACCIÓN PRINCIPAL: FIXTURE -->
    <div class="card">
        <h2><i class="fas fa-calendar-alt"></i> Calendario</h2>
        <p style="color: #94a3b8; margin-bottom: 15px;">
            Gestiona las fechas, horarios y canchas de los partidos.
        </p>
        
        <!-- Botón mágico al Fixture -->
        <a href="torneo_fixture.php?id=<?php echo $torneo['id']; ?>" class="btn-action">
            <i class="fas fa-edit"></i> <?php echo $total_partidos > 0 ? 'Editar Fixture / Fechas' : 'Generar Fixture Automático'; ?>
        </a>
    </div>

</body>
</html>