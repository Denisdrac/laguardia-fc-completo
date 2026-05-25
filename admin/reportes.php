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
    
    // EstadÂ¨Âªsticas bÂ¨Â¢sicas
    $total_players = $pdo->query("SELECT COUNT(*) FROM players")->fetchColumn();
    $total_sessions = $pdo->query("SELECT COUNT(*) FROM workout_logs")->fetchColumn();
    $completed_sessions = $pdo->query("SELECT COUNT(*) FROM workout_logs WHERE completed = 1")->fetchColumn();
    $completion_rate = $total_sessions > 0 ? round(($completed_sessions / $total_sessions) * 100, 1) : 0;
    
    // Contar solicitudes pendientes para badge
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE activo = 0 AND role = 'player'");
    $pendientes_count = $stmt->fetchColumn();
    
} catch (Exception $e) {
    $total_players = 0;
    $total_sessions = 0;
    $completed_sessions = 0;
    $completion_rate = 0;
    $pendientes_count = 0;
}
?>
<?php
$page_title = 'Reportes';
$current_file = 'reportes';
include 'includes/header.php';
?>
<style>

        
        

        
        .page-title {
            font-size: 28px;
            color: white;
            font-weight: 700;
            margin-bottom: 30px;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            transition: all 0.3s;
            border-top: 3px solid;
            text-align: center;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        .stat-card:nth-child(1) { border-top-color: #1e3c72; }
        .stat-card:nth-child(2) { border-top-color: #38a169; }
        .stat-card:nth-child(3) { border-top-color: #dd6b20; }
        .stat-card:nth-child(4) { border-top-color: #805ad5; }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin: 0 auto 15px;
        }
        .stat-icon.blue { background: #ebf4ff; color: #1e3c72; }
        .stat-icon.green { background: #f0fff4; color: #38a169; }
        .stat-icon.orange { background: #fffaf0; color: #dd6b20; }
        .stat-icon.purple { background: #faf5ff; color: #805ad5; }
        
        .stat-value {
            font-size: 36px;
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 8px;
        }
        .stat-label {
            color: #718096;
            font-size: 14px;
            font-weight: 500;
        }
        
        /* FAB */
        .fab-container { 
            position: fixed; bottom: 20px; right: 20px; 
            display: flex; flex-direction: column; gap: 10px; 
            z-index: 999; 
        }
        .fab { 
            width: 45px; height: 45px; border-radius: 12px; 
            border: none; cursor: pointer; font-size: 18px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.3); 
            transition: all 0.3s; 
            display: flex; align-items: center; justify-content: center; 
            color: white; text-decoration: none; 
        }
        .fab:hover { transform: translateY(-3px); }
        .fab-primary { background: #1e3c72; }
        .fab-primary:hover { background: #162e5a; }
        .fab-success { background: #38a169; }
        .fab-success:hover { background: #2f855a; }
        
        /* Responsive Mobile */
        @media(max-width: 1024px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    
</style>

        <h2 class="page-title"><i class="fas fa-file-alt"></i> Reportes y Estadisticas</h2>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fas fa-users"></i></div>
                <div class="stat-value"><?php echo $total_players; ?></div>
                <div class="stat-label">Jugadores Registrados</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-dumbbell"></i></div>
                <div class="stat-value"><?php echo $total_sessions; ?></div>
                <div class="stat-label">Total Entrenamientos</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange"><i class="fas fa-check-circle"></i></div>
                <div class="stat-value"><?php echo $completed_sessions; ?></div>
                <div class="stat-label">Completados</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon purple"><i class="fas fa-percentage"></i></div>
                <div class="stat-value"><?php echo $completion_rate; ?>%</div>
                <div class="stat-label">Tasa de Completitud</div>
            </div>
        </div>
    
<?php include 'includes/footer.php'; ?>
