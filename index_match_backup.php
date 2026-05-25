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
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>La Guardia FC - Gestión de Torneos</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Roboto, system-ui, sans-serif; }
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

.sidebar { width: 280px; background: var(--card); border-right: 1px solid var(--border); position: fixed; top: 0; left: 0; height: 100vh; overflow-y: auto; z-index: 1000; transition: transform 0.3s; }
.brand { padding: 25px 20px; text-align: center; border-bottom: 2px solid var(--border); background: linear-gradient(135deg, var(--primary), var(--primary-dark)); margin: 15px; border-radius: 24px; }
.brand i { font-size: 42px; color: white; }
.brand h2 { color: white; margin-top: 8px; font-size: 20px; }
.nav-menu { list-style: none; padding: 15px; }
.nav-item { margin-bottom: 8px; }
.nav-link { display: flex; align-items: center; justify-content: space-between; padding: 12px 16px; color: var(--text-light); text-decoration: none; border-radius: 14px; font-weight: 500; transition: all 0.3s; }
.nav-link:hover, .nav-link.active { background: linear-gradient(135deg, var(--primary), var(--primary-light)); color: white; }
.nav-link i { width: 24px; margin-right: 12px; }
.submenu { max-height: 0; overflow: hidden; padding-left: 52px; transition: max-height 0.3s ease; }
.submenu.show { max-height: 300px; }
.submenu a { display: block; padding: 10px 15px; color: var(--text-light); text-decoration: none; border-radius: 12px; margin: 4px 0; }
.submenu a:hover { background: var(--border); color: var(--primary); }

.main-content { margin-left: 280px; padding: 25px; max-width: calc(100% - 280px); transition: margin 0.3s; }

.top-bar { background: rgba(255,255,255,0.8); backdrop-filter: blur(10px); padding: 15px 25px; border-radius: 28px; margin-bottom: 25px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px; border: 1px solid var(--border); }
.dark-mode .top-bar { background: rgba(30,41,59,0.8); }
.club-badge { display: flex; align-items: center; gap: 15px; background: linear-gradient(135deg, var(--primary), var(--primary-dark)); padding: 10px 25px; border-radius: 60px; }
.club-badge i { font-size: 28px; color: white; }
.club-badge h1 { color: white; font-size: 18px; }

