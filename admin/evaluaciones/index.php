<?php
error_reporting(E_ALL); ini_set('display_errors', 1);
session_start(); if(!isset($_SESSION['user_id'])) { header('Location: ../login.php'); exit; }
try { $pdo = new PDO("mysql:host=localhost;dbname=eytsrl_laguardia", "root", ""); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); } catch(Exception $e) { die("Error BD: ".$e->getMessage()); }

// Estadísticas rápidas
$stats = [
    'activas' => $pdo->query("SELECT COUNT(*) FROM evaluation_sessions WHERE activo=1 AND fecha_fin > NOW()")->fetchColumn(),
    'completadas' => $pdo->query("SELECT COUNT(DISTINCT session_id) FROM evaluation_results WHERE completed_at IS NOT NULL")->fetchColumn(),
    'pendientes' => $pdo->query("SELECT COUNT(DISTINCT es.id) FROM evaluation_sessions es LEFT JOIN evaluation_results er ON es.id = er.session_id WHERE es.activo=1 AND er.id IS NULL")->fetchColumn(),
    'tipos' => $pdo->query("SELECT COUNT(*) FROM evaluation_types WHERE activo=1")->fetchColumn()
];

// Sesiones activas con info completa
$sessions = $pdo->query("
    SELECT es.*, et.nombre as type_nombre, et.tipo_evaluacion, et.categoria,
           COUNT(er.id) as completados, 
           (SELECT COUNT(*) FROM evaluation_assignment_players eap WHERE eap.session_id = es.id) as total_asignados
    FROM evaluation_sessions es
    JOIN evaluation_types et ON es.evaluation_type_id = et.id
    WHERE es.activo = 1
    GROUP BY es.id
    ORDER BY es.fecha_fin ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Evaluaciones</title>
<style>
:root{--p:#0f5132;--bg:#f8f9fa;--a:#d4a373;--s:#2b2d42}
*{box-sizing:border-box;margin:0;padding:0;font-family:sans-serif}
body{background:var(--bg);display:flex;min-height:100vh}
.sidebar{width:240px;background:var(--s);color:#fff;position:fixed;top:0;left:0;bottom:0;padding:20px 0}
.brand{padding:20px;font-weight:bold;color:var(--a);text-align:center}
.nav-item{padding:12px 20px;display:block;color:rgba(255,255,255,0.7);text-decoration:none}
.nav-item:hover,.nav-item.active{background:rgba(255,255,255,0.1);color:#fff;border-left:3px solid var(--a)}
.main{margin-left:240px;flex:1;padding:20px}
.header{display:flex;justify-content:space-between;align-items:center;margin-bottom:30px}
h2{color:var(--p)}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;margin-bottom:30px}
.stat{background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 5px rgba(0,0,0,0.05)}
.stat-num{font-size:32px;font-weight:bold;color:var(--p)}
.stat-label{font-size:14px;color:#666;margin-top:5px}
.badge{display:inline-block;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:700;text-transform:uppercase;margin-left:10px}
.badge-fisica{background:#e3f2fd;color:#1976d2}
.badge-tecnica{background:#f3e5f5;color:#7b1fa2}
.badge-academica{background:#e8f5e9;color:#388e3c}
.card{background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 5px rgba(0,0,0,0.05);margin-bottom:20px}
.session{border-left:4px solid var(--p);padding:15px;margin:15px 0;background:#f8f9fa;border-radius:4px}
.session-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}
.session-title{font-weight:bold;font-size:16px;color:var(--p)}
.progress-bar{height:8px;background:#e0e0e0;border-radius:4px;overflow:hidden;margin:10px 0}
.progress-fill{height:100%;background:#4caf50;transition:width 0.3s}
.btn{padding:8px 15px;border:none;border-radius:5px;cursor:pointer;text-decoration:none;font-weight:bold;display:inline-block}
.btn-p{background:var(--p);color:#fff}
.btn-s{background:#eee;color:#333;margin-left:10px}
@media(max-width:768px){.sidebar{display:none}.main{margin-left:0}}
</style>
</head><body>
<aside class="sidebar">
<div class="brand">La Guardia FC<br><small style="font-size:12px">Panel del Entrenador</small></div>
<nav>
<a href="../index.php" class="nav-item">📊 Dashboard</a>
<a href="../jugadores/index.php" class="nav-item">👥 Jugadores</a>
<a href="index.php" class="nav-item active">📝 Evaluaciones</a>
<a href="../match_manager/index.php" class="nav-item">⚽ Partidos</a>
</nav>
</aside>

<main class="main">
<div class="header">
<h2>📊 Evaluaciones Técnicas</h2>
<a href="nueva_evaluacion.php" class="btn btn-p">+ Nueva Evaluación</a>
</div>

<div class="stats">
<div class="stat"><div class="stat-num"><?=$stats['activas']?></div><div class="stat-label">Asignaciones Activas</div></div>
<div class="stat"><div class="stat-num"><?=$stats['completadas']?></div><div class="stat-label">Completadas</div></div>
<div class="stat"><div class="stat-num"><?=$stats['pendientes']?></div><div class="stat-label">Pendientes</div></div>
<div class="stat"><div class="stat-num"><?=$stats['tipos']?></div><div class="stat-label">Tipos de Exámenes</div></div>
</div>

<div class="card">
<h3 style="margin-bottom:20px">📋 Asignaciones Activas</h3>
<?php if(empty($sessions)): ?>
<p style="color:#999;text-align:center;padding:40px">No hay evaluaciones activas en este momento.</p>
<?php else: ?>
<?php foreach($sessions as $s): 
    $pct = $s['total_asignados'] > 0 ? round(($s['completados'] / $s['total_asignados']) * 100) : 0;
    $badgeClass = $s['tipo_evaluacion']=='fisica'?'badge-fisica':($s['tipo_evaluacion']=='tecnica'?'badge-tecnica':'badge-academica');
?>
<div class="session">
<div class="session-header">
<div>
<span class="session-title"><?=htmlspecialchars($s['type_nombre'])?></span>
<span class="badge <?=$badgeClass?>"><?=htmlspecialchars($s['tipo_evaluacion'])?></span>
</div>
<div style="text-align:right">
<small style="color:#666">Vence: <?=date('d/m/Y H:i',strtotime($s['fecha_fin']))?></small>
</div>
</div>
<div class="progress-bar"><div class="progress-fill" style="width:<?=$pct?>%"></div></div>
<div style="font-size:13px;color:#666;margin-top:5px">
<?=$s['completados']?> de <?=$s['total_asignados']?> completados (<?=$pct?>%)
</div>
<div style="margin-top:10px">
<a href="ver_detalle.php?id=<?=$s['id']?>" class="btn btn-p">👁️ Ver Detalle</a>
<a href="asignar_jugadores.php?id=<?=$s['id']?>" class="btn btn-s">👥 Asignar Jugadores</a>
</div>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
</main>
</body>
</html>