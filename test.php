<?php
/**
 * test.php - Script de diagnóstico para el proyecto La Guardia FC
 * Versión mejorada: busca config.php en múltiples rutas y permite conexión manual.
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// ==========================================
// 1. Buscar el archivo config.php
// ==========================================
$possiblePaths = [
    __DIR__ . '/config/config.php',
    __DIR__ . '/../config/config.php',
    __DIR__ . '/../../config/config.php',
    __DIR__ . '/../../../config/config.php',
    __DIR__ . '/includes/config.php',
    __DIR__ . '/../includes/config.php',
];

$configFound = false;
$pdo = null;

foreach ($possiblePaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        if (function_exists('getDBConnection')) {
            try {
                $pdo = getDBConnection();
                $configFound = true;
                $configPathUsed = $path;
                break;
            } catch (Exception $e) {
                // No hacer nada, seguir buscando
            }
        }
    }
}

// Si no se encontró config.php o la conexión falló, mostrar formulario manual
if (!$configFound || !$pdo) {
    // Si se envió el formulario manual
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['db_host'])) {
        try {
            $dsn = "mysql:host={$_POST['db_host']};dbname={$_POST['db_name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $_POST['db_user'], $_POST['db_pass']);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $configFound = true;
            $manualConnection = true;
        } catch (Exception $e) {
            $dbError = $e->getMessage();
        }
    }
    
    if (!$pdo) {
        // Mostrar formulario para conexión manual
        ?>
        <!DOCTYPE html>
        <html>
        <head><title>Diagnóstico - Configuración manual</title><style>body{font-family:monospace;padding:20px;}</style></head>
        <body>
            <h1>🔧 Configuración de base de datos no encontrada</h1>
            <p>No se pudo localizar automáticamente el archivo <strong>config.php</strong> o la función <strong>getDBConnection()</strong>.</p>
            <p>Por favor, introduce los datos de conexión a tu base de datos para continuar con el diagnóstico:</p>
            <form method="post">
                <label>Host (ej: localhost):</label> <input type="text" name="db_host" value="localhost" required><br><br>
                <label>Nombre de la BD:</label> <input type="text" name="db_name" required><br><br>
                <label>Usuario:</label> <input type="text" name="db_user" required><br><br>
                <label>Contraseña:</label> <input type="password" name="db_pass"><br><br>
                <button type="submit">Conectar y diagnosticar</button>
            </form>
            <h3>📁 Estructura de archivos detectada:</h3>
            <pre><?php
                $dir = __DIR__;
                echo "Directorio actual: $dir\n";
                echo "Contenido:\n";
                $files = scandir($dir);
                foreach ($files as $f) {
                    echo "  - $f\n";
                }
            ?></pre>
        </body>
        </html>
        <?php
        exit;
    }
}

// ==========================================
// 2. A partir de aquí, tenemos $pdo activo
// ==========================================

// Función para obtener info de tablas
function getTableInfo($pdo, $tableName) {
    try {
        $stmt = $pdo->query("DESCRIBE `$tableName`");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $stmt2 = $pdo->query("SHOW INDEX FROM `$tableName`");
        $indexes = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        
        $stmt3 = $pdo->query("SELECT COUNT(*) as total FROM `$tableName`");
        $rowCount = $stmt3->fetch(PDO::FETCH_ASSOC)['total'];
        
        return [
            'columns' => $columns,
            'indexes' => $indexes,
            'rowCount' => $rowCount
        ];
    } catch (Exception $e) {
        return ['error' => $e->getMessage()];
    }
}

// Obtener listado de tablas
$tables = [];
try {
    $result = $pdo->query("SHOW TABLES");
    $allTables = $result->fetchAll(PDO::FETCH_COLUMN);
    
    // Filtrar tablas que comiencen con 'torneo', 'partidos', 'equipos' (o todas)
    $relevantTables = array_filter($allTables, function($table) {
        return preg_match('/^(torneo|partidos|equipos|torneo_equipos)/i', $table);
    });
    if (empty($relevantTables)) {
        $relevantTables = $allTables;
    }
    
    foreach ($relevantTables as $table) {
        $tables[$table] = getTableInfo($pdo, $table);
    }
} catch (Exception $e) {
    $dbError = $e->getMessage();
}

// Obtener relaciones (claves foráneas)
$foreignKeys = [];
try {
    $fkQuery = "SELECT 
                    TABLE_NAME, 
                    COLUMN_NAME, 
                    CONSTRAINT_NAME, 
                    REFERENCED_TABLE_NAME, 
                    REFERENCED_COLUMN_NAME 
                FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                WHERE TABLE_SCHEMA = DATABASE() 
                AND REFERENCED_TABLE_NAME IS NOT NULL";
    $fkStmt = $pdo->query($fkQuery);
    $foreignKeys = $fkStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $foreignKeys = ['error' => $e->getMessage()];
}

// Información de archivos PHP en el directorio actual
$currentDir = __DIR__;
$files = scandir($currentDir);
$phpFiles = array_filter($files, function($f) { return pathinfo($f, PATHINFO_EXTENSION) === 'php'; });

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Diagnóstico del Proyecto La Guardia FC</title>
    <style>
        body { font-family: monospace; background: #f4f4f4; padding: 20px; }
        h1 { color: #1e3c72; }
        h2 { color: #2a5298; border-bottom: 2px solid #ccc; padding-bottom: 5px; }
        pre { background: #fff; padding: 10px; border-radius: 8px; overflow-x: auto; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        table { border-collapse: collapse; width: 100%; margin-bottom: 20px; background: #fff; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; vertical-align: top; }
        th { background: #1e3c72; color: white; }
        .section { margin-bottom: 30px; }
        .success { color: green; }
        .error { color: red; }
    </style>
</head>
<body>
    <h1>🔍 Diagnóstico del Proyecto La Guardia FC</h1>
    
    <?php if (isset($manualConnection)): ?>
        <div class="success">✅ Conexión establecida mediante datos manuales.</div>
    <?php elseif (isset($configPathUsed)): ?>
        <div class="success">✅ Configuración encontrada en: <?php echo $configPathUsed; ?></div>
    <?php endif; ?>
    
    <div class="section">
        <h2>📌 Entorno PHP</h2>
        <pre>
PHP Version: <?php echo phpversion(); ?>
Servidor: <?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'N/A'; ?>
Extensiones cargadas: <?php echo implode(', ', get_loaded_extensions()); ?>
        </pre>
    </div>

    <div class="section">
        <h2>🗄️ Base de datos - Conexión</h2>
        <?php if (isset($dbError)): ?>
            <div class="error">❌ Error de conexión: <?php echo htmlspecialchars($dbError); ?></div>
        <?php else: ?>
            <pre>
Driver: <?php echo $pdo->getAttribute(PDO::ATTR_DRIVER_NAME); ?>
Base de datos: <?php echo $pdo->query('SELECT DATABASE()')->fetchColumn(); ?>
            </pre>
        <?php endif; ?>
    </div>

    <?php if (!isset($dbError) && !empty($tables)): ?>
    <div class="section">
        <h2>📊 Estructura de tablas</h2>
        <?php foreach ($tables as $tableName => $info): ?>
            <h3>📁 Tabla: <?php echo $tableName; ?> (<?php echo $info['rowCount']; ?> registros)</h3>
            <table>
                <thead>
                    <tr><th>Columna</th><th>Tipo</th><th>Nulo</th><th>Clave</th><th>Extra</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($info['columns'] as $col): ?>
                        <tr>
                            <td><?php echo $col['Field']; ?></td>
                            <td><?php echo $col['Type']; ?></td>
                            <td><?php echo $col['Null']; ?></td>
                            <td><?php echo $col['Key']; ?></td>
                            <td><?php echo $col['Extra']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <details>
                <summary>🔍 Índices de <?php echo $tableName; ?></summary>
                <pre><?php print_r($info['indexes']); ?></pre>
            </details>
        <?php endforeach; ?>
    </div>

    <div class="section">
        <h2>🔗 Relaciones entre tablas (Claves foráneas)</h2>
        <?php if (isset($foreignKeys['error'])): ?>
            <pre>Error al obtener claves foráneas: <?php echo $foreignKeys['error']; ?></pre>
        <?php elseif (empty($foreignKeys)): ?>
            <pre>No se encontraron claves foráneas definidas en la base de datos.</pre>
        <?php else: ?>
            <table>
                <thead><tr><th>Tabla</th><th>Columna</th><th>Constraint</th><th>Referencia a tabla</th><th>Referencia a columna</th></tr></thead>
                <tbody>
                    <?php foreach ($foreignKeys as $fk): ?>
                        <tr>
                            <td><?php echo $fk['TABLE_NAME']; ?></td>
                            <td><?php echo $fk['COLUMN_NAME']; ?></td>
                            <td><?php echo $fk['CONSTRAINT_NAME']; ?></td>
                            <td><?php echo $fk['REFERENCED_TABLE_NAME']; ?></td>
                            <td><?php echo $fk['REFERENCED_COLUMN_NAME']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="section">
        <h2>📁 Archivos PHP en el directorio actual</h2>
        <ul>
            <?php foreach ($phpFiles as $file): ?>
                <li><?php echo $file; ?></li>
            <?php endforeach; ?>
        </ul>
        <p><strong>Directorio actual:</strong> <?php echo $currentDir; ?></p>
    </div>

    <div class="section">
        <h2>✅ Resumen</h2>
        <p>Con esta información podremos:</p>
        <ul>
            <li>Verificar que todas las tablas necesarias existan y tengan la estructura correcta.</li>
            <li>Identificar relaciones entre tablas (si las hay).</li>
            <li>Revisar la configuración de conexión y archivos del proyecto.</li>
            <li>Proponer mejoras o correcciones específicas.</li>
        </ul>
    </div>
</body>
</html>