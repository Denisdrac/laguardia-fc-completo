<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");

    $success_msg = '';
    $error_msg = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $nombre = trim($_POST['nombre']);
        $apellido = trim($_POST['apellido']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];
        $telefono = trim($_POST['telefono']);
        $genero = $_POST['genero'];
        $fecha_nacimiento = $_POST['fecha_nacimiento'];
        $posicion = $_POST['posicion'];
        $numero_camiseta = trim($_POST['numero_camiseta']);
        $altura = $_POST['altura'];
        $peso = $_POST['peso'];
        $pie_preferido = $_POST['pie_preferido'];
        $id_comet = trim($_POST['id_comet'] ?? '');
        $pais_nacimiento = trim($_POST['pais_nacimiento'] ?? '');
        $categorias = isset($_POST['categorias']) && $_POST['categorias'] !== '' ? explode(',', $_POST['categorias']) : [];

        if (empty($nombre) || empty($apellido) || empty($email) || empty($password)) {
            $error_msg = "Completa nombre, apellido, email y contrase&ntilde;a.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_msg = "Email inv&aacute;lido.";
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) throw new Exception("El email ya est&aacute; registrado.");

                $pdo->beginTransaction();

                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (club_id, email, password, role, nombre, apellido, telefono, genero, fecha_nacimiento, activo) VALUES (1, ?, ?, 'player', ?, ?, ?, ?, ?, 1)");
                $stmt->execute([$email, $password_hash, $nombre, $apellido, $telefono, $genero, $fecha_nacimiento]);
                $user_id = $pdo->lastInsertId();

                /* Foto upload */
                $foto_path = null;
                if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                    $allowed = ['jpg','jpeg','png','webp'];
                    if (in_array($ext, $allowed)) {
                        $foto_path = 'uploads/players/' . $user_id . '.' . $ext;
                        move_uploaded_file($_FILES['foto']['tmp_name'], '../' . $foto_path);
                    }
                }

                $stmt = $pdo->prepare("INSERT INTO jugadores (user_id, nombre, apellido, email, fecha_nacimiento, tipo, posiciones, numero_camiseta, altura, peso, pie_preferido, id_comet, pais_nacimiento, foto, estado) VALUES (?, ?, ?, ?, ?, 'ACF', ?, ?, ?, ?, ?, ?, ?, ?, 'activo')");
                $stmt->execute([$user_id, $nombre, $apellido, $email, $fecha_nacimiento, $posicion, $numero_camiseta ?: null, $altura ?: null, $peso ?: null, $pie_preferido, $id_comet ?: null, $pais_nacimiento ?: null, $foto_path]);
                $player_id = $pdo->lastInsertId();

                if (!empty($categorias)) {
                    $stmt_cat = $pdo->prepare("INSERT INTO jugador_categorias (jugador_id, categoria_id, tipo_asignacion, fecha_asignacion) VALUES (?, ?, 'base', NOW())");
                    foreach ($categorias as $cat_id) {
                        $stmt_cat->execute([$player_id, (int)$cat_id]);
                    }
                }

                $pdo->commit();
                $success_msg = "Jugador registrado con &eacute;xito.";

            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error_msg = "Error: " . $e->getMessage();
            }
        }
    }

    $categorias_lista = $pdo->query("SELECT * FROM categorias WHERE activa=1 ORDER BY nombre ASC")->fetchAll();
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
} catch (Exception $e) {
    $error_msg = "Error de conexi&oacute;n: " . $e->getMessage();
    $categorias_lista = [];
    $pendientes_count = 0;
}
?>
<?php
$page_title = 'Agregar Jugador';
$current_file = 'agregar_jugador';
include 'includes/header.php';
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap');

