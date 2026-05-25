<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
require_once '../../config/config.php';
$pdo = getDBConnection();

$upload_dir = '../../uploads/logos/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

function normalizarNombreEquipo($nombre, $pdo, $torneo_id) {
    $nombre_limpio = trim(strtoupper($nombre));
    $nombre_limpio = preg_replace('/\s+/', ' ', $nombre_limpio);
    $nombre_limpio = preg_replace('/^[.\-_\s]+/', '', $nombre_limpio);
    $nombre_limpio = preg_replace('/[.\-_\s]+$/', '', $nombre_limpio);
    
    $mapeo = [
        'JMP SOCCER' => 'JMP SOCCER',
        'NACIONAL COTOCA' => 'NACIONAL COTOCA FC',
        'POT. DE CAMPEONES' => 'POT. DE CAMPEONES FC',
        'SEBASTIA PAGADOR' => 'SEBASTIA PAGADOR',
        'KEY POINT STAR' => 'KEY POINT STAR OF',
        'ESTUDIANTES DEL NI' => 'ESTUDIANTES DEL N.I.',
        'MAQ CELESTE' => 'MAQ. CELESTE SC CITY FC',
        'LA GUARDIA FC' => 'La Guardia FC',
        'LA GUARDIA' => 'La Guardia FC',
        'GUARDIA FC' => 'La Guardia FC',
        'CRACKS FC' => 'CRACK FC',
        'CRACK' => 'CRACK FC',
        'REAL AMERICANA' => 'Real América FC',
        'REAL AMERICA' => 'Real América FC',
    ];

    if (isset($mapeo[$nombre_limpio])) {
        return $mapeo[$nombre_limpio];
    }

    $stmt = $pdo->prepare("SELECT nombre_externo FROM torneo_equipos WHERE torneo_id = ? AND LOWER(TRIM(nombre_externo)) = LOWER(TRIM(?))");
    $stmt->execute([$torneo_id, $nombre]);
    $exacto = $stmt->fetchColumn();
    if ($exacto) return $exacto;

    $stmt = $pdo->prepare("SELECT nombre_externo FROM torneo_equipos WHERE torneo_id = ? AND LOWER(nombre_externo) LIKE LOWER(?) LIMIT 1");
    $busqueda = "%$nombre%";
    $stmt->execute([$torneo_id, $busqueda]);
    $parcial = $stmt->fetchColumn();
    if ($parcial) return $parcial;

    return $nombre;
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    try {
        if ($_GET['ajax'] === 'get_partidos') {
            $torneo_id = (int)$_GET['torneo_id'];
            $equipo = isset($_GET['equipo']) ? $_GET['equipo'] : '';
            $estado = isset($_GET['estado']) ? $_GET['estado'] : 'todos';
            $fecha = isset($_GET['fecha']) ? $_GET['fecha'] : '';
            $busqueda = isset($_GET['busqueda']) ? $_GET['busqueda'] : '';
            $jornada = isset($_GET['jornada']) ? $_GET['jornada'] : '';
            
            $sql = "SELECT * FROM partidos WHERE torneo_id = ?";
            $params = [$torneo_id];
            
            if ($equipo) {
                $sql .= " AND (equipo_local = ? OR equipo_visitante = ?)";
                $params[] = $equipo;
                $params[] = $equipo;
            }
            if ($estado !== 'todos') {
                $sql .= " AND estado = ?";
                $params[] = $estado;
            }
            if ($fecha) {
                $sql .= " AND fecha_partido = ?";
                $params[] = $fecha;
            }
            if ($jornada && $jornada !== 'todas') {
                $sql .= " AND fase = ?";
                $params[] = $jornada;
            }
            if ($busqueda) {
                $sql .= " AND (equipo_local LIKE ? OR equipo_visitante LIKE ? OR fecha_partido LIKE ?)";
                $busqueda_param = "%$busqueda%";
                $params[] = $busqueda_param;
                $params[] = $busqueda_param;
                $params[] = $busqueda_param;
            }
            
            $sql .= " ORDER BY fecha_partido ASC, hora_partido ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $partidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'partidos' => $partidos]);
            exit;
        }

        if ($_GET['ajax'] === 'get_match') {
            $match_id = (int)$_GET['id'];
            $stmt = $pdo->prepare("SELECT p.*, 
                (SELECT logo FROM torneo_equipos WHERE torneo_id = p.torneo_id AND nombre_externo = p.equipo_local) as logo_local,
                (SELECT logo FROM torneo_equipos WHERE torneo_id = p.torneo_id AND nombre_externo = p.equipo_visitante) as logo_visitante
                FROM partidos p WHERE id = ?");
            $stmt->execute([$match_id]);
            $match = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($match) {
                $detalles = null;
                if (!empty($match['detalles_partido'])) {
                    $detalles = json_decode($match['detalles_partido'], true);
                }
                $match['detalles'] = $detalles;
                echo json_encode(['success' => true, 'match' => $match]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Partido no encontrado']);
            }
            exit;
        }

        if ($_GET['ajax'] === 'get_match_details') {
            $match_id = (int)$_GET['id'];
            $stmt = $pdo->prepare("SELECT detalles_partido, resultado_local, resultado_visitante, estado FROM partidos WHERE id = ?");
            $stmt->execute([$match_id]);
            $match = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($match) {
                $detalles = !empty($match['detalles_partido']) ? json_decode($match['detalles_partido'], true) : null;
                echo json_encode([
                    'success' => true,
                    'resultado' => ['local' => $match['resultado_local'], 'visitante' => $match['resultado_visitante']],
                    'estado' => $match['estado'],
                    'detalles' => $detalles
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Partido no encontrado']);
            }
            exit;
        }

        if ($_GET['ajax'] === 'get_team_stats') {
            $equipo = $_GET['equipo'];
            $torneo_id = (int)$_GET['torneo_id'];
            $stmt = $pdo->prepare("SELECT * FROM partidos WHERE torneo_id = ? AND estado = 'finalizado' AND (equipo_local = ? OR equipo_visitante = ?) ORDER BY fecha_partido DESC");
            $stmt->execute([$torneo_id, $equipo, $equipo]);
            $partidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stats = ['pj' => 0, 'pg' => 0, 'pe' => 0, 'pp' => 0, 'gf' => 0, 'gc' => 0, 'racha' => []];
            foreach ($partidos as $p) {
                $stats['pj']++;
                $es_local = ($p['equipo_local'] === $equipo);
                $goles_a = $es_local ? $p['resultado_local'] : $p['resultado_visitante'];
                $goles_b = $es_local ? $p['resultado_visitante'] : $p['resultado_local'];
                $stats['gf'] += $goles_a;
                $stats['gc'] += $goles_b;
                if ($goles_a > $goles_b) {
                    $stats['pg']++;
                    $stats['racha'][] = 'V';
                } elseif ($goles_a == $goles_b) {
                    $stats['pe']++;
                    $stats['racha'][] = 'E';
                } else {
                    $stats['pp']++;
                    $stats['racha'][] = 'D';
                }
            }
            $stats['dg'] = $stats['gf'] - $stats['gc'];
            $stats['pts'] = ($stats['pg'] * 3) + $stats['pe'];
            $stats['racha'] = array_slice($stats['racha'], 0, 5);
            echo json_encode(['success' => true, 'stats' => $stats, 'partidos' => $partidos]);
            exit;
        }

        if ($_GET['ajax'] === 'get_calendar') {
            $torneo_id = (int)$_GET['torneo_id'];
            $mes = isset($_GET['mes']) ? (int)$_GET['mes'] : date('m');
            $anio = isset($_GET['anio']) ? (int)$_GET['anio'] : date('Y');
            $primer_dia = "$anio-" . str_pad($mes, 2, '0', STR_PAD_LEFT) . "-01";
            $ultimo_dia = date('Y-m-t', strtotime($primer_dia));
            $stmt = $pdo->prepare("SELECT * FROM partidos WHERE torneo_id = ? AND fecha_partido BETWEEN ? AND ? ORDER BY fecha_partido ASC, hora_partido ASC");
            $stmt->execute([$torneo_id, $primer_dia, $ultimo_dia]);
            $partidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $dias_mes = [];
            $current = new DateTime($primer_dia);
            $end = new DateTime($ultimo_dia);
            while ($current <= $end) {
                $date_str = $current->format('Y-m-d');
                $partidos_dia = array_filter($partidos, function($p) use ($date_str) {
                    return $p['fecha_partido'] === $date_str;
                });
                $dias_mes[] = [
                    'fecha' => $current->format('Y-m-d'),
                    'dia_numero' => (int)$current->format('d'),
                    'dia_semana' => $current->format('N'),
                    'partidos' => array_values($partidos_dia)
                ];
                $current->modify('+1 day');
            }
            echo json_encode([
                'success' => true,
                'dias' => $dias_mes,
                'mes_actual' => $mes,
                'anio_actual' => $anio,
                'nombre_mes' => date('F', mktime(0, 0, 0, $mes, 1))
            ]);
            exit;
        }

        if ($_GET['ajax'] === 'validate_team') {
            $nombre = trim($_GET['name']);
            $torneo_id = (int)$_GET['torneo_id'];
            $nombre_oficial = normalizarNombreEquipo($nombre, $pdo, $torneo_id);
            
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM torneo_equipos WHERE torneo_id = ? AND LOWER(TRIM(nombre_externo)) = LOWER(TRIM(?))");
            $stmt->execute([$torneo_id, $nombre]);
            $es_exacto = $stmt->fetchColumn() > 0;
            
            $sugerencias = [];
            if (!$es_exacto) {
                $stmt = $pdo->prepare("SELECT nombre_externo FROM torneo_equipos WHERE torneo_id = ? AND LOWER(nombre_externo) LIKE LOWER(?) LIMIT 5");
                $busqueda = "%$nombre%";
                $stmt->execute([$torneo_id, $busqueda]);
                $sugerencias = $stmt->fetchAll(PDO::FETCH_COLUMN);
            }
            
            echo json_encode([
                'success' => true,
                'validation' => [
                    'original' => $nombre,
                    'normalizado' => $nombre_oficial,
                    'exacto' => $es_exacto,
                    'sugerencias' => $sugerencias
                ]
            ]);
            exit;
        }

        if ($_GET['ajax'] === 'save_imported_matches') {
            $input = file_get_contents('php://input');
            $data = json_decode($input, true);
            if (!$data || !isset($data['matches'])) {
                echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
                exit;
            }
            
            $torneo_id = (int)$data['torneo_id'];
            $matches = $data['matches'];
            $count = 0;
            $updated = 0;
            $created = 0;
            
            foreach ($matches as $m) {
                $local = normalizarNombreEquipo(trim($m['local']), $pdo, $torneo_id);
                $visitante = normalizarNombreEquipo(trim($m['visitante']), $pdo, $torneo_id);
                $gl = (int)$m['goles_local'];
                $gv = (int)$m['goles_visitante'];
                $fase = trim($m['fase']);
                
                $stmt = $pdo->prepare("SELECT id FROM partidos WHERE torneo_id = ? AND fase = ? AND ((equipo_local = ? AND equipo_visitante = ?) OR (equipo_local = ? AND equipo_visitante = ?))");
                $stmt->execute([$torneo_id, $fase, $local, $visitante, $visitante, $local]);
                $existing = $stmt->fetch();
                
                if ($existing) {
                    $stmt = $pdo->prepare("UPDATE partidos SET resultado_local = ?, resultado_visitante = ?, estado = 'finalizado', updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$gl, $gv, $existing['id']]);
                    $updated++;
                } else {
                    $stmt = $pdo->prepare("INSERT INTO partidos (torneo_id, equipo_local, equipo_visitante, resultado_local, resultado_visitante, fase, estado, fecha_partido, hora_partido, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 'finalizado', CURDATE(), '00:00', NOW(), NOW())");
                    $stmt->execute([$torneo_id, $local, $visitante, $gl, $gv, $fase]);
                    $created++;
                }
                $count++;
            }
            echo json_encode([
                'success' => true,
                'message' => "✅ Carga exitosa: $updated actualizados, $created creados (total: $count)"
            ]);
            exit;
        }
        
        if ($_GET['ajax'] === 'save_imported_fechas') {
            $input = file_get_contents('php://input');
            $data = json_decode($input, true);
            if (!$data || !isset($data['matches'])) {
                echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
                exit;
            }
            
            $torneo_id = (int)$data['torneo_id'];
            $matches = $data['matches'];
            $count = 0;
            $created = 0;
            $skipped = 0;
            
            foreach ($matches as $m) {
                $local = normalizarNombreEquipo(trim($m['local']), $pdo, $torneo_id);
                $visitante = normalizarNombreEquipo(trim($m['visitante']), $pdo, $torneo_id);
                $fecha = isset($m['fecha']) ? $m['fecha'] : date('Y-m-d');
                $hora = isset($m['hora']) ? $m['hora'] : '00:00';
                $cancha = isset($m['cancha']) ? $m['cancha'] : '';
                $fase = isset($m['fase']) ? $m['fase'] : 'Fecha 1';
                
                if (empty($local) || empty($visitante) || $local === $visitante) {
                    $skipped++;
                    continue;
                }
                
                $stmt = $pdo->prepare("SELECT id FROM partidos WHERE torneo_id = ? AND fecha_partido = ? AND hora_partido = ? AND ((equipo_local = ? AND equipo_visitante = ?) OR (equipo_local = ? AND equipo_visitante = ?))");
                $stmt->execute([$torneo_id, $fecha, $hora, $local, $visitante, $visitante, $local]);
                
                if (!$stmt->fetch()) {
                    $stmt = $pdo->prepare("INSERT INTO partidos (torneo_id, equipo_local, equipo_visitante, fecha_partido, hora_partido, cancha, fase, estado, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'programado', NOW(), NOW())");
                    $stmt->execute([$torneo_id, $local, $visitante, $fecha, $hora, $cancha, $fase]);
                    $created++;
                } else {
                    $skipped++;
                }
                $count++;
            }
            
            echo json_encode([
                'success' => true,
                'message' => "✅ Programación guardada: $created creados, $skipped omitidos (duplicados) (total: $count)"
            ]);
            exit;
        }
        
        if ($_GET['ajax'] === 'update_matches_bulk') {
            $input = file_get_contents('php://input');
            $data = json_decode($input, true);

            if (!$data) {
                echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
                exit;
            }

            $torneo_id = (int)$data['torneo_id'];
            $updates = isset($data['updates']) ? $data['updates'] : [];
            $deletes = isset($data['deletes']) ? $data['deletes'] : [];
            
            $count_updated = 0;
            $count_deleted = 0;

            try {
                foreach ($updates as $match) {
                    $id = (int)$match['id'];
                    $fecha = $match['date'];
                    $hora = $match['time'];
                    $cancha = isset($match['stadium']) ? $match['stadium'] : '';
                    $fase = isset($match['fase']) ? $match['fase'] : '';
                    
                    $stmt = $pdo->prepare("UPDATE partidos SET fecha_partido = ?, hora_partido = ?, cancha = ?, fase = ? WHERE id = ? AND torneo_id = ?");
                    $stmt->execute([$fecha, $hora, $cancha, $fase, $id, $torneo_id]);
                    $count_updated++;
                }

                if (!empty($deletes)) {
                    $ids_placeholder = implode(',', array_fill(0, count($deletes), '?'));
                    $stmt = $pdo->prepare("DELETE FROM partidos WHERE torneo_id = ? AND id IN ($ids_placeholder)");
                    $params = array_merge([$torneo_id], $deletes);
                    $stmt->execute($params);
                    $count_deleted = $stmt->rowCount();
                }

                echo json_encode([
                    'success' => true,
                    'message' => "✅ Cambios exitosos: $count_updated actualizados, $count_deleted eliminados."
                ]);
                exit;

            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error al guardar: ' . $e->getMessage()]);
                exit;
            }
        }
        
        echo json_encode(['success' => false, 'message' => 'Acción no válida']);
        exit;
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if ($_POST['action'] === 'generate_fixture') {
            $torneo_id = (int)$_POST['torneo_id'];
            $fecha_inicio = $_POST['fecha_inicio'];
            $hora = $_POST['hora'];
            $dias_gap = (int)$_POST['dias_gap'];
            $cancha = isset($_POST['cancha']) ? $_POST['cancha'] : '';
            $tipo = $_POST['tipo'];
            
            $stmt = $pdo->prepare("SELECT nombre_externo FROM torneo_equipos WHERE torneo_id = ? ORDER BY nombre_externo");
            $stmt->execute([$torneo_id]);
            $equipos_tmp = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (count($equipos_tmp) < 2) {
                throw new Exception("Se necesitan al menos 2 equipos");
            }
            
            if (isset($_POST['confirm_overwrite'])) {
                $pdo->prepare("DELETE FROM partidos WHERE torneo_id = ?")->execute([$torneo_id]);
            }
            
            $num_equipos = count($equipos_tmp);
            $es_impar = ($num_equipos % 2 != 0);
            if ($es_impar) {
                $equipos_tmp[] = 'BYE';
                $num_equipos++;
            }
            
            $total_rondas = $num_equipos - 1;
            if ($tipo === 'vuelta') $total_rondas *= 2;
            $partidos_creados = 0;
            
            for ($ronda = 0; $ronda < $total_rondas; $ronda++) {
                $dias_sumar = floor($ronda / 2) * $dias_gap;
                $fecha_partido = date('Y-m-d', strtotime($fecha_inicio . " +$dias_sumar days"));
                for ($i = 0; $i < $num_equipos / 2; $i++) {
                    $local = $equipos_tmp[$i];
                    $visitante = $equipos_tmp[$num_equipos - 1 - $i];
                    if ($local !== 'BYE' && $visitante !== 'BYE') {
                        if ($tipo === 'vuelta' && $ronda >= ($num_equipos - 1)) {
                            $tmp = $local;
                            $local = $visitante;
                            $visitante = $tmp;
                        }
                        $stmt = $pdo->prepare("INSERT INTO partidos (torneo_id, equipo_local, equipo_visitante, fecha_partido, hora_partido, cancha, estado) VALUES (?, ?, ?, ?, ?, ?, 'programado')");
                        $stmt->execute([$torneo_id, $local, $visitante, $fecha_partido, $hora, $cancha]);
                        $partidos_creados++;
                    }
                }
                $ultimo = array_pop($equipos_tmp);
                array_splice($equipos_tmp, 1, 0, $ultimo);
            }
            $msg = ['type' => 'success', 'text' => "✅ Fixture generado: $partidos_creados partidos"];
            header('Location: ?torneo=' . $torneo_id . '&msg=' . urlencode(json_encode($msg)));
            exit;
        }
        
        elseif ($_POST['action'] === 'add_equipo') {
            $torneo_id = (int)$_POST['torneo_id'];
            $nombre = trim($_POST['nombre_equipo']);
            $logo_nombre = null;
            if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['logo'];
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowed) && $file['size'] < 2000000) {
                    $logo_nombre = strtolower(str_replace(' ', '_', $nombre)) . '_' . time() . '.' . $ext;
                    $target = $upload_dir . $logo_nombre;
                    if (!move_uploaded_file($file['tmp_name'], $target)) {
                        $logo_nombre = null;
                    }
                }
            }
            if (!empty($nombre)) {
                $stmt = $pdo->prepare("INSERT INTO torneo_equipos (torneo_id, nombre_externo, logo) VALUES (?, ?, ?)");
                $stmt->execute([$torneo_id, $nombre, $logo_nombre]);
                $msg = ['type' => 'success', 'text' => "✅ Equipo '$nombre' añadido"];
            }
            header('Location: ?torneo=' . $torneo_id);
            exit;
        }
        
        elseif ($_POST['action'] === 'delete_equipo') {
            $torneo_id = (int)$_POST['torneo_id'];
            $nombre = $_POST['nombre_equipo'];
            $stmt = $pdo->prepare("DELETE FROM torneo_equipos WHERE torneo_id = ? AND nombre_externo = ?");
            $stmt->execute([$torneo_id, $nombre]);
            $msg = ['type' => 'success', 'text' => "✅ Equipo eliminado"];
            header('Location: ?torneo=' . $torneo_id);
            exit;
        }
        
        elseif ($_POST['action'] === 'edit_torneo') {
            $id = (int)$_POST['id'];
            $nombre = trim($_POST['nombre']);
            $fecha_inicio = isset($_POST['fecha_inicio']) && !empty($_POST['fecha_inicio']) ? $_POST['fecha_inicio'] : null;
            $fecha_fin = isset($_POST['fecha_fin']) && !empty($_POST['fecha_fin']) ? $_POST['fecha_fin'] : null;
            $estado = $_POST['estado'];
            $stmt = $pdo->prepare("UPDATE torneos SET nombre=?, fecha_inicio=?, fecha_fin=?, estado=? WHERE id=?");
            $stmt->execute([$nombre, $fecha_inicio, $fecha_fin, $estado, $id]);
            $msg = ['type' => 'success', 'text' => '✅ Torneo actualizado'];
            header('Location: ?torneo=' . $id);
            exit;
        }
        
        elseif ($_POST['action'] === 'edit_equipo') {
            $torneo_id = (int)$_POST['torneo_id'];
            $nombre_antiguo = $_POST['nombre_antiguo'];
            $nombre_nuevo = trim($_POST['nombre_nuevo']);
            if (!empty($nombre_nuevo)) {
                $logo_nombre = null;
                if (isset($_FILES['logo_edit']) && $_FILES['logo_edit']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['logo_edit'];
                    $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed) && $file['size'] < 2000000) {
                        $logo_nombre = strtolower(str_replace(' ', '_', $nombre_nuevo)) . '_' . time() . '.' . $ext;
                        $target = $upload_dir . $logo_nombre;
                        if (move_uploaded_file($file['tmp_name'], $target)) {
                            $stmt = $pdo->prepare("SELECT logo FROM torneo_equipos WHERE torneo_id = ? AND nombre_externo = ?");
                            $stmt->execute([$torneo_id, $nombre_antiguo]);
                            $logo_anterior = $stmt->fetchColumn();
                            if ($logo_anterior && file_exists($upload_dir . $logo_anterior)) {
                                unlink($upload_dir . $logo_anterior);
                            }
                        }
                    }
                }
                if ($logo_nombre) {
                    $stmt = $pdo->prepare("UPDATE torneo_equipos SET nombre_externo = ?, logo = ? WHERE torneo_id = ? AND nombre_externo = ?");
                    $stmt->execute([$nombre_nuevo, $logo_nombre, $torneo_id, $nombre_antiguo]);
                } else {
                    $stmt = $pdo->prepare("UPDATE torneo_equipos SET nombre_externo = ? WHERE torneo_id = ? AND nombre_externo = ?");
                    $stmt->execute([$nombre_nuevo, $torneo_id, $nombre_antiguo]);
                }
                $msg = ['type' => 'success', 'text' => "✅ Equipo actualizado: '$nombre_nuevo'"];
            }
            header('Location: ?torneo=' . $torneo_id);
            exit;
        }
        
        elseif ($_POST['action'] === 'update_match') {
            $match_id = (int)$_POST['match_id'];
            $new_date = $_POST['new_date'];
            $new_time = $_POST['new_time'];
            $new_jornada = $_POST['new_jornada'];
            $new_cancha = $_POST['new_cancha'] ?? null;
            $stmt = $pdo->prepare("UPDATE partidos SET fecha_partido = ?, hora_partido = ?, fase = ?, cancha = ? WHERE id = ?");
            $stmt->execute([$new_date, $new_time, $new_jornada, $new_cancha, $match_id]);
            echo json_encode(['success' => true, 'message' => '✅ Partido actualizado exitosamente']);
            exit;
        }
        
        elseif ($_POST['action'] === 'assign_match_jornada') {
            $match_id = (int)$_POST['match_id'];
            $new_jornada = $_POST['new_jornada'];
            $stmt = $pdo->prepare("UPDATE partidos SET fase = ? WHERE id = ?");
            $stmt->execute([$new_jornada, $match_id]);
            echo json_encode(['success' => true, 'message' => '✅ Fecha asignada correctamente']);
            exit;
        }
        
        elseif ($_POST['action'] === 'save_match_details') {
            $match_id = (int)$_POST['match_id'];
            $resultado_local = (int)$_POST['resultado_local'];
            $resultado_visitante = (int)$_POST['resultado_visitante'];
            $nuevo_estado = $_POST['nuevo_estado'] ?? 'finalizado';
            $detalles = [
                'goles_local' => isset($_POST['goles_local']) ? json_decode($_POST['goles_local'], true) : [],
                'goles_visitante' => isset($_POST['goles_visitante']) ? json_decode($_POST['goles_visitante'], true) : [],
                'amarillas_local' => isset($_POST['amarillas_local']) ? json_decode($_POST['amarillas_local'], true) : [],
                'amarillas_visitante' => isset($_POST['amarillas_visitante']) ? json_decode($_POST['amarillas_visitante'], true) : [],
                'rojas_local' => isset($_POST['rojas_local']) ? json_decode($_POST['rojas_local'], true) : [],
                'rojas_visitante' => isset($_POST['rojas_visitante']) ? json_decode($_POST['rojas_visitante'], true) : []
            ];
            $stmt = $pdo->prepare("UPDATE partidos SET resultado_local = ?, resultado_visitante = ?, estado = ?, detalles_partido = ? WHERE id = ?");
            $stmt->execute([$resultado_local, $resultado_visitante, $nuevo_estado, json_encode($detalles, JSON_UNESCAPED_UNICODE), $match_id]);
            echo json_encode(['success' => true, 'message' => '✅ Detalles del partido guardados exitosamente']);
            exit;
        }
        
        elseif ($_POST['action'] === 'delete_match') {
            $match_id = (int)$_POST['match_id'];
            $stmt = $pdo->prepare("DELETE FROM partidos WHERE id = ?");
            $stmt->execute([$match_id]);
            echo json_encode(['success' => true, 'message' => '✅ Partido eliminado']);
            exit;
        }
        
    } catch (Exception $e) {
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
            echo json_encode(['success' => false, 'message' => '❌ Error: ' . $e->getMessage()]);
            exit;
        } else {
            $msg = ['type' => 'error', 'text' => '❌ Error: ' . $e->getMessage()];
            header('Location: ' . $_SERVER['HTTP_REFERER']);
            exit;
        }
    }
}

