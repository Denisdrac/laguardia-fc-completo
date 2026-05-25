<?php
session_start();
if (!isset($_SESSION['user_id'])) { header('Location: ../../login.php'); exit; }
require_once '../../config/config.php';
$pdo = getDBConnection();

$jugador_id = $_GET['id'] ?? null;
$torneo_id = $_GET['torneo'] ?? null;

if (!$jugador_id || !$torneo_id) { header('Location: index.php'); exit; }

// Datos Jugador
$stmt = $pdo->prepare("SELECT nombre, apellido FROM users WHERE id = ?");
$stmt->execute([$jugador_id]);
$jugador = $stmt->fetch();

// Datos Torneo
$stmt = $pdo->prepare("SELECT nombre FROM torneos WHERE id = ?");
$stmt->execute([$torneo_id]);
$torneo = $stmt->fetch();

// CONSULTA MAESTRA: Obtiene todos los partidos del torneo y qué hizo el jugador en cada uno
$sql = "
    SELECT 
        p.id as partido_id, p.fecha_partido, p.hora_partido, p.equipo_local, p.equipo_visitante,
        a.condicion, a.minutos_jugados,
        
        -- Conteo de eventos mediante subconsultas para no duplicar filas
        (SELECT COUNT(*) FROM match_events WHERE partido_id = p.id AND jugador_id = ? AND tipo_evento = 'gol') as goles,
        (SELECT COUNT(*) FROM match_events WHERE partido_id = p.id AND jugador_id = ? AND tipo_evento = 'amarilla') as amarillas,
        (SELECT COUNT(*) FROM match_events WHERE partido_id = p.id AND jugador_id = ? AND tipo_evento = 'roja') as rojas,
        (SELECT COUNT(*) FROM match_events WHERE partido_id = p.id AND jugador_id = ? AND tipo_evento = 'lesion') as lesiones,
        (SELECT GROUP_CONCAT(motivo SEPARATOR ', ') FROM match_events WHERE partido_id = p.id AND jugador_id = ? AND tipo_evento = 'lesion') as motivo_lesion

    FROM partidos p
    LEFT JOIN alineaciones a ON p.id = a.partido_id AND a.jugador_id = ?
    
    WHERE p.torneo_id = ?
    ORDER BY p.fecha_partido ASC, p.hora_partido ASC
";

$stmt = $pdo->prepare($sql);
// Bind parameters para las subconsultas y joins
$stmt->execute([
    $jugador_id, $jugador_id, $jugador_id, $jugador_id, $jugador_id, // 5 veces para subconsultas
    $jugador_id, // 1 vez para el JOIN
    $torneo_id   // Filtro torneo
]);
$historial = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial - <?php echo htmlspecialchars($jugador['nombre']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; padding: 20px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .btn-back { color: #94a3b8; text-decoration: none; }
        
        .match-card { background: #1e293b; border-radius: 12px; margin-bottom: 15px; overflow: hidden; border: 1px solid #334155; }
        .match-header { background: #334155; padding: 10px 15px; font-size: 12px; display: flex; justify-content: space-between; color: #cbd5e1; }
        .match-body { padding: 15px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .teams { font-size: 18px; font-weight: bold; flex: 1; }
        .teams span { color: #38bdf8; }
        
        .player-stats { display: flex; gap: 15px; background: #0f172a; padding: 10px; border-radius: 8px; align-items: center; }
        .stat { text-align: center; min-width: 50px; }
        .stat i { font-size: 16px; margin-bottom: 4px; display: block; }
        .stat span { font-size: 14px; font-weight: bold; }
        
        .stat-gol i { color: #4ade80; }
        .stat-ama i { color: #facc15; }
        .stat-roj i { color: #f87171; }
        .stat-min i { color: #60a5fa; }
        .stat-les i { color: #a78bfa; }

        .badge-condicion { padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .badge-titular { background: #38bdf8; color: #0f172a; }
        .badge-suplente { background: #fbbf24; color: #0f172a; }
        .badge-no { background: #475569; color: #cbd5e1; }
        
        .detail-row { width: 100%; margin-top: 10px; padding-top: 10px; border-top: 1px solid #334155; font-size: 13px; color: #94a3b8; }
        .injury-alert { color: #f87171; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <a href="detalle_torneo.php?id=<?php echo $torneo_id; ?>" class="btn-back"><i class="fas fa-arrow-left"></i> Volver al Torneo</a>
            <h1 style="margin-top: 10px;"><?php echo htmlspecialchars($jugador['nombre'] . ' ' . $jugador['apellido']); ?></h1>
            <p style="color: #94a3b8;"><?php echo htmlspecialchars($torneo['nombre']); ?> - Historial de Partidos</p>
        </div>
    </div>

    <?php foreach ($historial as $h): 
        // Determinar si jugó o no        $condicion = $h['condicion'] ?: 'no_convocado';
        $mins = $h['minutos_jugados'] ?? 0;
        $badgeClass = ($condicion == 'titular') ? 'badge-titular' : (($condicion == 'suplente') ? 'badge-suplente' : 'badge-no');
        $badgeText = ($condicion == 'titular') ? 'Titular' : (($condicion == 'suplente') ? 'Suplente' : 'No Jugó');
    ?>
    <div class="match-card">
        <div class="match-header">
            <span><i class="fas fa-calendar"></i> <?php echo date('d/m/Y', strtotime($h['fecha_partido'])); ?></span>
            <span><i class="fas fa-clock"></i> <?php echo date('H:i', strtotime($h['hora_partido'])); ?></span>
        </div>
        <div class="match-body">
            <div class="teams">
                <?php echo htmlspecialchars($h['equipo_local']); ?> <span>VS</span> <?php echo htmlspecialchars($h['equipo_visitante']); ?>
            </div>
            
            <div class="player-stats">
                <div class="stat stat-min"><i class="fas fa-stopwatch"></i><span><?php echo $mins; ?>' </span></div>
                <div class="stat stat-gol"><i class="fas fa-futbol"></i><span><?php echo $h['goles']; ?></span></div>
                <div class="stat stat-ama"><i class="fas fa-square"></i><span><?php echo $h['amarillas']; ?></span></div>
                <div class="stat stat-roj"><i class="fas fa-square-full"></i><span><?php echo $h['rojas']; ?></span></div>
                <div class="stat stat-les"><i class="fas fa-heartbeat"></i><span><?php echo $h['lesiones']; ?></span></div>
            </div>
            
            <span class="badge-condicion <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span>
        </div>
        
        <?php if ($h['lesiones'] > 0): ?>
            <div class="detail-row injury-alert">
                <i class="fas fa-exclamation-triangle"></i> Lesión registrada: <?php echo htmlspecialchars($h['motivo_lesion']); ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <?php if (empty($historial)): ?>
        <div style="text-align: center; color: #94a3b8; padding: 40px;">
            No hay partidos registrados para este jugador en este torneo.
        </div>
    <?php endif; ?>
</body>
</html>