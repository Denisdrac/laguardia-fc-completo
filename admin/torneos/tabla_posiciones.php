<?php
session_start();
require_once '../../config/config.php';
$pdo = getDBConnection();

// Obtener parámetros de filtro
$torneo_id = isset($_GET['torneo']) ? (int)$_GET['torneo'] : 1;
$temporada = isset($_GET['temporada']) ? $_GET['temporada'] : date('Y');
$categoria = isset($_GET['categoria']) ? $_GET['categoria'] : 'Única';

// Obtener todos los torneos
$stmt = $pdo->query("SELECT id, nombre FROM torneos ORDER BY id DESC");
$torneos = $stmt->fetchAll();

// Obtener datos del torneo actual
$stmt = $pdo->prepare("SELECT * FROM torneos WHERE id = ?");
$stmt->execute([$torneo_id]);
$torneo = $stmt->fetch();

// Obtener equipos
$stmt = $pdo->prepare("SELECT * FROM torneo_equipos WHERE torneo_id = ? ORDER BY nombre_externo");
$stmt->execute([$torneo_id]);
$equipos = $stmt->fetchAll();

// Calcular posiciones
$tabla = [];
foreach ($equipos as $eq) {
    $nombre = $eq['nombre_externo'];
    $tabla[$nombre] = [
        'nombre' => $nombre,
        'logo' => $eq['logo'],
        'pj' => 0, 'pg' => 0, 'pe' => 0, 'pp' => 0,
        'gf' => 0, 'gc' => 0, 'dg' => 0, 'pts' => 0,
        'forma' => []
    ];
}

// Obtener partidos finalizados
$stmt = $pdo->prepare("SELECT * FROM partidos WHERE torneo_id = ? AND estado = 'finalizado' ORDER BY fecha_partido DESC, id DESC");
$stmt->execute([$torneo_id]);
$partidos = $stmt->fetchAll();

foreach ($partidos as $p) {
    $local = $p['equipo_local'];
    $visitante = $p['equipo_visitante'];
    $gl = (int)($p['resultado_local'] ?? 0);
    $gv = (int)($p['resultado_visitante'] ?? 0);
    
    if (!isset($tabla[$local]) || !isset($tabla[$visitante])) continue;
    
    $tabla[$local]['pj']++;
    $tabla[$local]['gf'] += $gl;
    $tabla[$local]['gc'] += $gv;
    
    $tabla[$visitante]['pj']++;
    $tabla[$visitante]['gf'] += $gv;
    $tabla[$visitante]['gc'] += $gl;
    
    if ($gl > $gv) {
        $tabla[$local]['pg']++;
        $tabla[$local]['pts'] += 3;
        $tabla[$local]['forma'][] = 'V';
        $tabla[$visitante]['pp']++;
        $tabla[$visitante]['forma'][] = 'D';
    } elseif ($gl < $gv) {
        $tabla[$visitante]['pg']++;
        $tabla[$visitante]['pts'] += 3;
        $tabla[$visitante]['forma'][] = 'V';
        $tabla[$local]['pp']++;
        $tabla[$local]['forma'][] = 'D';
    } else {
        $tabla[$local]['pe']++;
        $tabla[$local]['pts'] += 1;
        $tabla[$local]['forma'][] = 'E';
        $tabla[$visitante]['pe']++;
        $tabla[$visitante]['pts'] += 1;
        $tabla[$visitante]['forma'][] = 'E';
    }
}

foreach ($tabla as &$team) {
    $team['dg'] = $team['gf'] - $team['gc'];
    $team['forma'] = array_slice(array_reverse($team['forma']), 0, 5);
    $team['forma'] = array_reverse($team['forma']);
}

