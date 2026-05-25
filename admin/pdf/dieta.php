<?php
// admin/pdf/dieta.php
error_reporting(E_ALL);
ini_set('display_errors', 0);
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/BasePDF.php';
require_once dirname(__DIR__) . '/../config/config.php';

try {
    $pdo = getDBConnection();
    
    $id = (int)($_GET['id'] ?? 0);
    if($id <= 0) throw new Exception('ID de dieta no valido');
    
    // Obtener datos completos de la dieta
    $stmt = $pdo->prepare("SELECT da.*, u.nombre, u.apellido, u.email, dt.nombre as plan_nombre, dt.tipo, dt.calorias_objetivo, dt.proteinas_objetivo, dt.carbohidratos_objetivo, dt.grasas_objetivo FROM diet_assignments da JOIN users u ON da.player_id=u.id JOIN diet_templates dt ON da.template_id=dt.id WHERE da.id=?");
    $stmt->execute([$id]);
    $diet = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if(!$diet) throw new Exception('Dieta no encontrada');

    $pdf = new BasePDF();
    $pdf->SetTitle('Plan de Alimentacion - ' . $diet['nombre'] . ' ' . $diet['apellido']);
    $pdf->AddPage();

    // Encabezado del plan
    $pdf->SetFont('helvetica', 'B', 18);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 10, 'PLAN DE ALIMENTACION PERSONALIZADO', 0, 1, 'C');
    
    $pdf->SetFont('helvetica', '', 11);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, mb_strtoupper($diet['plan_nombre']) . ' - ' . mb_strtoupper($diet['tipo']), 0, 1, 'C');
    $pdf->Ln(5);

    // Información del Jugador
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 8, 'INFORMACION DEL JUGADOR', 0, 1, 'L');
    $pdf->Ln(2);
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(30, 41, 59);
    
    $pdf->Cell(90, 6, 'Nombre: ' . mb_strtoupper($diet['nombre'] . ' ' . $diet['apellido']), 0, 0, 'L');
    $pdf->Cell(90, 6, 'Email: ' . $diet['email'], 0, 1, 'L');
    $pdf->Cell(90, 6, 'Fecha Inicio: ' . date('d/m/Y', strtotime($diet['fecha_inicio'])), 0, 0, 'L');
    $pdf->Cell(90, 6, 'Fecha Fin: ' . date('d/m/Y', strtotime($diet['fecha_fin'])), 0, 1, 'L');
    $pdf->Cell(90, 6, 'Duracion: ' . $diet['dias_totales'] . ' dias', 0, 0, 'L');    $pdf->Cell(90, 6, 'Estado: ' . mb_strtoupper($diet['estado']), 0, 1, 'L');
    $pdf->Ln(3);

    // Métricas de Peso
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 8, 'REGISTRO DE PESO', 0, 1, 'L');
    $pdf->Ln(2);
    
    $variacion = $diet['peso_inicial'] - $diet['peso_actual'];
    $sign = $variacion > 0 ? '-' : '+';
    $color_var = $variacion > 0 ? '[239, 68, 68]' : ($variacion < 0 ? '[16, 185, 129]' : '[100, 116, 139]');
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(30, 41, 59);
    
    $pdf->Cell(60, 6, 'Peso Inicial: ' . $diet['peso_inicial'] . ' kg', 0, 0, 'L');
    $pdf->Cell(60, 6, 'Peso Actual: ' . $diet['peso_actual'] . ' kg', 0, 0, 'L');
    $pdf->Cell(60, 6, 'Variacion: <font color="' . $color_var . '"><b>' . $sign . abs($variacion) . ' kg</b></font>', 0, 1, 'L');
    $pdf->Ln(4);

    // Objetivos Nutricionales
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 8, 'OBJETIVOS NUTRICIONALES DIARIOS', 0, 1, 'L');
    $pdf->Ln(2);
    
    $headers = ['CALORIAS', 'PROTEINAS', 'CARBOHIDRATOS', 'GRASAS'];
    $rows = [[
        $diet['calorias_objetivo'] . ' kcal',
        $diet['proteinas_objetivo'] . ' g',
        $diet['carbohidratos_objetivo'] . ' g',
        $diet['grasas_objetivo'] . ' g'
    ]];
    
    $pdf->createTable($headers, $rows, [45, 40, 45, 40]);

    // Recomendaciones Generales
    $pdf->Ln(3);
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetTextColor(30, 60, 114);
    $pdf->Cell(0, 8, 'RECOMENDACIONES GENERALES', 0, 1, 'L');
    $pdf->Ln(2);
    
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetTextColor(30, 41, 59);
    
    $recomendaciones = [
        '• Consumir al menos 2-3 litros de agua diariamente',
        '• Respetar los horarios establecidos para cada comida',        '• No saltarse ninguna comida principal',
        '• Evitar alimentos procesados y azucar refinada',
        '• Dormir entre 7-8 horas diarias para optimizar resultados',
        '• Combinar con rutina de ejercicios segun indicaciones del entrenador'
    ];
    
    foreach($recomendaciones as $rec) {
        $pdf->Cell(0, 5, $rec, 0, 1, 'L');
    }

    // Footer personalizado
    $pdf->Ln(8);
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->MultiCell(0, 4, '* Este plan es personalizado y confidencial. Cualquier duda o ajuste debe ser consultado con el nutricionista o entrenador asignado. Documento generado el ' . date('d/m/Y H:i') . '.', 0, 'L', false);

    $pdf->Output('Dieta_' . $diet['nombre'] . '_' . date('dmY') . '.pdf', 'I');

} catch(Exception $e) {
    die('Error al generar PDF: ' . $e->getMessage());
}
?>