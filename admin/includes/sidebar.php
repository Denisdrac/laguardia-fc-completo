<?php
$coach_name = $_SESSION['user_name'] ?? 'Entrenador';
$current_script = basename($_SERVER['PHP_SELF'], '.php');

function s_active($pages) {
    global $current_script, $current_file;
    $test = $current_file ?? $current_script;
    $pages = is_array($pages) ? $pages : [$pages];
    return in_array($test, $pages) ? ' active' : '';
}
function s_submenu($pages) {
    global $current_script, $current_file;
    $test = $current_file ?? $current_script;
    $pages = is_array($pages) ? $pages : [$pages];
    return in_array($test, $pages) ? ' show' : '';
}
?>
<?php $b = $base_path ?? ''; ?>
<aside class="sidebar" id="sidebar">
<div class="sidebar-brand">
  <div class="brand-icon"><i class="fas fa-shield-halved"></i></div>
  <div class="brand-text">
    <h3>La Guardia FC</h3>
    <small>Panel del Entrenador</small>
  </div>
</div>
<div class="sidebar-nav">
  <div class="nav-item">
    <a href="<?php echo $b; ?>index.php" class="nav-link<?php echo s_active('index'); ?>" data-page="index"><i class="fas fa-chart-simple"></i><span>Dashboard</span></a>
  </div>
  <div class="nav-item">
    <a href="javascript:void(0)" class="nav-link<?php echo s_submenu(['partidos','match_calendar','tabla_posiciones']) ? ' active' : ''; ?>" onclick="toggleSubmenu(this)"><i class="fas fa-futbol"></i><span>Partidos</span><i class="fas fa-chevron-down arrow"></i></a>
    <div class="submenu<?php echo s_submenu(['partidos','match_calendar','tabla_posiciones']); ?>">
      <a href="<?php echo $b; ?>match_manager/index.php" class="sub-link<?php echo s_active('match_calendar'); ?>" data-page="match_calendar"><i class="fas fa-calendar"></i> Calendario</a>
      <a href="<?php echo $b; ?>match_manager/torneo_ver.php" class="sub-link<?php echo s_active('torneo_ver'); ?>" data-page="torneo_ver"><i class="fas fa-table"></i> Posiciones</a>
      <a href="<?php echo $b; ?>partidos.php" class="sub-link<?php echo s_active('partidos'); ?>" data-page="partidos"><i class="fas fa-list"></i> Ver Partidos</a>
    </div>
  </div>
  <div class="nav-item">
    <a href="javascript:void(0)" class="nav-link<?php echo s_submenu(['jugadores','agregar_jugador','evaluaciones','progreso']) ? ' active' : ''; ?>" onclick="toggleSubmenu(this)"><i class="fas fa-users"></i><span>Jugadores</span><i class="fas fa-chevron-down arrow"></i></a>
    <div class="submenu<?php echo s_submenu(['jugadores','agregar_jugador','evaluaciones','progreso']); ?>">
      <a href="<?php echo $b; ?>jugadores.php" class="sub-link<?php echo s_active('jugadores'); ?>" data-page="jugadores"><i class="fas fa-list"></i> Ver Jugadores</a>
      <a href="<?php echo $b; ?>jugadores.php?action=elegir" class="sub-link<?php echo s_active('agregar_jugador'); ?>" data-page="agregar_jugador"><i class="fas fa-user-plus"></i> Agregar Jugador</a>
      <a href="<?php echo $b; ?>evaluaciones.php" class="sub-link<?php echo s_active('evaluaciones'); ?>" data-page="evaluaciones"><i class="fas fa-clipboard-check"></i> Evaluaciones</a>
      <a href="<?php echo $b; ?>progreso.php" class="sub-link<?php echo s_active('progreso'); ?>" data-page="progreso"><i class="fas fa-chart-line"></i> Progreso</a>
    </div>
  </div>
  <div class="nav-item">
    <a href="<?php echo $b; ?>dietas.php" class="nav-link<?php echo s_active('dietas'); ?>" data-page="dietas"><i class="fas fa-utensils"></i><span>Dietas</span></a>
  </div>
  <div class="nav-item">
    <a href="javascript:void(0)" class="nav-link<?php echo s_submenu(['gym_ejercicios','gym_rutinas']) ? ' active' : ''; ?>" onclick="toggleSubmenu(this)"><i class="fas fa-dumbbell"></i><span>Gimnasio</span><i class="fas fa-chevron-down arrow"></i></a>
    <div class="submenu<?php echo s_submenu(['gym_ejercicios','gym_rutinas']); ?>">
      <a href="<?php echo $b; ?>gym_ejercicios.php" class="sub-link<?php echo s_active('gym_ejercicios'); ?>" data-page="gym_ejercicios"><i class="fas fa-list"></i> Ejercicios</a>
      <a href="<?php echo $b; ?>gym_rutinas.php" class="sub-link<?php echo s_active('gym_rutinas'); ?>" data-page="gym_rutinas"><i class="fas fa-clock"></i> Rutinas</a>
    </div>
  </div>
  <div class="nav-divider"></div>
  <div class="nav-item">
    <a href="javascript:void(0)" class="nav-link<?php echo s_submenu(['torneos','gestiones','categorias']) ? ' active' : ''; ?>" onclick="toggleSubmenu(this)"><i class="fas fa-trophy"></i><span>Competiciones</span><i class="fas fa-chevron-down arrow"></i></a>
    <div class="submenu<?php echo s_submenu(['torneos','gestiones','categorias']); ?>">
      <a href="<?php echo $b; ?>torneos.php" class="sub-link<?php echo s_active('torneos'); ?>" data-page="torneos"><i class="fas fa-trophy"></i> Torneos</a>
      <a href="<?php echo $b; ?>gestiones.php" class="sub-link<?php echo s_active('gestiones'); ?>" data-page="gestiones"><i class="fas fa-calendar-alt"></i> Temporadas</a>
      <a href="<?php echo $b; ?>categorias.php" class="sub-link<?php echo s_active('categorias'); ?>" data-page="categorias"><i class="fas fa-layer-group"></i> Categor&iacute;as</a>
    </div>
  </div>
  <div class="nav-item">
    <a href="<?php echo $b; ?>reportes.php" class="nav-link<?php echo s_active('reportes'); ?>" data-page="reportes"><i class="fas fa-chart-bar"></i><span>Reportes</span></a>
  </div>
  <div class="nav-item">
    <a href="<?php echo $b; ?>solicitudes.php" class="nav-link<?php echo s_active('solicitudes'); ?>" data-page="solicitudes"><i class="fas fa-envelope"></i><span>Solicitudes</span></a>
  </div>
  <div class="nav-item">
    <a href="<?php echo $b; ?>noticias.php" class="nav-link<?php echo s_active('noticias'); ?>" data-page="noticias"><i class="fas fa-newspaper"></i><span>Noticias</span></a>
  </div>
  <div class="nav-item">
    <a href="<?php echo $b; ?>calendario.php" class="nav-link<?php echo s_active('calendario'); ?>" data-page="calendario"><i class="fas fa-calendar-day"></i><span>Calendario</span></a>
  </div>
  <div class="nav-item">
    <a href="<?php echo $b; ?>productos.php" class="nav-link<?php echo s_active('productos'); ?>" data-page="productos"><i class="fas fa-store"></i><span>Tienda</span></a>
  </div>
  <div class="nav-item">
    <a href="<?php echo $b; ?>mensajes.php" class="nav-link<?php echo s_active('mensajes'); ?>" data-page="mensajes"><i class="fas fa-comments"></i><span>Mensajes</span></a>
  </div>
  <div class="nav-item">
    <a href="<?php echo $b; ?>pendientes.php" class="nav-link<?php echo s_active('pendientes'); ?>" data-page="pendientes"><i class="fas fa-clock"></i><span>Pendientes</span></a>
  </div>