usort($tabla, function($a, $b) {
    if ($a['pts'] != $b['pts']) return $b['pts'] - $a['pts'];
    if ($a['dg'] != $b['dg']) return $b['dg'] - $a['dg'];
    return $b['gf'] - $a['gf'];
});
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Tabla de Posiciones - <?php echo htmlspecialchars($torneo['nombre']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        
        body {
            background: #eef2f5;
            padding: 30px 20px;
        }
        
        .container {
            max-width: 1300px;
            margin: 0 auto;
        }
        
        /* SELECTORES */
        .filters {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        
        .filters select {
            padding: 10px 20px;
            border-radius: 30px;
            border: 1px solid #ddd;
            background: white;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
        }
        
        /* HEADER */
        .header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .header h1 {
            font-size: 28px;
            font-weight: 700;
            color: #1a1a2e;
            margin-bottom: 5px;
        }
        
        .header h1 i {
            color: #fbbf24;
            margin-right: 10px;
        }
        
        .header p {
            color: #666;
            font-size: 14px;
        }
        
        /* CARRUSEL */
        .carousel-container {
            background: white;
            border-radius: 50px;
            padding: 12px 0;
            margin-bottom: 35px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }
        
        .carousel-track {
            display: flex;
            animation: scroll 30s linear infinite;
            width: fit-content;
        }
        
        .carousel-track:hover {
            animation-play-state: paused;
        }
        
        .carousel-logo {
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: #1e3c72;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 12px;
            overflow: hidden;
            flex-shrink: 0;
            transition: all 0.3s;
        }
        
        .carousel-logo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .carousel-logo span {
            font-size: 20px;
            font-weight: 700;
            color: white;
        }
        
        .carousel-logo:hover {
            transform: scale(1.1);
        }
        
        @keyframes scroll {
            0% { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }
        
        /* TABLA ESTILO CONMEBOL */
        .tabla-posiciones {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        /* ENCABEZADO - AZUL CON BORDES BLANCOS */
        .header-row {
            display: flex;
            background: #1e3c72;
            border-radius: 12px;
            padding: 14px 0;
            color: white;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .header-col {
            text-align: center;
            border-right: 1px solid rgba(255,255,255,0.3);
        }
        
        .header-col:first-child {
            width: 60px;
            text-align: center;
            border-right: none;
        }
        
        .header-col:nth-child(2) {
            width: 240px;
            text-align: left;
            padding-left: 20px;
            border-right: none;
        }
        
        .header-col:nth-child(3),
        .header-col:nth-child(4),
        .header-col:nth-child(5),
        .header-col:nth-child(6),
        .header-col:nth-child(7),
        .header-col:nth-child(8) {
            width: 50px;
        }
        
        .header-col:nth-child(9) {
            width: 60px;
        }
        
        .header-col:nth-child(10) {
            width: 60px;
            border-right: none;
        }
        
        .header-col:last-child {
            width: 110px;
            text-align: center;
            border-right: none;
        }
        
        /* FILA DE EQUIPO - RECTÁNGULO SEPARADO */
        .team-row {
            display: flex;
            background: white;
            border-radius: 12px;
            padding: 12px 0;
            align-items: center;
            transition: all 0.2s;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            border: 1px solid #e2e8f0;
        }
        
        .team-row:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            border-color: #cbd5e1;
        }
        
        /* COLUMNAS DE LA FILA */
        .row-col {
            text-align: center;
        }
        
        .row-col:first-child {
            width: 60px;
            font-weight: 800;
            font-size: 16px;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        /* Círculo para la posición 1 */
        .pos-circle {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #fbbf24;
            color: #1a1a2e;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 16px;
            margin: 0 auto;
        }
        
        .row-col:nth-child(2) {
            width: 240px;
            text-align: left;
            padding-left: 20px;
        }
        
        .row-col:nth-child(3),
        .row-col:nth-child(4),
        .row-col:nth-child(5),
        .row-col:nth-child(6),
        .row-col:nth-child(7),
        .row-col:nth-child(8) {
            width: 50px;
            font-weight: 500;
        }
        
        .row-col:nth-child(9) {
            width: 60px;
            font-weight: 600;
        }
        
        .row-col:nth-child(10) {
            width: 60px;
            font-weight: 800;
            font-size: 16px;
            color: #1e3c72;
        }
        
        .row-col:last-child {
            width: 110px;
            text-align: center;
        }
        
        /* EQUIPO CON LOGO SOBREPUESTO */
        .team-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .team-logo {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: #1e3c72;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .team-logo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .team-logo span {
            font-size: 14px;
            font-weight: 700;
            color: white;
        }
        
        .team-name {
            font-weight: 600;
            font-size: 14px;
            color: #1a1a2e;
        }
        
        /* DIFERENCIAL DE GOLES */
        .dg-positive {
            color: #10b981;
            font-weight: 700;
        }
        
        .dg-negative {
            color: #ef4444;
            font-weight: 700;
        }
        
        /* FORMA (ÚLTIMOS 5) */
        .forma-cell {
            display: flex;
            gap: 5px;
            justify-content: center;
            align-items: center;
        }
        
        .forma-badge {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 800;
            color: white;
        }
        
        .forma-v { background: #10b981; }
        .forma-e { background: #f59e0b; }
        .forma-d { background: #ef4444; }
        
        /* BOTÓN FLOTANTE */
        .btn-back {
            position: fixed;
            bottom: 30px;
            left: 30px;
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: #1e3c72;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            transition: all 0.3s;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            color: white;
            text-decoration: none;
            z-index: 1000;
        }
        
        .btn-back:hover {
            transform: scale(1.1);
            background: #2a5298;
        }
        
        /* RESPONSIVE */
        @media (max-width: 900px) {
            .tabla-posiciones {
                overflow-x: auto;
            }
            .header-row, .team-row {
                min-width: 850px;
            }
        }
        
        @media (max-width: 576px) {
            body { padding: 15px; }
            .carousel-logo { width: 45px; height: 45px; margin: 0 8px; }
            .carousel-logo span { font-size: 16px; }
            .btn-back { width: 42px; height: 42px; font-size: 18px; }
        }
        
        @media print {
            .carousel-container, .filters, .btn-back { display: none; }
            .team-row { break-inside: avoid; }
            .header-row { background: #1e3c72; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- SELECTORES -->
        <div class="filters">
            <select id="temporadaSelect" onchange="aplicarFiltros()">
                <option value="">Todas las temporadas</option>
                <?php for($y = date('Y'); $y >= 2020; $y--): ?>
                    <option value="<?php echo $y; ?>" <?php echo $temporada == $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                <?php endfor; ?>
            </select>
            
            <select id="torneoSelect" onchange="aplicarFiltros()">
                <?php foreach ($torneos as $t): ?>
                    <option value="<?php echo $t['id']; ?>" <?php echo $torneo_id == $t['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['nombre']); ?></option>
                <?php endforeach; ?>
            </select>
            
            <select id="categoriaSelect" onchange="aplicarFiltros()">
                <option value="Única" <?php echo $categoria == 'Única' ? 'selected' : ''; ?>>Única</option>
                <option value="Primera A" <?php echo $categoria == 'Primera A' ? 'selected' : ''; ?>>Primera A</option>
                <option value="Primera B" <?php echo $categoria == 'Primera B' ? 'selected' : ''; ?>>Primera B</option>
            </select>
        </div>
        
        <!-- HEADER -->
        <div class="header">
            <h1><i class="fas fa-trophy"></i> <?php echo htmlspecialchars($torneo['nombre']); ?></h1>
            <p><i class="fas fa-calendar-alt"></i> Temporada <?php echo $temporada; ?> • <?php echo count($equipos); ?> equipos • Categoría: <?php echo htmlspecialchars($categoria); ?></p>
        </div>
        
        <!-- CARRUSEL -->
        <div class="carousel-container">
            <div class="carousel-track">
                <?php 
                $logos_duplicados = array_merge($equipos, $equipos);
                foreach ($logos_duplicados as $eq): 
                ?>
                    <div class="carousel-logo" title="<?php echo htmlspecialchars($eq['nombre_externo']); ?>">
                        <?php if ($eq['logo'] && file_exists('../../uploads/logos/' . $eq['logo'])): ?>
                            <img src="../../uploads/logos/<?php echo htmlspecialchars($eq['logo']); ?>" alt="<?php echo htmlspecialchars($eq['nombre_externo']); ?>">
                        <?php else: ?>
                            <span><?php echo strtoupper(substr($eq['nombre_externo'], 0, 1)); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <!-- TABLA DE POSICIONES -->
        <div class="tabla-posiciones">
            <!-- ENCABEZADO -->
            <div class="header-row">
                <div class="header-col">#</div>
                <div class="header-col">EQUIPO</div>
                <div class="header-col">PJ</div>
                <div class="header-col">PG</div>
                <div class="header-col">PE</div>
                <div class="header-col">PP</div>
                <div class="header-col">GF</div>
                <div class="header-col">GC</div>
                <div class="header-col">+/-</div>
                <div class="header-col">PTS</div>
                <div class="header-col">FORMA</div>
            </div>
            
            <!-- FILAS -->
            <?php $pos = 1; foreach ($tabla as $equipo): ?>
                <div class="team-row">
                    <div class="row-col">
                        <?php if ($pos == 1): ?>
                            <div class="pos-circle">
                                <i class="fas fa-crown" style="font-size: 16px;"></i>
                            </div>
                        <?php else: ?>
                            <?php echo $pos; ?>
                        <?php endif; ?>
                    </div>
                    
                    <div class="row-col">
                        <div class="team-cell">
                            <div class="team-logo">
                                <?php if ($equipo['logo'] && file_exists('../../uploads/logos/' . $equipo['logo'])): ?>
                                    <img src="../../uploads/logos/<?php echo htmlspecialchars($equipo['logo']); ?>" alt="<?php echo htmlspecialchars($equipo['nombre']); ?>">
                                <?php else: ?>
                                    <span><?php echo strtoupper(substr($equipo['nombre'], 0, 1)); ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="team-name"><?php echo htmlspecialchars($equipo['nombre']); ?></span>
                        </div>
                    </div>
                    
                    <div class="row-col"><?php echo $equipo['pj']; ?></div>
                    <div class="row-col"><?php echo $equipo['pg']; ?></div>
                    <div class="row-col"><?php echo $equipo['pe']; ?></div>
                    <div class="row-col"><?php echo $equipo['pp']; ?></div>
                    <div class="row-col"><?php echo $equipo['gf']; ?></div>
                    <div class="row-col"><?php echo $equipo['gc']; ?></div>
                    <div class="row-col <?php echo $equipo['dg'] > 0 ? 'dg-positive' : ($equipo['dg'] < 0 ? 'dg-negative' : ''); ?>">
                        <?php echo ($equipo['dg'] > 0 ? '+' : '') . $equipo['dg']; ?>
                    </div>
                    <div class="row-col"><?php echo $equipo['pts']; ?></div>
                    
                    <div class="row-col">
                        <div class="forma-cell">
                            <?php if (empty($equipo['forma'])): ?>
                                <span style="color: #cbd5e1;">—</span>
                            <?php else: ?>
                                <?php foreach ($equipo['forma'] as $f): ?>
                                    <?php if ($f == 'V'): ?>
                                        <span class="forma-badge forma-v" title="Victoria">✓</span>
                                    <?php elseif ($f == 'E'): ?>
                                        <span class="forma-badge forma-e" title="Empate">=</span>
                                    <?php else: ?>
                                        <span class="forma-badge forma-d" title="Derrota">✗</span>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php $pos++; endforeach; ?>
        </div>
    </div>
    
    <!-- BOTÓN FLOTANTE -->
    <a href="javascript:history.back()" class="btn-back" title="Volver">
        <i class="fas fa-arrow-left"></i>
    </a>
    
    <script>
        function aplicarFiltros() {
            const temporada = document.getElementById('temporadaSelect').value;
            const torneo = document.getElementById('torneoSelect').value;
            const categoria = document.getElementById('categoriaSelect').value;
            
            let url = window.location.pathname + '?';
            if (temporada) url += 'temporada=' + encodeURIComponent(temporada) + '&';
            if (torneo) url += 'torneo=' + encodeURIComponent(torneo) + '&';
            if (categoria) url += 'categoria=' + encodeURIComponent(categoria);
            
            window.location.href = url;
        }
        
        // Carrusel infinito
        const track = document.querySelector('.carousel-track');
        if (track && track.children.length < 20) {
            const originalHTML = track.innerHTML;
            track.innerHTML = originalHTML + originalHTML;
        }
    </script>
</body>
</html>