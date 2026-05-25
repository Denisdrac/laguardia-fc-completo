<?php
// FORZAR UTF-8 - SOLO LETRAS CORRECTAS
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();

// Verificar sesion de usuario
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$admin_name = $_SESSION['user_name'] ?? 'Administrador';

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    // Obtener noticias con autor
    $stmt = $pdo->query("SELECT n.*, u.nombre as autor_nombre FROM noticias n LEFT JOIN users u ON n.autor_id = u.id ORDER BY n.fecha_publicacion DESC");
    $noticias = $stmt->fetchAll();
    
    // Contar solicitudes pendientes para badge
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $noticias = array();
    $pendientes_count = 0;
}

// Procesar acciones del formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        // Crear o editar noticia
        if ($_POST['action'] === 'crear_noticia' || $_POST['action'] === 'editar_noticia') {
            $titulo = trim($_POST['titulo']);
            $contenido = trim($_POST['contenido']);
            $video_link = trim($_POST['video_link']);
            $video_embed_code = trim($_POST['video_embed_code'] ?? '');
            $categoria = $_POST['categoria'];
            $estado = $_POST['estado'];
            $imagen_actual = isset($_POST['imagen_actual']) ? $_POST['imagen_actual'] : '';
            
            // Validaciones basicas
            if (empty($titulo) || empty($contenido)) {
                throw new Exception("El titulo y contenido son obligatorios");
            }
            
            if (strlen($titulo) > 150) {
                throw new Exception("El titulo no debe superar los 150 caracteres");
            }
            
            // Manejo de imagen
            $imagen_nueva = $imagen_actual;
            if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
                $allowed_ext = array('jpg', 'jpeg', 'png', 'webp');
                $max_size = 2 * 1024 * 1024; // 2MB
                
                $ext = strtolower(pathinfo($_FILES['imagen']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed_ext)) {
                    throw new Exception("Solo se permiten imagenes JPG, PNG o WEBP");
                }
                if ($_FILES['imagen']['size'] > $max_size) {
                    throw new Exception("La imagen no debe superar los 2MB");
                }
                
                // Crear directorio si no existe
                $upload_dir = '../uploads/noticias/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Generar nombre unico para evitar duplicados
                $nombre_unico = 'noticia_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $ruta_destino = $upload_dir . $nombre_unico;
                
                if (move_uploaded_file($_FILES['imagen']['tmp_name'], $ruta_destino)) {
                    // Eliminar imagen anterior si existe
                    if (!empty($imagen_actual) && file_exists('../' . $imagen_actual)) {
                        unlink('../' . $imagen_actual);
                    }
                    $imagen_nueva = 'uploads/noticias/' . $nombre_unico;
                }
            }
            
            if ($_POST['action'] === 'crear_noticia') {
                // Verificar que no exista una noticia con el mismo titulo para evitar duplicados
                $check = $pdo->prepare("SELECT id FROM noticias WHERE titulo = ? AND creado_por = ?");
                $check->execute(array($titulo, $_SESSION['user_id']));
                if ($check->fetch()) {
                    throw new Exception("Ya existe una noticia con este titulo. Por favor usa un titulo diferente.");
                }
                
                $stmt = $pdo->prepare("INSERT INTO noticias (titulo, contenido, imagen, video_link, video_embed_code, categoria, estado, creado_por, fecha_publicacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute(array($titulo, $contenido, $imagen_nueva, $video_link, $video_embed_code, $categoria, $estado, $_SESSION['user_id']));
                $success_msg = "Noticia creada correctamente";
            } else {
                $id = (int)$_POST['noticia_id'];
                $stmt = $pdo->prepare("UPDATE noticias SET titulo = ?, contenido = ?, imagen = ?, video_link = ?, video_embed_code = ?, categoria = ?, estado = ? WHERE id = ?");
                $stmt->execute(array($titulo, $contenido, $imagen_nueva, $video_link, $video_embed_code, $categoria, $estado, $id));
                $success_msg = "Noticia actualizada correctamente";
            }
            
            // Redireccionar para evitar reenvio de formulario (Post/Redirect/Get)
            header('Location: noticias.php?success=' . urlencode($success_msg));
            exit;
            
        } elseif ($_POST['action'] === 'eliminar_noticia') {
            $id = (int)$_POST['noticia_id'];
            
            // Obtener imagen para eliminarla del servidor
            $stmt = $pdo->prepare("SELECT imagen FROM noticias WHERE id = ?");
            $stmt->execute(array($id));
            $not = $stmt->fetch();
            
            if ($not && !empty($not['imagen']) && file_exists('../' . $not['imagen'])) {
                unlink('../' . $not['imagen']);
            }
            
            $stmt = $pdo->prepare("DELETE FROM noticias WHERE id = ?");
            $stmt->execute(array($id));
            $success_msg = "Noticia eliminada correctamente";
            
            // Redireccionar para evitar reenvio
            header('Location: noticias.php?success=' . urlencode($success_msg));
            exit;
        }
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

