<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../../config/config.php';
$pdo = getDBConnection();

$assignment_id = (int)($_GET['assignment_id'] ?? 0);
$template_id = (int)($_GET['template_id'] ?? 0);

try {
    // Obtener info de la asignacion
    $stmt = $pdo->prepare("SELECT dias_totales FROM diet_assignments WHERE id = ?");
    $stmt->execute([$assignment_id]);
    $asignacion = $stmt->fetch();
    
    if(!$asignacion){
        echo json_encode(['success'=>false, 'error'=>'Asignacion no encontrada']);
        exit;
    }
    
    // Obtener plan de comidas
    $stmt = $pdo->prepare("
        SELECT dmp.dia_numero, m1.nombre as desayuno, m2.nombre as almuerzo, m3.nombre as merienda, m4.nombre as cena
        FROM daily_meal_plans dmp
        LEFT JOIN meal_library m1 ON dmp.desayuno_id = m1.id
        LEFT JOIN meal_library m2 ON dmp.almuerzo_id = m2.id
        LEFT JOIN meal_library m3 ON dmp.merienda_id = m3.id
        LEFT JOIN meal_library m4 ON dmp.cena_id = m4.id
        WHERE dmp.template_id = ? ORDER BY dmp.dia_numero
    ");
    $stmt->execute([$template_id]);
    $plan = $stmt->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_UNIQUE);
    
    // Obtener logs de cumplimiento
    $stmt = $pdo->prepare("SELECT dia_numero, desayuno_completado, almuerzo_completado, merienda_completado, cena_completado FROM diet_daily_log WHERE assignment_id = ?");
    $stmt->execute([$assignment_id]);
    $logs = $stmt->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_UNIQUE);
    
    // Generar HTML del calendario
    $dias = $asignacion['dias_totales'];
    $html = '<div class="calendar-grid">';
    $dias_semana = ['Lun','Mar','Mie','Jue','Vie','Sab','Dom'];
    foreach($dias_semana as $d) $html.='<div class="calendar-day-header">'.$d.'</div>';
    
    $primer_dia = 1; // Ajustar segun fecha real
    for($i=0; $i<($primer_dia-1); $i++) $html.='<div class="calendar-day empty"></div>';
    
    for($d=1; $d<=$dias; $d++){
        $log = $logs[$d] ?? null;
        if($log){
            $total = $log['desayuno_completado'] + $log['almuerzo_completado'] + $log['merienda_completado'] + $log['cena_completado'];
            $pct = round(($total/4)*100);
            $class = $pct>=75?'completed':($pct>=40?'partial':'missed');
        }else{
            $pct = 0;
            $class = 'missed';
        }
        
        $meals = [];
        if(isset($plan[$d])){
            $p = $plan[$d];
            $meals = [
                ['type'=>'desayuno','name'=>$p['desayuno']??'','completed'=>($log&&$log['desayuno_completado'])],
                ['type'=>'almuerzo','name'=>$p['almuerzo']??'','completed'=>($log&&$log['almuerzo_completado'])],
                ['type'=>'merienda','name'=>$p['merienda']??'','completed'=>($log&&$log['merienda_completado'])],
                ['type'=>'cena','name'=>$p['cena']??'','completed'=>($log&&$log['cena_completado'])]
            ];
        }
        
        $html.='<div class="calendar-day '.$class.'" onclick="openDayDetail('.$d.', '.json_encode($meals, JSON_UNESCAPED_UNICODE).', '.$pct.')">';
        $html.='<div class="day-num">'.$d.'</div>';
        $html.='<div class="day-percent">'.$pct.'%</div>';
        $html.='</div>';
    }
    
    $html.='</div>';
    $html.='<div class="legend">';
    $html.='<div class="legend-item"><div class="legend-dot completed"></div> Completado (75-100%)</div>';
    $html.='<div class="legend-item"><div class="legend-dot partial"></div> Parcial (40-74%)</div>';
    $html.='<div class="legend-item"><div class="legend-dot missed"></div> Pendiente (0-39%)</div>';
    $html.='</div>';
    
    echo json_encode(['success'=>true, 'html'=>$html]);
    
} catch(Exception $e){
    echo json_encode(['success'=>false, 'error'=>$e->getMessage()]);
}
?>