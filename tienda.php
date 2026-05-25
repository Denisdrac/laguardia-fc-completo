<?php
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

try {
    require_once 'config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $banners = $pdo->query("SELECT * FROM promociones WHERE activo = 1 ORDER BY orden ASC")->fetchAll();
    $productos = $pdo->query("SELECT * FROM productos WHERE activo = 1 ORDER BY destacado DESC, id DESC")->fetchAll();
    
} catch(Exception $e) {
    $banners = array();
    $productos = array();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tienda Oficial - La Guardia FC</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --azul: #1e3c72; --azul-oscuro: #0d3b5c; --verde: #1b6b42; --naranja: #d97706; --gris: #f4f4f4; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: white; color: #111; }
        
        /* NAVBAR IGUAL AL INDEX */
        .navbar { background: var(--azul-oscuro); padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 1000; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .logo { font-size: 20px; font-weight: 800; text-decoration: none; color: white; }
        .nav-menu { display: flex; gap: 25px; list-style: none; }
        .nav-menu a { color: rgba(255,255,255,0.85); text-decoration: none; font-weight: 500; font-size: 14px; transition: all 0.3s; }
        .nav-menu a:hover { color: white; }
        .nav-buttons { display: flex; gap: 10px; }
        .btn-nav { padding: 8px 18px; border-radius: 8px; font-weight: 600; font-size: 13px; text-decoration: none; transition: all 0.3s; display: flex; align-items: center; gap: 6px; }
        .btn-login { background: rgba(255,255,255,0.1); color: white; border: 1px solid rgba(255,255,255,0.2); }
        .btn-login:hover { background: rgba(255,255,255,0.2); }
        .btn-register { background: var(--naranja); color: white; border: 1px solid var(--naranja); }
        .btn-register:hover { background: #c26b05; }
        
        /* CATEGORIAS - RESPONSIVE */
        .categorias-bar { 
            display: flex; 
            justify-content: center; 
            gap: 40px; 
            padding: 50px 20px; 
            background: white; 
            border-bottom: 1px solid #eee;
            flex-wrap: wrap;
        }
        .cat-btn { 
            display: flex; 
            flex-direction: column; 
            align-items: center; 
            gap: 12px; 
            cursor: pointer; 
            text-decoration: none; 
            color: #333; 
            transition: all 0.3s; 
            min-width: 100px;
        }
        .cat-btn:hover { color: var(--azul); transform: translateY(-3px); }
        .cat-icon { 
            width: 70px; 
            height: 70px; 
            background: var(--gris); 
            border-radius: 50%; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            font-size: 28px; 
            transition: all 0.3s; 
        }
        .cat-btn:hover .cat-icon { background: var(--azul); color: white; }
        .cat-label { font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; text-align: center; }
        
        /* PRODUCTOS */
        .container { max-width: 1200px; margin: 0 auto; padding: 60px 20px; }
        .section-title { text-align: center; font-size: 28px; font-weight: 800; margin-bottom: 50px; text-transform: uppercase; color: var(--azul-oscuro); }
        
        .grid-prod { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 30px; }
        .prod-card { text-decoration: none; color: inherit; display: block; background: white; border-radius: 12px; overflow: hidden; transition: all 0.3s; border: 1px solid #eee; }
        .prod-card:hover { transform: translateY(-8px); box-shadow: 0 15px 40px rgba(0,0,0,0.12); }
        .prod-img { width: 100%; height: 300px; object-fit: cover; background: var(--gris); }
        .prod-info { padding: 20px; }
        .prod-cat { font-size: 11px; color: #666; text-transform: uppercase; font-weight: 700; margin-bottom: 8px; }
        .prod-name { font-size: 16px; font-weight: 700; margin-bottom: 12px; color: var(--azul-oscuro); }
        .prod-price { font-size: 22px; font-weight: 800; color: var(--verde); }
        .prod-price .old { text-decoration: line-through; color: #999; font-size: 14px; margin-left: 8px; }
        .badge { display: inline-block; background: var(--naranja); color: white; padding: 4px 12px; font-size: 11px; font-weight: 700; text-transform: uppercase; border-radius: 20px; margin-bottom: 10px; }
        
        .empty-msg { text-align: center; padding: 80px 20px; color: #666; grid-column: 1/-1; }
        .empty-msg i { font-size: 64px; margin-bottom: 20px; opacity: 0.3; }
        
        /* MOBILE MENU */
        .menu-toggle { display: none; background: none; border: none; color: white; font-size: 24px; cursor: pointer; }
        .mobile-menu { display: none; position: fixed; top: 67px; left: 0; right: 0; background: var(--azul-oscuro); padding: 20px; z-index: 999; }
        .mobile-menu.activo { display: block; }
        .mobile-menu a { display: block; color: white; text-decoration: none; padding: 12px 0; border-bottom: 1px solid rgba(255,255,255,0.1); }
        
        /* RESPONSIVE MEJORADO */
        @media (max-width: 768px) {
            .navbar { padding: 15px 20px; }
            .nav-menu, .nav-buttons { display: none; }
            .menu-toggle { display: block; }
            
            /* Categorias en móvil - Scroll horizontal */
            .categorias-bar { 
                gap: 25px; 
                padding: 30px 15px;
                overflow-x: auto;
                justify-content: flex-start;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: none;
                -ms-overflow-style: none;
            }
            .categorias-bar::-webkit-scrollbar { 
                display: none; 
            }
            .cat-btn { 
                min-width: 90px;
                flex-shrink: 0;
            }
            .cat-icon { 
                width: 65px; 
                height: 65px; 
                font-size: 26px; 
            }
            .cat-label { 
                font-size: 11px; 
            }
            
            .grid-prod { grid-template-columns: repeat(2, 1fr); gap: 15px; }
            .prod-img { height: 200px; }
            .section-title { font-size: 22px; margin-bottom: 30px; }
            .container { padding: 30px 15px; }
        }
        
        @media (max-width: 480px) {
            .grid-prod { grid-template-columns: 1fr; }
            .cat-icon { 
                width: 60px; 
                height: 60px; 
                font-size: 24px; 
            }
            .cat-btn { min-width: 80px; }
        }
    </style>
</head>
<body>

    <!-- NAVBAR IGUAL AL INDEX -->
    <nav class="navbar">
        <a href="index.php" class="logo">La Guardia FC</a>
        
        <ul class="nav-menu">
            <li><a href="index.php">Inicio</a></li>
            <li><a href="index.php#historia">Historia</a></li>
            <li><a href="index.php#partidos">Partidos</a></li>
            <li><a href="noticias.php">Noticias</a></li>
            <li><a href="tienda.php" style="color: white;">Tienda</a></li>
            <li><a href="index.php#galeria">Galeria</a></li>
            <li><a href="index.php#testimonios">Testimonios</a></li>
        </ul>
        
        <div class="nav-buttons">
            <a href="login.php" class="btn-nav btn-login">
                <i class="fas fa-sign-in-alt"></i> Iniciar Sesion
            </a>
            <a href="registro.php" class="btn-nav btn-register">
                <i class="fas fa-user-plus"></i> Registrarse
            </a>
        </div>
        
        <button class="menu-toggle" onclick="toggleMobileMenu()">
            <i class="fas fa-bars"></i>
        </button>
    </nav>
    
    <div class="mobile-menu" id="mobileMenu">
        <a href="index.php">Inicio</a>
        <a href="index.php#historia">Historia</a>
        <a href="index.php#partidos">Partidos</a>
        <a href="noticias.php">Noticias</a>
        <a href="tienda.php">Tienda</a>
        <a href="index.php#galeria">Galeria</a>
        <a href="index.php#testimonios">Testimonios</a>
        <a href="login.php">Iniciar Sesion</a>
        <a href="registro.php">Registrarse</a>
    </div>

    <!-- CATEGORIAS -->
    <div class="categorias-bar">
        <a href="tienda.php?cat=Uniforme" class="cat-btn">
            <div class="cat-icon"><i class="fas fa-tshirt"></i></div>
            <span class="cat-label">Uniforme</span>
        </a>
        <a href="tienda.php?cat=Polera" class="cat-btn">
            <div class="cat-icon"><i class="fas fa-user"></i></div>
            <span class="cat-label">Poleras</span>
        </a>
        <a href="tienda.php?cat=Buzo" class="cat-btn">
            <div class="cat-icon"><i class="fas fa-mitten"></i></div>
            <span class="cat-label">Buzos</span>
        </a>
        <a href="tienda.php?cat=Campera" class="cat-btn">
            <div class="cat-icon"><i class="fas fa-vest"></i></div>
            <span class="cat-label">Camperas</span>
        </a>
        <a href="tienda.php?cat=Gorra" class="cat-btn">
            <div class="cat-icon"><i class="fas fa-hat-baseball"></i></div>
            <span class="cat-label">Gorras</span>
        </a>
    </div>

    <!-- PRODUCTOS -->
    <div class="container">
        <h2 class="section-title">
            <?php 
            if(isset($_GET['cat'])) {
                echo htmlspecialchars($_GET['cat']);
            } else {
                echo 'Productos Destacados';
            }
            ?>
        </h2>
        
        <div class="grid-prod">
            <?php 
            $prod_mostrar = $productos;
            if(isset($_GET['cat'])) {
                $cat_filtro = $_GET['cat'];
                $prod_mostrar = array_filter($productos, function($p) use ($cat_filtro) {
                    return $p['categoria'] === $cat_filtro;
                });
            }
            
            if(empty($prod_mostrar)): 
            ?>
                <div class="empty-msg">
                    <i class="fas fa-search"></i>
                    <p>No hay productos en esta categoria</p>
                </div>
            <?php else: 
                foreach($prod_mostrar as $p): 
                    $oferta = !empty($p['precio_oferta']) && $p['precio_oferta'] < $p['precio'];
            ?>
            <a href="https://wa.me/591XXXXXXXX?text=Hola quiero comprar: <?php echo urlencode($p['nombre']); ?>" class="prod-card" target="_blank">
                <img src="<?php echo !empty($p['imagen_principal']) ? $p['imagen_principal'] : 'uploads/productos/default.jpg'; ?>" class="prod-img" alt="<?php echo htmlspecialchars($p['nombre']); ?>">
                <div class="prod-info">
                    <?php if($oferta): ?> <span class="badge">Oferta</span> <?php endif; ?>
                    <div class="prod-cat"><?php echo htmlspecialchars($p['categoria']); ?></div>
                    <div class="prod-name"><?php echo htmlspecialchars($p['nombre']); ?></div>
                    <div class="prod-price">
                        Bs <?php echo number_format($oferta ? $p['precio_oferta'] : $p['precio'], 2); ?>
                        <?php if($oferta): ?> <span class="old">Bs <?php echo number_format($p['precio'], 2); ?></span> <?php endif; ?>
                    </div>
                </div>
            </a>
            <?php 
                endforeach; 
            endif; 
            ?>
        </div>
    </div>

    <script>
        function toggleMobileMenu() {
            document.getElementById('mobileMenu').classList.toggle('activo');
        }
    </script>

</body>
</html>