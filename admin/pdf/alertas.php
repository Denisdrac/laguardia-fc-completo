<?php
// admin/pdf/alertas.php
error_reporting(E_ALL);
ini_set('display_errors', 0);
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/BasePDF.php';
require_once dirname(__DIR__) . '/../config/config.php';

try {
    $pdo = getDBConnection();
    $pdf = new BasePDF();
    $pdf->SetTitle('Reporte de Alertas');
    $pdf->AddPage();

    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 8, 'SISTEMA DE ALERTAS', 0, 1, 'C');
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, 'Jugadores que requieren atencion inmediata o seguimiento especial', 0, 1, 'C');
    $pdf->Ln(4);

    // Obtener alertas críticas (vence en ≤3 días) y advertencias (≤7 días)
    $stmt = $pdo->query("SELECT u.nombre, u.apellido, DATEDIFF(da.fecha_fin, CURDATE()) as dias_restantes, da.peso_inicial, da.peso_actual, (da.peso_inicial - da.peso_actual) as variacion_peso, da.fecha_fin FROM diet_assignments da JOIN users u ON da.player_id=u.id WHERE da.estado='activa' AND DATEDIFF(da.fecha_fin, CURDATE())<=7 ORDER BY dias_restantes ASC");
    $alertas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if(empty($alertas)) {
        $pdf->SetFont('helvetica', '', 14);
        $pdf->SetTextColor(16, 185, 129);
        $pdf->Cell(0, 20, '✓ No hay alertas activas - Todos los jugadores estan al dia', 0, 1, 'C');
        
        $pdf->SetFont('helvetica', 'I', 9);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 6, 'Las alertas se generan automaticamente cuando una dieta vence en 7 dias o menos', 0, 1, 'C');
    } else {
        // Separar críticas de advertencias
        $criticas = array_filter($alertas, function($a) { return $a['dias_restantes'] <= 3; });
        $advertencias = array_filter($alertas, function($a) { return $a['dias_restantes'] > 3 && $a['dias_restantes'] <= 7; });

        // Alertas Críticas
        if(!empty($criticas)) {
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->SetTextColor(239, 68, 68);
            $pdf->Cell(0, 8, '🔴 ALERTAS CRITICAS - Vencimiento Inmediato', 0, 1, 'L');
            $pdf->Ln(2);

            $headers = ['JUGADOR', 'DIAS RESTANTES', 'FECHA VENCIMIENTO', 'PESO ACTUAL', 'VARIACION'];
            $rows = [];            
            foreach($criticas as $a) {
                $sign = $a['variacion_peso'] > 0 ? '-' : '+';
                $rows[] = [
                    mb_strtoupper($a['nombre'] . ' ' . $a['apellido']),
                    '<font color="#ef4444"><b>' . $a['dias_restantes'] . ' DIAS</b></font>',
                    date('d/m/Y', strtotime($a['fecha_fin'])),
                    $a['peso_actual'] . ' kg',
                    $sign . abs($a['variacion_peso']) . ' kg'
                ];
            }

            $pdf->createTable($headers, $rows, [45, 25, 30, 25, 25]);
            $pdf->Ln(3);
        }

        // Alertas de Advertencia
        if(!empty($advertencias)) {
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->SetTextColor(245, 158, 11);
            $pdf->Cell(0, 8, '🟡 ADVERTENCIAS - Proximo Vencimiento', 0, 1, 'L');
            $pdf->Ln(2);

            $headers = ['JUGADOR', 'DIAS RESTANTES', 'FECHA VENCIMIENTO', 'PESO ACTUAL', 'VARIACION'];
            $rows = [];
            
            foreach($advertencias as $a) {
                $sign = $a['variacion_peso'] > 0 ? '-' : '+';
                $rows[] = [
                    mb_strtoupper($a['nombre'] . ' ' . $a['apellido']),
                    '<font color="#f59e0b"><b>' . $a['dias_restantes'] . ' DIAS</b></font>',
                    date('d/m/Y', strtotime($a['fecha_fin'])),
                    $a['peso_actual'] . ' kg',
                    $sign . abs($a['variacion_peso']) . ' kg'
                ];
            }

            $pdf->createTable($headers, $rows, [45, 25, 30, 25, 25]);
        }
    }

    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->MultiCell(0, 4, '* Las alertas criticas requieren accion inmediata (renovacion o finalizacion de dieta). Las advertencias son recordatorios preventivos. Variacion de peso calculada desde el inicio de la dieta.', 0, 'L', false);

    $pdf->Output('Alertas_' . date('dmY') . '.pdf', 'I');

} catch(Exception $e) {
    die('Error al generar PDF: ' . $e->getMessage());}
?>