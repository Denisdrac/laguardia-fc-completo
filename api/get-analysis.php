<?php
require_once '../config/config.php';
header('Content-Type: application/json');
if(!isLoggedIn()) die(json_encode(['error'=>'Auth']));

$uid = $_SESSION['user_id'];
// Comparar última medición con la anterior
$stmt = $pdo->prepare("SELECT peso_kg, brazo_cm FROM body_metrics WHERE user_id=? ORDER BY fecha DESC LIMIT 2");
$stmt->execute([$uid]);
$regs = $stmt->fetchAll();

if(count($regs) < 2) { echo json_encode(['status'=>'need_more']); exit; }

$actual = $regs[0]; $anterior = $regs[1];
$diffPeso = $actual['peso_kg'] - $anterior['peso_kg'];
$diffBrazo = $actual['brazo_cm'] - $anterior['brazo_cm'];

// Lógica simple de análisis
if($diffPeso > 0.2 || $diffBrazo > 0.3) echo json_encode(['status'=>'up']);
elseif($diffPeso < -0.2 || $diffBrazo < -0.3) echo json_encode(['status'=>'down']);
else echo json_encode(['status'=>'stable']);
?>