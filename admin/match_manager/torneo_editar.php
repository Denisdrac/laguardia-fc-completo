<?php
session_start();
if (!isset($_SESSION['user_id'])) { header('Location: ../../login.php'); exit; }
require_once '../../config/config.php';
$pdo = getDBConnection();

$torneo_id = $_GET['id'] ?? null;
if (!$torneo_id) { header('Location: torneo_ver.php'); exit; }

$success = ''; $error = '';

// Obtener datos actuales del torneo
$stmt = $pdo->prepare("SELECT * FROM torneos WHERE id = ?");
$stmt->execute([$torneo_id]);
$torneo = $stmt->fetch();

if (!$torneo) { header('Location: torneo_ver.php'); exit; }

// Decodificar config si existe
$config = $torneo['reglas_config'] ? json_decode($torneo['reglas_config'], true) : ['enfrentamientos' => 'ida'];

// PROCESO DE GUARDADO
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $nuevo_nombre = trim($_POST['nombre']);
        $nuevo_tipo = $_POST['tipo'];
        $nuevas_reglas_libres = trim($_POST['reglas_adicionales']);
        $nuevo_enfrentamiento = $_POST['enfrentamientos'];
        $motivo = trim($_POST['motivo']); // MOTIVO DE LA VENTANA EMERGENTE

        if (empty($motivo)) {
            throw new Exception("Es obligatorio indicar el motivo del cambio.");
        }

        $nueva_config = json_encode(['enfrentamientos' => $nuevo_enfrentamiento]);

        // 1. Actualizar Torneo
        $stmt = $pdo->prepare("
            UPDATE torneos SET 
                nombre = ?, tipo = ?, 
                reglas_config = ?, reglas_adicionales = ? 
            WHERE id = ?
        ");
        $stmt->execute([$nuevo_nombre, $nuevo_tipo, $nueva_config, $nuevas_reglas_libres, $torneo_id]);

        // 2. Registrar en Auditoría (Log)
        $log_stmt = $pdo->prepare("
            INSERT INTO torneo_audit_log (torneo_id, campo_modificado, valor_anterior, valor_nuevo, motivo, usuario_id) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        // Ejemplo de log para nombre
        if ($torneo['nombre'] !== $nuevo_nombre) {
            $log_stmt->execute([$torneo_id, 'Nombre', $torneo['nombre'], $nuevo_nombre, $motivo, $_SESSION['user_id']]);
        }
        // Log general de reglas
        $log_stmt->execute([$torneo_id, 'Reglas/Config', 'Anterior', 'Actualizado', $motivo, $_SESSION['user_id']]);

        $success = "✅ Torneo actualizado correctamente. Motivo registrado.";
        
        // Refrescar datos para mostrar los nuevos
        $stmt->execute([$torneo_id]);
        $torneo = $stmt->fetch();
        $config = json_decode($torneo['reglas_config'], true);

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Torneo</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; padding: 20px; }
        .card { background: #1e293b; padding: 30px; border-radius: 16px; max-width: 700px; margin: 0 auto; border: 1px solid #334155; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; border-bottom: 1px solid #334155; padding-bottom: 15px; }
        .btn-back { color: #94a3b8; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; color: #94a3b8; font-size: 14px; }
        input, select, textarea { width: 100%; padding: 12px; background: #0f172a; border: 1px solid #334155; color: white; border-radius: 8px; font-size: 15px; }
        textarea { min-height: 100px; resize: vertical; }
        
        .audit-box { background: #2c1e1e; border: 1px solid #7f1d1d; padding: 15px; border-radius: 8px; margin-top: 20px; }
        .audit-box label { color: #fca5a5; font-weight: bold; }
        
        .btn-save { width: 100%; padding: 15px; background: #10b981; color: white; border: none; border-radius: 10px; font-weight: bold; font-size: 16px; cursor: pointer; margin-top: 10px; }
        .btn-save:hover { background: #059669; }
        
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #064e3b; color: #6ee7b7; border: 1px solid #10b981; }
        .alert-error { background: #7f1d1d; color: #fca5a5; border: 1px solid #ef4444; }
    </style>
</head>
<body>
    <div class="card">
        <div class="header">
            <a href="torneo_detalle.php?id=<?php echo $torneo_id; ?>" class="btn-back"><i class="fas fa-arrow-left"></i> Volver</a>
            <h2 style="margin:0; color:#38bdf8;">✏️ Editar Torneo</h2>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" id="editForm">
            <div class="form-group">
                <label>Nombre del Torneo</label>
                <input type="text" name="nombre" value="<?php echo htmlspecialchars($torneo['nombre']); ?>" required>
            </div>

            <div class="form-group">
                <label>Tipo de Competición</label>
                <select name="tipo">
                    <option value="liga" <?php echo $torneo['tipo'] == 'liga' ? 'selected' : ''; ?>>Liga</option>
                    <option value="copa" <?php echo $torneo['tipo'] == 'copa' ? 'selected' : ''; ?>>Copa</option>
                    <option value="mixto" <?php echo $torneo['tipo'] == 'mixto' ? 'selected' : ''; ?>>Mixto</option>
                </select>
            </div>

            <div class="form-group">
                <label>Reglas de Enfrentamiento (Configuración)</label>
                <select name="enfrentamientos">
                    <option value="ida" <?php echo $config['enfrentamientos'] == 'ida' ? 'selected' : ''; ?>>Solo Ida</option>
                    <option value="vuelta" <?php echo $config['enfrentamientos'] == 'vuelta' ? 'selected' : ''; ?>>Ida y Vuelta</option>
                </select>
            </div>

            <div class="form-group">
                <label>Reglas Adicionales (Texto Libre)</label>
                <textarea name="reglas_adicionales" placeholder="Ej: Clasifican los 4 primeros..."><?php echo htmlspecialchars($torneo['reglas_adicionales'] ?? ''); ?></textarea>
            </div>

            <!-- VENTANA DE AUDITORÍA (MOTIVO) -->
            <div class="audit-box">
                <label><i class="fas fa-exclamation-triangle"></i> MOTIVO DEL CAMBIO (Obligatorio)</label>
                <input type="text" name="motivo" id="motivoInput" placeholder="¿Por qué estás editando este torneo? (Ej: Corregir nombre, cambiar a ida y vuelta)" required>
            </div>

            <button type="submit" class="btn-save"><i class="fas fa-save"></i> Guardar Cambios</button>
        </form>
    </div>

    <script>
        // Script simple para asegurar que no se envíe vacío
        document.getElementById('editForm').addEventListener('submit', function(e) {
            const motivo = document.getElementById('motivoInput').value;
            if (motivo.trim() === '') {
                e.preventDefault();
                alert("⚠️ ATENCIÓN:\n\nPara realizar cambios en un torneo oficial, es obligatorio registrar el motivo.\n\nPor favor, escribe la razón del cambio.");
                document.getElementById('motivoInput').focus();
            }
        });
    </script>
</body>
</html>