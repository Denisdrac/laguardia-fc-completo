<?php
header('Content-Type: text/html; charset=utf-8');
require_once '../config/config.php';

$pdo = getDBConnection();
$category = $_GET['category'] ?? 'fuerza';
$search = $_GET['search'] ?? '';

// Contar ejercicios
$stmt = $pdo->prepare("SELECT COUNT(*) FROM ejercicios WHERE category = ?");
$stmt->execute([$category]);
$total = $stmt->fetchColumn();

// Obtener ejercicios
$sql = "SELECT * FROM ejercicios WHERE category = ?";
$params = [$category];

if ($search) {
    $sql .= " AND (name LIKE ? OR name_es LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$sql .= " ORDER BY name LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ejercicios = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ejercicios - <?php echo ucfirst($category); ?> - La Guardia FC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #00A8E8;
            --secondary: #009B4D;
            --accent: #FF6B35;
        }
        body {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            min-height: 100vh;
            padding: 20px 0;
        }
        .container {            background: white;
            border-radius: 15px;
            padding: 30px;
            margin: 20px auto;
            max-width: 1200px;
        }
        .category-tabs {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 30px;
            justify-content: center;
        }
        .category-tab {
            padding: 12px 24px;
            border: 2px solid var(--primary);
            border-radius: 25px;
            text-decoration: none;
            color: var(--primary);
            font-weight: 600;
            transition: all 0.3s;
        }
        .category-tab:hover, .category-tab.active {
            background: var(--primary);
            color: white;
        }
        .exercise-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            border-left: 5px solid var(--accent);
        }
        .exercise-card h4 {
            margin: 0 0 10px 0;
            color: #333;
        }
        .exercise-card .spanish {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .badge-info {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 15px;
            font-size: 12px;
            margin: 2px;
            background: var(--primary);
            color: white;        }
        .gif-container {
            width: 100%;
            height: 200px;
            background: #ddd;
            border-radius: 10px;
            margin: 15px 0;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        .gif-container img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .stats {
            background: #e7f3ff;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }
        .btn-back {
            background: var(--accent);
            color: white;
            padding: 12px 30px;
            border-radius: 25px;
            text-decoration: none;
            display: inline-block;
            margin: 20px 0;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="text-center mb-4">
            <h1><i class="fas fa-dumbbell"></i> Biblioteca de Ejercicios</h1>
            <p class="text-muted">La Guardia FC</p>
        </div>

        <!-- Tabs de Categorías -->
        <div class="category-tabs">
            <a href="?category=fuerza" class="category-tab <?php echo $category === 'fuerza' ? 'active' : ''; ?>">
                💪 Fuerza
            </a>
            <a href="?category=potencia" class="category-tab <?php echo $category === 'potencia' ? 'active' : ''; ?>">                ⚡ Potencia
            </a>
            <a href="?category=velocidad" class="category-tab <?php echo $category === 'velocidad' ? 'active' : ''; ?>">
                🏃 Velocidad
            </a>
            <a href="?category=peso" class="category-tab <?php echo $category === 'peso' ? 'active' : ''; ?>">
                🔥 Pérdida de Peso
            </a>
            <a href="?category=reaccion" class="category-tab <?php echo $category === 'reaccion' ? 'active' : ''; ?>">
                🎯 Reacción
            </a>
        </div>

        <!-- Estadísticas -->
        <div class="stats">
            <h3>
                <?php echo ucfirst($category); ?> - 
                <span style="color: var(--accent);"><?php echo $total; ?> ejercicios</span>
            </h3>
        </div>

        <!-- Buscador -->
        <form method="GET" class="mb-4">
            <input type="hidden" name="category" value="<?php echo $category; ?>">
            <div class="input-group">
                <input type="text" name="search" class="form-control" placeholder="Buscar ejercicio..." value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> Buscar
                </button>
                <?php if ($search): ?>
                    <a href="?category=<?php echo $category; ?>" class="btn btn-secondary">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Lista de Ejercicios -->
        <?php if (count($ejercicios) > 0): ?>
            <?php foreach ($ejercicios as $ex): ?>
            <div class="exercise-card">
                <div class="row">
                    <div class="col-md-8">
                        <h4>
                            <?php echo htmlspecialchars($ex['name']); ?>
                            <span class="badge bg-<?php echo $ex['difficulty'] === 'avanzado' ? 'danger' : 'warning'; ?>">
                                <?php echo ucfirst($ex['difficulty']); ?>
                            </span>
                        </h4>
                        <p class="spanish">
                            <strong>ES:</strong> <?php echo htmlspecialchars($ex['name_es']); ?>
                        </p>                        <div>
                            <span class="badge-info">
                                <i class="fas fa-cogs"></i> <?php echo ucfirst($ex['equipment']); ?>
                            </span>
                            <span class="badge-info">
                                <i class="fas fa-bullseye"></i> <?php echo ucfirst($ex['target']); ?>
                            </span>
                            <span class="badge-info">
                                <i class="fas fa-muscle"></i> <?php echo ucfirst($ex['bodyPart']); ?>
                            </span>
                        </div>
                        <?php if ($ex['instructions']): ?>
                        <div style="margin-top: 15px; background: white; padding: 15px; border-radius: 8px;">
                            <strong><i class="fas fa-list"></i> Instrucciones:</strong>
                            <pre style="white-space: pre-wrap; margin: 10px 0 0 0; font-size: 14px;"><?php echo htmlspecialchars($ex['instructions']); ?></pre>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4">
                        <?php if ($ex['gifUrl']): ?>
                        <div class="gif-container">
                            <img src="<?php echo htmlspecialchars($ex['gifUrl']); ?>" 
                                 alt="<?php echo htmlspecialchars($ex['name']); ?>"
                                 onerror="this.parentElement.innerHTML='<i class=\'fas fa-image\' style=\'color:#999; font-size:48px;\'></i><p style=\'color:#999; margin:10px 0 0 0;\'>GIF no disponible</p>'">
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if ($total > 100): ?>
            <div class="text-center">
                <p class="text-muted">
                    Mostrando 100 de <?php echo $total; ?> ejercicios.
                    <br>Usa el buscador para encontrar ejercicios específicos.
                </p>
            </div>
            <?php endif; ?>
            
        <?php else: ?>
            <div class="alert alert-warning text-center">
                <i class="fas fa-exclamation-triangle"></i>
                <strong>No se encontraron ejercicios.</strong>
                <br><br>
                <?php if ($total == 0): ?>
                    <p>Parece que no hay ejercicios en la categoría <strong><?php echo $category; ?></strong>.</p>
                    <p>Total en BD: 
                        <?php
                        $stmt = $pdo->query("SELECT COUNT(*) FROM ejercicios");                        echo $stmt->fetchColumn();
                        ?>
                    </p>
                    <a href="admin/import-ejercicios.php" class="btn btn-primary mt-3">
                        <i class="fas fa-upload"></i> Importar Ejercicios
                    </a>
                <?php else: ?>
                    <p>Intenta con otro término de búsqueda.</p>
                    <a href="?category=<?php echo $category; ?>" class="btn btn-secondary mt-3">
                        <i class="fas fa-redo"></i> Ver Todos
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Botón Volver -->
        <div class="text-center">
            <a href="index.php" class="btn-back">
                <i class="fas fa-home"></i> Volver al Inicio
            </a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>