.btn { padding: 10px 22px; border: none; border-radius: 40px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
.btn-primary { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; box-shadow: var(--shadow); }
.btn-primary:hover { transform: translateY(-2px); box-shadow: var(--shadow-lg); }
.btn-success { background: linear-gradient(135deg, #10b981, #059669); color: white; }
.btn-warning { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; }
.btn-danger { background: linear-gradient(135deg, #ef4444, #dc2626); color: white; }
.btn-outline { background: transparent; border: 2px solid var(--border); color: var(--text); }
.btn-outline:hover { background: var(--primary); color: white; border-color: var(--primary); }
.btn-sm { padding: 6px 12px; font-size: 11px; }

/* Stats cards - en móvil 4 columnas horizontales */
.stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 25px; }
.stat-card { background: var(--card); border-radius: 20px; padding: 15px 10px; text-align: center; transition: all 0.3s; border: 1px solid var(--border); }
.stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-xl); }
.stat-card i { font-size: 32px; background: linear-gradient(135deg, var(--primary), var(--secondary)); -webkit-background-clip: text; background-clip: text; color: transparent; margin-bottom: 5px; }
.stat-card h3 { font-size: 24px; font-weight: 800; color: var(--primary); }
.stat-card p { color: var(--text-light); font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
@media (max-width: 576px) {
    .stats-grid { gap: 8px; }
    .stat-card { padding: 8px 5px; border-radius: 16px; }
    .stat-card i { font-size: 22px; }
    .stat-card h3 { font-size: 18px; }
    .stat-card p { font-size: 8px; }
}

.smart-tabs { display: flex; gap: 10px; margin-bottom: 25px; background: var(--card); padding: 8px; border-radius: 60px; border: 1px solid var(--border); }
.smart-tab { padding: 12px 28px; background: transparent; border: none; cursor: pointer; color: var(--text-light); font-weight: 600; border-radius: 50px; transition: all 0.3s; }
.smart-tab.active { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; box-shadow: var(--shadow); }

.jornadas-scroll { display: flex; gap: 8px; overflow-x: auto; padding: 10px 5px 20px; scrollbar-width: thin; }
.jornada-btn { flex-shrink: 0; padding: 8px 16px; background: var(--card); border: 2px solid var(--border); border-radius: 40px; cursor: pointer; font-weight: 600; font-size: 13px; transition: all 0.3s; white-space: nowrap; }
.jornada-btn.active { background: var(--primary); color: white; border-color: var(--primary); }
@media (max-width: 576px) { .jornada-btn { padding: 6px 12px; font-size: 11px; } }

.teams-grid-new { display: grid; grid-template-columns: repeat(auto-fill, minmax(100px, 1fr)); gap: 15px; margin-bottom: 30px; }
@media (min-width: 768px) { .teams-grid-new { grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); } }
@media (min-width: 1200px) { .teams-grid-new { grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); } }
.team-circle-btn { display: flex; flex-direction: column; align-items: center; background: var(--card); border: 2px solid var(--border); border-radius: 20px; padding: 12px 8px; cursor: pointer; transition: all 0.3s; }
.team-circle-btn:hover { transform: translateY(-5px); border-color: var(--primary); box-shadow: var(--shadow-lg); }
.team-circle-btn.active { border-color: var(--primary); background: linear-gradient(135deg, rgba(59,130,246,0.1), rgba(139,92,246,0.1)); }
.team-logo-circle { width: 55px; height: 55px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), var(--secondary)); display: flex; align-items: center; justify-content: center; color: white; font-size: 22px; font-weight: 800; margin-bottom: 8px; overflow: hidden; }
.team-logo-circle img { width: 100%; height: 100%; object-fit: cover; }
.team-name-short { font-size: 11px; font-weight: 700; text-align: center; max-width: 100px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.team-stats-mini { font-size: 9px; color: var(--text-light); margin-top: 4px; display: flex; gap: 6px; justify-content: center; }
.team-stats-mini span { background: var(--border); padding: 2px 6px; border-radius: 30px; }

.filters-bar { background: var(--card); padding: 20px; border-radius: 28px; margin-bottom: 25px; display: flex; gap: 15px; flex-wrap: wrap; border: 1px solid var(--border); }
.search-box { flex: 2; min-width: 200px; position: relative; }
.search-box input { width: 100%; padding: 12px 45px 12px 18px; border: 2px solid var(--border); border-radius: 60px; background: var(--card); font-size: 14px; transition: all 0.3s; }
.search-box input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(59,130,246,0.2); }
.search-box i { position: absolute; right: 18px; top: 50%; transform: translateY(-50%); color: var(--text-light); }

