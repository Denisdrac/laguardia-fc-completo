<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$player_name = $_SESSION['user_name'] ?? 'Jugador';

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    
    $user_id = $_SESSION['user_id'];
    
    // Obtener datos uniendo users y players
    $stmt = $pdo->prepare("
        SELECT 
            u.id as user_id, u.nombre, u.apellido, u.email, u.telefono, u.genero, u.fecha_nacimiento, u.avatar,
            p.posicion, p.posicion_especifica, p.numero_camiseta, p.altura, p.peso_actual, p.pie_preferido
        FROM users u
        LEFT JOIN players p ON u.id = p.user_id
        WHERE u.id = ?
    ");
    $stmt->execute([$user_id]);
    $datos = $stmt->fetch();
    
    if (!$datos) {
        $error_msg = "No se encontraron datos de perfil.";
        $datos = [];
    }

    // Procesar actualización
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $nombre = trim($_POST['nombre']);
        $apellido = trim($_POST['apellido']);
        $telefono = trim($_POST['telefono']);
        $posicion = $_POST['posicion'];
        $numero_camiseta = trim($_POST['numero_camiseta']);
        $pie_preferido = $_POST['pie_preferido'];
        $altura = $_POST['altura'];
        $peso = $_POST['peso'];
        
        $avatar_actual = $datos['avatar'];
        $nuevo_avatar = $avatar_actual;

        // Procesar subida de foto
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
            $max_size = 2 * 1024 * 1024; // 2MB
            
            if (!in_array($_FILES['avatar']['type'], $allowed_types)) {
                $error_msg = "Solo se permiten imágenes JPG, PNG o WEBP.";
            } elseif ($_FILES['avatar']['size'] > $max_size) {
                $error_msg = "La imagen no debe superar los 2MB.";
            } else {
                // Crear directorio si no existe
                $upload_dir = '../uploads/avatars/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Generar nombre único
                $extension = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
                $avatar_filename = 'avatar_' . $user_id . '_' . time() . '.' . $extension;
                $avatar_path = $upload_dir . $avatar_filename;
                
                // Eliminar foto anterior si existe
                if ($avatar_actual && file_exists('../' . $avatar_actual)) {
                    unlink('../' . $avatar_actual);
                }
                
                // Mover archivo
                if (move_uploaded_file($_FILES['avatar']['tmp_name'], $avatar_path)) {
                    $nuevo_avatar = 'uploads/avatars/' . $avatar_filename;
                } else {
                    $error_msg = "Error al subir la imagen.";
                }
            }
        }

        if (!isset($error_msg)) {
            try {
                $pdo->beginTransaction();

                // Actualizar tabla users
                $stmt_users = $pdo->prepare("
                    UPDATE users SET 
                    nombre = ?, 
                    apellido = ?, 
                    telefono = ?,
                    avatar = ?
                    WHERE id = ?
                ");
                $stmt_users->execute([$nombre, $apellido, $telefono, $nuevo_avatar, $user_id]);

                // Actualizar tabla players
                $stmt_players = $pdo->prepare("
                    INSERT INTO players (user_id, club_id, posicion, numero_camiseta, pie_preferido, altura, peso_actual, fecha_registro, estado)
                    VALUES (?, 1, ?, ?, ?, ?, ?, CURDATE(), 'activo')
                    ON DUPLICATE KEY UPDATE 
                        posicion = VALUES(posicion),
                        numero_camiseta = VALUES(numero_camiseta),
                        pie_preferido = VALUES(pie_preferido),
                        altura = VALUES(altura),
                        peso_actual = VALUES(peso_actual)
                ");
                $stmt_players->execute([$user_id, $posicion, $numero_camiseta, $pie_preferido, $altura, $peso]);

                $pdo->commit();
                $success_msg = "✅ Perfil actualizado correctamente.";
                
                // Recargar datos
                $stmt->execute([$user_id]);
                $datos = $stmt->fetch();
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $error_msg = "Error al actualizar: " . $e->getMessage();
            }
        }
    }

} catch (Exception $e) {
    $error_msg = "Error de conexión: " . $e->getMessage();
    $datos = [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mi Perfil - La Guardia FC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            min-height: 100vh;
        }

        /* Mobile Header */
        .mobile-header {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 60px;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: white;
            padding: 0 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        .mobile-header .menu-btn { background: none; border: none; color: white; font-size: 24px; cursor: pointer; padding: 10px; }
        .mobile-header .logo { font-size: 18px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .mobile-header .user-avatar { width: 36px; height: 36px; border-radius: 50%; background: rgba(255,255,255,0.2); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; }

        /* Overlay */
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 1001; opacity: 0; transition: opacity 0.3s; }
        .sidebar-overlay.active { display: block; opacity: 1; }

        /* Sidebar */
        .sidebar {
            position: fixed; left: 20px; top: 20px; bottom: 20px; width: 280px;
            background: #ffffff; border-radius: 20px; padding: 30px 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1); overflow-y: auto; z-index: 1002;
            transition: transform 0.3s ease;
        }
        .close-sidebar { display: none; position: absolute; top: 15px; right: 15px; background: none; border: none; color: #718096; font-size: 20px; cursor: pointer; }
        .brand { text-align: center; margin-bottom: 35px; padding-bottom: 25px; border-bottom: 2px solid #e2e8f0; }
        .brand-icon { width: 70px; height: 70px; background: linear-gradient(135deg, #1e3c72, #2a5298); border-radius: 16px; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .brand-icon i { font-size: 32px; color: white; }
        .brand h1 { font-size: 20px; font-weight: 700; color: #1e3c72; margin-bottom: 4px; }
        .brand p { color: #718096; font-size: 11px; }
        .nav-menu { list-style: none; margin-bottom: 25px; }
        .nav-item { margin-bottom: 6px; position: relative; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: #4a5568; text-decoration: none; border-radius: 10px; transition: all 0.3s; font-weight: 600; font-size: 14px; }
        .nav-link:hover, .nav-link.active { background: #1e3c72; color: white; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .logout-btn { position: absolute; bottom: 25px; left: 20px; right: 20px; }
        .logout-btn .nav-link { background: #e53e3e; color: white; justify-content: center; }

        /* Main Content */
        .main-content { margin-left: 320px; padding: 35px 40px; }
        
        /* Profile Specific Styles */
        .profile-header {
            background: white;
            border-radius: 16px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            display: flex;
            align-items: center;
            gap: 25px;
        }
        .profile-avatar-large {
            width: 120px; height: 120px;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: white; font-size: 48px; font-weight: 700;
            overflow: hidden;
            position: relative;
        }
        .profile-avatar-large img {
            width: 100%; height: 100%; object-fit: cover;
        }
        .profile-info h2 { margin-bottom: 5px; color: #1a202c; }
        .profile-info p { color: #718096; margin: 0; }
        
        .form-section {
            background: white;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        .section-title {
            font-size: 18px; font-weight: 700; color: #1e3c72;
            margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #f0f4f8;
        }
        .form-label { font-weight: 600; color: #4a5568; font-size: 14px; margin-bottom: 8px; }
        .form-control, .form-select {
            border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;
        }
        .form-control:focus, .form-select:focus { border-color: #1e3c72; box-shadow: 0 0 0 3px rgba(30,60,114,0.1); }
        
        .btn-save {
            background: #1e3c72; color: white; border: none;
            padding: 12px 30px; border-radius: 10px; font-weight: 600;
            cursor: pointer; transition: all 0.3s;
        }
        .btn-save:hover { background: #2a5298; transform: translateY(-2px); }
        
        /* Avatar Upload */
        .avatar-upload {
            text-align: center;
            margin-bottom: 20px;
        }
        .avatar-preview {
            width: 150px; height: 150px;
            border-radius: 50%;
            overflow: hidden;
            margin: 0 auto 15px;
            border: 4px solid #e2e8f0;
            position: relative;
        }
        .avatar-preview img {
            width: 100%; height: 100%; object-fit: cover;
        }
        .avatar-placeholder {
            width: 100%; height: 100%;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            display: flex; align-items: center; justify-content: center;
            color: white; font-size: 60px; font-weight: 700;
        }
        .avatar-upload-btn {
            background: #f7fafc;
            border: 2px dashed #cbd5e0;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #4a5568;
            font-weight: 600;
            transition: all 0.3s;
        }
        .avatar-upload-btn:hover {
            background: #edf2f7;
            border-color: #1e3c72;
        }
        .avatar-upload input[type="file"] {
            display: none;
        }
        .upload-hint {
            font-size: 12px;
            color: #718096;
            margin-top: 8px;
        }
        
        /* Responsive */
        @media(max-width: 1024px) {
            .mobile-header { display: flex; }
            .sidebar { left: 0; top: 0; bottom: 0; width: 280px; border-radius: 0; transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .close-sidebar { display: block; }
            .main-content { margin-left: 0; margin-top: 60px; padding: 20px 15px; }
        }
    </style>
</head>
<body>
    <!-- Mobile Header -->
    <header class="mobile-header">
        <button class="menu-btn" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
        <div class="logo"><i class="fas fa-futbol"></i> La Guardia FC</div>
        <div class="user-avatar"><?= strtoupper(substr($player_name, 0, 1)) ?></div>
    </header>
    
    <div class="sidebar-overlay" id="overlay" onclick="toggleMenu()"></div>

    <aside class="sidebar" id="sidebar">
        <button class="close-sidebar" onclick="toggleMenu()"><i class="fas fa-times"></i></button>
        
        <div class="brand">
            <div class="brand-icon"><i class="fas fa-futbol"></i></div>
            <h1>La Guardia FC</h1>
            <p>Panel del Jugador</p>
        </div>
        <ul class="nav-menu">
            <li class="nav-item"><a href="index.php" class="nav-link"><i class="fas fa-home"></i> Mi Panel</a></li>
            <li class="nav-item"><a href="mi-rutinas.php" class="nav-link"><i class="fas fa-dumbbell"></i> Mis Rutinas</a></li>
            <li class="nav-item"><a href="mi-dieta.php" class="nav-link"><i class="fas fa-apple-alt"></i> Mi Dieta</a></li>
            <li class="nav-item"><a href="mi-progreso.php" class="nav-link"><i class="fas fa-chart-line"></i> Mi Progreso</a></li>
            <li class="nav-item"><a href="mensajes.php" class="nav-link"><i class="fas fa-envelope"></i> Mensajes</a></li>
            <li class="nav-item"><a href="perfil.php" class="nav-link active"><i class="fas fa-user"></i> Mi Perfil</a></li>
        </ul>
        <div class="logout-btn">
            <a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesión</a>
        </div>
    </aside>

    <main class="main-content">
        <div class="profile-header">
            <div class="profile-avatar-large">
                <?php if (!empty($datos['avatar']) && file_exists('../' . $datos['avatar'])): ?>
                    <img src="../<?= htmlspecialchars($datos['avatar']) ?>" alt="Avatar">
                <?php else: ?>
                    <?= strtoupper(substr($datos['nombre'] ?? 'U', 0, 1) . substr($datos['apellido'] ?? 'S', 0, 1)) ?>
                <?php endif; ?>
            </div>
            <div class="profile-info">
                <h2><?= htmlspecialchars($datos['nombre'] ?? '') ?> <?= htmlspecialchars($datos['apellido'] ?? '') ?></h2>
                <p><i class="fas fa-envelope me-2"></i><?= htmlspecialchars($datos['email'] ?? '') ?></p>
                <?php if(!empty($datos['posicion'])): ?>
                    <p><i class="fas fa-futbol me-2"></i><?= ucfirst($datos['posicion']) ?> • #<?= $datos['numero_camiseta'] ?? '-' ?></p>
                <?php endif; ?>
            </div>
        </div>

        <?php if(isset($success_msg)): ?>
            <div class="alert alert-success"><?= $success_msg ?></div>
        <?php endif; ?>
        <?php if(isset($error_msg)): ?>
            <div class="alert alert-danger"><?= $error_msg ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <!-- Avatar Upload -->
            <div class="form-section">
                <h3 class="section-title"><i class="fas fa-camera me-2"></i>Foto de Perfil</h3>
                <div class="avatar-upload">
                    <div class="avatar-preview">
                        <?php if (!empty($datos['avatar']) && file_exists('../' . $datos['avatar'])): ?>
                            <img src="../<?= htmlspecialchars($datos['avatar']) ?>" alt="Avatar" id="avatarPreview">
                        <?php else: ?>
                            <div class="avatar-placeholder" id="avatarPlaceholder">
                                <?= strtoupper(substr($datos['nombre'] ?? 'U', 0, 1) . substr($datos['apellido'] ?? 'S', 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <label for="avatarInput" class="avatar-upload-btn">
                        <i class="fas fa-upload"></i> Cambiar Foto
                    </label>
                    <input type="file" name="avatar" id="avatarInput" accept="image/jpeg,image/png,image/webp" onchange="previewAvatar(this)">
                    <p class="upload-hint">JPG, PNG o WEBP. Máximo 2MB</p>
                </div>
            </div>

            <!-- Datos Personales -->
            <div class="form-section">
                <h3 class="section-title"><i class="fas fa-id-card me-2"></i>Datos Personales</h3>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" class="form-control" value="<?= htmlspecialchars($datos['nombre'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Apellido</label>
                        <input type="text" name="apellido" class="form-control" value="<?= htmlspecialchars($datos['apellido'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email (Solo lectura)</label>
                        <input type="email" class="form-control" value="<?= htmlspecialchars($datos['email'] ?? '') ?>" readonly style="background:#f7fafc;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Teléfono</label>
                        <input type="tel" name="telefono" class="form-control" value="<?= htmlspecialchars($datos['telefono'] ?? '') ?>">
                    </div>
                </div>
            </div>

            <!-- Datos Deportivos -->
            <div class="form-section">
                <h3 class="section-title"><i class="fas fa-futbol me-2"></i>Datos Deportivos</h3>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Posición</label>
                        <select name="posicion" class="form-select">
                            <option value="">Seleccionar...</option>
                            <option value="portero" <?= ($datos['posicion'] ?? '') == 'portero' ? 'selected' : '' ?>>Portero</option>
                            <option value="defensa" <?= ($datos['posicion'] ?? '') == 'defensa' ? 'selected' : '' ?>>Defensa</option>
                            <option value="centrocampista" <?= ($datos['posicion'] ?? '') == 'centrocampista' ? 'selected' : '' ?>>Centrocampista</option>
                            <option value="delantero" <?= ($datos['posicion'] ?? '') == 'delantero' ? 'selected' : '' ?>>Delantero</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Número de Camiseta</label>
                        <input type="text" name="numero_camiseta" class="form-control" value="<?= htmlspecialchars($datos['numero_camiseta'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Pie Preferido</label>
                        <select name="pie_preferido" class="form-select">
                            <option value="derecho" <?= ($datos['pie_preferido'] ?? '') == 'derecho' ? 'selected' : '' ?>>Derecho</option>
                            <option value="izquierdo" <?= ($datos['pie_preferido'] ?? '') == 'izquierdo' ? 'selected' : '' ?>>Izquierdo</option>
                            <option value="ambos" <?= ($datos['pie_preferido'] ?? '') == 'ambos' ? 'selected' : '' ?>>Ambos</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Altura (m)</label>
                        <input type="number" step="0.01" name="altura" class="form-control" value="<?= htmlspecialchars($datos['altura'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Peso Actual (kg)</label>
                        <input type="number" step="0.1" name="peso" class="form-control" value="<?= htmlspecialchars($datos['peso_actual'] ?? '') ?>">
                    </div>
                </div>
            </div>

            <button type="submit" class="btn-save"><i class="fas fa-save me-2"></i> Guardar Cambios</button>
        </form>
    </main>

    <script>
        function toggleMenu() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }
        
        function previewAvatar(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    // Ocultar placeholder y mostrar imagen
                    const placeholder = document.getElementById('avatarPlaceholder');
                    if (placeholder) {
                        placeholder.style.display = 'none';
                    }
                    
                    let preview = document.getElementById('avatarPreview');
                    if (!preview) {
                        preview = document.createElement('img');
                        preview.id = 'avatarPreview';
                        preview.alt = 'Avatar';
                        document.querySelector('.avatar-preview').appendChild(preview);
                    }
                    preview.src = e.target.result;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
</body>
</html>