<?php
session_start();

// Verificar sesión
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

// Incluir configuración con verificación
if (!file_exists('../../config/config.php')) {
    die("Error: No se encontró el archivo de configuración");
}

require_once '../../config/config.php';

// Verificar función de conexión
if (!function_exists('getDBConnection')) {
    die("Error: Función getDBConnection no existe");
}

try {
    $pdo = getDBConnection();
    
    // Verificar que la tabla temporadas existe
    $stmt = $pdo->query("
        SELECT 
            t.*, 
            COUNT(DISTINCT tor.id) as total_torneos,
            COUNT(DISTINCT p.id) as total_partidos,
            COALESCE(SUM(p.resultado_local + p.resultado_visitante), 0) as total_goles
        FROM temporadas t
        LEFT JOIN torneos tor ON t.id = tor.temporada_id
        LEFT JOIN partidos p ON tor.id = p.torneo_id
        GROUP BY t.id
        ORDER BY t.anio_inicio DESC
    ");
    $temporadas = $stmt->fetchAll();
    
} catch (Exception $e) {
    die("Error de base de datos: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Temporadas - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; padding: 20px; }
        .header { text-align: center; margin-bottom: 30px; }
        .header h1 { font-size: 32px; color: #38bdf8; margin-bottom: 10px; }
        .btn-back { color: #94a3b8; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; margin-bottom: 20px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
        .card { background: linear-gradient(135deg, #1e293b 0%, #334155 100%); border-radius: 16px; padding: 25px; cursor: pointer; transition: 0.3s; border: 2px solid #475569; text-decoration: none; color: white; }
        .card:hover { border-color: #38bdf8; transform: translateY(-5px); }
        .card h3 { font-size: 28px; margin: 0; color: #38bdf8; }
        .card p { color: #94a3b8; font-size: 14px; margin: 5px 0; }
        .stats-mini { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 15px; }
        .stat-mini { background: rgba(15,23,42,0.5); padding: 10px; border-radius: 8px; text-align: center; }
        .stat-mini-value { font-size: 20px; font-weight: bold; color: #38bdf8; }
        .stat-mini-label { font-size: 11px; color: #94a3b8; }
    </style>
</head>
<body>
    <a href="index.php" class="btn-back"><i class="fas fa-arrow-left"></i> Volver a Torneos</a>
    <div class="header">
        <h1><i class="fas fa-calendar-alt"></i> Historial por Temporadas</h1>
        <p>Selecciona un año para ver estadísticas completas</p>
    </div>
    
    <div class="grid">
        <?php if (empty($temporadas)): ?>
            <p style="text-align: center; color: #94a3b8; grid-column: 1/-1;">No hay temporadas registradas</p>
        <?php else: ?>
            <?php foreach ($temporadas as $temp): ?>
            <a href="detalle_temporada.php?id=<?php echo $temp['id']; ?>" class="card">
                <h3><?php echo htmlspecialchars($temp['anio_inicio'] ?? 'Sin año'); ?></h3>
                <p><?php echo htmlspecialchars($temp['nombre'] ?? 'Sin nombre'); ?></p>
                <div class="stats-mini">
                    <div class="stat-mini">
                        <div class="stat-mini-value"><?php echo $temp['total_torneos'] ?? 0; ?></div>
                        <div class="stat-mini-label">Torneos</div>
                    </div>
                    <div class="stat-mini">
                        <div class="stat-mini-value"><?php echo $temp['total_partidos'] ?? 0; ?></div>
                        <div class="stat-mini-label">Partidos</div>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>