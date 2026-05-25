<?php
session_start();

// Activar reporte de errores para debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

try {
    if (!file_exists('../../config/config.php')) {
        throw new Exception("No se encontró config.php");
    }
    
    require_once '../../config/config.php';
    
    if (!function_exists('getDBConnection')) {
        throw new Exception("Función getDBConnection no existe");
    }
    
    $pdo = getDBConnection();
    
    $temporada_id = $_GET['id'] ?? null;
    if (!$temporada_id) { 
        header('Location: por_temporada.php'); 
        exit; 
    }
    
    // Obtener datos básicos de la temporada
    $stmt = $pdo->prepare("SELECT * FROM temporadas WHERE id = ?");
    $stmt->execute([$temporada_id]);
    $temporada = $stmt->fetch();
    
    if (!$temporada) {
        throw new Exception("Temporada no encontrada");
    }
    
    // Contar torneos (consulta simplificada)
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM torneos WHERE temporada_id = ?");
    $stmt->execute([$temporada_id]);
    $total_torneos = $stmt->fetch()['total'];
    
    // Contar partidos
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM partidos WHERE torneo_id IN (SELECT id FROM torneos WHERE temporada_id = ?)");
    $stmt->execute([$temporada_id]);
    $total_partidos = $stmt->fetch()['total'];
        // Obtener torneos
    $stmt = $pdo->prepare("SELECT id, nombre, tipo, estado FROM torneos WHERE temporada_id = ? ORDER BY id DESC");
    $stmt->execute([$temporada_id]);
    $torneos = $stmt->fetchAll();
    
} catch (Exception $e) {
    echo "<h1>Error:</h1><p>" . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Temporada <?php echo htmlspecialchars($temporada['anio_inicio'] ?? '?'); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; padding: 20px; }
        .header { margin-bottom: 30px; }
        .btn-back { color: #94a3b8; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; margin-bottom: 15px; }
        .summary { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 30px; }
        .stat-card { background: #1e293b; padding: 20px; border-radius: 12px; text-align: center; }
        .stat-card h3 { font-size: 32px; color: #38bdf8; margin: 0; }
        .stat-card p { color: #94a3b8; margin: 5px 0 0; }
        .section { margin-bottom: 30px; }
        .section-title { font-size: 20px; color: #38bdf8; margin-bottom: 15px; }
        .tournament-list { display: grid; gap: 10px; }
        .tournament-card { background: #1e293b; padding: 15px; border-radius: 8px; border: 1px solid #334155; }
        .tournament-card h3 { margin: 0 0 5px; color: white; }
        .tournament-card p { margin: 0; color: #94a3b8; font-size: 13px; }
    </style>
</head>
<body>
    <a href="por_temporada.php" class="btn-back"><i class="fas fa-arrow-left"></i> Volver</a>
    
    <div class="header">
        <h1 style="font-size: 28px; margin-bottom: 5px;">📅 Temporada <?php echo htmlspecialchars($temporada['anio_inicio'] ?? '?'); ?></h1>
        <p style="color: #94a3b8;"><?php echo htmlspecialchars($temporada['nombre'] ?? ''); ?></p>
    </div>

    <div class="summary">
        <div class="stat-card">
            <h3><?php echo $total_torneos; ?></h3>
            <p>Torneos</p>
        </div>
        <div class="stat-card">
            <h3><?php echo $total_partidos; ?></h3>
            <p>Partidos</p>        </div>
    </div>

    <div class="section">
        <h2 class="section-title"><i class="fas fa-trophy"></i> Torneos</h2>
        <?php if (empty($torneos)): ?>
            <p style="color: #94a3b8;">No hay torneos registrados</p>
        <?php else: ?>
            <div class="tournament-list">
                <?php foreach ($torneos as $t): ?>
                <div class="tournament-card">
                    <h3><?php echo htmlspecialchars($t['nombre']); ?></h3>
                    <p>Tipo: <?php echo htmlspecialchars($t['tipo'] ?? 'N/A'); ?> | Estado: <?php echo htmlspecialchars($t['estado'] ?? 'N/A'); ?></p>
                    <a href="../match_manager/torneo_detalle.php?id=<?php echo $t['id']; ?>" style="color: #38bdf8; text-decoration: none; display: inline-block; margin-top: 8px;">Ver detalle →</a>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>