</div>
<div class="sidebar-footer">
  <div class="user-info">
    <div class="avatar"><?php echo strtoupper(substr($coach_name, 0, 1)); ?></div>
    <div class="user-meta">
      <div class="name"><?php echo htmlspecialchars($coach_name); ?></div>
      <span class="status"><i class="fas fa-circle"></i> En línea</span>
    </div>
  </div>
  <a href="<?php echo $b; ?>../logout.php" class="logout-btn" title="Cerrar sesión"><i class="fas fa-right-from-bracket"></i></a>
</div>
</aside>
<script>
(function() {
    var page = <?php echo json_encode($current_file ?? basename($_SERVER['SCRIPT_NAME'], '.php')); ?>;
    var sections = {
        'index': { section: null, page: ['index'] },
        'match_calendar': { section: 'partidos', page: ['match_calendar'] },
        'torneo_ver': { section: 'partidos', page: ['torneo_ver'] },
        'partidos': { section: 'partidos', page: ['partidos'] },
        'jugadores': { section: 'jugadores', page: ['jugadores'] },
        'agregar_jugador': { section: 'jugadores', page: ['agregar_jugador'] },
        'evaluaciones': { section: 'jugadores', page: ['evaluaciones'] },
        'progreso': { section: 'jugadores', page: ['progreso'] },
        'dietas': { section: null, page: ['dietas'] },
        'gym_ejercicios': { section: 'gimnasio', page: ['gym_ejercicios'] },
        'gym_rutinas': { section: 'gimnasio', page: ['gym_rutinas'] },
        'reportes': { section: null, page: ['reportes'] },
        'solicitudes': { section: null, page: ['solicitudes'] },
        'noticias': { section: null, page: ['noticias'] },
        'calendario': { section: null, page: ['calendario'] },
        'productos': { section: null, page: ['productos'] },
        'mensajes': { section: null, page: ['mensajes'] },
        'pendientes': { section: null, page: ['pendientes'] },
        'torneos': { section: 'competiciones', page: ['torneos'] },
        'gestiones': { section: 'competiciones', page: ['gestiones'] },
        'categorias': { section: 'competiciones', page: ['categorias'] }
    };
    var info = sections[page];
    if (info) {
        if (info.section) {
            var sectionLink = document.querySelector('[data-section="' + info.section + '"]');
            if (sectionLink) { sectionLink.classList.add('active'); }
            var submenu = sectionLink ? sectionLink.nextElementSibling : null;
            if (submenu) { submenu.classList.add('show'); }
        }
        info.page.forEach(function(p) {
            var link = document.querySelector('[data-page="' + p + '"]');
            if (link) { link.classList.add('active'); }
        });
    }
})();
</script>
