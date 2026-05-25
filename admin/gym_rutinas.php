<?php
// FORZAR UTF-8
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$coach_name = $_SESSION['user_name'] ?? 'Entrenador';

$rutinas = array();
$ejercicios = array();
$jugadores = array();
$asignaciones = array();

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $stmt = $pdo->query("SELECT r.*, COUNT(d.id) as total_ejercicios FROM rutinas r LEFT JOIN rutina_ejercicios d ON r.id = d.rutina_id GROUP BY r.id ORDER BY r.id DESC");
    $rutinas = $stmt->fetchAll();
    
    $stmt_ej = $pdo->query("SELECT * FROM ejercicios ORDER BY grupo_muscular, nombre ASC");
    $ejercicios = $stmt_ej->fetchAll();
    
    $stmt_jug = $pdo->query("SELECT id, nombre FROM users WHERE role = 'player' ORDER BY nombre ASC");
    $jugadores = $stmt_jug->fetchAll();
    
    $stmt_asig = $pdo->query("SELECT a.id, u.nombre as jugador_nombre, r.nombre as rutina_nombre, a.fecha_inicio, a.estado FROM gym_asignaciones a JOIN users u ON a.user_id = u.id JOIN rutinas r ON a.rutina_id = r.id ORDER BY a.fecha_inicio DESC LIMIT 10");
    $asignaciones = $stmt_asig->fetchAll();
    
    $pendientes_count = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'")->fetchColumn();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'crear_rutina') {
        try {
            $nombre = trim($_POST['nombre']);
            $objetivo = trim($_POST['objetivo']);
            $stmt = $pdo->prepare("INSERT INTO rutinas (nombre, notas) VALUES (?, ?)");
            $stmt->execute(array($nombre, $objetivo));
            header('Location: rutinas.php?success=1');
            exit;
        } catch (Exception $e) { $error_msg = "Error al crear"; }
    }
    if (isset($_POST['action']) && $_POST['action'] === 'agregar_ejercicio') {
        try {
            $rutina_id = (int)$_POST['rutina_id'];
            $ejercicio_id = (int)$_POST['ejercicio_id'];
            $series = (int)$_POST['series'];
            $reps = trim($_POST['reps']);
            $stmt = $pdo->prepare("SELECT MAX(orden) as max_orden FROM rutina_ejercicios WHERE rutina_id = ?");
            $stmt->execute(array($rutina_id));
            $res = $stmt->fetch();
            $orden = ($res['max_orden'] ? $res['max_orden'] : 0) + 1;
            $stmt = $pdo->prepare("INSERT INTO rutina_ejercicios (rutina_id, ejercicio_id, orden, series, repeticiones) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute(array($rutina_id, $ejercicio_id, $orden, $series, $reps));
            header('Location: rutinas.php?editar=' . $rutina_id . '&success=1');
            exit;
        } catch (Exception $e) { $error_msg = "Error al agregar"; }
    }
    if (isset($_POST['action']) && $_POST['action'] === 'asignar') {
        try {
            $user_id = (int)$_POST['user_id'];
            $rutina_id = (int)$_POST['rutina_id'];
            $check = $pdo->prepare("SELECT id FROM gym_asignaciones WHERE user_id = ? AND estado = 'Activa'");
            $check->execute(array($user_id));
            if ($check->fetch()) {
                $error_msg = "Este jugador ya tiene una rutina activa.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO gym_asignaciones (user_id, rutina_id, fecha_inicio, estado) VALUES (?, ?, NOW(), 'Activa')");
                $stmt->execute(array($user_id, $rutina_id));
                header('Location: rutinas.php?success=1');
                exit;
            }
        } catch (Exception $e) { $error_msg = "Error al asignar"; }
    }
    if (isset($_POST['action']) && $_POST['action'] === 'eliminar_rutina') {
        try {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM rutinas WHERE id = ?");
            $stmt->execute(array($id));
            header('Location: rutinas.php?success=1');
            exit;
        } catch (Exception $e) { $error_msg = "Error al eliminar"; }
    }
    if (isset($_POST['action']) && $_POST['action'] === 'eliminar_detalle') {
        try {
            $id = (int)$_POST['id'];
            $rutina_id = (int)$_POST['rutina_id'];
            $stmt = $pdo->prepare("DELETE FROM rutina_ejercicios WHERE id = ?");
            $stmt->execute(array($id));
            header('Location: rutinas.php?editar=' . $rutina_id . '&success=1');
            exit;
        } catch (Exception $e) { $error_msg = "Error al eliminar"; }
    }
}

