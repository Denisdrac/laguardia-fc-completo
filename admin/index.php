<?php
// FORZAR MOSTRAR ERRORES
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$coach_name = $_SESSION['user_name'] ?? 'Entrenador';

require_once '../config/config.php';

// INICIALIZAR TODAS LAS VARIABLES
$total_players = 0;
$active_today = 0;
$completion_rate = 0;
$total_sessions = 0;
$pendientes_count = 0;
$top_players = [];
$recent_activity = [];

try {
    $pdo = getDBConnection();
    
    // CONSULTA 1: Total players
    try {
        $total_players = $pdo->query("SELECT COUNT(*) FROM players WHERE estado = 'activo'")->fetchColumn();
    } catch(Exception $e) { $total_players = 0; }
    
    // CONSULTA 2: Activos hoy
    try {
        $active_today = $pdo->query("
            SELECT COUNT(DISTINCT user_id) 
            FROM workout_logs 
            WHERE DATE(created_at) = CURDATE() AND completed = 1
        ")->fetchColumn();
    } catch(Exception $e) { $active_today = 0; }
    
    // CONSULTA 3: Workout stats
    try {
        $workout_stats = $pdo->query("
            SELECT 
                COUNT(*) as total,                SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END) as completed
            FROM workout_logs
        ")->fetch();
        
        $completion_rate = $workout_stats['total'] > 0 
            ? round(($workout_stats['completed'] / $workout_stats['total']) * 100, 1) 
            : 0;
    } catch(Exception $e) { $completion_rate = 0; }
    
    // CONSULTA 4: Total sesiones
    try {
        $total_sessions = $pdo->query("
            SELECT COUNT(*) FROM workout_logs WHERE completed = 1
        ")->fetchColumn();
    } catch(Exception $e) { $total_sessions = 0; }
    
    // CONSULTA 5: PENDIENTES - LA IMPORTANTE
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total FROM users 
            WHERE role = 'player' 
            AND estado_registro = 'pendiente'
        ");
        $stmt->execute();
        $result = $stmt->fetch();
        $pendientes_count = $result['total'];
        
    } catch(Exception $e) {
        $pendientes_count = 0;
    }
    
    // CONSULTA 6: Top players
    try {
        $top_players = $pdo->query("
            SELECT 
                u.id,
                u.nombre,
                u.apellido,
                p.posicion,
                COUNT(wl.id) as sessions
            FROM users u
            LEFT JOIN players p ON u.id = p.user_id
            LEFT JOIN workout_logs wl ON u.id = wl.user_id AND wl.completed = 1
            WHERE u.role = 'player' AND u.activo = 1
            GROUP BY u.id
            ORDER BY sessions DESC
            LIMIT 5
        ")->fetchAll();
    } catch(Exception $e) { $top_players = []; }
        // CONSULTA 7: Actividad reciente
    try {
        $recent_activity = $pdo->query("
            SELECT 
                u.nombre,
                u.apellido,
                wl.tipo_rutina,
                wl.created_at
            FROM workout_logs wl
            JOIN users u ON wl.user_id = u.id
            WHERE wl.completed = 1
            ORDER BY wl.created_at DESC
            LIMIT 5
        ")->fetchAll();
    } catch(Exception $e) { $recent_activity = []; }
    
} catch (Exception $e) {
    $error_msg = "Error principal: " . $e->getMessage();
}
?>
<?php
$page_title = 'Dashboard';
$current_file = 'dashboard';
$base_path = '';
include 'includes/header.php';
?>
<style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            min-height: 100vh;
        }


        
        
        .welcome-section { margin-bottom: 30px; }
        .welcome-section h2 { 
            font-size: 32px; 
            color: white; 
            font-weight: 700; 
            margin-bottom: 8px;
            word-wrap: break-word;
        }
        .welcome-section p { color: rgba(255,255,255,0.9); font-size: 14px; }
        
        .quick-actions { display: flex; gap: 12px; margin-bottom: 30px; flex-wrap: wrap; }
        .quick-btn {
            display: flex; align-items: center; gap: 8px;
            padding: 10px 18px; background: rgba(255,255,255,0.95);
            border-radius: 10px; border: none; cursor: pointer;
            font-weight: 600; color: #2d3748; font-size: 13px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: all 0.3s; text-decoration: none;
        }
        .quick-btn:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.15); }        .quick-btn.primary { background: #1e3c72; color: white; }
        .quick-btn.success { background: #38a169; color: white; }
        .quick-btn.warning { background: #fff5f5; color: #c53030; border: 2px solid #fc8181; }
        .quick-btn.warning:hover { background: #fed7d7; }
        .quick-btn.info { background: #ebf8ff; color: #2b6cb0; border: 2px solid #90cdf4; }
        .quick-btn.info:hover { background: #bee3f8; }
        .quick-btn.purple { background: #faf5ff; color: #805ad5; border: 2px solid #d6bcfa; }
        .quick-btn.purple:hover { background: #e9d8fd; }
        
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px; margin-bottom: 30px;
        }
        .stat-card {
            background: #ffffff; border-radius: 16px;
            padding: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            transition: all 0.3s; border-top: 3px solid; cursor: pointer;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 8px 30px rgba(0,0,0,0.12); }
        .stat-card:nth-child(1) { border-top-color: #1e3c72; }
        .stat-card:nth-child(2) { border-top-color: #38a169; }
        .stat-card:nth-child(3) { border-top-color: #dd6b20; }
        .stat-card:nth-child(4) { border-top-color: #3182ce; }
        
        .stat-header { display: flex; justify-content: space-between; align-items: flex-start; }
        .stat-value { font-size: 32px; font-weight: 700; color: #1a202c; line-height: 1; margin-bottom: 4px; }
        .stat-label { color: #718096; font-size: 12px; font-weight: 500; }
        .stat-icon {
            width: 50px; height: 50px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 22px;
        }
        .stat-icon.blue { background: #ebf4ff; color: #1e3c72; }
        .stat-icon.green { background: #f0fff4; color: #38a169; }
        .stat-icon.orange { background: #fffaf0; color: #dd6b20; }
        .stat-icon.cyan { background: #e6fffa; color: #3182ce; }
        
        .content-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
            gap: 20px; margin-bottom: 30px;
        }
        .card {
            background: #ffffff; border-radius: 16px;
            padding: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        .card-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 18px; padding-bottom: 12px; border-bottom: 2px solid #e2e8f0;
        }
        .card-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; color: #1a202c; }        .card-title i { color: #1e3c72; }
        
        .list-item {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 0; border-bottom: 1px solid #e2e8f0;
        }
        .list-item:last-child { border-bottom: none; }
        .item-info { display: flex; align-items: center; gap: 12px; }
        .item-avatar {
            width: 40px; height: 40px; border-radius: 10px;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white; display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 14px;
        }
        .item-name { font-weight: 600; margin-bottom: 2px; color: #2d3748; font-size: 14px; }
        .item-meta { font-size: 12px; color: #718096; }
        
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
        
        @media(max-width: 1024px) {
            .stats-grid, .content-grid { 
                grid-template-columns: 1fr;             }
            .quick-actions { 
                flex-direction: column; 
            }
            .quick-btn { 
                justify-content: center; 
            }
            .welcome-section h2 {
                font-size: 24px;
            }
        }
    
</style>

        <div class="welcome-section">
            <h2><i class="fas fa-hand-wave" style="margin-right: 10px;"></i>Hola, <?php echo htmlspecialchars($coach_name, ENT_QUOTES, 'UTF-8'); ?>!</h2>
            <p>Resumen de actividad del club</p>        </div>

        <div class="quick-actions">
            <a href="solicitudes.php" class="quick-btn warning">
                <i class="fas fa-user-clock"></i> 
                <?php echo isset($pendientes_count) ? $pendientes_count : 0; ?> Solicitudes
            </a>
            <a href="jugadores.php" class="quick-btn primary">
                <i class="fas fa-users"></i> Ver Jugadores
            </a>
            <a href="calendario.php" class="quick-btn success">
                <i class="fas fa-calendar-plus"></i> Nueva Rutina
            </a>
        </div>

        <div class="stats-grid">
            <div class="stat-card" onclick="location.href='jugadores.php'">
                <div class="stat-header">
                    <div>
                        <div class="stat-value"><?php echo $total_players; ?></div>
                        <div class="stat-label">Jugadores Activos</div>
                    </div>
                    <div class="stat-icon blue"><i class="fas fa-users"></i></div>
                </div>
            </div>
            
            <div class="stat-card" onclick="location.href='progreso.php'">
                <div class="stat-header">
                    <div>
                        <div class="stat-value"><?php echo $active_today; ?></div>
                        <div class="stat-label">Entrenaron Hoy</div>
                    </div>
                    <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                </div>
            </div>
            
            <div class="stat-card" onclick="location.href='progreso.php'">
                <div class="stat-header">
                    <div>
                        <div class="stat-value"><?php echo $completion_rate; ?>%</div>
                        <div class="stat-label">Tasa de Finalizacion</div>
                    </div>
                    <div class="stat-icon orange"><i class="fas fa-chart-pie"></i></div>
                </div>
            </div>
            
            <div class="stat-card" onclick="location.href='progreso.php'">
                <div class="stat-header">
                    <div>
                        <div class="stat-value"><?php echo $total_sessions; ?></div>                        <div class="stat-label">Sesiones Totales</div>
                    </div>
                    <div class="stat-icon cyan"><i class="fas fa-dumbbell"></i></div>
                </div>
            </div>
        </div>

        <div class="content-grid">
            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fas fa-trophy"></i> Mas Activos</div>
                </div>
                <?php if (empty($top_players)): ?>
                    <div class="empty-state">
                        <i class="fas fa-users"></i>
                        <p>Aun no hay actividad registrada</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($top_players as $player): ?>
                    <div class="list-item">
                        <div class="item-info">
                            <div class="item-avatar">
                                <?php echo strtoupper(substr($player['nombre'], 0, 1)); ?>
                            </div>
                            <div>
                                <div class="item-name"><?php echo htmlspecialchars($player['nombre'], ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars($player['apellido'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="item-meta"><?php echo ucfirst($player['posicion'] ?? 'Jugador'); ?></div>
                            </div>
                        </div>
                        <div style="font-weight:700;color:#1e3c72;"><?php echo $player['sessions']; ?> sesiones</div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header">
                    <div class="card-title"><i class="fas fa-history"></i> Actividad Reciente</div>
                </div>
                <?php if (empty($recent_activity)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clock"></i>
                        <p>No hay actividad reciente</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($recent_activity as $activity): ?>
                    <div class="list-item">
                        <div class="item-info">
                            <div class="item-avatar" style="background:#38a169">
                                <i class="fas fa-check"></i>                            </div>
                            <div>
                                <div class="item-name"><?php echo htmlspecialchars($activity['nombre'], ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars($activity['apellido'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="item-meta"><?php echo htmlspecialchars($activity['tipo_rutina'], ENT_QUOTES, 'UTF-8'); ?> - <?php echo date('H:i', strtotime($activity['created_at'])); ?></div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    
<?php include 'includes/footer.php'; ?>
