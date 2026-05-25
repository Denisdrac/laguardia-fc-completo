<?php
session_start();
$loggedIn = isset($_SESSION['user_id']);
$userName = $_SESSION['user_name'] ?? '';
$userRole = $_SESSION['user_role'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>La Guardia FC - Club Deportivo</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root { --primary: #1a3a5c; --primary-light: #2a5a8c; --accent: #e63946; --success: #22c55e; }
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Segoe UI', Tahoma, sans-serif; overflow-x: hidden; }

.hero {
  min-height: 100vh;
  background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 50%, #1a3a5c 100%);
  display: flex; align-items: center; justify-content: center;
  position: relative; overflow: hidden;
}
.hero::before {
  content: ''; position: absolute; width: 600px; height: 600px;
  background: radial-gradient(circle, rgba(230,57,70,0.15) 0%, transparent 70%);
  top: -200px; right: -200px; border-radius: 50%;
}
.hero::after {
  content: ''; position: absolute; width: 400px; height: 400px;
  background: radial-gradient(circle, rgba(42,90,140,0.2) 0%, transparent 70%);
  bottom: -100px; left: -100px; border-radius: 50%;
}
.hero-content { text-align: center; z-index: 1; padding: 2rem; }
.hero .shield {
  width: 100px; height: 100px; margin: 0 auto 2rem;
  background: rgba(255,255,255,0.1);
  border-radius: 50%; display: flex; align-items: center; justify-content: center;
  font-size: 3rem; color: white; border: 3px solid rgba(255,255,255,0.2);
  animation: pulse 2s ease-in-out infinite;
}
@keyframes pulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.05); } }
.hero h1 {
  font-size: 3.5rem; font-weight: 800; color: white;
  margin-bottom: 0.5rem; letter-spacing: -1px;
}
.hero h1 span { color: var(--accent); }
.hero p {
  font-size: 1.2rem; color: rgba(255,255,255,0.7);
  margin-bottom: 2.5rem; max-width: 500px; margin-left: auto; margin-right: auto;
}
.hero-buttons { display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap; }
.btn-hero {
  padding: 0.9rem 2.5rem; border-radius: 50px; font-weight: 700;
  font-size: 1rem; text-decoration: none; transition: all 0.3s ease;
  display: inline-flex; align-items: center; gap: 10px;
}
.btn-hero.primary { background: var(--accent); color: white; box-shadow: 0 8px 25px rgba(230,57,70,0.35); }
.btn-hero.primary:hover { transform: translateY(-3px); box-shadow: 0 12px 35px rgba(230,57,70,0.45); }
.btn-hero.outline { border: 2px solid rgba(255,255,255,0.3); color: white; }
.btn-hero.outline:hover { background: white; color: var(--primary); border-color: white; transform: translateY(-3px); }

