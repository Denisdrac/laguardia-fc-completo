<?php
// admin/pdf/adherencia.php
error_reporting(E_ALL);
ini_set('display_errors', 0);
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/BasePDF.php';
require_once dirname(__DIR__) . '/../config/config.php';

try {
    $pdo = getDBConnection();
    $pdf = new BasePDF();
    $pdf->SetTitle('Reporte de Adherencia');
    $pdf->AddPage();

    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 8, 'INDICE DE ADHERENCIA', 0, 1, 'C');
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, 'Porcentaje de cumplimiento del plan nutricional por jugador', 0, 1, 'C');
    $pdf->Ln(4);

    $stmt = $pdo->query("SELECT u.nombre, u.apellido, COUNT(ddl.id) as completados, da.dias_totales FROM diet_assignments da JOIN users u ON da.player_id=u.id LEFT JOIN diet_daily_log ddl ON da.id=ddl.assignment_id WHERE da.estado='activa' GROUP BY da.id ORDER BY u.apellido");
    $adherencia = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if(empty($adherencia)) {
        $pdf->SetFont('helvetica', 'I', 12);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 15, 'No hay registros de adherencia disponibles', 0, 1, 'C');
    } else {
        $headers = ['JUGADOR', 'DIAS CUMPLIDOS', 'TOTAL DIAS', 'ADHERENCIA', 'ESTADO'];
        $rows = [];
        
        foreach($adherencia as $a) {
            $pct = $a['dias_totales'] > 0 ? round(($a['completados'] / $a['dias_totales']) * 100) : 0;
            
            if($pct >= 80) { $estado = 'EXCELENTE'; $color = '[16, 185, 129]'; }
            elseif($pct >= 60) { $estado = 'BUENO'; $color = '[245, 158, 11]'; }
            else { $estado = 'REQUIERE ATENCION'; $color = '[239, 68, 68]'; }
            
            $rows[] = [
                mb_strtoupper($a['nombre'] . ' ' . $a['apellido']),
                $a['completados'],
                $a['dias_totales'],
                $pct . '%',
                '<font color="' . $color . '"><b>' . $estado . '</b></font>'
            ];
        }

        $pdf->createTable($headers, $rows, [40, 25, 20, 20, 30]);
    }

    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->MultiCell(0, 4, '* Calculo basado en dias con al menos 3 de 4 comidas registradas como completadas. Actualizacion en tiempo real.', 0, 'L', false);

    $pdf->Output('Adherencia_' . date('dmY') . '.pdf', 'I');

} catch(Exception $e) {
    die('Error al generar PDF: ' . $e->getMessage());
}
?>