if (isset($_GET['msg'])) {
    $msg = json_decode($_GET['msg'], true);
}

$torneos = $pdo->query("SELECT id, nombre, estado, fecha_inicio, fecha_fin FROM torneos ORDER BY id DESC LIMIT 20")->fetchAll();
$torneo_id = isset($_GET['torneo']) ? (int)$_GET['torneo'] : ($torneos[0]['id'] ?? null);

$temporadas = [];
foreach ($torneos as $t) {
    if ($t['fecha_inicio']) {
        $anio = date('Y', strtotime($t['fecha_inicio']));
        if (!in_array($anio, $temporadas)) {
            $temporadas[] = $anio;
        }
    }
}
rsort($temporadas);

$torneo_data = null;
$equipos_data = [];
$equipos = [];
$partidos = [];
$stats_torneo = ['total' => 0, 'programados' => 0, 'en_juego' => 0, 'finalizados' => 0];

if ($torneo_id) {
    $stmt = $pdo->prepare("SELECT * FROM torneos WHERE id = ?");
    $stmt->execute([$torneo_id]);
    $torneo_data = $stmt->fetch();
    
    $stmt = $pdo->prepare("SELECT nombre_externo, logo FROM torneo_equipos WHERE torneo_id = ? ORDER BY nombre_externo");
    $stmt->execute([$torneo_id]);
    $equipos_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $equipos = array_column($equipos_data, 'nombre_externo');
    
    $stmt = $pdo->prepare("SELECT * FROM partidos WHERE torneo_id = ? ORDER BY fecha_partido ASC, hora_partido ASC");
    $stmt->execute([$torneo_id]);
    $partidos = $stmt->fetchAll();
    
    foreach ($partidos as $p) {
        $stats_torneo['total']++;
        if ($p['estado'] === 'programado') $stats_torneo['programados']++;
        elseif ($p['estado'] === 'en_juego') $stats_torneo['en_juego']++;
        elseif ($p['estado'] === 'finalizado') $stats_torneo['finalizados']++;
    }
}

function calcularPosiciones($equipos_data, $partidos) {
    $tabla = [];
    foreach ($equipos_data as $eq) {
        $nombre = $eq['nombre_externo'];
        $tabla[$nombre] = ['nombre' => $nombre, 'logo' => $eq['logo'] ?? null, 'pj' => 0, 'pg' => 0, 'pe' => 0, 'pp' => 0, 'gf' => 0, 'gc' => 0, 'dg' => 0, 'pts' => 0];
    }
    foreach ($partidos as $p) {
        if ($p['estado'] === 'finalizado') {
            $local = $p['equipo_local']; $visitante = $p['equipo_visitante'];
            $gl = $p['resultado_local']; $gv = $p['resultado_visitante'];
            if (isset($tabla[$local])) {
                $tabla[$local]['pj']++; $tabla[$local]['gf'] += $gl; $tabla[$local]['gc'] += $gv;
                $tabla[$local]['dg'] = $tabla[$local]['gf'] - $tabla[$local]['gc'];
                if ($gl > $gv) { $tabla[$local]['pg']++; $tabla[$local]['pts'] += 3; }
                elseif ($gl == $gv) { $tabla[$local]['pe']++; $tabla[$local]['pts'] += 1; }
                else { $tabla[$local]['pp']++; }
            }
            if (isset($tabla[$visitante])) {
                $tabla[$visitante]['pj']++; $tabla[$visitante]['gf'] += $gv; $tabla[$visitante]['gc'] += $gl;
                $tabla[$visitante]['dg'] = $tabla[$visitante]['gf'] - $tabla[$visitante]['gc'];
                if ($gv > $gl) { $tabla[$visitante]['pg']++; $tabla[$visitante]['pts'] += 3; }
                elseif ($gv == $gl) { $tabla[$visitante]['pe']++; $tabla[$visitante]['pts'] += 1; }
                else { $tabla[$visitante]['pp']++; }
            }
        }
    }
    usort($tabla, function($a, $b) { if ($a['pts'] != $b['pts']) return $b['pts'] - $a['pts']; if ($a['dg'] != $b['dg']) return $b['dg'] - $a['dg']; return $b['gf'] - $a['gf']; });
    return array_values($tabla);
}

$posiciones = $torneo_id ? calcularPosiciones($equipos_data, $partidos) : [];

$partidos_por_jornada = [];
if ($torneo_id) {
    foreach ($partidos as $p) {
        $jornada = $p['fase'] ?? 'Fecha ' . date('W', strtotime($p['fecha_partido']));
        if (!isset($partidos_por_jornada[$jornada])) {
            $partidos_por_jornada[$jornada] = ['nombre' => $jornada, 'partidos' => [], 'estado' => 'pendiente'];
        }
        $partidos_por_jornada[$jornada]['partidos'][] = $p;
    }
    foreach ($partidos_por_jornada as $jornada => &$datos) {
        $total = count($datos['partidos']);
        $jugados = count(array_filter($datos['partidos'], function($p){ return $p['estado'] === 'finalizado'; }));
        $suspendidos = count(array_filter($datos['partidos'], function($p){ return $p['estado'] === 'suspendido'; }));
        
        if ($suspendidos > 0) $datos['estado'] = 'suspendido';
        elseif ($jugados == $total && $total > 0) $datos['estado'] = 'finalizado';
        elseif ($jugados > 0) $datos['estado'] = 'en_curso';
        else $datos['estado'] = 'pendiente';
    }
    ksort($partidos_por_jornada);
}

