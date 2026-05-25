<?php
// GENERADOR DE PLANES DE DIETA - CON DEBUG
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>🔍 Debug - Generador de Dietas</h1>";

// 1. Verificar si existe config.php
echo "<h2>Paso 1: Verificando config.php</h2>";
if (file_exists('../config/config.php')) {
    echo "✅ config.php existe<br>";
    require_once '../config/config.php';
    echo "✅ config.php cargado<br>";
} else {
    echo "❌ ERROR: config.php no existe en ../config/config.php<br>";
    echo "Ruta actual: " . __DIR__ . "<br>";
    echo "Intentando buscar...<br>";
    $files = glob('../config/*.php');
    print_r($files);
    exit;
}

// 2. Verificar conexión a BD
echo "<h2>Paso 2: Verificando conexión a BD</h2>";
try {
    $pdo = getDBConnection();
    echo "✅ Conexión exitosa<br>";
} catch (Exception $e) {
    echo "❌ ERROR de conexión: " . $e->getMessage() . "<br>";
    exit;
}

// 3. Verificar tablas
echo "<h2>Paso 3: Verificando tablas</h2>";
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "Tablas encontradas: " . count($tables) . "<br>";
    echo "<pre>" . print_r($tables, true) . "</pre>";
    
    if (!in_array('diet_templates', $tables)) {
        echo "❌ ERROR: La tabla 'diet_templates' no existe<br>";
        exit;
    }
    if (!in_array('meal_library', $tables)) {
        echo "❌ ERROR: La tabla 'meal_library' no existe<br>";
        exit;
    }
    if (!in_array('daily_meal_plans', $tables)) {
        echo "❌ ERROR: La tabla 'daily_meal_plans' no existe<br>";
        exit;
    }
    echo "✅ Todas las tablas existen<br>";
    
} catch (Exception $e) {
    echo "❌ ERROR: " . $e->getMessage() . "<br>";
    exit;
}

// 4. Verificar datos
echo "<h2>Paso 4: Verificando datos existentes</h2>";
try {
    $templates = $pdo->query("SELECT COUNT(*) FROM diet_templates")->fetchColumn();
    echo "- Plantillas de dieta: $templates<br>";
    
    $meals = $pdo->query("SELECT COUNT(*) FROM meal_library")->fetchColumn();
    echo "- Comidas en biblioteca: $meals<br>";
    
    $plans = $pdo->query("SELECT COUNT(*) FROM daily_meal_plans")->fetchColumn();
    echo "- Planes existentes: $plans<br>";
    
    if ($templates == 0) {
        echo "❌ ERROR: No hay plantillas. Ejecuta el SQL de creación primero.<br>";
        exit;
    }
    if ($meals == 0) {
        echo "❌ ERROR: No hay comidas. Ejecuta el SQL de inserción de comidas primero.<br>";
        exit;
    }
    
} catch (Exception $e) {
    echo "❌ ERROR: " . $e->getMessage() . "<br>";
    exit;
}

// 5. Generar planes
echo "<h2>Paso 5: Generando planes...</h2>";
try {
    $pdo->exec("SET NAMES utf8mb4");
    
    $templates = $pdo->query("SELECT * FROM diet_templates")->fetchAll();
    $desayunos = $pdo->query("SELECT * FROM meal_library WHERE tipo = 'desayuno'")->fetchAll();
    $almuerzos = $pdo->query("SELECT * FROM meal_library WHERE tipo = 'almuerzo'")->fetchAll();
    $meriendas = $pdo->query("SELECT * FROM meal_library WHERE tipo = 'merienda'")->fetchAll();
    $cenas = $pdo->query("SELECT * FROM meal_library WHERE tipo = 'cena'")->fetchAll();
    
    echo "Cargados:<br>";
    echo "- Desayunos: " . count($desayunos) . "<br>";
    echo "- Almuerzos: " . count($almuerzos) . "<br>";
    echo "- Meriendas: " . count($meriendas) . "<br>";
    echo "- Cenas: " . count($cenas) . "<br><br>";
    
    $total = 0;
    foreach ($templates as $template) {
        echo "Generando: " . $template['nombre'] . "... ";
        
        // Eliminar anteriores
        $stmt = $pdo->prepare("DELETE FROM daily_meal_plans WHERE template_id = ?");
        $stmt->execute([$template['id']]);
        
        // Insertar 30 días
        for ($dia = 1; $dia <= 30; $dia++) {
            $stmt = $pdo->prepare("
                INSERT INTO daily_meal_plans 
                (template_id, dia_numero, desayuno_id, almuerzo_id, merienda_id, cena_id, agua_litros) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $template['id'],
                $dia,
                $desayunos[array_rand($desayunos)]['id'],
                $almuerzos[array_rand($almuerzos)]['id'],
                $meriendas[array_rand($meriendas)]['id'],
                $cenas[array_rand($cenas)]['id'],
                $template['agua_litros']
            ]);
            $total++;
        }
        echo "✅ 30 días<br>";
    }
    
    echo "<br><h3 style='color:green'>🎉 ¡COMPLETADO! Total: $total días generados</h3>";
    echo "<a href='dietas.php'>Ir a Dietas</a>";
    
} catch (Exception $e) {
    echo "<div style='background:red;color:white;padding:20px;'>";
    echo "❌ ERROR: " . $e->getMessage() . "<br>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
    echo "</div>";
}
?>