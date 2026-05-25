<?php
header('Content-Type: text/html; charset=utf-8');
mb_internal_encoding('UTF-8');
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') { 
    header('Location: login.php'); 
    exit; 
}

require_once '../config/config.php';

try {
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $id = $_GET['id'] ?? null;
    if (!$id) {
        header("Location: jugadores.php");
        exit;
    }
    
    $success_msg = '';
    $error_msg = '';
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $nombre = trim($_POST['nombre']);
        $apellido = trim($_POST['apellido']);
        $email = trim($_POST['email']);
        $telefono = trim($_POST['telefono']);
        $genero = $_POST['genero'];
        $fecha_nacimiento = $_POST['fecha_nacimiento'];
        
        $posicion = $_POST['posicion'];
        $posicion_especifica = trim($_POST['posicion_especifica']);
        $numero_camiseta = trim($_POST['numero_camiseta']);
        $altura = $_POST['altura'];
        $peso = $_POST['peso'];
        $pie_preferido = $_POST['pie_preferido'];
        $categorias = $_POST['categorias'] ?? [];
        
        if (empty($nombre) || empty($apellido) || empty($email)) {
            $error_msg = "Por favor completa nombre, apellido y email.";
        } else {
            try {
                $pdo->beginTransaction();
                
                $stmt_user = $pdo->prepare("
                    UPDATE users 
                    SET nombre = ?, apellido = ?, email = ?, telefono = ?, genero = ?, fecha_nacimiento = ?
                    WHERE id = (SELECT user_id FROM players WHERE id = ?)
                ");
                $stmt_user->execute([$nombre, $apellido, $email, $telefono, $genero, $fecha_nacimiento, $id]);

                $stmt_player = $pdo->prepare("
                    UPDATE players 
                    SET numero_camiseta = ?, posicion = ?, posicion_especifica = ?, altura = ?, peso_actual = ?, pie_preferido = ?
                    WHERE id = ?
                ");
                $stmt_player->execute([$numero_camiseta, $posicion, $posicion_especifica, $altura, $peso, $pie_preferido, $id]);
                
                $pdo->prepare("DELETE FROM jugador_categorias WHERE jugador_id = ?")->execute([$id]);
                
                if (!empty($categorias)) {
                    $stmt_cat = $pdo->prepare("
                        INSERT INTO jugador_categorias (jugador_id, categoria_id, tipo_asignacion, fecha_asignacion)
                        VALUES (?, ?, 'base', NOW())
                    ");
                    foreach ($categorias as $cat_id) {
                        $stmt_cat->execute([$id, $cat_id]);
                    }
                }

                $pdo->commit();
                
                $categorias_nombres = [];
                if (!empty($categorias)) {
                    $stmt = $pdo->prepare("SELECT nombre FROM match_categories WHERE id IN (" . implode(',', array_fill(0, count($categorias), '?')) . ")");
                    $stmt->execute($categorias);
                    $categorias_nombres = $stmt->fetchAll(PDO::FETCH_COLUMN);
                }
                
                $success_msg = "Jugador actualizado exitosamente. Asignado a: " . implode(', ', $categorias_nombres);
                
                $stmt = $pdo->prepare("
                    SELECT p.*, u.email, u.nombre, u.apellido, u.telefono, u.genero, u.fecha_nacimiento
                    FROM players p
                    JOIN users u ON p.user_id = u.id
                    WHERE p.id = ?
                ");
                $stmt->execute([$id]);
                $jugador = $stmt->fetch();

            } catch (Exception $e) {
                $pdo->rollBack();
                $error_msg = "Error: " . $e->getMessage();
            }
        }
    }
    
    $stmt = $pdo->prepare("
        SELECT p.*, u.email, u.nombre, u.apellido, u.telefono, u.genero, u.fecha_nacimiento
        FROM players p
        JOIN users u ON p.user_id = u.id
        WHERE p.id = ?
    ");
    $stmt->execute([$id]);
    $jugador = $stmt->fetch();
    
    if (!$jugador) {
        header("Location: jugadores.php");
        exit;
    }
    
    $stmt = $pdo->query("SELECT id, nombre FROM match_categories ORDER BY nombre");
    $categorias_disponibles = $stmt->fetchAll();
    
    $stmt = $pdo->prepare("SELECT categoria_id FROM jugador_categorias WHERE jugador_id = ?");
    $stmt->execute([$id]);
    $categorias_actuales = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
} catch (Exception $e) {
    $error_msg = "Error de conexion: " . $e->getMessage();
    $categorias_disponibles = [];
    $categorias_actuales = [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Jugador - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .form-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            max-width: 800px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        
        .form-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .form-header h1 {
            font-size: 24px;
            color: #1e3c72;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .form-header p {
            color: #718096;
            font-size: 14px;
        }
        
        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        
        .alert-success {
            background: #c6f6d5;
            color: #276749;
            border: 1px solid #68d391;
        }
        
        .alert-danger {
            background: #fed7d7;
            color: #c53030;
            border: 1px solid #fc8181;
        }
        
        .form-section {
            margin-bottom: 30px;
        }
        
        .section-title {
            font-size: 16px;
            font-weight: 700;
            color: #1e3c72;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e2e8f0;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-label {
            font-weight: 600;
            color: #4a5568;
            font-size: 13px;
            margin-bottom: 8px;
        }
        
        .form-control, .form-select {
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 15px;
            font-size: 14px;
            transition: all 0.3s;
            background: white;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #1e3c72;
            outline: none;
            box-shadow: 0 0 0 3px rgba(30,60,114,0.1);
        }
        
        .form-help {
            color: #718096;
            font-size: 11px;
            margin-top: 4px;
        }
        
        .file-upload {
            border: 2px dashed #cbd5e0;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: #f8fafc;
        }
        
        .file-upload:hover {
            border-color: #1e3c72;
            background: #edf2f7;
        }
        
        .file-upload i {
            font-size: 32px;
            color: #1e3c72;
            margin-bottom: 10px;
        }
        
        .file-upload input[type="file"] {
            display: none;
        }
        
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 12px;
            margin-top: 10px;
        }
        
        .category-checkbox {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px;
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .category-checkbox:hover {
            background: #edf2f7;
            border-color: #1e3c72;
        }
        
        .category-checkbox input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        .btn-save {
            background: #1e3c72;
            color: white;
            border: none;
            padding: 14px 30px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 20px;
        }
        
        .btn-save:hover {
            background: #162e5a;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(30,60,114,0.3);
        }
        
        .btn-close {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255,255,255,0.9);
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 18px;
            color: #4a5568;
            transition: all 0.3s;
        }
        
        .btn-close:hover {
            background: #fed7d7;
            color: #c53030;
            transform: rotate(90deg);
        }
        
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            .form-container {
                padding: 25px;
            }
        }
    </style>
</head>
<body>
    <button class="btn-close" onclick="window.parent.closeModal()">
        <i class="fas fa-times"></i>
    </button>

    <div class="form-container">
        <div class="form-header">
            <h1>
                <i class="fas fa-user-edit"></i>
                Editar Jugador
            </h1>
            <p>Modifica la informacion del jugador</p>
        </div>

        <?php if($success_msg): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <div><?php echo $success_msg; ?></div>
        </div>
        <?php endif; ?>
        
        <?php if($error_msg): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo $error_msg; ?></div>
        </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-id-card"></i>
                    Datos de Cuenta
                </h3>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" class="form-control" value="<?php echo htmlspecialchars($jugador['nombre']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Apellido</label>
                        <input type="text" name="apellido" class="form-control" value="<?php echo htmlspecialchars($jugador['apellido']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($jugador['email']); ?>" required>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-user"></i>
                    Datos Personales
                </h3>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Telefono</label>
                        <input type="text" name="telefono" class="form-control" value="<?php echo htmlspecialchars($jugador['telefono'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Genero</label>
                        <select name="genero" class="form-select">
                            <option value="">Seleccionar...</option>
                            <option value="M" <?php echo ($jugador['genero']==='M')?'selected':''; ?>>Masculino</option>
                            <option value="F" <?php echo ($jugador['genero']==='F')?'selected':''; ?>>Femenino</option>
                            <option value="O" <?php echo ($jugador['genero']==='O')?'selected':''; ?>>Otro</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Fecha de Nacimiento</label>
                        <input type="date" name="fecha_nacimiento" class="form-control" value="<?php echo $jugador['fecha_nacimiento'] ?? ''; ?>">
                    </div>
                    <div class="form-group full-width">
                        <label class="form-label">Foto de Perfil</label>
                        <label class="file-upload">
                            <i class="fas fa-cloud-upload-alt"></i>
                            <div>Click para subir nueva imagen (JPG, PNG, WEBP - Max 2MB)</div>
                            <input type="file" name="foto" accept="image/*" onchange="previewImage(this)">
                        </label>
                        <div id="image-preview" style="margin-top:10px;display:none;">
                            <img id="preview-img" src="" alt="Preview" style="max-width:150px;border-radius:10px;">
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-futbol"></i>
                    Datos Deportivos
                </h3>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Posicion</label>
                        <select name="posicion" class="form-select" required>
                            <option value="">Seleccionar...</option>
                            <option value="portero" <?php echo ($jugador['posicion']==='portero')?'selected':''; ?>>Portero</option>
                            <option value="defensa" <?php echo ($jugador['posicion']==='defensa')?'selected':''; ?>>Defensa</option>
                            <option value="centrocampista" <?php echo ($jugador['posicion']==='centrocampista')?'selected':''; ?>>Centrocampista</option>
                            <option value="delantero" <?php echo ($jugador['posicion']==='delantero')?'selected':''; ?>>Delantero</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Posicion Especifica</label>
                        <input type="text" name="posicion_especifica" class="form-control" value="<?php echo htmlspecialchars($jugador['posicion_especifica'] ?? ''); ?>" placeholder="Ej: Lateral derecho">
                    </div>
                    <div class="form-group">
                        <label class="form-label">N Camiseta</label>
                        <input type="text" name="numero_camiseta" class="form-control" value="<?php echo htmlspecialchars($jugador['numero_camiseta'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Pie Preferido</label>
                        <select name="pie_preferido" class="form-select">
                            <option value="">Seleccionar...</option>
                            <option value="derecho" <?php echo ($jugador['pie_preferido']==='derecho')?'selected':''; ?>>Derecho</option>
                            <option value="izquierdo" <?php echo ($jugador['pie_preferido']==='izquierdo')?'selected':''; ?>>Izquierdo</option>
                            <option value="ambos" <?php echo ($jugador['pie_preferido']==='ambos')?'selected':''; ?>>Ambos</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Altura (m)</label>
                        <input type="number" step="0.01" name="altura" class="form-control" value="<?php echo htmlspecialchars($jugador['altura'] ?? ''); ?>" placeholder="Ej: 1.75">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Peso (kg)</label>
                        <input type="number" step="0.1" name="peso" class="form-control" value="<?php echo htmlspecialchars($jugador['peso_actual'] ?? ''); ?>" placeholder="Ej: 70.5">
                    </div>
                </div>
            </div>

            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-users"></i>
                    Asignar a Categorias
                </h3>
                <p style="color:#718096;font-size:13px;margin-bottom:10px;">Selecciona las categorias en las que participara el jugador:</p>
                <div class="categories-grid">
                    <?php foreach($categorias_disponibles as $cat): ?>
                    <label class="category-checkbox">
                        <input type="checkbox" name="categorias[]" value="<?php echo $cat['id']; ?>" <?php echo in_array($cat['id'], $categorias_actuales)?'checked':''; ?>>
                        <span><?php echo htmlspecialchars($cat['nombre']); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <button type="submit" class="btn-save">
                <i class="fas fa-save"></i>
                Guardar Cambios
            </button>
        </form>
    </div>

    <script>
    function previewImage(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('preview-img').src = e.target.result;
                document.getElementById('image-preview').style.display = 'block';
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
    </script>
</body>
</html>