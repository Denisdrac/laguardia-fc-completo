<?php
session_start();
if (!isset($_SESSION['user_id'])) { header('Location: ../../login.php'); exit; }
$admin_name = $_SESSION['user_name'] ?? 'Administrador';
require_once '../../config/config.php';
$pdo = getDBConnection();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Torneos - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; padding: 20px; }
        .header { text-align: center; margin-bottom: 40px; }
        .header h1 { font-size: 32px; color: #38bdf8; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px; max-width: 1000px; margin: 0 auto; }
        .card { background: #1e293b; padding: 30px; border-radius: 16px; text-align: center; cursor: pointer; transition: 0.3s; border: 2px solid #334155; text-decoration: none; color: white; }
        .card:hover { border-color: #38bdf8; transform: translateY(-5px); background: #334155; }
        .card i { font-size: 48px; margin-bottom: 15px; color: #38bdf8; }
        .card h3 { font-size: 24px; margin-bottom: 10px; }
        .card p { color: #94a3b8; }
    </style>
</head>
<body>
    <div class="header">
        <h1><i class="fas fa-trophy"></i> Gestión de Torneos</h1>
        <p>Selecciona cómo quieres visualizar el historial</p>
    </div>
    <div class="grid">
        <!-- Opción 1: Por Temporada -->
        <a href="por_temporada.php" class="card">
            <i class="fas fa-calendar-alt"></i>
            <h3>Ver por Temporada</h3>
            <p>Ej: 2026, 2025... Muestra todos los torneos de ese año.</p>
        </a>
        <!-- Opción 2: Por Competición -->
        <a href="por_competicion.php" class="card">
            <i class="fas fa-history"></i>
            <h3>Ver por Competición</h3>
            <p>Ej: ACF - Primera B. Muestra historial de todas las temporadas.</p>
        </a>
    </div>
    <div style="text-align: center; margin-top: 40px;">
        <a href="../match_manager/index.php" style="color: #94a3b8; text-decoration: none;"><i class="fas fa-arrow-left"></i> Volver al Menú Principal</a>
    </div>
</body>
</html>