.m-container { background: var(--card); border-radius: 28px; overflow: hidden; border: 1px solid var(--border); }
.m-date-header { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; padding: 12px 20px; font-weight: 700; font-size: 15px; }
.m-row { display: flex; align-items: center; justify-content: space-between; padding: 12px 20px; border-bottom: 1px solid var(--border); transition: all 0.3s; flex-wrap: wrap; gap: 10px; }
.m-row:hover { background: var(--border); transform: translateX(5px); }
.m-info { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
.m-time { background: var(--border); padding: 4px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; }
.m-teams { font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.m-score-box { background: var(--border); padding: 4px 16px; border-radius: 40px; font-weight: 800; font-size: 16px; min-width: 80px; text-align: center; }
.m-actions { display: flex; gap: 6px; }
.m-btn { width: 34px; height: 34px; border: none; background: var(--border); border-radius: 12px; cursor: pointer; transition: all 0.3s; color: var(--text); }
.m-btn:hover { background: var(--primary); color: white; transform: translateY(-2px); }

.semaforo { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 30px; font-size: 11px; font-weight: 700; }
.semaforo.rojo { background: #fee2e2; color: #dc2626; }
.semaforo.verde { background: #dcfce7; color: #16a34a; }
.semaforo.amarillo { background: #fef3c7; color: #d97706; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); z-index: 2000; align-items: center; justify-content: center; }
.modal.active { display: flex; animation: modalFadeIn 0.3s ease; }
@keyframes modalFadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
.modal-content { background: var(--card); width: 90%; max-width: 750px; border-radius: 40px; max-height: 85vh; overflow-y: auto; box-shadow: var(--shadow-xl); border: 1px solid var(--border); }
@media (min-width: 768px) { .modal-content { max-width: 700px; } }
.modal-header { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); padding: 20px 25px; border-radius: 40px 40px 0 0; display: flex; justify-content: space-between; align-items: center; }
.modal-header h2 { color: white; font-size: 20px; margin: 0; }
.modal-close { background: rgba(255,255,255,0.2); border: none; width: 36px; height: 36px; border-radius: 50%; color: white; font-size: 20px; cursor: pointer; transition: all 0.3s; }
.modal-close:hover { background: rgba(255,255,255,0.4); transform: rotate(90deg); }
.modal-body { padding: 25px; }
.modal-footer { padding: 20px 25px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px; }

.form-group { margin-bottom: 20px; }
.form-group label { display: block; font-size: 12px; font-weight: 700; margin-bottom: 8px; color: var(--text-light); text-transform: uppercase; letter-spacing: 0.5px; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 14px 16px; border: 2px solid var(--border); border-radius: 20px; background: var(--card); font-size: 14px; transition: all 0.3s; }
.form-group input:focus, .form-group select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(59,130,246,0.2); }

.equipos-list-modal { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; max-height: 400px; overflow-y: auto; margin-top: 15px; }
.equipo-card-modal { background: var(--border); border-radius: 20px; padding: 12px 16px; display: flex; align-items: center; justify-content: space-between; transition: all 0.3s; }
.equipo-card-modal:hover { transform: translateX(5px); background: var(--primary); color: white; }
.equipo-info-modal { display: flex; align-items: center; gap: 12px; }
.equipo-logo-modal { width: 45px; height: 45px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), var(--secondary)); display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; overflow: hidden; }
.equipo-logo-modal img { width: 100%; height: 100%; object-fit: cover; }

.match-edit-teams { display: flex; justify-content: space-between; align-items: center; gap: 20px; background: var(--border); padding: 25px; border-radius: 30px; margin-bottom: 25px; flex-wrap: wrap; }
.match-edit-team { text-align: center; flex: 1; }
.match-edit-logo { width: 100px; height: 100px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), var(--secondary)); display: flex; align-items: center; justify-content: center; color: white; font-size: 36px; font-weight: 800; margin: 0 auto 12px; overflow: hidden; }
.match-edit-logo img { width: 100%; height: 100%; object-fit: cover; }
.match-edit-vs { font-size: 28px; font-weight: 800; color: var(--primary); }