.features {
  padding: 5rem 2rem; background: #f8fafc;
}
.features h2 {
  text-align: center; font-size: 2.2rem; font-weight: 800;
  color: var(--primary); margin-bottom: 3rem;
}
.features h2 span { color: var(--accent); }
.features-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; max-width: 1100px; margin: 0 auto; }
.feature-card {
  background: white; border-radius: 20px; padding: 2rem;
  text-align: center; box-shadow: 0 4px 20px rgba(0,0,0,0.06);
  transition: all 0.3s ease; border: 1px solid #eef1f5;
}
.feature-card:hover { transform: translateY(-8px); box-shadow: 0 12px 40px rgba(0,0,0,0.1); }
.feature-icon {
  width: 60px; height: 60px; border-radius: 16px;
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 1.2rem; font-size: 1.5rem;
}
.feature-icon.green { background: #dcfce7; color: #16a34a; }
.feature-icon.blue { background: #dbeafe; color: #2563eb; }
.feature-icon.red { background: #fee2e2; color: #dc2626; }
.feature-icon.purple { background: #f3e8ff; color: #9333ea; }
.feature-card h3 { font-size: 1.1rem; font-weight: 700; color: var(--primary); margin-bottom: 0.5rem; }
.feature-card p { font-size: 0.9rem; color: #64748b; line-height: 1.6; }

.stats-section {
  background: linear-gradient(135deg, var(--primary), #0f172a);
  padding: 4rem 2rem; text-align: center; color: white;
}
.stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 2rem; max-width: 900px; margin: 0 auto; }
.stat-item h3 { font-size: 2.5rem; font-weight: 800; color: var(--accent); }
.stat-item p { font-size: 0.9rem; opacity: 0.8; text-transform: uppercase; letter-spacing: 1px; }

.footer {
  background: #0f172a; color: rgba(255,255,255,0.6);
  padding: 2rem; text-align: center; font-size: 0.85rem;
}
.footer a { color: var(--accent); text-decoration: none; }

@media(max-width: 768px) {
  .hero h1 { font-size: 2.2rem; }
  .hero p { font-size: 1rem; }
  .features { padding: 3rem 1.5rem; }
}
</style>
</head>
<body>
<section class="hero">
  <div class="hero-content">
    <div class="shield"><i class="fas fa-shield-halved"></i></div>
    <h1>La Guardia <span>FC</span></h1>
    <p style="font-size: 1.5rem; color: var(--accent); font-weight: 700; margin-bottom: 0.5rem;">🚧 Página en Construcción 🚧</p>
    <p>Plataforma de gestión deportiva profesional para tu club. Controla jugadores, partidos, dietas y más.</p>
    <div class="hero-buttons">
      <?php if ($loggedIn): ?>
        <a href="admin/index.php" class="btn-hero primary"><i class="fas fa-tachometer-alt"></i> Ir al Panel</a>
        <a href="logout.php" class="btn-hero outline"><i class="fas fa-sign-out-alt"></i> Cerrar Sesión</a>
      <?php else: ?>
        <a href="login.php" class="btn-hero primary"><i class="fas fa-sign-in-alt"></i> Iniciar Sesión</a>
        <a href="registro.php" class="btn-hero outline"><i class="fas fa-user-plus"></i> Registrarse</a>
      <?php endif; ?>
    </div>
    <div style="margin-top: 2rem; display: flex; gap: 0.8rem; justify-content: center; flex-wrap: wrap;">
      <a href="admin/match_manager/index.php" style="color: rgba(255,255,255,0.6); text-decoration: none; font-size: 0.85rem; padding: 0.5rem 1rem; border: 1px solid rgba(255,255,255,0.15); border-radius: 50px; transition: all 0.3s;" onmouseover="this.style.color='white';this.style.borderColor='rgba(255,255,255,0.4)'" onmouseout="this.style.color='rgba(255,255,255,0.6)';this.style.borderColor='rgba(255,255,255,0.15)'"><i class="fas fa-futbol"></i> Partidos</a>
      <a href="admin/jugadores.php" style="color: rgba(255,255,255,0.6); text-decoration: none; font-size: 0.85rem; padding: 0.5rem 1rem; border: 1px solid rgba(255,255,255,0.15); border-radius: 50px; transition: all 0.3s;" onmouseover="this.style.color='white';this.style.borderColor='rgba(255,255,255,0.4)'" onmouseout="this.style.color='rgba(255,255,255,0.6)';this.style.borderColor='rgba(255,255,255,0.15)'"><i class="fas fa-users"></i> Jugadores</a>
      <a href="admin/dietas.php" style="color: rgba(255,255,255,0.6); text-decoration: none; font-size: 0.85rem; padding: 0.5rem 1rem; border: 1px solid rgba(255,255,255,0.15); border-radius: 50px; transition: all 0.3s;" onmouseover="this.style.color='white';this.style.borderColor='rgba(255,255,255,0.4)'" onmouseout="this.style.color='rgba(255,255,255,0.6)';this.style.borderColor='rgba(255,255,255,0.15)'"><i class="fas fa-utensils"></i> Dietas</a>
      <a href="admin/reportes.php" style="color: rgba(255,255,255,0.6); text-decoration: none; font-size: 0.85rem; padding: 0.5rem 1rem; border: 1px solid rgba(255,255,255,0.15); border-radius: 50px; transition: all 0.3s;" onmouseover="this.style.color='white';this.style.borderColor='rgba(255,255,255,0.4)'" onmouseout="this.style.color='rgba(255,255,255,0.6)';this.style.borderColor='rgba(255,255,255,0.15)'"><i class="fas fa-chart-bar"></i> Reportes</a>
    </div>
  </div>
</section>

<section class="features">
  <h2>¿Qué ofrecemos? <span>Todo en uno</span></h2>
  <div class="features-grid">
    <div class="feature-card">
      <div class="feature-icon green"><i class="fas fa-users"></i></div>
      <h3>Gestión de Jugadores</h3>
      <p>Administra perfiles, evaluaciones, progreso y rendimiento de cada jugador del club.</p>
    </div>
    <div class="feature-card">
      <div class="feature-icon blue"><i class="fas fa-futbol"></i></div>
      <h3>Partidos y Torneos</h3>
      <p>Calendario interactivo, tabla de posiciones CONMEBOL, creación y seguimiento de partidos.</p>
    </div>
    <div class="feature-card">
      <div class="feature-icon red"><i class="fas fa-utensils"></i></div>
      <h3>Dietas y Nutrición</h3>
      <p>Planes alimenticios personalizados para cada jugador con seguimiento de cumplimiento.</p>
    </div>
    <div class="feature-card">
      <div class="feature-icon purple"><i class="fas fa-dumbbell"></i></div>
      <h3>Gimnasio y Rutinas</h3>
      <p>Ejercicios, rutinas de entrenamiento y seguimiento de progreso físico.</p>
    </div>
  </div>
</section>

<section class="stats-section">
  <div class="stats-grid">
    <div class="stat-item"><h3>100+</h3><p>Jugadores Registrados</p></div>
    <div class="stat-item"><h3>500+</h3><p>Partidos Gestionados</p></div>
    <div class="stat-item"><h3>50+</h3><p>Torneos Creados</p></div>
    <div class="stat-item"><h3>99%</h3><p>Satisfacción</p></div>
  </div>
</section>

<footer class="footer">
  <p>&copy; <?php echo date('Y'); ?> <a href="#">La Guardia FC</a> — Plataforma de Gestión Deportiva. Todos los derechos reservados.</p>
</footer>
</body>
</html>
