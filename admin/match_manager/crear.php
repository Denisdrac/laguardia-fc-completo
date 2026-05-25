<?php
session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../../login.php'); 
    exit; 
}

$admin_name = $_SESSION['user_name'] ?? 'Administrador';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centro de Control - La Guardia FC</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', Arial, sans-serif; 
            background: linear-gradient(135deg, #f0f4f8 0%, #d9e2ec 100%); 
            min-height: 100vh; 
            padding: 20px;
        }
        .container { max-width: 900px; margin: 0 auto; }
        
        .header {
            text-align: center;
            margin-bottom: 40px;
            padding: 20px;
        }
        .header h1 {
            color: #1e3c72;
            font-size: 36px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }
        .header p { color: #64748b; font-size: 16px; }
        
        /* ACORDEÓN */
        .accordion { margin-bottom: 20px; }
        
        .accordion-header {
            background: white;
            border: none;
            padding: 20px 25px;
            width: 100%;
            text-align: left;
            font-size: 18px;
            font-weight: 700;
            color: #1e3c72;
            cursor: pointer;
            border-radius: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }
        
        .accordion-header:hover {
            background: #f8fafc;
            transform: translateY(-2px);
        }
        
        .accordion-header.active {
            background: #1e3c72;
            color: white;
            border-bottom-left-radius: 0;
            border-bottom-right-radius: 0;
        }
        
        .accordion-header i {
            transition: transform 0.3s;
            font-size: 20px;
        }
        
        .accordion-header.active i {
            transform: rotate(180deg);
        }
        
        .accordion-content {
            background: white;
            border-radius: 0 0 12px 12px;
            padding: 0;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease, padding 0.3s ease;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .accordion-content.show {
            padding: 25px;
            max-height: 1000px;
        }
        
        /* BOTONES EN GRID */
        .button-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .action-btn {
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            text-decoration: none;
            color: #1e293b;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            transition: all 0.3s;
            text-align: center;
            position: relative;
        }
        
        .action-btn:hover {
            background: #1e3c72;
            color: white;
            border-color: #1e3c72;
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(30,60,114,0.2);
        }
        
        .action-btn i {
            font-size: 32px;
            color: #1e3c72;
            transition: color 0.3s;
        }
        
        .action-btn:hover i {
            color: white;
        }
        
        .action-btn strong {
            font-size: 15px;
        }
        
        .action-btn small {
            font-size: 12px;
            opacity: 0.8;
        }
        
        /* Badge para funcionalidad nueva */
        .action-btn .badge-new {
            position: absolute;
            top: 8px;
            right: 8px;
            background: #ef4444;
            color: white;
            font-size: 9px;
            padding: 2px 6px;
            border-radius: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        /* COLORES ESPECÍFICOS POR SECCIÓN */
        .section-partidos .accordion-header.active { background: #1e3c72; }
        .section-partidos .action-btn:hover { background: #1e3c72; border-color: #1e3c72; }
        .section-partidos .action-btn i { color: #1e3c72; }
        
        .section-torneos .accordion-header.active { background: #059669; }
        .section-torneos .action-btn:hover { background: #059669; border-color: #059669; }
        .section-torneos .action-btn i { color: #059669; }
        
        .section-herramientas .accordion-header.active { background: #d97706; }
        .section-herramientas .action-btn:hover { background: #d97706; border-color: #d97706; }
        .section-herramientas .action-btn i { color: #d97706; }
        
        .footer {
            text-align: center;
            margin-top: 40px;
            padding: 20px;
            color: #94a3b8;
            font-size: 13px;
        }
        
        @media(max-width: 768px) {
            .header h1 { font-size: 28px; flex-direction: column; }
            .button-grid { grid-template-columns: 1fr 1fr; }
            .accordion-header { font-size: 16px; padding: 15px 20px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>
                <i class="fas fa-futbol"></i>
                Centro de Control
            </h1>
            <p>Gestión completa de partidos y torneos - La Guardia FC</p>
        </div>
        
        <!-- SECCIÓN 1: PARTIDOS -->
        <div class="accordion section-partidos">
            <button class="accordion-header active" onclick="toggleAccordion(this)">
                <span><i class="fas fa-futbol"></i> Gestión de Partidos</span>
                <i class="fas fa-chevron-down"></i>
            </button>
            <div class="accordion-content show">
                <div class="button-grid">
                    <a href="index.php" class="action-btn">
                        <i class="fas fa-calendar-alt"></i>
                        <strong>Calendario</strong>
                        <small>Ver todos los partidos</small>
                    </a>
                    
                    <a href="crear_individual.php" class="action-btn">
                        <i class="fas fa-plus-circle"></i>
                        <strong>Crear Partido</strong>
                        <small>Manual o con IA</small>
                    </a>
                    
                    <a href="eventos.php" class="action-btn">
                        <i class="fas fa-bolt"></i>
                        <strong>Eventos en Vivo</strong>
                        <small>Seguimiento minuto a minuto</small>
                    </a>
                    
                    <a href="posiciones.php" class="action-btn">
                        <i class="fas fa-list-ol"></i>
                        <strong>Posiciones</strong>
                        <small>Tabla de clasificación</small>
                    </a>
                    
                    <a href="alineaciones.php" class="action-btn">
                        <i class="fas fa-users"></i>
                        <strong>Alineaciones</strong>
                        <small>Gestionar convocados</small>
                    </a>
                    
                    <a href="estadisticas.php" class="action-btn">
                        <i class="fas fa-chart-bar"></i>
                        <strong>Estadísticas</strong>
                        <small>Rendimiento de jugadores</small>
                    </a>
                </div>
            </div>
        </div>
        
        <!-- SECCIÓN 2: TORNEOS (ACTUALIZADA) -->
        <div class="accordion section-torneos">
            <button class="accordion-header" onclick="toggleAccordion(this)">
                <span><i class="fas fa-trophy"></i> Torneos Independientes</span>
                <i class="fas fa-chevron-down"></i>
            </button>
            <div class="accordion-content">
                <div class="button-grid">
                    <!-- NUEVO: Crear Torneo con Reglas Personalizadas -->
                    <a href="torneo_crear.php" class="action-btn">
                        <span class="badge-new">Nuevo</span>
                        <i class="fas fa-plus-circle"></i>
                        <strong>Crear Torneo</strong>
                        <small>Reglas + Auditoría</small>
                    </a>
                    
                    <a href="torneo_ver.php" class="action-btn">
                        <i class="fas fa-list"></i>
                        <strong>Ver Torneos</strong>
                        <small>Lista completa</small>
                    </a>
                    
                    <a href="../torneos/por_temporada.php" class="action-btn">
                        <i class="fas fa-calendar-alt"></i>
                        <strong>Por Temporada</strong>
                        <small>Ver por año (2026, 2025...)</small>
                    </a>
                    
                    <a href="../torneos/por_competicion.php" class="action-btn">
                        <i class="fas fa-history"></i>
                        <strong>Por Competición</strong>
                        <small>Historial ACF, Copa, etc.</small>
                    </a>
                    
                    <a href="torneo_detalle.php" class="action-btn">
                        <i class="fas fa-clipboard-list"></i>
                        <strong>Detalle de Torneo</strong>
                        <small>Jugadores + Historial</small>
                    </a>
                    
                    <a href="../torneos/torneo_reportes.php" class="action-btn">
                        <i class="fas fa-file-alt"></i>
                        <strong>Reportes</strong>
                        <small>Auditoría completa</small>
                    </a>
                </div>
            </div>
        </div>
        
        <!-- SECCIÓN 3: HERRAMIENTAS -->
        <div class="accordion section-herramientas">
            <button class="accordion-header" onclick="toggleAccordion(this)">
                <span><i class="fas fa-tools"></i> Herramientas Avanzadas</span>
                <i class="fas fa-chevron-down"></i>
            </button>
            <div class="accordion-content">
                <div class="button-grid">
                    <a href="importar_calendario.php" class="action-btn">
                        <i class="fas fa-camera"></i>
                        <strong>Importar con IA</strong>
                        <small>Cargar calendario por foto</small>
                    </a>
                    
                    <a href="torneo_fixture.php" class="action-btn">
                        <i class="fas fa-calendar-alt"></i>
                        <strong>Generar Fixture</strong>
                        <small>Automático + Resultados</small>
                    </a>
                    
                    <a href="reportes.php" class="action-btn">
                        <i class="fas fa-file-pdf"></i>
                        <strong>Reportes PDF</strong>
                        <small>Exportar datos</small>
                    </a>
                </div>
            </div>
        </div>
        
        <!-- SECCIÓN 4: AUDITORÍA Y CONFIGURACIÓN -->
        <div class="accordion section-herramientas">
            <button class="accordion-header" onclick="toggleAccordion(this)">
                <span><i class="fas fa-shield-alt"></i> Auditoría y Seguridad</span>
                <i class="fas fa-chevron-down"></i>
            </button>
            <div class="accordion-content">
                <div class="button-grid">
                    <a href="torneo_editar.php" class="action-btn">
                        <i class="fas fa-edit"></i>
                        <strong>Editar Torneo</strong>
                        <small>Con registro de motivo</small>
                    </a>
                    
                    <a href="torneo_eliminar.php" class="action-btn">
                        <i class="fas fa-trash"></i>
                        <strong>Eliminar Torneo</strong>
                        <small>Con auditoría obligatoria</small>
                    </a>
                    
                    <a href="configuracion.php" class="action-btn">
                        <i class="fas fa-cog"></i>
                        <strong>Configuración</strong>
                        <small>Ajustes del sistema</small>
                    </a>
                </div>
            </div>
        </div>
        
        <div class="footer">
            La Guardia FC - Panel de Administración<br>
            <small>Sistema de Gestión Deportiva Profesional</small>
        </div>
    </div>

    <script>
        function toggleAccordion(button) {
            const content = button.nextElementSibling;
            const isActive = button.classList.contains('active');
            
            // Cerrar todos los accordions
            document.querySelectorAll('.accordion-header').forEach(header => {
                header.classList.remove('active');
            });
            document.querySelectorAll('.accordion-content').forEach(content => {
                content.classList.remove('show');
            });
            
            // Abrir el clickeado si estaba cerrado
            if (!isActive) {
                button.classList.add('active');
                content.classList.add('show');
            }
        }
    </script>
</body>
</html>