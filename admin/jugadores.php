<?php
// LOGICA DE ACTUALIZACION SIN RECARGAR PAGINA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    require_once '../config/config.php';
    try {
        $pdo = getDBConnection();
        $response = ['success' => false, 'message' => 'Error desconocido'];
        
        if ($_POST['action'] === 'update_player') {
            // Procesar foto si se subio una nueva
            $foto_path = null;
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
                $max_size = 2 * 1024 * 1024; // 2MB
                
                if (in_array($_FILES['foto']['type'], $allowed_types) && $_FILES['foto']['size'] <= $max_size) {
                    $upload_dir = '../uploads/avatars/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $extension = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
                    $foto_filename = 'avatar_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
                    $foto_path = $upload_dir . $foto_filename;
                    
                    if (!move_uploaded_file($_FILES['foto']['tmp_name'], $foto_path)) {
                        $foto_path = null;
                    }
                }
            }
            
            // Actualizar datos del usuario
            if ($foto_path) {
                $stmt = $pdo->prepare("UPDATE users SET nombre=?, apellido=?, email=?, telefono=?, fecha_nacimiento=?, genero=?, grupo=?, avatar=? WHERE id=?");
                $stmt->execute([$_POST['nombre'], $_POST['apellido'], $_POST['email'], $_POST['telefono'], $_POST['fecha_nacimiento'], $_POST['genero'], $_POST['grupo'], $foto_path, $_POST['user_id']]);
            } else {
                $stmt = $pdo->prepare("UPDATE users SET nombre=?, apellido=?, email=?, telefono=?, fecha_nacimiento=?, genero=?, grupo=? WHERE id=?");
                $stmt->execute([$_POST['nombre'], $_POST['apellido'], $_POST['email'], $_POST['telefono'], $_POST['fecha_nacimiento'], $_POST['genero'], $_POST['grupo'], $_POST['user_id']]);
            }
            
            // Actualizar datos del jugador
            $stmt = $pdo->prepare("UPDATE jugadores SET numero_camiseta=?, posiciones=?, posicion_especifica=?, altura=?, peso=?, pie_preferido=?, id_comet=?, pais_nacimiento=? WHERE user_id=?");
            $stmt->execute([$_POST['numero_camiseta'], $_POST['posicion'], $_POST['posicion_especifica'], $_POST['altura'], $_POST['peso'], $_POST['pie_preferido'], $_POST['id_comet'] ?? null, $_POST['pais_nacimiento'] ?? null, $_POST['user_id']]);
            
            $response = ['success' => true, 'message' => 'Jugador actualizado correctamente'];
        } 
        elseif ($_POST['action'] === 'toggle_status') {
            $newStatus = ($_POST['current_status'] === 'activo') ? 'inactivo' : 'activo';
            $stmt = $pdo->prepare("UPDATE users SET estado_registro=? WHERE id=?");            $stmt->execute([$newStatus, $_POST['user_id']]);
            $response = ['success' => true, 'new_status' => $newStatus];
        } 
        elseif ($_POST['action'] === 'bulk_import') {
            $imported = 0; $errors = [];
            $data = json_decode($_POST['data'], true);
            if (!empty($data)) {
                $stmt_user = $pdo->prepare("INSERT INTO users (club_id, email, password, role, nombre, apellido, genero, fecha_nacimiento, activo) VALUES (1, ?, ?, 'player', ?, ?, 'M', ?, 1)");
                $stmt_player = $pdo->prepare("INSERT INTO jugadores (user_id, nombre, apellido, email, fecha_nacimiento, tipo, posiciones, id_comet, pais_nacimiento, numero_camiseta, estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'activo')");
                $stmt_check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt_cat = $pdo->prepare("SELECT id FROM categorias WHERE ? BETWEEN edad_min AND edad_max AND activa=1 LIMIT 1");
                $stmt_jc = $pdo->prepare("INSERT INTO jugador_categorias (jugador_id, categoria_id, tipo_asignacion, fecha_asignacion) VALUES (?, ?, 'base', NOW())");

                foreach ($data as $row) {
                    try {
                        if (empty($row['apellidos']) || empty($row['nombres']) || empty($row['fecha_nacimiento'])) continue;
                        $nombre = trim($row['nombres']);
                        $apellido = trim($row['apellidos']);
                        $fecha_nac = DateTime::createFromFormat('d.m.Y', $row['fecha_nacimiento']);
                        if (!$fecha_nac) $fecha_nac = DateTime::createFromFormat('Y-m-d', $row['fecha_nacimiento']);
                        if (!$fecha_nac) { $errors[] = "Fecha inv&aacute;lida: " . $row['fecha_nacimiento']; continue; }
                        $fecha_str = $fecha_nac->format('Y-m-d');
                        $id_comet = trim($row['id_comet'] ?? '');
                        $pais = trim($row['pais_nacimiento'] ?? '');
                        $categoria_nombre = trim($row['categoria'] ?? '');

                        $email_base = strtolower(preg_replace('/[^a-z0-9]/', '', $nombre . '.' . $apellido));
                        $email = $email_base . '@laguardiafc.com';
                        $counter = 1;
                        $stmt_check->execute([$email]);
                        while ($stmt_check->fetch()) {
                            $email = $email_base . $counter . '@laguardiafc.com';
                            $counter++;
                            $stmt_check->execute([$email]);
                        }

                        $password = password_hash('bienvenido2025', PASSWORD_DEFAULT);
                        $pdo->beginTransaction();
                        $stmt_user->execute([$email, $password, $nombre, $apellido, $fecha_str]);
                        $user_id = $pdo->lastInsertId();

                        $posicion = $row['posicion'] ?? '';
                        $stmt_player->execute([$user_id, $nombre, $apellido, $email, $fecha_str, 'ACF', $posicion, $id_comet, $pais, null]);
                        $player_id = $pdo->lastInsertId();

                        if (!empty($categoria_nombre)) {
                            $stmt_cat2 = $pdo->prepare("SELECT id FROM categorias WHERE nombre = ? AND activa=1 LIMIT 1");
                            $stmt_cat2->execute([$categoria_nombre]);
                            $cat_row = $stmt_cat2->fetch();
                            if ($cat_row) {
                                $stmt_jc->execute([$player_id, $cat_row['id']]);
                            }
                        } else {
                            $stmt_cat->execute([$fecha_nac->diff(new DateTime())->y]);
                            $cat_row = $stmt_cat->fetch();
                            if ($cat_row) $stmt_jc->execute([$player_id, $cat_row['id']]);
                        }

                        $pdo->commit();
                        $imported++;
                    } catch (Exception $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $errors[] = "Error con " . ($row['apellidos'] ?? '') . ": " . $e->getMessage();
                    }
                }
            }
            $response = ['success' => true, 'imported' => $imported, 'errors' => $errors];
        }
        elseif ($_POST['action'] === 'delete_player') {
            $stmt = $pdo->prepare("UPDATE users SET estado_registro='eliminado' WHERE id=?");
            $stmt->execute([$_POST['user_id']]);
            $response = ['success' => true, 'message' => 'Jugador movido a papelera'];
        }
        
        echo json_encode($response);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// INICIO DE LA PAGINA NORMAL
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

session_start();
if (!isset($_SESSION['user_id'])) { 
    header('Location: ../login.php'); 
    exit; 
}

$admin_name = $_SESSION['user_name'] ?? 'Administrador';

require_once '../config/config.php';

try {
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $stmt = $pdo->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY grupo, edad_min");
    $categorias = $stmt->fetchAll();
    
} catch (Exception $e) {
    $categorias = [];
}

