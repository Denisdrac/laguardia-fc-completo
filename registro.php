<?php
session_start();
require_once 'config/config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmar = $_POST['confirmar_password'] ?? '';

    if (empty($nombre) || empty($apellido) || empty($email) || empty($password)) {
        $error = 'Todos los campos obligatorios deben ser llenados.';
    } elseif ($password !== $confirmar) {
        $error = 'Las contraseñas no coinciden.';
    } elseif (strlen($password) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } else {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = 'Este correo ya está registrado.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (nombre, apellido, email, telefono, password, role, activo, created_at) VALUES (?, ?, ?, ?, ?, 'player', 0, NOW())");
                $stmt->execute([$nombre, $apellido, $email, $telefono, $hash]);
                $success = 'Registro exitoso. Un administrador activará tu cuenta pronto.';
            }
        } catch (Exception $e) {
            $error = 'Error al registrar. Intenta más tarde.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registro - La Guardia FC</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root { --primary: #1a3a5c; --primary-light: #2a5a8c; --accent: #e63946; }
body {
  font-family: 'Segoe UI', Tahoma, sans-serif;
  background: linear-gradient(135deg, #1a3a5c 0%, #2a5a8c 50%, #1a3a5c 100%);
  min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px;
}
.register-wrapper { width: 100%; max-width: 480px; }
.back-home {
  display: inline-flex; align-items: center; gap: 6px;
  color: rgba(255,255,255,0.9); text-decoration: none;
  font-weight: 600; font-size: 0.9rem; margin-bottom: 1rem;
}
.back-home:hover { color: white; text-decoration: underline; }
.register-card { background: white; border-radius: 20px; box-shadow: 0 15px 40px rgba(0,0,0,0.25); overflow: hidden; }
.register-header {
  background: linear-gradient(135deg, var(--primary), var(--primary-light));
  color: white; padding: 2rem 1.5rem; text-align: center;
}
.register-header .logo-circle {
  width: 65px; height: 65px; background: rgba(255,255,255,0.2);
  border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
  font-size: 1.8rem; margin-bottom: 1rem;
}
.register-header h2 { font-weight: 700; margin: 0 0 0.3rem; font-size: 1.6rem; }
.register-header p { opacity: 0.9; margin: 0; font-size: 0.95rem; }
.register-body { padding: 2rem 1.5rem; }
.form-label { font-weight: 600; color: #2d3748; font-size: 0.9rem; margin-bottom: 0.4rem; }
.form-control {
  border: 2px solid #e2e8f0; border-radius: 10px;
  padding: 0.75rem 1rem; transition: all 0.3s;
}
.form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 0.2rem rgba(26,58,92,0.15); }
.btn-register {
  background: var(--accent); color: white; border: none;
  padding: 0.8rem; font-weight: 700; border-radius: 10px;
  width: 100%; margin-top: 0.5rem; transition: all 0.3s;
}
.btn-register:hover { background: #c1121f; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(230,57,70,0.35); }
.alert { border-radius: 10px; font-size: 0.9rem; }
.login-link { text-align: center; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid #e2e8f0; }
.login-link a { color: var(--primary); font-weight: 600; text-decoration: none; }
.login-link a:hover { text-decoration: underline; }
@media(max-width: 480px) { .register-header { padding: 1.5rem 1rem; } .register-body { padding: 1.5rem 1rem; } }
</style>
</head>
<body>
<div class="register-wrapper">
  <a href="index.php" class="back-home"><i class="fas fa-arrow-left"></i> Volver al Inicio</a>
  <div class="register-card">
    <div class="register-header">
      <div class="logo-circle"><i class="fas fa-user-plus"></i></div>
      <h2>La Guardia FC</h2>
      <p>Crear tu cuenta</p>
    </div>
    <div class="register-body">
      <?php if ($error): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?></div>
      <?php elseif ($success): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>
      <?php if (!$success): ?>
      <form method="POST" action="">
        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label">Nombre *</label>
            <input type="text" class="form-control" name="nombre" placeholder="Tu nombre" required>
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label">Apellido *</label>
            <input type="text" class="form-control" name="apellido" placeholder="Tu apellido" required>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label">Correo Electrónico *</label>
          <input type="email" class="form-control" name="email" placeholder="tu@email.com" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Teléfono</label>
          <input type="tel" class="form-control" name="telefono" placeholder="+591 12345678">
        </div>
        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label">Contraseña *</label>
            <input type="password" class="form-control" name="password" placeholder="Mínimo 6 caracteres" required minlength="6">
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label">Confirmar *</label>
            <input type="password" class="form-control" name="confirmar_password" placeholder="Repite la contraseña" required minlength="6">
          </div>
        </div>
        <button type="submit" class="btn-register"><i class="fas fa-user-plus me-2"></i> Crear Cuenta</button>
      </form>
      <div class="login-link">
        ¿Ya tienes cuenta? <a href="login.php">Inicia Sesión</a>
      </div>
      <?php else: ?>
      <div class="text-center mt-3">
        <a href="login.php" class="btn btn-primary"><i class="fas fa-sign-in-alt me-2"></i>Ir a Iniciar Sesión</a>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
