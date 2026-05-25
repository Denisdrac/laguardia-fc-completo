<?php
// UTF-8 Configuration (MANTENIDO)
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

require_once '../config/config.php';
if (!isLoggedIn() || !hasRole('jugador')) redirect('../login.php');

$pdo = getDBConnection();
$user_id = $_SESSION['user_id'];
$club_id = $_SESSION['club_id'];

// === DATOS EXISTENTES (MANTENIDOS) ===
$playerStmt = $pdo->prepare("SELECT * FROM players WHERE user_id = ?");
$playerStmt->execute([$user_id]);
$player = $playerStmt->fetch();

$weightStmt = $pdo->prepare("SELECT * FROM weight_logs WHERE player_id = ? ORDER BY fecha_medicion DESC LIMIT 1");
$weightStmt->execute([$player['id']]);
$lastWeight = $weightStmt->fetch();

$dietStmt = $pdo->prepare("SELECT * FROM diets WHERE player_id = ? AND activa = 1 AND fecha_fin >= CURDATE()");
$dietStmt->execute([$player['id']]);
$currentDiet = $dietStmt->fetch();

$routineStmt = $pdo->prepare("SELECT * FROM routines WHERE player_id = ? AND activa = 1");
$routineStmt->execute([$player['id']]);
$currentRoutine = $routineStmt->fetch();

$examStmt = $pdo->prepare("SELECT * FROM cognitive_exams WHERE player_id = ? ORDER BY fecha_realizacion DESC LIMIT 5");
$examStmt->execute([$player['id']]);
$exams = $examStmt->fetchAll();

$progressStmt = $pdo->prepare("SELECT fecha_medicion, peso FROM weight_logs WHERE player_id = ? AND fecha_medicion >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY fecha_medicion ASC");
$progressStmt->execute([$player['id']]);
$weightProgress = $progressStmt->fetchAll(PDO::FETCH_ASSOC);

// === NUEVOS DATOS PARA FUNCIONALIDADES AGREGADAS ===
// Rutinas semanales (menú de opciones por día)
$rutinas_semana = [
    'Lunes' => ['titulo' => 'Tren Superior: Pecho/Brazos', 'enfoque' => 'Fuerza', 'duracion' => 90, 'opciones' => ['Hipertrofia', 'Fuerza Máxima', 'Prevención']],
    'Martes' => ['titulo' => 'Tren Inferior: Piernas/Glúteos', 'enfoque' => 'Potencia', 'duracion' => 100, 'opciones' => ['Explosivo', 'Resistencia', 'Rehabilitación']],
    'Miércoles' => ['titulo' => 'Core + Estabilidad + Flexibilidad', 'enfoque' => 'Recuperación', 'duracion' => 60, 'opciones' => ['Movilidad', 'Core Intenso', 'Estiramientos']],
    'Jueves' => ['titulo' => 'Potencia con Pesas', 'enfoque' => 'Pliometría', 'duracion' => 80, 'opciones' => ['Saltos', 'Olímpicos', 'Lanzamientos']],
    'Viernes' => ['titulo' => 'Velocidad + Agilidad', 'enfoque' => 'Velocidad', 'duracion' => 75, 'opciones' => ['Sprints', 'Conos', 'Escalera']],
    'Sábado' => ['titulo' => 'Brazos + Prevención', 'enfoque' => 'Accesorios', 'duracion' => 50, 'opciones' => ['Bíceps/Tríceps', 'Hombros', 'Antebrazo']],
    'Domingo' => ['titulo' => 'Descanso Activo', 'enfoque' => 'Recuperación', 'duracion' => 30, 'opciones' => ['Caminata', 'Estiramientos', 'Nada']]
];
$diaHoy = ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'][date('w')];
$rutinaHoy = $rutinas_semana[$diaHoy];

// Última medición corporal (para análisis)
$metricsStmt = $pdo->prepare("SELECT * FROM body_metrics WHERE user_id = ? ORDER BY fecha DESC LIMIT 1");
$metricsStmt->execute([$user_id]);
$lastMetrics = $metricsStmt->fetch();

