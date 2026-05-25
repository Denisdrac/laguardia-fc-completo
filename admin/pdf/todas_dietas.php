<?php
// admin/pdf/todas_dietas.php
error_reporting(E_ALL);
ini_set('display_errors', 0); // Ocultar errores en producción
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/BasePDF.php';
require_once dirname(__DIR__) . '/../config/config.php';

try {
    $pdo = getDBConnection();
    $pdf = new BasePDF();
    $pdf->SetTitle('Reporte de Dietas Activas');
    $pdf->AddPage();

    // Título del reporte
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 8, 'LISTADO DE DIETAS ACTIVAS', 0, 1, 'C');
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, 'Estado actual de todos los jugadores con plan nutricional asignado', 0, 1, 'C');
    $pdf->Ln(4);

    // Obtener datos limpios
    $stmt = $pdo->query("SELECT u.nombre, u.apellido, dt.nombre as plan, dt.tipo, da.peso_inicial, da.peso_actual, da.dias_totales, da.fecha_inicio, da.fecha_fin FROM diet_assignments da JOIN users u ON da.player_id=u.id JOIN diet_templates dt ON da.template_id=dt.id WHERE da.estado='activa' ORDER BY u.apellido");
    $dietas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if(empty($dietas)) {
        $pdf->SetFont('helvetica', 'I', 12);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 15, 'No hay dietas activas registradas', 0, 1, 'C');
    } else {
        // Preparar filas para tabla profesional
        $headers = ['JUGADOR', 'PLAN', 'TIPO', 'PESO INICIAL', 'PESO ACTUAL', 'DURACION', 'PERIODO'];
        $rows = [];
        
        foreach($dietas as $d) {
            $rows[] = [
                mb_strtoupper($d['nombre'] . ' ' . $d['apellido']),
                mb_strtoupper($d['plan']),
                mb_strtoupper($d['tipo']),
                $d['peso_inicial'] . ' kg',
                $d['peso_actual'] . ' kg',
                $d['dias_totales'] . ' dias',
                date('d/m', strtotime($d['fecha_inicio'])) . ' - ' . date('d/m', strtotime($d['fecha_fin']))
            ];
        }

        // Renderizar tabla con anchos proporcionales
        $pdf->createTable($headers, $rows, [35, 30, 20, 20, 20, 20, 25]);
    }

    // Nota al pie
    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->MultiCell(0, 4, '* Los pesos y periodos corresponden a la ultima actualizacion del sistema. Para modificaciones contactar al entrenador principal.', 0, 'L', false);

    $pdf->Output('Dietas_Activas_' . date('dmY') . '.pdf', 'I');

} catch(Exception $e) {
    die('Error al generar PDF: ' . $e->getMessage());
}
?>