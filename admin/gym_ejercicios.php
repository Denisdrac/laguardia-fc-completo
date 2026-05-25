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

$coach_name = $_SESSION['user_name'] ?? 'Entrenador';

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    // Obtener lista de ejercicios
    $stmt = $pdo->query("SELECT * FROM ejercicios ORDER BY grupo_muscular, nombre ASC");
    $ejercicios = $stmt->fetchAll();
    
    // Solicitudes pendientes (para badge)
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $ejercicios = array();
    $pendientes_count = 0;
}

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'agregar') {
        try {
            $nombre = trim($_POST['nombre']);
            $grupo = $_POST['grupo'];
            $nivel = $_POST['nivel'];
            
            $stmt = $pdo->prepare("INSERT INTO ejercicios (nombre, grupo_muscular, descripcion) VALUES (?, ?, ?)");
            $stmt->execute(array($nombre, $grupo, $nivel));
            header('Location: ejercicios.php?success=1');
            exit;
        } catch (Exception $e) {
            $error_msg = "Error al guardar";
        }
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'eliminar') {
        try {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM ejercicios WHERE id = ?");
            $stmt->execute(array($id));
            header('Location: ejercicios.php?success=1');
            exit;
        } catch (Exception $e) {
            $error_msg = "Error al eliminar";
        }
    }
}

$success_msg = isset($_GET['success']) ? "Operacion realizada con exito" : '';
?>
<?php
$page_title = 'Ejercicios';
$current_file = 'ejercicios';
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
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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
        .form-control, .form-select {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
        }
        .form-control:focus, .form-select:focus {
            border-color: #1e3c72;
            outline: none;
        }
        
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
        .btn-sm { padding: 6px 12px; font-size: 12px; }
        .btn-danger { background: #e53e3e; color: white; }
        .btn-danger:hover { background: #c53030; transform: translateY(-2px); }
        .btn-youtube { background: #FF0000; color: white; padding: 6px 12px; font-size: 12px; border-radius: 20px; }
        .btn-youtube:hover { background: #cc0000; }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            text-align: left;
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 14px;
        }
        th {
            color: #718096;
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 600;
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
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-dumbbell"></i> Biblioteca de Ejercicios</h2>
            <p class="page-subtitle">Gestiona los ejercicios para las rutinas de entrenamiento</p>
        </div>

        <?php if($success_msg): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>
        <?php if(isset($error_msg) && $error_msg): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endif; ?>

        <div class="card">
            <h3>Agregar Nuevo Ejercicio</h3>
            <form method="POST">
                <input type="hidden" name="action" value="agregar">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Nombre del Ejercicio</label>
                        <input type="text" name="nombre" class="form-control" placeholder="Ej: Sentadilla Libre" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Grupo Muscular</label>
                        <select name="grupo" class="form-select" required>
                            <option value="Calentamiento">Calentamiento</option>
                            <option value="Pecho">Pecho</option>
                            <option value="Espalda">Espalda</option>
                            <option value="Hombros">Hombros</option>
                            <option value="Biceps">Biceps</option>
                            <option value="Triceps">Triceps</option>
                            <option value="Piernas">Piernas</option>
                            <option value="Gluteos">Gluteos</option>
                            <option value="Abdomen">Abdomen</option>
                            <option value="Core">Core</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Dificultad</label>
                        <select name="nivel" class="form-select">
                            <option value="Basico">Basico</option>
                            <option value="Intermedio">Intermedio</option>
                            <option value="Avanzado">Avanzado</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Guardar Ejercicio
                </button>
            </form>
        </div>

        <div class="card">
            <h3>Lista de Ejercicios (<?php echo count($ejercicios); ?>)</h3>
            
            <?php if(empty($ejercicios)): ?>
            <div class="empty-state">
                <i class="fas fa-dumbbell"></i>
                <p>No hay ejercicios registrados aun</p>
            </div>
            <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Grupo</th>
                        <th>Dificultad</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($ejercicios as $e): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($e['nombre'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                        <td>
                            <span style="background:#e2e8f0; padding:4px 10px; border-radius:15px; font-size:12px;">
                                <?php echo htmlspecialchars($e['grupo_muscular'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($e['descripcion'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <a href="https://www.youtube.com/results?search_query=<?php echo urlencode($e['nombre'] . ' tecnica correcta'); ?>" 
                               target="_blank" class="btn-youtube">
                                <i class="fab fa-youtube"></i> Ver Video
                            </a>
                            <form method="POST" style="display:inline; margin-left:5px;" id="formEliminar_<?php echo $e['id']; ?>">
                                <input type="hidden" name="action" value="eliminar">
                                <input type="hidden" name="id" value="<?php echo $e['id']; ?>">
                                <button type="button" class="btn btn-danger btn-sm" onclick="confirmarEliminar(<?php echo $e['id']; ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    
<!-- Modal Confirmar -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3><i class="fas fa-trash-alt" style="color:#ef4444;"></i> Eliminar ejercicio</h3>
      <button class="modal-close" onclick="closeModal('modalConfirmar')">&times;</button>
    </div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i class="fas fa-exclamation-triangle" style="font-size:48px;color:#ef4444;margin-bottom:15px;display:block;"></i>
      <p style="color:#475569;margin-bottom:24px;font-size:15px;">¿Eliminar este ejercicio permanentemente?</p>
      <div style="display:flex;gap:10px;justify-content:center;">
        <button class="btn btn-outline" onclick="closeModal('modalConfirmar')">Cancelar</button>
        <button class="btn btn-danger" onclick="ejecutarEliminar()"><i class="fas fa-trash"></i> Eliminar</button>
      </div>
    </div>
  </div>
</div>
<script>
var eliminarId = null;
function confirmarEliminar(id) { eliminarId = id; openModal('modalConfirmar'); }
function ejecutarEliminar() { if (eliminarId) document.getElementById('formEliminar_' + eliminarId).submit(); }
</script>
<?php include 'includes/footer.php'; ?>
