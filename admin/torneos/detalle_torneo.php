<?php
session_start();
if (!isset($_SESSION['user_id'])) { header('Location: ../../login.php'); exit; }
require_once '../../config/config.php';
$pdo = getDBConnection();

$torneo_id = $_GET['id'] ?? null;
if (!$torneo_id) { header('Location: index.php'); exit; }

// Datos del Torneo
$stmt = $pdo->prepare("SELECT * FROM torneos WHERE id = ?");
$stmt->execute([$torneo_id]);
$torneo = $stmt->fetch();

// Obtener Jugadores y sus estadísticas resumen
$stmt = $pdo->prepare("
    SELECT u.id, u.nombre, u.apellido, u.avatar, r.*
    FROM resumen_jugador_torneo r
    JOIN users u ON r.jugador_id = u.id
    WHERE r.torneo_id = ?
    ORDER BY r.goles DESC, r.partidos_jugados DESC
");
$stmt->execute([$torneo_id]);
$jugadores = $stmt->fetchAll();

// Obtener historial de auditoría
$log_stmt = $pdo->prepare("
    SELECT mal.*, p.equipo_local, p.equipo_visitante, u.nombre as usuario
    FROM match_audit_log mal
    JOIN partidos p ON mal.partido_id = p.id
    JOIN users u ON mal.usuario_id = u.id
    WHERE mal.torneo_id = ?
    ORDER BY mal.fecha_registro DESC
");
$log_stmt->execute([$torneo_id]);
$logs = $log_stmt->fetchAll();

// Si no hay resumen, generamos uno al vuelo (Primera vez)
if (empty($jugadores)) {
    // Lógica para calcular estadísticas iniciales basadas en partidos y eventos
    // ... (Por simplicidad, asumimos que al ver el torneo se calculan o se muestran vacíos hasta jugar)
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle Torneo - <?php echo htmlspecialchars($torneo['nombre']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; padding: 20px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; border-bottom: 1px solid #334155; padding-bottom: 20px; }
        .btn-back { color: #94a3b8; text-decoration: none; display: flex; align-items: center; gap: 8px; }
        .player-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
        .player-card { background: #1e293b; padding: 20px; border-radius: 12px; border: 1px solid #334155; transition: 0.3s; }
        .player-card:hover { border-color: #38bdf8; }
        .player-header { display: flex; align-items: center; gap: 15px; margin-bottom: 15px; }
        .avatar { width: 50px; height: 50px; background: #334155; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 20px; }
        .stats { display: flex; justify-content: space-around; text-align: center; background: #0f172a; padding: 10px; border-radius: 8px; margin-bottom: 15px; }
        .stat-val { font-size: 18px; font-weight: bold; color: #38bdf8; }
        .stat-label { font-size: 10px; color: #94a3b8; text-transform: uppercase; }
        .btn-detail { display: block; width: 100%; padding: 10px; background: #38bdf8; color: #0f172a; text-align: center; text-decoration: none; border-radius: 8px; font-weight: bold; }
        .btn-detail:hover { background: #7dd3fc; }
        
        /* ESTILOS PARA AUDITORÍA */
        .audit-section { margin-top: 50px; padding-top: 30px; border-top: 2px solid #334155; }
        .audit-title { font-size: 22px; color: #38bdf8; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .audit-list { display: grid; gap: 15px; }
        .audit-item { background: #1e293b; border-radius: 12px; padding: 20px; border-left: 4px solid #38bdf8; }
        .audit-match { font-weight: 600; color: white; margin-bottom: 8px; }
        .audit-meta { color: #94a3b8; font-size: 13px; display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 8px; }
        .audit-change { font-weight: bold; padding: 2px 8px; border-radius: 4px; }
        .change-suspendido { background: #f59e0b20; color: #fbbf24; }
        .change-cancelado { background: #ef444420; color: #f87171; }
        .change-reprogramado { background: #3b82f620; color: #60a5fa; }
        .change-finalizado { background: #10b98120; color: #34d399; }
        .change-resultado { background: #10b98120; color: #34d399; }
        .audit-motivo { margin-top: 10px; padding-top: 10px; border-top: 1px solid #334155; color: #cbd5e1; font-style: italic; font-size: 13px; }
        .audit-motivo i { color: #94a3b8; margin-right: 5px; }
        .empty-audit { text-align: center; padding: 40px; color: #94a3b8; background: #1e293b; border-radius: 12px; }
        .btn-report { background: #64748b; color: white; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: bold; display: inline-flex; align-items: center; gap: 8px; margin-top: 20px; }
        .btn-report:hover { background: #475569; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <a href="index.php" class="btn-back"><i class="fas fa-arrow-left"></i> Volver</a>
            <h1 style="margin-top: 10px;"><?php echo htmlspecialchars($torneo['nombre']); ?></h1>
        </div>
        <a href="torneo_reportes.php?id=<?php echo $torneo_id; ?>" class="btn-report">
            <i class="fas fa-file-alt"></i> Ver Reporte Completo
        </a>
    </div>

    <h2 style="margin-bottom: 20px;"><i class="fas fa-users"></i> Jugadores y Rendimiento</h2>
    
    <?php if (empty($jugadores)): ?>
        <div style="text-align: center; padding: 40px; color: #94a3b8;">
            <i class="fas fa-info-circle" style="font-size: 40px; margin-bottom: 10px;"></i>
            <p>Aún no hay datos registrados para este torneo.</p>
        </div>
    <?php else: ?>
        <div class="player-grid">
            <?php foreach ($jugadores as $j): ?>
            <div class="player-card">
                <div class="player-header">
                    <div class="avatar"><?php echo strtoupper(substr($j['nombre'],0,1)); ?></div>
                    <div>
                        <strong><?php echo htmlspecialchars($j['nombre'] . ' ' . $j['apellido']); ?></strong>
                    </div>
                </div>
                <div class="stats">
                    <div><div class="stat-val"><?php echo $j['partidos_jugados']; ?></div><div class="stat-label">PJ</div></div>
                    <div><div class="stat-val"><?php echo $j['minutos_totales']; ?></div><div class="stat-label">Min</div></div>
                    <div><div class="stat-val"><?php echo $j['goles']; ?></div><div class="stat-label">Goles</div></div>
                    <div><div class="stat-val" style="color:#fbbf24"><?php echo $j['amarillas']; ?></div><div class="stat-label">🟨</div></div>
                </div>
                <a href="historial_jugador.php?id=<?php echo $j['id']; ?>&torneo=<?php echo $torneo_id; ?>" class="btn-detail">
                    Ver Detalle de Partidos
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- SECCIÓN DE AUDITORÍA / HISTORIAL -->
    <div class="audit-section">
        <h2 class="audit-title"><i class="fas fa-history"></i> Historial de Incidentes y Cambios</h2>
        
        <?php if (empty($logs)): ?>
            <div class="empty-audit">
                <i class="fas fa-clipboard-list" style="font-size: 40px; opacity: 0.3; margin-bottom: 10px;"></i>
                <p>No hay cambios de estado registrados.</p>
            </div>
        <?php else: ?>
            <div class="audit-list">
                <?php foreach ($logs as $log): 
                    $color = match($log['estado_nuevo']) {
                        'suspendido' => '#f59e0b',
                        'cancelado' => '#ef4444',
                        'reprogramado' => '#3b82f6',
                        'finalizado' => '#10b981',
                        default => '#38bdf8'
                    };
                    
                    $changeClass = 'change-' . $log['estado_nuevo'];
                    if ($log['resultado_anterior']) {
                        $changeClass = 'change-resultado';
                        $cambio = "Resultado: {$log['resultado_anterior']} → {$log['resultado_nuevo']}";
                    } else {
                        $cambio = "Estado: {$log['estado_anterior']} → {$log['estado_nuevo']}";
                    }
                ?>
                <div class="audit-item" style="border-left-color: <?php echo $color; ?>;">
                    <div class="audit-match">
                        <?php echo htmlspecialchars($log['equipo_local']); ?> vs <?php echo htmlspecialchars($log['equipo_visitante']); ?>
                    </div>
                    <div class="audit-meta">
                        <span><i class="fas fa-clock"></i> <?php echo date('d/m/Y H:i', strtotime($log['fecha_registro'])); ?></span>
                        <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($log['usuario']); ?></span>
                        <span class="audit-change <?php echo $changeClass; ?>">
                            <?php echo $cambio; ?>
                        </span>
                    </div>
                    <div class="audit-motivo">
                        <i class="fas fa-comment-alt"></i> 
                        <strong>Motivo:</strong> <?php echo nl2br(htmlspecialchars($log['motivo'])); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>