function countByStatus($arr, $status) { $c=0; foreach($arr as $i){ if($i['estado']===$status) $c++; } return $c; }
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>La Guardia FC - Gestión de Torneos</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', 'Segoe UI', system-ui, sans-serif; }
:root { 
    --primary: #1e3c72; 
    --primary-dark: #0f2a4f;
    --primary-light: #2a5298;
    --secondary: #3b82f6;
    --accent: #8b5cf6;
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --info: #06b6d4;
    --bg: #f1f5f9;
    --card: #ffffff;
    --text: #0f172a;
    --text-light: #64748b;
    --border: #e2e8f0;
    --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
    --shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
    --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
    --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
}
body.dark-mode { 
    --primary: #3b82f6;
    --primary-dark: #2563eb;
    --bg: #0f172a;
    --card: #1e293b;
    --text: #f1f5f9;
    --text-light: #94a3b8;
    --border: #334155;
}
body { background: var(--bg); color: var(--text); transition: background 0.3s, color 0.3s; }

::-webkit-scrollbar { width: 8px; height: 8px; }
::-webkit-scrollbar-track { background: var(--border); border-radius: 10px; }
::-webkit-scrollbar-thumb { background: var(--primary); border-radius: 10px; }

/* SIDEBAR MODERNO */
.sidebar {
  width: 280px;
  min-height: 100vh;
  background: #ffffff;
  border-radius: 0 20px 20px 0;
  box-shadow: 2px 0 15px rgba(0,0,0,0.06);
  position: fixed;
  left: 0;
  top: 0;
  z-index: 1000;
  transition: transform 0.3s ease;
  display: flex;
  flex-direction: column;
}
.dark-mode .sidebar { background: #1e293b; box-shadow: 2px 0 15px rgba(0,0,0,0.2); }
.sidebar-brand {
  padding: 25px 20px 20px;
  border-bottom: 1px solid #eef1f5;
  text-align: center;
}
.dark-mode .sidebar-brand { border-bottom-color: #334155; }
.sidebar-brand h3 {
  font-size: 1.25rem;
  font-weight: 800;
  color: var(--primary);
  margin-bottom: 2px;
}
.sidebar-brand h3 i { color: var(--accent); margin-right: 8px; }
.sidebar-brand small {
  font-size: 0.75rem;
  color: #8899aa;
  text-transform: uppercase;
  letter-spacing: 1px;
  font-weight: 600;
}
.sidebar-nav { flex: 1; padding: 15px 12px; overflow-y: auto; }
.sidebar-nav .nav-item { margin-bottom: 2px; }
.sidebar-nav .nav-link {
  display: flex;
  align-items: center;
  padding: 10px 15px;
  color: #4a5568;
  border-radius: 12px;
  font-size: 0.875rem;
  font-weight: 500;
  text-decoration: none;
  transition: all 0.2s ease;
  gap: 12px;
}
.dark-mode .sidebar-nav .nav-link { color: #cbd5e1; }
.sidebar-nav .nav-link i {
  width: 20px;
  text-align: center;
  font-size: 1rem;
  color: #8899aa;
  transition: color 0.2s;
}
.dark-mode .sidebar-nav .nav-link i { color: #64748b; }
.sidebar-nav .nav-link:hover { background: #eef2f7; color: var(--primary); }
.dark-mode .sidebar-nav .nav-link:hover { background: #334155; color: #f1f5f9; }
.sidebar-nav .nav-link:hover i { color: var(--primary); }
.sidebar-nav .nav-link.active {
  background: linear-gradient(135deg, var(--primary), var(--primary-light));
  color: #fff;
  box-shadow: 0 4px 12px rgba(26,58,92,0.25);
}
.sidebar-nav .nav-link.active i { color: #fff; }
.sidebar-nav .nav-link .fa-chevron-down {
  margin-left: auto;
  width: auto;
  font-size: 0.7rem;
  transition: transform 0.3s;
}
.sidebar-nav .nav-link .fa-chevron-down.rotated { transform: rotate(180deg); }
.submenu {
  max-height: 0;
  overflow: hidden;
  padding-left: 47px;
  transition: max-height 0.3s ease;
}
.submenu.show { max-height: 300px; }
.submenu a {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 15px;
  color: #4a5568;
  text-decoration: none;
  border-radius: 10px;
  margin: 2px 0;
  font-size: 0.82rem;
  transition: all 0.2s;
}
.dark-mode .submenu a { color: #cbd5e1; }
.submenu a:hover { background: #eef2f7; color: var(--primary); }
.dark-mode .submenu a:hover { background: #334155; color: #f1f5f9; }
.submenu a i { width: 16px; font-size: 0.75rem; color: #8899aa; }
.submenu a:hover i { color: var(--primary); }
.submenu a.active { color: var(--primary); font-weight: 600; }
.nav-divider {
  height: 1px;
  background: #eef1f5;
  margin: 10px 0;
}
.dark-mode .nav-divider { background: #334155; }
.sidebar-nav .nav-link.text-danger { color: #dc2626; }
.dark-mode .sidebar-nav .nav-link.text-danger { color: #f87171; }
.sidebar-nav .nav-link.text-danger i { color: #dc2626; }
.sidebar-footer {
  padding: 15px 12px;
  border-top: 1px solid #eef1f5;
}
.dark-mode .sidebar-footer { border-top-color: #334155; }
.sidebar-footer .user-info {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 15px;
  border-radius: 12px;
  background: #f8f9fc;
}
.dark-mode .sidebar-footer .user-info { background: #1e293b; }
.sidebar-footer .user-info .avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--primary), var(--accent));
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-weight: 700;
  font-size: 0.85rem;
  flex-shrink: 0;
}
.sidebar-footer .user-info .name { font-size: 0.85rem; font-weight: 600; color: var(--primary); }
.dark-mode .sidebar-footer .user-info .name { color: #f1f5f9; }
.sidebar-footer .user-info small { font-size: 0.7rem; color: #8899aa; }

/* MAIN CONTENT */
.main-content { margin-left: 280px; padding: 25px; max-width: calc(100% - 280px); transition: margin 0.3s; }

/* TOP BAR */
.top-bar { background: rgba(255,255,255,0.8); backdrop-filter: blur(10px); padding: 15px 25px; border-radius: 28px; margin-bottom: 25px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px; border: 1px solid var(--border); }
.dark-mode .top-bar { background: rgba(30,41,59,0.8); }
.top-bar-left { display: flex; align-items: center; gap: 15px; }
.hamburger {
  display: none;
  background: none;
  border: none;
  font-size: 1.5rem;
  color: var(--primary);
  cursor: pointer;
  padding: 5px;
}
.hamburger:hover { color: var(--primary-light); }
#sidebarOverlay {
  position: fixed;
  top: 0; left: 0; right: 0; bottom: 0;
  background: rgba(0,0,0,0.4);
  z-index: 999;
  display: none;
}
#sidebarOverlay.active { display: block; }
.club-badge { display: flex; align-items: center; gap: 15px; background: linear-gradient(135deg, var(--primary), var(--primary-dark)); padding: 10px 25px; border-radius: 60px; }
.club-badge i { font-size: 28px; color: white; }
.club-badge h1 { color: white; font-size: 18px; }
.club-badge small { font-size: 10px; opacity: 0.9; }

/* BOTONES MODERNOS */
.btn { padding: 10px 22px; border: none; border-radius: 40px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
.btn-primary { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; box-shadow: var(--shadow); }
.btn-primary:hover { transform: translateY(-2px); box-shadow: var(--shadow-lg); }
.btn-success { background: linear-gradient(135deg, #10b981, #059669); color: white; }
.btn-warning { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; }
.btn-danger { background: linear-gradient(135deg, #ef4444, #dc2626); color: white; }
.btn-outline { background: transparent; border: 2px solid var(--border); color: var(--text); }
.btn-outline:hover { background: var(--primary); color: white; border-color: var(--primary); }
.btn-sm { padding: 6px 12px; font-size: 11px; }

/* STATS GRID */
.stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 25px; }
.stat-card { background: var(--card); border-radius: 24px; padding: 20px; text-align: center; transition: all 0.3s; border: 1px solid var(--border); }
.stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-xl); }
.stat-card i { font-size: 40px; background: linear-gradient(135deg, var(--primary), var(--secondary)); -webkit-background-clip: text; background-clip: text; color: transparent; margin-bottom: 10px; }
.stat-card h3 { font-size: 32px; font-weight: 800; color: var(--primary); }
.stat-card p { color: var(--text-light); font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; }

/* TABS */
.smart-tabs { display: flex; gap: 10px; margin-bottom: 25px; background: var(--card); padding: 8px; border-radius: 60px; border: 1px solid var(--border); }
.smart-tab { padding: 12px 28px; background: transparent; border: none; cursor: pointer; color: var(--text-light); font-weight: 600; border-radius: 50px; transition: all 0.3s; }
.smart-tab.active { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; box-shadow: var(--shadow); }

/* JORNADAS SCROLL */
.jornadas-scroll { display: flex; gap: 12px; overflow-x: auto; padding: 10px 5px 20px; scrollbar-width: thin; }
.jornada-btn { flex-shrink: 0; padding: 10px 20px; background: var(--card); border: 2px solid var(--border); border-radius: 40px; cursor: pointer; font-weight: 600; font-size: 13px; transition: all 0.3s; white-space: nowrap; }
.jornada-btn:hover { border-color: var(--primary); transform: translateY(-2px); }
.jornada-btn.active { background: var(--primary); color: white; border-color: var(--primary); }

/* EQUIPOS GRID */
.teams-grid-new { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 15px; margin-bottom: 30px; }
.team-circle-btn { display: flex; flex-direction: column; align-items: center; background: var(--card); border: 2px solid var(--border); border-radius: 20px; padding: 12px 8px; cursor: pointer; transition: all 0.3s; }
.team-circle-btn:hover { transform: translateY(-5px); border-color: var(--primary); box-shadow: var(--shadow-lg); }
.team-circle-btn.active { border-color: var(--primary); background: linear-gradient(135deg, rgba(59,130,246,0.1), rgba(139,92,246,0.1)); }
.team-logo-circle { width: 60px; height: 60px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), var(--secondary)); display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; font-weight: 800; margin-bottom: 8px; overflow: hidden; }
.team-logo-circle img { width: 100%; height: 100%; object-fit: cover; }
.team-name-short { font-size: 11px; font-weight: 700; text-align: center; max-width: 100px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.team-stats-mini { font-size: 9px; color: var(--text-light); margin-top: 4px; display: flex; gap: 6px; justify-content: center; }
.team-stats-mini span { background: var(--border); padding: 2px 6px; border-radius: 30px; }

/* FILTERS BAR */
.filters-bar { background: var(--card); padding: 20px; border-radius: 28px; margin-bottom: 25px; display: flex; gap: 15px; flex-wrap: wrap; border: 1px solid var(--border); }
.search-box { flex: 2; min-width: 250px; position: relative; }
.search-box input { width: 100%; padding: 14px 50px 14px 20px; border: 2px solid var(--border); border-radius: 60px; background: var(--card); font-size: 14px; transition: all 0.3s; }
.search-box input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(59,130,246,0.2); }
.search-box i { position: absolute; right: 20px; top: 50%; transform: translateY(-50%); color: var(--text-light); }

/* MATCHES CONTAINER */
.m-container { background: var(--card); border-radius: 28px; overflow: hidden; border: 1px solid var(--border); }
.m-date-header { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; padding: 15px 25px; font-weight: 700; font-size: 16px; }
.m-row { display: flex; align-items: center; justify-content: space-between; padding: 16px 25px; border-bottom: 1px solid var(--border); transition: all 0.3s; flex-wrap: wrap; gap: 12px; }
.m-row:hover { background: var(--border); transform: translateX(5px); }
.m-info { display: flex; align-items: center; gap: 20px; flex-wrap: wrap; }
.m-time { background: var(--border); padding: 5px 15px; border-radius: 30px; font-size: 12px; font-weight: 600; }
.m-teams { font-weight: 700; font-size: 15px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.m-score-box { background: var(--border); padding: 6px 20px; border-radius: 40px; font-weight: 800; font-size: 18px; min-width: 90px; text-align: center; }
.m-actions { display: flex; gap: 8px; }
.m-btn { width: 38px; height: 38px; border: none; background: var(--border); border-radius: 12px; cursor: pointer; transition: all 0.3s; color: var(--text); }
.m-btn:hover { background: var(--primary); color: white; transform: translateY(-2px); }

/* SEMÁFORO */
.semaforo { display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; border-radius: 30px; font-size: 11px; font-weight: 700; }
.semaforo.rojo { background: #fee2e2; color: #dc2626; }
.semaforo.verde { background: #dcfce7; color: #16a34a; }
.semaforo.amarillo { background: #fef3c7; color: #d97706; }

/* MODALES MEJORADOS */
.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); z-index: 2000; align-items: center; justify-content: center; }
.modal.active { display: flex; animation: modalFadeIn 0.3s ease; }
@keyframes modalFadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
.modal-content { background: var(--card); width: 90%; max-width: 750px; border-radius: 32px; max-height: 85vh; overflow-y: auto; box-shadow: var(--shadow-xl); border: 1px solid var(--border); }
@media (min-width: 768px) { .modal-content { max-width: 700px; } }
.modal-header { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); padding: 20px 25px; border-radius: 32px 32px 0 0; display: flex; justify-content: space-between; align-items: center; }
.modal-header h2 { color: white; font-size: 20px; margin: 0; }
.modal-close { background: rgba(255,255,255,0.2); border: none; width: 36px; height: 36px; border-radius: 50%; color: white; font-size: 20px; cursor: pointer; transition: all 0.3s; }
.modal-close:hover { background: rgba(255,255,255,0.4); transform: rotate(90deg); }
.modal-body { padding: 25px; }
.modal-footer { padding: 20px 25px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px; }

/* FORMULARIOS */
.form-group { margin-bottom: 20px; }
.form-group label { display: block; font-size: 12px; font-weight: 700; margin-bottom: 8px; color: var(--text-light); text-transform: uppercase; letter-spacing: 0.5px; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 14px 16px; border: 2px solid var(--border); border-radius: 20px; background: var(--card); font-size: 14px; transition: all 0.3s; }
.form-group input:focus, .form-group select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(59,130,246,0.2); }

/* EDITAR PARTIDO MODAL */
.match-edit-teams { display: flex; justify-content: space-between; align-items: center; gap: 20px; background: var(--border); padding: 25px; border-radius: 30px; margin-bottom: 25px; flex-wrap: wrap; }
.match-edit-team { text-align: center; flex: 1; }
.match-edit-logo { width: 100px; height: 100px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), var(--secondary)); display: flex; align-items: center; justify-content: center; color: white; font-size: 36px; font-weight: 800; margin: 0 auto 12px; overflow: hidden; }
.match-edit-logo img { width: 100%; height: 100%; object-fit: cover; }
.match-edit-vs { font-size: 28px; font-weight: 800; color: var(--primary); }

/* TOAST NOTIFICATIONS */
.toast-container { position: fixed; top: 20px; right: 20px; z-index: 9999; }
.toast { background: var(--card); padding: 12px 18px; border-radius: 20px; margin-bottom: 10px; box-shadow: var(--shadow-xl); display: flex; align-items: center; gap: 10px; border-left: 4px solid; animation: slideIn 0.3s; font-size: 14px; }
.toast.success { border-left-color: #10b981; }
.toast.error { border-left-color: #ef4444; }
@keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

/* BOTONES FLOTANTES */
.float-clear-btn, .dark-mode-toggle { position: fixed; width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; z-index: 1500; transition: all 0.3s; box-shadow: var(--shadow-lg); }
.float-clear-btn { bottom: 20px; left: 20px; background: linear-gradient(135deg, #3b82f6, #2563eb); border: none; color: white; }
.float-clear-btn:hover { transform: scale(1.1) rotate(15deg); background: linear-gradient(135deg, #2563eb, #1d4ed8); }
.dark-mode-toggle { bottom: 80px; left: 20px; background: var(--primary); border: none; color: white; font-size: 22px; }
.dark-mode-toggle:hover { transform: scale(1.1); }
@media (max-width: 768px) { .float-clear-btn, .dark-mode-toggle { width: 45px; height: 45px; } .dark-mode-toggle { bottom: 75px; } }

/* RESPONSIVE */
@media (max-width: 992px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } .teams-grid-new { grid-template-columns: repeat(auto-fill, minmax(95px, 1fr)); } }
@media (max-width: 768px) { 
.sidebar { transform: translateX(-100%); position: fixed; border-radius: 0 20px 20px 0; }
.sidebar.open { transform: translateX(0); }
#sidebarOverlay.active { display: block; }
.hamburger { display: block; }
.main-content { margin-left: 0; max-width: 100%; padding: 15px; }
.m-row { flex-direction: column; align-items: flex-start; gap: 10px; }
.m-info { width: 100%; justify-content: space-between; }
.m-actions { width: 100%; justify-content: flex-end; margin-top: 8px; }
.match-edit-teams { flex-direction: column; }
.modal-content { width: 95%; }
.top-bar { flex-direction: column; align-items: stretch; }
.selectors, .actions { justify-content: center; }
.smart-tabs { flex-wrap: wrap; justify-content: center; }
.smart-tab { padding: 8px 16px; font-size: 12px; }
}
@media (max-width: 576px) { 
.stats-grid { grid-template-columns: 1fr; }
.stat-card { padding: 15px; }
.stat-card i { font-size: 28px; }
.stat-card h3 { font-size: 24px; }
.team-circle-btn { padding: 8px 5px; }
.team-logo-circle { width: 45px; height: 45px; font-size: 18px; }
.team-name-short { font-size: 10px; }
}

/* ===== 3D TEAM CARDS ===== */
.team-cards-3d {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 18px;
    margin-bottom: 30px;
}
.team-card-3d {
    perspective: 800px;
    cursor: pointer;
}
.team-card-inner {
    background: var(--card);
    border-radius: 20px;
    padding: 18px 12px 14px;
    text-align: center;
    border: 2px solid var(--border);
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 0 6px 20px rgba(0,0,0,0.08);
    position: relative;
    overflow: hidden;
}
.team-card-inner::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--primary), var(--secondary), var(--accent));
    opacity: 0;
    transition: opacity 0.3s;
}
.team-card-3d:hover .team-card-inner {
    transform: translateY(-8px) rotateX(4deg);
    box-shadow: 0 20px 40px rgba(0,0,0,0.15);
    border-color: var(--primary);
}
.team-card-3d:hover .team-card-inner::before { opacity: 1; }
.team-card-3d.active .team-card-inner {
    border-color: var(--primary);
    background: linear-gradient(135deg, rgba(59,130,246,0.08), rgba(139,92,246,0.08));
}
.team-card-logo {
    width: 68px; height: 68px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--primary), var(--secondary));
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 10px;
    font-size: 28px; font-weight: 800; color: white;
    overflow: hidden;
    box-shadow: 0 4px 12px rgba(59,130,246,0.3);
    transition: transform 0.3s;
}
.team-card-3d:hover .team-card-logo { transform: scale(1.08); }
.team-card-logo img { width: 100%; height: 100%; object-fit: cover; }
.team-card-name {
    font-weight: 700; font-size: 12px;
    color: var(--text);
    margin-bottom: 10px;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.team-card-stats {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
    margin-bottom: 8px;
}
.team-card-stat {
    background: var(--bg);
    border-radius: 10px;
    padding: 6px 4px;
    text-align: center;
    transition: background 0.3s;
}
.team-card-stat .stat-num {
    font-size: 16px; font-weight: 800;
    color: var(--primary);
    display: block;
    line-height: 1.2;
}
.team-card-stat .stat-label {
    font-size: 8px; font-weight: 700;
    color: var(--text-light);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.team-card-pos {
    position: absolute;
    top: 10px; right: 10px;
    width: 30px; height: 30px;
    border-radius: 50%;
    background: var(--primary);
    color: white;
    display: flex; align-items: center; justify-content: center;
    font-size: 12px; font-weight: 800;
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
}
.team-card-pos.pos-1 { background: linear-gradient(135deg, #fbbf24, #f59e0b); color: #1a1a2e; }
.team-card-pos.pos-2 { background: linear-gradient(135deg, #94a3b8, #64748b); }
.team-card-pos.pos-3 { background: linear-gradient(135deg, #d97706, #b45309); }

/* ===== FECHA / MATCH GROUP ===== */
.fecha-group {
    background: var(--card);
    border-radius: 24px;
    overflow: hidden;
    margin-bottom: 20px;
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
}
.fecha-header {
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    color: white;
    padding: 16px 24px;
    font-weight: 700;
    font-size: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
    transition: background 0.3s;
}
.fecha-header:hover { filter: brightness(1.1); }
.fecha-header .fecha-badge {
    background: rgba(255,255,255,0.2);
    padding: 4px 14px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 600;
}
.fecha-header .fecha-toggle {
    margin-left: auto;
    transition: transform 0.3s;
    font-size: 14px;
}
.fecha-body { padding: 0; }
.fecha-body.collapsed { display: none; }

.match-card-h {
    display: flex;
    align-items: center;
    padding: 14px 24px;
    border-bottom: 1px solid var(--border);
    transition: all 0.3s;
    gap: 15px;
    flex-wrap: wrap;
}
.match-card-h:last-child { border-bottom: none; }
.match-card-h:hover {
    background: var(--border);
    transform: translateX(4px);
}
.match-card-h .match-time {
    background: var(--border);
    padding: 6px 14px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 600;
    color: var(--text);
    min-width: 65px;
    text-align: center;
}
.match-card-h .match-teams {
    flex: 1;
    font-weight: 700;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.match-card-h .match-teams .team-local,
.match-card-h .match-teams .team-visit {
    font-weight: 600;
    color: var(--text);
}
.match-card-h .match-teams .match-vs {
    color: var(--text-light);
    font-size: 12px;
    font-weight: 400;
}
.match-card-h .match-score-display {
    background: var(--border);
    padding: 6px 18px;
    border-radius: 40px;
    font-weight: 800;
    font-size: 16px;
    min-width: 80px;
    text-align: center;
    color: var(--text);
}
.match-card-h .match-semaforo { flex-shrink: 0; }
.match-card-h .match-actions-3d {
    display: flex;
    gap: 8px;
}
.match-card-h .match-actions-3d .m-btn-3d {
    width: 40px; height: 40px;
    border: none;
    border-radius: 14px;
    cursor: pointer;
    transition: all 0.3s;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    box-shadow: 0 4px 10px rgba(0,0,0,0.15);
}
.match-card-h .match-actions-3d .m-btn-3d:hover {
    transform: translateY(-3px) scale(1.05);
    box-shadow: 0 8px 20px rgba(0,0,0,0.25);
}
.m-btn-3d.btn-edit-m { background: linear-gradient(135deg, #3b82f6, #2563eb); }
.m-btn-3d.btn-view-m { background: linear-gradient(135deg, #10b981, #059669); }
.m-btn-3d.btn-detail-m { background: linear-gradient(135deg, #8b5cf6, #7c3aed); }

/* ===== DETALLE PARTIDO MODAL ===== */
.detail-section { margin-bottom: 24px; }
.detail-section-title {
    font-size: 15px; font-weight: 700;
    color: var(--primary);
    margin-bottom: 12px;
    display: flex; align-items: center; gap: 8px;
    padding-bottom: 8px;
    border-bottom: 2px solid var(--border);
}
.detail-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.detail-table th {
    background: var(--border);
    padding: 8px 12px;
    text-align: left;
    font-weight: 700;
    font-size: 11px;
    text-transform: uppercase;
    color: var(--text-light);
}
.detail-table td {
    padding: 8px 12px;
    border-bottom: 1px solid var(--border);
}
.detail-table tr:hover td { background: var(--bg); }
.detail-goal-local { border-left: 3px solid var(--primary); }
.detail-goal-visit { border-left: 3px solid var(--danger); }
.detail-card-yellow { background: #fef3c7; }
.detail-card-red { background: #fee2e2; }
.detail-incident-badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 700;
}
.badge-yellow { background: #fef3c7; color: #92400e; }
.badge-red { background: #fee2e2; color: #dc2626; }
.badge-green { background: #dcfce7; color: #16a34a; }

.lineup-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}
.lineup-column h4 {
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 10px;
    color: var(--text);
    display: flex;
    align-items: center; gap: 8px;
}
.lineup-player {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 10px;
    background: var(--bg);
    border-radius: 10px;
    margin-bottom: 4px;
    font-size: 13px;
}
.lineup-player .player-number {
    width: 26px; height: 26px;
    border-radius: 50%;
    background: var(--primary);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 800;
    flex-shrink: 0;
}
.lineup-player .player-sub {
    font-size: 10px;
    color: var(--text-light);
    margin-left: auto;
}
.substitution-highlight {
    background: #dbeafe;
    border-radius: 6px;
    padding: 2px 8px;
    font-size: 11px;
    font-weight: 600;
    color: #1e40af;
}

/* ===== CONMEBOL POSITIONS TABLE ===== */
.tabla-posiciones-modal {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.pos-header-row {
    display: flex;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    border-radius: 12px;
    padding: 12px 0;
    color: white;
    font-weight: 700;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.pos-header-col { text-align: center; border-right: 1px solid rgba(255,255,255,0.2); }
.pos-header-col:first-child { width: 50px; text-align: center; border-right: none; }
.pos-header-col:nth-child(2) { width: 200px; text-align: left; padding-left: 16px; border-right: none; }
.pos-header-col:nth-child(3),
.pos-header-col:nth-child(4),
.pos-header-col:nth-child(5),
.pos-header-col:nth-child(6),
.pos-header-col:nth-child(7),
.pos-header-col:nth-child(8) { width: 45px; }
.pos-header-col:nth-child(9) { width: 55px; }
.pos-header-col:nth-child(10) { width: 55px; border-right: none; }
.pos-header-col:last-child { width: 100px; text-align: center; border-right: none; }

.team-row-pos {
    display: flex;
    background: var(--card);
    border-radius: 12px;
    padding: 10px 0;
    align-items: center;
    transition: all 0.3s;
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--border);
}
.team-row-pos:hover {
    transform: translateX(5px);
    box-shadow: var(--shadow-lg);
    border-color: var(--primary);
}
.row-col-pos { text-align: center; }
.row-col-pos:first-child {
    width: 50px;
    font-weight: 800;
    font-size: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
}
.pos-circle-gold {
    width: 32px; height: 32px;
    border-radius: 50%;
    background: linear-gradient(135deg, #fbbf24, #f59e0b);
    color: #1a1a2e;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 14px;
    margin: 0 auto;
}
.row-col-pos:nth-child(2) {
    width: 200px;
    text-align: left;
    padding-left: 16px;
}
.row-col-pos .team-cell {
    display: flex;
    align-items: center;
    gap: 10px;
}
.row-col-pos .team-logo-mini {
    width: 30px; height: 30px;
    border-radius: 50%;
    background: var(--primary);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex-shrink: 0;
}
.row-col-pos .team-logo-mini img { width: 100%; height: 100%; object-fit: cover; }
.row-col-pos .team-logo-mini span { font-size: 12px; font-weight: 700; color: white; }
.row-col-pos .team-name-pos { font-weight: 600; font-size: 13px; color: var(--text); }
.row-col-pos:nth-child(3),
.row-col-pos:nth-child(4),
.row-col-pos:nth-child(5),
.row-col-pos:nth-child(6),
.row-col-pos:nth-child(7),
.row-col-pos:nth-child(8) { width: 45px; font-weight: 500; font-size: 13px; }
.row-col-pos:nth-child(9) { width: 55px; font-weight: 600; font-size: 13px; }
.row-col-pos:nth-child(10) { width: 55px; font-weight: 800; font-size: 15px; color: var(--primary); }
.row-col-pos:last-child { width: 100px; text-align: center; }
.pos-dg-positive { color: #10b981; font-weight: 700; }
.pos-dg-negative { color: #ef4444; font-weight: 700; }
.forma-cell-pos { display: flex; gap: 4px; justify-content: center; align-items: center; }
.forma-badge-pos {
    width: 22px; height: 22px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 10px; font-weight: 800; color: white;
}
.forma-v-pos { background: #10b981; }
.forma-e-pos { background: #f59e0b; }
.forma-d-pos { background: #ef4444; }

/* ===== CARRUSEL ===== */
.carousel-pos {
    background: var(--card);
    border-radius: 50px;
    padding: 10px 0;
    margin-bottom: 20px;
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    border: 1px solid var(--border);
}
.carousel-pos-track {
    display: flex;
    animation: scrollPos 25s linear infinite;
    width: fit-content;
}
.carousel-pos-track:hover { animation-play-state: paused; }
.carousel-pos-item {
    width: 48px; height: 48px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--primary), var(--secondary));
    display: flex; align-items: center; justify-content: center;
    margin: 0 10px;
    overflow: hidden; flex-shrink: 0;
    transition: all 0.3s;
}
.carousel-pos-item img { width: 100%; height: 100%; object-fit: cover; }
.carousel-pos-item span { font-size: 18px; font-weight: 700; color: white; }
.carousel-pos-item:hover { transform: scale(1.1); }
@keyframes scrollPos {
    0% { transform: translateX(0); }
    100% { transform: translateX(-50%); }
}

/* ===== MODAL FILTER BAR ===== */
.pos-filters {
    display: flex;
    gap: 12px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}
.pos-filters select {
    padding: 10px 20px;
    border-radius: 30px;
    border: 2px solid var(--border);
    background: var(--card);
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    color: var(--text);
}
.pos-filters select:focus {
    border-color: var(--primary);
    outline: none;
}

/* ===== RESPONSIVE 3D CARDS ===== */
@media (max-width: 768px) {
    .team-cards-3d { grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 12px; }
    .team-card-inner { padding: 14px 8px 10px; }
    .team-card-logo { width: 54px; height: 54px; font-size: 22px; }
    .team-card-stat .stat-num { font-size: 13px; }
    .team-card-pos { width: 26px; height: 26px; font-size: 10px; top: 6px; right: 6px; }
    .match-card-h { flex-direction: column; align-items: flex-start; gap: 10px; }
    .match-card-h .match-teams { width: 100%; }
    .match-card-h .match-actions-3d { width: 100%; justify-content: flex-end; }
    .lineup-grid { grid-template-columns: 1fr; }
    .pos-header-row { font-size: 10px; }
    .team-row-pos { font-size: 12px; }
    .row-col-pos:first-child { width: 40px; }
    .row-col-pos:nth-child(2) { width: 140px; }
    .row-col-pos:nth-child(3),
    .row-col-pos:nth-child(4),
    .row-col-pos:nth-child(5),
    .row-col-pos:nth-child(6),
    .row-col-pos:nth-child(7),
    .row-col-pos:nth-child(8) { width: 38px; }
    .row-col-pos:nth-child(9) { width: 45px; }
    .row-col-pos:nth-child(10) { width: 45px; }
    .row-col-pos:last-child { width: 80px; }
}
@media (max-width: 576px) {
    .team-cards-3d { grid-template-columns: repeat(2, 1fr); gap: 10px; }
}
</style>
</head>
<body>
<button class="dark-mode-toggle" onclick="toggleDarkMode()" data-tooltip="Modo oscuro"><i class="fas fa-moon"></i></button>
<button class="float-clear-btn" onclick="limpiarSeleccionCompleta()" data-tooltip="Limpiar filtros"><i class="fas fa-broom"></i></button>
<div class="toast-container" id="toastContainer"></div>
<?php $current_file = 'match_calendar'; $base_path = '../'; require_once __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
<div id="sidebarOverlay" onclick="toggleSidebar()"></div>
<div class="top-bar">
<div class="top-bar-left">
<button class="hamburger" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
<div class="club-badge"><i class="fas fa-shield-alt"></i><div><h1>La Guardia FC</h1><small>Nuestro Club</small></div></div>
<?php if ($torneo_data): ?>
<div class="selectors" style="display: flex; gap: 12px; flex-wrap: wrap;">
<select onchange="window.location.href='?temporada='+this.value" class="btn-outline" style="padding: 8px 16px; border-radius: 40px; font-size: 13px;"><option value="">Todas</option><?php foreach ($temporadas as $temp): ?><option value="<?php echo $temp; ?>" <?php echo (isset($_GET['temporada']) && $_GET['temporada'] == $temp) ? 'selected' : ''; ?>><?php echo $temp; ?></option><?php endforeach; ?></select>
<select onchange="window.location.href='?torneo='+this.value" class="btn-outline" style="padding: 8px 16px; border-radius: 40px; font-size: 13px;"><option value="">Seleccionar</option><?php foreach ($torneos as $t): ?><option value="<?php echo $t['id']; ?>" <?php echo $torneo_id == $t['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['nombre']); ?></option><?php endforeach; ?></select>
</div>
<div class="actions" style="display: flex; gap: 8px; flex-wrap: wrap;">
<button class="btn btn-primary" onclick="filterByTeam('La Guardia FC')"><i class="fas fa-star"></i> La Guardia</button>
<button class="btn btn-outline" onclick="openModal('modalEquipos')"><i class="fas fa-users"></i> Equipos</button>
<button class="btn btn-success" onclick="openModal('modalImport')"><i class="fas fa-file-import"></i> Importar</button>
<button class="btn btn-warning" onclick="openModal('modalImportFechas')"><i class="fas fa-calendar-plus"></i> Fechas</button>
<button class="btn btn-primary" onclick="openModal('modalEditDates')"><i class="fas fa-edit"></i> Gestionar</button>
<button class="btn btn-secondary" onclick="openModal('modalPosiciones')" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed); color: white;"><i class="fas fa-table"></i> Posiciones</button>
</div>
<?php endif; ?>
</div>
<?php if (isset($msg)): ?><div class="alert alert-<?php echo $msg['type']; ?>"><?php echo htmlspecialchars($msg['text']); ?></div><?php endif; ?>
<?php if ($torneo_data): ?>
<div class="stats-grid">
<div class="stat-card"><i class="fas fa-futbol"></i><h3><?php echo count($partidos); ?></h3><p>Total Partidos</p></div>
<div class="stat-card"><i class="fas fa-clock"></i><h3><?php echo count(array_filter($partidos, function($p){return $p['estado']=='programado';})); ?></h3><p>Programados</p></div>
<div class="stat-card"><i class="fas fa-play-circle"></i><h3><?php echo count(array_filter($partidos, function($p){return $p['estado']=='en_juego';})); ?></h3><p>En Juego</p></div>
<div class="stat-card"><i class="fas fa-check-circle"></i><h3><?php echo count(array_filter($partidos, function($p){return $p['estado']=='finalizado';})); ?></h3><p>Finalizados</p></div>
</div>
<div class="smart-tabs">
<button class="smart-tab active" onclick="switchTab('partidos')">Partidos <span class="badge"><?php echo count($partidos); ?></span></button>
<button class="smart-tab" onclick="switchTab('equipos')">Equipos <span class="badge"><?php echo count($equipos); ?></span></button>
</div>
<div class="jornadas-section">
    <div class="jornadas-scroll">
        <button class="jornada-btn <?php echo (!isset($_GET['jornada']) || $_GET['jornada'] === 'todas') ? 'active' : ''; ?>" onclick="filterByJornada('todas')">Todas</button>
        <?php 
        $max_fechas = max(1, count($equipos) - 1);
        for ($i = 1; $i <= $max_fechas; $i++): 
            $jornada_nombre = "Fecha $i";
            $clase_activa = (isset($_GET['jornada']) && $_GET['jornada'] === $jornada_nombre) ? 'active' : '';
        ?>
            <button class="jornada-btn <?php echo $clase_activa; ?>" onclick="filterByJornada('<?php echo $jornada_nombre; ?>')"><?php echo $jornada_nombre; ?></button>
        <?php endfor; ?>
    </div>
</div>
<div class="team-cards-3d">
    <div class="team-card-3d" onclick="filterByTeam('')">
        <div class="team-card-inner">
            <div class="team-card-logo" style="background: var(--border);"><i class="fas fa-list" style="color: var(--text-light); font-size: 22px;"></i></div>
            <div class="team-card-name" style="font-size: 14px;">TODOS</div>
            <div class="team-card-stats">
                <div class="team-card-stat"><span class="stat-num" style="color: var(--text-light);">-</span><span class="stat-label">PJ</span></div>
                <div class="team-card-stat"><span class="stat-num" style="color: var(--text-light);">-</span><span class="stat-label">PG</span></div>
                <div class="team-card-stat"><span class="stat-num" style="color: var(--text-light);">-</span><span class="stat-label">PP</span></div>
                <div class="team-card-stat"><span class="stat-num" style="color: var(--text-light);">-</span><span class="stat-label">PTS</span></div>
            </div>
        </div>
    </div>
    <?php 
    $pos_idx = 1;
    foreach ($posiciones as $pos): 
        $nombre = $pos['nombre'];
        $logo = '';
        foreach ($equipos_data as $eq) {
            if ($eq['nombre_externo'] === $nombre) { $logo = $eq['logo']; break; }
        }
        $pos_class = $pos_idx == 1 ? 'pos-1' : ($pos_idx == 2 ? 'pos-2' : ($pos_idx == 3 ? 'pos-3' : ''));
    ?>
    <div class="team-card-3d" onclick="filterByTeam('<?php echo addslashes($nombre); ?>')">
        <div class="team-card-inner">
            <div class="team-card-logo">
                <?php if ($logo && file_exists($upload_dir . $logo)): ?>
                    <img src="../../uploads/logos/<?php echo htmlspecialchars($logo); ?>" alt="<?php echo htmlspecialchars($nombre); ?>">
                <?php else: ?>
                    <?php echo strtoupper(substr($nombre, 0, 1)); ?>
                <?php endif; ?>
            </div>
            <div class="team-card-name"><?php echo htmlspecialchars($nombre); ?></div>
            <div class="team-card-stats">
                <div class="team-card-stat"><span class="stat-num"><?php echo $pos['pj']; ?></span><span class="stat-label">PJ</span></div>
                <div class="team-card-stat"><span class="stat-num" style="color:#10b981"><?php echo $pos['pg']; ?></span><span class="stat-label">PG</span></div>
                <div class="team-card-stat"><span class="stat-num" style="color:#ef4444"><?php echo $pos['pp']; ?></span><span class="stat-label">PP</span></div>
                <div class="team-card-stat"><span class="stat-num" style="color:var(--primary);"><?php echo $pos['pts']; ?></span><span class="stat-label">PTS</span></div>
            </div>
            <div class="team-card-pos <?php echo $pos_class; ?>"><?php echo $pos_idx; ?></div>
        </div>
    </div>
    <?php $pos_idx++; endforeach; ?>
</div>
<div id="tab-partidos" class="tab-content active">
    <div class="filters-bar">
        <div class="search-box">
            <input type="text" id="searchInput" placeholder="Buscar equipo, fecha..." onkeyup="searchMatches()">
            <i class="fas fa-search"></i>
        </div>
        <select id="filterEstado" onchange="applyFilters()" class="btn-outline" style="padding: 10px 18px; border-radius: 50px;">
            <option value="todos">Todos</option>
            <option value="programado">Programados</option>
            <option value="en_juego">En Juego</option>
            <option value="finalizado">Finalizados</option>
        </select>
    </div>
    <div class="matches-list" id="matchesList"></div>
</div>
<?php else: ?><div style="text-align:center;padding:80px;"><i class="fas fa-trophy" style="font-size:80px;opacity:0.3;"></i><h2>Selecciona un torneo</h2></div><?php endif; ?>
</div>

<!-- MODALES -->
<div id="modalPosiciones" class="modal">
    <div class="modal-content" style="max-width: 900px;">
        <div class="modal-header">
            <h2><i class="fas fa-trophy"></i> Tabla de Posiciones</h2>
            <button class="modal-close" onclick="closeModal('modalPosiciones')">&times;</button>
        </div>
        <div class="modal-body">
            <!-- CARRUSEL -->
            <div class="carousel-pos">
                <div class="carousel-pos-track">
                    <?php 
                    $equipos_dup = array_merge($equipos_data, $equipos_data);
                    foreach ($equipos_dup as $eq): 
                    ?>
                        <div class="carousel-pos-item" title="<?php echo htmlspecialchars($eq['nombre_externo']); ?>">
                            <?php if ($eq['logo'] && file_exists($upload_dir . $eq['logo'])): ?>
                                <img src="../../uploads/logos/<?php echo htmlspecialchars($eq['logo']); ?>" alt="<?php echo htmlspecialchars($eq['nombre_externo']); ?>">
                            <?php else: ?>
                                <span><?php echo strtoupper(substr($eq['nombre_externo'], 0, 1)); ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <!-- FILTROS -->
            <div class="pos-filters">
                <select id="posTorneoSelect" onchange="window.location.href='?torneo='+this.value">
                    <?php foreach ($torneos as $t): ?>
                        <option value="<?php echo $t['id']; ?>" <?php echo $torneo_id == $t['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="posCategoriaSelect">
                    <option value="Única">Única</option>
                    <option value="Primera A">Primera A</option>
                    <option value="Primera B">Primera B</option>
                </select>
                <button class="btn btn-primary btn-sm" onclick="exportarCSVPosiciones()" style="margin-left: auto;">
                    <i class="fas fa-file-csv"></i> Exportar CSV
                </button>
            </div>
            <!-- TABLA -->
            <div class="tabla-posiciones-modal">
                <div class="pos-header-row">
                    <div class="pos-header-col">#</div>
                    <div class="pos-header-col">EQUIPO</div>
                    <div class="pos-header-col">PJ</div>
                    <div class="pos-header-col">PG</div>
                    <div class="pos-header-col">PE</div>
                    <div class="pos-header-col">PP</div>
                    <div class="pos-header-col">GF</div>
                    <div class="pos-header-col">GC</div>
                    <div class="pos-header-col">+/-</div>
                    <div class="pos-header-col">PTS</div>
                    <div class="pos-header-col">FORMA</div>
                </div>
                <?php $pos = 1; foreach ($posiciones as $equipo): ?>
                <div class="team-row-pos">
                    <div class="row-col-pos">
                        <?php if ($pos == 1): ?>
                            <div class="pos-circle-gold"><i class="fas fa-crown" style="font-size: 13px;"></i></div>
                        <?php else: ?>
                            <?php echo $pos; ?>
                        <?php endif; ?>
                    </div>
                    <div class="row-col-pos">
                        <div class="team-cell">
                            <div class="team-logo-mini">
                                <?php if ($equipo['logo'] && file_exists('../../uploads/logos/' . $equipo['logo'])): ?>
                                    <img src="../../uploads/logos/<?php echo htmlspecialchars($equipo['logo']); ?>">
                                <?php else: ?>
                                    <span><?php echo strtoupper(substr($equipo['nombre'], 0, 1)); ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="team-name-pos"><?php echo htmlspecialchars($equipo['nombre']); ?></span>
                        </div>
                    </div>
                    <div class="row-col-pos"><?php echo $equipo['pj']; ?></div>
                    <div class="row-col-pos"><?php echo $equipo['pg']; ?></div>
                    <div class="row-col-pos"><?php echo $equipo['pe']; ?></div>
                    <div class="row-col-pos"><?php echo $equipo['pp']; ?></div>
                    <div class="row-col-pos"><?php echo $equipo['gf']; ?></div>
                    <div class="row-col-pos"><?php echo $equipo['gc']; ?></div>
                    <div class="row-col-pos <?php echo $equipo['dg'] > 0 ? 'pos-dg-positive' : ($equipo['dg'] < 0 ? 'pos-dg-negative' : ''); ?>">
                        <?php echo ($equipo['dg'] > 0 ? '+' : '') . $equipo['dg']; ?>
                    </div>
                    <div class="row-col-pos"><?php echo $equipo['pts']; ?></div>
                    <div class="row-col-pos">
                        <div class="forma-cell-pos">
                            <?php 
                            $formaArr = $equipo['forma'] ?? [];
                            if (empty($formaArr)): ?>
                                <span style="color: #cbd5e1;">—</span>
                            <?php else: ?>
                                <?php foreach ($formaArr as $f): ?>
                                    <span class="forma-badge-pos <?php echo $f == 'V' ? 'forma-v-pos' : ($f == 'E' ? 'forma-e-pos' : 'forma-d-pos'); ?>">
                                        <?php echo $f == 'V' ? '✓' : ($f == 'E' ? '=' : '✗'); ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php $pos++; endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div id="modalEditEquipo" class="modal">
    <div class="modal-content" style="max-width: 450px;">
        <div class="modal-header">
            <h2><i class="fas fa-edit"></i> Editar Equipo</h2>
            <button class="modal-close" onclick="closeModal('modalEditEquipo')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <div class="modal-body">
                <input type="hidden" name="action" value="edit_equipo">
                <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                <input type="hidden" name="nombre_antiguo" id="edit_nombre_antiguo">
                <div class="form-group">
                    <label>Nombre Actual</label>
                    <input type="text" id="edit_nombre_actual" class="form-control" disabled style="opacity:0.7;">
                </div>
                <div class="form-group">
                    <label>Nuevo Nombre</label>
                    <input type="text" name="nombre_nuevo" id="edit_nombre_nuevo" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Logo</label>
                    <div id="edit_logo_preview" style="width:80px;height:80px;border-radius:50%;background:var(--border);display:flex;align-items:center;justify-content:center;margin-bottom:10px;overflow:hidden;">
                        <i class="fas fa-image" style="color:var(--text-light);font-size:28px;"></i>
                    </div>
                    <input type="file" name="logo_edit" accept="image/*">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalEditEquipo')">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar</button>
            </div>
        </form>
    </div>
</div>

<div id="modalMatchDetails" class="modal">
    <div class="modal-content" style="max-width: 500px;">
        <div class="modal-header">
            <h2><i class="fas fa-clipboard-list"></i> Detalles del Partido</h2>
            <button class="modal-close" onclick="closeModal('modalMatchDetails')">&times;</button>
        </div>
        <form onsubmit="saveMatchDetails(event)">
            <div class="modal-body">
                <input type="hidden" name="match_id" id="details_match_id">
                <div class="match-edit-teams" style="padding:15px;gap:10px;">
                    <div style="text-align:center;flex:1;">
                        <div style="font-size:13px;font-weight:700;margin-bottom:8px;" id="details_team_local">Local</div>
                        <div style="display:flex;gap:8px;justify-content:center;align-items:center;">
                            <input type="number" name="resultado_local" id="score_local" min="0" max="99" style="width:60px;text-align:center;font-size:20px;font-weight:800;padding:8px;border:2px solid var(--border);border-radius:12px;">
                            <span style="font-size:18px;font-weight:700;color:var(--text-light);">-</span>
                            <input type="number" name="resultado_visitante" id="score_visitante" min="0" max="99" style="width:60px;text-align:center;font-size:20px;font-weight:800;padding:8px;border:2px solid var(--border);border-radius:12px;">
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label>Estado</label>
                    <select name="nuevo_estado" id="match_estado" class="form-control">
                        <option value="programado">Programado</option>
                        <option value="en_juego">En Juego</option>
                        <option value="finalizado">Finalizado</option>
                        <option value="suspendido">Suspendido</option>
                        <option value="cancelado">Cancelado</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('modalMatchDetails')">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar</button>
            </div>
        </form>
    </div>
</div>

<div id="modalDetallePartido" class="modal">
    <div class="modal-content" style="max-width: 800px;">
        <div class="modal-header">
            <h2><i class="fas fa-clipboard-list"></i> Detalle Completo del Partido</h2>
            <button class="modal-close" onclick="closeModal('modalDetallePartido')">&times;</button>
        </div>
        <div class="modal-body" id="detallePartidoBody">
            <div style="text-align:center;padding:40px;">
                <i class="fas fa-spinner fa-spin" style="font-size:32px;color:var(--primary);"></i>
                <p style="margin-top:10px;color:var(--text-light);">Cargando detalle del partido...</p>
            </div>
        </div>
    </div>
</div>

<div id="modalVerPartido" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h2><i class="fas fa-eye"></i> Ver Partido</h2>
            <button class="modal-close" onclick="closeModal('modalVerPartido')">&times;</button>
        </div>
        <div class="modal-body" id="verPartidoBody">
            <div style="text-align:center;padding:40px;">
                <i class="fas fa-spinner fa-spin" style="font-size:32px;color:var(--primary);"></i>
                <p style="margin-top:10px;color:var(--text-light);">Cargando...</p>
            </div>
        </div>
    </div>
</div>

<div id="modalEquipos" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-users"></i> Gestión de Equipos</h2><button class="modal-close" onclick="closeModal('modalEquipos')">&times;</button></div><div class="modal-body"><input type="text" id="searchEquiposInteligente" class="form-group" placeholder="🔍 Buscar equipo..." onkeyup="filtrarEquiposModal()" style="width:100%;padding:12px;border-radius:50px;margin-bottom:15px;"><div id="equiposListContainer" class="equipos-list-modal"><?php foreach($equipos_data as $eq):?><div class="equipo-card-modal" data-nombre="<?php echo strtolower(htmlspecialchars($eq['nombre_externo']));?>"><div class="equipo-info-modal"><div class="equipo-logo-modal"><?php if($eq['logo']&&file_exists($upload_dir.$eq['logo'])):?><img src="../../uploads/logos/<?php echo htmlspecialchars($eq['logo']);?>"><?php else:?><?php echo strtoupper(substr($eq['nombre_externo'],0,1));?><?php endif;?></div><span><?php echo htmlspecialchars($eq['nombre_externo']);?></span></div><div><button class="btn btn-primary btn-sm" onclick="openEditModal('<?php echo addslashes($eq['nombre_externo']);?>','<?php echo $eq['logo']??'';?>')" style="padding:6px 12px;margin-right:5px;"><i class="fas fa-edit"></i></button><button class="btn btn-danger btn-sm" onclick="deleteEquipo('<?php echo addslashes($eq['nombre_externo']);?>')" style="padding:6px 12px;"><i class="fas fa-trash"></i></button></div></div><?php endforeach;?></div></div><div class="modal-footer"><form method="POST" enctype="multipart/form-data" style="display:flex;gap:10px;width:100%;flex-wrap:wrap;"><input type="hidden" name="action" value="add_equipo"><input type="hidden" name="torneo_id" value="<?php echo $torneo_id;?>"><input type="text" name="nombre_equipo" placeholder="Nuevo equipo" required style="flex:2;padding:12px;border-radius:50px;border:2px solid var(--border);background:var(--card);"><input type="file" name="logo" accept="image/*" style="flex:1;"><button type="submit" class="btn btn-success"><i class="fas fa-plus"></i> Añadir</button></form><button class="btn btn-outline" onclick="closeModal('modalEquipos')">Cerrar</button></div></div></div>

<div id="modalEditMatch" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-edit"></i> Editar Partido</h2><button class="modal-close" onclick="closeModal('modalEditMatch')">&times;</button></div><form onsubmit="saveMatchEdit(event)"><input type="hidden" name="match_id" id="edit_match_id"><div class="modal-body"><div class="match-edit-teams"><div class="match-edit-team"><div class="match-edit-logo" id="edit_logo_local"><i class="fas fa-shield-alt"></i></div><div class="match-edit-team-name" id="edit_team_local">Local</div></div><div class="match-edit-vs">VS</div><div class="match-edit-team"><div class="match-edit-logo" id="edit_logo_visitante"><i class="fas fa-shield-alt"></i></div><div class="match-edit-team-name" id="edit_team_visitante">Visitante</div></div></div><div class="form-group"><label><i class="fas fa-calendar"></i> Nueva Fecha</label><input type="date" name="new_date" id="edit_match_date" required></div><div class="form-group"><label><i class="fas fa-clock"></i> Hora</label><input type="time" name="new_time" id="edit_match_time" required></div><div class="form-group"><label><i class="fas fa-list"></i> Fecha/Torneo (Ronda)</label><select name="new_jornada" id="edit_match_jornada" required class="form-control"></select></div><div class="form-group"><label><i class="fas fa-map-marker-alt"></i> Cancha</label><input type="text" name="new_cancha" id="edit_match_cancha" placeholder="Ej: Estadio Municipal"></div></div><div class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('modalEditMatch')">Cancelar</button><button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar Cambios</button></div></form></div></div>

<div id="modalImport" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-file-import"></i> Importar Resultados</h2><button class="modal-close" onclick="closeModal('modalImport')">&times;</button></div><div class="modal-body"><textarea id="textImportArea" class="form-group" rows="5" placeholder="Ej: La Guardia 4 - 4 Crack FC&#10;Blooming 2-1 Real America" style="font-size: 14px;"></textarea><div class="form-group"><label>Fecha Global</label><select id="globalFechaSelect" class="form-control"><?php for($f=1;$f<=max(1,count($equipos)-1);$f++) echo "<option value='Fecha $f'>Fecha $f</option>"; ?></select></div><div style="display:flex;gap:10px;margin-bottom:15px;"><button class="btn btn-primary" onclick="processTextImport()"><i class="fas fa-magic"></i> Detectar</button><button class="btn btn-warning" onclick="validarEquiposResultados()"><i class="fas fa-check-double"></i> Validar</button></div><div id="importResults" style="display:none;"><div id="importMatchesContainer"></div><button class="btn btn-success" onclick="saveImportedMatches()" style="width:100%;margin-top:15px;"><i class="fas fa-save"></i> Guardar Todos</button></div></div></div></div>

<div id="modalImportFechas" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-calendar-plus"></i> Importar Fechas</h2><button class="modal-close" onclick="closeModal('modalImportFechas')">&times;</button></div><div class="modal-body"><textarea id="textFechasArea" class="form-group" rows="5" placeholder="Ej: Real America vs Sebastian Pagador&#10;Blooming vs Crack FC" style="font-size: 14px;"></textarea><div class="form-group"><label>Fecha de Programación *</label><input type="date" id="fechaProgramacion" class="form-control" required style="font-size: 15px; padding: 14px;"></div><div class="form-group"><label>Hora</label><input type="time" id="horaProgramacion" class="form-control" value="10:00" style="font-size: 15px; padding: 14px;"></div><div class="form-group"><label>Estadio / Cancha</label><input type="text" id="canchaProgramacion" class="form-control" placeholder="Estadio Municipal" style="font-size: 15px; padding: 14px;"></div><div class="form-group"><label>Fase / Jornada</label><select id="faseProgramacion" class="form-control" style="font-size: 15px; padding: 14px;"><?php for($f=1;$f<=max(1,count($equipos)-1);$f++) echo "<option value='Fecha $f'>Fecha $f</option>"; ?></select></div><div style="display:flex;gap:10px;margin-bottom:15px;"><button class="btn btn-primary" onclick="processFechaImport()"><i class="fas fa-magic"></i> Detectar</button><button class="btn btn-warning" onclick="validarEquiposFechas()"><i class="fas fa-check-double"></i> Validar</button></div><div id="fechasResults" style="display:none;"><div id="fechasMatchesContainer"></div><button class="btn btn-success" onclick="saveImportedFechas()" style="width:100%;margin-top:15px;"><i class="fas fa-save"></i> Guardar Programación</button></div></div></div></div>

<div id="modalValidacionEquipos" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-clipboard-check"></i> Validar Equipos (Fechas)</h2><button class="modal-close" onclick="closeModal('modalValidacionEquipos')">&times;</button></div><div class="modal-body" id="listaValidacionEquipos"></div><div class="modal-footer"><button class="btn btn-outline" onclick="closeModal('modalValidacionEquipos')">Cancelar</button><button class="btn btn-primary" onclick="aplicarCorreccionesYGuardarFechas()"><i class="fas fa-save"></i> Aplicar y Guardar</button></div></div></div>

<div id="modalValidacionResultados" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-clipboard-check"></i> Validar Equipos (Resultados)</h2><button class="modal-close" onclick="closeModal('modalValidacionResultados')">&times;</button></div><div class="modal-body" id="listaValidacionResultados"></div><div class="modal-footer"><button class="btn btn-outline" onclick="closeModal('modalValidacionResultados')">Cancelar</button><button class="btn btn-primary" onclick="aplicarCorreccionesResultados()"><i class="fas fa-save"></i> Aplicar y Guardar</button></div></div></div>

<div id="modalEditDates" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-edit"></i> Gestionar Partidos</h2><button class="modal-close" onclick="closeModal('modalEditDates')">&times;</button></div><div class="modal-body"><div class="form-group"><label>Seleccionar Fecha</label><select id="editDateSelect" class="form-control" onchange="loadMatchesForEditing()"><option value="">-- Seleccionar --</option><?php for($f=1;$f<=max(1,count($equipos)-1);$f++) echo "<option value='Fecha $f'>Fecha $f</option>"; ?></select></div><div id="editMatchesContainer" style="margin-top:20px;"></div></div><div class="modal-footer"><button class="btn btn-primary" id="btnConfirmarCambiosMasivos" onclick="confirmarCambiosMasivos()" style="display:none;"><i class="fas fa-check-circle"></i> Confirmar Cambios</button></div></div></div>

<script>
let currentTorneo = <?php echo $torneo_id ? $torneo_id : 'null'; ?>;
let currentEquipo = '', currentJornada = 'todas', currentEstado = 'todos', currentBusqueda = '';
let importMatchesData = [], importFechasData = [], correccionesTemporalesFechas = {}, correccionesTemporalesResultados = {};

function showToast(message, type = 'success') { let container = document.querySelector('.toast-container'); let toast = document.createElement('div'); toast.className = `toast ${type}`; toast.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${message}`; container.appendChild(toast); setTimeout(() => toast.remove(), 3000); }
function toggleSubmenu(el) { el.nextElementSibling.classList.toggle('show'); el.querySelector('.fa-chevron-down')?.classList.toggle('rotated'); }
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }
function switchTab(tab) { document.querySelectorAll('.smart-tab').forEach(t => t.classList.remove('active')); event.currentTarget.classList.add('active'); }
function filterByJornada(jornada) { currentJornada = jornada; document.querySelectorAll('.jornada-btn').forEach(b => b.classList.remove('active')); if (event && event.currentTarget) event.currentTarget.classList.add('active'); loadMatches(); }
function filterByTeam(equipo) { currentEquipo = equipo; document.querySelectorAll('.team-card-3d').forEach(btn => btn.classList.remove('active')); if (equipo && event && event.currentTarget) event.currentTarget.classList.add('active'); loadMatches(); }
function applyFilters() { currentEstado = document.getElementById('filterEstado').value; loadMatches(); }
function searchMatches() { currentBusqueda = document.getElementById('searchInput').value; loadMatches(); }
function openModal(id) { document.getElementById(id).classList.add('active'); document.body.style.overflow = 'hidden'; }
function closeModal(id) { document.getElementById(id).classList.remove('active'); document.body.style.overflow = ''; }
function escapeHtml(text) { return String(text).replace(/[&<>"']/g, function(m) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]; }); }
function limpiarSeleccionCompleta() { currentEquipo = ''; currentJornada = 'todas'; currentEstado = 'todos'; currentBusqueda = ''; document.getElementById('filterEstado').value = 'todos'; document.getElementById('searchInput').value = ''; document.querySelectorAll('.jornada-btn').forEach(b => b.classList.remove('active')); const primerBtn = document.querySelector('.jornada-btn:first-child'); if (primerBtn) primerBtn.classList.add('active'); document.querySelectorAll('.team-card-3d').forEach(btn => btn.classList.remove('active')); loadMatches(); showToast('Filtros limpiados'); }
function toggleDarkMode() { document.body.classList.toggle('dark-mode'); localStorage.setItem('darkMode', document.body.classList.contains('dark-mode')); showToast(document.body.classList.contains('dark-mode') ? 'Modo oscuro activado' : 'Modo claro activado'); }
if (localStorage.getItem('darkMode') === 'true') document.body.classList.add('dark-mode');
function filtrarEquiposModal() { let search = document.getElementById('searchEquiposInteligente').value.toLowerCase(); document.querySelectorAll('#equiposListContainer .equipo-card-modal').forEach(item => { let nombre = item.getAttribute('data-nombre'); item.style.display = search === '' || nombre.includes(search) ? '' : 'none'; }); }

function loadMatches() { if (!currentTorneo) return; fetch(`?ajax=get_partidos&torneo_id=${currentTorneo}&equipo=${currentEquipo}&estado=${currentEstado}&busqueda=${currentBusqueda}&jornada=${currentJornada}`).then(r=>r.json()).then(data=>{if(data.success) renderMatches(data.partidos);}); }

function isPartidoAtrasado(fecha, hora, estado, tieneResultado) {
    if (estado === 'finalizado' || tieneResultado) return 'verde';
    if (estado !== 'programado') return '';
    let ahora = new Date();
    let [y,m,d] = fecha.split('-');
    let [h,min] = hora.split(':');
    let fechaHora = new Date(y, m-1, d, h, min);
    if (fechaHora < ahora) return 'rojo';
    if (fechaHora.toDateString() === ahora.toDateString() && Math.abs(fechaHora - ahora) < 3600000) return 'amarillo';
    return '';
}

function renderMatches(partidos) {
    let container = document.getElementById('matchesList'); if (!container) return;
    if (partidos.length === 0) { container.innerHTML = '<div style="text-align:center;padding:50px;"><i class="fas fa-futbol" style="font-size:48px;opacity:0.3;"></i><p style="margin-top:10px;color:var(--text-light);">No hay partidos para esta selección</p></div>'; return; }
    let grouped = {}; partidos.forEach(p => { if (!grouped[p.fecha_partido]) grouped[p.fecha_partido] = []; grouped[p.fecha_partido].push(p); });
    let html = '';
    Object.keys(grouped).sort().forEach(fecha => {
        let fechaObj = new Date(fecha + 'T00:00:00');
        html += `<div class="fecha-group">
            <div class="fecha-header" onclick="toggleFecha(this)">
                <i class="fas fa-calendar-alt"></i> ${fechaObj.toLocaleDateString('es-ES', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}
                <span class="fecha-badge">${grouped[fecha].length} partidos</span>
                <span class="fecha-toggle"><i class="fas fa-chevron-up"></i></span>
            </div>
            <div class="fecha-body">`;
        grouped[fecha].forEach(p => {
            let tieneResultado = p.resultado_local !== null && p.resultado_visitante !== null;
            let semaforo = isPartidoAtrasado(p.fecha_partido, p.hora_partido, p.estado, tieneResultado);
            let semaforoHtml = '';
            if (semaforo === 'rojo') semaforoHtml = '<span class="semaforo rojo match-semaforo"><i class="fas fa-exclamation-triangle"></i> Pendiente!</span>';
            else if (semaforo === 'verde') semaforoHtml = '<span class="semaforo verde match-semaforo"><i class="fas fa-check-circle"></i> Finalizado</span>';
            else if (semaforo === 'amarillo') semaforoHtml = '<span class="semaforo amarillo match-semaforo"><i class="fas fa-clock"></i> Próximo</span>';
            let resultadoDisplay = (p.resultado_local !== null && p.resultado_visitante !== null) ? `${p.resultado_local} - ${p.resultado_visitante}` : '—';
            let estadoBadge = p.estado && p.estado !== 'programado' && !tieneResultado ? `<span class="estado-badge estado-${p.estado}">${p.estado}</span>` : '';
            html += `<div class="match-card-h">
                <div class="match-time">${p.hora_partido ? p.hora_partido.substr(0,5) : '--:--'}</div>
                <div class="match-teams">
                    <span class="team-local">${escapeHtml(p.equipo_local)}</span>
                    <span class="match-vs">VS</span>
                    <span class="team-visit">${escapeHtml(p.equipo_visitante)}</span>
                </div>
                <div class="match-score-display">${resultadoDisplay}</div>
                ${semaforoHtml} ${estadoBadge}
                <div class="match-actions-3d">
                    <button class="m-btn-3d btn-edit-m" title="Editar" onclick="openEditMatchModal(${p.id},'${escapeHtml(p.equipo_local)}','${escapeHtml(p.equipo_visitante)}')"><i class="fas fa-edit"></i></button>
                    <button class="m-btn-3d btn-view-m" title="Ver" onclick="openVerPartido(${p.id})"><i class="fas fa-eye"></i></button>
                    <button class="m-btn-3d btn-detail-m" title="Detalle" onclick="openDetallePartido(${p.id})"><i class="fas fa-clipboard-list"></i></button>
                </div>
            </div>`;
        });
        html += `</div></div>`;
    });
    container.innerHTML = html;
}

function toggleFecha(el) {
    let body = el.nextElementSibling;
    body.classList.toggle('collapsed');
    let icon = el.querySelector('.fecha-toggle i');
    if (body.classList.contains('collapsed')) {
        icon.className = 'fas fa-chevron-down';
    } else {
        icon.className = 'fas fa-chevron-up';
    }
}

function openEditMatchModal(id, local, visitante) {
    fetch(`?ajax=get_match&id=${id}`).then(r=>r.json()).then(data=>{
        if(data.success){
            document.getElementById('edit_match_id').value = data.match.id;
            document.getElementById('edit_team_local').textContent = local;
            document.getElementById('edit_team_visitante').textContent = visitante;
            document.getElementById('edit_match_date').value = data.match.fecha_partido;
            document.getElementById('edit_match_time').value = data.match.hora_partido;
            document.getElementById('edit_match_cancha').value = data.match.cancha || '';
            let localLogo = data.match.logo_local ? `../../uploads/logos/${data.match.logo_local}` : '';
            let visitanteLogo = data.match.logo_visitante ? `../../uploads/logos/${data.match.logo_visitante}` : '';
            if(localLogo) document.getElementById('edit_logo_local').innerHTML = `<img src="${localLogo}" style="width:100%;height:100%;object-fit:cover;">`;
            else document.getElementById('edit_logo_local').innerHTML = local.charAt(0).toUpperCase();
            if(visitanteLogo) document.getElementById('edit_logo_visitante').innerHTML = `<img src="${visitanteLogo}" style="width:100%;height:100%;object-fit:cover;">`;
            else document.getElementById('edit_logo_visitante').innerHTML = visitante.charAt(0).toUpperCase();
            let select = document.getElementById('edit_match_jornada'); select.innerHTML = '';
            for(let i=1;i<=<?php echo max(1,count($equipos)-1); ?>;i++) select.innerHTML += `<option value="Fecha ${i}" ${data.match.fase === `Fecha ${i}` ? 'selected' : ''}>Fecha ${i}</option>`;
            openModal('modalEditMatch');
        }
    });
}

function saveMatchEdit(e) { e.preventDefault(); let fd = new FormData(e.target); fd.append('action','update_match'); fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(data=>{if(data.success){showToast(data.message);closeModal('modalEditMatch');loadMatches();}else showToast(data.message,'error');}); }

function openMatchDetailsModal(id){ fetch(`?ajax=get_match_details&id=${id}`).then(r=>r.json()).then(data=>{if(data.success){document.getElementById('details_match_id').value=id;document.getElementById('score_local').value=data.resultado.local||0;document.getElementById('score_visitante').value=data.resultado.visitante||0;document.getElementById('match_estado').value=data.estado||'programado';fetch(`?ajax=get_match&id=${id}`).then(r2=>r2.json()).then(m=>{if(m.success){document.getElementById('details_team_local').textContent=m.match.equipo_local;document.getElementById('details_team_visitante').textContent=m.match.equipo_visitante;}});openModal('modalMatchDetails');}}); }

function saveMatchDetails(e) {
    e.preventDefault();
    let fd = new FormData(e.target);
    fd.append('action','save_match_details');
    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(data=>{
        if(data.success){showToast(data.message);closeModal('modalMatchDetails');loadMatches();}
        else showToast(data.message,'error');
    });
}

function openDetallePartido(id) {
    let body = document.getElementById('detallePartidoBody');
    body.innerHTML = '<div style="text-align:center;padding:40px;"><i class="fas fa-spinner fa-spin" style="font-size:32px;color:var(--primary);"></i><p style="margin-top:10px;color:var(--text-light);">Cargando detalle...</p></div>';
    openModal('modalDetallePartido');
    fetch(`?ajax=get_match&id=${id}`).then(r=>r.json()).then(data => {
        if(!data.success){ body.innerHTML = '<p>Error al cargar</p>'; return; }
        let m = data.match;
        let detalles = m.detalles || {};
        let golesLocal = detalles.goles_local || [];
        let golesVisit = detalles.goles_visitante || [];
        let amarillasLocal = detalles.amarillas_local || [];
        let amarillasVisit = detalles.amarillas_visitante || [];
        let rojasLocal = detalles.rojas_local || [];
        let rojasVisit = detalles.rojas_visitante || [];
        let resultado = (m.resultado_local !== null && m.resultado_visitante !== null) ? `${m.resultado_local} - ${m.resultado_visitante}` : '—';
        let html = `
        <div style="text-align:center;margin-bottom:20px;">
            <div style="display:flex;justify-content:center;align-items:center;gap:20px;">
                <div style="text-align:center;"><div style="font-size:16px;font-weight:700;">${escapeHtml(m.equipo_local)}</div></div>
                <div style="font-size:36px;font-weight:800;color:var(--primary);background:var(--border);padding:10px 30px;border-radius:20px;">${resultado}</div>
                <div style="text-align:center;"><div style="font-size:16px;font-weight:700;">${escapeHtml(m.equipo_visitante)}</div></div>
            </div>
            <div style="margin-top:8px;font-size:13px;color:var(--text-light);">
                <i class="fas fa-calendar"></i> ${m.fecha_partido} <i class="fas fa-clock" style="margin-left:10px;"></i> ${m.hora_partido}
                ${m.cancha ? ` <i class="fas fa-map-marker-alt" style="margin-left:10px;"></i> ${escapeHtml(m.cancha)}` : ''}
                <span class="estado-badge estado-${m.estado}" style="margin-left:10px;">${m.estado}</span>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;margin-bottom:20px;">
            <div class="detail-section">
                <div class="detail-section-title"><i class="fas fa-futbol" style="color:#10b981;"></i> Goles ${escapeHtml(m.equipo_local)}</div>
                ${golesLocal.length === 0 ? '<p style="color:var(--text-light);font-size:13px;">Sin goles</p>' : 
                `<table class="detail-table"><tr><th>Min</th><th>Jugador</th><th>Asistencia</th></tr>
                ${golesLocal.map(g => `<tr class="detail-goal-local"><td>${g.minuto || '?'}'</td><td>${escapeHtml(g.jugador || '?')}</td><td>${escapeHtml(g.asistencia || '—')}</td></tr>`).join('')}</table>`}
            </div>
            <div class="detail-section">
                <div class="detail-section-title"><i class="fas fa-futbol" style="color:#ef4444;"></i> Goles ${escapeHtml(m.equipo_visitante)}</div>
                ${golesVisit.length === 0 ? '<p style="color:var(--text-light);font-size:13px;">Sin goles</p>' :
                `<table class="detail-table"><tr><th>Min</th><th>Jugador</th><th>Asistencia</th></tr>
                ${golesVisit.map(g => `<tr class="detail-goal-visit"><td>${g.minuto || '?'}'</td><td>${escapeHtml(g.jugador || '?')}</td><td>${escapeHtml(g.asistencia || '—')}</td></tr>`).join('')}</table>`}
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;margin-bottom:20px;">
            <div class="detail-section">
                <div class="detail-section-title"><i class="fas fa-square" style="color:#f59e0b;"></i> Tarjetas Amarillas</div>
                ${amarillasLocal.concat(amarillasVisit).length === 0 ? '<p style="color:var(--text-light);font-size:13px;">Sin tarjetas</p>' :
                `<table class="detail-table"><tr><th>Min</th><th>Jugador</th><th>Motivo</th><th>Equipo</th></tr>
                ${amarillasLocal.map(g => `<tr class="detail-card-yellow"><td>${g.minuto || '?'}'</td><td>${escapeHtml(g.jugador || '?')}</td><td>${escapeHtml(g.motivo || '—')}</td><td>${escapeHtml(m.equipo_local)}</td></tr>`).join('')}
                ${amarillasVisit.map(g => `<tr class="detail-card-yellow"><td>${g.minuto || '?'}'</td><td>${escapeHtml(g.jugador || '?')}</td><td>${escapeHtml(g.motivo || '—')}</td><td>${escapeHtml(m.equipo_visitante)}</td></tr>`).join('')}</table>`}
            </div>
            <div class="detail-section">
                <div class="detail-section-title"><i class="fas fa-square" style="color:#ef4444;"></i> Tarjetas Rojas</div>
                ${rojasLocal.concat(rojasVisit).length === 0 ? '<p style="color:var(--text-light);font-size:13px;">Sin tarjetas</p>' :
                `<table class="detail-table"><tr><th>Min</th><th>Jugador</th><th>Motivo</th><th>Equipo</th></tr>
                ${rojasLocal.map(g => `<tr class="detail-card-red"><td>${g.minuto || '?'}'</td><td>${escapeHtml(g.jugador || '?')}</td><td>${escapeHtml(g.motivo || '—')}</td><td>${escapeHtml(m.equipo_local)}</td></tr>`).join('')}
                ${rojasVisit.map(g => `<tr class="detail-card-red"><td>${g.minuto || '?'}'</td><td>${escapeHtml(g.jugador || '?')}</td><td>${escapeHtml(g.motivo || '—')}</td><td>${escapeHtml(m.equipo_visitante)}</td></tr>`).join('')}</table>`}
            </div>
        </div>
        <div class="detail-section">
            <div class="detail-section-title"><i class="fas fa-users"></i> Alineaciones</div>
            <div class="lineup-grid">
                <div class="lineup-column">
                    <h4><i class="fas fa-shield-alt" style="color:var(--primary);"></i> ${escapeHtml(m.equipo_local)}</h4>
                    ${(detalles.titulares_local || []).map(j => `<div class="lineup-player"><span class="player-number">${j.numero || '?'}</span>${escapeHtml(j.nombre || '?')}</div>`).join('') || '<p style="color:var(--text-light);font-size:12px;">Sin datos</p>'}
                    <h4 style="margin-top:12px;"><i class="fas fa-exchange-alt" style="color:#f59e0b;"></i> Suplentes</h4>
                    ${(detalles.suplentes_local || []).map(j => `<div class="lineup-player"><span class="player-number">${j.numero || '?'}</span>${escapeHtml(j.nombre || '?')}${j.minuto_ingreso ? `<span class="player-sub"><span class="substitution-highlight">${j.minuto_ingreso}'</span></span>` : ''}</div>`).join('') || '<p style="color:var(--text-light);font-size:12px;">Sin datos</p>'}
                </div>
                <div class="lineup-column">
                    <h4><i class="fas fa-shield-alt" style="color:#ef4444;"></i> ${escapeHtml(m.equipo_visitante)}</h4>
                    ${(detalles.titulares_visitante || []).map(j => `<div class="lineup-player"><span class="player-number">${j.numero || '?'}</span>${escapeHtml(j.nombre || '?')}</div>`).join('') || '<p style="color:var(--text-light);font-size:12px;">Sin datos</p>'}
                    <h4 style="margin-top:12px;"><i class="fas fa-exchange-alt" style="color:#f59e0b;"></i> Suplentes</h4>
                    ${(detalles.suplentes_visitante || []).map(j => `<div class="lineup-player"><span class="player-number">${j.numero || '?'}</span>${escapeHtml(j.nombre || '?')}${j.minuto_ingreso ? `<span class="player-sub"><span class="substitution-highlight">${j.minuto_ingreso}'</span></span>` : ''}</div>`).join('') || '<p style="color:var(--text-light);font-size:12px;">Sin datos</p>'}
                </div>
            </div>
        </div>
        <div class="detail-section">
            <div class="detail-section-title"><i class="fas fa-exclamation-triangle" style="color:#f59e0b;"></i> Incidencias</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">
                <div style="background:var(--bg);border-radius:12px;padding:12px;">
                    <div style="font-size:12px;font-weight:700;color:var(--text-light);text-transform:uppercase;">Pelea</div>
                    <div style="font-size:14px;font-weight:600;margin-top:4px;">${detalles.incidencia_pelea ? `Sí (min ${detalles.incidencia_pelea_minuto || '?'})` : 'No'}</div>
                </div>
                <div style="background:var(--bg);border-radius:12px;padding:12px;">
                    <div style="font-size:12px;font-weight:700;color:var(--text-light);text-transform:uppercase;">Partido Detenido</div>
                    <div style="font-size:14px;font-weight:600;margin-top:4px;">${detalles.incidencia_detenido ? `Sí (${detalles.incidencia_detenido_tiempo || '?'} min)` : 'No'}</div>
                </div>
                <div style="background:var(--bg);border-radius:12px;padding:12px;">
                    <div style="font-size:12px;font-weight:700;color:var(--text-light);text-transform:uppercase;">Suspendido</div>
                    <div style="font-size:14px;font-weight:600;margin-top:4px;">${detalles.incidencia_suspendido ? `Sí (${detalles.incidencia_suspendido_motivo || ''})` : 'No'}</div>
                </div>
            </div>
        </div>
        <div class="detail-section">
            <div class="detail-section-title"><i class="fas fa-comment-alt" style="color:var(--primary);"></i> Observaciones</div>
            <div style="background:var(--bg);border-radius:12px;padding:15px;font-size:13px;color:var(--text);">
                ${detalles.observaciones ? escapeHtml(detalles.observaciones) : '<span style="color:var(--text-light);">Sin observaciones</span>'}
            </div>
        </div>`;
        body.innerHTML = html;
    });
}

function openVerPartido(id) {
    let body = document.getElementById('verPartidoBody');
    body.innerHTML = '<div style="text-align:center;padding:40px;"><i class="fas fa-spinner fa-spin" style="font-size:32px;color:var(--primary);"></i><p style="margin-top:10px;color:var(--text-light);">Cargando...</p></div>';
    openModal('modalVerPartido');
    fetch(`?ajax=get_match&id=${id}`).then(r=>r.json()).then(data => {
        if(!data.success){ body.innerHTML = '<p>Error</p>'; return; }
        let m = data.match;
        let resultado = (m.resultado_local !== null && m.resultado_visitante !== null) ? `${m.resultado_local} - ${m.resultado_visitante}` : '—';
        body.innerHTML = `
        <div style="text-align:center;">
            <div style="display:flex;justify-content:center;align-items:center;gap:15px;margin-bottom:15px;">
                <div style="text-align:center;flex:1;"><div style="font-size:16px;font-weight:700;">${escapeHtml(m.equipo_local)}</div></div>
                <div style="font-size:32px;font-weight:800;color:var(--primary);background:var(--border);padding:8px 25px;border-radius:16px;">${resultado}</div>
                <div style="text-align:center;flex:1;"><div style="font-size:16px;font-weight:700;">${escapeHtml(m.equipo_visitante)}</div></div>
            </div>
            <div style="font-size:13px;color:var(--text-light);margin-bottom:20px;">
                <i class="fas fa-calendar"></i> ${m.fecha_partido} | <i class="fas fa-clock"></i> ${m.hora_partido}
                ${m.cancha ? `| <i class="fas fa-map-marker-alt"></i> ${escapeHtml(m.cancha)}` : ''}
                ${m.fase ? `| <i class="fas fa-list"></i> ${escapeHtml(m.fase)}` : ''}
                <br><span class="estado-badge estado-${m.estado}" style="margin-top:8px;display:inline-block;">${m.estado}</span>
            </div>
        </div>`;
    });
}

function exportarCSVPosiciones() {
    let rows = document.querySelectorAll('.team-row-pos');
    if (!rows.length) { showToast('No hay datos para exportar', 'warning'); return; }
    let csv = '\uFEFFPosición,Equipo,PJ,PG,PE,PP,GF,GC,DG,PTS\n';
    rows.forEach(row => {
        let cols = row.querySelectorAll('.row-col-pos');
        let pos = cols[0]?.textContent.trim() || '';
        let nombre = cols[1]?.querySelector('.team-name-pos')?.textContent.trim() || '';
        let pj = cols[2]?.textContent.trim() || '';
        let pg = cols[3]?.textContent.trim() || '';
        let pe = cols[4]?.textContent.trim() || '';
        let pp = cols[5]?.textContent.trim() || '';
        let gf = cols[6]?.textContent.trim() || '';
        let gc = cols[7]?.textContent.trim() || '';
        let dg = cols[8]?.textContent.trim() || '';
        let pts = cols[9]?.textContent.trim() || '';
        csv += `${pos},"${nombre}",${pj},${pg},${pe},${pp},${gf},${gc},"${dg}",${pts}\n`;
    });
    let blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    let link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'posiciones.csv';
    link.click();
    showToast('CSV exportado');
}

function processTextImport() { let text = document.getElementById('textImportArea').value; if(!text.trim()){showToast('Pega el texto de resultados','warning');return;} let lines = text.split('\n'); importMatchesData = []; let container = document.getElementById('importMatchesContainer'); container.innerHTML = ''; let regex = /(.+?)\s+(\d+)\s*[-:vsVS]+\s*(\d+)\s+(.+)/i; lines.forEach(line=>{let m=line.match(regex);if(m){let local=m[1].trim().replace(/[0-9]/g,'').trim();let visitante=m[4].trim();if(local&&visitante) importMatchesData.push({local,visitante,gl:m[2],gv:m[3]});}}); if(importMatchesData.length===0){showToast('No se detectaron partidos','error');return;} importMatchesData.forEach((m,idx)=>{container.innerHTML+=`<div class="match-row-card" data-idx="${idx}"><div class="match-row-top"><strong>${escapeHtml(m.local)}</strong> ${m.gl}-${m.gv} <strong>${escapeHtml(m.visitante)}</strong></div><select class="match-fase-select-${idx}" style="margin-top:10px;padding:8px;border-radius:8px;width:100%;"><?php for($f=1;$f<=max(1,count($equipos)-1);$f++) echo "<option value='Fecha $f'>Fecha $f</option>"; ?></select></div>`;}); document.getElementById('importResults').style.display='block'; }

function validarEquiposResultados() { if(importMatchesData.length===0){showToast('Primero detecta partidos','warning');return;} let equiposUnicos=new Set(); importMatchesData.forEach(m=>{equiposUnicos.add(m.local.trim());equiposUnicos.add(m.visitante.trim());}); let container=document.getElementById('listaValidacionResultados'); container.innerHTML='<div style="text-align:center;padding:20px;"><div class="loader"></div> Validando...</div>'; openModal('modalValidacionResultados'); let promesas=[...equiposUnicos].map(e=>fetch(`?ajax=validate_team&name=${encodeURIComponent(e)}&torneo_id=${currentTorneo}`).then(r=>r.json()).then(d=>({equipo:e,data:d}))); Promise.all(promesas).then(res=>{let html=''; res.forEach(({equipo,data})=>{let val=data.validation;let exacto=val.exacto;let sugerencias=val.sugerencias||[];html+=`<div class="equipo-card-modal ${exacto?'':'invalido'}" style="margin-bottom:10px;"><div><strong>${exacto?'✅':'⚠️'} ${escapeHtml(equipo)}</strong><br><small>${exacto?'Válido':'No encontrado'}</small></div><div>${!exacto?`<select onchange="guardarCorreccionResultados(this,'${escapeHtml(equipo)}')" style="padding:8px;border-radius:8px;"><option value="">Corregir...</option>${sugerencias.map(s=>`<option value="${escapeHtml(s)}">${escapeHtml(s)}</option>`).join('')}</select>`:'✓ Correcto'}</div></div>`;}); container.innerHTML=html;}); }
function guardarCorreccionResultados(select,nombre){if(select.value) correccionesTemporalesResultados[nombre]=select.value;}
function aplicarCorreccionesResultados(){if(Object.keys(correccionesTemporalesResultados).length>0){importMatchesData=importMatchesData.map(m=>({...m,local:correccionesTemporalesResultados[m.local]||m.local,visitante:correccionesTemporalesResultados[m.visitante]||m.visitante}));let container=document.getElementById('importMatchesContainer');container.innerHTML='';importMatchesData.forEach((m,idx)=>{container.innerHTML+=`<div class="match-row-card"><strong>${escapeHtml(m.local)}</strong> ${m.gl}-${m.gv} <strong>${escapeHtml(m.visitante)}</strong><select class="match-fase-select-${idx}" style="margin-top:10px;padding:8px;border-radius:8px;width:100%;"><?php for($f=1;$f<=max(1,count($equipos)-1);$f++) echo "<option value='Fecha $f'>Fecha $f</option>"; ?></select></div>`;});showToast('Correcciones aplicadas');} closeModal('modalValidacionResultados');correccionesTemporalesResultados={};}
function saveImportedMatches(){let cards=document.querySelectorAll('#importMatchesContainer .match-row-card');if(cards.length===0)return;let matches=[];cards.forEach((card,idx)=>{let local=card.querySelector('strong:first-child')?.textContent;let visitante=card.querySelector('strong:last-child')?.textContent;let scoreText=card.innerHTML;let gl=scoreText.match(/(\d+)\s*-\s*(\d+)/)?.[1]||'0';let gv=scoreText.match(/(\d+)\s*-\s*(\d+)/)?.[2]||'0';let fase=document.querySelector(`.match-fase-select-${idx}`)?.value||'Fecha 1';matches.push({local,visitante,goles_local:gl,goles_visitante:gv,fase});});fetch(`?ajax=save_imported_matches`,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({torneo_id:currentTorneo,matches})}).then(r=>r.json()).then(data=>{showToast(data.message);if(data.success){closeModal('modalImport');loadMatches();document.getElementById('textImportArea').value='';document.getElementById('importResults').style.display='none';}});}

function processFechaImport(){let text=document.getElementById('textFechasArea').value;if(!text.trim()){showToast('Pega la programación','warning');return;}let lines=text.split('\n');importFechasData=[];let regex=/(.+?)\s*(?:vs|VS|Vs|-)\s*(.+)/i;lines.forEach(line=>{let m=line.match(regex);if(m){let local=m[1].trim().replace(/[0-9]/g,'').trim();let visitante=m[2].trim().replace(/[0-9]/g,'').trim();if(local&&visitante) importFechasData.push({local,visitante});}});if(importFechasData.length===0){showToast('No se detectaron partidos','error');return;}let container=document.getElementById('fechasMatchesContainer');container.innerHTML='';importFechasData.forEach((m,idx)=>{container.innerHTML+=`<div class="match-row-card" style="padding:10px;margin-bottom:10px;border-radius:12px;"><strong>${escapeHtml(m.local)}</strong> vs <strong>${escapeHtml(m.visitante)}</strong></div>`;});document.getElementById('fechasResults').style.display='block';}
function validarEquiposFechas(){if(importFechasData.length===0){showToast('Primero detecta partidos','warning');return;}let equiposUnicos=new Set();importFechasData.forEach(m=>{equiposUnicos.add(m.local.trim());equiposUnicos.add(m.visitante.trim());});let container=document.getElementById('listaValidacionEquipos');container.innerHTML='<div style="text-align:center;padding:20px;"><div class="loader"></div> Validando...</div>';openModal('modalValidacionEquipos');let promesas=[...equiposUnicos].map(e=>fetch(`?ajax=validate_team&name=${encodeURIComponent(e)}&torneo_id=${currentTorneo}`).then(r=>r.json()).then(d=>({equipo:e,data:d})));Promise.all(promesas).then(res=>{let html='';res.forEach(({equipo,data})=>{let val=data.validation;let exacto=val.exacto;let sugerencias=val.sugerencias||[];html+=`<div class="equipo-card-modal ${exacto?'':'invalido'}" style="margin-bottom:10px;"><div><strong>${exacto?'✅':'⚠️'} ${escapeHtml(equipo)}</strong><br><small>${exacto?'Válido':'No encontrado'}</small></div><div>${!exacto?`<select onchange="guardarCorreccionTempFechas(this,'${escapeHtml(equipo)}')" style="padding:8px;border-radius:8px;"><option value="">Corregir...</option>${sugerencias.map(s=>`<option value="${escapeHtml(s)}">${escapeHtml(s)}</option>`).join('')}</select>`:'✓ Correcto'}</div></div>`;});container.innerHTML=html;});}
function guardarCorreccionTempFechas(select,nombre){if(select.value) correccionesTemporalesFechas[nombre]=select.value;}
function aplicarCorreccionesYGuardarFechas(){if(Object.keys(correccionesTemporalesFechas).length>0){importFechasData=importFechasData.map(m=>({...m,local:correccionesTemporalesFechas[m.local]||m.local,visitante:correccionesTemporalesFechas[m.visitante]||m.visitante}));let container=document.getElementById('fechasMatchesContainer');container.innerHTML='';importFechasData.forEach((m,idx)=>{container.innerHTML+=`<div class="match-row-card"><strong>${escapeHtml(m.local)}</strong> vs <strong>${escapeHtml(m.visitante)}</strong></div>`;});showToast('Correcciones aplicadas');}closeModal('modalValidacionEquipos');saveImportedFechas();}
function saveImportedFechas(){let cards=document.querySelectorAll('#fechasMatchesContainer .match-row-card');if(cards.length===0)return;let fecha=document.getElementById('fechaProgramacion').value;let hora=document.getElementById('horaProgramacion').value;let cancha=document.getElementById('canchaProgramacion').value;let fase=document.getElementById('faseProgramacion').value;if(!fecha){showToast('Selecciona una fecha','warning');return;}let matches=[];cards.forEach(card=>{let local=card.querySelector('strong:first-child')?.textContent;let visitante=card.querySelector('strong:last-child')?.textContent;matches.push({local,visitante,fecha,hora,cancha,fase});});fetch(`?ajax=save_imported_fechas`,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({torneo_id:currentTorneo,matches})}).then(r=>r.json()).then(data=>{showToast(data.message);if(data.success){closeModal('modalImportFechas');loadMatches();document.getElementById('textFechasArea').value='';document.getElementById('fechasResults').style.display='none';}});}

function loadMatchesForEditing(){let fase=document.getElementById('editDateSelect').value;let container=document.getElementById('editMatchesContainer');if(!fase){container.innerHTML='<p>Selecciona una fecha</p>';return;}container.innerHTML='<div style="text-align:center;padding:20px;"><div class="loader"></div> Cargando...</div>';fetch(`?ajax=get_partidos&torneo_id=${currentTorneo}&jornada=${encodeURIComponent(fase)}`).then(r=>r.json()).then(data=>{if(data.success && data.partidos.length){container.innerHTML='';data.partidos.forEach(p=>{container.innerHTML+=`<div class="match-row-card" style="margin-bottom:15px;padding:15px;border-radius:20px;"><div style="font-weight:700;margin-bottom:10px;">${escapeHtml(p.equipo_local)} vs ${escapeHtml(p.equipo_visitante)}</div><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;"><div><label>Fecha</label><input type="date" class="match-date-${p.id}" value="${p.fecha_partido}" class="form-control"></div><div><label>Hora</label><input type="time" class="match-time-${p.id}" value="${p.hora_partido}" class="form-control"></div><div><label>Cancha</label><input type="text" class="match-cancha-${p.id}" value="${p.cancha||''}" class="form-control"></div><div><label>Fase</label><select class="match-fase-${p.id}" class="form-control"><?php for($f=1;$f<=max(1,count($equipos)-1);$f++) echo "<option value='Fecha $f'>Fecha $f</option>"; ?></select></div><div><button onclick="updateMatchBulk(${p.id})" class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Actualizar</button></div><div><button onclick="deleteMatchBulk(${p.id})" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Eliminar</button></div></div></div>`;let faseSelect=document.querySelector(`.match-fase-${p.id}`);if(faseSelect) faseSelect.value=p.fase;});document.getElementById('btnConfirmarCambiosMasivos').style.display='flex';}else{container.innerHTML='<p>No hay partidos</p>';}});}
function updateMatchBulk(id){let date=document.querySelector(`.match-date-${id}`).value;let time=document.querySelector(`.match-time-${id}`).value;let cancha=document.querySelector(`.match-cancha-${id}`).value;let fase=document.querySelector(`.match-fase-${id}`).value;fetch(`?ajax=update_matches_bulk`,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({torneo_id:currentTorneo,updates:[{id,date,time,stadium:cancha,fase}],deletes:[]})}).then(r=>r.json()).then(data=>{showToast(data.message);if(data.success)loadMatchesForEditing();});}
function deleteMatchBulk(id){if(!confirm('¿Eliminar partido?'))return;fetch(`?ajax=update_matches_bulk`,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({torneo_id:currentTorneo,updates:[],deletes:[id]})}).then(r=>r.json()).then(data=>{showToast(data.message);if(data.success)loadMatchesForEditing();});}
function confirmarCambiosMasivos(){showToast('Función masiva disponible');}
function openEditModal(nombre,logo){document.getElementById('edit_nombre_antiguo').value=nombre;document.getElementById('edit_nombre_actual').value=nombre;document.getElementById('edit_nombre_nuevo').value=nombre;let preview=document.getElementById('edit_logo_preview');if(logo)preview.innerHTML=`<img src="../../uploads/logos/${logo}" style="width:100%;height:100%;object-fit:cover;">`;else preview.innerHTML='<i class="fas fa-image"></i>';openModal('modalEditEquipo');}
function deleteEquipo(nombre){if(confirm(`¿Eliminar ${nombre}?`)) window.location.href=`?delete_equipo=${encodeURIComponent(nombre)}&torneo=${currentTorneo}`;}

document.querySelectorAll('.modal').forEach(modal=>{modal.addEventListener('click',function(e){if(e.target===this)closeModal(this.id);});});
document.addEventListener('keydown',function(e){if(e.key==='Escape')document.querySelectorAll('.modal.active').forEach(m=>closeModal(m.id));});
if(currentTorneo) loadMatches();
</script>
</body>
</html>