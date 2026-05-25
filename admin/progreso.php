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

$coach_name = $_SESSION['user_name'] ?? 'Administrador';

try {
    require_once '../config/config.php';
    $pdo = getDBConnection();
    
    // Contar solicitudes pendientes para el badge
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetch()['total'];
    
    // Obtener progreso de jugadores con mÂ¨Â¢s datos
    $stmt = $pdo->query("
        SELECT 
            p.id, 
            u.nombre, 
            u.apellido, 
            u.activo,
            p.posicion,
            p.peso_actual,
            p.altura,
            COUNT(wl.id) as total_sessions,
            SUM(CASE WHEN wl.completed = 1 THEN 1 ELSE 0 END) as completed
        FROM players p
        JOIN users u ON p.user_id = u.id
        LEFT JOIN workout_logs wl ON p.id = wl.player_id
        GROUP BY p.id
        ORDER BY completed DESC, u.apellido ASC
    ");
    $players_progress = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
    $pendientes_count = 0;
    $players_progress = [];
}
?>
<?php
$page_title = 'Progreso';
$current_file = 'progreso';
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
        }
        
        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        
        /* Progress Cards */
        .progress-card { 
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            transition: all 0.3s;
        }
        .progress-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        .progress-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .player-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .player-avatar {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 18px;
        }
        .player-name {
            font-weight: 700;
            color: #1a202c;
            font-size: 16px;
        }
        .player-pos {
            font-size: 12px;
            color: #718096;
        }
        .badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            display: inline-block;
        }
        .badge-success { background: #c6f6d5; color: #22543d; }
        .badge-warning { background: #fef3c7; color: #975a16; }
        .badge-secondary { background: #e2e8f0; color: #4a5568; }
        
        .player-stats {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
            font-size: 12px;
            color: #4a5568;
            flex-wrap: wrap;
        }
        .player-stats span {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .progress-bar {
            height: 10px;
            background: #e2e8f0;
            border-radius: 5px;
            overflow: hidden;
            margin: 10px 0;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #38a169, #2f855a);
            transition: width 0.5s ease;
            border-radius: 5px;
        }
        
        .stats-row {
            display: flex;
            gap: 12px;
            margin-top: 12px;
            flex-wrap: wrap;
        }
        .stat-mini {
            flex: 1;
            min-width: 80px;
            text-align: center;
            padding: 12px;
            background: #f7fafc;
            border-radius: 10px;
        }
        .stat-value {
            font-size: 20px;
            font-weight: 700;
            color: #1e3c72;
        }
        .stat-label {
            font-size: 11px;
            color: #718096;
            text-transform: uppercase;
            margin-top: 4px;
        }
        
        .fab-container {
            position: fixed;
            bottom: 20px;
            right: 20px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            z-index: 999;
        }
        .fab {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            border: none;
            cursor: pointer;
            font-size: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.3);
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-decoration: none;
        }
        .fab:hover { transform: translateY(-3px); }
        .fab-primary { background: #1e3c72; }
        .fab-success { background: #38a169; }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: rgba(255,255,255,0.8);
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.3;
        }
        
        /* Responsive Mobile */
        @media(max-width: 1024px) {
            .progress-header { flex-direction: column; align-items: flex-start; }
            .fab-container { bottom: 15px; right: 15px; }
        }
    
</style>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-chart-line"></i> Progreso de Jugadores</h2>
        </div>

        <?php if (empty($players_progress)): ?>
            <div class="empty-state">
                <i class="fas fa-chart-line"></i>
                <p>No hay datos de progreso disponibles</p>
            </div>
        <?php else: ?>
            <?php foreach ($players_progress as $player): 
                $rate = $player['total_sessions'] > 0 ? round(($player['completed'] / $player['total_sessions']) * 100) : 0;
                $badge_class = $rate >= 70 ? 'badge-success' : ($rate >= 40 ? 'badge-warning' : 'badge-secondary');
            ?>
            <div class="progress-card">
                <div class="progress-header">
                    <div class="player-info">
                        <div class="player-avatar">
                            <?php echo strtoupper(substr($player['nombre'], 0, 1)); ?>
                        </div>
                        <div>
                            <div class="player-name"><?php echo htmlspecialchars($player['nombre'], ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars($player['apellido'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="player-pos"><?php echo ucfirst($player['posicion'] ?? 'Jugador'); ?></div>
                        </div>
                    </div>
                    <span class="badge <?php echo $badge_class; ?>"><?php echo $rate; ?>%</span>
                </div>
                
                <div class="player-stats">
                    <?php if($player['peso_actual']): ?>
                        <span><i class="fas fa-weight"></i> <?php echo $player['peso_actual']; ?> kg</span>
                    <?php endif; ?>
                    <?php if($player['altura']): ?>
                        <span><i class="fas fa-ruler-vertical"></i> <?php echo $player['altura']; ?> m</span>
                    <?php endif; ?>
                    <span>
                        <i class="fas fa-circle" style="font-size:8px;color:<?php echo $player['activo'] ? '#38a169' : '#e53e3e'; ?>"></i> 
                        <?php echo $player['activo'] ? 'Activo' : 'Inactivo'; ?>
                    </span>
                </div>
                
                <div class="progress-bar">
                    <div class="progress-fill" style="width: <?php echo $rate; ?>%"></div>
                </div>
                
                <div class="stats-row">
                    <div class="stat-mini">
                        <div class="stat-value"><?php echo $player['total_sessions']; ?></div>
                        <div class="stat-label">Total</div>
                    </div>
                    <div class="stat-mini">
                        <div class="stat-value"><?php echo $player['completed']; ?></div>
                        <div class="stat-label">Completadas</div>
                    </div>
                    <div class="stat-mini">
                        <div class="stat-value"><?php echo $player['total_sessions'] - $player['completed']; ?></div>
                        <div class="stat-label">Pendientes</div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    
<?php include 'includes/footer.php'; ?>
