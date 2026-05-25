<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { header('Location: ../../login.php'); exit; }

$admin_name = $_SESSION['user_name'] ?? 'Administrador';
require_once '../../config/config.php';

// ==========================================
// 🔹 MANEJO DE API (AJAX)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $pdo = getDBConnection();
        $action = $_POST['action'];
        
        if ($action === 'get_events') {
            $pid = (int)$_POST['partido_id'];
            $stmt = $pdo->prepare("
                SELECT e.*, u.nombre, u.apellido, u2.nombre as nombre_rel, u2.apellido as apellido_rel
                FROM match_events e
                LEFT JOIN users u ON e.jugador_id = u.id
                LEFT JOIN users u2 ON e.jugador_relacionado_id = u2.id
                WHERE e.partido_id = ?
                ORDER BY e.minuto_total ASC, e.id ASC
            ");
            $stmt->execute([$pid]);
            echo json_encode(['success' => true, 'events' => $stmt->fetchAll()]);
            exit;
        }
        
        elseif ($action === 'add_event') {
            $stmt = $pdo->prepare("
                INSERT INTO match_events (partido_id, minuto_base, minuto_añadido, tipo_evento, equipo_id, jugador_id, jugador_relacionado_id, motivo, zona_cuerpo, registrado_por)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $_POST['partido_id'], $_POST['minuto_base'], $_POST['minuto_añadido'], $_POST['tipo_evento'],
                $_POST['equipo_id'], $_POST['jugador_id'], $_POST['jugador_relacionado_id'] ?? null,
                $_POST['motivo'], $_POST['zona_cuerpo'] ?? null, $_SESSION['user_id']
            ]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
            exit;
        }
        
        elseif ($action === 'update_event') {
            $stmt = $pdo->prepare("
                UPDATE match_events SET minuto_base=?, minuto_añadido=?, tipo_evento=?, equipo_id=?, jugador_id=?, 
                jugador_relacionado_id=?, motivo=?, zona_cuerpo=?, editado_por=? WHERE id=?
            ");
            $stmt->execute([
                $_POST['minuto_base'], $_POST['minuto_añadido'], $_POST['tipo_evento'], $_POST['equipo_id'],
                $_POST['jugador_id'], $_POST['jugador_relacionado_id'] ?? null, $_POST['motivo'], 
                $_POST['zona_cuerpo'] ?? null, $_SESSION['user_id'], $_POST['event_id']
            ]);
            echo json_encode(['success' => true]);
            exit;
        }
        
        elseif ($action === 'delete_event') {
            $stmt = $pdo->prepare("DELETE FROM match_events WHERE id=?");
            $stmt->execute([$_POST['event_id']]);
            echo json_encode(['success' => true]);
            exit;
        }
        
        elseif ($action === 'update_match_status') {
            $stmt = $pdo->prepare("UPDATE partidos SET estado_match=?, minuto_actual=?, añadido_actual=?, marcador_local=?, marcador_visitante=? WHERE id=?");
            $stmt->execute([$_POST['estado_match'], $_POST['minuto_actual'], $_POST['añadido_actual'], $_POST['marcador_local'], $_POST['marcador_visitante'], $_POST['partido_id']]);
            echo json_encode(['success' => true]);
            exit;
        }
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// ==========================================
// 🔹 CARGA DE DATOS PARA UI
// ==========================================
$partido_id = $_GET['id'] ?? null;
if (!$partido_id) { 
    // Si no hay ID, mostrar lista de partidos disponibles
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->query("
            SELECT p.id, p.fecha_partido, p.hora_partido, p.estado,
                   e_local.nombre as equipo_local, COALESCE(p.rival_nombre, e_visitante.nombre) as rival,
                   c.nombre as categoria
            FROM partidos p
            LEFT JOIN equipos e_local ON p.equipo_local_id = e_local.id
            LEFT JOIN equipos e_visitante ON p.equipo_visitante_id = e_visitante.id
            LEFT JOIN categorias c ON p.categoria_id = c.id
            WHERE p.estado IN ('programado', 'en_preparacion', 'en_juego')
            ORDER BY p.fecha_partido DESC, p.hora_partido DESC
            LIMIT 10
        ");
        $partidos_disponibles = $stmt->fetchAll();
    } catch(Exception $e) {
        $partidos_disponibles = [];
    }
} else {
    try {
        $pdo = getDBConnection();
        
        $stmt = $pdo->prepare("
            SELECT p.*, t.nombre as temporada, c.nombre as categoria, c.grupo,
                   e_local.nombre as equipo_local, e_visitante.nombre as equipo_visitante,
                   e_local.id as id_local, e_visitante.id as id_visitante
            FROM partidos p
            LEFT JOIN temporadas t ON p.temporada_id = t.id
            LEFT JOIN categorias c ON p.categoria_id = c.id
            LEFT JOIN equipos e_local ON p.equipo_local_id = e_local.id
            LEFT JOIN equipos e_visitante ON p.equipo_visitante_id = e_visitante.id
            WHERE p.id = ?
        ");
        $stmt->execute([$partido_id]);
        $partido = $stmt->fetch();
        
        if (!$partido) { header('Location: index.php'); exit; }
        
        // Jugadores alineados para dropdowns
        $stmt = $pdo->prepare("
            SELECT u.id, u.nombre, u.apellido, e.nombre as equipo, a.condicion
            FROM alineaciones a
            JOIN users u ON a.jugador_id = u.id
            JOIN equipos e ON a.equipo_id = e.id
            WHERE a.partido_id = ? AND a.condicion IN ('titular', 'suplente')
            ORDER BY e.id, a.condicion DESC, u.apellido
        ");
        $stmt->execute([$partido_id]);
        $jugadores = $stmt->fetchAll();
        
    } catch(Exception $e) {
        $error_msg = $e->getMessage();
        $partido = null; $jugadores = [];
    }
}
?>
<?php
$page_title = 'Eventos en Vivo';
$current_file = 'eventos';
$base_path = '../';
include '../includes/header.php';
?>
<style>

        /* === ESTILOS BASE (IDÉNTICOS A TU DISEÑO) === */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: #1e293b; min-height: 100vh; }
        .scoreboard { display: flex; align-items: center; gap: 20px; }
        .team-name { font-weight: 700; font-size: 18px; color: #1e3c72; }
        .score { font-size: 32px; font-weight: 800; background: #1e3c72; color: white; padding: 5px 15px; border-radius: 10px; min-width: 80px; text-align: center; }
        .match-time { font-size: 24px; font-weight: 700; color: #38a169; display: flex; align-items: center; gap: 10px; }
        .match-time input { width: 60px; text-align: center; font-size: 20px; font-weight: 700; border: none; background: transparent; color: inherit; }
        
        .controls-bar { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn-ctrl { padding: 8px 16px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; transition: all 0.2s; font-size: 13px; display: flex; align-items: center; gap: 6px; }
        .btn-ctrl.primary { background: #1e3c72; color: white; }
        .btn-ctrl.success { background: #38a169; color: white; }
        .btn-ctrl.warning { background: #f59e0b; color: white; }
        .btn-ctrl.danger { background: #ef4444; color: white; }
        .btn-ctrl.secondary { background: #e2e8f0; color: #4a5568; }
        
        .tracking-layout { display: grid; grid-template-columns: 1fr 300px; gap: 20px; }
        .timeline-container { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); max-height: 70vh; overflow-y: auto; }
        .timeline-item { display: flex; gap: 15px; padding: 12px 0; border-bottom: 1px solid #e2e8f0; position: relative; transition: background 0.2s; }
        .timeline-item:hover { background: #f8fafc; }
        .timeline-item.edited { background: #fffbeb; border-left: 4px solid #f59e0b; }
        .timeline-minute { font-weight: 800; color: #1e3c72; min-width: 50px; font-size: 16px; }
        .timeline-icon { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 14px; color: white; flex-shrink: 0; }
        .icon-gol { background: #38a169; } .icon-amarilla { background: #f59e0b; } .icon-roja { background: #ef4444; }
        .icon-cambio { background: #3182ce; } .icon-lesion { background: #9f7aea; } .icon-suspension { background: #4a5568; }
        .timeline-content { flex: 1; }
        .timeline-title { font-weight: 700; color: #2d3748; margin-bottom: 4px; }
        .timeline-desc { font-size: 12px; color: #718096; }
        .timeline-actions { display: flex; gap: 5px; opacity: 0; transition: opacity 0.2s; }
        .timeline-item:hover .timeline-actions { opacity: 1; }
        .btn-sm { padding: 4px 8px; font-size: 11px; border-radius: 6px; border: none; cursor: pointer; }
        
        .stats-panel { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        .stat-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #e2e8f0; }
        .stat-label { font-size: 13px; color: #718096; }
        .stat-value { font-weight: 700; color: #2d3748; }
        
        .back-link { display: inline-flex; align-items: center; gap: 8px; color: rgba(255,255,255,0.8); text-decoration: none; margin-bottom: 15px; font-weight: 600; }
        .back-link:hover { color: white; }
        
        /* Modal */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 2000; align-items: center; justify-content: center; padding: 20px; }
        .modal-overlay.active { display: flex; }
        .modal-content { background: white; border-radius: 16px; width: 100%; max-width: 500px; padding: 24px; box-shadow: 0 20px 50px rgba(0,0,0,0.2); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-title { font-size: 20px; font-weight: 700; color: #1e3c72; }
        .modal-close { background: #e2e8f0; border: none; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; font-size: 16px; }
        .form-group { margin-bottom: 15px; }
        .form-label { display: block; font-size: 12px; font-weight: 600; color: #4a5568; margin-bottom: 6px; text-transform: uppercase; }
        .form-control, .form-select { width: 100%; padding: 10px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 14px; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .btn-submit { width: 100%; padding: 12px; background: #1e3c72; color: white; border: none; border-radius: 8px; font-weight: 700; cursor: pointer; margin-top: 10px; }
        
        .match-list { display: grid; gap: 12px; }
        .match-item { background: white; border: 2px solid #e2e8f0; border-radius: 12px; padding: 16px; cursor: pointer; transition: all 0.3s; display: flex; justify-content: space-between; align-items: center; text-decoration: none; color: inherit; }
        .match-item:hover { border-color: #1e3c72; transform: translateX(5px); box-shadow: 0 4px 12px rgba(30,60,114,0.15); }
        .match-item-info h3 { color: #1e3c72; font-size: 16px; margin-bottom: 5px; }
        .match-item-info p { color: #718096; font-size: 13px; }
        .match-item-badge { background: #1e3c72; color: white; padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        
        .empty-state { text-align: center; padding: 60px 20px; color: rgba(255,255,255,0.8); }
        .empty-state i { font-size: 64px; margin-bottom: 16px; opacity: 0.3; }
        
        @media(max-width: 1024px) {
            .controls-bar { width: 100%; }
        }
    
</style>

        <?php if (!isset($partido)): ?>
            <!-- SELECCIÓN DE PARTIDO -->
            <a href="index.php" class="back-link"><i class="fas fa-arrow-left"></i> Volver al Calendario</a>
            <div class="page-header">
                <h1 class="page-title"><i class="fas fa-bolt"></i> Eventos en Vivo</h1>
                <p class="page-subtitle">Registro táctico y estadístico del encuentro</p>
            </div>
            <div style="background: white; border-radius: 16px; padding: 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.08);">
                <h2 style="margin-bottom: 20px; color: #1e3c72;"><i class="fas fa-futbol"></i> Selecciona un Partido</h2>
                <?php if (empty($partidos_disponibles)): ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-times"></i>
                        <h3>No hay partidos programados o en juego</h3>
                    </div>
                <?php else: ?>
                    <div class="match-list">
                        <?php foreach ($partidos_disponibles as $m): ?>
                        <a href="?id=<?php echo $m['id']; ?>" class="match-item">
                            <div class="match-item-info">
                                <h3><?php echo htmlspecialchars($m['equipo_local'] . ' vs ' . $m['rival']); ?></h3>
                                <p><i class="fas fa-calendar"></i> <?php echo date('d/m/Y', strtotime($m['fecha_partido'])); ?> 
                                   <i class="fas fa-clock" style="margin-left: 10px;"></i> <?php echo $m['hora_partido']; ?>
                                   <i class="fas fa-tag" style="margin-left: 10px;"></i> <?php echo htmlspecialchars($m['categoria']); ?>
                                </p>
                            </div>
                            <span class="match-item-badge"><?php echo ucfirst(str_replace('_', ' ', $m['estado'])); ?></span>
                        </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif (!$partido): ?>
            <div class="empty-state"><i class="fas fa-exclamation-circle"></i><h3>Partido no encontrado</h3></div>
        <?php else: ?>
            <a href="index.php" class="back-link"><i class="fas fa-arrow-left"></i> Volver al Calendario</a>
            <div class="match-header-bar">
                <div class="scoreboard">
                    <span class="team-name"><?php echo htmlspecialchars($partido['equipo_local']); ?></span>
                    <input type="number" id="scoreLocal" class="form-control" style="width:60px; text-align:center; font-size:20px; font-weight:800;" value="<?php echo $partido['marcador_local']; ?>">
                    <span style="font-weight:800; color:#718096;">-</span>
                    <input type="number" id="scoreVisitante" class="form-control" style="width:60px; text-align:center; font-size:20px; font-weight:800;" value="<?php echo $partido['marcador_visitante']; ?>">
                    <span class="team-name"><?php echo htmlspecialchars($partido['rival_nombre'] ?: $partido['equipo_visitante']); ?></span>
                </div>
                <div class="match-time">
                    <span id="matchClock"><?php echo $partido['minuto_actual'] + $partido['añadido_actual']; ?>'</span>
                    <button class="btn-ctrl secondary" onclick="updateMatchState('en_juego')"><i class="fas fa-play"></i> Inicio</button>
                    <button class="btn-ctrl warning" onclick="updateMatchState('primer_tiempo_fin')"><i class="fas fa-pause"></i> Pausa</button>
                    <button class="btn-ctrl danger" onclick="updateMatchState('finalizado')"><i class="fas fa-stop"></i> Fin</button>
                </div>
                <div class="controls-bar">
                    <button class="btn-ctrl success" onclick="openEventModal('gol')"><i class="fas fa-futbol"></i> Gol</button>
                    <button class="btn-ctrl warning" onclick="openEventModal('amarilla')"><i class="fas fa-square"></i> Amarilla</button>
                    <button class="btn-ctrl danger" onclick="openEventModal('roja')"><i class="fas fa-square-full"></i> Roja</button>
                    <button class="btn-ctrl primary" onclick="openEventModal('cambio')"><i class="fas fa-exchange-alt"></i> Cambio</button>
                    <button class="btn-ctrl secondary" onclick="openEventModal('lesion')"><i class="fas fa-heartbeat"></i> Lesión</button>
                    <button class="btn-ctrl secondary" onclick="openEventModal('suspension')"><i class="fas fa-ban"></i> Suspensión</button>
                </div>
            </div>

            <div class="tracking-layout">
                <div class="timeline-container" id="timeline">
                    <h3 style="margin-bottom:15px; color:#1e3c72;"><i class="fas fa-list-ol"></i> Línea de Tiempo del Partido</h3>
                    <div id="eventsList"><div style="text-align:center; padding:40px; color:#718096;">Cargando eventos...</div></div>
                </div>
                <div class="stats-panel">
                    <h3 style="margin-bottom:15px; color:#1e3c72;"><i class="fas fa-chart-pie"></i> Resumen Rápido</h3>
                    <div class="stat-row"><span class="stat-label">Estado</span><span class="stat-value" id="stateLabel"><?php echo ucfirst(str_replace('_', ' ', $partido['estado_match'])); ?></span></div>
                    <div class="stat-row"><span class="stat-label">Goles Local</span><span class="stat-value" id="statGolesLocal">0</span></div>
                    <div class="stat-row"><span class="stat-label">Goles Visitante</span><span class="stat-value" id="statGolesVisitante">0</span></div>
                    <div class="stat-row"><span class="stat-label">Tarjetas Amarillas</span><span class="stat-value" id="statAmarillas">0</span></div>
                    <div class="stat-row"><span class="stat-label">Tarjetas Rojas</span><span class="stat-value" id="statRojas">0</span></div>
                    <div class="stat-row"><span class="stat-label">Cambios</span><span class="stat-value" id="statCambios">0</span></div>
                    <div style="margin-top:20px;">
                        <button class="btn-ctrl primary" style="width:100%;" onclick="saveMatchData()"><i class="fas fa-save"></i> Guardar Datos</button>
                        <button class="btn-ctrl secondary" style="width:100%; margin-top:10px;" onclick="exportToPdf()"><i class="fas fa-file-pdf"></i> Exportar Ficha</button>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    
<?php include '../includes/footer.php'; ?>
