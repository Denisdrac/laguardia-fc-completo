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
            $gestion_id = (int)$_POST['gestion_id'];
            $nombre = trim($_POST['nombre']);
            $tipo = $_POST['tipo'];
            $fecha_inicio = $_POST['fecha_inicio'] ?: null;
            $fecha_fin = $_POST['fecha_fin'] ?: null;
            $descripcion = trim($_POST['descripcion']);
            $categorias = isset($_POST['categorias']) && $_POST['categorias'] !== '' ? explode(',', $_POST['categorias']) : [];

            $pdo->beginTransaction();
            $estado = $_POST['estado'] ?? 'planificacion';
            $stmt = $pdo->prepare("INSERT INTO torneos (gestion_id, nombre, tipo, estado, fecha_inicio, fecha_fin, descripcion) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$gestion_id, $nombre, $tipo, $estado, $fecha_inicio, $fecha_fin, $descripcion]);
            $torneo_id = $pdo->lastInsertId();

            if (!empty($categorias)) {
                $stmt_cat = $pdo->prepare("INSERT INTO torneo_categorias (torneo_id, categoria_id) VALUES (?, ?)");
                foreach ($categorias as $cat_id) {
                    $stmt_cat->execute([$torneo_id, (int)$cat_id]);
                }
            }
            $pdo->commit();
            header('Location: torneos.php?success=1');
            exit;
        }
        if ($_POST['action'] === 'editar') {
            $id = (int)$_POST['id'];
            $gestion_id = (int)$_POST['gestion_id'];
            $nombre = trim($_POST['nombre']);
            $tipo = $_POST['tipo'];
            $fecha_inicio = $_POST['fecha_inicio'] ?: null;
            $fecha_fin = $_POST['fecha_fin'] ?: null;
            $descripcion = trim($_POST['descripcion']);
            $categorias = isset($_POST['categorias']) && $_POST['categorias'] !== '' ? explode(',', $_POST['categorias']) : [];

            $pdo->beginTransaction();
            $estado = $_POST['estado'] ?? 'planificacion';
            $stmt = $pdo->prepare("UPDATE torneos SET gestion_id=?, nombre=?, tipo=?, estado=?, fecha_inicio=?, fecha_fin=?, descripcion=? WHERE id=?");
            $stmt->execute([$gestion_id, $nombre, $tipo, $estado, $fecha_inicio, $fecha_fin, $descripcion, $id]);

            $pdo->prepare("DELETE FROM torneo_categorias WHERE torneo_id=?")->execute([$id]);
            if (!empty($categorias)) {
                $stmt_cat = $pdo->prepare("INSERT INTO torneo_categorias (torneo_id, categoria_id) VALUES (?, ?)");
                foreach ($categorias as $cat_id) {
                    $stmt_cat->execute([$id, (int)$cat_id]);
                }
            }
            $pdo->commit();
            header('Location: torneos.php?success=2');
            exit;
        }
        if ($_POST['action'] === 'cambiar_estado') {
            $id = (int)$_POST['id'];
            $estado = $_POST['estado'];
            $pdo->prepare("UPDATE torneos SET estado=? WHERE id=?")->execute([$estado, $id]);
            header('Location: torneos.php?success=3');
            exit;
        }
        if ($_POST['action'] === 'eliminar') {
            $id = (int)$_POST['id'];
            $pdo->prepare("DELETE FROM torneos WHERE id=?")->execute([$id]);
            header('Location: torneos.php?success=4');
            exit;
        }
    }

    $gestiones = $pdo->query("SELECT * FROM gestiones ORDER BY fecha_inicio DESC")->fetchAll();
    $categorias_lista = $pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre ASC")->fetchAll();

    $torneos = $pdo->query("
        SELECT t.*, g.nombre AS gestion_nombre,
          (SELECT GROUP_CONCAT(c.nombre SEPARATOR ', ') FROM torneo_categorias tc JOIN categorias c ON c.id=tc.categoria_id WHERE tc.torneo_id=t.id) AS categorias_nombres,
          (SELECT GROUP_CONCAT(c.id SEPARATOR ',') FROM torneo_categorias tc JOIN categorias c ON c.id=tc.categoria_id WHERE tc.torneo_id=t.id) AS categorias_ids
        FROM torneos t
        LEFT JOIN gestiones g ON g.id=t.gestion_id
        ORDER BY t.fecha_inicio DESC
    ")->fetchAll();

    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $gestiones = []; $categorias_lista = []; $torneos = [];
    $pendientes_count = 0;
}

