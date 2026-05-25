<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

$admin_name = $_SESSION['user_name'] ?? 'Administrador';
require_once '../../config/config.php';

try {
    $pdo = getDBConnection();
    
    // Obtener torneos
    $stmt = $pdo->query("
        SELECT t.*, 
               (SELECT COUNT(*) FROM torneo_equipos WHERE torneo_id = t.id) as total_equipos,
               (SELECT COUNT(*) FROM partidos WHERE torneo_id = t.id) as total_partidos
        FROM torneos t
        ORDER BY t.fecha_creacion DESC
    ");
    $torneos = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $torneos = [];
}
?>
<?php
$page_title = 'Ver Torneo';
$current_file = 'torneo_ver';
$base_path = '../';
include '../includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); min-height: 100vh; }
        .page-title { font-size: 28px; color: white; font-weight: 700; display: flex; align-items: center; gap: 12px; }
        .page-subtitle { color: rgba(255,255,255,0.9); font-size: 14px; }
        .back-link { display: inline-flex; align-items: center; gap: 8px; color: rgba(255,255,255,0.8); text-decoration: none; margin-bottom: 20px; font-weight: 600; }
        .back-link:hover { color: white; }
        .tournaments-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 20px; }
        .tournament-card { background: white; border-radius: 16px; padding: 24px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); transition: all 0.3s; cursor: pointer; }
        .tournament-card:hover { transform: translateY(-5px); box-shadow: 0 8px 25px rgba(0,0,0,0.12); }
        .tournament-header { display: flex; justify-content: space-between; align-items: start; margin-bottom: 15px; }
        .tournament-title { font-size: 18px; font-weight: 700; color: #1e3c72; margin-bottom: 5px; }
        .tournament-badge { padding: 4px 12px; border-radius: 12px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .badge-config { background: #fef3c7; color: #92400e; }
        .badge-curso { background: #dbeafe; color: #1e40af; }
        .badge-finalizado { background: #d1fae5; color: #065f46; }
        .tournament-info { font-size: 13px; color: #718096; margin-bottom: 8px; }
        .tournament-stats { display: flex; gap: 15px; margin-top: 15px; padding-top: 15px; border-top: 1px solid #e2e8f0; }
        .stat { text-align: center; }
        .stat-value { font-size: 20px; font-weight: 700; color: #1e3c72; }
        .stat-label { font-size: 11px; color: #718096; }
        .btn { padding: 10px 20px; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; }
        .btn-primary { background: #1e3c72; color: white; }
        .btn-primary:hover { background: #162e5a; }
        .empty-state { text-align: center; padding: 60px 20px; color: rgba(255,255,255,0.8); }
        .empty-state i { font-size: 64px; margin-bottom: 16px; opacity: 0.3; }
        @media(max-width: 1024px) {
        }
    
</style>

        <a href="index.php" class="back-link"><i class="fas fa-arrow-left"></i> Volver al Calendario</a>
        
        <div class="page-header">
            <div>
                <h1 class="page-title"><i class="fas fa-trophy"></i> Torneos Independientes</h1>
                <p class="page-subtitle">Gestiona los torneos donde participa La Guardia FC</p>
            </div>
            <a href="torneo_crear.php" class="btn btn-primary">
                <i class="fas fa-plus-circle"></i> Crear Nuevo Torneo
            </a>
        </div>

        <?php if (empty($torneos)): ?>
        <div class="empty-state">
            <i class="fas fa-trophy"></i>
            <h3>No hay torneos creados</h3>
            <p>Crea tu primer torneo para comenzar</p>
            <a href="torneo_crear.php" class="btn btn-primary" style="margin-top: 20px;">
                <i class="fas fa-plus-circle"></i> Crear Torneo
            </a>
        </div>
        <?php else: ?>        <div class="tournaments-grid">
            <?php foreach ($torneos as $torneo): 
                $badge_class = 'badge-config';
                if ($torneo['estado'] === 'en_curso') $badge_class = 'badge-curso';
                elseif ($torneo['estado'] === 'finalizado') $badge_class = 'badge-finalizado';
            ?>
            <div class="tournament-card" onclick="window.location.href='torneo_detalle.php?id=<?php echo $torneo['id']; ?>'">
                <div class="tournament-header">
                    <div>
                        <div class="tournament-title"><?php echo htmlspecialchars($torneo['nombre']); ?></div>
                        <div class="tournament-info">
                            <?php if ($torneo['categoria']): ?>
                                <i class="fas fa-tag"></i> <?php echo htmlspecialchars($torneo['categoria']); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="tournament-badge <?php echo $badge_class; ?>">
                        <?php echo ucfirst(str_replace('_', ' ', $torneo['estado'])); ?>
                    </span>
                </div>
                
                <div class="tournament-info">
                    <i class="fas fa-calendar"></i> 
                    <?php 
                    if ($torneo['fecha_inicio'] && $torneo['fecha_fin']) {
                        echo date('d/m/Y', strtotime($torneo['fecha_inicio'])) . ' - ' . date('d/m/Y', strtotime($torneo['fecha_fin']));
                    } else {
                        echo 'Sin fechas definidas';
                    }
                    ?>
                </div>
                
                <div class="tournament-stats">
                    <div class="stat">
                        <div class="stat-value"><?php echo $torneo['total_equipos']; ?></div>
                        <div class="stat-label">Equipos</div>
                    </div>
                    <div class="stat">
                        <div class="stat-value"><?php echo $torneo['total_partidos']; ?></div>
                        <div class="stat-label">Partidos</div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    
<?php include '../includes/footer.php'; ?>
