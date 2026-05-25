<?php
// admin/pdf/progreso_general.php
error_reporting(E_ALL);
ini_set('display_errors', 0);
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/BasePDF.php';
require_once dirname(__DIR__) . '/../config/config.php';

try {
    $pdo = getDBConnection();
    $pdf = new BasePDF();
    $pdf->SetTitle('Progreso General de Jugadores');
    $pdf->AddPage();

    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 8, 'SEGUIMIENTO DE PROGRESO', 0, 1, 'C');
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, 'Evolucion de peso y cumplimiento durante el periodo activo', 0, 1, 'C');
    $pdf->Ln(4);

    $stmt = $pdo->query("SELECT u.nombre, u.apellido, da.peso_inicial, da.peso_actual, (da.peso_inicial-da.peso_actual) as diferencia, da.fecha_inicio FROM diet_assignments da JOIN users u ON da.player_id=u.id WHERE da.estado='activa' ORDER BY u.apellido");
    $progreso = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if(empty($progreso)) {
        $pdf->SetFont('helvetica', 'I', 12);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 15, 'No hay datos de progreso disponibles', 0, 1, 'C');
    } else {
        $headers = ['JUGADOR', 'INICIO', 'INICIAL', 'ACTUAL', 'VARIACION', 'TENDENCIA'];
        $rows = [];
        
        foreach($progreso as $p) {
            $diff = $p['diferencia'];
            $sign = $diff > 0 ? '-' : '+';
            $tendencia = $diff > 0 ? '▼ PERDIDA' : ($diff < 0 ? '▲ GANANCIA' : '═ ESTABLE');
            $color = $diff > 0 ? '[239, 68, 68]' : ($diff < 0 ? '[16, 185, 129]' : '[100, 116, 139]');
            
            $rows[] = [
                mb_strtoupper($p['nombre'] . ' ' . $p['apellido']),
                date('d/m', strtotime($p['fecha_inicio'])),
                $p['peso_inicial'] . ' kg',
                $p['peso_actual'] . ' kg',
                $sign . abs($diff) . ' kg',
                '<font color="' . $color . '">' . $tendencia . '</font>'
            ];
        }

        $pdf->createTable($headers, $rows, [35, 20, 20, 20, 25, 30]);
    }

    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->MultiCell(0, 4, '* Variacion calculada respecto al peso registrado al inicio de la dieta. Tendencias basadas en diferencia actual.', 0, 'L', false);

    $pdf->Output('Progreso_General_' . date('dmY') . '.pdf', 'I');

} catch(Exception $e) {
    die('Error al generar PDF: ' . $e->getMessage());
}
?>