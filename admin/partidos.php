<?php
// FORZAR UTF-8 - SOLO LETRAS CORRECTAS
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

// Verificar permisos
$admin_name = $_SESSION['user_name'] ?? 'Administrador';
$admin_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? '';

if ($user_role !== 'admin' && $user_role !== 'fixture_manager') {
    header('Location: ../login.php');
    exit;
}

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    // Obtener partidos
    $stmt = $pdo->query("SELECT * FROM partidos ORDER BY fecha_partido ASC, hora_partido ASC");
    $partidos = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $partidos = array();
}

// Procesar acciones
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if ($_POST['action'] === 'agregar_partido') {
            $categoria = trim($_POST['categoria']);
            $equipo_visitante = trim($_POST['equipo_visitante']);
            $fecha = $_POST['fecha_partido'];
            $hora = $_POST['hora_partido'];
            $cancha = trim($_POST['cancha']);
            
            if(empty($categoria) || empty($equipo_visitante) || empty($fecha) || empty($hora) || empty($cancha)) {
                throw new Exception("Todos los campos son obligatorios");
            }
                        $stmt = $pdo->prepare("INSERT INTO partidos (categoria, equipo_local, equipo_visitante, fecha_partido, hora_partido, cancha, created_by) VALUES (?, 'La Guardia FC', ?, ?, ?, ?, ?)");
            $stmt->execute([$categoria, $equipo_visitante, $fecha, $hora, $cancha, $admin_id]);
            $success_msg = "Partido agregado correctamente";
            
        } elseif ($_POST['action'] === 'eliminar_partido') {
            $partido_id = (int)$_POST['partido_id'];
            $stmt = $pdo->prepare("DELETE FROM partidos WHERE id = ?");
            $stmt->execute([$partido_id]);
            $success_msg = "Partido eliminado";
        }
    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