$success_map = [1 => 'Torneo creado con &eacute;xito', 2 => 'Torneo actualizado con &eacute;xito', 3 => 'Estado actualizado con &eacute;xito', 4 => 'Torneo eliminado'];
$success_msg = $success_map[$_GET['success'] ?? 0] ?? '';
$torneos_json = [];
foreach ($torneos as $t) {
    $cats = $t['categorias_ids'] ? explode(',', $t['categorias_ids']) : [];
    $torneos_json[] = [
        'id' => $t['id'],
        'gestion_id' => $t['gestion_id'],
        'nombre' => $t['nombre'],
        'tipo' => $t['tipo'],
        'estado' => $t['estado'],
        'fecha_inicio' => $t['fecha_inicio'],
        'fecha_fin' => $t['fecha_fin'],
        'descripcion' => $t['descripcion'],
        'categorias' => $cats,
        'categorias_nombres' => $t['categorias_nombres']
    ];
}
?>
<?php
$page_title = 'Torneos';
$current_file = 'torneos';
include 'includes/header.php';
?>
<style>
:root {
  --trophy-gold: linear-gradient(135deg, #f59e0b, #d97706);
  --card-border: 1px solid rgba(226,232,240,0.6);
}
.page-header { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:15px; margin-bottom:30px; }
.page-header-left { display:flex; align-items:center; gap:16px; }
.page-title { font-size:26px; color:white; font-weight:700; margin:0; }
.page-subtitle { color:rgba(255,255,255,0.8); font-size:13px; margin:4px 0 0 0; }
.header-icon { width:50px; height:50px; border-radius:16px; background:var(--trophy-gold); display:flex; align-items:center; justify-content:center; font-size:24px; color:white; box-shadow:0 8px 25px rgba(245,158,11,0.35); }
.alert { padding:14px 18px; border-radius:12px; margin-bottom:24px; font-weight:600; display:flex; align-items:center; gap:10px; }
.alert-success { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; }
.alert-danger { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; }

/* Stats row */
.stats-row { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:16px; margin-bottom:28px; }
.stat-card { background:rgba(255,255,255,0.95); backdrop-filter:blur(10px); border-radius:16px; padding:18px 20px; display:flex; align-items:center; gap:16px; box-shadow:0 2px 15px rgba(0,0,0,0.06); border:1px solid rgba(226,232,240,0.5); transition:all 0.3s; }
.stat-card:hover { transform:translateY(-3px); box-shadow:0 8px 30px rgba(0,0,0,0.1); }
.stat-icon { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:18px; color:white; flex-shrink:0; }
.stat-info { flex:1; }
.stat-num { font-size:22px; font-weight:800; color:#0f172a; line-height:1.2; }
.stat-label { font-size:12px; color:#64748b; font-weight:500; text-transform:uppercase; letter-spacing:0.3px; }

/* Table card */
.table-card { background:rgba(255,255,255,0.95); backdrop-filter:blur(10px); border-radius:20px; box-shadow:0 4px 25px rgba(0,0,0,0.06); border:1px solid rgba(226,232,240,0.5); overflow:hidden; }
.table-header { display:flex; justify-content:space-between; align-items:center; padding:20px 24px; border-bottom:1px solid #e2e8f0; flex-wrap:wrap; gap:12px; }
.table-header h3 { font-size:16px; font-weight:700; color:#0f172a; margin:0; display:flex; align-items:center; gap:8px; }
.table-wrap { overflow-x:auto; }
table { width:100%; border-collapse:collapse; }
th { background:#f8fafc; color:#64748b; font-size:11px; text-transform:uppercase; font-weight:700; letter-spacing:0.5px; padding:14px 16px; text-align:left; border-bottom:2px solid #e2e8f0; }
td { padding:14px 16px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155; vertical-align:middle; }
tr:last-child td { border-bottom:none; }
tr:hover td { background:#f8fafc; }
.torneo-name { font-weight:700; color:#0f172a; font-size:14px; }

.badge { display:inline-flex; align-items:center; gap:4px; padding:4px 12px; border-radius:20px; font-size:11px; font-weight:600; }
.badge-planificacion { background:#fef3c7; color:#92400e; }
.badge-en_curso { background:#dcfce7; color:#166534; }
.badge-finalizado { background:#dbeafe; color:#1e40af; }
.badge-cancelado { background:#fee2e2; color:#991b1b; }
.badge-liga { background:#e0e7ff; color:#3730a3; }
.badge-copa { background:#fce7f3; color:#9d174d; }
.badge-eliminatoria { background:#fef3c7; color:#92400e; }
.badge-mixto { background:#ede9fe; color:#5b21b6; }

.tag-cat { display:inline-block; padding:3px 10px; border-radius:12px; font-size:11px; background:#f1f5f9; color:#475569; margin:2px; font-weight:500; }
.fechas-cell { font-size:12px; color:#94a3b8; line-height:1.4; }

.action-group { display:flex; gap:6px; flex-wrap:nowrap; }
.action-btn { width:32px; height:32px; border:none; border-radius:8px; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:13px; transition:all 0.2s; text-decoration:none; color:white; }
.action-btn:hover { transform:translateY(-2px); }
.action-edit { background:#f59e0b; }
.action-edit:hover { background:#d97706; }
.action-play { background:#22c55e; }
.action-play:hover { background:#16a34a; }
.action-finish { background:#3b82f6; }
.action-finish:hover { background:#2563eb; }
.action-delete { background:#ef4444; }
.action-delete:hover { background:#dc2626; }
.action-view { background:#64748b; }
.action-view:hover { background:#475569; }

.empty-state { text-align:center; padding:60px 20px; color:#94a3b8; }
.empty-state i { font-size:56px; margin-bottom:16px; opacity:0.25; }
.empty-state p { font-size:15px; margin:0; }

/* Buttons */
.btn { padding:10px 22px; border:none; border-radius:12px; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:8px; transition:all 0.3s; text-decoration:none; font-size:14px; }
.btn-primary { background:linear-gradient(135deg,#1e3c72,#2a5298); color:white; box-shadow:0 4px 15px rgba(30,60,114,0.3); }
.btn-primary:hover { transform:translateY(-2px); box-shadow:0 8px 25px rgba(30,60,114,0.4); }
.btn-gold { background:var(--trophy-gold); color:white; box-shadow:0 4px 15px rgba(245,158,11,0.35); }
.btn-gold:hover { transform:translateY(-2px); box-shadow:0 8px 25px rgba(245,158,11,0.45); }
.btn-outline { background:transparent; color:#64748b; border:2px solid #e2e8f0; }
.btn-outline:hover { background:#f8fafc; border-color:#94a3b8; }
.btn-sm { padding:8px 16px; font-size:13px; }
.btn-xs { padding:5px 10px; font-size:11px; border-radius:8px; }

/* Modal form styles */
.modal-form .form-grid-4 { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.modal-form .form-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.modal-form .form-group { margin-bottom:14px; }
.modal-form .form-group.full { grid-column:1/-1; }
.modal-form .form-label { display:block; font-weight:600; margin-bottom:5px; font-size:13px; color:#334155; }
.modal-form .form-control, .modal-form .form-select { width:100%; padding:9px 12px; border:2px solid #e2e8f0; border-radius:10px; font-size:13px; font-family:inherit; box-sizing:border-box; transition:border-color 0.2s; }
.modal-form .form-control:focus, .modal-form .form-select:focus { border-color:#1e3c72; outline:none; }
.modal-form textarea.form-control { resize:vertical; min-height:70px; }
.modal-form .chip-grid { display:flex; flex-wrap:wrap; gap:6px; margin-top:6px; }
.modal-form .chip { display:inline-flex; align-items:center; gap:5px; padding:5px 12px; border:2px solid #e2e8f0; border-radius:16px; font-size:12px; cursor:pointer; transition:all 0.2s; user-select:none; background:white; }
.modal-form .chip:hover { border-color:#1e3c72; }
.modal-form .chip.selected { background:#1e3c72; color:white; border-color:#1e3c72; }

/* Responsive */
@media(max-width:768px) {
  .page-header { flex-direction:column; align-items:stretch; }
  .stats-row { grid-template-columns:1fr 1fr; }
  .modal-form .form-grid-4, .modal-form .form-grid-2 { grid-template-columns:1fr; }
  .table-header { flex-direction:column; align-items:stretch; }
}
</style>

<div class="page-header">
  <div class="page-header-left">
    <div class="header-icon"><i class="fas fa-trophy"></i></div>
    <div>
      <h2 class="page-title">Torneos</h2>
      <p class="page-subtitle">Gestiona torneos, asigna temporadas y categor&iacute;as participantes</p>
    </div>
  </div>
  <button class="btn btn-gold" onclick="abrirModalCrear()"><i class="fas fa-plus"></i> Nuevo Torneo</button>
</div>

<?php if($success_msg): ?>
<div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success_msg; ?></div>
<?php endif; ?>
<?php if(isset($error_msg) && $error_msg): ?>
<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>

<div class="stats-row">
  <div class="stat-card">
    <div class="stat-icon" style="background:linear-gradient(135deg,#f59e0b,#d97706);"><i class="fas fa-trophy"></i></div>
    <div class="stat-info">
      <div class="stat-num"><?php echo count($torneos); ?></div>
      <div class="stat-label">Total Torneos</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon" style="background:linear-gradient(135deg,#22c55e,#16a34a);"><i class="fas fa-play"></i></div>
    <div class="stat-info">
      <div class="stat-num"><?php echo count(array_filter($torneos, fn($t)=>$t['estado']==='en_curso')); ?></div>
      <div class="stat-label">En Curso</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon" style="background:linear-gradient(135deg,#3b82f6,#2563eb);"><i class="fas fa-flag-checkered"></i></div>
    <div class="stat-info">
      <div class="stat-num"><?php echo count(array_filter($torneos, fn($t)=>$t['estado']==='finalizado')); ?></div>
      <div class="stat-label">Finalizados</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon" style="background:linear-gradient(135deg,#f43f5e,#e11d48);"><i class="fas fa-clock"></i></div>
    <div class="stat-info">
      <div class="stat-num"><?php echo count(array_filter($torneos, fn($t)=>$t['estado']==='planificacion')); ?></div>
      <div class="stat-label">Planificados</div>
    </div>
  </div>
</div>

<div class="table-card">
  <div class="table-header">
    <h3><i class="fas fa-list" style="color:#1e3c72;"></i> Lista de Torneos</h3>
    <span style="font-size:13px;color:#94a3b8;"><?php echo count($torneos); ?> registros</span>
  </div>
  <?php if(empty($torneos)): ?>
  <div class="empty-state"><i class="fas fa-trophy"></i><p>No hay torneos registrados a&uacute;n.<br>Haz clic en <strong>"Nuevo Torneo"</strong> para crear el primero.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Torneo</th><th>Temporada</th><th>Tipo</th><th>Categor&iacute;as</th><th>Fechas</th><th>Estado</th><th>Acciones</th></tr></thead>
      <tbody>
        <?php foreach($torneos as $t): ?>
        <tr>
          <td><span class="torneo-name"><?php echo htmlspecialchars($t['nombre'], ENT_QUOTES, 'UTF-8'); ?></span></td>
          <td style="color:#475569;"><?php echo htmlspecialchars($t['gestion_nombre'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
          <td><span class="badge badge-<?php echo $t['tipo']; ?>"><?php echo ucfirst($t['tipo']); ?></span></td>
          <td><?php if($t['categorias_nombres']): $cats = explode(', ', $t['categorias_nombres']); foreach($cats as $cn): ?><span class="tag-cat"><?php echo htmlspecialchars($cn, ENT_QUOTES, 'UTF-8'); ?></span><?php endforeach; else: ?><span style="color:#cbd5e1;">-</span><?php endif; ?></td>
          <td class="fechas-cell">
            <i class="fas fa-calendar-day" style="margin-right:4px;"></i><?php echo $t['fecha_inicio'] ? date('d/m/Y', strtotime($t['fecha_inicio'])) : '?'; ?><br>
            <i class="fas fa-calendar-check" style="margin-right:4px;"></i><?php echo $t['fecha_fin'] ? date('d/m/Y', strtotime($t['fecha_fin'])) : '?'; ?>
          </td>
          <td>
            <?php $etiquetas = ['planificacion'=>'Planificaci&oacute;n', 'en_curso'=>'En curso', 'finalizado'=>'Finalizado', 'cancelado'=>'Cancelado']; ?>
            <span class="badge badge-<?php echo $t['estado']; ?>"><i class="fas fa-<?php echo $t['estado']==='planificacion'?'clock':($t['estado']==='en_curso'?'play':'flag-checkered'); ?>"></i> <?php echo $etiquetas[$t['estado']] ?? $t['estado']; ?></span>
          </td>
          <td>
            <div class="action-group">
              <button class="action-btn action-view" onclick="verDetalle(<?php echo $t['id']; ?>)" title="Ver detalle"><i class="fas fa-eye"></i></button>
              <button class="action-btn action-edit" onclick="abrirModalEditar(<?php echo $t['id']; ?>)" title="Editar"><i class="fas fa-pen"></i></button>
              <?php if($t['estado'] === 'planificacion'): ?>
              <button class="action-btn action-play" onclick="confirmarAccion(<?php echo $t['id']; ?>,'iniciar')" title="Iniciar"><i class="fas fa-play"></i></button>
              <?php elseif($t['estado'] === 'en_curso'): ?>
              <button class="action-btn action-finish" onclick="confirmarAccion(<?php echo $t['id']; ?>,'finalizar')" title="Finalizar"><i class="fas fa-flag-checkered"></i></button>
              <?php endif; ?>
              <button class="action-btn action-delete" onclick="confirmarAccion(<?php echo $t['id']; ?>,'eliminar')" title="Eliminar"><i class="fas fa-trash"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Modal Crear Torneo -->
<div id="modalCrear" class="modal">
  <div class="modal-content" style="max-width:620px;">
    <div class="modal-header">
      <h3><i class="fas fa-plus-circle" style="color:#f59e0b;"></i> Nuevo Torneo</h3>
      <button class="modal-close" onclick="cerrarModal('modalCrear')">&times;</button>
    </div>
    <div class="modal-body modal-form" style="padding:24px;">
      <form method="POST" id="formCrear">
        <input type="hidden" name="action" value="crear">
        <div class="form-grid-4">
          <div class="form-group">
            <label class="form-label">Temporada</label>
            <select name="gestion_id" class="form-select" required>
              <option value="">Seleccionar...</option>
              <?php foreach($gestiones as $g): ?>
              <option value="<?php echo $g['id']; ?>"><?php echo htmlspecialchars($g['nombre'], ENT_QUOTES, 'UTF-8'); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Nombre del Torneo</label>
            <input type="text" name="nombre" class="form-control" placeholder="Ej: Liga Juvenil" required>
          </div>
          <div class="form-group">
            <label class="form-label">Tipo</label>
            <select name="tipo" class="form-select" required>
              <option value="liga">Liga</option>
              <option value="copa">Copa</option>
              <option value="eliminatoria">Eliminatoria</option>
              <option value="mixto">Mixto</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Estado</label>
            <select name="estado" class="form-select">
              <option value="planificacion">Planificaci&oacute;n</option>
              <option value="en_curso">En curso</option>
              <option value="finalizado">Finalizado</option>
              <option value="cancelado">Cancelado</option>
            </select>
          </div>
        </div>
        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label">Fecha Inicio</label>
            <input type="date" name="fecha_inicio" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Fecha Fin</label>
            <input type="date" name="fecha_fin" class="form-control">
          </div>
        </div>
        <div class="form-group full">
          <label class="form-label">Categor&iacute;as que participan</label>
          <div class="chip-grid" id="chipCrear">
            <?php foreach($categorias_lista as $c): ?>
            <div class="chip" data-id="<?php echo $c['id']; ?>" onclick="toggleChip(this,'#catCrear')"><?php echo htmlspecialchars($c['nombre'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo $c['edad_min']; ?>-<?php echo $c['edad_max']; ?>)</div>
            <?php endforeach; ?>
          </div>
          <input type="hidden" id="catCrear" name="categorias" value="">
          <small style="color:#94a3b8;">Toca para seleccionar/deseleccionar</small>
        </div>
        <div class="form-group full">
          <label class="form-label">Descripci&oacute;n</label>
          <textarea name="descripcion" class="form-control" placeholder="Descripci&oacute;n opcional..."></textarea>
        </div>
      </form>
    </div>
    <div class="modal-footer" style="padding:16px 24px; border-top:1px solid #e2e8f0; display:flex; gap:10px; justify-content:flex-end;">
      <button class="btn btn-outline" onclick="cerrarModal('modalCrear')">Cancelar</button>
      <button class="btn btn-primary" onclick="document.getElementById('formCrear').submit();"><i class="fas fa-save"></i> Guardar Torneo</button>
    </div>
  </div>
</div>

<!-- Modal Editar Torneo -->
<div id="modalEditar" class="modal">
  <div class="modal-content" style="max-width:620px;">
    <div class="modal-header">
      <h3><i class="fas fa-edit" style="color:#f59e0b;"></i> Editar Torneo</h3>
      <button class="modal-close" onclick="cerrarModal('modalEditar')">&times;</button>
    </div>
    <div class="modal-body modal-form" style="padding:24px;">
      <form method="POST" id="formEditar">
        <input type="hidden" name="action" value="editar">
        <input type="hidden" name="id" id="editId">
        <div class="form-grid-4">
          <div class="form-group">
            <label class="form-label">Temporada</label>
            <select name="gestion_id" id="editGestion" class="form-select" required>
              <option value="">Seleccionar...</option>
              <?php foreach($gestiones as $g): ?>
              <option value="<?php echo $g['id']; ?>"><?php echo htmlspecialchars($g['nombre'], ENT_QUOTES, 'UTF-8'); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Nombre del Torneo</label>
            <input type="text" name="nombre" id="editNombre" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Tipo</label>
            <select name="tipo" id="editTipo" class="form-select" required>
              <option value="liga">Liga</option>
              <option value="copa">Copa</option>
              <option value="eliminatoria">Eliminatoria</option>
              <option value="mixto">Mixto</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Estado</label>
            <select name="estado" id="editEstado" class="form-select">
              <option value="planificacion">Planificaci&oacute;n</option>
              <option value="en_curso">En curso</option>
              <option value="finalizado">Finalizado</option>
              <option value="cancelado">Cancelado</option>
            </select>
          </div>
        </div>
        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label">Fecha Inicio</label>
            <input type="date" name="fecha_inicio" id="editFechaInicio" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Fecha Fin</label>
            <input type="date" name="fecha_fin" id="editFechaFin" class="form-control">
          </div>
        </div>
        <div class="form-group full">
          <label class="form-label">Categor&iacute;as que participan</label>
          <div class="chip-grid" id="chipEditar">
            <?php foreach($categorias_lista as $c): ?>
            <div class="chip" data-id="<?php echo $c['id']; ?>" onclick="toggleChip(this,'#catEditar')"><?php echo htmlspecialchars($c['nombre'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo $c['edad_min']; ?>-<?php echo $c['edad_max']; ?>)</div>
            <?php endforeach; ?>
          </div>
          <input type="hidden" id="catEditar" name="categorias" value="">
          <small style="color:#94a3b8;">Toca para seleccionar/deseleccionar</small>
        </div>
        <div class="form-group full">
          <label class="form-label">Descripci&oacute;n</label>
          <textarea name="descripcion" id="editDescripcion" class="form-control" placeholder="Descripci&oacute;n opcional..."></textarea>
        </div>
      </form>
    </div>
    <div class="modal-footer" style="padding:16px 24px; border-top:1px solid #e2e8f0; display:flex; gap:10px; justify-content:flex-end;">
      <button class="btn btn-outline" onclick="cerrarModal('modalEditar')">Cancelar</button>
      <button class="btn btn-primary" onclick="document.getElementById('formEditar').submit();"><i class="fas fa-save"></i> Actualizar</button>
    </div>
  </div>
</div>

<!-- Modal Confirmar Accion -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3 id="confTitulo"><i class="fas fa-trash-alt" style="color:#ef4444;"></i> Confirmar</h3>
      <button class="modal-close" onclick="cerrarModal('modalConfirmar')">&times;</button>
    </div>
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

<!-- Modal Ver Detalle -->
<div id="modalDetalle" class="modal">
  <div class="modal-content" style="max-width:480px;">
    <div class="modal-header">
      <h3><i class="fas fa-info-circle" style="color:#3b82f6;"></i> Detalle del Torneo</h3>
      <button class="modal-close" onclick="cerrarModal('modalDetalle')">&times;</button>
    </div>
    <div class="modal-body" id="detalleBody" style="padding:24px;color:#475569;text-align:center;">
      <i class="fas fa-spinner fa-spin" style="font-size:32px;color:#3b82f6;"></i>
      <p style="margin-top:12px;">Cargando...</p>
    </div>
  </div>
</div>

<script>
var torneosData = <?php echo json_encode($torneos_json, JSON_UNESCAPED_UNICODE); ?>;
var accionPendiente = null;

function toggleChip(el, hiddenId) {
  el.classList.toggle('selected');
  var ids = [];
  el.closest('.chip-grid').querySelectorAll('.chip.selected').forEach(function(c) { ids.push(c.getAttribute('data-id')); });
  document.querySelector(hiddenId).value = ids.join(',');
}

function abrirModalCrear() {
  document.getElementById('formCrear').reset();
  document.querySelectorAll('#chipCrear .chip').forEach(function(c) { c.classList.remove('selected'); });
  document.getElementById('catCrear').value = '';
  abrirModal('modalCrear');
}

function abrirModalEditar(id) {
  var t = torneosData.find(function(x) { return x.id === id; });
  if (!t) return;
  document.getElementById('editId').value = t.id;
  document.getElementById('editGestion').value = t.gestion_id;
  document.getElementById('editNombre').value = t.nombre;
  document.getElementById('editTipo').value = t.tipo;
  document.getElementById('editEstado').value = t.estado;
  document.getElementById('editFechaInicio').value = t.fecha_inicio || '';
  document.getElementById('editFechaFin').value = t.fecha_fin || '';
  document.getElementById('editDescripcion').value = t.descripcion || '';
  document.querySelectorAll('#chipEditar .chip').forEach(function(c) {
    c.classList.toggle('selected', t.categorias.indexOf(parseInt(c.getAttribute('data-id'))) !== -1);
  });
  document.getElementById('catEditar').value = (t.categorias || []).join(',');
  abrirModal('modalEditar');
}

function confirmarAccion(id, accion) {
  accionPendiente = { id: id, accion: accion };
  var titulo, icono, mensaje, btnClase, btnTexto, iconoClase;
  if (accion === 'iniciar') {
    titulo = 'Iniciar torneo'; icono = '#22c55e'; iconoClase = 'fas fa-play-circle'; mensaje = '&iquest;Iniciar este torneo?'; btnClase = 'btn-success'; btnTexto = '<i class="fas fa-play"></i> Iniciar';
  } else if (accion === 'finalizar') {
    titulo = 'Finalizar torneo'; icono = '#3b82f6'; iconoClase = 'fas fa-flag-checkered'; mensaje = '&iquest;Finalizar este torneo?'; btnClase = 'btn-info'; btnTexto = '<i class="fas fa-flag-checkered"></i> Finalizar';
  } else {
    titulo = 'Eliminar torneo'; icono = '#ef4444'; iconoClase = 'fas fa-exclamation-triangle'; mensaje = '&iquest;Eliminar este torneo?'; btnClase = 'btn-danger'; btnTexto = '<i class="fas fa-trash"></i> Eliminar';
  }
  document.getElementById('confTitulo').innerHTML = '<i class="fas fa-' + (accion === 'eliminar' ? 'trash-alt' : accion === 'iniciar' ? 'play' : 'flag-checkered') + '" style="color:' + icono + ';"></i> ' + titulo;
  document.getElementById('confIcono').style.color = icono;
  document.getElementById('confIcono').className = iconoClase;
  document.getElementById('confMensaje').innerHTML = mensaje;
  document.getElementById('confBtn').className = 'btn ' + btnClase;
  document.getElementById('confBtn').innerHTML = btnTexto;
  abrirModal('modalConfirmar');
}

function ejecutarAccion() {
  if (!accionPendiente) return;
  var id = accionPendiente.id, acc = accionPendiente.accion, form = document.createElement('form');
  form.method = 'POST'; form.style.display = 'none';
  var i1 = document.createElement('input'); i1.type = 'hidden'; i1.name = 'action'; i1.value = acc === 'eliminar' ? 'eliminar' : 'cambiar_estado';
  var i2 = document.createElement('input'); i2.type = 'hidden'; i2.name = 'id'; i2.value = id;
  form.appendChild(i1); form.appendChild(i2);
  if (acc !== 'eliminar') {
    var i3 = document.createElement('input'); i3.type = 'hidden'; i3.name = 'estado'; i3.value = acc === 'iniciar' ? 'en_curso' : 'finalizado';
    form.appendChild(i3);
  }
  document.body.appendChild(form); form.submit();
}

function verDetalle(id) {
  var t = torneosData.find(function(x) { return x.id === id; });
  if (!t) return;
  var b = document.getElementById('detalleBody');
  var estadoLabel = { planificacion: 'Planificaci&oacute;n', en_curso: 'En curso', finalizado: 'Finalizado', cancelado: 'Cancelado' }[t.estado] || t.estado;
  var tipoLabel = { liga: 'Liga', copa: 'Copa', eliminatoria: 'Eliminatoria', mixto: 'Mixto' }[t.tipo] || t.tipo;
  var gestionNombre = '---';
  <?php foreach($gestiones as $g): ?>
  if (t.gestion_id === <?php echo $g['id']; ?>) gestionNombre = '<?php echo htmlspecialchars($g['nombre'], ENT_QUOTES, 'UTF-8'); ?>';
  <?php endforeach; ?>
  b.innerHTML = '<div style="text-align:left;">' +
    '<div style="background:linear-gradient(135deg,#f59e0b,#d97706);border-radius:14px;padding:20px;text-align:center;margin-bottom:20px;color:white;">' +
      '<i class="fas fa-trophy" style="font-size:36px;opacity:0.9;margin-bottom:8px;display:block;"></i>' +
      '<h3 style="margin:0;font-size:20px;">' + t.nombre + '</h3>' +
      '<span style="font-size:12px;opacity:0.85;">' + tipoLabel + ' &middot; ' + estadoLabel + '</span>' +
    '</div>' +
    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px;">' +
      '<div style="background:#f8fafc;border-radius:10px;padding:12px;"><div style="font-size:11px;color:#94a3b8;text-transform:uppercase;">Temporada</div><div style="font-weight:600;color:#0f172a;font-size:14px;">' + gestionNombre + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:12px;"><div style="font-size:11px;color:#94a3b8;text-transform:uppercase;">Tipo</div><div style="font-weight:600;color:#0f172a;font-size:14px;">' + tipoLabel + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:12px;"><div style="font-size:11px;color:#94a3b8;text-transform:uppercase;">Inicio</div><div style="font-weight:600;color:#0f172a;font-size:14px;">' + (t.fecha_inicio || '---') + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:12px;"><div style="font-size:11px;color:#94a3b8;text-transform:uppercase;">Fin</div><div style="font-weight:600;color:#0f172a;font-size:14px;">' + (t.fecha_fin || '---') + '</div></div>' +
    '</div>' +
    (t.categorias_nombres ? '<div style="background:#f8fafc;border-radius:10px;padding:12px;margin-bottom:16px;"><div style="font-size:11px;color:#94a3b8;text-transform:uppercase;margin-bottom:6px;">Categor&iacute;as participantes</div><div style="display:flex;flex-wrap:wrap;gap:4px;">' + t.categorias_nombres.split(', ').map(function(c) { return '<span style="display:inline-block;padding:3px 10px;border-radius:10px;font-size:12px;background:#1e3c72;color:white;font-weight:500;">' + c + '</span>'; }).join('') + '</div></div>' : '') +
    (t.descripcion ? '<div style="background:#f8fafc;border-radius:10px;padding:12px;margin-bottom:16px;"><div style="font-size:11px;color:#94a3b8;text-transform:uppercase;margin-bottom:4px;">Descripci&oacute;n</div><div style="color:#475569;font-size:13px;">' + t.descripcion + '</div></div>' : '') +
    '</div>';
  abrirModal('modalDetalle');
}

function abrirModal(id) {
  if (typeof openModal === 'function') openModal(id);
  else document.getElementById(id).classList.add('active');
}
function cerrarModal(id) {
  if (typeof closeModal === 'function') closeModal(id);
  else document.getElementById(id).classList.remove('active');
}
</script>
<?php include 'includes/footer.php'; ?>
