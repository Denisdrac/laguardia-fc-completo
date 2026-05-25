<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

require_once 'config/config.php';

// Si ya hay sesión activa, redirigir según el rol
if (isLoggedIn()) {
    $rol = strtolower(trim($_SESSION['user_role'] ?? ''));
    if ($rol === 'admin' || $rol === 'coach') {
        redirect('admin/index.php');
    } else {
        redirect('jugador/index.php');
    }
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    
    if (empty($email) || empty($password)) {
        $error = 'Por favor ingresa email y contraseña';
    } else {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("
                SELECT u.* 
                FROM users u 
                WHERE u.email = ? AND u.activo = 1
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_name'] = $user['nombre'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['club_id'] = $user['club_id'] ?? 1;
                
                $updateStmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                $updateStmt->execute([$user['id']]);
                
                $rol = strtolower(trim($user['role']));
                if ($rol === 'admin' || $rol === 'coach') {
                    redirect('admin/index.php');
                } else {
                    redirect('jugador/index.php');
                }
            } else {
                $error = 'Email o contraseña incorrectos';
            }
        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            $error = 'Error de conexión. Intenta más tarde.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - La Guardia FC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --color-primary: #00A8E8;
            --color-secondary: #009B4D;
            --color-accent: #FF6B35;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--color-primary) 0%, var(--color-secondary) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .login-wrapper { width: 100%; max-width: 420px; }
        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 15px 40px rgba(0,0,0,0.25);
            overflow: hidden;
        }
        .login-header {
            background: linear-gradient(135deg, var(--color-primary), var(--color-secondary));
            color: white;
            padding: 2rem 1.5rem;
            text-align: center;
        }
        .login-header .logo-circle {
            width: 65px; height: 65px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.8rem; margin-bottom: 1rem;
        }
        .login-header h2 { font-weight: 700; margin: 0 0 0.3rem; font-size: 1.6rem; }
        .login-header p { opacity: 0.9; margin: 0; font-size: 0.95rem; }
        
        .login-body { padding: 2rem 1.5rem; }
        .form-label { font-weight: 600; color: #2d3748; font-size: 0.9rem; margin-bottom: 0.4rem; }
        .form-control {
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            transition: all 0.3s;
        }
        .form-control:focus {
            border-color: var(--color-primary);
            box-shadow: 0 0 0 0.2rem rgba(0, 168, 232, 0.15);
        }
        .btn-login {
            background: var(--color-accent);
            color: white;
            border: none;
            padding: 0.8rem;
            font-weight: 700;
            border-radius: 10px;
            width: 100%;
            margin-top: 0.5rem;
            transition: all 0.3s;
        }
        .btn-login:hover {
            background: #E55A2B;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 107, 53, 0.35);
        }
        .back-home {
            display: inline-flex; align-items: center; gap: 6px;
            color: rgba(255,255,255,0.9); text-decoration: none;
            font-weight: 600; font-size: 0.9rem; margin-bottom: 1rem;
        }
        .back-home:hover { color: white; text-decoration: underline; }
        .demo-note {
            text-align: center; font-size: 0.8rem; color: #718096;
            margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid #e2e8f0;
        }
        .alert { border-radius: 10px; font-size: 0.9rem; }
        
        @media(max-width: 480px) {
            .login-header { padding: 1.5rem 1rem; }
            .login-body { padding: 1.5rem 1rem; }
        }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <a href="index.php" class="back-home">
            <i class="fas fa-arrow-left"></i> Volver al Inicio
        </a>
        
        <div class="login-card">
            <div class="login-header">
                <div class="logo-circle"><i class="fas fa-shield-alt"></i></div>
                <h2>La Guardia FC</h2>
                <p>Acceso al Sistema</p>
            </div>
            
            <div class="login-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="mb-3">
                        <label for="email" class="form-label">Correo Electrónico</label>
                        <input type="email" class="form-control" id="email" name="email" placeholder="tu@email.com" value="<?php echo htmlspecialchars($email); ?>" required autofocus>
                    </div>
                    
                    <div class="mb-4">
                        <label for="password" class="form-label">Contraseña</label>
                        <input type="password" class="form-control" id="password" name="password" placeholder="••••••••" required>
                    </div>
                    
                    <button type="submit" class="btn btn-login">
                        <i class="fas fa-sign-in-alt me-2"></i> Iniciar Sesión
                    </button>
                </form>
                
                <div class="demo-note">
                    <i class="fas fa-info-circle me-1"></i> 
                    Demo: <code>admin@laguardia-fc.com</code> / <code>password</code>
                </div>
                <div class="text-center mt-3" style="border-top: 1px solid #e2e8f0; padding-top: 1rem;">
                    <span style="font-size: 0.9rem; color: #718096;">¿No tienes cuenta?</span>
                    <a href="registro.php" style="color: var(--color-accent); font-weight: 600; text-decoration: none; margin-left: 4px;">Regístrate aquí</a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>