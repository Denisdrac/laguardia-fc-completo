<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($_POST['action'] === 'crear') {
            $nombre = trim($_POST['nombre']);
            $fecha_inicio = $_POST['fecha_inicio'];
            $fecha_fin = $_POST['fecha_fin'];
            $stmt = $pdo->prepare("INSERT INTO gestiones (nombre, fecha_inicio, fecha_fin) VALUES (?, ?, ?)");
            $stmt->execute([$nombre, $fecha_inicio, $fecha_fin]);
            header('Location: gestiones.php?success=1');
            exit;
        }
        if ($_POST['action'] === 'editar') {
            $id = (int)$_POST['id'];
            $nombre = trim($_POST['nombre']);
            $fecha_inicio = $_POST['fecha_inicio'];
            $fecha_fin = $_POST['fecha_fin'];
            $stmt = $pdo->prepare("UPDATE gestiones SET nombre=?, fecha_inicio=?, fecha_fin=? WHERE id=?");
            $stmt->execute([$nombre, $fecha_inicio, $fecha_fin, $id]);
            header('Location: gestiones.php?success=2');
            exit;
        }
        if ($_POST['action'] === 'toggle') {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("UPDATE gestiones SET activa = NOT activa WHERE id=?");
            $stmt->execute([$id]);
            header('Location: gestiones.php?success=3');
            exit;
        }
        if ($_POST['action'] === 'eliminar') {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM gestiones WHERE id=?");
            $stmt->execute([$id]);
            header('Location: gestiones.php?success=4');
            exit;
        }
    }

    $gestiones = $pdo->query("SELECT * FROM gestiones ORDER BY fecha_inicio DESC")->fetchAll();
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $gestiones = [];
    $pendientes_count = 0;
}