.toast-container { position: fixed; top: 20px; right: 20px; z-index: 9999; }
.toast { background: var(--card); padding: 12px 18px; border-radius: 20px; margin-bottom: 10px; box-shadow: var(--shadow-xl); display: flex; align-items: center; gap: 10px; border-left: 4px solid; animation: slideIn 0.3s; font-size: 14px; }
.toast.success { border-left-color: #10b981; }
.toast.error { border-left-color: #ef4444; }
@keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

/* Botones flotantes - siempre visibles */
.float-clear-btn, .dark-mode-toggle { position: fixed; width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; z-index: 1500; transition: all 0.3s; box-shadow: var(--shadow-lg); }
.float-clear-btn { bottom: 20px; left: 20px; background: linear-gradient(135deg, #3b82f6, #2563eb); border: none; color: white; }
.float-clear-btn:hover { transform: scale(1.1) rotate(15deg); background: linear-gradient(135deg, #2563eb, #1d4ed8); }
.dark-mode-toggle { bottom: 80px; left: 20px; background: var(--primary); border: none; color: white; font-size: 22px; }
.dark-mode-toggle:hover { transform: scale(1.1); }
@media (max-width: 768px) { .float-clear-btn, .dark-mode-toggle { width: 45px; height: 45px; } .dark-mode-toggle { bottom: 75px; } }

.skeleton { background: linear-gradient(90deg, var(--border) 25%, var(--card) 50%, var(--border) 75%); background-size: 200% 100%; animation: loading 1.5s infinite; border-radius: 12px; }
@keyframes loading { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }

[data-tooltip] { position: relative; }
[data-tooltip]:before { content: attr(data-tooltip); position: absolute; bottom: 100%; left: 50%; transform: translateX(-50%); background: var(--primary); color: white; padding: 4px 10px; border-radius: 8px; font-size: 10px; white-space: nowrap; opacity: 0; pointer-events: none; transition: opacity 0.2s; margin-bottom: 8px; z-index: 100; }
[data-tooltip]:hover:before { opacity: 1; }

@media (max-width: 992px) { .stats-grid { grid-template-columns: repeat(4, 1fr); } } /* ya está */
@media (max-width: 768px) { 
.sidebar { transform: translateX(-100%); position: fixed; }
.sidebar.open { transform: translateX(0); }
.main-content { margin-left: 0; max-width: 100%; padding: 15px; }
.m-row { flex-direction: column; align-items: flex-start; }
.m-actions { width: 100%; justify-content: flex-end; }
.match-edit-teams { flex-direction: column; }
.modal-content { width: 95%; }
}
@media (max-width: 576px) { 
.stats-grid { gap: 8px; }
.stat-card { padding: 8px 5px; border-radius: 16px; }
.stat-card i { font-size: 22px; }
.stat-card h3 { font-size: 18px; }
.stat-card p { font-size: 8px; }
.smart-tabs { flex-wrap: wrap; justify-content: center; }
.smart-tab { padding: 8px 16px; font-size: 12px; }
.teams-grid-new { grid-template-columns: repeat(auto-fill, minmax(85px, 1fr)); gap: 10px; }
.team-logo-circle { width: 45px; height: 45px; font-size: 18px; }
}
</style>
</head>
<body>
<button class="dark-mode-toggle" onclick="toggleDarkMode()" data-tooltip="Modo oscuro"><i class="fas fa-moon"></i></button>
<button class="float-clear-btn" onclick="limpiarSeleccionCompleta()" data-tooltip="Limpiar filtros"><i class="fas fa-broom"></i></button>
<div class="toast-container" id="toastContainer"></div>
<aside class="sidebar" id="sidebar">
<div class="brand"><i class="fas fa-futbol"></i><h2>La Guardia FC</h2></div>
<ul class="nav-menu">
<li class="nav-item"><a href="../../admin/index.php" class="nav-link"><i class="fas fa-home"></i> Dashboard</a></li>
<li class="nav-item"><a href="javascript:void(0)" class="nav-link active" onclick="toggleSubmenu(this)"><i class="fas fa-futbol"></i> Partidos <i class="fas fa-chevron-down"></i></a>
<div class="submenu show"><a href="index.php" class="active">Calendario</a><a href="/torneo/tabla_posiciones.php">Posiciones</a><a href="crear.php">Crear Partido</a><a href="eventos.php">Eventos en Vivo</a><a href="alineaciones.php">Alineaciones</a></div></li>
<li class="nav-item"><a href="#" class="nav-link"><i class="fas fa-users"></i> Jugadores</a></li>
<li class="nav-item"><a href="#" class="nav-link"><i class="fas fa-trophy"></i> Torneos</a></li>
</ul>
</aside>
<div class="main-content">
<div class="top-bar">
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
<button class="btn btn-secondary" onclick="abrirPosiciones()" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed); color: white;"><i class="fas fa-table"></i> Posiciones</button>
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
<div class="teams-grid-new"><div class="team-circle-btn" onclick="filterByTeam('')"><div class="team-logo-circle"><i class="fas fa-list"></i></div><span>TODOS</span><div class="team-stats-mini"><span>Clear</span></div></div><?php foreach($equipos_data as $eq): $nombre=$eq['nombre_externo']; $logo=$eq['logo']; $pj=count(array_filter($partidos,function($p)use($nombre){return ($p['equipo_local']===$nombre||$p['equipo_visitante']===$nombre)&&$p['estado']==='finalizado';})); $pts=0; foreach($posiciones as $pos) if($pos['nombre']==$nombre) {$pts=$pos['pts'];break;}?><div class="team-circle-btn" onclick="filterByTeam('<?php echo addslashes($nombre); ?>')"><div class="team-logo-circle"><?php if($logo&&file_exists($upload_dir.$logo)):?><img src="../../uploads/logos/<?php echo htmlspecialchars($logo); ?>"><?php else:?><?php echo strtoupper(substr($nombre,0,1));?><?php endif;?></div><span class="team-name-short"><?php echo htmlspecialchars(strlen($nombre)>13?substr($nombre,0,10).'...':$nombre);?></span><div class="team-stats-mini"><span><?php echo $pj;?> PJ</span><span><?php echo $pts;?> PTS</span></div></div><?php endforeach;?></div>
<div id="tab-partidos" class="tab-content active"><div class="filters-bar"><div class="search-box"><input type="text" id="searchInput" placeholder="Buscar equipo, fecha..." onkeyup="searchMatches()"><i class="fas fa-search"></i></div><select id="filterEstado" onchange="applyFilters()" class="btn-outline" style="padding: 10px 18px; border-radius: 50px;"><option value="todos">Todos</option><option value="programado">Programados</option><option value="en_juego">En Juego</option><option value="finalizado">Finalizados</option></select></div><div class="m-container"><div class="matches-list" id="matchesList"></div></div></div>
<?php else: ?><div style="text-align:center;padding:80px;"><i class="fas fa-trophy" style="font-size:80px;opacity:0.3;"></i><h2>Selecciona un torneo</h2></div><?php endif; ?>
</div>

<!-- MODALES -->
<div id="modalPosiciones" class="modal"><div class="modal-content" style="max-width: 900px;"><div class="modal-header"><h2>Tabla de Posiciones</h2><button class="modal-close" onclick="closeModal('modalPosiciones')">&times;</button></div><div class="modal-body"><?php if(empty($posiciones)) echo '<p>Sin datos</p>'; else { ?><table class="tabla-posiciones" style="width:100%; border-collapse: collapse;"><thead><tr style="background:var(--primary); color:white;">th>#</th><th>Equipo</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>GF</th><th>GC</th><th>DG</th><th>PTS</th></tr></thead><tbody><?php $pos=1; foreach($posiciones as $eq){ echo "<tr><td>{$pos}</td><td>{$eq['nombre']}</td><td>{$eq['pj']}</td><td>{$eq['pg']}</td><td>{$eq['pe']}</td><td>{$eq['pp']}</td><td>{$eq['gf']}</td><td>{$eq['gc']}</td><td>{$eq['dg']}</td><td><strong>{$eq['pts']}</strong></td></tr>"; $pos++; } ?></tbody></table><?php } ?></div></div></div>

<div id="modalEquipos" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-users"></i> Gestión de Equipos</h2><button class="modal-close" onclick="closeModal('modalEquipos')">&times;</button></div><div class="modal-body"><input type="text" id="searchEquiposInteligente" class="form-group" placeholder="🔍 Buscar equipo..." onkeyup="filtrarEquiposModal()" style="width:100%;padding:12px;border-radius:50px;margin-bottom:15px;"><div id="equiposListContainer" class="equipos-list-modal"><?php foreach($equipos_data as $eq):?><div class="equipo-card-modal" data-nombre="<?php echo strtolower(htmlspecialchars($eq['nombre_externo']));?>"><div class="equipo-info-modal"><div class="equipo-logo-modal"><?php if($eq['logo']&&file_exists($upload_dir.$eq['logo'])):?><img src="../../uploads/logos/<?php echo htmlspecialchars($eq['logo']);?>"><?php else:?><?php echo strtoupper(substr($eq['nombre_externo'],0,1));?><?php endif;?></div><span><?php echo htmlspecialchars($eq['nombre_externo']);?></span></div><div><button class="btn btn-primary btn-sm" onclick="openEditModal('<?php echo addslashes($eq['nombre_externo']);?>','<?php echo $eq['logo']??'';?>')" style="padding:6px 12px;margin-right:5px;"><i class="fas fa-edit"></i></button><button class="btn btn-danger btn-sm" onclick="deleteEquipo('<?php echo addslashes($eq['nombre_externo']);?>')" style="padding:6px 12px;"><i class="fas fa-trash"></i></button></div></div><?php endforeach;?></div></div><div class="modal-footer"><form method="POST" enctype="multipart/form-data" style="display:flex;gap:10px;width:100%;flex-wrap:wrap;"><input type="hidden" name="action" value="add_equipo"><input type="hidden" name="torneo_id" value="<?php echo $torneo_id;?>"><input type="text" name="nombre_equipo" placeholder="Nuevo equipo" required style="flex:2;padding:12px;border-radius:50px;border:2px solid var(--border);background:var(--card);"><input type="file" name="logo" accept="image/*" style="flex:1;"><button type="submit" class="btn btn-success"><i class="fas fa-plus"></i> Añadir</button></form><button class="btn btn-outline" onclick="closeModal('modalEquipos')">Cerrar</button></div></div></div>

<div id="modalEditMatch" class="modal"><div class="modal-content"><div class="modal-header"><h2><i class="fas fa-edit"></i> Editar Partido</h2><button class="modal-close" onclick="closeModal('modalEditMatch')">&times;</button></div><form onsubmit="saveMatchEdit(event)"><input type="hidden" name="match_id" id="edit_match_id"><div class="modal-body"><div class="match-edit-teams"><div class="match-edit-team"><div class="match-edit-logo" id="edit_logo_local"><i class="fas fa-shield-alt"></i></div><div class="match-edit-team-name" id="edit_team_local">Local</div></div><div class="match-edit-vs">VS</div><div class="match-edit-team"><div class="match-edit-logo" id="edit_logo_visitante"><i class="fas fa-shield-alt"></i></div><div class="match-edit-team-name" id="edit_team_visitante">Visitante</div></div></div><div class="form-group"><label>Fecha del Partido</label><input type="date" name="new_date" id="edit_match_date" required></div><div class="form-group"><label>Hora</label><input type="time" name="new_time" id="edit_match_time" required></div><div class="form-group"><label>Fecha Programación</label><select name="new_jornada" id="edit_match_jornada" required class="form-control"></select></div><div class="form-group"><label>Estadio / Cancha</label><input type="text" name="new_cancha" id="edit_match_cancha" placeholder="Ej: Estadio Municipal"></div></div><div class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('modalEditMatch')">Cancelar</button><button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar Cambios</button></div></form></div></div>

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
function toggleSubmenu(el) { el.nextElementSibling.classList.toggle('show'); }
function switchTab(tab) { document.querySelectorAll('.smart-tab').forEach(t => t.classList.remove('active')); event.currentTarget.classList.add('active'); }
function abrirPosiciones() { openModal('modalPosiciones'); }
function filterByJornada(jornada) { 
    currentJornada = jornada; 
    document.querySelectorAll('.jornada-btn').forEach(b => b.classList.remove('active')); 
    if (event && event.currentTarget) event.currentTarget.classList.add('active');
    loadMatches(); 
}
function filterByTeam(equipo) { currentEquipo = equipo; document.querySelectorAll('.team-circle-btn').forEach(btn => btn.classList.remove('active')); if (equipo && event && event.currentTarget) event.currentTarget.classList.add('active'); loadMatches(); }
function applyFilters() { currentEstado = document.getElementById('filterEstado').value; loadMatches(); }
function searchMatches() { currentBusqueda = document.getElementById('searchInput').value; loadMatches(); }
function openModal(id) { document.getElementById(id).classList.add('active'); document.body.style.overflow = 'hidden'; }
function closeModal(id) { document.getElementById(id).classList.remove('active'); document.body.style.overflow = ''; }
function escapeHtml(text) { return String(text).replace(/[&<>"']/g, function(m) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]; }); }
function limpiarSeleccionCompleta() { 
    currentEquipo = ''; currentJornada = 'todas'; currentEstado = 'todos'; currentBusqueda = '';
    document.getElementById('filterEstado').value = 'todos'; document.getElementById('searchInput').value = '';
    document.querySelectorAll('.jornada-btn').forEach(b => b.classList.remove('active'));
    const primerBtn = document.querySelector('.jornada-btn:first-child');
    if (primerBtn) primerBtn.classList.add('active');
    document.querySelectorAll('.team-circle-btn').forEach(btn => btn.classList.remove('active'));
    loadMatches(); 
    showToast('Filtros limpiados'); 
}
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
    if (partidos.length === 0) { container.innerHTML = '<div style="text-align:center;padding:50px;">No hay partidos</div>'; return; }
    let grouped = {}; partidos.forEach(p => { if (!grouped[p.fecha_partido]) grouped[p.fecha_partido] = []; grouped[p.fecha_partido].push(p); });
    let html = '';
    Object.keys(grouped).sort().forEach(fecha => {
        let fechaObj = new Date(fecha + 'T00:00:00');
        html += `<div class="m-date-header"><i class="fas fa-calendar"></i> ${fechaObj.toLocaleDateString('es-ES', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}</div>`;
        grouped[fecha].forEach(p => {
            let tieneResultado = p.resultado_local !== null && p.resultado_visitante !== null;
            let semaforo = isPartidoAtrasado(p.fecha_partido, p.hora_partido, p.estado, tieneResultado);
            let semaforoHtml = '';
            if (semaforo === 'rojo') semaforoHtml = '<span class="semaforo rojo"><i class="fas fa-exclamation-triangle"></i> Pendiente!</span>';
            else if (semaforo === 'verde') semaforoHtml = '<span class="semaforo verde"><i class="fas fa-check-circle"></i> Finalizado</span>';
            else if (semaforo === 'amarillo') semaforoHtml = '<span class="semaforo amarillo"><i class="fas fa-clock"></i> Próximo</span>';
            let resultadoDisplay = (p.resultado_local !== null && p.resultado_visitante !== null) ? `${p.resultado_local} - ${p.resultado_visitante}` : '—';
            html += `<div class="m-row"><div class="m-info"><div class="m-time">${p.hora_partido.substr(0,5)}</div><div class="m-teams"><span>${escapeHtml(p.equipo_local)}</span><span class="m-vs">vs</span><span>${escapeHtml(p.equipo_visitante)}</span></div></div><div class="m-score-box">${resultadoDisplay}</div>${semaforoHtml}<div class="m-actions"><button class="m-btn" onclick="openEditMatchModal(${p.id},'${escapeHtml(p.equipo_local)}','${escapeHtml(p.equipo_visitante)}')"><i class="fas fa-edit"></i></button><button class="m-btn" onclick="openMatchDetailsModal(${p.id})"><i class="fas fa-clipboard-list"></i></button></div></div>`;
        });
    });
    container.innerHTML = html;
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

function openMatchDetailsModal(id){ fetch(`?ajax=get_match_details&id=${id}`).then(r=>r.json()).then(data=>{if(data.success){document.getElementById('details_match_id').value=id;document.getElementById('score_local').value=data.resultado.local||0;document.getElementById('score_visitante').value=data.resultado.visitante||0;document.getElementById('match_estado').value=data.estado||'programado';openModal('modalMatchDetails');}}); }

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