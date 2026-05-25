<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

require_once '../../config/config.php';
$pdo = getDBConnection();

$torneo_id = $_GET['id'] ?? null;
if (!$torneo_id) { 
    header('Location: torneo_ver.php'); 
    exit; 
}

$success_msg = '';
$error_msg = '';

// ==========================================
// PROCESAMIENTO DE FORMULARIOS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        // 1. Generar Fixture Automático
        if ($_POST['action'] === 'generate_fixture') {
            $stmt = $pdo->prepare("SELECT nombre_externo FROM torneo_equipos WHERE torneo_id = ? ORDER BY nombre_externo");
            $stmt->execute([$torneo_id]);
            $equipos = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (count($equipos) < 2) {
                throw new Exception("Se necesitan al menos 2 equipos para generar el fixture");
            }
            
            // Eliminar partidos existentes
            $stmt = $pdo->prepare("DELETE FROM partidos WHERE torneo_id = ?");
            $stmt->execute([$torneo_id]);
            
            // Algoritmo Round-Robin
            $num_equipos = count($equipos);
            $num_rondas = ($num_equipos % 2 === 0) ? $num_equipos - 1 : $num_equipos;
            $partidos_por_ronda = floor($num_equipos / 2);
            
            if ($num_equipos % 2 !== 0) {
                $equipos[] = 'BYE';
                $num_equipos++;
            }
            
            $fecha_inicio = $_POST['fecha_inicio'] ?? date('Y-m-d');
            $hora_inicio = $_POST['hora_inicio'] ?? '10:00:00';            $dias_entre_fechas = 7;
            
            $partidos_generados = 0;
            
            for ($ronda = 0; $ronda < $num_rondas; $ronda++) {
                for ($partido = 0; $partido < $partidos_por_ronda; $partido++) {
                    $local = $equipos[$partido];
                    $visitante = $equipos[$num_equipos - 1 - $partido];
                    
                    if ($local === 'BYE' || $visitante === 'BYE') continue;
                    
                    $dias_sumar = $ronda * $dias_entre_fechas;
                    $fecha_partido = date('Y-m-d', strtotime($fecha_inicio . " +$dias_sumar days"));
                    
                    if ($ronda % 2 == 0) {
                        $equipo_local = $local;
                        $equipo_visitante = $visitante;
                    } else {
                        $equipo_local = $visitante;
                        $equipo_visitante = $local;
                    }
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO partidos (
                            torneo_id, categoria, equipo_local, equipo_visitante,
                            fecha_partido, hora_partido, estado, created_by
                        ) VALUES (?, 'ACF - Primera B', ?, ?, ?, ?, 'programado', ?)
                    ");
                    
                    $stmt->execute([
                        $torneo_id, $equipo_local, $equipo_visitante,
                        $fecha_partido, $hora_inicio, $_SESSION['user_id']
                    ]);
                    
                    $partidos_generados++;
                }
                $ultimo = array_pop($equipos);
                array_splice($equipos, 1, 0, $ultimo);
            }
            
            $success_msg = "✅ Fixture generado: $partidos_generados partidos creados";
        }
        
        // 2. Actualizar datos básicos del partido (fecha, hora, cancha)
        elseif ($_POST['action'] === 'update_partido') {
            $partido_id = (int)$_POST['partido_id'];
            $fecha = $_POST['fecha'];
            $hora = $_POST['hora'];
            $cancha = $_POST['cancha'] ?? '';
            $jornada = $_POST['jornada'] ?? '';            
            $stmt = $pdo->prepare("
                UPDATE partidos SET fecha_partido = ?, hora_partido = ?, cancha = ?, fase = ?
                WHERE id = ?
            ");
            $stmt->execute([$fecha, $hora, $cancha, $jornada, $partido_id]);
            
            $success_msg = "✅ Partido actualizado";
        }
        
        // 3. CAMBIAR RESULTADO (GOLES) CON AUDITORÍA
        elseif ($_POST['action'] === 'update_resultado') {
            $partido_id = (int)$_POST['partido_id'];
            $goles_local = (int)$_POST['goles_local'];
            $goles_visitante = (int)$_POST['goles_visitante'];
            $nuevo_estado = $_POST['nuevo_estado'] ?? 'finalizado';
            $motivo = trim($_POST['motivo_cambio']);
            
            if (empty($motivo)) {
                throw new Exception("El motivo del cambio es obligatorio");
            }
            
            // Obtener datos anteriores para auditoría
            $stmt = $pdo->prepare("SELECT resultado_local, resultado_visitante, estado FROM partidos WHERE id = ?");
            $stmt->execute([$partido_id]);
            $partido_old = $stmt->fetch();
            
            // Actualizar partido
            $stmt = $pdo->prepare("
                UPDATE partidos SET 
                    resultado_local = ?, 
                    resultado_visitante = ?, 
                    estado = ? 
                WHERE id = ?
            ");
            $stmt->execute([$goles_local, $goles_visitante, $nuevo_estado, $partido_id]);
            
            // Registrar en auditoría
            $stmt_log = $pdo->prepare("
                INSERT INTO match_audit_log (
                    partido_id, torneo_id, estado_anterior, estado_nuevo, 
                    motivo, usuario_id, resultado_anterior, resultado_nuevo
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $resultado_old = "{$partido_old['resultado_local']} - {$partido_old['resultado_visitante']}";
            $resultado_new = "$goles_local - $goles_visitante";
            
            $stmt_log->execute([
                $partido_id, $torneo_id,                $partido_old['estado'], $nuevo_estado,
                $motivo, $_SESSION['user_id'],
                $resultado_old, $resultado_new
            ]);
            
            $success_msg = "✅ Resultado actualizado: $goles_local - $goles_visitante. Motivo registrado.";
        }
        
        // 4. CAMBIAR ESTADO DEL PARTIDO (Suspendido/Cancelado) CON AUDITORÍA
        elseif ($_POST['action'] === 'change_status') {
            $partido_id = (int)$_POST['partido_id'];
            $nuevo_estado = $_POST['nuevo_estado'];
            $motivo = trim($_POST['motivo_cambio']);
            
            if (empty($motivo)) {
                throw new Exception("El motivo del cambio es obligatorio");
            }
            
            // Obtener estado anterior
            $stmt = $pdo->prepare("SELECT estado FROM partidos WHERE id = ?");
            $stmt->execute([$partido_id]);
            $estado_anterior = $stmt->fetchColumn();
            
            // Actualizar estado
            $stmt = $pdo->prepare("UPDATE partidos SET estado = ? WHERE id = ?");
            $stmt->execute([$nuevo_estado, $partido_id]);
            
            // Registrar auditoría
            $stmt_log = $pdo->prepare("
                INSERT INTO match_audit_log (
                    partido_id, torneo_id, estado_anterior, estado_nuevo, 
                    motivo, usuario_id
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt_log->execute([
                $partido_id, $torneo_id, $estado_anterior, $nuevo_estado, 
                $motivo, $_SESSION['user_id']
            ]);
            
            $success_msg = "✅ Estado cambiado a '$nuevo_estado'. Motivo registrado.";
        }
        
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

// Obtener datos del torneo
$stmt = $pdo->prepare("SELECT * FROM torneos WHERE id = ?");
$stmt->execute([$torneo_id]);$torneo = $stmt->fetch();

if (!$torneo) { 
    header('Location: torneo_ver.php'); 
    exit; 
}

// Obtener partidos del torneo
$stmt = $pdo->prepare("SELECT * FROM partidos WHERE torneo_id = ? ORDER BY fecha_partido ASC, hora_partido ASC");
$stmt->execute([$torneo_id]);
$partidos = $stmt->fetchAll();

// Obtener equipos para verificar
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM torneo_equipos WHERE torneo_id = ?");
$stmt->execute([$torneo_id]);
$equipos_count = $stmt->fetch()['total'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fixture - <?php echo htmlspecialchars($torneo['nombre']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; padding: 20px; }
        .header { margin-bottom: 30px; }
        .btn-back { color: #94a3b8; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; margin-bottom: 15px; }
        .alert { padding: 15px; border-radius: 10px; margin-bottom: 20px; }
        .alert-success { background: #064e3b; color: #6ee7b7; border: 2px solid #10b981; }
        .alert-danger { background: #7f1d1d; color: #fca5a5; border: 2px solid #ef4444; }
        .card { background: #1e293b; border-radius: 12px; padding: 25px; margin-bottom: 20px; border: 2px solid #334155; }
        .card-title { font-size: 20px; margin-bottom: 20px; color: #38bdf8; display: flex; align-items: center; gap: 10px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .form-group { display: flex; flex-direction: column; gap: 6px; }
        .form-label { font-size: 12px; font-weight: 600; color: #94a3b8; text-transform: uppercase; }
        .form-control { padding: 10px; border: 2px solid #334155; border-radius: 8px; background: #0f172a; color: white; font-size: 14px; }
        .form-control:focus { border-color: #38bdf8; outline: none; }
        .btn { padding: 12px 24px; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; }
        .btn-primary { background: #38bdf8; color: #0f172a; }
        .btn-primary:hover { background: #7dd3fc; }
        .btn-success { background: #10b981; color: white; }
        .btn-success:hover { background: #34d399; }
        .btn-warning { background: #f59e0b; color: #0f172a; }
        .btn-danger { background: #ef4444; color: white; }
        
        .match-list { display: grid; gap: 10px; }
        .match-item { background: #0f172a; border: 1px solid #334155; border-radius: 8px; padding: 15px; display: grid; grid-template-columns: 1fr auto; gap: 15px; align-items: center; }
        .match-info { display: flex; gap: 15px; align-items: center; flex-wrap: wrap; }        .match-teams { font-weight: bold; color: white; }
        .match-meta { color: #94a3b8; font-size: 13px; }
        .match-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .match-actions input { padding: 6px; border: 1px solid #334155; border-radius: 6px; background: #1e293b; color: white; }
        .btn-sm { padding: 6px 12px; font-size: 12px; }
        .jornada-badge { background: #334155; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: bold; }
        .resultado-badge { background: #10b981; color: white; padding: 4px 12px; border-radius: 20px; font-weight: bold; font-size: 14px; }
        .estado-badge { padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .estado-programado { background: #3b82f620; color: #60a5fa; }
        .estado-finalizado { background: #10b98120; color: #34d399; }
        .estado-suspendido { background: #f59e0b20; color: #fbbf24; }
        .estado-cancelado { background: #ef444420; color: #f87171; }
        
        .empty-state { text-align: center; padding: 40px; color: #94a3b8; }
        .empty-state i { font-size: 48px; margin-bottom: 15px; opacity: 0.3; }
        
        /* MODALES */
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 1000; align-items: center; justify-content: center; padding: 20px; }
        .modal.active { display: flex; }
        .modal-content { background: #1e293b; padding: 25px; border-radius: 16px; width: 100%; max-width: 450px; border: 2px solid #38bdf8; }
        .modal-title { font-size: 20px; color: #38bdf8; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .modal-input { width: 100%; padding: 12px; background: #0f172a; border: 1px solid #334155; color: white; border-radius: 8px; margin-bottom: 15px; font-size: 14px; }
        .modal-textarea { min-height: 80px; resize: vertical; }
        .modal-actions { display: flex; gap: 10px; margin-top: 20px; }
        .modal-actions button { flex: 1; padding: 12px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; }
        .modal-cancel { background: #475569; color: white; }
        .modal-confirm { background: #10b981; color: white; }
        .modal-danger { background: #ef4444; color: white; }
        
        .score-inputs { display: flex; gap: 10px; align-items: center; justify-content: center; margin: 15px 0; }
        .score-inputs input { width: 60px; text-align: center; font-size: 18px; font-weight: bold; }
        .score-inputs span { font-size: 20px; color: #94a3b8; }
        
        @media(max-width: 768px) {
            .match-item { grid-template-columns: 1fr; }
            .match-actions { justify-content: flex-start; }
        }
    </style>
</head>
<body>
    <div class="header">
        <a href="torneo_detalle.php?id=<?php echo $torneo_id; ?>" class="btn-back"><i class="fas fa-arrow-left"></i> Volver al Torneo</a>
        <h1 style="font-size: 28px; margin-bottom: 5px;"><i class="fas fa-calendar-alt"></i> Fixture - <?php echo htmlspecialchars($torneo['nombre']); ?></h1>
        <p style="color: #94a3b8;">Genera, edita y registra resultados de partidos</p>
    </div>

    <?php if ($success_msg): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_msg); ?></div>
    <?php endif; ?>
    <?php if ($error_msg): ?>    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_msg); ?></div>
    <?php endif; ?>

    <!-- GENERAR FIXTURE -->
    <?php if (empty($partidos)): ?>
    <div class="card">
        <h2 class="card-title"><i class="fas fa-magic"></i> Generar Fixture Automáticamente</h2>
        <p style="color: #94a3b8; margin-bottom: 20px;">
            El sistema creará automáticamente todos los partidos usando el sistema Round-Robin.
            <br><strong><?php echo $equipos_count; ?> equipos registrados</strong>
        </p>
        
        <form method="POST" action="">
            <input type="hidden" name="action" value="generate_fixture">
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label">Fecha de Inicio</label>
                    <input type="date" name="fecha_inicio" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Hora de los Partidos</label>
                    <input type="time" name="hora_inicio" class="form-control" value="10:00" required>
                </div>
            </div>
            <button type="submit" class="btn btn-success">
                <i class="fas fa-magic"></i> Generar Fixture Completo
            </button>
        </form>
    </div>
    <?php else: ?>
    
    <!-- EDITAR PARTIDOS -->
    <div class="card">
        <h2 class="card-title"><i class="fas fa-list"></i> Calendario de Partidos (<?php echo count($partidos); ?>)</h2>
        
        <div class="match-list">
            <?php 
            $jornada_actual = 1;
            $fecha_anterior = null;
            
            foreach ($partidos as $partido): 
                if ($fecha_anterior && $fecha_anterior != $partido['fecha_partido']) {
                    $jornada_actual++;
                }
                $fecha_anterior = $partido['fecha_partido'];
                
                // Determinar estado y resultado
                $estado_class = 'estado-' . str_replace('_', '-', $partido['estado']);
                $resultado_text = ($partido['resultado_local'] !== null && $partido['resultado_visitante'] !== null) 
                    ? "{$partido['resultado_local']} - {$partido['resultado_visitante']}"                     : '-';
            ?>
            <div class="match-item">
                <div class="match-info">
                    <span class="jornada-badge">Fecha <?php echo $jornada_actual; ?></span>
                    <div>
                        <div class="match-teams">
                            <?php echo htmlspecialchars($partido['equipo_local']); ?> 
                            <span style="color: #38bdf8;">VS</span> 
                            <?php echo htmlspecialchars($partido['equipo_visitante']); ?>
                        </div>
                        <div class="match-meta">
                            <i class="fas fa-calendar"></i> <?php echo date('d/m/Y', strtotime($partido['fecha_partido'])); ?>
                            <i class="fas fa-clock" style="margin-left: 10px;"></i> <?php echo date('H:i', strtotime($partido['hora_partido'])); ?>
                            <?php if ($partido['cancha']): ?>
                            <i class="fas fa-map-marker-alt" style="margin-left: 10px;"></i> <?php echo htmlspecialchars($partido['cancha']); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="match-actions">
                    <!-- Badge de resultado -->
                    <span class="resultado-badge"><?php echo $resultado_text; ?></span>
                    
                    <!-- Badge de estado -->
                    <span class="estado-badge <?php echo $estado_class; ?>">
                        <?php echo ucfirst(str_replace('_', ' ', $partido['estado'])); ?>
                    </span>
                    
                    <!-- Botón Editar Resultado -->
                    <button type="button" class="btn btn-warning btn-sm" 
                            onclick="openResultModal(<?php echo $partido['id']; ?>, <?php echo $partido['resultado_local'] ?? 0; ?>, <?php echo $partido['resultado_visitante'] ?? 0; ?>, '<?php echo $partido['estado']; ?>')">
                        <i class="fas fa-edit"></i> Resultado
                    </button>
                    
                    <!-- Botón Cambiar Estado -->
                    <button type="button" class="btn btn-primary btn-sm" 
                            onclick="openStatusModal(<?php echo $partido['id']; ?>, '<?php echo $partido['estado']; ?>')">
                        <i class="fas fa-exchange-alt"></i> Estado
                    </button>
                    
                    <!-- Formulario para editar fecha/hora/cancha -->
                    <form method="POST" action="" style="display: flex; gap: 5px; align-items: center;">
                        <input type="hidden" name="action" value="update_partido">
                        <input type="hidden" name="partido_id" value="<?php echo $partido['id']; ?>">
                        <input type="date" name="fecha" value="<?php echo $partido['fecha_partido']; ?>" required style="width: 110px; padding: 6px;">
                        <input type="time" name="hora" value="<?php echo date('H:i', strtotime($partido['hora_partido'])); ?>" required style="width: 80px; padding: 6px;">
                        <input type="text" name="cancha" placeholder="Cancha" value="<?php echo htmlspecialchars($partido['cancha']); ?>" style="width: 100px; padding: 6px;">
                        <button type="submit" class="btn btn-primary btn-sm" title="Guardar cambios de fecha/hora">                            <i class="fas fa-save"></i>
                        </button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- MODAL: CAMBIAR RESULTADO -->
    <div id="resultModal" class="modal">
        <div class="modal-content">
            <h3 class="modal-title"><i class="fas fa-futbol"></i> Registrar Resultado</h3>
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_resultado">
                <input type="hidden" name="partido_id" id="res_partido_id">
                
                <div class="form-group">
                    <label class="form-label">Goles Equipo Local</label>
                    <input type="number" name="goles_local" id="res_goles_local" class="modal-input" min="0" max="99" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Goles Equipo Visitante</label>
                    <input type="number" name="goles_visitante" id="res_goles_visitante" class="modal-input" min="0" max="99" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Estado del Partido</label>
                    <select name="nuevo_estado" id="res_estado" class="modal-input">
                        <option value="programado">Programado</option>
                        <option value="en_juego">En Juego</option>
                        <option value="finalizado" selected>Finalizado</option>
                        <option value="suspendido">Suspendido</option>
                        <option value="cancelado">Cancelado</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label" style="color: #fbbf24;">⚠️ Motivo del Cambio (Obligatorio)</label>
                    <textarea name="motivo_cambio" class="modal-input modal-textarea" placeholder="Ej: Partido jugado, resultado oficial, corrección de marcador..." required></textarea>
                </div>
                
                <div class="modal-actions">
                    <button type="button" class="modal-cancel" onclick="closeResultModal()">Cancelar</button>
                    <button type="submit" class="modal-confirm">💾 Guardar Resultado</button>
                </div>
            </form>
        </div>    </div>

    <!-- MODAL: CAMBIAR ESTADO -->
    <div id="statusModal" class="modal">
        <div class="modal-content">
            <h3 class="modal-title"><i class="fas fa-exchange-alt"></i> Cambiar Estado del Partido</h3>
            <form method="POST" action="">
                <input type="hidden" name="action" value="change_status">
                <input type="hidden" name="partido_id" id="stat_partido_id">
                <input type="hidden" name="estado_anterior" id="stat_estado_anterior">
                
                <div class="form-group">
                    <label class="form-label">Nuevo Estado</label>
                    <select name="nuevo_estado" id="stat_nuevo_estado" class="modal-input">
                        <option value="programado">📅 Programado</option>
                        <option value="en_juego">🔴 En Juego</option>
                        <option value="finalizado">✅ Finalizado</option>
                        <option value="suspendido">⏸️ Suspendido</option>
                        <option value="cancelado">❌ Cancelado</option>
                        <option value="reprogramado">🔄 Reprogramado</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label" style="color: #fbbf24;">⚠️ Motivo del Cambio (Obligatorio)</label>
                    <textarea name="motivo_cambio" class="modal-input modal-textarea" placeholder="Ej: Lluvia torrencial, orden judicial, solicitud del club..." required></textarea>
                </div>
                
                <div class="modal-actions">
                    <button type="button" class="modal-cancel" onclick="closeStatusModal()">Cancelar</button>
                    <button type="submit" class="modal-confirm">💾 Confirmar Cambio</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal Resultado
        function openResultModal(partidoId, golesLocal, golesVisitante, estadoActual) {
            document.getElementById('res_partido_id').value = partidoId;
            document.getElementById('res_goles_local').value = golesLocal;
            document.getElementById('res_goles_visitante').value = golesVisitante;
            document.getElementById('res_estado').value = estadoActual;
            document.getElementById('resultModal').classList.add('active');
        }
        function closeResultModal() {
            document.getElementById('resultModal').classList.remove('active');
        }
        
        // Modal Estado        function openStatusModal(partidoId, estadoActual) {
            document.getElementById('stat_partido_id').value = partidoId;
            document.getElementById('stat_estado_anterior').value = estadoActual;
            document.getElementById('statusModal').classList.add('active');
        }
        function closeStatusModal() {
            document.getElementById('statusModal').classList.remove('active');
        }
        
        // Cerrar modal al hacer click fuera
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.remove('active');
                }
            });
        });
        
        // Prevenir envío duplicado
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function() {
                const btn = this.querySelector('button[type="submit"]');
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Procesando...';
                }
            });
        });
    </script>
</body>
</html>