$success_map = [1 => 'Temporada creada con &eacute;xito', 2 => 'Temporada actualizada con &eacute;xito', 3 => 'Estado cambiado con &eacute;xito', 4 => 'Temporada eliminada'];
$success_msg = $success_map[$_GET['success'] ?? 0] ?? '';
?>
<?php
$page_title = 'Temporadas';
$current_file = 'gestiones';
include 'includes/header.php';
?>
<style>
.page-header { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:15px; margin-bottom:30px; }
.page-header-left { display:flex; align-items:center; gap:16px; }
.page-title { font-size:26px; color:white; font-weight:700; margin:0; }
.page-subtitle { color:rgba(255,255,255,0.8); font-size:13px; margin:4px 0 0 0; }
.header-icon { width:50px; height:50px; border-radius:16px; background:linear-gradient(135deg,#3b82f6,#1d4ed8); display:flex; align-items:center; justify-content:center; font-size:24px; color:white; box-shadow:0 8px 25px rgba(59,130,246,0.35); }
.alert { padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600; display:flex; align-items:center; gap:10px; }
.alert-success { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; }
.alert-danger { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; }
.stats-row { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:16px; margin-bottom:28px; }
.stat-card { background:rgba(255,255,255,0.95); backdrop-filter:blur(10px); border-radius:16px; padding:18px 20px; display:flex; align-items:center; gap:16px; box-shadow:0 2px 15px rgba(0,0,0,0.06); border:1px solid rgba(226,232,240,0.5); transition:all 0.3s; }
.stat-card:hover { transform:translateY(-3px); box-shadow:0 8px 30px rgba(0,0,0,0.1); }
.stat-icon { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:18px; color:white; flex-shrink:0; }
.stat-info { flex:1; }
.stat-num { font-size:22px; font-weight:800; color:#0f172a; line-height:1.2; }
.stat-label { font-size:12px; color:#64748b; font-weight:500; text-transform:uppercase; letter-spacing:0.3px; }
.table-card { background:rgba(255,255,255,0.95); backdrop-filter:blur(10px); border-radius:20px; box-shadow:0 4px 25px rgba(0,0,0,0.06); border:1px solid rgba(226,232,240,0.5); overflow:hidden; }
.table-header { display:flex; justify-content:space-between; align-items:center; padding:20px 24px; border-bottom:1px solid #e2e8f0; flex-wrap:wrap; gap:12px; }
.table-header h3 { font-size:16px; font-weight:700; color:#0f172a; margin:0; display:flex; align-items:center; gap:8px; }
.table-wrap { overflow-x:auto; }
table { width:100%; border-collapse:collapse; }
th { background:#f8fafc; color:#64748b; font-size:11px; text-transform:uppercase; font-weight:700; letter-spacing:0.5px; padding:14px 16px; text-align:left; border-bottom:2px solid #e2e8f0; }
td { padding:14px 16px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155; vertical-align:middle; }
tr:last-child td { border-bottom:none; }
tr:hover td { background:#f8fafc; }
.badge { display:inline-flex; align-items:center; gap:4px; padding:4px 12px; border-radius:20px; font-size:11px; font-weight:600; }
.badge-success { background:#dcfce7; color:#166534; }
.badge-muted { background:#f1f5f9; color:#64748b; }
.action-group { display:flex; gap:6px; flex-wrap:nowrap; }
.action-btn { width:32px; height:32px; border:none; border-radius:8px; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:13px; transition:all 0.2s; text-decoration:none; color:white; }
.action-btn:hover { transform:translateY(-2px); }
.action-edit { background:#f59e0b; }
.action-edit:hover { background:#d97706; }
.action-toggle-on { background:#22c55e; }
.action-toggle-on:hover { background:#16a34a; }
.action-toggle-off { background:#64748b; }
.action-toggle-off:hover { background:#475569; }
.action-delete { background:#ef4444; }
.action-delete:hover { background:#dc2626; }
.empty-state { text-align:center; padding:60px 20px; color:#94a3b8; }
.empty-state i { font-size:56px; margin-bottom:16px; opacity:0.25; }
.empty-state p { font-size:15px; margin:0; }
.btn { padding:10px 22px; border:none; border-radius:12px; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:8px; transition:all 0.3s; text-decoration:none; font-size:14px; }
.btn-primary { background:linear-gradient(135deg,#1e3c72,#2a5298); color:white; box-shadow:0 4px 15px rgba(30,60,114,0.3); }
.btn-primary:hover { transform:translateY(-2px); box-shadow:0 8px 25px rgba(30,60,114,0.4); }
.btn-blue { background:linear-gradient(135deg,#3b82f6,#2563eb); color:white; box-shadow:0 4px 15px rgba(59,130,246,0.35); }
.btn-blue:hover { transform:translateY(-2px); box-shadow:0 8px 25px rgba(59,130,246,0.45); }
.btn-outline { background:transparent; color:#64748b; border:2px solid #e2e8f0; }
.btn-outline:hover { background:#f8fafc; border-color:#94a3b8; }
.btn-sm { padding:8px 16px; font-size:13px; }
.modal-form .form-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.modal-form .form-group { margin-bottom:14px; }
.modal-form .form-group.full { grid-column:1/-1; }
.modal-form .form-label { display:block; font-weight:600; margin-bottom:5px; font-size:13px; color:#334155; }
.modal-form .form-control, .modal-form .form-select { width:100%; padding:9px 12px; border:2px solid #e2e8f0; border-radius:10px; font-size:13px; font-family:inherit; box-sizing:border-box; }
.modal-form .form-control:focus, .modal-form .form-select:focus { border-color:#1e3c72; outline:none; }
@media(max-width:768px) { .page-header { flex-direction:column; align-items:stretch; } .stats-row { grid-template-columns:1fr 1fr; } .modal-form .form-grid-2 { grid-template-columns:1fr; } }
</style>

<div class="page-header">
  <div class="page-header-left">
    <div class="header-icon"><i class="fas fa-calendar-alt"></i></div>
    <div>
      <h2 class="page-title">Temporadas</h2>
      <p class="page-subtitle">Administra las temporadas o gestiones del club</p>
    </div>
  </div>
  <button class="btn btn-blue" onclick="abrirModalCrear()"><i class="fas fa-plus"></i> Nueva Temporada</button>
</div>

<?php if($success_msg): ?>
<div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success_msg; ?></div>
<?php endif; ?>
<?php if(isset($error_msg) && $error_msg): ?>
<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>

<div class="stats-row">
  <div class="stat-card"><div class="stat-icon" style="background:linear-gradient(135deg,#3b82f6,#1d4ed8);"><i class="fas fa-calendar-alt"></i></div><div class="stat-info"><div class="stat-num"><?php echo count($gestiones); ?></div><div class="stat-label">Total Temporadas</div></div></div>
  <div class="stat-card"><div class="stat-icon" style="background:linear-gradient(135deg,#22c55e,#16a34a);"><i class="fas fa-check-circle"></i></div><div class="stat-info"><div class="stat-num"><?php echo count(array_filter($gestiones, fn($g)=>$g['activa'])); ?></div><div class="stat-label">Activas</div></div></div>
  <div class="stat-card"><div class="stat-icon" style="background:linear-gradient(135deg,#64748b,#475569);"><i class="fas fa-pause-circle"></i></div><div class="stat-info"><div class="stat-num"><?php echo count(array_filter($gestiones, fn($g)=>!$g['activa'])); ?></div><div class="stat-label">Inactivas</div></div></div>
</div>

<div class="table-card">
  <div class="table-header">
    <h3><i class="fas fa-list" style="color:#3b82f6;"></i> Lista de Temporadas</h3>
    <span style="font-size:13px;color:#94a3b8;"><?php echo count($gestiones); ?> registros</span>
  </div>
  <?php if(empty($gestiones)): ?>
  <div class="empty-state"><i class="fas fa-calendar-alt"></i><p>No hay temporadas registradas a&uacute;n.<br>Haz clic en <strong>"Nueva Temporada"</strong> para crear la primera.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Nombre</th><th>Inicio</th><th>Fin</th><th>Estado</th><th>Acciones</th></tr></thead>
      <tbody>
        <?php foreach($gestiones as $g): ?>
        <tr>
          <td><strong style="color:#0f172a;"><?php echo htmlspecialchars($g['nombre'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
          <td><?php echo date('d/m/Y', strtotime($g['fecha_inicio'])); ?></td>
          <td><?php echo date('d/m/Y', strtotime($g['fecha_fin'])); ?></td>
          <td><span class="badge <?php echo $g['activa'] ? 'badge-success' : 'badge-muted'; ?>"><i class="fas fa-<?php echo $g['activa'] ? 'check-circle' : 'pause-circle'; ?>"></i> <?php echo $g['activa'] ? 'Activa' : 'Inactiva'; ?></span></td>
          <td>
            <div class="action-group">
              <button class="action-btn action-edit" onclick="abrirModalEditar(<?php echo $g['id']; ?>,'<?php echo htmlspecialchars($g['nombre'], ENT_QUOTES, 'UTF-8'); ?>','<?php echo $g['fecha_inicio']; ?>','<?php echo $g['fecha_fin']; ?>')" title="Editar"><i class="fas fa-pen"></i></button>
              <button class="action-btn <?php echo $g['activa'] ? 'action-toggle-off' : 'action-toggle-on'; ?>" onclick="confirmarAccion(<?php echo $g['id']; ?>,'toggle','<?php echo $g['activa'] ? 'desactivar' : 'activar'; ?>')" title="<?php echo $g['activa'] ? 'Desactivar' : 'Activar'; ?>"><i class="fas fa-<?php echo $g['activa'] ? 'pause' : 'play'; ?>"></i></button>
              <button class="action-btn action-delete" onclick="confirmarAccion(<?php echo $g['id']; ?>,'eliminar')" title="Eliminar"><i class="fas fa-trash"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Modal Crear -->
<div id="modalCrear" class="modal">
  <div class="modal-content" style="max-width:500px;">
    <div class="modal-header">
      <h3><i class="fas fa-plus-circle" style="color:#3b82f6;"></i> Nueva Temporada</h3>
      <button class="modal-close" onclick="cerrarModal('modalCrear')">&times;</button>
    </div>
    <div class="modal-body modal-form" style="padding:24px;">
      <form method="POST" id="formCrear">
        <input type="hidden" name="action" value="crear">
        <div class="form-grid-2">
          <div class="form-group full">
            <label class="form-label">Nombre</label>
            <input type="text" name="nombre" class="form-control" placeholder="Ej: Temporada 2025" required>
          </div>
          <div class="form-group">
            <label class="form-label">Fecha Inicio</label>
            <input type="date" name="fecha_inicio" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Fecha Fin</label>
            <input type="date" name="fecha_fin" class="form-control" required>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer" style="padding:16px 24px;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;">
      <button class="btn btn-outline" onclick="cerrarModal('modalCrear')">Cancelar</button>
      <button class="btn btn-primary" onclick="document.getElementById('formCrear').submit();"><i class="fas fa-save"></i> Guardar</button>
    </div>
  </div>
</div>

<!-- Modal Editar -->
<div id="modalEditar" class="modal">
  <div class="modal-content" style="max-width:500px;">
    <div class="modal-header">
      <h3><i class="fas fa-edit" style="color:#f59e0b;"></i> Editar Temporada</h3>
      <button class="modal-close" onclick="cerrarModal('modalEditar')">&times;</button>
    </div>
    <div class="modal-body modal-form" style="padding:24px;">
      <form method="POST" id="formEditar">
        <input type="hidden" name="action" value="editar">
        <input type="hidden" name="id" id="editId">
        <div class="form-grid-2">
          <div class="form-group full">
            <label class="form-label">Nombre</label>
            <input type="text" name="nombre" id="editNombre" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Fecha Inicio</label>
            <input type="date" name="fecha_inicio" id="editFechaInicio" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Fecha Fin</label>
            <input type="date" name="fecha_fin" id="editFechaFin" class="form-control" required>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer" style="padding:16px 24px;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;">
      <button class="btn btn-outline" onclick="cerrarModal('modalEditar')">Cancelar</button>
      <button class="btn btn-primary" onclick="document.getElementById('formEditar').submit();"><i class="fas fa-save"></i> Actualizar</button>
    </div>
  </div>
</div>

<!-- Modal Confirmar -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header"><h3 id="confTitulo">Confirmar</h3><button class="modal-close" onclick="cerrarModal('modalConfirmar')">&times;</button></div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i id="confIcono" class="fas fa-exclamation-triangle" style="font-size:48px;color:#ef4444;margin-bottom:15px;display:block;"></i>
      <p id="confMensaje" style="color:#475569;margin-bottom:24px;font-size:15px;">&iquest;Est&aacute;s seguro?</p>
      <div style="display:flex;gap:10px;justify-content:center;">
        <button class="btn btn-outline" onclick="cerrarModal('modalConfirmar')">Cancelar</button>
        <button class="btn btn-danger" id="confBtn" onclick="ejecutarAccion()">Confirmar</button>
      </div>
    </div>
  </div>
</div>

<script>
var accionPendiente = null;
function abrirModalCrear() { document.getElementById('formCrear').reset(); abrirModal('modalCrear'); }
function abrirModalEditar(id, nombre, inicio, fin) {
  document.getElementById('editId').value = id;
  document.getElementById('editNombre').value = nombre;
  document.getElementById('editFechaInicio').value = inicio;
  document.getElementById('editFechaFin').value = fin;
  abrirModal('modalEditar');
}
function confirmarAccion(id, accion, detalle) {
  accionPendiente = { id: id, accion: accion };
  var esToggle = accion === 'toggle';
  if (esToggle) {
    var act = detalle === 'activar';
    document.getElementById('confTitulo').innerHTML = act ? '<i class="fas fa-play" style="color:#22c55e;"></i> Activar temporada' : '<i class="fas fa-pause" style="color:#64748b;"></i> Desactivar temporada';
    document.getElementById('confIcono').style.color = act ? '#22c55e' : '#64748b';
    document.getElementById('confIcono').className = act ? 'fas fa-play-circle' : 'fas fa-pause-circle';
    document.getElementById('confMensaje').innerHTML = act ? '&iquest;Activar esta temporada?' : '&iquest;Desactivar esta temporada?';
    document.getElementById('confBtn').className = 'btn ' + (act ? 'btn-success' : 'btn-outline');
    document.getElementById('confBtn').innerHTML = act ? '<i class="fas fa-play"></i> Activar' : '<i class="fas fa-pause"></i> Desactivar';
  } else {
    document.getElementById('confTitulo').innerHTML = '<i class="fas fa-trash-alt" style="color:#ef4444;"></i> Eliminar temporada';
    document.getElementById('confIcono').style.color = '#ef4444';
    document.getElementById('confIcono').className = 'fas fa-exclamation-triangle';
    document.getElementById('confMensaje').innerHTML = '&iquest;Eliminar esta temporada?';
    document.getElementById('confBtn').className = 'btn btn-danger';
    document.getElementById('confBtn').innerHTML = '<i class="fas fa-trash"></i> Eliminar';
  }
  abrirModal('modalConfirmar');
}
function ejecutarAccion() {
  if (!accionPendiente) return;
  var id = accionPendiente.id, acc = accionPendiente.accion, form = document.createElement('form');
  form.method = 'POST'; form.style.display = 'none';
  var i1 = document.createElement('input'); i1.type = 'hidden'; i1.name = 'action'; i1.value = acc === 'toggle' ? 'toggle' : 'eliminar';
  var i2 = document.createElement('input'); i2.type = 'hidden'; i2.name = 'id'; i2.value = id;
  form.appendChild(i1); form.appendChild(i2); document.body.appendChild(form); form.submit();
}
function abrirModal(id) { (typeof openModal === 'function' ? openModal : function(i){document.getElementById(i).classList.add('active')})(id); }
function cerrarModal(id) { (typeof closeModal === 'function' ? closeModal : function(i){document.getElementById(i).classList.remove('active')})(id); }
</script>
<?php include 'includes/footer.php'; ?>
