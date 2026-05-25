<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>TEST - Dashboard</h1>";
echo "<p>PHP Version: " . phpversion() . "</p>";
echo "<p>Session: " . (isset($_SESSION['coach_id']) ? 'ACTIVA' : 'NO ACTIVA') . "</p>";
echo "<p>Archivo cargado correctamente!</p>";

// Verifica si existe el archivo index.php original
if (file_exists('index.php')) {
    echo "<p>✓ index.php existe</p>";
    echo "<p>Tamaño: " . filesize('index.php') . " bytes</p>";
} else {
    echo "<p>✗ index.php NO existe</p>";
}
?>