$success_msg = isset($success_msg) ? $success_msg : '';
$error_msg = isset($error_msg) ? $error_msg : '';
?>
<?php
$page_title = 'Partidos';
$current_file = 'partidos';
include 'includes/header.php';
?>
<style>

        :root {
            --azul: #1e5f8e;
            --azul-oscuro: #0d3b5c;
            --verde: #1b6b42;
            --verde-oscuro: #0f4d2e;
            --naranja: #d97706;
            --bg-gradient: linear-gradient(135deg, #0d3b5c 0%, #1b6b42 100%);
            --card-bg: #ffffff;
            --text-primary: #1e293b;
            --text-secondary: #64748b;
            --border: #e2e8f0;
            --radius: 16px;
            --radius-sm: 12px;
        }
        
        
        
        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-gradient);
            min-height: 100vh;
            color: var(--text-primary);
        }
        

        .page-header h1 {
            font-size: 28px;            color: white;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .page-header p {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
        }
        
        .card {
            background: var(--card-bg);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            margin-bottom: 24px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }
        
        .form-group {
            margin-bottom: 16px;
        }
        
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 14px;
        }
        
        .form-control {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid var(--border);
            border-radius: var(--radius-sm);
            font-size: 14px;
        }
        
        .form-control:focus {
            border-color: var(--azul);
            outline: none;
        }
        
        .btn {
            padding: 12px 24px;            border: none;
            border-radius: var(--radius-sm);
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
            font-size: 14px;
        }
        
        .btn-primary {
            background: var(--azul);
            color: white;
        }
        
        .btn-primary:hover {
            background: var(--azul-oscuro);
        }
        
        .btn-danger {
            background: #ef4444;
            color: white;
        }
        
        .alert {
            padding: 14px 18px;
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
        }
        
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        
        .partido-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px;
            background: #f8fafc;
            border-radius: var(--radius-sm);
            margin-bottom: 12px;
            border-left: 4px solid var(--verde);
        }
        
        .partido-info h4 {
            font-size: 15px;
            margin-bottom: 4px;
        }
                .partido-info p {
            font-size: 13px;
            color: var(--text-secondary);
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-secondary);
        }
        
        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }
        
        @media (max-width: 1024px) {
    
</style>

        <div class="page-header">
            <h1><i class="fas fa-calendar-alt"></i> Gestion de Partidos</h1>
            <p>Agrega y administra los proximos encuentros</p>
        </div>
        <?php if($success_msg): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success_msg); ?>
        </div>
        <?php endif; ?>
        
        <?php if($error_msg): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_msg); ?>
        </div>
        <?php endif; ?>

        <!-- Formulario para agregar partido -->
        <div class="card">
            <h3 style="margin-bottom: 20px; color: var(--azul);"><i class="fas fa-plus-circle"></i> Agregar Nuevo Partido</h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="agregar_partido">
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Categoria</label>
                        <input type="text" name="categoria" class="form-control" required placeholder="Ej: ACF - Sub 10">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Equipo Visitante</label>
                        <input type="text" name="equipo_visitante" class="form-control" required placeholder="Ej: Deportivo XYZ">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Fecha del Partido</label>
                        <input type="date" name="fecha_partido" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Hora</label>
                        <input type="time" name="hora_partido" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Cancha</label>
                        <input type="text" name="cancha" class="form-control" required placeholder="Ej: Cancha Principal">
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Guardar Partido                </button>
            </form>
        </div>

        <!-- Lista de partidos -->
        <div class="card">
            <h3 style="margin-bottom: 20px; color: var(--azul);"><i class="fas fa-list"></i> Partidos Programados</h3>
            
            <?php if(empty($partidos)): ?>
            <div class="empty-state">
                <i class="fas fa-calendar-times"></i>
                <p>No hay partidos programados</p>
            </div>
            <?php else: ?>
                <?php 
                $fecha_actual = '';
                foreach($partidos as $p): 
                    $fecha_partido = date('d/m/Y', strtotime($p['fecha_partido']));
                    if($fecha_partido !== $fecha_actual):
                        $fecha_actual = $fecha_partido;
                ?>
                <h4 style="color: var(--verde); margin: 20px 0 12px 0; padding-bottom: 8px; border-bottom: 2px solid var(--border);">
                    <i class="fas fa-calendar-day"></i> <?php echo $fecha_partido; ?>
                </h4>
                <?php endif; ?>
                
                <div class="partido-item">
                    <div class="partido-info">
                        <h4><?php echo htmlspecialchars($p['categoria']); ?></h4>
                        <p><strong>La Guardia FC</strong> vs <strong><?php echo htmlspecialchars($p['equipo_visitante']); ?></strong></p>
                        <p><i class="fas fa-clock"></i> <?php echo date('H:i', strtotime($p['hora_partido'])); ?> hrs | <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($p['cancha']); ?></p>
                    </div>
                    <form method="POST" style="display: inline;" id="formEliminar_<?php echo $p['id']; ?>">
                        <input type="hidden" name="action" value="eliminar_partido">
                        <input type="hidden" name="partido_id" value="<?php echo $p['id']; ?>">
                        <button type="button" class="btn btn-danger" style="padding: 8px 12px; font-size: 12px;" onclick="confirmarEliminar(<?php echo $p['id']; ?>)">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    
<!-- Modal Confirmar -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3><i class="fas fa-trash-alt" style="color:#ef4444;"></i> Eliminar partido</h3>
      <button class="modal-close" onclick="closeModal('modalConfirmar')">&times;</button>
    </div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i class="fas fa-exclamation-triangle" style="font-size:48px;color:#ef4444;margin-bottom:15px;display:block;"></i>
      <p style="color:#475569;margin-bottom:24px;font-size:15px;">¿Eliminar este partido permanentemente?</p>
      <div style="display:flex;gap:10px;justify-content:center;">
        <button class="btn btn-outline" onclick="closeModal('modalConfirmar')">Cancelar</button>
        <button class="btn btn-danger" id="confirmarEliminarBtn" onclick="ejecutarEliminar()"><i class="fas fa-trash"></i> Eliminar</button>
      </div>
    </div>
  </div>
</div>
<script>
var partidoIdEliminar = null;
function confirmarEliminar(partidoId) {
  partidoIdEliminar = partidoId;
  openModal('modalConfirmar');
}
function ejecutarEliminar() {
  if (partidoIdEliminar) {
    document.getElementById('formEliminar_' + partidoIdEliminar).submit();
  }
}
</script>
<?php include 'includes/footer.php'; ?>
