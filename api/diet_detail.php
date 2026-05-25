<?php
header('Content-Type: application/json; charset=utf-8');
session_start();
require_once '../config/config.php';
$pdo = getDBConnection();

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT da.*, u.nombre as player_nombre, u.apellido as player_apellido,
           dt.nombre as template_nombre, dt.tipo as tipo_dieta, dt.calorias_objetivo,
           DATEDIFF(da.fecha_fin, CURDATE()) as dias_restantes,
           (da.peso_inicial - da.peso_actual) as diferencia_peso
    FROM diet_assignments da
    JOIN users u ON da.player_id = u.id
    JOIN diet_templates dt ON da.template_id = dt.id
    WHERE da.id = ?
");
$stmt->execute([$id]);
$da = $stmt->fetch();

if (!$da) {
    echo json_encode(['success' => false, 'error' => 'Dieta no encontrada']);
    exit;
}

$cats = [
    'fuerza' => ['icon' => 'fa-dumbbell', 'color' => '#3182ce', 'label' => 'Fuerza'],
    'potencia' => ['icon' => 'fa-bolt', 'color' => '#dd6b20', 'label' => 'Potencia'],
    'bajar_peso' => ['icon' => 'fa-fire', 'color' => '#e53e3e', 'label' => 'Bajar Peso']
];
$cat = $cats[$da['tipo_dieta']] ?? ['icon' => 'fa-clipboard', 'color' => '#718096', 'label' => 'Otro'];
$progress = min(100, max(0, (($da['dias_totales'] - $da['dias_restantes']) / $da['dias_totales']) * 100));

$html = '
<div class="detail-section">
    <div class="detail-title"><i class="fas fa-user"></i> Información del Jugador</div>
    <div class="detail-row"><span class="detail-label">Nombre</span><span class="detail-value">' . htmlspecialchars($da['player_nombre'] . ' ' . $da['player_apellido']) . '</span></div>
    <div class="detail-row"><span class="detail-label">Estado</span><span class="detail-value" style="color:' . ($da['estado'] === 'activa' ? 'var(--success)' : 'var(--warning)') . '">' . ucfirst($da['estado']) . '</span></div>
</div>

<div class="detail-section">
    <div class="detail-title"><i class="fas fa-clipboard-list"></i> Información de la Dieta</div>
    <div class="detail-row"><span class="detail-label">Tipo</span><span class="detail-value"><i class="fas ' . $cat['icon'] . '" style="color:' . $cat['color'] . '"></i> ' . $cat['label'] . '</span></div>
    <div class="detail-row"><span class="detail-label">Plantilla</span><span class="detail-value">' . htmlspecialchars($da['template_nombre']) . '</span></div>
    <div class="detail-row"><span class="detail-label">Duración</span><span class="detail-value">' . $da['dias_totales'] . ' días</span></div>
    <div class="detail-row"><span class="detail-label">Inicio</span><span class="detail-value">' . date('d/m/Y', strtotime($da['fecha_inicio'])) . '</span></div>
    <div class="detail-row"><span class="detail-label">Fin</span><span class="detail-value">' . date('d/m/Y', strtotime($da['fecha_fin'])) . '</span></div>
    <div class="detail-row"><span class="detail-label">Día actual</span><span class="detail-value">' . ($da['dias_totales'] - $da['dias_restantes']) . ' de ' . $da['dias_totales'] . '</span></div>
</div>

<div class="detail-section">
    <div class="detail-title"><i class="fas fa-chart-line"></i> Progreso</div>
    <div class="detail-row"><span class="detail-label">Progreso</span><span class="detail-value">' . round($progress) . '%</span></div>
    <div style="height:8px;background:var(--border);border-radius:4px;overflow:hidden;margin:10px 0;">
        <div style="height:100%;width:' . $progress . '%;background:var(--success);border-radius:4px;"></div>
    </div>
    <div class="detail-row"><span class="detail-label">Peso inicial</span><span class="detail-value">' . number_format($da['peso_inicial'], 1) . ' kg</span></div>
    <div class="detail-row"><span class="detail-label">Peso actual</span><span class="detail-value">' . number_format($da['peso_actual'], 1) . ' kg</span></div>
    <div class="detail-row"><span class="detail-label">Variación</span><span class="detail-value" style="color:' . ($da['diferencia_peso'] > 0 ? 'var(--danger)' : 'var(--success)') . '">' . ($da['diferencia_peso'] > 0 ? '+' : '') . number_format($da['diferencia_peso'], 1) . ' kg</span></div>
    <div class="detail-row"><span class="detail-label">Días restantes</span><span class="detail-value">' . $da['dias_restantes'] . '</span></div>
</div>

<div class="pdf-actions">
    <a href="../pdf/dieta.php?id=' . $id . '" class="btn-pdf-lg" target="_blank"><i class="fas fa-file-pdf"></i> Descargar Dieta (PDF)</a>
    <a href="../pdf/progreso.php?id=' . $id . '" class="btn-pdf-lg" target="_blank" style="background:var(--success);"><i class="fas fa-file-pdf"></i> Descargar Progreso (PDF)</a>
</div>';

echo json_encode(['success' => true, 'title' => 'Detalle de Dieta', 'html' => $html]);
?>