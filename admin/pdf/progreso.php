<?php
require_once '../vendor/tcpdf/tcpdf.php';
require_once '../config/config.php';
$pdo = getDBConnection();

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT da.*, u.nombre as player_nombre, u.apellido as player_apellido,
           dt.nombre as template_nombre, dt.tipo as tipo_dieta,
           DATEDIFF(CURDATE(), da.fecha_inicio) as dias_transcurridos
    FROM diet_assignments da
    JOIN users u ON da.player_id = u.id
    JOIN diet_templates dt ON da.template_id = dt.id
    WHERE da.id = ?
");
$stmt->execute([$id]);
$da = $stmt->fetch();

if (!$da) die('Dieta no encontrada');

// Peso tracking
$stmt = $pdo->prepare("SELECT fecha, peso_kg FROM weight_tracking WHERE player_id = ? ORDER BY fecha ASC");
$stmt->execute([$da['player_id']]);
$pesos = $stmt->fetchAll();

$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
$pdf->SetCreator('La Guardia FC');
$pdf->SetAuthor('La Guardia FC');
$pdf->SetTitle('Progreso - ' . $da['player_nombre']);
$pdf->SetMargins(15, 15, 15);

// Logo
$logo = '../uploads/clubs/logo.jpg';
if (file_exists($logo)) {
    $pdf->Image($logo, 15, 10, 30, 30, 'JPG');
}
$pdf->SetXY(50, 15);
$pdf->SetFont('helvetica', 'B', 18);
$pdf->SetTextColor(30, 60, 114);
$pdf->Cell(0, 10, 'LA GUARDIA FC', 0, 1);
$pdf->SetFont('helvetica', '', 10);
$pdf->SetTextColor(100, 100, 100);
$pdf->Cell(0, 5, 'Reporte de Progreso', 0, 1);
$pdf->Ln(10);

// Titulo
$pdf->SetFont('helvetica', 'B', 16);
$pdf->SetTextColor(30, 60, 114);
$pdf->Cell(0, 10, 'REPORTE DE PROGRESO', 0, 1, 'C');$pdf->SetFont('helvetica', '', 12);
$pdf->Cell(0, 8, $da['player_nombre'] . ' ' . $da['player_apellido'], 0, 1, 'C');
$pdf->Ln(5);

// Stats
$pdf->SetFont('helvetica', '', 11);
$pdf->SetTextColor(50, 50, 50);
$stats = [
    ['Dieta', $da['template_nombre']],
    ['Tipo', ucfirst($da['tipo_dieta'])],
    ['Dias transcurridos', $da['dias_transcurridos'] . ' de ' . $da['dias_totales']],
    ['Peso inicial', number_format($da['peso_inicial'], 1) . ' kg'],
    ['Peso actual', number_format($da['peso_actual'], 1) . ' kg'],
    ['Variacion', ($da['peso_inicial'] - $da['peso_actual'] > 0 ? '-' : '+') . number_format(abs($da['peso_inicial'] - $da['peso_actual']), 1) . ' kg']
];

foreach ($stats as $row) {
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell(50, 6, $row[0] . ':', 0, 0);
    $pdf->SetFont('helvetica', '', 11);
    $pdf->Cell(0, 6, $row[1], 0, 1);
}

// Peso chart (simple table)
$pdf->Ln(10);
$pdf->SetFont('helvetica', 'B', 14);
$pdf->SetTextColor(30, 60, 114);
$pdf->Cell(0, 8, 'REGISTRO DE PESO', 0, 1);

if (!empty($pesos)) {
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFillColor(30, 60, 114);
    $pdf->Cell(50, 7, 'Fecha', 1, 0, 'C', true);
    $pdf->Cell(40, 7, 'Peso (kg)', 1, 0, 'C', true);
    $pdf->Cell(0, 7, 'Variacion', 1, 1, 'C', true);
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(50, 50, 50);
    $prevPeso = null;
    foreach ($pesos as $p) {
        $var = $prevPeso !== null ? ($p['peso_kg'] - $prevPeso > 0 ? '+' : '') . number_format($p['peso_kg'] - $prevPeso, 1) : '-';
        $pdf->Cell(50, 6, date('d/m/Y', strtotime($p['fecha'])), 1, 0, 'C');
        $pdf->Cell(40, 6, number_format($p['peso_kg'], 1), 1, 0, 'C');
        $pdf->Cell(0, 6, $var . ' kg', 1, 1, 'C');
        $prevPeso = $p['peso_kg'];
    }
}

$pdf->Ln(10);$pdf->SetFont('helvetica', '', 9);
$pdf->SetTextColor(150, 150, 150);
$pdf->Cell(0, 5, 'Generado el ' . date('d/m/Y H:i') . ' | La Guardia FC', 0, 1, 'C');

$pdf->Output('progreso_' . $da['player_nombre'] . '_' . date('Y-m-d') . '.pdf', 'I');
?>