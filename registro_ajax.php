<?php
header('Content-Type: application/json');
header('Content-Type: text/html; charset=utf-8');

session_start();

require_once 'config/config.php';

try {
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Metodo no permitido']);
        exit;
    }
    
    $nombre = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $fecha_nacimiento = $_POST['fecha_nacimiento'] ?? '';
    $genero = $_POST['genero'] ?? 'M';
    
    $posicion = $_POST['posicion'] ?? '';
    $posicion_especifica = trim($_POST['posicion_especifica'] ?? '');
    $numero_camiseta = trim($_POST['numero_camiseta'] ?? '');
    $altura = $_POST['altura'] ?? null;
    $peso = $_POST['peso'] ?? null;
    $pie_preferido = $_POST['pie_preferido'] ?? 'derecho';
    
    if (empty($nombre) || empty($apellido) || empty($email) || empty($posicion) || empty($numero_camiseta)) {
        echo json_encode(['success' => false, 'message' => 'Por favor completa los campos obligatorios']);
        exit;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'El formato del email no es valido']);
        exit;
    }
    
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'El email ya esta registrado. Por favor usa otro email o inicia sesion']);
        exit;
    }
    
    // Procesar foto si se subio
    $foto_path = null;
    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
        $max_size = 5 * 1024 * 1024; // 5MB
        
        if (!in_array($_FILES['foto']['type'], $allowed_types)) {
            echo json_encode(['success' => false, 'message' => 'Solo se permiten imagenes JPG, PNG o WEBP']);
            exit;
        }
        
        if ($_FILES['foto']['size'] > $max_size) {
            echo json_encode(['success' => false, 'message' => 'La imagen no debe superar los 5MB']);
            exit;
        }
        
        $upload_dir = 'uploads/avatars/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $extension = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
        $foto_filename = 'avatar_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
        $foto_path = $upload_dir . $foto_filename;
        
        if (!move_uploaded_file($_FILES['foto']['tmp_name'], $foto_path)) {
            echo json_encode(['success' => false, 'message' => 'Error al subir la imagen']);
            exit;
        }
    }
    
    $password = bin2hex(random_bytes(8));
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    
    $pdo->beginTransaction();
    
    $stmt_user = $pdo->prepare("
        INSERT INTO users (club_id, email, password, role, nombre, apellido, telefono, genero, fecha_nacimiento, avatar, estado_registro, activo)
        VALUES (1, ?, ?, 'player', ?, ?, ?, ?, ?, ?, 'pendiente', 0)
    ");
    $stmt_user->execute([$email, $password_hash, $nombre, $apellido, $telefono, $genero, $fecha_nacimiento, $foto_path]);
    $user_id = $pdo->lastInsertId();
    
    $stmt_player = $pdo->prepare("
        INSERT INTO players (user_id, club_id, numero_camiseta, posicion, posicion_especifica, altura, peso_actual, pie_preferido, fecha_registro, estado)
        VALUES (?, 1, ?, ?, ?, ?, ?, ?, CURDATE(), 'inactivo')
    ");
    $stmt_player->execute([$user_id, $numero_camiseta, $posicion, $posicion_especifica, $altura, $peso, $pie_preferido]);
    
    if (!empty($fecha_nacimiento)) {
        $fecha_nac = new DateTime($fecha_nacimiento);
        $hoy = new DateTime();
        $edad = $hoy->diff($fecha_nac)->y;
        
        $stmt = $pdo->prepare("
            SELECT id FROM categorias 
            WHERE grupo = 'ESCUELA' AND edad_min <= ? AND edad_max >= ? AND activa = 1 
            LIMIT 1
        ");
        $stmt->execute([$edad, $edad]);
        $categoria_id = $stmt->fetchColumn();
        
        if ($categoria_id) {
            $stmt_cat = $pdo->prepare("
                INSERT INTO jugador_categorias (jugador_id, categoria_id, tipo_asignacion, fecha_asignacion)
                VALUES (?, ?, 'base', NOW())
            ");
            $stmt_cat->execute([$user_id, $categoria_id]);
        }
    }
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true, 
        'message' => 'Registro exitoso. Tu solicitud sera revisada por el entrenador. Te notificaremos cuando sea aprobada.'
    ]);
    
} catch (Exception $e) {
    if (isset($pdo)) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'Error al registrar: ' . $e->getMessage()]);
}
?>