// Mostrar mensajes de exito desde URL
if (isset($_GET['success'])) {
    $success_msg = htmlspecialchars($_GET['success']);
} elseif (!isset($success_msg)) {
    $success_msg = '';
}
if (!isset($error_msg)) {
    $error_msg = '';
}
?>
<?php
$page_title = 'Noticias';
$current_file = 'noticias';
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
        
        /* Tabs */
        .tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }
        .tab {
            padding: 10px 20px;
            border: 2px solid #e2e8f0;
            background: white;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
            font-size: 14px;
            color: #4a5568;
        }
        .tab:hover { border-color: #1e3c72; }
        .tab.active { background: #1e3c72; color: white; border-color: #1e3c72; }
        
        /* Card */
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
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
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
        .form-control, .form-select, textarea.form-control {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
        }
        .form-control:focus, .form-select:focus, textarea.form-control:focus {
            border-color: #1e3c72;
            outline: none;
        }
        textarea.form-control { min-height: 120px; resize: vertical; }
        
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
        .btn-danger { background: #e53e3e; color: white; }
        .btn-danger:hover { background: #c53030; transform: translateY(-2px); }
        .btn-sm { padding: 6px 12px; font-size: 12px; }
        
        /* Noticia Item */
        .noticia-item {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 12px;
            margin-bottom: 12px;
            border-left: 4px solid #1e3c72;
            transition: all 0.2s;
            flex-wrap: wrap;
        }
        .noticia-item:hover {
            background: #f1f5f9;
            transform: translateX(4px);
        }
        .noticia-img {
            width: 80px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
            background: #e2e8f0;
            flex-shrink: 0;
        }
        .noticia-info { flex: 1; min-width: 200px; }
        .noticia-info h4 { font-size: 15px; margin-bottom: 4px; color: #1a202c; }
        .noticia-info p { font-size: 13px; color: #718096; }
        .noticia-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        
        .preview-container {
            margin-top: 12px;
            display: none;
        }
        .preview-img {
            max-width: 100%;
            max-height: 200px;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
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
            .noticia-item { flex-direction: column; align-items: flex-start; }
            .noticia-actions { width: 100%; justify-content: flex-end; }
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-newspaper"></i> Gestion de Noticias</h2>
            <p class="page-subtitle">Crea, edita y administra las noticias del club</p>
        </div>

        <?php if(!empty($success_msg)): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>
        
        <?php if(!empty($error_msg)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>

        <div class="tabs">
            <button class="tab active" onclick="mostrarTab('crear')">Crear Noticia</button>
            <button class="tab" onclick="mostrarTab('lista')">Lista de Noticias</button>
        </div>

        <div id="tab-crear" class="card">
            <h3><i class="fas fa-plus-circle"></i> <span id="form-titulo">Nueva Noticia</span></h3>
            <form method="POST" enctype="multipart/form-data" id="noticiaForm">
                <input type="hidden" name="action" value="crear_noticia" id="form-action">
                <input type="hidden" name="noticia_id" id="noticia-id" value="">
                <input type="hidden" name="imagen_actual" id="imagen-actual" value="">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Titulo <span style="color:#e53e3e;">*</span></label>
                        <input type="text" name="titulo" id="titulo" class="form-control" required placeholder="Ej: Gran victoria en el torneo local" maxlength="150">
                        <div style="font-size:11px; color:#718096; margin-top:4px;">Maximo 150 caracteres</div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Categoria</label>
                        <select name="categoria" class="form-select">
                            <option value="resultados">Resultados</option>
                            <option value="convocatorias">Convocatorias</option>
                            <option value="institucional">Institucional</option>
                            <option value="videos">Videos Destacados</option>
                            <option value="general">General</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Contenido <span style="color:#e53e3e;">*</span></label>
                    <textarea name="contenido" class="form-control" required placeholder="Escribe el contenido de la noticia aqui..." rows="6"></textarea>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Imagen Destacada</label>
                        <input type="file" name="imagen" id="imagen" class="form-control" accept="image/jpeg,image/png,image/webp" onchange="previewImage(this)">
                        <div style="font-size:12px; color:#718096; margin-top:4px;">Max 2MB. JPG, PNG o WEBP</div>
                        <div class="preview-container" id="previewContainer">
                            <img src="" class="preview-img" id="previewImg" alt="Vista previa">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Enlace de Video (YouTube/Facebook)</label>
                        <input type="url" name="video_link" class="form-control" placeholder="https://www.youtube.com/watch?v=...">
                        <div style="font-size:12px; color:#718096; margin-top:4px;">El video se incrustara automaticamente</div>
                    </div>
                </div>
                
                <!-- NUEVO CAMPO: CODIGO EMBED DE VIDEO -->
                <div class="form-group">
                    <label class="form-label">Codigo Embed de Video (Opcional)</label>
                    <textarea name="video_embed_code" class="form-control" rows="4" placeholder="Pega aqui el codigo embed que te da Facebook, YouTube o TikTok. Ejemplo: &lt;iframe src='...'&gt;&lt;/iframe&gt;"></textarea>
                    <small style="color:#718096; display:block; margin-top:6px;">
                        <i class="fas fa-info-circle"></i> Si llenas este campo, se usara este codigo en lugar del enlace de video. Copia y pega el codigo que te dan las plataformas.
                    </small>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Estado</label>
                    <select name="estado" class="form-select">
                        <option value="activo">Publicar Ahora</option>
                        <option value="borrador">Guardar como Borrador</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary" id="submitBtn">
                    <i class="fas fa-save"></i> Guardar Noticia
                </button>
                <button type="button" class="btn" style="background:#e2e8f0; color:#333; margin-left:10px;" onclick="resetForm()">
                    Cancelar
                </button>
            </form>
        </div>

        <div id="tab-lista" class="card hidden">
            <h3><i class="fas fa-list"></i> Noticias Existentes</h3>
            <?php if(empty($noticias)): ?>
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <p>No hay noticias registradas</p>
            </div>
            <?php else: ?>
                <?php foreach($noticias as $n): ?>
                <div class="noticia-item">
                    <img src="<?php echo !empty($n['imagen']) ? '../'.$n['imagen'] : ''; ?>" class="noticia-img" alt="" onerror="this.style.display='none'">
                    <div class="noticia-info">
                        <h4><?php echo htmlspecialchars($n['titulo'], ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p>
                            <?php echo htmlspecialchars($n['categoria'], ENT_QUOTES, 'UTF-8'); ?> | 
                            <?php echo date('d/m/Y', strtotime($n['fecha_publicacion'])); ?> | 
                            <?php echo htmlspecialchars($n['estado'] === 'activo' ? 'Publicado' : 'Borrador', ENT_QUOTES, 'UTF-8'); ?>
                            <?php if(!empty($n['video_embed_code'])): ?>
                            | <span style="color:#38a169;"><i class="fas fa-video"></i> Embed</span>
                            <?php elseif(!empty($n['video_link'])): ?>
                            | <span style="color:#f59e0b;"><i class="fas fa-link"></i> Video</span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="noticia-actions">
                        <button class="btn btn-primary btn-sm" onclick="editarNoticia(<?php echo $n['id']; ?>, '<?php echo addslashes($n['titulo']); ?>', '<?php echo addslashes($n['contenido']); ?>', '<?php echo addslashes($n['video_link'] ?? ''); ?>', '<?php echo addslashes($n['video_embed_code'] ?? ''); ?>', '<?php echo $n['categoria']; ?>', '<?php echo $n['estado']; ?>', '<?php echo addslashes($n['imagen'] ?? ''); ?>')">
                            <i class="fas fa-edit"></i>
                        </button>
                        <form method="POST" style="display:inline;" id="formEliminar_<?php echo $n['id']; ?>">
                            <input type="hidden" name="action" value="eliminar_noticia">
                            <input type="hidden" name="noticia_id" value="<?php echo $n['id']; ?>">
                            <button type="button" class="btn btn-danger btn-sm" onclick="confirmarEliminarNoticia(<?php echo $n['id']; ?>)">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    
<!-- Modal Confirmar -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3><i class="fas fa-trash-alt" style="color:#ef4444;"></i> Eliminar noticia</h3>
      <button class="modal-close" onclick="closeModal('modalConfirmar')">&times;</button>
    </div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i class="fas fa-exclamation-triangle" style="font-size:48px;color:#ef4444;margin-bottom:15px;display:block;"></i>
      <p style="color:#475569;margin-bottom:24px;font-size:15px;">¿Estás seguro de eliminar esta noticia? Esta acción no se puede deshacer.</p>
      <div style="display:flex;gap:10px;justify-content:center;">
        <button class="btn btn-outline" onclick="closeModal('modalConfirmar')">Cancelar</button>
        <button class="btn btn-danger" onclick="ejecutarEliminarNoticia()"><i class="fas fa-trash"></i> Eliminar</button>
      </div>
    </div>
  </div>
</div>
<script>
var noticiaEliminarId = null;
function confirmarEliminarNoticia(id) { noticiaEliminarId = id; openModal('modalConfirmar'); }
function ejecutarEliminarNoticia() { if (noticiaEliminarId) document.getElementById('formEliminar_' + noticiaEliminarId).submit(); }
function mostrarTab(tab) {
  document.querySelectorAll('.tab').forEach(function(b) { b.classList.remove('active'); });
  document.querySelectorAll('.card, .tab-content').forEach(function(c) { c.classList.add('hidden'); });
  document.getElementById('tab-' + tab).classList.remove('hidden');
  event.currentTarget.classList.add('active');
}
function resetForm() {
  document.getElementById('form-action').value = 'crear_noticia';
  document.getElementById('noticia-id').value = '';
  document.getElementById('form-titulo').textContent = 'Nueva Noticia';
  document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Guardar Noticia';
  document.getElementById('noticiaForm').reset();
  mostrarTab('crear');
}
function editarNoticia(id, titulo, contenido, videoLink, videoEmbed, categoria, estado, imagen) {
  document.getElementById('form-action').value = 'editar_noticia';
  document.getElementById('noticia-id').value = id;
  document.getElementById('form-titulo').textContent = 'Editar Noticia';
  document.getElementById('submitBtn').innerHTML = '<i class="fas fa-pen"></i> Actualizar Noticia';
  document.getElementById('titulo').value = titulo;
  var cont = document.getElementById('contenido');
  if (cont) cont.value = contenido;
  var vl = document.getElementById('video_link');
  if (vl) vl.value = videoLink;
  var ve = document.getElementById('video_embed');
  if (ve) ve.value = videoEmbed;
  var cat = document.getElementById('categoria');
  if (cat) cat.value = categoria;
  var est = document.getElementById('estado');
  if (est) est.value = estado;
  document.getElementById('imagen-actual').value = imagen;
  mostrarTab('crear');
}
</script>
<?php include 'includes/footer.php'; ?>