/* ─── HERO ─── */
.hero-section {
  position:relative;
  background:linear-gradient(135deg,#0f172a 0%,#1e293b 50%,#1e3c72 100%);
  border-radius:24px;
  padding:36px 40px;
  margin-bottom:36px;
  overflow:hidden;
  box-shadow:0 20px 60px rgba(15,23,42,0.4), inset 0 1px 0 rgba(255,255,255,0.08);
}
.hero-section::before {
  content:''; position:absolute; inset:0;
  background:radial-gradient(ellipse 600px 300px at 20% 30%, rgba(34,197,94,0.15) 0%, transparent 70%),
             radial-gradient(ellipse 400px 400px at 80% 70%, rgba(59,130,246,0.1) 0%, transparent 70%);
  pointer-events:none;
}
.hero-section::after {
  content:''; position:absolute; top:-50%; right:-10%;
  width:500px; height:500px;
  background:radial-gradient(circle,rgba(34,197,94,0.06) 0%,transparent 70%);
  border-radius:50%; pointer-events:none;
}
.hero-content { position:relative; z-index:1; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; }
.hero-left { display:flex; align-items:center; gap:20px; }
.hero-badge {
  width:60px; height:60px; border-radius:18px;
  background:linear-gradient(135deg,#22c55e,#059669);
  display:flex; align-items:center; justify-content:center;
  font-size:28px; color:white;
  box-shadow:0 12px 35px rgba(34,197,94,0.4);
  position:relative;
}
.hero-badge::after {
  content:''; position:absolute; inset:-3px; border-radius:21px;
  background:linear-gradient(135deg,rgba(34,197,94,0.3),transparent);
  z-index:-1;
}
.hero-text h1 {
  font-size:28px; font-weight:800; color:white; margin:0 0 4px;
  letter-spacing:-0.5px; text-shadow:0 2px 20px rgba(0,0,0,0.3);
}
.hero-text p {
  color:rgba(255,255,255,0.7); font-size:14px; margin:0;
  font-weight:400; letter-spacing:0.2px;
}

/* ─── ALERTS ─── */
.alert {
  padding:16px 20px; border-radius:14px; margin-bottom:24px;
  font-weight:600; display:flex; align-items:center; gap:12px;
  font-size:14px; animation:slideDown 0.3s ease;
}
@keyframes slideDown { from{opacity:0;transform:translateY(-10px)} to{opacity:1;transform:translateY(0)} }
.alert-success {
  background:linear-gradient(135deg,#f0fdf4,#dcfce7); color:#166534;
  border:1px solid #bbf7d0; box-shadow:0 4px 15px rgba(34,197,94,0.15);
}
.alert-danger {
  background:linear-gradient(135deg,#fef2f2,#fee2e2); color:#991b1b;
  border:1px solid #fecaca; box-shadow:0 4px 15px rgba(239,68,68,0.15);
}

/* ─── 3D CARDS ─── */
.form-card {
  background:rgba(255,255,255,0.97);
  border-radius:20px;
  overflow:hidden;
  margin-bottom:24px;
  box-shadow:
    0 1px 3px rgba(0,0,0,0.04),
    0 8px 32px rgba(0,0,0,0.06),
    0 20px 60px rgba(0,0,0,0.04);
  transition:all 0.4s cubic-bezier(0.4,0,0.2,1);
  border:1px solid rgba(226,232,240,0.7);
  position:relative;
}
.form-card::before {
  content:''; position:absolute; top:0; left:0; right:0; height:4px;
  background:linear-gradient(90deg,#22c55e,#10b981,#059669);
  opacity:0.8;
}
.form-card:hover {
  box-shadow:
    0 1px 3px rgba(0,0,0,0.04),
    0 12px 48px rgba(0,0,0,0.08),
    0 30px 80px rgba(0,0,0,0.06);
  transform:translateY(-2px);
}
.form-card-header {
  padding:22px 28px 18px;
  background:linear-gradient(135deg,#f8fafc,#ffffff);
  border-bottom:1px solid #f1f5f9;
  display:flex; align-items:center; gap:10px;
}
.form-card-header .header-dot {
  width:10px; height:10px; border-radius:50%;
  flex-shrink:0;
}
.form-card-header h3 {
  font-size:15px; font-weight:700; color:#0f172a; margin:0;
  letter-spacing:-0.2px;
}
.form-card-body { padding:28px; }

/* ─── FORM GRID ─── */
.form-grid-3 { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:18px; }
.form-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:18px; }
.form-group { margin-bottom:6px; }
.form-group.full { grid-column:1/-1; }

.form-label {
  display:block; font-weight:600; margin-bottom:6px;
  font-size:12px; color:#475569; text-transform:uppercase;
  letter-spacing:0.5px;
}
.form-control, .form-select {
  width:100%; padding:11px 14px;
  border:2px solid #e2e8f0;
  border-radius:12px;
  font-size:14px; font-family:'Inter',system-ui,sans-serif;
  box-sizing:border-box;
  transition:all 0.25s ease;
  background:#fafbfc;
  color:#0f172a;
}
.form-control:hover, .form-select:hover { border-color:#cbd5e1; background:white; }
.form-control:focus, .form-select:focus {
  border-color:#22c55e; outline:none;
  background:white; box-shadow:0 0 0 4px rgba(34,197,94,0.1);
}
.form-control::placeholder { color:#94a3b8; font-size:13px; }
.form-select { appearance:none; background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2364748b' d='M6 8L1 3h10z'/%3E%3C/svg%3E"); background-repeat:no-repeat; background-position:right 12px center; padding-right:36px; }

/* ─── CHIPS ─── */
.chip-grid { display:flex; flex-wrap:wrap; gap:8px; margin-top:8px; }
.chip {
  display:inline-flex; align-items:center; gap:6px;
  padding:7px 16px; border:2px solid #e2e8f0; border-radius:20px;
  font-size:13px; font-weight:500; cursor:pointer;
  transition:all 0.25s cubic-bezier(0.4,0,0.2,1);
  user-select:none; background:white; color:#475569;
}
.chip:hover { border-color:#22c55e; color:#166534; transform:translateY(-1px); }
.chip.selected {
  background:linear-gradient(135deg,#22c55e,#16a34a);
  color:white; border-color:#22c55e;
  box-shadow:0 4px 15px rgba(34,197,94,0.3);
}
.chip.selected:hover { transform:translateY(-2px); box-shadow:0 6px 20px rgba(34,197,94,0.4); }

/* ─── PHOTO UPLOAD ─── */
.photo-upload-wrap {
  display:flex; align-items:center; gap:28px; flex-wrap:wrap;
  padding:8px 0;
}
.photo-preview {
  width:110px; height:110px; border-radius:20px;
  background:linear-gradient(135deg,#f8fafc,#f1f5f9);
  display:flex; align-items:center; justify-content:center;
  font-size:40px; color:#94a3b8;
  overflow:hidden; border:3px dashed #e2e8f0;
  flex-shrink:0; transition:all 0.3s;
  box-shadow:inset 0 2px 8px rgba(0,0,0,0.04);
}
.photo-preview.has-image { border-style:solid; border-color:#22c55e; box-shadow:0 4px 20px rgba(34,197,94,0.2); }
.photo-preview img { width:100%; height:100%; object-fit:cover; border-radius:17px; }
.photo-upload-btn label {
  display:inline-flex; align-items:center; gap:10px;
  padding:12px 24px; border-radius:14px; font-weight:600; font-size:14px;
  cursor:pointer; transition:all 0.3s;
  background:linear-gradient(135deg,#f8fafc,white);
  border:2px solid #e2e8f0; color:#475569;
}
.photo-upload-btn label:hover {
  border-color:#22c55e; color:#166534;
  transform:translateY(-2px); box-shadow:0 8px 25px rgba(34,197,94,0.15);
}
.photo-upload-btn label i { font-size:18px; color:#22c55e; }
.photo-upload-btn input { display:none; }
.photo-hint { font-size:12px; color:#94a3b8; margin:6px 0 0 0; letter-spacing:0.2px; }

/* ─── BUTTONS ─── */
.btn {
  padding:11px 24px; border:none; border-radius:14px;
  font-weight:600; cursor:pointer; display:inline-flex;
  align-items:center; gap:10px;
  transition:all 0.3s cubic-bezier(0.4,0,0.2,1);
  text-decoration:none; font-size:14px; font-family:'Inter',system-ui,sans-serif;
}
.btn:active { transform:scale(0.97); }
.btn-primary {
  background:linear-gradient(135deg,#1e3c72,#2a5298); color:white;
  box-shadow:0 4px 15px rgba(30,60,114,0.3);
}
.btn-primary:hover { transform:translateY(-2px); box-shadow:0 8px 30px rgba(30,60,114,0.4); }
.btn-green {
  background:linear-gradient(135deg,#22c55e,#16a34a); color:white;
  box-shadow:0 4px 15px rgba(34,197,94,0.35);
  position:relative; overflow:hidden;
}
.btn-green::before {
  content:''; position:absolute; inset:0;
  background:linear-gradient(135deg,transparent 30%,rgba(255,255,255,0.1) 100%);
  pointer-events:none;
}
.btn-green:hover { transform:translateY(-3px); box-shadow:0 12px 35px rgba(34,197,94,0.45); }
.btn-outline {
  background:transparent; color:#64748b;
  border:2px solid #e2e8f0;
}
.btn-outline:hover { background:#f8fafc; border-color:#94a3b8; transform:translateY(-2px); }
.btn-lg { padding:14px 32px; font-size:15px; border-radius:16px; }

/* ─── FOOTER ─── */
.form-footer {
  display:flex; gap:14px; justify-content:flex-end;
  align-items:center; padding:24px 0 0; margin-top:4px;
}

/* ─── RESPONSIVE ─── */
@media(max-width:768px) {
  .hero-section { padding:24px 20px; }
  .hero-left { flex-direction:column; align-items:flex-start; gap:12px; }
  .hero-text h1 { font-size:22px; }
  .form-grid-3 { grid-template-columns:1fr; }
  .form-grid-2 { grid-template-columns:1fr; }
  .photo-upload-wrap { flex-direction:column; align-items:center; text-align:center; }
  .form-card-body { padding:20px; }
}
</style>

<!-- HERO -->
<div class="hero-section">
  <div class="hero-content">
    <div class="hero-left">
      <div class="hero-badge"><i class="fas fa-user-plus"></i></div>
      <div class="hero-text">
        <h1>Agregar Jugador</h1>
        <p><i class="fas fa-shield-halved" style="margin-right:6px;opacity:0.6;"></i>Registra un nuevo talento en La Guardia FC</p>
      </div>
    </div>
    <a href="jugadores.php" class="btn btn-outline" style="background:rgba(255,255,255,0.06);border-color:rgba(255,255,255,0.15);color:rgba(255,255,255,0.85);">
      <i class="fas fa-arrow-left"></i> Volver a Jugadores
    </a>
  </div>
</div>

<?php if($success_msg): ?>
<div class="alert alert-success"><i class="fas fa-check-circle" style="font-size:18px;"></i> <?php echo $success_msg; ?></div>
<?php endif; ?>
<?php if($error_msg): ?>
<div class="alert alert-danger"><i class="fas fa-exclamation-circle" style="font-size:18px;"></i> <?php echo $error_msg; ?></div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data">

<!-- Card 1: Datos Personales -->
<div class="form-card">
  <div class="form-card-header">
    <div class="header-dot" style="background:linear-gradient(135deg,#22c55e,#059669);"></div>
    <h3><i class="fas fa-user" style="color:#22c55e;font-size:15px;"></i> Datos Personales</h3>
  </div>
  <div class="form-card-body">
    <div class="form-grid-3">
      <div class="form-group">
        <label class="form-label"><i class="fas fa-tag" style="width:14px;opacity:0.5;"></i> Nombre</label>
        <input type="text" name="nombre" class="form-control" placeholder="Nombre del jugador" required>
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-tag" style="width:14px;opacity:0.5;"></i> Apellido</label>
        <input type="text" name="apellido" class="form-control" placeholder="Apellido del jugador" required>
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-envelope" style="width:14px;opacity:0.5;"></i> Email</label>
        <input type="email" name="email" class="form-control" placeholder="ejemplo@correo.com" required>
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-lock" style="width:14px;opacity:0.5;"></i> Contrase&ntilde;a</label>
        <input type="password" name="password" class="form-control" placeholder="M&iacute;nimo 6 caracteres" required>
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-phone" style="width:14px;opacity:0.5;"></i> Tel&eacute;fono</label>
        <input type="text" name="telefono" class="form-control" placeholder="+56 9 XXXX XXXX">
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-venus-mars" style="width:14px;opacity:0.5;"></i> G&eacute;nero</label>
        <select name="genero" class="form-select">
          <option value="M">Masculino</option>
          <option value="F">Femenino</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-cake-candles" style="width:14px;opacity:0.5;"></i> Fecha de Nacimiento</label>
        <input type="date" name="fecha_nacimiento" id="fechaNacimiento" class="form-control" onchange="autoCategoria(this)" required>
      </div>
    </div>
  </div>
</div>

<!-- Card 2: Informacion Deportiva -->
<div class="form-card">
  <div class="form-card-header">
    <div class="header-dot" style="background:linear-gradient(135deg,#f59e0b,#d97706);"></div>
    <h3><i class="fas fa-futbol" style="color:#f59e0b;font-size:15px;"></i> Informaci&oacute;n Deportiva</h3>
  </div>
  <div class="form-card-body">
    <div class="form-grid-3">
      <div class="form-group">
        <label class="form-label"><i class="fas fa-people-arrows" style="width:14px;opacity:0.5;"></i> Posici&oacute;n</label>
        <select name="posicion" class="form-select">
          <option value="">Seleccionar...</option>
          <option value="Arquero">Arquero</option>
          <option value="Defensa Central">Defensa Central</option>
          <option value="Lateral Derecho">Lateral Derecho</option>
          <option value="Lateral Izquierdo">Lateral Izquierdo</option>
          <option value="Medio Defensivo">Medio Defensivo</option>
          <option value="Medio Centro">Medio Centro</option>
          <option value="Medio Ofensivo">Medio Ofensivo</option>
          <option value="Extremo Derecho">Extremo Derecho</option>
          <option value="Extremo Izquierdo">Extremo Izquierdo</option>
          <option value="Delantero Centro">Delantero Centro</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-hashtag" style="width:14px;opacity:0.5;"></i> N&uacute;mero Camiseta</label>
        <input type="number" name="numero_camiseta" class="form-control" placeholder="Ej: 10" min="1" max="99">
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-ruler-vertical" style="width:14px;opacity:0.5;"></i> Altura (m)</label>
        <input type="number" name="altura" class="form-control" placeholder="Ej: 1.75" step="0.01" min="0.5" max="2.5">
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-weight-scale" style="width:14px;opacity:0.5;"></i> Peso (kg)</label>
        <input type="number" name="peso" class="form-control" placeholder="Ej: 70" step="0.1" min="10" max="200">
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-shoe-prints" style="width:14px;opacity:0.5;"></i> Pierna Preferida</label>
        <select name="pie_preferido" class="form-select">
          <option value="derecho">Derecha</option>
          <option value="izquierdo">Izquierda</option>
          <option value="ambos">Ambos</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-id-card" style="width:14px;opacity:0.5;"></i> ID COMET</label>
        <input type="text" name="id_comet" class="form-control" placeholder="Ej: 8407138">
      </div>
      <div class="form-group">
        <label class="form-label"><i class="fas fa-globe" style="width:14px;opacity:0.5;"></i> Pa&iacute;s de Nacimiento</label>
        <input type="text" name="pais_nacimiento" class="form-control" placeholder="Ej: Bolivia" value="BOLIVIA">
      </div>
    </div>
    <div class="form-group full" style="margin-top:8px;">
      <label class="form-label"><i class="fas fa-layer-group" style="width:14px;opacity:0.5;"></i> Categor&iacute;as</label>
      <div class="chip-grid" id="chipCategorias">
        <?php foreach($categorias_lista as $c): ?>
        <div class="chip" data-id="<?php echo $c['id']; ?>" data-edadmin="<?php echo $c['edad_min']; ?>" data-edadmax="<?php echo $c['edad_max']; ?>" onclick="toggleChip(this)"><?php echo htmlspecialchars($c['nombre'], ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endforeach; ?>
      </div>
      <input type="hidden" id="catHidden" name="categorias" value="">
      <small style="color:#94a3b8;font-size:12px;display:block;margin-top:6px;"><i class="fas fa-hand-pointer"></i> Toca para seleccionar categor&iacute;as</small>
    </div>
  </div>
</div>

<!-- Card 3: Foto -->
<div class="form-card">
  <div class="form-card-header">
    <div class="header-dot" style="background:linear-gradient(135deg,#3b82f6,#2563eb);"></div>
    <h3><i class="fas fa-camera" style="color:#3b82f6;font-size:15px;"></i> Foto de Perfil</h3>
  </div>
  <div class="form-card-body">
    <div class="photo-upload-wrap">
      <div class="photo-preview" id="preview"><i class="fas fa-user"></i></div>
      <div>
        <div class="photo-upload-btn">
          <label><i class="fas fa-cloud-upload-alt"></i> Seleccionar Foto
            <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" onchange="previewFoto(this)">
          </label>
        </div>
        <p class="photo-hint"><i class="fas fa-info-circle"></i> JPG, PNG o WEBP &middot; M&aacute;x 2MB</p>
      </div>
    </div>
  </div>
</div>

<!-- Footer -->
<div class="form-footer">
  <a href="jugadores.php" class="btn btn-outline"><i class="fas fa-times"></i> Cancelar</a>
  <button type="submit" class="btn btn-green btn-lg"><i class="fas fa-save"></i> Registrar Jugador</button>
</div>
</form>

<script>
function toggleChip(el) {
  el.classList.toggle('selected');
  actualizarHidden();
}
function actualizarHidden() {
  var ids = [];
  document.querySelectorAll('#chipCategorias .chip.selected').forEach(function(c) { ids.push(c.getAttribute('data-id')); });
  document.getElementById('catHidden').value = ids.join(',');
}
function autoCategoria(input) {
  if (!input.value) return;
  var partes = input.value.split('-');
  var nac = new Date(parseInt(partes[0]), parseInt(partes[1])-1, parseInt(partes[2]));
  var hoy = new Date();
  var edad = hoy.getFullYear() - nac.getFullYear();
  var m = hoy.getMonth() - nac.getMonth();
  if (m < 0 || (m === 0 && hoy.getDate() < nac.getDate())) edad--;
  document.querySelectorAll('#chipCategorias .chip').forEach(function(c) {
    var min = parseInt(c.getAttribute('data-edadmin'));
    var max = parseInt(c.getAttribute('data-edadmax'));
    c.classList.toggle('selected', edad >= min && edad <= max);
  });
  actualizarHidden();
}
function previewFoto(input) {
  var preview = document.getElementById('preview');
  if (input.files && input.files[0]) {
    var reader = new FileReader();
    reader.onload = function(e) {
      preview.innerHTML = '<img src="' + e.target.result + '" alt="Foto">';
      preview.classList.add('has-image');
    };
    reader.readAsDataURL(input.files[0]);
  }
}
</script>
<?php include 'includes/footer.php'; ?>