$success_msg = isset($_GET['success']) ? "Operacion realizada con exito" : '';
$edit_id = isset($_GET['editar']) ? (int)$_GET['editar'] : 0;
$detalle_rutina = array();
$rutina_nom = array('nombre' => '');

if ($edit_id > 0) {
    try {
        $stmt = $pdo->prepare("SELECT rd.*, e.nombre as ejercicio_nombre, e.grupo_muscular FROM rutina_ejercicios rd JOIN ejercicios e ON rd.ejercicio_id = e.id WHERE rd.rutina_id = ? ORDER BY rd.orden ASC");
        $stmt->execute(array($edit_id));
        $detalle_rutina = $stmt->fetchAll();
        $stmt_nom = $pdo->prepare("SELECT nombre FROM rutinas WHERE id = ?");
        $stmt_nom->execute(array($edit_id));
        $rutina_nom = $stmt_nom->fetch();
    } catch(Exception $e) { $error_msg = "Error: " . $e->getMessage(); }
}
?>
<?php
$page_title = 'Rutinas';
$current_file = 'rutinas';
include 'includes/header.php';
?>
<style>

        
        

        
        .page-header {
            margin-bottom: 30px;
        }
        .page-title {
            font-size: 28px;
            color: white;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .page-subtitle {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
        }
        
        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        
        .card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 24px;
        }
        .card h3 {
            color: #1e3c72;
            margin-bottom: 20px;
            font-size: 18px;
            font-weight: 700;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }
        .form-group { margin-bottom: 16px; }
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 14px;
            color: #4a5568;
        }
        .form-control, .form-select {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
        }
        .form-control:focus, .form-select:focus {
            border-color: #1e3c72;
            outline: none;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
            font-size: 14px;
        }
        .btn-primary { background: #1e3c72; color: white; }
        .btn-primary:hover { background: #162e5a; transform: translateY(-2px); }
        .btn-sm { padding: 6px 12px; font-size: 12px; }
        .btn-danger { background: #e53e3e; color: white; }
        .btn-danger:hover { background: #c53030; transform: translateY(-2px); }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            text-align: left;
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 14px;
        }
        th {
            color: #718096;
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 600;
        }
        
        .ejercicio-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
            background: #f8fafc;
            margin-bottom: 10px;
            border-radius: 10px;
            border-left: 4px solid #1e3c72;
            transition: all 0.2s;
        }
        .ejercicio-row:hover {
            background: #f1f5f9;
        }
        .ejercicio-info strong {
            display: block;
            font-size: 14px;
            color: #1a202c;
            margin-bottom: 4px;
        }
        .ejercicio-info span {
            font-size: 12px;
            color: #718096;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #718096;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.3;
        }
        
        /* Responsive Mobile */
        @media(max-width: 1024px) {
            .form-grid { grid-template-columns: 1fr; }
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-clipboard-list"></i> Rutinas de Gimnasio</h2>
            <p class="page-subtitle">Crea rutinas y asignalas a los jugadores. Ellos pueden asistir cuando quieran.</p>
        </div>

        <?php if($success_msg): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>
        <?php if(isset($error_msg) && $error_msg): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>

        <!-- ASIGNAR RUTINA -->
        <div class="card">
            <h3><i class="fas fa-user-check"></i> Asignar Rutina a Jugador</h3>
            <form method="POST">
                <input type="hidden" name="action" value="asignar">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Seleccionar Jugador</label>
                        <select name="user_id" class="form-select" required>
                            <option value="">Elegir jugador...</option>
                            <?php foreach($jugadores as $j): ?>
                                <option value="<?php echo $j['id']; ?>"><?php echo htmlspecialchars($j['nombre'], ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Seleccionar Rutina</label>
                        <select name="rutina_id" class="form-select" required>
                            <option value="">Elegir rutina...</option>
                            <?php foreach($rutinas as $r): ?>
                                <option value="<?php echo $r['id']; ?>">
                                    <?php echo htmlspecialchars($r['nombre'], ENT_QUOTES, 'UTF-8'); ?> 
                                    (<?php echo $r['total_ejercicios']; ?> ejercicios)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-check"></i> Asignar Ahora
                </button>
                <small style="display:block; margin-top:10px; color:#718096;">
                    Se registrara automaticamente la fecha y hora de asignacion. El jugador puede ir al gym en cualquier momento.
                </small>
            </form>

            <?php if(!empty($asignaciones)): ?>
            <div style="margin-top: 30px;">
                <h4 style="margin-bottom: 15px; color: #1e3c72; font-weight: 700;">Asignaciones Recientes</h4>
                <table>
                    <thead>
                        <tr>
                            <th>Jugador</th>
                            <th>Rutina</th>
                            <th>Fecha y Hora Asignada</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($asignaciones as $a): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($a['jugador_nombre'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($a['rutina_nombre'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($a['fecha_inicio'])); ?></td>
                            <td><span style="color: #38a169; font-weight:600;"><?php echo $a['estado']; ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- CREAR RUTINA -->
        <div class="card">
            <h3><i class="fas fa-plus-circle"></i> Crear Nueva Rutina</h3>
            <form method="POST" style="margin-bottom: 20px;">
                <input type="hidden" name="action" value="crear_rutina">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Nombre de la Rutina</label>
                        <input type="text" name="nombre" class="form-control" placeholder="Ej: Fuerza Basica Sub 17" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Objetivo</label>
                        <input type="text" name="objetivo" class="form-control" placeholder="Ej: Aumentar fuerza tren inferior">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Crear Rutina
                </button>
            </form>

            <?php if(!empty($rutinas)): ?>
            <h4 style="margin: 20px 0 10px; color: #1e3c72; font-weight: 700;">Rutinas Disponibles</h4>
            <table>
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Objetivo</th>
                        <th>Ejercicios</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($rutinas as $r): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($r['nombre'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                        <td><?php echo htmlspecialchars($r['objetivo_principal'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo $r['total_ejercicios']; ?></td>
                        <td>
                            <a href="?editar=<?php echo $r['id']; ?>" class="btn btn-sm btn-primary">
                                <i class="fas fa-edit"></i> Editar
                            </a>
                            <form method="POST" style="display:inline;" id="formEliminarRutina_<?php echo $r['id']; ?>">
                                <input type="hidden" name="action" value="eliminar_rutina">
                                <input type="hidden" name="id" value="<?php echo $r['id']; ?>">
                                <button type="button" class="btn btn-sm btn-danger" onclick="confirmarEliminarRutina(<?php echo $r['id']; ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <!-- AGREGAR EJERCICIOS A RUTINA -->
        <?php if($edit_id > 0): ?>
        <div class="card" style="border: 2px solid #1e3c72;">
            <h3><i class="fas fa-list-ul"></i> Agregar Ejercicios a: <?php echo htmlspecialchars($rutina_nom['nombre'], ENT_QUOTES, 'UTF-8'); ?></h3>
            
            <form method="POST" style="margin-bottom: 20px; background: #f8fafc; padding: 15px; border-radius: 12px;">
                <input type="hidden" name="action" value="agregar_ejercicio">
                <input type="hidden" name="rutina_id" value="<?php echo $edit_id; ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Seleccionar Ejercicio</label>
                        <select name="ejercicio_id" class="form-select" required>
                            <option value="">Elegir de la biblioteca...</option>
                            <?php foreach($ejercicios as $e): ?>
                                <option value="<?php echo $e['id']; ?>">
                                    <?php echo htmlspecialchars($e['nombre'], ENT_QUOTES, 'UTF-8'); ?> 
                                    (<?php echo htmlspecialchars($e['grupo_muscular'], ENT_QUOTES, 'UTF-8'); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Series</label>
                        <input type="number" name="series" class="form-control" value="3" min="1" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Repeticiones</label>
                        <input type="text" name="reps" class="form-control" value="10" placeholder="Ej: 10, 12, Max" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Agregar a la Rutina
                </button>
            </form>

            <h4 style="margin-bottom: 10px; font-weight: 700; color: #1e3c72;">Ejercicios Actuales:</h4>
            <?php if(empty($detalle_rutina)): ?>
                <p style="color: #999; padding: 20px; text-align: center;">Aun no hay ejercicios en esta rutina</p>
            <?php else: ?>
                <?php foreach($detalle_rutina as $d): ?>
                <div class="ejercicio-row">
                    <div class="ejercicio-info">
                        <strong><?php echo $d['orden']; ?>. <?php echo htmlspecialchars($d['ejercicio_nombre'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <span>
                            <?php echo htmlspecialchars($d['grupo_muscular'], ENT_QUOTES, 'UTF-8'); ?> | 
                            <?php echo $d['series']; ?> series x <?php echo htmlspecialchars($d['repeticiones'], ENT_QUOTES, 'UTF-8'); ?> reps
                        </span>
                    </div>
                    <form method="POST" id="formQuitarEjercicio_<?php echo $d['id']; ?>">
                        <input type="hidden" name="action" value="eliminar_detalle">
                        <input type="hidden" name="id" value="<?php echo $d['id']; ?>">
                        <input type="hidden" name="rutina_id" value="<?php echo $edit_id; ?>">
                        <button type="button" class="btn btn-sm btn-danger" onclick="confirmarQuitarEjercicio(<?php echo $d['id']; ?>)">
                            <i class="fas fa-times"></i>
                        </button>
                    </form>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <a href="rutinas.php" class="btn" style="margin-top: 20px; background: #e2e8f0; color: #333;">
                Volver a la lista
            </a>
        </div>
        <?php endif; ?>

<!-- Modal Confirmar -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3 id="modalConfirmarTitulo"><i class="fas fa-trash-alt" style="color:#ef4444;"></i> Confirmar</h3>
      <button class="modal-close" onclick="closeModal('modalConfirmar')">&times;</button>
    </div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i class="fas fa-exclamation-triangle" style="font-size:48px;color:#ef4444;margin-bottom:15px;display:block;"></i>
      <p id="modalConfirmarMensaje" style="color:#475569;margin-bottom:24px;font-size:15px;">¿Estás seguro?</p>
      <div style="display:flex;gap:10px;justify-content:center;">
        <button class="btn btn-outline" onclick="closeModal('modalConfirmar')">Cancelar</button>
        <button class="btn btn-danger" id="modalConfirmarBtn" onclick="modalEjecutar()"><i class="fas fa-trash"></i> Confirmar</button>
      </div>
    </div>
  </div>
</div>
<script>
var modalAccion = null;
function confirmarEliminarRutina(id) {
  modalAccion = function() { document.getElementById('formEliminarRutina_' + id).submit(); };
  document.getElementById('modalConfirmarTitulo').textContent = 'Eliminar rutina';
  document.getElementById('modalConfirmarMensaje').textContent = '¿Eliminar esta rutina permanentemente?';
  openModal('modalConfirmar');
}
function confirmarQuitarEjercicio(id) {
  modalAccion = function() { document.getElementById('formQuitarEjercicio_' + id).submit(); };
  document.getElementById('modalConfirmarTitulo').textContent = 'Quitar ejercicio';
  document.getElementById('modalConfirmarMensaje').textContent = '¿Quitar este ejercicio de la rutina?';
  openModal('modalConfirmar');
}
function modalEjecutar() { if (modalAccion) { modalAccion(); closeModal('modalConfirmar'); } }
</script>
<?php include 'includes/footer.php'; ?>