// Último test de rendimiento
$testStmt = $pdo->prepare("SELECT * FROM performance_tests WHERE user_id = ? ORDER BY fecha DESC LIMIT 1");
$testStmt->execute([$user_id]);
$lastTest = $testStmt->fetch();
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mi Panel - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* === ESTILOS NUEVOS PARA FUNCIONALIDADES AGREGADAS === */
        :root { --glass: rgba(255,255,255,0.08); --brd: rgba(255,255,255,0.12); }
        
        /* Navegación inferior tipo app (móvil) */
        .bottom-nav { position: fixed; bottom: 0; width: 100%; display: flex; justify-content: space-around; padding: 12px 0; background: rgba(15,20,29,0.95); backdrop-filter: blur(12px); border-top: 1px solid var(--brd); z-index: 100; }
        .bottom-nav button { background: none; border: none; color: #666; font-size: 11px; display: flex; flex-direction: column; align-items: center; gap: 4px; }
        .bottom-nav button i { font-size: 20px; }
        .bottom-nav button.active { color: var(--color-primary); }
        
        /* Vistas/Secciones */
        .view { display: none; padding: 15px; animation: fadeIn .3s; }
        .view.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        /* Tarjeta de rutina del día */
        .routine-card { padding: 20px; margin: 15px 0; cursor: pointer; transition: .3s; }
        .routine-card:hover { transform: translateY(-5px); box-shadow: 0 10px 30px rgba(0,168,232,0.3); }
        .routine-card .badge { background: var(--color-accent); padding: 3px 10px; border-radius: 10px; font-size: 12px; }
        
        /* Calendario visual */
        .calendar-grid { display: grid; grid-template-columns: repeat(7,1fr); gap: 6px; margin: 15px 0; }
        .cal-day { aspect-ratio: 1; background: var(--glass); border: 1px solid var(--brd); border-radius: 8px; display: grid; place-items: center; font-size: 12px; }
        .cal-day.g { background: var(--color-secondary); color: #fff; }
        .cal-day.r { background: #ef4444; color: #fff; }
        .cal-day.y { background: #f59e0b; color: #000; }
        .legend { display: flex; gap: 15px; justify-content: center; font-size: 12px; margin-top: 10px; }
        .dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; margin-right: 5px; }
        .dot.g { background: var(--color-secondary); } .dot.r { background: #ef4444; } .dot.y { background: #f59e0b; }
        
        /* Ejercicios en rutina activa */
        .ex-item { display: flex; gap: 12px; padding: 12px; margin: 8px 0; align-items: center; background: var(--glass); border-radius: 10px; }
        .ex-thumb { width: 80px; height: 50px; border-radius: 8px; background-size: cover; background-position: center; }
        .ex-info h4 { font-size: 14px; margin: 0 0 4px; }
        .ex-info p { font-size: 12px; color: #aaa; margin: 0; }
        .btn-check { width: 36px; height: 36px; border-radius: 50%; border: none; background: var(--glass); color: #fff; cursor: pointer; }
        .btn-check.done { background: var(--color-secondary); box-shadow: 0 0 10px var(--color-secondary); }
        
        /* Widget de música */
        .music-widget { display: flex; align-items: center; gap: 10px; padding: 12px; margin: 15px 0; background: var(--glass); border-radius: 12px; }
        .album-art { width: 44px; height: 44px; background: #222; border-radius: 8px; display: grid; place-items: center; animation: spin 3s linear infinite; animation-play-state: paused; }
        .album-art.playing { animation-play-state: running; }
        @keyframes spin { to { transform: rotate(360deg); } }
        
        /* Timer y controles de gym */
        .timer-display { font-family: monospace; font-size: 24px; color: var(--color-accent); background: #00000044; padding: 8px 16px; border-radius: 10px; text-align: center; margin: 10px 0; }
        .btn-finish { background: #ef4444 !important; margin-top: 20px; }
        
        /* Formularios de mediciones/tests */
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        input, select { width: 100%; padding: 12px; margin: 5px 0; background: var(--glass); border: 1px solid var(--brd); border-radius: 10px; color: #fff; }
        input:focus, select:focus { outline: none; border-color: var(--color-primary); }
        
        /* Caja de análisis automático */
        #analysis-box { border-left: 4px solid var(--color-accent); }
        
        /* Responsive para móvil */
        @media (max-width: 768px) {
            .container { padding: 0 10px; }
            .row.g-4 { --bs-gutter-x: 1rem; }
            .col-md-3, .col-md-6 { width: 100%; margin-bottom: 15px; }
            .bottom-nav button span { display: none; } /* Ocultar texto en móvil, solo iconos */
        }
    </style>
</head>
<body>
    <!-- NAVBAR EXISTENTE (MANTENIDO) -->
    <nav class="navbar" style="background: linear-gradient(135deg, var(--color-primary), var(--color-secondary));">
        <div class="container">
            <a class="navbar-brand text-white" href="../index.php"><?php echo SITE_NAME; ?></a>
            <div class="d-flex gap-2 align-items-center">
                <a href="my-diet.php" class="btn btn-outline-light btn-sm d-none d-md-inline"><i class="fas fa-utensils me-1"></i>Dieta</a>
                <a href="my-routine.php" class="btn btn-outline-light btn-sm d-none d-md-inline"><i class="fas fa-dumbbell me-1"></i>Rutina</a>
                <a href="../social/feed.php" class="btn btn-outline-light btn-sm d-none d-md-inline"><i class="fas fa-users me-1"></i>Comunidad</a>
                <button class="theme-toggle btn-sm" onclick="toggleTheme()"><i class="fas fa-moon"></i></button>
                <a href="../logout.php" class="btn btn-light btn-sm"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </nav>

    <!-- CONTENIDO PRINCIPAL CON VISTAS -->
    <main class="container py-3">
        
        <!-- === VISTA 1: INICIO (EXISTENTE + NUEVOS WIDGETS) === -->
        <section id="view-home" class="view active">
            <h2 class="mb-4">¡Hola, <?php echo htmlspecialchars($_SESSION['user_name']); ?>! 👋</h2>
            
            <!-- Tarjeta de rutina del día (NUEVO) -->
            <div class="routine-card card" onclick="switchView('view-workout')">
                <div class="card-body">
                    <span class="badge"><?php echo $rutinaHoy['enfoque']; ?></span>
                    <h4 class="mt-2"><?php echo $rutinaHoy['titulo']; ?></h4>
                    <p class="text-muted mb-2"><i class="fas fa-clock"></i> <?php echo $rutinaHoy['duracion']; ?> min • <?php echo count($rutinaHoy['opciones']); ?> opciones</p>
                    <button class="btn btn-primary w-100">COMENZAR ENTRENAMIENTO</button>
                </div>
            </div>
            
            <!-- Widget de música (NUEVO) -->
            <div class="music-widget">
                <div class="album-art" id="album-spin"><i class="fas fa-music"></i></div>
                <div style="flex:1">
                    <strong>Workout Mix</strong><br>
                    <small style="color:#aaa">YouTube</small>
                </div>
                <div style="display:flex; gap:10px">
                    <button class="btn btn-sm btn-outline-light" onclick="prevSong()"><i class="fas fa-backward"></i></button>
                    <button class="btn btn-sm btn-outline-light" onclick="toggleMusic()" id="play-btn"><i class="fas fa-play"></i></button>
                    <button class="btn btn-sm btn-outline-light" onclick="nextSong()"><i class="fas fa-forward"></i></button>
                </div>
            </div>
            
            <!-- TARJETAS EXISTENTES (MANTENIDAS) -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div class="card-body py-2">
                            <i class="fas fa-weight fa-2x text-primary mb-1"></i>
                            <h6 class="small">Peso</h6>
                            <h5 class="text-primary mb-0"><?php echo $lastWeight ? $lastWeight['peso'] : '--'; ?> kg</h5>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div class="card-body py-2">
                            <i class="fas fa-calculator fa-2x text-success mb-1"></i>
                            <h6 class="small">IMC</h6>
                            <h5 class="text-success mb-0"><?php echo $lastWeight ? number_format($lastWeight['imc'], 1) : '--'; ?></h5>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div class="card-body py-2">
                            <i class="fas fa-utensils fa-2x text-warning mb-1"></i>
                            <h6 class="small">Dieta</h6>
                            <h6 class="text-warning mb-0"><?php echo $currentDiet ? ucfirst($currentDiet['tipo']) : 'Sin dieta'; ?></h6>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card text-center">
                        <div class="card-body py-2">
                            <i class="fas fa-calendar-day fa-2x text-info mb-1"></i>
                            <h6 class="small">Entreno</h6>
                            <h6 class="text-info mb-0"><?php echo $currentRoutine ? 'Activa' : 'Sin rutina'; ?></h6>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Gráfica de Peso (EXISTENTE - MANTENIDA) -->
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h6 class="mb-0"><i class="fas fa-chart-line me-2"></i>Evolución de Peso (30 días)</h6>
                </div>
                <div class="card-body py-2">
                    <canvas id="weightChart" height="100"></canvas>
                </div>
            </div>
            
            <!-- Accesos Rápidos + Nuevos (MERGEADO) -->
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header bg-success text-white">
                            <h6 class="mb-0"><i class="fas fa-brain me-2"></i>Exámenes Cognitivos</h6>
                        </div>
                        <div class="card-body py-2">
                            <?php if ($exams): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-borderless mb-0">
                                        <tbody>
                                            <?php foreach (array_slice($exams, 0, 3) as $exam): ?>
                                            <tr>
                                                <td><small><?php echo ucfirst($exam['tipo']); ?></small></td>
                                                <td class="text-end"><span class="badge bg-success"><?php echo $exam['puntaje_total']; ?></span></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <a href="exams.php" class="btn btn-sm btn-outline-primary mt-2">Ver todos</a>
                            <?php else: ?>
                                <a href="exams.php" class="btn btn-sm btn-primary">Realizar examen</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header bg-info text-white">
                            <h6 class="mb-0"><i class="fas fa-bolt me-2"></i>Accesos</h6>
                        </div>
                        <div class="card-body py-2">
                            <div class="d-grid gap-2">
                                <button class="btn btn-outline-primary btn-sm" onclick="switchView('view-calendar')"><i class="fas fa-calendar-alt me-2"></i>Calendario</button>
                                <button class="btn btn-outline-success btn-sm" onclick="switchView('view-stats')"><i class="fas fa-ruler me-2"></i>Mis Medidas</button>
                                <a href="../exercises.php?category=fuerza" class="btn btn-outline-warning btn-sm"><i class="fas fa-dumbbell me-2"></i>Ejercicios</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        
        <!-- === VISTA 2: ENTRENAMIENTO ACTIVO (NUEVO) === -->
        <section id="view-workout" class="view">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <button class="btn btn-outline-light btn-sm" onclick="switchView('view-home')"><i class="fas fa-arrow-left"></i></button>
                <h5 class="mb-0" id="wo-title"><?php echo $rutinaHoy['titulo']; ?></h5>
                <div class="timer-display" id="timer">00:00:00</div>
            </div>
            
            <!-- Lista de ejercicios (ejemplo - se llenaría con BD) -->
            <div id="exercise-list">
                <div class="ex-item">
                    <div class="ex-thumb" style="background-image:url('https://img.youtube.com/vi/1b5h6XZ8V0I/mqdefault.jpg')"></div>
                    <div class="ex-info">
                        <h4>Press Banca con Barra</h4>
                        <p>4x10 reps • Descanso: 90s</p>
                    </div>
                    <button class="btn-check" onclick="markDone(this)"><i class="fas fa-check"></i></button>
                </div>
                <div class="ex-item">
                    <div class="ex-thumb" style="background-image:url('https://img.youtube.com/vi/ykJmrZ5v0Oo/mqdefault.jpg')"></div>
                    <div class="ex-info">
                        <h4>Curl Bíceps Martillo</h4>
                        <p>3x12 reps • Descanso: 60s</p>
                    </div>
                    <button class="btn-check" onclick="markDone(this)"><i class="fas fa-check"></i></button>
                </div>
            </div>
            
            <!-- Hidratación (NUEVO) -->
            <div class="card mt-3">
                <div class="card-body d-flex justify-content-between align-items-center py-2">
                    <span>💧 Hidratación: <b id="water-count">0 ml</b></span>
                    <button class="btn btn-sm btn-outline-primary" onclick="addWater(250)">+250ml</button>
                </div>
            </div>
            
            <button class="btn btn-finish w-100" onclick="finishWorkout()">FINALIZAR Y REGISTRAR</button>
        </section>
        
        <!-- === VISTA 3: CALENDARIO (NUEVO) === -->
        <section id="view-calendar" class="view">
            <h4 class="mb-3">Mi Calendario</h4>
            <div class="calendar-grid" id="calendar"></div>
            <div class="legend">
                <span class="dot g"></span> Completo
                <span class="dot r"></span> Faltaste
                <span class="dot y"></span> Parcial
            </div>
            <p class="text-muted small mt-3 text-center">El entrenador ve la hora exacta de cada entrenamiento registrado.</p>
        </section>
        
        <!-- === VISTA 4: PROGRESO Y MEDICIONES (EXISTENTE + NUEVO) === -->
        <section id="view-stats" class="view">
            <h4 class="mb-3">Mi Progreso</h4>
            
            <!-- Mediciones Corporales (NUEVO) -->
            <div class="card mb-3">
                <div class="card-header bg-info text-white">
                    <h6 class="mb-0"><i class="fas fa-ruler-combined me-2"></i>Registrar Volumen Muscular</h6>
                </div>
                <div class="card-body">
                    <form onsubmit="saveMetrics(event)">
                        <input type="date" id="m-date" required>
                        <div class="form-row">
                            <input type="number" id="m-peso" placeholder="Peso (kg)" step="0.1">
                            <input type="number" id="m-brazo" placeholder="Brazo (cm)" step="0.1">
                            <input type="number" id="m-pecho" placeholder="Pecho (cm)" step="0.1">
                            <input type="number" id="m-pierna" placeholder="Pierna (cm)" step="0.1">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm mt-2">Guardar Medidas</button>
                    </form>
                </div>
            </div>
            
            <!-- Tests de Rendimiento (NUEVO) -->
            <div class="card mb-3">
                <div class="card-header bg-success text-white">
                    <h6 class="mb-0"><i class="fas fa-stopwatch me-2"></i>Registrar Test</h6>
                </div>
                <div class="card-body">
                    <form onsubmit="saveTest(event)">
                        <select id="t-type" required>
                            <option value="">Selecciona test...</option>
                            <option value="velocidad_30m">Velocidad 30m (seg)</option>
                            <option value="fuerza_banca">Fuerza Banca 1RM (kg)</option>
                            <option value="salto_vertical">Salto Vertical (cm)</option>
                            <option value="reaccion_ms">Reacción (ms)</option>
                        </select>
                        <input type="number" id="t-val" placeholder="Resultado" step="0.01" required>
                        <button type="submit" class="btn btn-success btn-sm mt-2">Guardar Test</button>
                    </form>
                </div>
            </div>
            
            <!-- Análisis Automático (NUEVO) -->
            <div id="analysis-box" class="card mb-3" style="display:none">
                <div class="card-body">
                    <h6><i class="fas fa-robot me-2"></i>Análisis de Progreso</h6>
                    <p id="analysis-text" class="mb-0 small">Comparando fechas...</p>
                </div>
            </div>
            
            <!-- Exámenes Cognitivos (EXISTENTE - MANTENIDO) -->
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h6 class="mb-0"><i class="fas fa-brain me-2"></i>Últimos Exámenes</h6>
                </div>
                <div class="card-body py-2">
                    <?php if ($exams): ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-borderless mb-0">
                                <thead><tr><th>Tipo</th><th>Puntaje</th><th>Fecha</th></tr></thead>
                                <tbody>
                                    <?php foreach ($exams as $exam): ?>
                                    <tr>
                                        <td><small><?php echo ucfirst($exam['tipo']); ?></small></td>
                                        <td><span class="badge bg-success"><?php echo $exam['puntaje_total']; ?></span></td>
                                        <td><small><?php echo date('d/m', strtotime($exam['fecha_realizacion'])); ?></small></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small mb-0">Sin exámenes registrados.</p>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        
    </main>

    <!-- NAV INFERIOR TIPO APP (NUEVO - SÓLO MÓVIL) -->
    <nav class="bottom-nav d-md-none">
        <button onclick="switchView('view-home')" class="active"><i class="fas fa-home"></i><span>Inicio</span></button>
        <button onclick="switchView('view-workout')"><i class="fas fa-dumbbell"></i><span>Gym</span></button>
        <button onclick="switchView('view-calendar')"><i class="fas fa-calendar"></i><span>Agenda</span></button>
        <button onclick="switchView('view-stats')"><i class="fas fa-chart-pie"></i><span>Progreso</span></button>
    </nav>

    <!-- YouTube API para música de fondo -->
    <div id="yt-player" style="display:none"></div>

    <!-- SCRIPTS EXISTENTES + NUEVOS (MERGEADO) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://www.youtube.com/iframe_api"></script>
    <script>
        // === VARIABLES GLOBALES ===
        let seconds = 0, timerInt, water = 0, isPlaying = false, player;
        
        // === NAVEGACIÓN ENTRE VISTAS ===
        function switchView(viewId) {
            document.querySelectorAll('.view').forEach(v => v.classList.remove('active'));
            document.getElementById(viewId).classList.add('active');
            // Actualizar botones de nav inferior
            document.querySelectorAll('.bottom-nav button').forEach(b => b.classList.remove('active'));
            event.currentTarget?.classList.add('active');
            if(viewId === 'view-calendar') renderCalendar();
        }
        
        // === TIMER DE ENTRENAMIENTO ===
        function startTimer() {
            clearInterval(timerInt); seconds = 0;
            timerInt = setInterval(() => {
                seconds++;
                let h = Math.floor(seconds/3600), m = Math.floor((seconds%3600)/60), s = seconds%60;
                document.getElementById('timer').innerText = 
                    `${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`;
            }, 1000);
        }
        
        // === MARCAR EJERCICIO COMPLETADO ===
        function markDone(btn) { btn.classList.toggle('done'); }
        
        // === HIDRATACIÓN ===
        function addWater(ml) {
            water += ml;
            document.getElementById('water-count').innerText = water + ' ml';
        }
        
        // === FINALIZAR ENTRENAMIENTO (REGISTRO SILENCIOSO PARA COACH) ===
        function finishWorkout() {
            clearInterval(timerInt);
            if(!confirm('¿Guardar entrenamiento? El entrenador verá la hora y duración.')) return;
            
            fetch('../api/save-workout.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    duracion: Math.floor(seconds/60),
                    tipo: document.getElementById('wo-title').innerText,
                    completados: document.querySelectorAll('.btn-check.done').length,
                    agua: water
                })
            })
            .then(r => r.json())
            .then(d => {
                alert('✅ Registrado. El entrenador ya puede ver la hora exacta de tu entrenamiento.');
                water = 0; document.getElementById('water-count').innerText = '0 ml';
                document.querySelectorAll('.btn-check').forEach(b => b.classList.remove('done'));
                switchView('view-home');
            })
            .catch(e => alert('Error al guardar: ' + e.message));
        }
        
        // === MÚSICA CON YOUTUBE API ===
        function onYouTubeIframeAPIReady() {
            player = new YT.Player('yt-player', {
                height: '0', width: '0',
                videoId: 'jfKfPfyJRdk', // Lofi workout mix ejemplo
                playerVars: { autoplay: 0, loop: 1, playlist: 'jfKfPfyJRdk' },
                events: { 'onReady': () => console.log('YT Player Ready') }
            });
        }
        function toggleMusic() {
            if(!player) return;
            isPlaying ? player.pauseVideo() : player.playVideo();
            isPlaying = !isPlaying;
            document.getElementById('album-spin').classList.toggle('playing');
            document.getElementById('play-btn').innerHTML = isPlaying ? '<i class="fas fa-pause"></i>' : '<i class="fas fa-play"></i>';
        }
        function prevSong() { if(player) player.previousVideo(); }
        function nextSong() { if(player) player.nextVideo(); }
        
        // === CALENDARIO VISUAL ===
        function renderCalendar() {
            const grid = document.getElementById('calendar');
            grid.innerHTML = '';
            const hoy = new Date(), y = hoy.getFullYear(), m = hoy.getMonth();
            const primerDia = new Date(y, m, 1).getDay();
            const diasMes = new Date(y, m+1, 0).getDate();
            
            // Simulación de asistencia (REEMPLAZAR CON FETCH A BD EN PRODUCCIÓN)
            const asistencia = [1,0,1,1,0,1,1,0,1,1,1,0,1,0,1,1,1,0,1,1,0,1,1,1,0,1,0,1,1,1];
            
            for(let i=0; i<primerDia; i++) grid.innerHTML += '<div></div>';
            for(let d=1; d<=diasMes; d++) {
                let cls = asistencia[d-1] === 1 ? 'g' : (asistencia[d-1] === 0 ? 'r' : 'y');
                grid.innerHTML += `<div class="cal-day ${cls}">${d}</div>`;
            }
        }
        
        // === GUARDAR MEDICIONES CORPORALES ===
        function saveMetrics(e) {
            e.preventDefault();
            fetch('../api/save-metrics.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    fecha: document.getElementById('m-date').value,
                    peso: document.getElementById('m-peso').value,
                    brazo: document.getElementById('m-brazo').value,
                    pecho: document.getElementById('m-pecho').value,
                    pierna: document.getElementById('m-pierna').value
                })
            })
            .then(r => r.json())
            .then(d => {
                alert('✅ Medidas guardadas');
                analyzeProgress();
            });
        }
        
        // === GUARDAR TEST DE RENDIMIENTO ===
        function saveTest(e) {
            e.preventDefault();
            fetch('../api/save-test.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    tipo: document.getElementById('t-type').value,
                    valor: document.getElementById('t-val').value
                })
            })
            .then(r => r.json())
            .then(d => alert('✅ Test registrado'));
        }
        
        // === ANÁLISIS AUTOMÁTICO DE PROGRESO ===
        function analyzeProgress() {
            fetch('../api/get-analysis.php')
            .then(r => r.json())
            .then(res => {
                const box = document.getElementById('analysis-box');
                const txt = document.getElementById('analysis-text');
                box.style.display = 'block';
                
                if(res.status === 'up') {
                    txt.innerHTML = '<span style="color:var(--color-secondary)">🚀 <b>PROGRESO EXITOSO</b></span><br>Has aumentado volumen/fuerza respecto a la fecha anterior. ¡Sigue así!';
                } else if(res.status === 'stable') {
                    txt.innerHTML = '<span style="color:#f59e0b">⚠️ <b>ESTANCADO</b></span><br>No hay cambios significativos. Revisa intensidad de entrenamiento y descanso.';
                } else {
                    txt.innerHTML = '<span style="color:#ef4444">📉 <b>RETROCESO</b></span><br>Has perdido volumen o fuerza. Ajusta dieta y carga de entrenamiento.';
                }
            });
        }
        
        // === GRÁFICA DE PESO (EXISTENTE - MANTENIDA) ===
        const ctx = document.getElementById('weightChart')?.getContext('2d');
        if(ctx) {
            const weightData = <?php echo json_encode($weightProgress); ?>;
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: weightData.map(d => d.fecha_medicion),
                    datasets: [{
                        label: 'Peso (kg)',
                        data: weightData.map(d => d.peso),
                        borderColor: '#00A8E8',
                        backgroundColor: 'rgba(0, 168, 232, 0.1)',
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    scales: { y: { beginAtZero: false, grid: { color: 'rgba(255,255,255,0.1)' }, ticks: { color: '#aaa' } }, x: { grid: { display: false }, ticks: { color: '#aaa' } } },
                    plugins: { legend: { labels: { color: '#fff' } } }
                }
            });
        }
        
        // === TOGGLE TEMA (EXISTENTE - MANTENIDO) ===
        function toggleTheme() {
            const html = document.documentElement;
            const theme = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', theme);
            localStorage.setItem('theme', theme);
        }
        document.documentElement.setAttribute('data-theme', localStorage.getItem('theme') || 'light');
        
        // === INIT ===
        document.addEventListener('DOMContentLoaded', () => {
            document.getElementById('m-date').valueAsDate = new Date();
            renderCalendar();
        });
    </script>
</body>
</html>