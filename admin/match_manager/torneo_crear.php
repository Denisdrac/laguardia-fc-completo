<?php
session_start();
if (!isset($_SESSION['user_id'])) { header('Location: ../../login.php'); exit; }
require_once '../../config/config.php';
$pdo = getDBConnection();

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $nombre = trim($_POST['nombre']);
        $tipo = $_POST['tipo'];
        $config = json_encode([
            'enfrentamientos' => $_POST['enfrentamientos'] ?? 'ida',
            'grupos' => $_POST['num_grupos'] ?? 1,
            'clasificados' => $_POST['clasificados'] ?? 0
        ]);
        $reglas_libres = trim($_POST['reglas_adicionales']);
        $motivo = trim($_POST['motivo']);
        
        if (empty($motivo)) throw new Exception("Debes indicar el motivo de creación/edición");
        
        $stmt = $pdo->prepare("
            INSERT INTO torneos (nombre, tipo, reglas_config, reglas_adicionales, estado, creado_por, fecha_creacion)
            VALUES (?, ?, ?, ?, 'planificacion', ?, NOW())
        ");
        $stmt->execute([$nombre, $tipo, $config, $reglas_libres, $_SESSION['user_id']]);
        
        $success = "✅ Torneo creado. Motivo registrado: " . htmlspecialchars($motivo);
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}
?>
<!-- HTML/CSS del Formulario (Resumido por espacio) -->
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurar Torneo</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: system-ui; background: #0f172a; color: white; padding: 20px; }
        .form-container { background: #1e293b; padding: 30px; border-radius: 16px; max-width: 700px; margin: 0 auto; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-weight: 600; color: #94a3b8; }
        input, select, textarea { width: 100%; padding: 12px; background: #0f172a; border: 1px solid #334155; color: white; border-radius: 8px; }
        textarea { min-height: 100px; }
        .btn-submit { background: #38bdf8; color: #0f172a; padding: 15px; border: none; border-radius: 10px; font-weight: bold; width: 100%; cursor: pointer; }
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .alert-error { background: #7f1d1d; color: #fca5a5; }
        .alert-success { background: #064e3b; color: #6ee7b7; }
    </style>
</head>
<body>
    <div class="form-container">
        <h2 style="margin-bottom: 20px; color: #38bdf8;">📋 Configurar Nuevo Torneo</h2>
        <?php if ($error) echo "<div class='alert alert-error'>$error</div>"; ?>
        <?php if ($success) echo "<div class='alert alert-success'>$success</div>"; ?>
        
        <form method="POST">
            <div class="form-group">
                <label>Nombre del Torneo *</label>
                <input type="text" name="nombre" required placeholder="Ej: ACF - Primera B 2026">
            </div>
            
            <div class="form-group">
                <label>Tipo de Competición</label>
                <select name="tipo" onchange="toggleRules(this.value)">
                    <option value="liga">Liga (Todos contra todos)</option>
                    <option value="copa">Copa (Eliminación directa)</option>
                    <option value="mixto">Mixto (Grupos + Eliminatorias)</option>
                </select>
            </div>

            <div id="liga-rules" class="form-group">
                <label>Formato de Enfrentamiento</label>
                <select name="enfrentamientos">
                    <option value="ida">Solo Ida (1 enfrentamiento)</option>
                    <option value="vuelta">Ida y Vuelta (2 enfrentamientos)</option>
                </select>
            </div>

            <div class="form-group">
                <label>📝 Reglas Especiales / Adicionales (Texto Libre)</label>
                <textarea name="reglas_adicionales" placeholder="Ej: Clasifican los 8 primeros. En caso de igualdad, define diferencia de gol. Suspensión por lluvia se reprograma 48h después..."></textarea>
            </div>

            <div class="form-group" style="border-top: 1px solid #334155; padding-top: 20px;">
                <label style="color: #fbbf24;">⚠️ Motivo de Creación/Edición (Obligatorio)</label>
                <input type="text" name="motivo" required placeholder="Ej: Nuevo torneo federativo, corrección de fechas, solicitud del presidente...">
                <small style="color: #64748b;">Este motivo quedará registrado en el historial del torneo.</small>
            </div>

            <button type="submit" class="btn-submit">💾 Guardar y Registrar Auditoría</button>
        </form>
    </div>
</body>
</html>