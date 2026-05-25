<?php
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
$coach_name = $_SESSION['user_name'] ?? 'Entrenador';
$current_file = $current_file ?? basename($_SERVER['PHP_SELF'], '.php');
$base_path = $base_path ?? '';
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo $page_title ?? 'La Guardia FC'; ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
body {
  font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
  background: #f0f2f5;
  min-height: 100vh;
  color: #1a202c;
}

/* MOBILE HEADER */
.mobile-header {
  display: none; position: fixed; top:0; left:0; right:0; height:64px;
  background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 50%, #1e40af 100%);
  color: white; padding:0 16px; align-items:center; justify-content:space-between;
  z-index:1001; box-shadow:0 4px 20px rgba(0,0,0,0.3);
}
.mobile-header .menu-btn { background:rgba(255,255,255,0.1); border:none; color:white; font-size:22px; cursor:pointer; padding:10px 14px; border-radius:12px; transition:all 0.2s; }
.mobile-header .menu-btn:hover { background:rgba(255,255,255,0.2); }
.mobile-header .logo { font-size:17px; font-weight:700; display:flex; align-items:center; gap:10px; }
.mobile-header .logo i { color:#60a5fa; }
.mobile-header .user-avatar {
  width:38px; height:38px; border-radius:50%; background:linear-gradient(135deg,#60a5fa,#3b82f6);
  display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px; box-shadow:0 2px 8px rgba(59,130,246,0.4);
}
.sidebar-overlay { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.4); z-index:999; backdrop-filter:blur(4px); }
.sidebar-overlay.active { display:block; }

/* SIDEBAR MODERN */
.sidebar {
  width: 270px; min-height: 100vh;
  background: linear-gradient(180deg, #0f172a 0%, #1e3a5f 100%);
  position: fixed; left: 0; top: 0; z-index: 1000;
  transition: transform 0.3s ease;
  display: flex; flex-direction: column;
  box-shadow: 4px 0 30px rgba(0,0,0,0.15);
}
.sidebar-brand {
  padding: 24px 20px 20px; border-bottom: 1px solid rgba(255,255,255,0.08);
  display: flex; align-items: center; gap: 14px;
}
.brand-icon {
  width: 46px; height: 46px; border-radius: 14px;
  background: linear-gradient(135deg, #3b82f6, #60a5fa);
  display: flex; align-items: center; justify-content: center;
  font-size: 22px; color: #fff; box-shadow: 0 4px 12px rgba(59,130,246,0.4);
  flex-shrink: 0;
}
.brand-text h3 { font-size: 1.15rem; font-weight: 800; color: #f1f5f9; letter-spacing: -0.5px; }
.brand-text small { font-size: 0.7rem; color: #94a3b8; text-transform: uppercase; letter-spacing: 1.5px; font-weight: 500; }
.sidebar-nav { flex:1; padding: 12px 10px; overflow-y: auto; }
.sidebar-nav .nav-item { margin-bottom: 2px; }
.sidebar-nav .nav-link {
  display: flex; align-items: center; padding: 11px 14px; color: #94a3b8;
  border-radius: 12px; font-size: 0.85rem; font-weight: 500;
  text-decoration: none; transition: all 0.2s ease; gap: 12px; cursor: pointer;
}
.sidebar-nav .nav-link i:first-child { width: 20px; text-align: center; font-size: 1rem; color: #64748b; }
.sidebar-nav .nav-link span { flex:1; }
.sidebar-nav .nav-link .arrow { margin-left: auto; width: auto; font-size: 0.65rem; transition: transform 0.3s; color: #475569; }
.sidebar-nav .nav-link:hover { background: rgba(255,255,255,0.06); color: #e2e8f0; }
.sidebar-nav .nav-link:hover i { color: #60a5fa; }
.sidebar-nav .nav-link.active { background: linear-gradient(135deg, rgba(59,130,246,0.2), rgba(59,130,246,0.1)); color: #60a5fa; border: 1px solid rgba(59,130,246,0.15); }
.sidebar-nav .nav-link.active i { color: #60a5fa; }
.submenu { max-height: 0; overflow: hidden; padding-left: 46px; transition: max-height 0.35s ease; }
.submenu.show { max-height: 400px; }
.submenu a {
  display: flex; align-items: center; gap: 10px; padding: 9px 14px; color: #94a3b8;
  text-decoration: none; border-radius: 10px; margin: 2px 0; font-size: 0.8rem; transition: all 0.2s;
}
.submenu a:hover { background: rgba(255,255,255,0.06); color: #e2e8f0; }
.submenu a i { width: 16px; font-size: 0.7rem; color: #475569; }
.submenu a.active { color: #60a5fa; font-weight: 600; }
.submenu a.active i { color: #60a5fa; }
.nav-divider { height: 1px; background: rgba(255,255,255,0.08); margin: 10px 0; }
.sidebar-footer {
  padding: 16px 14px; border-top: 1px solid rgba(255,255,255,0.08);
  display: flex; align-items: center; justify-content: space-between;
}
.sidebar-footer .user-info { display:flex; align-items:center; gap:12px; }
.sidebar-footer .user-info .avatar {
  width: 40px; height: 40px; border-radius: 12px;
  background: linear-gradient(135deg, #3b82f6, #8b5cf6);
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-weight: 700; font-size: 0.9rem; flex-shrink: 0;
  box-shadow: 0 3px 10px rgba(59,130,246,0.3);
}
.sidebar-footer .user-meta .name { font-size: 0.82rem; font-weight: 600; color: #f1f5f9; }
.sidebar-footer .status { font-size: 0.65rem; color: #64748b; display: flex; align-items: center; gap: 4px; }
.sidebar-footer .status i { font-size: 0.4rem; color: #22c55e; }
.logout-btn {
  width: 36px; height: 36px; border-radius: 10px; background: rgba(255,255,255,0.06);
  display: flex; align-items: center; justify-content: center; color: #64748b;
  text-decoration: none; transition: all 0.2s;
}
.logout-btn:hover { background: rgba(239,68,68,0.15); color: #ef4444; }

/* MAIN CONTENT */
.main-content { margin-left: 270px; padding: 28px 32px; min-height: 100vh; }

/* PAGE HEADER */
.page-header { margin-bottom: 28px; }
.page-header h1 { font-size: 26px; font-weight: 800; color: #0f172a; letter-spacing: -0.5px; display: flex; align-items: center; gap: 10px; }
.page-header p { color: #64748b; font-size: 14px; margin-top: 4px; }

/* 3D CARDS */
.card {
  background: #ffffff; border-radius: 16px; padding: 24px;
  box-shadow: 0 1px 3px rgba(0,0,0,0.04), 0 4px 24px rgba(0,0,0,0.04);
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  border: 1px solid rgba(0,0,0,0.04);
}
.card:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.06), 0 12px 40px rgba(0,0,0,0.08); transform: translateY(-1px); }
.card-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:18px; padding-bottom:12px; border-bottom:2px solid #f1f5f9; }
.card-title { font-size:15px; font-weight:700; color:#0f172a; display:flex; align-items:center; gap:8px; }
.card-title i { color:#3b82f6; }

/* STAT CARDS */
.stat-card {
  background:#fff; border-radius:16px; padding:22px; cursor:pointer;
  box-shadow:0 1px 3px rgba(0,0,0,0.04), 0 4px 24px rgba(0,0,0,0.04);
  transition:all 0.3s cubic-bezier(0.4,0,0.2,1);
  border:1px solid rgba(0,0,0,0.04); position:relative; overflow:hidden;
}
.stat-card::before { content:''; position:absolute; top:0; left:0; right:0; height:3px; }
.stat-card:hover { transform:translateY(-4px); box-shadow:0 8px 25px rgba(0,0,0,0.08), 0 20px 48px rgba(0,0,0,0.06); }
.stat-card .stat-icon { width:48px; height:48px; border-radius:14px; display:flex; align-items:center; justify-content:center; font-size:20px; margin-bottom:14px; }
.stat-card .stat-value { font-size:28px; font-weight:800; color:#0f172a; line-height:1; margin-bottom:4px; letter-spacing:-0.5px; }
.stat-card .stat-label { color:#64748b; font-size:12px; font-weight:500; text-transform:uppercase; letter-spacing:0.5px; }
.stat-card .stat-icon.blue { background:linear-gradient(135deg,#dbeafe,#bfdbfe); color:#2563eb; }
.stat-card .stat-icon.green { background:linear-gradient(135deg,#d1fae5,#a7f3d0); color:#16a34a; }
.stat-card .stat-icon.orange { background:linear-gradient(135deg,#fed7aa,#fdba74); color:#ea580c; }
.stat-card .stat-icon.purple { background:linear-gradient(135deg,#e9d5ff,#d8b4fe); color:#7c3aed; }
.stat-card .stat-icon.pink { background:linear-gradient(135deg,#fce7f3,#fbcfe8); color:#db2777; }
.stat-card .stat-icon.red { background:linear-gradient(135deg,#fecaca,#fca5a5); color:#dc2626; }
.stat-card .stat-icon.cyan { background:linear-gradient(135deg,#cffafe,#a5f3fc); color:#0891b2; }
.stat-card .stat-icon.escuela { background:linear-gradient(135deg,#dbeafe,#bfdbfe); color:#2563eb; }
.stat-card .stat-icon.acf { background:linear-gradient(135deg,#d1fae5,#a7f3d0); color:#16a34a; }

/* BUTTONS */
.btn { display:inline-flex; align-items:center; gap:6px; padding:10px 20px; border-radius:10px; border:none; font-weight:600; font-size:13px; cursor:pointer; transition:all 0.2s; text-decoration:none; }
.btn-primary { background:linear-gradient(135deg,#2563eb,#3b82f6); color:#fff; box-shadow:0 4px 12px rgba(59,130,246,0.3); }
.btn-primary:hover { box-shadow:0 6px 20px rgba(59,130,246,0.4); transform:translateY(-1px); }
.btn-success { background:linear-gradient(135deg,#16a34a,#22c55e); color:#fff; box-shadow:0 4px 12px rgba(34,197,94,0.3); }
.btn-success:hover { box-shadow:0 6px 20px rgba(34,197,94,0.4); transform:translateY(-1px); }
.btn-danger { background:linear-gradient(135deg,#dc2626,#ef4444); color:#fff; box-shadow:0 4px 12px rgba(239,68,68,0.3); }
.btn-danger:hover { box-shadow:0 6px 20px rgba(239,68,68,0.4); transform:translateY(-1px); }
.btn-warning { background:linear-gradient(135deg,#ea580c,#f97316); color:#fff; box-shadow:0 4px 12px rgba(249,115,22,0.3); }
.btn-warning:hover { box-shadow:0 6px 20px rgba(249,115,22,0.4); transform:translateY(-1px); }
.btn-outline { background:#fff; border:2px solid #e2e8f0; color:#475569; }
.btn-outline:hover { background:#f8fafc; border-color:#94a3b8; }
.btn-sm { padding:6px 12px; font-size:12px; border-radius:8px; }

/* ALERTS */
.alert { padding:14px 18px; border-radius:12px; display:flex; align-items:center; gap:10px; margin-bottom:20px; font-size:13px; font-weight:500; }
.alert-success { background:#f0fdf4; border:1px solid #bbf7d0; color:#166534; }
.alert-danger { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }

/* MODALS */
.modal { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(15,23,42,0.6); z-index:2000; justify-content:center; align-items:center; backdrop-filter:blur(8px); animation:fadeIn 0.2s ease; }
.modal.active { display:flex; }
@keyframes fadeIn { from{opacity:0;} to{opacity:1;} }
@keyframes slideUp { from{transform:translateY(20px) scale(0.97);opacity:0;} to{transform:translateY(0) scale(1);opacity:1;} }
.modal-content { background:#fff; border-radius:20px; width:90%; max-width:600px; max-height:85vh; overflow-y:auto; box-shadow:0 25px 80px rgba(0,0,0,0.3); animation:slideUp 0.25s ease; border:1px solid rgba(255,255,255,0.1); }
.modal-header { display:flex; align-items:center; justify-content:space-between; padding:20px 24px; border-bottom:1px solid #f1f5f9; }
.modal-header h3 { font-size:17px; color:#0f172a; font-weight:700; }
.modal-close { background:none; border:none; font-size:24px; color:#94a3b8; cursor:pointer; padding:0; line-height:1; width:32px; height:32px; border-radius:8px; display:flex; align-items:center; justify-content:center; transition:all 0.2s; }
.modal-close:hover { background:#f1f5f9; color:#ef4444; }
.modal-body { padding:24px; }

/* FORMS */
.form-group { margin-bottom:16px; }
.form-label { display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px; }
.form-control, .form-select { width:100%; padding:10px 14px; border:2px solid #e2e8f0; border-radius:10px; font-size:13px; font-family:inherit; transition:all 0.2s; background:#fff; }
.form-control:focus, .form-select:focus { outline:none; border-color:#3b82f6; box-shadow:0 0 0 3px rgba(59,130,246,0.15); }
.form-row { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
@media(max-width:600px) { .form-row { grid-template-columns:1fr; } }

/* TABLES */
.table-container { overflow-x:auto; border-radius:16px; background:#fff; box-shadow:0 1px 3px rgba(0,0,0,0.04), 0 4px 24px rgba(0,0,0,0.04); border:1px solid rgba(0,0,0,0.04); }
table { width:100%; border-collapse:collapse; }
table th { text-align:left; padding:14px 16px; font-size:12px; font-weight:600; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; background:#f8fafc; border-bottom:2px solid #f1f5f9; }
table td { padding:14px 16px; font-size:13px; color:#1e293b; border-bottom:1px solid #f1f5f9; }
table tr:hover td { background:#f8fafc; }
table tr:last-child td { border-bottom:none; }

/* EMPTY STATE */
.empty-state { text-align:center; padding:50px 20px; color:#94a3b8; }
.empty-state i { font-size:56px; margin-bottom:16px; opacity:0.3; }
.empty-state h3 { font-size:18px; color:#64748b; margin-bottom:6px; }

/* TOAST */
.toast-container { position:fixed; top:20px; right:20px; z-index:9999; display:flex; flex-direction:column; gap:8px; }
.toast { padding:14px 20px; border-radius:12px; color:#fff; font-weight:500; font-size:13px; box-shadow:0 10px 30px rgba(0,0,0,0.15); animation:slideIn 0.3s ease; display:flex; align-items:center; gap:10px; }
.toast.success { background:linear-gradient(135deg,#16a34a,#22c55e); }
.toast.error { background:linear-gradient(135deg,#dc2626,#ef4444); }
.toast.info { background:linear-gradient(135deg,#2563eb,#3b82f6); }
@keyframes slideIn { from{transform:translateX(100%);opacity:0;} to{transform:translateX(0);opacity:1;} }

/* GRID HELPERS */
.stats-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:16px; margin-bottom:28px; }
.content-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(350px, 1fr)); gap:20px; margin-bottom:28px; }

/* RESPONSIVE */
@media(max-width:1024px) {
  .mobile-header { display:flex; }
  .sidebar { left:0; top:0; bottom:0; transform:translateX(-100%); }
  .sidebar.open { transform:translateX(0); }
  .main-content { margin-left:0; margin-top:80px; padding:20px 16px; }
  .stats-grid { grid-template-columns:repeat(2,1fr); }
}
@media(max-width:640px) { .stats-grid { grid-template-columns:1fr; } }
</style>
<?php if (isset($extra_css)) echo $extra_css; ?>
</head>
<body>
<header class="mobile-header">
  <button class="menu-btn" onclick="toggleMenu()"><i class="fas fa-bars"></i></button>
  <div class="logo"><i class="fas fa-futbol"></i> La Guardia FC</div>
  <div class="user-avatar"><?php echo strtoupper(substr($coach_name, 0, 1)); ?></div>
</header>
<div class="sidebar-overlay" id="overlay" onclick="toggleMenu()"></div>
<?php require_once __DIR__ . '/sidebar.php'; ?>
<main class="main-content">
<div class="toast-container"></div>
