<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Iniciando prueba...<br>";

// Ruta 1
$path1 = dirname(__DIR__) . '/vendor/tcpdf/tcpdf.php';
echo "Ruta 1: " . $path1 . "<br>";
echo "Existe: " . (file_exists($path1) ? 'SI' : 'NO') . "<br><br>";

// Ruta 2
$path2 = dirname(__DIR__) . '/../config/config.php';
echo "Ruta 2: " . $path2 . "<br>";
echo "Existe: " . (file_exists($path2) ? 'SI' : 'NO') . "<br><br>";

// Intentar cargar
if(file_exists($path1)) {
    echo "Cargando TCPDF...<br>";
    require_once $path1;
    echo "TCPDF cargado!<br>";
    
    $pdf = new TCPDF();
    echo "PDF creado!<br>";
    
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 20);
    $pdf->Cell(0, 10, 'PRUEBA EXITOSA');
    $pdf->Output('test.pdf', 'I');
} else {
    echo "ERROR: No se encuentra TCPDF en: " . $path1;
}
?>