// Player counts for stats
$stats = ['total' => 0, 'activo' => 0, 'inactivo' => 0, 'cumpleanos' => 0, 'escuela' => 0, 'acf' => 0];
$players = [];
try {
    $stmt = $pdo->query("
        SELECT u.id, u.nombre, u.apellido, u.email, u.telefono, u.fecha_nacimiento, u.activo, u.genero, u.avatar, u.created_at,
               j.estado, j.numero_camiseta, j.tipo as grupo, j.posiciones, j.posicion_especifica, j.altura, j.peso, j.pie_preferido, j.foto,
               j.id_comet, j.pais_nacimiento
        FROM users u
        LEFT JOIN jugadores j ON u.id = j.user_id
        WHERE u.role = 'player'
        ORDER BY u.nombre ASC
    ");
    $players = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stats['total'] = count($players);
    foreach ($players as $p) {
        if ($p['activo'] || $p['estado'] === 'activo') $stats['activo']++;
        if ($p['estado'] === 'inactivo') $stats['inactivo']++;
        if ($p['estado'] === 'eliminado') $stats['eliminado'] = ($stats['eliminado'] ?? 0) + 1;
        if ($p['grupo'] === 'ESCUELA') $stats['escuela']++;
        if ($p['grupo'] === 'ACF') $stats['acf']++;
        if (!empty($p['fecha_nacimiento'])) {
            $bday = date('m-d', strtotime($p['fecha_nacimiento']));
            if ($bday === date('m-d')) $stats['cumpleanos']++;
        }
    }
    $stats['edad'] = $stats['total'];
} catch (Exception $e) {
    $players = [];
}
?>
<?php
$page_title = 'Jugadores';
$current_file = (isset($_GET['action']) && $_GET['action'] === 'elegir') ? 'agregar_jugador' : 'jugadores';
include 'includes/header.php';
?>
<style>
        
        


        
        
        .page-header {
            margin-bottom: 30px;
        }
        .page-title {
            font-size: 28px;
            color: white;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .page-subtitle {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 12px;
            margin-bottom: 25px;
        }
        .stat-btn {
            background: white;
            border-radius: 12px;
            padding: 14px 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
        }
        .stat-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.12);
        }
        .stat-btn.active {
            border-color: #1e3c72;
            background: linear-gradient(135deg, #ebf4ff, #ffffff);
            box-shadow: 0 4px 15px rgba(30,60,114,0.2);
        }
        .stat-btn.active::after {
            content: '';
            position: absolute;
            top: 0;            right: 0;
            width: 0;
            height: 0;
            border-style: solid;
            border-width: 0 25px 25px 0;
            border-color: transparent #1e3c72 transparent transparent;
        }
        .stat-btn.has-alert {
            border-color: #f59e0b;
            background: linear-gradient(135deg, #fffbeb, #ffffff);
        }
        .stat-btn.has-alert::before {
            content: '';
            position: absolute;
            top: 8px;
            right: 8px;
            width: 8px;
            height: 8px;
            background: #f59e0b;
            border-radius: 50%;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.7; transform: scale(1.2); }
        }
        .stat-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }
        .stat-icon.blue { background: #ebf4ff; color: #1e3c72; }
        .stat-icon.green { background: #f0fff4; color: #38a169; }
        .stat-icon.orange { background: #fffaf0; color: #dd6b20; }
        .stat-icon.red { background: #fff5f5; color: #e53e3e; }
        .stat-icon.purple { background: #faf5ff; color: #805ad5; }
        .stat-icon.pink { background: #fff5f7; color: #d53f8c; }
        .stat-icon.escuela { background: #dbeafe; color: #1e40af; }
        .stat-icon.acf { background: #d1fae5; color: #065f46; }
        .stat-value { font-size: 22px; font-weight: 800; color: #1a202c; line-height: 1; }
        .stat-label { 
            color: #718096; 
            font-size: 10px; 
            font-weight: 600;
            text-align: center;
            text-transform: uppercase;            letter-spacing: 0.3px;
        }
        
        .smart-filter-bar {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            transition: all 0.3s;
        }
        .smart-filter-bar.has-filters {
            border: 2px solid #1e3c72;
            box-shadow: 0 4px 20px rgba(30,60,114,0.15);
        }
        .filter-bar-title {
            font-size: 13px;
            font-weight: 700;
            color: #1e3c72;
            margin-bottom: 15px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .filter-bar-title i {
            color: #f59e0b;
        }
        .filter-counter {
            background: #1e3c72;
            color: white;
            font-size: 11px;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 12px;
            display: none;
        }
        .filter-counter.visible {
            display: inline-block;
        }
        .smart-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 15px;
        }
        .smart-btn {
            padding: 8px 16px;
            border: 2px solid #e2e8f0;            background: white;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            color: #4a5568;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .smart-btn:hover {
            border-color: #1e3c72;
            background: #f7fafc;
        }
        .smart-btn.active {
            background: #1e3c72;
            color: white;
            border-color: #1e3c72;
            box-shadow: 0 4px 12px rgba(30,60,114,0.3);
        }
        .smart-btn.active i {
            color: white;
        }
        .smart-btn i {
            color: #718096;
            transition: color 0.3s;
        }
        
        .dynamic-search-container {
            position: relative;
            margin-top: 15px;
            display: none;
            animation: fadeIn 0.3s ease;
        }
        .dynamic-search-container.visible {
            display: block;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .search-label {
            font-size: 12px;
            font-weight: 600;
            color: #1e3c72;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;        }
        .search-label i {
            color: #1e3c72;
        }
        .search-input-wrapper {
            position: relative;
        }
        .search-input-wrapper i.search-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #718096;
        }
        .search-input {
            width: 100%;
            padding: 12px 15px 12px 45px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.3s;
        }
        .search-input:focus {
            border-color: #1e3c72;
            outline: none;
            box-shadow: 0 0 0 3px rgba(30,60,114,0.1);
        }
        
        .date-filter-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-top: 12px;
        }
        .date-filter-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .date-filter-label {
            font-size: 11px;
            font-weight: 600;
            color: #718096;
            text-transform: uppercase;
        }
        .date-filter-select, .date-filter-input {
            padding: 10px 12px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;            transition: all 0.3s;
            background: white;
        }
        .date-filter-select:focus, .date-filter-input:focus {
            border-color: #1e3c72;
            outline: none;
            box-shadow: 0 0 0 3px rgba(30,60,114,0.1);
        }
        .date-filter-hint {
            font-size: 10px;
            color: #a0aec0;
            margin-top: 4px;
        }
        
        .category-filters {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            transition: all 0.3s;
        }
        .category-filters.has-filters {
            border: 2px solid #1e3c72;
        }
        .filter-section {
            margin-bottom: 15px;
        }
        .filter-section:last-child {
            margin-bottom: 0;
        }
        .filter-title {
            font-size: 13px;
            font-weight: 700;
            color: #1e3c72;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .filter-title .badge-grupo {
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 10px;
        }
        .filter-title .badge-grupo.escuela { background: #dbeafe; color: #1e40af; }
        .filter-title .badge-grupo.acf { background: #d1fae5; color: #065f46; }
                .category-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .category-chip {
            padding: 6px 12px;
            border: 2px solid #e2e8f0;
            background: white;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            color: #4a5568;
            cursor: pointer;
            transition: all 0.3s;
        }
        .category-chip:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .category-chip.active {
            color: white;
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        .category-chip.escuela { border-color: #3b82f6; color: #3b82f6; }
        .category-chip.escuela.active { 
            background: linear-gradient(135deg, #3b82f6, #2563eb); 
            color: white; 
            border-color: #2563eb;
        }
        .category-chip.acf { border-color: #10b981; color: #10b981; }
        .category-chip.acf.active { 
            background: linear-gradient(135deg, #10b981, #059669); 
            color: white; 
            border-color: #059669;
        }
        
        .table-container {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        .table-wrapper {
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;        }
        thead {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
        }
        th {
            padding: 14px 12px;
            text-align: left;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        td {
            padding: 14px 12px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 13px;
        }
        tbody tr {
            animation: fadeInRow 0.3s ease;
        }
        @keyframes fadeInRow {
            from { opacity: 0; transform: translateX(-10px); }
            to { opacity: 1; transform: translateX(0); }
        }
        tbody tr:hover {
            background: #f8fafc;
        }
        
        .player-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .player-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 14px;
            flex-shrink: 0;
        }
        .player-details {
            min-width: 0;
        }        .player-name {
            font-weight: 600;
            color: #1e3c72;
            margin-bottom: 2px;
        }
        .player-email {
            font-size: 11px;
            color: #718096;
        }
        
        .badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
            display: inline-block;
        }
        .badge-escuela { background: #dbeafe; color: #1e40af; }
        .badge-acf { background: #d1fae5; color: #065f46; }
        .badge-activo { background: #d1fae5; color: #065f46; }
        .badge-inactivo { background: #fed7d7; color: #9b2c2c; }
        .badge-eliminado { background: #e2e8f0; color: #4a5568; }
        
        .btn-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .btn-status.activo {
            background: linear-gradient(135deg, #38a169, #2f855a);
            color: white;
            box-shadow: 0 2px 8px rgba(56, 161, 105, 0.3);
        }
        .btn-status.activo:hover {
            background: linear-gradient(135deg, #c53030, #9b2c2c);
            box-shadow: 0 2px 8px rgba(197, 48, 48, 0.3);
            transform: scale(1.05);
        }
        .btn-status.activo:hover::after {
            content: ' (Inactivar)';
        }
        
        .btn-status.inactivo {
            background: linear-gradient(135deg, #718096, #4a5568);            color: white;
            box-shadow: 0 2px 8px rgba(113, 128, 150, 0.3);
        }
        .btn-status.inactivo:hover {
            background: linear-gradient(135deg, #38a169, #2f855a);
            box-shadow: 0 2px 8px rgba(56, 161, 105, 0.3);
            transform: scale(1.05);
        }
        .btn-status.inactivo:hover::after {
            content: ' (Activar)';
        }

        .actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }
        .btn-action {
            padding: 8px 10px;
            border: none;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            min-width: 32px;
            min-height: 32px;
        }
        .btn-view { background: #ebf4ff; color: #1e3c72; }
        .btn-view:hover { background: #1e3c72; color: white; }
        .btn-edit { background: #fef3c7; color: #b45309; }
        .btn-edit:hover { background: #b45309; color: white; }
        .btn-delete { background: #fee2e2; color: #991b1b; }
        .btn-delete:hover { background: #991b1b; color: white; }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #718096;
        }
        .empty-state i {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }
                .float-clean-btn {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #e53e3e, #c53030);
            color: white;
            border: none;
            cursor: pointer;
            font-size: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 6px 20px rgba(229,62,62,0.4);
            transition: all 0.3s;
            z-index: 999;
        }
        .float-clean-btn:hover {
            transform: scale(1.1) rotate(15deg);
            box-shadow: 0 8px 25px rgba(229,62,62,0.5);
        }
        .float-clean-btn.hidden {
            opacity: 0;
            pointer-events: none;
            transform: scale(0.8);
        }
        .float-clean-btn .tooltip {
            position: absolute;
            right: 70px;
            background: #1e3c72;
            color: white;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            white-space: nowrap;
            opacity: 0;
            transition: opacity 0.3s;
        }
        .float-clean-btn:hover .tooltip {
            opacity: 1;
        }

        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.7);
            z-index: 2000;            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .modal-overlay.activo {
            display: flex;
        }
        .modal-content {
            background: white;
            border-radius: 20px;
            padding: 30px;
            max-width: 600px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            animation: slideUp 0.3s ease;
        }
        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .modal-close {
            position: absolute;
            top: 15px;
            right: 15px;
            background: #f7fafc;
            border: none;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 16px;
            color: #4a5568;
            transition: all 0.3s;
        }
        .modal-close:hover {
            background: #fed7d7;
            color: #c53030;
        }
        .modal-title {
            font-size: 22px;
            font-weight: 700;
            color: #1e3c72;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
                .player-profile-header {
            text-align: center;
            margin-bottom: 25px;
            padding-bottom: 20px;
            border-bottom: 2px solid #e2e8f0;
        }
        .player-profile-photo {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            color: white;
            font-weight: 700;
            overflow: hidden;
            border: 4px solid white;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .player-profile-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .player-profile-name {
            font-size: 24px;
            font-weight: 700;
            color: #1e3c72;
        }
        .player-profile-meta {
            color: #718096;
            margin-top: 5px;
        }
        .profile-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        .profile-item {
            background: #f8fafc;
            padding: 12px;
            border-radius: 10px;
        }
        .profile-label {
            font-size: 11px;
            color: #718096;            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .profile-value {
            font-weight: 600;
            color: #2d3748;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 15px;
        }
        .form-group {
            display: flex;
            flex-direction: column;
        }
        .form-label {
            font-weight: 600;
            color: #4a5568;
            font-size: 13px;
            margin-bottom: 5px;
        }
        .form-control, .form-select {
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 15px;
            font-size: 15px;
            transition: all 0.3s;
        }
        .form-control:focus, .form-select:focus {
            border-color: #1e3c72;
            outline: none;
            box-shadow: 0 0 0 3px rgba(30,60,114,0.1);
        }
        .btn-save {
            background: linear-gradient(135deg, #38a169, #2f855a);
            color: white;
            border: none;
            padding: 14px 30px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 16px;
            width: 100%;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 15px;
        }
        .btn-save:hover {            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(56,161,105,0.4);
        }

        @media(max-width: 1024px) {
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
        }
        
        @media(max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .smart-buttons { gap: 6px; }
            .smart-btn { padding: 6px 12px; font-size: 11px; }
            .table-wrapper { overflow-x: scroll; }
            table { min-width: 1100px; }
            .date-filter-row { grid-template-columns: 1fr; }
            .float-clean-btn {
                width: 50px;
                height: 50px;
                font-size: 20px;
                bottom: 20px;
                right: 20px;
            }
            .float-clean-btn .tooltip { display: none; }
            .form-row { grid-template-columns: 1fr; }
            .modal-content { padding: 20px; }
        }
    
</style>

        <div class="page-header">
            <h1 class="page-title"><i class="fas fa-users"></i> Gestion de Jugadores</h1>
            <p class="page-subtitle">Administra todos los jugadores del club</p>
            <div style="margin-top:20px;display:flex;gap:12px;flex-wrap:wrap;">
                <button class="btn-primary" onclick="openModal('modalElegirImportacion')" style="background:linear-gradient(135deg,#2563eb,#1d4ed8);border:none;color:white;padding:12px 28px;border-radius:12px;font-size:15px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:10px;box-shadow:0 4px 15px rgba(37,99,235,0.3);transition:all 0.3s;">
                    <i class="fas fa-plus-circle"></i> Agregar Jugadores
                </button>
            </div>
        </div>

        <!-- Stats Cards - 8 BOTONES -->
        <div class="stats-grid">
            <button class="stat-btn" data-filter="total" onclick="toggleStatFilter(this, 'total')">
                <div class="stat-icon blue"><i class="fas fa-users"></i></div>
                <div class="stat-value" id="totalPlayers"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total</div>
            </button>
            <button class="stat-btn" data-filter="activo" onclick="toggleStatFilter(this, 'activo')">
                <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                <div class="stat-value" id="activePlayers"><?php echo $stats['activo']; ?></div>
                <div class="stat-label">Activos</div>
            </button>
            <button class="stat-btn" data-filter="inactivo" onclick="toggleStatFilter(this, 'inactivo')">
                <div class="stat-icon orange"><i class="fas fa-pause-circle"></i></div>
                <div class="stat-value" id="inactivePlayers"><?php echo $stats['inactivo']; ?></div>
                <div class="stat-label">Inactivos</div>
            </button>
            <button class="stat-btn" data-filter="edad" onclick="openAgeModal()">
                <div class="stat-icon purple"><i class="fas fa-birthday-cake"></i></div>
                <div class="stat-value" id="agePlayers"><?php echo $stats['edad']; ?></div>
                <div class="stat-label">Por Edad</div>
            </button>
            <button class="stat-btn has-alert" data-filter="cumpleanos" onclick="toggleStatFilter(this, 'cumpleanos')">
                <div class="stat-icon pink"><i class="fas fa-gift"></i></div>
                <div class="stat-value" id="birthdayPlayers"><?php echo $stats['cumpleanos']; ?></div>
                <div class="stat-label">Cumpleaneros</div>
            </button>
            <button class="stat-btn" data-filter="eliminado" onclick="toggleStatFilter(this, 'eliminado')">
                <div class="stat-icon red"><i class="fas fa-trash"></i></div>                <div class="stat-value" id="deletedPlayers"><?php echo $stats['eliminado'] ?? 0; ?></div>
                <div class="stat-label">Papelera</div>
            </button>
            <button class="stat-btn" data-filter="escuela" onclick="toggleStatFilter(this, 'escuela')">
                <div class="stat-icon escuela"><i class="fas fa-school"></i></div>
                <div class="stat-value" id="escuelaPlayers"><?php echo $stats['escuela']; ?></div>
                <div class="stat-label">Escuela</div>
            </button>
            <button class="stat-btn" data-filter="acf" onclick="toggleStatFilter(this, 'acf')">
                <div class="stat-icon acf"><i class="fas fa-shield-alt"></i></div>
                <div class="stat-value" id="acfPlayers"><?php echo $stats['acf']; ?></div>
                <div class="stat-label">ACF</div>
            </button>
        </div>

        <!-- Smart Filter Bar -->
        <div class="smart-filter-bar" id="smartFilterBar">
            <div class="filter-bar-title">
                <span><i class="fas fa-magic"></i> Filtros Inteligentes</span>
                <span class="filter-counter" id="filterCounter">0 filtros</span>
            </div>
            <div class="smart-buttons">
                <button class="smart-btn active" data-type="todos" onclick="toggleSmartFilter(this)">
                    <i class="fas fa-globe"></i> Todos
                </button>
                <button class="smart-btn" data-type="nombre" onclick="toggleSmartFilter(this)">
                    <i class="fas fa-user"></i> Por Nombre
                </button>
                <button class="smart-btn" data-type="camiseta" onclick="toggleSmartFilter(this)">
                    <i class="fas fa-tshirt"></i> Por Camiseta
                </button>
                <button class="smart-btn" data-type="categoria" onclick="toggleSmartFilter(this)">
                    <i class="fas fa-tag"></i> Por Categoria
                </button>
                <button class="smart-btn" data-type="grupo" onclick="toggleSmartFilter(this)">
                    <i class="fas fa-layer-group"></i> Por Grupo
                </button>
                <button class="smart-btn" data-type="fecha_nacimiento" onclick="toggleSmartFilter(this)">
                    <i class="fas fa-calendar"></i> Por Fecha Nacimiento
                </button>
            </div>
            
            <div class="dynamic-search-container visible" id="dynamicSearchContainer">
                <div class="search-label" id="searchLabel">
                    <i class="fas fa-search"></i>
                    <span>Buscar por nombre o apellido...</span>
                </div>
                <div class="search-input-wrapper" id="searchInputWrapper">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" class="search-input" id="searchInput" placeholder="Escribe para buscar...">                </div>
                
                <!-- Grupo Filter -->
                <div id="grupoFilters" style="display: none; margin-top: 15px;">
                    <div class="filter-buttons" style="display: flex; gap: 8px;">
                        <button class="smart-btn active" data-grupo="all" onclick="selectGrupoFilter(this)">Todos</button>
                        <button class="smart-btn" data-grupo="ESCUELA" onclick="selectGrupoFilter(this)">
                            <i class="fas fa-school" style="color: #3b82f6;"></i> Escuela
                        </button>
                        <button class="smart-btn" data-grupo="ACF" onclick="selectGrupoFilter(this)">
                            <i class="fas fa-shield-alt" style="color: #10b981;"></i> ACF
                        </button>
                    </div>
                </div>
                
                <div id="dateBirthFilters" style="display: none;">
                    <div class="date-filter-row">
                        <div class="date-filter-group">
                            <label class="date-filter-label">Aï¿½0ï¿½9o de Nacimiento (Opcional)</label>
                            <select class="date-filter-select" id="birthYear">
                                <option value="">Todos los anios</option>
                            </select>
                            <span class="date-filter-hint">Dejar en blanco para buscar en todos</span>
                        </div>
                        <div class="date-filter-group">
                            <label class="date-filter-label">Mes de Nacimiento (Opcional)</label>
                            <select class="date-filter-select" id="birthMonth">
                                <option value="">Todos los meses</option>
                                <option value="1">Enero</option>
                                <option value="2">Febrero</option>
                                <option value="3">Marzo</option>
                                <option value="4">Abril</option>
                                <option value="5">Mayo</option>
                                <option value="6">Junio</option>
                                <option value="7">Julio</option>
                                <option value="8">Agosto</option>
                                <option value="9">Septiembre</option>
                                <option value="10">Octubre</option>
                                <option value="11">Noviembre</option>
                                <option value="12">Diciembre</option>
                            </select>
                            <span class="date-filter-hint">Dejar en blanco para buscar en todos</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Category Filters -->
        <div class="category-filters" id="categoryFilters">            <div class="filter-section">
                <div class="filter-title">
                    <span class="badge-grupo escuela">ESCUELA</span>
                </div>
                <div class="category-chips" id="filtersEscuela">
                    <button class="category-chip escuela" data-group="ESCUELA" data-category="all">Todas</button>
                </div>
            </div>
            <div class="filter-section">
                <div class="filter-title">
                    <span class="badge-grupo acf">ACF</span>
                </div>
                <div class="category-chips" id="filtersAcf">
                    <button class="category-chip acf" data-group="ACF" data-category="all">Todas</button>
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="table-container">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 40px;">#</th>
                            <th>Jugador</th>
                            <th style="width: 90px;">Grupo</th>
                            <th>Categoria</th>
                            <th style="width: 60px;">#</th>
                            <th style="width: 100px;">Estado</th>
                            <th style="width: 120px;">Nacimiento</th>
                            <th style="width: 120px;">Registro</th>
                            <th>Email</th>
                            <th style="width: 120px;">Telefono</th>
                            <th style="width: 220px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="playersTableBody">
                    </tbody>
                </table>
                <div class="empty-state" id="emptyState" style="display: none;">
                    <i class="fas fa-users"></i>
                    <h3>No se encontraron jugadores</h3>
                    <p>Intenta con otros filtros o terminos de busqueda</p>
                </div>
            </div>
        </div>
    
<!-- Modal Ver Jugador -->
<div id="modalVer" class="modal">
  <div class="modal-content" style="max-width:520px;">
    <div class="modal-header">
      <h3><i class="fas fa-user" style="color:#3b82f6;"></i> <span id="verNombre"></span></h3>
      <button class="modal-close" onclick="closeModal('modalVer')">&times;</button>
    </div>
    <div class="modal-body" id="verBody" style="padding:24px;text-align:center;">
      <i class="fas fa-spinner fa-spin" style="font-size:32px;color:#3b82f6;"></i>
    </div>
  </div>
</div>

<!-- Modal Editar Jugador -->
<div id="modalEditar" class="modal">
  <div class="modal-content" style="max-width:600px;">
    <div class="modal-header">
      <h3><i class="fas fa-edit" style="color:#f59e0b;"></i> Editar Jugador</h3>
      <button class="modal-close" onclick="closeModal('modalEditar')">&times;</button>
    </div>
    <div class="modal-body" id="editarBody" style="padding:24px;">
      <form id="formEditar" enctype="multipart/form-data" style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
        <input type="hidden" name="action" value="update_player">
        <input type="hidden" name="user_id" id="editUserId">
        <div style="grid-column:1/-1;">
          <label style="display:block;font-weight:600;font-size:13px;color:#334155;margin-bottom:5px;">Foto</label>
          <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
            <div id="editFotoPreview" style="width:70px;height:70px;border-radius:12px;background:#f1f5f9;display:flex;align-items:center;justify-content:center;font-size:28px;color:#94a3b8;overflow:hidden;border:2px dashed #e2e8f0;"><i class="fas fa-user"></i></div>
            <input type="file" name="foto" accept="image/*" style="font-size:13px;">
          </div>
        </div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Nombre</label><input type="text" name="nombre" id="editNombre" class="form-control" required></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Apellido</label><input type="text" name="apellido" id="editApellido" class="form-control" required></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Email</label><input type="email" name="email" id="editEmail" class="form-control" required></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Tel&eacute;fono</label><input type="text" name="telefono" id="editTelefono" class="form-control"></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Fecha Nac.</label><input type="date" name="fecha_nacimiento" id="editFechaNac" class="form-control"></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">G&eacute;nero</label><select name="genero" id="editGenero" class="form-control"><option value="M">M</option><option value="F">F</option></select></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Grupo</label><select name="grupo" id="editGrupo" class="form-control"><option value="ESCUELA">ESCUELA</option><option value="ACF">ACF</option></select></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">N° Camiseta</label><input type="number" name="numero_camiseta" id="editNumero" class="form-control" min="1" max="99"></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Posici&oacute;n</label><input type="text" name="posicion" id="editPosicion" class="form-control" placeholder="Ej: Delantero"></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Pos. Espec&iacute;fica</label><input type="text" name="posicion_especifica" id="editPosEsp" class="form-control"></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Altura (m)</label><input type="number" name="altura" id="editAltura" class="form-control" step="0.01" min="0.5" max="2.5"></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Peso (kg)</label><input type="number" name="peso" id="editPeso" class="form-control" step="0.1" min="10" max="200"></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Pierna</label><select name="pie_preferido" id="editPie" class="form-control"><option value="derecho">Derecha</option><option value="izquierdo">Izquierda</option><option value="ambos">Ambos</option></select></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">ID COMET</label><input type="text" name="id_comet" id="editIdComet" class="form-control" placeholder="8407138"></div>
        <div><label style="display:block;font-weight:600;font-size:12px;color:#475569;margin-bottom:4px;">Pa&iacute;s Nac.</label><input type="text" name="pais_nacimiento" id="editPaisNac" class="form-control" placeholder="Bolivia"></div>
      </form>
    </div>
    <div class="modal-footer" style="padding:16px 24px;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;">
      <button class="btn btn-outline" onclick="closeModal('modalEditar')">Cancelar</button>
      <button class="btn btn-primary" onclick="guardarEdicion()"><i class="fas fa-save"></i> Guardar Cambios</button>
    </div>
  </div>
</div>

<!-- Modal Elegir Importacion -->
<div id="modalElegirImportacion" class="modal">
  <div class="modal-content" style="max-width:450px;">
    <div class="modal-header">
      <h3><i class="fas fa-user-plus" style="color:#3b82f6;"></i> Agregar Jugadores</h3>
      <button class="modal-close" onclick="closeModal('modalElegirImportacion')">&times;</button>
    </div>
    <div class="modal-body" style="padding:30px;text-align:center;">
      <p style="color:#64748b;margin-bottom:24px;">Selecciona el tipo de carga:</p>
      <div style="display:flex;gap:16px;justify-content:center;flex-wrap:wrap;">
        <a href="agregar_jugador.php" style="text-decoration:none;">
          <div style="background:linear-gradient(135deg,#3b82f6,#2563eb);color:white;width:160px;height:150px;border-radius:16px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;box-shadow:0 6px 20px rgba(59,130,246,0.3);cursor:pointer;transition:all 0.3s;">
            <i class="fas fa-user-plus" style="font-size:36px;"></i>
            <span style="font-weight:600;font-size:15px;">Un Jugador</span>
            <span style="font-size:11px;opacity:0.8;">Formulario completo</span>
          </div>
        </a>
        <div onclick="closeModal('modalElegirImportacion');openModal('modalImportarVarios');" style="background:linear-gradient(135deg,#10b981,#059669);color:white;width:160px;height:150px;border-radius:16px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;box-shadow:0 6px 20px rgba(16,185,129,0.3);cursor:pointer;transition:all 0.3s;">
          <i class="fas fa-users" style="font-size:36px;"></i>
          <span style="font-weight:600;font-size:15px;">Varios Jugadores</span>
          <span style="font-size:11px;opacity:0.8;">Carga masiva</span>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Modal Importar Varios -->
<div id="modalImportarVarios" class="modal">
  <div class="modal-content" style="max-width:900px;">
    <div class="modal-header">
      <h3><i class="fas fa-users" style="color:#10b981;"></i> Importar Varios Jugadores</h3>
      <button class="modal-close" onclick="closeModal('modalImportarVarios')">&times;</button>
    </div>
    <div class="modal-body" style="padding:20px;max-height:70vh;overflow-y:auto;">
      <div style="display:flex;gap:12px;margin-bottom:16px;flex-wrap:wrap;align-items:center;">
        <button class="small-btn" onclick="agregarFilaImportacion()" style="background:#10b981;color:white;border:none;padding:8px 16px;border-radius:8px;cursor:pointer;font-weight:600;"><i class="fas fa-plus"></i> Agregar Fila</button>
        <button class="small-btn" onclick="importarJugadores()" style="background:#3b82f6;color:white;border:none;padding:8px 16px;border-radius:8px;cursor:pointer;font-weight:600;"><i class="fas fa-upload"></i> Importar Todo</button>
        <button class="small-btn" onclick="descargarPlantilla()" style="background:#8b5cf6;color:white;border:none;padding:8px 16px;border-radius:8px;cursor:pointer;font-weight:600;"><i class="fas fa-download"></i> Descargar Plantilla</button>
        <label class="small-btn" style="background:#f59e0b;color:white;border:none;padding:8px 16px;border-radius:8px;cursor:pointer;font-weight:600;display:inline-flex;align-items:center;gap:6px;"><i class="fas fa-file-upload"></i> Subir Archivo<input type="file" id="fileUploadInput" accept=".txt,.csv" style="display:none;" onchange="subirArchivo(this)"></label>
        <span style="font-size:12px;color:#64748b;align-self:center;" id="importContador">0 jugadores</span>
      </div>
      <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;font-size:13px;" id="tablaImportacion">
          <thead>
            <tr style="background:#f1f5f9;">
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">#</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">Nombre Completo</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">Apellidos</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">Nombres</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">ID COMET</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">Pa&iacute;s Nac.</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">F. Nacimiento</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">Categor&iacute;a</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;">Posici&oacute;n</th>
              <th style="padding:8px 6px;border:1px solid #e2e8f0;white-space:nowrap;"></th>
            </tr>
          </thead>
          <tbody id="cuerpoImportacion"></tbody>
        </table>
      </div>
    </div>
    <div class="modal-footer" style="padding:12px 20px;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;">
      <button class="btn btn-outline" onclick="closeModal('modalImportarVarios')">Cancelar</button>
      <button class="btn btn-primary" onclick="importarJugadores()" style="background:linear-gradient(135deg,#10b981,#059669);"><i class="fas fa-upload"></i> Importar Todo</button>
    </div>
  </div>
</div>

<!-- Modal Confirmar Acción -->
<div id="modalConfirmar" class="modal">
  <div class="modal-content" style="max-width:420px;">
    <div class="modal-header">
      <h3 id="confirmarTitulo">Confirmar</h3>
      <button class="modal-close" onclick="closeModal('modalConfirmar')">&times;</button>
    </div>
    <div class="modal-body" style="text-align:center;padding:30px;">
      <i id="confirmarIcono" class="fas fa-question-circle" style="font-size:48px;margin-bottom:15px;display:block;color:#3b82f6;"></i>
      <p id="confirmarMensaje" style="color:#475569;margin-bottom:24px;font-size:15px;">¿Estás seguro?</p>
      <form id="confirmarForm" method="POST" style="display:inline;">
        <input type="hidden" name="action" id="confirmarAccion" value="">
        <input type="hidden" name="user_id" id="confirmarUserId" value="">
        <input type="hidden" name="current_status" id="confirmarStatus" value="">
        <div style="display:flex;gap:10px;justify-content:center;">
          <button type="button" class="btn btn-outline" onclick="closeModal('modalConfirmar')">Cancelar</button>
          <button type="submit" class="btn" id="confirmarBtn">Confirmar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Edad -->
<div id="modalEdad" class="modal">
  <div class="modal-content" style="max-width:400px;">
    <div class="modal-header">
      <h3><i class="fas fa-birthday-cake"></i> Filtrar por Edad</h3>
      <button class="modal-close" onclick="closeModal('modalEdad')">&times;</button>
    </div>
    <div class="modal-body" style="padding:24px;">
      <div class="form-group">
        <label class="form-label">Edad mínima</label>
        <input type="number" id="filtroEdadMin" class="form-control" min="0" max="99" placeholder="Ej: 18">
      </div>
      <div class="form-group">
        <label class="form-label">Edad máxima</label>
        <input type="number" id="filtroEdadMax" class="form-control" min="0" max="99" placeholder="Ej: 30">
      </div>
      <button class="btn btn-primary" onclick="aplicarFiltroEdad()" style="width:100%;margin-top:10px;">
        <i class="fas fa-search"></i> Aplicar filtro
      </button>
    </div>
  </div>
</div>

<script>
var jugadores = <?php echo json_encode($players, JSON_UNESCAPED_UNICODE); ?>;
var filtroActual = { stat: 'total', smart: 'todos', busqueda: '', grupo: 'all', categoria: 'all', edadMin: '', edadMax: '' };

function renderizarTabla() {
  var tbody = document.getElementById('playersTableBody');
  var empty = document.getElementById('emptyState');
  var filtrados = jugadores.filter(function(j) {
    if (filtroActual.stat === 'activo' && !j.activo && j.estado !== 'activo') return false;
    if (filtroActual.stat === 'inactivo' && j.estado !== 'inactivo') return false;
    if (filtroActual.stat === 'eliminado' && j.estado !== 'eliminado') return false;
    if (filtroActual.stat === 'cumpleanos') {
      if (!j.fecha_nacimiento) return false;
      var b = new Date(j.fecha_nacimiento);
      var hoy = new Date();
      if (b.getMonth() !== hoy.getMonth() || b.getDate() !== hoy.getDate()) return false;
    }
    if (filtroActual.stat === 'escuela' && j.grupo !== 'ESCUELA') return false;
    if (filtroActual.stat === 'acf' && j.grupo !== 'ACF') return false;
    if (filtroActual.busqueda) {
      var q = filtroActual.busqueda.toLowerCase();
      var nombre = (j.nombre + ' ' + j.apellido).toLowerCase();
      if (nombre.indexOf(q) === -1 && (j.email || '').toLowerCase().indexOf(q) === -1) return false;
    }
    if (filtroActual.grupo !== 'all' && j.grupo !== filtroActual.grupo) return false;
    if (filtroActual.edadMin) {
      if (!j.fecha_nacimiento) return false;
      var edad = calcularEdad(j.fecha_nacimiento);
      if (edad < parseInt(filtroActual.edadMin)) return false;
    }
    if (filtroActual.edadMax) {
      if (!j.fecha_nacimiento) return false;
      var edad = calcularEdad(j.fecha_nacimiento);
      if (edad > parseInt(filtroActual.edadMax)) return false;
    }
    return true;
  });
  if (filtrados.length === 0) {
    tbody.innerHTML = '';
    empty.style.display = 'block';
    return;
  }
  empty.style.display = 'none';
  var html = '';
  filtrados.forEach(function(j, i) {
    var estado = j.estado || (j.activo ? 'activo' : 'inactivo');
    var badgeClass = estado === 'activo' ? 'success' : estado === 'inactivo' ? 'warning' : 'danger';
    var grupoBadge = j.grupo === 'ESCUELA' ? '<span class="badge" style="background:#dbeafe;color:#2563eb;padding:2px 10px;border-radius:6px;font-size:11px;">ESCUELA</span>' :
                      j.grupo === 'ACF' ? '<span class="badge" style="background:#d1fae5;color:#16a34a;padding:2px 10px;border-radius:6px;font-size:11px;">ACF</span>' : '-';
    var fechaNac = j.fecha_nacimiento ? new Date(j.fecha_nacimiento).toLocaleDateString('es-ES') : '-';
    var fechaReg = j.created_at ? new Date(j.created_at).toLocaleDateString('es-ES') : '-';
    var num = j.numero_camiseta || '-';
    var telefono = j.telefono || '-';
    var email = j.email || '-';
    html += '<tr>' +
      '<td>' + (i + 1) + '</td>' +
      '<td><strong>' + j.nombre + ' ' + j.apellido + '</strong></td>' +
      '<td>' + grupoBadge + '</td>' +
      '<td>' + (j.posiciones || '-') + '</td>' +
      '<td>' + num + '</td>' +
      '<td><span class="badge" style="background:' + (estado==='activo'?'#d1fae5;color:#16a34a':estado==='inactivo'?'#fef3c7;color:#d97706':'#fecaca;color:#dc2626') + ';padding:2px 10px;border-radius:6px;font-size:11px;">' + estado + '</span></td>' +
      '<td>' + fechaNac + '</td>' +
      '<td>' + fechaReg + '</td>' +
      '<td>' + email + '</td>' +
      '<td>' + telefono + '</td>' +
      '<td>' +
        '<div style="display:flex;gap:4px;">' +
          '<button class="btn btn-sm" style="background:#3b82f6;color:white;padding:5px 10px;border-radius:8px;border:none;cursor:pointer;" onclick="verJugador(' + j.id + ')" title="Ver"><i class="fas fa-eye"></i></button>' +
          '<button class="btn btn-primary btn-sm" onclick="abrirEditar(' + j.id + ')"><i class="fas fa-edit"></i></button>' +
          '<button class="btn btn-' + (estado==='activo'?'warning':'success') + ' btn-sm" onclick="confirmarEstado(' + j.id + ',\'' + estado + '\')"><i class="fas fa-' + (estado==='activo'?'pause':'play') + '"></i></button>' +
          '<button class="btn btn-danger btn-sm" onclick="confirmarEliminar(' + j.id + ')"><i class="fas fa-trash"></i></button>' +
        '</div>' +
      '</td>' +
      '</tr>';
  });
  tbody.innerHTML = html;
}

function calcularEdad(fecha) {
  var hoy = new Date();
  var nac = new Date(fecha);
  var edad = hoy.getFullYear() - nac.getFullYear();
  var m = hoy.getMonth() - nac.getMonth();
  if (m < 0 || (m === 0 && hoy.getDate() < nac.getDate())) edad--;
  return edad;
}

function toggleStatFilter(el, filtro) {
  document.querySelectorAll('.stat-btn').forEach(function(b) { b.classList.remove('active'); });
  el.classList.add('active');
  filtroActual.stat = filtro;
  renderizarTabla();
}

function openAgeModal() { openModal('modalEdad'); }

function aplicarFiltroEdad() {
  filtroActual.edadMin = document.getElementById('filtroEdadMin').value;
  filtroActual.edadMax = document.getElementById('filtroEdadMax').value;
  closeModal('modalEdad');
  renderizarTabla();
}

function toggleSmartFilter(el) {
  document.querySelectorAll('.smart-btn').forEach(function(b) { b.classList.remove('active'); });
  el.classList.add('active');
  filtroActual.smart = el.getAttribute('data-type');
  document.getElementById('grupoFilters').style.display = filtroActual.smart === 'grupo' ? 'block' : 'none';
  document.getElementById('dateBirthFilters').style.display = filtroActual.smart === 'fecha_nacimiento' ? 'block' : 'none';
  document.getElementById('dynamicSearchContainer').style.display = filtroActual.smart === 'nombre' ? 'block' : 'none';
  if (filtroActual.smart === 'todos') {
    filtroActual.busqueda = '';
    document.getElementById('searchInput').value = '';
    renderizarTabla();
  }
}

function selectGrupoFilter(el) {
  document.querySelectorAll('[data-grupo]').forEach(function(b) { b.classList.remove('active'); });
  el.classList.add('active');
  filtroActual.grupo = el.getAttribute('data-grupo');
  renderizarTabla();
}

function buscarJugador() {
  filtroActual.busqueda = document.getElementById('searchInput').value;
  renderizarTabla();
}

function verJugador(id) {
  var j = jugadores.find(function(x) { return x.id === id; });
  if (!j) return;
  document.getElementById('verNombre').textContent = j.nombre + ' ' + j.apellido;
  var b = document.getElementById('verBody');
  var edad = j.fecha_nacimiento ? calcularEdad(j.fecha_nacimiento) + ' a&ntilde;os' : '-';
  var foto = j.foto ? '<img src="../' + j.foto + '" style="width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid #e2e8f0;">' : '<div style="width:80px;height:80px;border-radius:50%;background:linear-gradient(135deg,#1e3c72,#2a5298);display:flex;align-items:center;justify-content:center;font-size:32px;color:white;margin:0 auto;"><i class="fas fa-user"></i></div>';
  b.innerHTML = '<div style="text-align:left;">' +
    '<div style="text-align:center;margin-bottom:20px;">' + foto + '<h3 style="margin:10px 0 4px;color:#0f172a;">' + j.nombre + ' ' + j.apellido + '</h3><span style="color:#64748b;font-size:13px;">' + (j.posiciones || 'Sin posici&oacute;n') + '</span></div>' +
    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">' +
      '<div style="background:#f8fafc;border-radius:10px;padding:10px;"><div style="font-size:11px;color:#94a3b8;">Email</div><div style="font-weight:600;color:#0f172a;font-size:13px;">' + (j.email || '-') + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:10px;"><div style="font-size:11px;color:#94a3b8;">Tel&eacute;fono</div><div style="font-weight:600;color:#0f172a;font-size:13px;">' + (j.telefono || '-') + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:10px;"><div style="font-size:11px;color:#94a3b8;">Edad</div><div style="font-weight:600;color:#0f172a;font-size:13px;">' + edad + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:10px;"><div style="font-size:11px;color:#94a3b8;">Grupo</div><div style="font-weight:600;color:#0f172a;font-size:13px;">' + (j.grupo || '-') + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:10px;"><div style="font-size:11px;color:#94a3b8;">Camiseta</div><div style="font-weight:600;color:#0f172a;font-size:13px;">' + (j.numero_camiseta || '-') + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:10px;"><div style="font-size:11px;color:#94a3b8;">Altura / Peso</div><div style="font-weight:600;color:#0f172a;font-size:13px;">' + (j.altura || '-') + 'm / ' + (j.peso || '-') + 'kg</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:10px;"><div style="font-size:11px;color:#94a3b8;">ID COMET</div><div style="font-weight:600;color:#0f172a;font-size:13px;">' + (j.id_comet || '-') + '</div></div>' +
      '<div style="background:#f8fafc;border-radius:10px;padding:10px;"><div style="font-size:11px;color:#94a3b8;">Pa&iacute;s Nac.</div><div style="font-weight:600;color:#0f172a;font-size:13px;">' + (j.pais_nacimiento || '-') + '</div></div>' +
    '</div></div>';
  openModal('modalVer');
}
function abrirEditar(id) {
  var j = jugadores.find(function(x) { return x.id === id; });
  if (!j) return;
  document.getElementById('editUserId').value = j.id;
  document.getElementById('editNombre').value = j.nombre || '';
  document.getElementById('editApellido').value = j.apellido || '';
  document.getElementById('editEmail').value = j.email || '';
  document.getElementById('editTelefono').value = j.telefono || '';
  document.getElementById('editFechaNac').value = j.fecha_nacimiento || '';
  document.getElementById('editGenero').value = j.genero || 'M';
  document.getElementById('editGrupo').value = j.grupo || 'ESCUELA';
  document.getElementById('editNumero').value = j.numero_camiseta || '';
  document.getElementById('editPosicion').value = j.posiciones || '';
  document.getElementById('editPosEsp').value = j.posicion_especifica || '';
  document.getElementById('editAltura').value = j.altura || '';
  document.getElementById('editPeso').value = j.peso || '';
  document.getElementById('editPie').value = j.pie_preferido || 'derecho';
  document.getElementById('editIdComet').value = j.id_comet || '';
  document.getElementById('editPaisNac').value = j.pais_nacimiento || '';
  var fp = document.getElementById('editFotoPreview');
  if (j.foto) { fp.innerHTML = '<img src="../' + j.foto + '" style="width:100%;height:100%;object-fit:cover;">'; fp.style.border = '2px solid #22c55e'; }
  else { fp.innerHTML = '<i class="fas fa-user"></i>'; fp.style.border = '2px dashed #e2e8f0'; }
  openModal('modalEditar');
}
function guardarEdicion() {
  var form = document.getElementById('formEditar');
  var data = new FormData(form);
  showToast('Guardando cambios...', 'info');
  fetch('jugadores.php', { method: 'POST', body: data })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      if (res.success) { showToast('Jugador actualizado correctamente', 'success'); closeModal('modalEditar'); setTimeout(function(){ location.reload(); }, 500); }
      else { showToast('Error: ' + (res.message || 'desconocido'), 'error'); }
    })
    .catch(function() { showToast('Error de conexi&oacute;n', 'error'); });
}

function confirmarEstado(id, estadoActual) {
  document.getElementById('confirmarTitulo').textContent = estadoActual === 'activo' ? 'Desactivar jugador' : 'Activar jugador';
  document.getElementById('confirmarMensaje').textContent = estadoActual === 'activo' ? '¿Desactivar este jugador?' : '¿Activar este jugador?';
  document.getElementById('confirmarIcono').style.color = estadoActual === 'activo' ? '#f59e0b' : '#22c55e';
  document.getElementById('confirmarIcono').className = 'fas fa-' + (estadoActual === 'activo' ? 'pause-circle' : 'play-circle');
  document.getElementById('confirmarBtn').className = 'btn btn-' + (estadoActual === 'activo' ? 'warning' : 'success');
  document.getElementById('confirmarBtn').innerHTML = '<i class="fas fa-' + (estadoActual === 'activo' ? 'pause' : 'play') + '"></i> ' + (estadoActual === 'activo' ? 'Desactivar' : 'Activar');
  document.getElementById('confirmarAccion').value = 'toggle_status';
  document.getElementById('confirmarUserId').value = id;
  document.getElementById('confirmarStatus').value = estadoActual;
  openModal('modalConfirmar');
}

function confirmarEliminar(id) {
  document.getElementById('confirmarTitulo').textContent = 'Eliminar jugador';
  document.getElementById('confirmarMensaje').textContent = '¿Mover a la papelera? Esta acción se puede deshacer.';
  document.getElementById('confirmarIcono').style.color = '#ef4444';
  document.getElementById('confirmarIcono').className = 'fas fa-trash';
  document.getElementById('confirmarBtn').className = 'btn btn-danger';
  document.getElementById('confirmarBtn').innerHTML = '<i class="fas fa-trash"></i> Eliminar';
  document.getElementById('confirmarAccion').value = 'delete_player';
  document.getElementById('confirmarUserId').value = id;
  document.getElementById('confirmarStatus').value = '';
  openModal('modalConfirmar');
}

var filaCount = 0;
function agregarFilaImportacion(datos) {
  filaCount++;
  var tbody = document.getElementById('cuerpoImportacion');
  var tr = document.createElement('tr');
  datos = datos || {};
  tr.innerHTML =
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;text-align:center;vertical-align:middle;font-size:12px;color:#64748b;" class="fila-idx">' + filaCount + '</td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;"><input type="text" class="input-ie nombre-completo" value="' + (datos.nombre_completo || '') + '" placeholder="APELLIDOS NOMBRES" style="width:160px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;background:#fff;" oninput="parsearNombreCompleto(this)"></td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;"><input type="text" class="input-ie apellidos" value="' + (datos.apellidos || '') + '" placeholder="Apellidos" style="width:120px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;background:#fff;"></td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;"><input type="text" class="input-ie nombres" value="' + (datos.nombres || '') + '" placeholder="Nombres" style="width:120px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;background:#fff;"></td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;"><input type="text" class="input-ie id-comet" value="' + (datos.id_comet || '') + '" placeholder="ID COMET" style="width:100px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;background:#fff;"></td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;"><input type="text" class="input-ie pais-nacimiento" value="' + (datos.pais_nacimiento || '') + '" placeholder="Pa&iacute;s" style="width:100px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;background:#fff;"></td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;"><input type="text" class="input-ie fecha-nacimiento" value="' + (datos.fecha_nacimiento || '') + '" placeholder="dd.mm.aaaa" style="width:100px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;background:#fff;" oninput="autoCategoriaDesdeFecha(this)"></td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;"><input type="text" class="input-ie categoria" value="' + (datos.categoria || '') + '" placeholder="Categor&iacute;a" style="width:90px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;background:#f0fdf4;font-weight:500;" readonly></td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;"><input type="text" class="input-ie posicion" value="' + (datos.posicion || '') + '" placeholder="Pos." style="width:80px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;background:#fff;"></td>' +
    '<td style="padding:4px 6px;border:1px solid #e2e8f0;vertical-align:middle;text-align:center;"><button onclick="eliminarFilaImportacion(this)" style="background:none;border:none;color:#ef4444;cursor:pointer;font-size:16px;" title="Eliminar">&times;</button></td>';
  tr.dataset.index = filaCount;
  // Si es un pegado masivo, parsear automaticamente
  if (datos.nombre_completo && !datos.apellidos && !datos.nombres) parsearNombreCompleto(tr.querySelector('.nombre-completo'));
  tbody.appendChild(tr);
  actualizarContador();
}
function parsearNombreCompleto(input) {
  var tr = input.closest('tr');
  var val = input.value.trim().replace(/\s+/g, ' ');
  var apellidosInput = tr.querySelector('.apellidos');
  var nombresInput = tr.querySelector('.nombres');
  if (val.indexOf(',') > -1) {
    var parts = val.split(',');
    apellidosInput.value = parts[0].trim();
    nombresInput.value = parts[1] ? parts[1].trim() : '';
  } else {
    var words = val.split(' ');
    if (words.length >= 4) {
      apellidosInput.value = words.slice(0, 2).join(' ');
      nombresInput.value = words.slice(2).join(' ');
    } else if (words.length === 3) {
      apellidosInput.value = words[0];
      nombresInput.value = words.slice(1).join(' ');
    } else if (words.length === 2) {
      apellidosInput.value = words[0];
      nombresInput.value = words[1];
    } else {
      apellidosInput.value = val;
      nombresInput.value = '';
    }
  }
}
var categoriasEdad = [<?php
  $stmt_cat = $pdo->query("SELECT nombre, edad_min, edad_max FROM categorias WHERE activa=1 ORDER BY edad_min");
  $cat_arr = [];
  while ($c = $stmt_cat->fetch(PDO::FETCH_ASSOC)) {
    $cat_arr[] = '{nombre:"' . $c['nombre'] . '",min:' . (int)$c['edad_min'] . ',max:' . (int)$c['edad_max'] . '}';
  }
  echo implode(',', $cat_arr);
?>];
function autoCategoriaDesdeFecha(input) {
  var tr = input.closest('tr');
  var fechaStr = input.value.trim();
  var catInput = tr.querySelector('.categoria');
  if (!fechaStr) { catInput.value = ''; return; }
  var parts = fechaStr.split('.');
  if (parts.length !== 3) { catInput.value = ''; return; }
  var dia = parseInt(parts[0]), mes = parseInt(parts[1]), anio = parseInt(parts[2]);
  if (isNaN(dia) || isNaN(mes) || isNaN(anio)) { catInput.value = ''; return; }
  var nac = new Date(anio, mes - 1, dia);
  var hoy = new Date();
  var edad = hoy.getFullYear() - nac.getFullYear();
  var m = hoy.getMonth() - nac.getMonth();
  if (m < 0 || (m === 0 && hoy.getDate() < nac.getDate())) edad--;
  for (var i = 0; i < categoriasEdad.length; i++) {
    if (edad >= categoriasEdad[i].min && edad <= categoriasEdad[i].max) {
      catInput.value = categoriasEdad[i].nombre;
      return;
    }
  }
  catInput.value = 'SIN CAT.';
}
function eliminarFilaImportacion(btn) {
  btn.closest('tr').remove();
  actualizarContador();
}
function actualizarContador() {
  var total = document.querySelectorAll('#cuerpoImportacion tr').length;
  document.getElementById('importContador').textContent = total + ' jugador' + (total !== 1 ? 'es' : '');
}
function importarJugadores() {
  var filas = document.querySelectorAll('#cuerpoImportacion tr');
  if (filas.length === 0) { showToast('Agrega al menos un jugador', 'error'); return; }
  var data = [];
  for (var i = 0; i < filas.length; i++) {
    var f = filas[i];
    var apellidos = f.querySelector('.apellidos').value.trim();
    var nombres = f.querySelector('.nombres').value.trim();
    if (!apellidos || !nombres) continue;
    data.push({
      apellidos: apellidos,
      nombres: nombres,
      id_comet: f.querySelector('.id-comet').value.trim(),
      pais_nacimiento: f.querySelector('.pais-nacimiento').value.trim(),
      fecha_nacimiento: f.querySelector('.fecha-nacimiento').value.trim(),
      categoria: f.querySelector('.categoria').value.trim(),
      posicion: f.querySelector('.posicion').value.trim()
    });
  }
  if (data.length === 0) { showToast('Completa los datos requeridos', 'error'); return; }
  var btn = document.querySelector('.modal-footer .btn-primary');
  btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Importando...';
  var formData = new FormData();
  formData.append('action', 'bulk_import');
  formData.append('data', JSON.stringify(data));
  fetch('jugadores.php', { method: 'POST', body: formData })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      btn.disabled = false; btn.innerHTML = '<i class="fas fa-upload"></i> Importar Todo';
      if (res.success) {
        var msg = res.imported + ' jugador' + (res.imported !== 1 ? 'es' : '') + ' importado' + (res.imported !== 1 ? 's' : '') + ' correctamente';
        if (res.errors && res.errors.length > 0) msg += '. ' + res.errors.length + ' error' + (res.errors.length !== 1 ? 'es' : '');
        showToast(msg, res.errors && res.errors.length > 0 ? 'warning' : 'success');
        if (res.imported > 0) setTimeout(function(){ location.reload(); }, 1000);
      } else {
        showToast('Error: ' + (res.message || 'desconocido'), 'error');
      }
    })
    .catch(function() {
      btn.disabled = false; btn.innerHTML = '<i class="fas fa-upload"></i> Importar Todo';
      showToast('Error de conexi&oacute;n', 'error');
    });
}
function pegarMultiplesJugadores(texto) {
  var lineas = texto.trim().split('\n');
  for (var i = 0; i < lineas.length; i++) {
    var l = lineas[i].trim();
    if (!l) continue;
    agregarFilaImportacion({ nombre_completo: l });
  }
}
function descargarPlantilla() {
  var plantilla = '';
  for (var i = 1; i <= 5; i++) {
    plantilla += 'NOMBRE COMPLETO: Apellidos Nombres\n';
    plantilla += 'ID COMET: \n';
    plantilla += 'APELLIDOS: \n';
    plantilla += 'NOMBRES: \n';
    plantilla += 'PAIS NACIMIENTO: \n';
    plantilla += 'F. NACIMIENTO: dd.mm.aaaa\n';
    plantilla += 'CATEGORIA: \n';
    plantilla += 'POSICION: \n\n';
  }
  plantilla += '=== EJEMPLO ===\n';
  plantilla += 'NOMBRE COMPLETO: VIRUEZ RUIZ ISAI LEANDRO\n';
  plantilla += 'ID COMET: 8407138\n';
  plantilla += 'APELLIDOS: VIRUEZ RUIZ\n';
  plantilla += 'NOMBRES: ISAI LEANDRO\n';
  plantilla += 'PAIS NACIMIENTO: BOLIVIA\n';
  plantilla += 'F. NACIMIENTO: 15.12.2011\n';
  plantilla += 'CATEGORIA: SUB-15\n';
  plantilla += 'POSICION: Delantero\n';
  var blob = new Blob([plantilla], { type: 'text/plain;charset=utf-8' });
  var url = URL.createObjectURL(blob);
  var a = document.createElement('a'); a.href = url; a.download = 'plantilla_importacion_jugadores.txt';
  document.body.appendChild(a); a.click(); document.body.removeChild(a); URL.revokeObjectURL(url);
}
function subirArchivo(input) {
  var file = input.files[0];
  if (!file) return;
  var reader = new FileReader();
  reader.onload = function(e) {
    var texto = e.target.result;
    var bloques = texto.split(/\n\s*\n/);
    document.querySelector('#cuerpoImportacion').innerHTML = '';
    filaCount = 0;
    for (var i = 0; i < bloques.length; i++) {
      var bloque = bloques[i].trim();
      if (!bloque || bloque.indexOf('===') === 0) continue;
      var lineas = bloque.split('\n');
      var datos = { nombre_completo: '', apellidos: '', nombres: '', id_comet: '', pais_nacimiento: '', fecha_nacimiento: '', categoria: '', posicion: '' };
      for (var j = 0; j < lineas.length; j++) {
        var l = lineas[j].trim();
        if (!l) continue;
        var lower = l.toUpperCase();
        if (lower.indexOf('NOMBRE COMPLETO:') === 0) datos.nombre_completo = l.substring(l.indexOf(':') + 1).trim();
        else if (lower.indexOf('ID COMET:') === 0) datos.id_comet = l.substring(l.indexOf(':') + 1).trim();
        else if (lower.indexOf('APELLIDOS:') === 0) datos.apellidos = l.substring(l.indexOf(':') + 1).trim();
        else if (lower.indexOf('NOMBRES:') === 0) datos.nombres = l.substring(l.indexOf(':') + 1).trim();
        else if (lower.indexOf('PAIS NACIMIENTO:') === 0 || lower.indexOf('PAÍS NACIMIENTO:') === 0) datos.pais_nacimiento = l.substring(l.indexOf(':') + 1).trim();
        else if (lower.indexOf('F. NACIMIENTO:') === 0) datos.fecha_nacimiento = l.substring(l.indexOf(':') + 1).trim();
        else if (lower.indexOf('CATEGORIA:') === 0 || lower.indexOf('CATEGORÍA:') === 0) datos.categoria = l.substring(l.indexOf(':') + 1).trim();
        else if (lower.indexOf('POSICION:') === 0 || lower.indexOf('POSICIÓN:') === 0) datos.posicion = l.substring(l.indexOf(':') + 1).trim();
        else if (datos.nombre_completo === '' && l.indexOf(':') === -1) datos.nombre_completo = l;
      }
      agregarFilaImportacion(datos);
    }
    showToast('Archivo cargado: ' + document.querySelectorAll('#cuerpoImportacion tr').length + ' jugadores', 'success');
  };
  reader.readAsText(file);
  input.value = '';
}

document.addEventListener('DOMContentLoaded', function() {
  renderizarTabla();
  // Auto-abrir modal si viene desde sidebar
  if (window.location.search.indexOf('action=elegir') > -1) {
    openModal('modalElegirImportacion');
    window.history.replaceState({}, document.title, window.location.pathname);
  }
  // Capturar pegado masivo
  document.addEventListener('keydown', function(e) {
    if (e.ctrlKey && e.key === 'v') {
      setTimeout(function() {
        var activo = document.querySelector('#modalImportarVarios.activo');
        if (activo) {
          var focused = document.querySelector('#modalImportarVarios .nombre-completo:focus');
          if (focused) {
            var val = focused.value;
            if (val.split('\n').length > 3) {
              e.preventDefault();
              document.querySelector('#cuerpoImportacion').innerHTML = '';
              filaCount = 0;
              pegarMultiplesJugadores(val);
            }
          }
        }
      }, 50);
    }
  });
});
</script>
<?php include 'includes/footer.php'; ?>
