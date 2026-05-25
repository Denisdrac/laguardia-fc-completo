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

$coach_name = $_SESSION['user_name'] ?? 'Administrador';

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    // Contar solicitudes pendientes para badge
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
    
    // ACCIONES PRODUCTOS
    if (isset($_POST['action_prod'])) {
        if ($_POST['action_prod'] === 'guardar') {
            $nombre = trim($_POST['nombre']);
            $descripcion = trim($_POST['descripcion']);
            $categoria = $_POST['categoria'];
            $precio = floatval($_POST['precio']);
            $precio_oferta = !empty($_POST['precio_oferta']) ? floatval($_POST['precio_oferta']) : null;
            $destacado = isset($_POST['destacado']) ? 1 : 0;
            
            $imagen = '';
            if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/productos/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                $ext = pathinfo($_FILES['imagen']['name'], PATHINFO_EXTENSION);
                $nombre_unico = 'prod_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                move_uploaded_file($_FILES['imagen']['tmp_name'], $upload_dir . $nombre_unico);
                $imagen = 'uploads/productos/' . $nombre_unico;
            }
            
            $stmt = $pdo->prepare("INSERT INTO productos (nombre, descripcion, categoria, precio, precio_oferta, imagen_principal, destacado) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute(array($nombre, $descripcion, $categoria, $precio, $precio_oferta, $imagen, $destacado));
            $msg = "Producto guardado correctamente";
        }
    }
    
    // ACCIONES CARRUSEL (PROMOCIONES)
    if (isset($_POST['action_promo'])) {
        if ($_POST['action_promo'] === 'subir_banner') {
            if (isset($_FILES['banner_img']) && $_FILES['banner_img']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/productos/';
                $ext = pathinfo($_FILES['banner_img']['name'], PATHINFO_EXTENSION);
                $nombre_unico = 'banner_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                move_uploaded_file($_FILES['banner_img']['tmp_name'], $upload_dir . $nombre_unico);
                
                $stmt = $pdo->prepare("INSERT INTO promociones (imagen, titulo, texto) VALUES (?, ?, ?)");
                $stmt->execute(array('uploads/productos/' . $nombre_unico, $_POST['titulo'], $_POST['texto']));
                $msg = "Banner del carrusel agregado";
            }
        }
        if ($_POST['action_promo'] === 'eliminar_banner') {
            $stmt = $pdo->prepare("DELETE FROM promociones WHERE id = ?");
            $stmt->execute(array($_POST['promo_id']));
            $msg = "Banner eliminado";
        }
    }
    
    $productos = $pdo->query("SELECT * FROM productos ORDER BY id DESC")->fetchAll();
    $promos = $pdo->query("SELECT * FROM promociones ORDER BY id DESC")->fetchAll();
    
} catch(Exception $e) {
    $error = "Error: " . $e->getMessage();
    $productos = array();
    $promos = array();
    $pendientes_count = 0;
}
?>
<?php
$page_title = 'Tienda';
$current_file = 'productos';
include 'includes/header.php';
?>
<style>

        
        

        
        .page-header {
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .page-title {
            font-size: 28px;
            color: white;
            font-weight: 700;
        }
        .btn-back {
            background: white;
            color: #1e3c72;
            padding: 10px 20px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-back:hover { background: #f7fafc; transform: translateY(-2px); }
        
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
            gap: 10px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }
        .tab-btn {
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
        .tab-btn:hover { border-color: #1e3c72; }
        .tab-btn.active { background: #1e3c72; color: white; border-color: #1e3c72; }
        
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
        textarea.form-control { min-height: 80px; resize: vertical; }
        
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
        
        /* Product Grid */
        .grid-prod {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
        }
        .prod-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 15px;
            border-radius: 12px;
            transition: all 0.2s;
        }
        .prod-item:hover {
            border-color: #1e3c72;
            transform: translateY(-2px);
        }
        .prod-item img {
            width: 100%;
            height: 120px;
            object-fit: cover;
            border-radius: 8px;
            background: #e2e8f0;
        }
        .prod-item h4 {
            margin: 10px 0 5px;
            font-size: 14px;
            color: #1a202c;
        }
        .prod-item p {
            color: #718096;
            font-size: 13px;
            margin: 0;
        }
        .prod-price {
            font-weight: 700;
            color: #1e3c72;
            font-size: 16px;
        }
        
        /* Promo Items */
        .promo-item {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 12px;
            padding: 12px;
            background: #f8fafc;
            border-radius: 10px;
            border-left: 4px solid #1e3c72;
            flex-wrap: wrap;
        }
        .promo-item img {
            width: 150px;
            height: 60px;
            object-fit: cover;
            border-radius: 6px;
            background: #e2e8f0;
        }
        .promo-info { flex: 1; min-width: 200px; }
        .promo-info strong { display: block; color: #1a202c; margin-bottom: 4px; }
        .promo-info small { color: #718096; font-size: 13px; }
        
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
            .promo-item { flex-direction: column; align-items: flex-start; }
            .grid-prod { grid-template-columns: repeat(2, 1fr); }
        }
        @media(max-width: 480px) {
            .grid-prod { grid-template-columns: 1fr; }
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-store"></i> Gestionar Tienda</h2>
            <a href="index.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> Volver al Panel
            </a>
        </div>

        <?php if(isset($msg)): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>
        <?php if(isset($error)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>

        <div class="tabs">
            <button class="tab-btn active" onclick="cambiarTab('prod')">Productos</button>
            <button class="tab-btn" onclick="cambiarTab('promo')">Carrusel / Promociones</button>
        </div>

        <!-- TAB PRODUCTOS -->
        <div id="tab-prod" class="tab-content active">
            <div class="card">
                <h3><i class="fas fa-plus-circle"></i> Agregar Nuevo Producto</h3>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action_prod" value="guardar">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Nombre del Producto</label>
                            <input type="text" name="nombre" class="form-control" required placeholder="Ej: Camiseta Titular 2026">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Categoria</label>
                            <select name="categoria" class="form-select">
                                <option value="Uniforme">Uniforme</option>
                                <option value="Polera">Polera</option>
                                <option value="Buzo">Buzo</option>
                                <option value="Campera">Campera</option>
                                <option value="Gorra">Gorra</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Precio (Bs)</label>
                            <input type="number" step="0.01" name="precio" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Precio Oferta (Bs)</label>
                            <input type="number" step="0.01" name="precio_oferta" class="form-control" placeholder="Opcional">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Descripcion</label>
                        <textarea name="descripcion" class="form-control" rows="2"></textarea>
                    </div>
                    
                    <div class="form-grid" style="margin-top:15px;">
                        <div class="form-group">
                            <label class="form-label">Imagen</label>
                            <input type="file" name="imagen" class="form-control" accept="image/*">
                        </div>
                        <div style="display:flex; align-items:center; padding-top:25px;">
                            <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:600; color:#4a5568;">
                                <input type="checkbox" name="destacado" style="width:auto;"> Producto Destacado
                            </label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" style="margin-top:15px;">
                        <i class="fas fa-save"></i> Guardar Producto
                    </button>
                </form>
            </div>

            <div class="card">
                <h3><i class="fas fa-list"></i> Lista de Productos</h3>
                <?php if(empty($productos)): ?>
                <div class="empty-state">
                    <i class="fas fa-box-open"></i>
                    <p>No hay productos registrados</p>
                </div>
                <?php else: ?>
                <div class="grid-prod">
                    <?php foreach($productos as $p): ?>
                    <div class="prod-item">
                        <img src="<?php echo !empty($p['imagen_principal']) ? '../'.$p['imagen_principal'] : ''; ?>" 
                             alt="<?php echo htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8'); ?>"
                             onerror="this.style.display='none'">
                        <h4><?php echo htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p class="prod-price">Bs <?php echo number_format($p['precio'], 2); ?></p>
                        <?php if($p['precio_oferta']): ?>
                        <p style="color:#e53e3e; font-size:12px; margin:4px 0 0;">
                            Oferta: Bs <?php echo number_format($p['precio_oferta'], 2); ?>
                        </p>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- TAB CARRUSEL/PROMOS -->
        <div id="tab-promo" class="tab-content">
            <div class="card">
                <h3><i class="fas fa-images"></i> Subir Imagen al Carrusel Principal</h3>
                <p style="margin-bottom:15px; color:#718096; font-size:14px;">
                    Estas imagenes apareceran en el slider grande al inicio de la tienda.
                </p>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action_promo" value="subir_banner">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Imagen del Banner (Ancho recomendado: 1200px)</label>
                            <input type="file" name="banner_img" class="form-control" accept="image/*" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Titulo (Opcional)</label>
                            <input type="text" name="titulo" class="form-control" placeholder="Ej: 20% OFF EN UNIFORMES">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Texto (Opcional)</label>
                        <input type="text" name="texto" class="form-control" placeholder="Ej: Aprovecha hasta agotar stock">
                    </div>
                    <button type="submit" class="btn btn-primary" style="margin-top:15px;">
                        <i class="fas fa-upload"></i> Subir Banner
                    </button>
                </form>
            </div>

            <div class="card">
                <h3><i class="fas fa-list"></i> Banners Actuales</h3>
                <?php if(empty($promos)): ?>
                <div class="empty-state">
                    <i class="fas fa-images"></i>
                    <p>No hay banners en el carrusel</p>
                </div>
                <?php else: ?>
                    <?php foreach($promos as $promo): ?>
                    <div class="promo-item">
                        <img src="<?php echo '../'.$promo['imagen']; ?>" alt="">
                        <div class="promo-info">
                            <strong><?php echo htmlspecialchars($promo['titulo'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <small><?php echo htmlspecialchars($promo['texto'], ENT_QUOTES, 'UTF-8'); ?></small>
                        </div>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action_promo" value="eliminar_banner">
                            <input type="hidden" name="promo_id" value="<?php echo $promo['id']; ?>">
                            <button type="submit" class="btn btn-danger btn-sm">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    
<script>
function cambiarTab(tab) {
  document.querySelectorAll('.tab-btn').forEach(function(b) { b.classList.remove('active'); });
  document.querySelectorAll('.tab-content').forEach(function(c) { c.classList.remove('active'); });
  document.querySelector('.tab-btn[onclick*="' + tab + '"]').classList.add('active');
  document.getElementById('tab-' + tab).classList.add('active');
}
</script>
<?php include 'includes/footer.php'; ?>
