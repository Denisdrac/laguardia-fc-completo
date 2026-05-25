<?php
// FORZAR UTF-8 - SOLO LETRAS CORRECTAS
header('Content-Type: text/html; charset=utf-8');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

try {
    require_once 'config/config.php';
    $pdo = getDBConnection();
    $pdo->exec("SET NAMES utf8mb4");
    
    $stmt = $pdo->query("SELECT * FROM noticias WHERE estado = 'activo' ORDER BY fecha_publicacion DESC");
    $noticias = $stmt->fetchAll();
    
} catch(Exception $e) {
    $noticias = array();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Noticias - La Guardia FC</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --azul: #1e5f8e; --azul-oscuro: #0d3b5c; --verde: #1b6b42; --naranja: #d97706; --gris: #f8fafc; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: var(--gris); color: #1e293b; }
        
        .top-bar { background: var(--azul-oscuro); padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; color: white; position: relative; z-index: 100; }
        .top-bar .logo { font-weight: 800; font-size: 18px; }
        .top-nav { display: flex; gap: 20px; }
        .top-nav a { color: rgba(255,255,255,0.8); text-decoration: none; font-size: 14px; transition: color 0.3s; }
        .top-nav a:hover { color: white; }
        .top-nav a.active { color: white; border-bottom: 2px solid var(--naranja); padding-bottom: 2px; }
        
        .menu-toggle { display: none; background: none; border: none; color: white; font-size: 24px; cursor: pointer; padding: 5px; z-index: 1001; }
        
        .mobile-menu { display: none; position: fixed; top: 60px; right: 0; left: 0; background: var(--azul-oscuro); padding: 20px; z-index: 1000; box-shadow: 0 4px 20px rgba(0,0,0,0.3); }
        .mobile-menu.activo { display: block; }
        .mobile-menu a { display: block; color: white; text-decoration: none; padding: 12px 0; border-bottom: 1px solid rgba(255,255,255,0.1); font-size: 15px; }
        .mobile-menu a:hover { background: rgba(255,255,255,0.05); padding-left: 10px; }
        
        .hero-noticias { background: linear-gradient(135deg, var(--azul-oscuro), var(--verde)); padding: 60px 20px 40px; text-align: center; color: white; }
        .hero-noticias h1 { font-size: 32px; font-weight: 800; margin-bottom: 10px; }
        
        .container { max-width: 1100px; margin: 0 auto; padding: 40px 20px; }
        .grid-noticias { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 28px; }
        
        .noticia-card { background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.08); transition: transform 0.3s; cursor: pointer; }
        .noticia-card:hover { transform: translateY(-6px); box-shadow: 0 15px 40px rgba(0,0,0,0.12); }
        .noticia-img { width: 100%; height: 200px; object-fit: cover; }
        .noticia-body { padding: 24px; }
        .noticia-tag { display: inline-block; padding: 4px 12px; background: #dbeafe; color: var(--azul); border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; margin-bottom: 12px; }
        .noticia-title { font-size: 18px; font-weight: 700; margin-bottom: 10px; color: var(--azul-oscuro); line-height: 1.3; }
        .noticia-excerpt { font-size: 14px; color: #64748b; line-height: 1.6; margin-bottom: 16px; }
        .noticia-footer { display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: #94a3b8; }
        .btn-leer { color: var(--naranja); font-weight: 700; text-decoration: none; }
        
        /* MODAL - IGUAL EN MOVIL Y DESKTOP */
        .modal { 
            display: none; 
            position: fixed; 
            top: 0; left: 0; right: 0; bottom: 0; 
            background: rgba(0,0,0,0.85); 
            z-index: 2000; 
            align-items: center; 
            justify-content: center; 
            padding: 20px; 
            backdrop-filter: blur(5px); 
        }
        .modal.activo { display: flex; }
        
        .modal-content { 
            background: white; 
            border-radius: 24px; 
            max-width: 500px; 
            width: 100%; 
            max-height: 90vh; 
            overflow-y: auto; 
            position: relative; 
            box-shadow: 0 25px 60px rgba(0,0,0,0.3);
            margin: auto;
        }
        
        .modal-close { 
            position: absolute; 
            top: 16px; 
            right: 16px; 
            background: rgba(0,0,0,0.6); 
            color: white; 
            border: none; 
            width: 40px; height: 40px; 
            border-radius: 50%; 
            cursor: pointer; 
            z-index: 10; 
            font-size: 20px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            transition: background 0.3s; 
        }
        .modal-close:hover { background: rgba(0,0,0,0.8); }
        
        .modal-header-img { 
            width: 100%; 
            height: 250px; 
            object-fit: cover; 
            border-radius: 24px 24px 0 0; 
        }
        
        .modal-body { padding: 24px; }
        .modal-meta { display: flex; gap: 12px; align-items: center; margin-bottom: 16px; flex-wrap: wrap; }
        .modal-cat { background: #dbeafe; color: var(--azul); padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .modal-fecha { color: #64748b; font-size: 13px; display: flex; align-items: center; gap: 6px; }
        .modal-title { font-size: 22px; font-weight: 800; color: var(--azul-oscuro); margin-bottom: 16px; line-height: 1.3; }
        .modal-text { font-size: 15px; line-height: 1.8; color: #334155; margin-bottom: 24px; white-space: pre-wrap; }
        
        /* VIDEO EMBED DIRECTO */
        .video-embed-container {
            margin-top: 20px;
            border-radius: 16px;
            overflow: hidden;
            background: #000;
        }
        
        .video-embed-container iframe,
        .video-embed-container video,
        .video-embed-container embed,
        .video-embed-container object {
            width: 100%;
            min-height: 300px;
            border: none;
        }
        
        /* VIDEO CON MINIATURA */
        .video-container { margin-top: 20px; }
        .video-label { font-size: 14px; font-weight: 700; color: var(--azul-oscuro); margin-bottom: 12px; display: flex; align-items: center; gap: 8px; }
        .video-label i { color: var(--naranja); }
        
        .video-thumbnail-wrapper {
            position: relative;
            width: 100%;
            padding-bottom: 56.25%;
            height: 0;
            overflow: hidden;
            border-radius: 16px;
            cursor: pointer;
            box-shadow: 0 8px 30px rgba(0,0,0,0.2);
            background: #000;
        }
        
        .video-thumbnail-wrapper img {
            position: absolute;
            top: 0; left: 0;
            width: 100%; height: 100%;
            object-fit: cover;
            opacity: 0.9;
            transition: opacity 0.3s;
        }
        
        .video-thumbnail-wrapper:hover img { opacity: 0.7; }
        
        .video-play-overlay {
            position: absolute;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            width: 70px; height: 70px;
            background: rgba(217, 119, 6, 0.95);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.4);
            transition: all 0.3s;
            z-index: 2;
        }
        
        .video-thumbnail-wrapper:hover .video-play-overlay {
            transform: translate(-50%, -50%) scale(1.1);
            background: var(--naranja);
        }
        
        .video-play-overlay i {
            color: white;
            font-size: 28px;
            margin-left: 5px;
        }
        
        /* MODAL DE VIDEO */
        .video-modal {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.95);
            z-index: 3000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .video-modal.activo { display: flex; }
        
        .video-modal-wrapper {
            position: relative;
            width: 100%;
            max-width: 600px;
        }
        
        .video-modal-close {
            position: absolute;
            top: -45px;
            right: 0;
            background: rgba(255,255,255,0.2);
            color: white;
            border: none;
            width: 40px; height: 40px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
            z-index: 10;
        }
        .video-modal-close:hover {
            background: rgba(255,255,255,0.3);
            transform: rotate(90deg);
        }
        
        .video-responsive {
            position: relative;
            padding-bottom: 56.25%;
            height: 0;
            overflow: hidden;
            max-width: 100%;
            background: #000;
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.5);
        }
        
        .video-responsive iframe {
            position: absolute;
            top: 0; left: 0;
            width: 100%;
            height: 100%;
            border: 0;
        }
        
        /* RESPONSIVE - IGUAL EN TODOS LADOS */
        @media (max-width: 768px) {
            .top-nav { display: none; }
            .menu-toggle { display: block; }
            .grid-noticias { grid-template-columns: 1fr; }
            .hero-noticias h1 { font-size: 26px; }
            .modal-content { border-radius: 20px; }
            .modal-header-img { height: 200px; }
            .modal-body { padding: 20px; }
            .modal-title { font-size: 20px; }
        }
    </style>
</head>
<body>

    <div class="top-bar">
        <div class="logo">La Guardia FC</div>
        <nav class="top-nav">
            <a href="index.php">Inicio</a>
            <a href="index.php#historia">Historia</a>
            <a href="index.php#partidos">Partidos</a>
            <a href="noticias.php" class="active">Noticias</a>
            <a href="index.php#productos">Productos</a>
            <a href="login.php">Iniciar Sesion</a>
        </nav>
        <button class="menu-toggle" onclick="toggleMobileMenu()">
            <i class="fas fa-bars"></i>
        </button>
    </div>

    <div class="mobile-menu" id="mobileMenu">
        <a href="index.php">Inicio</a>
        <a href="index.php#historia">Historia</a>
        <a href="index.php#partidos">Partidos</a>
        <a href="noticias.php">Noticias</a>
        <a href="index.php#productos">Productos</a>
        <a href="login.php">Iniciar Sesion</a>
    </div>

    <section class="hero-noticias">
        <h1>Noticias y Novedades</h1>
        <p>Mantente al dia con todo lo que sucede en nuestro club</p>
    </section>

    <div class="container">
        <div class="grid-noticias">
            <?php if(empty($noticias)): ?>
            <div style="grid-column: 1/-1; text-align: center; padding: 60px; color: #64748b;">
                <i class="fas fa-newspaper" style="font-size: 48px; margin-bottom: 16px; opacity: 0.3;"></i>
                <p>Aun no hay noticias publicadas</p>
            </div>
            <?php else: ?>
                <?php foreach($noticias as $n): 
                    $excerpt = mb_substr(strip_tags($n['contenido']), 0, 100) . '...';
                    $tieneVideoEmbed = !empty($n['video_embed_code']);
                    $tieneVideoLink = !empty($n['video_link']);
                ?>
                <div class="noticia-card" onclick="abrirNoticia(<?php echo $n['id']; ?>, '<?php echo addslashes($n['titulo']); ?>', '<?php echo addslashes($n['contenido']); ?>', '<?php echo addslashes($n['imagen'] ?? ''); ?>', '<?php echo addslashes($n['video_link'] ?? ''); ?>', <?php echo $tieneVideoEmbed ? 'true' : 'false'; ?>, '<?php echo date('d/m/Y', strtotime($n['fecha_publicacion'])); ?>', '<?php echo $n['categoria']; ?>')">
                    <img src="<?php echo !empty($n['imagen']) ? $n['imagen'] : 'uploads/noticias/default.jpg'; ?>" class="noticia-img" alt="">
                    <div class="noticia-body">
                        <span class="noticia-tag"><?php echo $n['categoria']; ?></span>
                        <h3 class="noticia-title"><?php echo htmlspecialchars($n['titulo']); ?></h3>
                        <p class="noticia-excerpt"><?php echo $excerpt; ?></p>
                        <div class="noticia-footer">
                            <span><i class="fas fa-calendar"></i> <?php echo date('d/m/Y', strtotime($n['fecha_publicacion'])); ?></span>
                            <span class="btn-leer">Leer mas <i class="fas fa-arrow-right"></i></span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- MODAL LECTURA -->
    <div class="modal" id="modalNoticia">
        <div class="modal-content">
            <button class="modal-close" onclick="cerrarModal()"><i class="fas fa-times"></i></button>
            <img id="modal-img" src="" class="modal-header-img" alt="">
            <div class="modal-body">
                <div class="modal-meta">
                    <span class="modal-cat" id="modal-cat"></span>
                    <span class="modal-fecha"><i class="fas fa-calendar"></i> <span id="modal-fecha"></span></span>
                </div>
                <h2 class="modal-title" id="modal-titulo"></h2>
                <div class="modal-text" id="modal-text"></div>
                
                <!-- VIDEO EMBED CODE DIRECTO -->
                <?php foreach($noticias as $n): if(!empty($n['video_embed_code'])): ?>
                <div id="video-embed-<?php echo $n['id']; ?>" class="video-embed-container" style="display:none;" onclick="event.stopPropagation();">
                    <?php echo $n['video_embed_code']; ?>
                </div>
                <?php endif; endforeach; ?>
                
                <!-- VIDEO CON MINIATURA (FALLBACK) -->
                <div id="video-section" class="video-container" style="display:none;">
                    <div class="video-label">
                        <i class="fas fa-play-circle"></i>
                        <span>Ver Video</span>
                    </div>
                    <div class="video-thumbnail-wrapper" onclick="abrirVideoModal(event)">
                        <img id="video-thumb" src="" alt="Video Thumbnail">
                        <div class="video-play-overlay">
                            <i class="fas fa-play"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL VIDEO -->
    <div class="video-modal" id="videoModal">
        <div class="video-modal-wrapper">
            <button class="video-modal-close" onclick="cerrarVideoModal()"><i class="fas fa-times"></i></button>
            <div class="video-responsive">
                <iframe id="videoIframe" src="" allowfullscreen allow="autoplay; encrypted-media"></iframe>
            </div>
        </div>
    </div>

    <script>
        var videoUrlGlobal = '';
        var currentNoticiaId = null;
        
        function toggleMobileMenu() {
            document.getElementById('mobileMenu').classList.toggle('activo');
        }
        
        function obtenerEmbedUrl(url) {
            if (!url) return '';
            
            var ytMatch = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/);
            if (ytMatch) {
                return 'https://www.youtube.com/embed/' + ytMatch[1] + '?autoplay=1&rel=0&modestbranding=1';
            }
            
            if (url.includes('youtube.com/shorts/')) {
                var id = url.split('/shorts/')[1].split('?')[0].split('/')[0];
                return 'https://www.youtube.com/embed/' + id + '?autoplay=1';
            }
            
            if (url.includes('facebook.com')) {
                return 'https://www.facebook.com/plugins/video.php?href=' + encodeURIComponent(url) + '&autoplay=true&show_text=false&width=560';
            }
            
            return url;
        }
        
        function abrirNoticia(id, titulo, contenido, imagen, video, tieneVideoEmbed, fecha, cat) {
            currentNoticiaId = id;
            document.getElementById('modal-titulo').textContent = titulo;
            document.getElementById('modal-text').innerHTML = contenido.replace(/\n/g, '<br>');
            document.getElementById('modal-fecha').textContent = fecha;
            document.getElementById('modal-cat').textContent = cat;
            
            var imgSrc = imagen || 'uploads/noticias/default.jpg';
            document.getElementById('modal-img').src = imgSrc;
            
            videoUrlGlobal = video;
            
            document.querySelectorAll('.video-embed-container').forEach(function(el) {
                el.style.display = 'none';
            });
            document.getElementById('video-section').style.display = 'none';
            
            if (tieneVideoEmbed) {
                var embedDiv = document.getElementById('video-embed-' + id);
                if (embedDiv) {
                    embedDiv.style.display = 'block';
                }
            } else if (video) {
                var thumbImg = document.getElementById('video-thumb');
                var videoId = '';
                
                var ytMatch = video.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
                if (ytMatch) {
                    videoId = ytMatch[1];
                    thumbImg.src = 'https://img.youtube.com/vi/' + videoId + '/hqdefault.jpg';
                } else {
                    thumbImg.src = 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect fill="%231e3c72" width="100" height="100"/><text fill="white" x="50" y="50" text-anchor="middle" dy=".3em" font-size="40">▶</text></svg>';
                }
                thumbImg.style.display = 'block';
                document.getElementById('video-section').style.display = 'block';
            }
            
            document.getElementById('modalNoticia').classList.add('activo');
            document.body.style.overflow = 'hidden';
        }
        
        function cerrarModal() {
            document.getElementById('modalNoticia').classList.remove('activo');
            document.body.style.overflow = '';
            
            if (currentNoticiaId) {
                var embedDiv = document.getElementById('video-embed-' + currentNoticiaId);
                if (embedDiv) {
                    var iframe = embedDiv.querySelector('iframe');
                    if (iframe) {
                        var src = iframe.src;
                        iframe.src = '';
                        iframe.src = src;
                    }
                }
            }
        }
        
        function abrirVideoModal(event) {
            event.stopPropagation();
            
            if (!videoUrlGlobal) return;
            
            var embedUrl = obtenerEmbedUrl(videoUrlGlobal);
            
            if (embedUrl) {
                document.getElementById('videoIframe').src = embedUrl;
                document.getElementById('videoModal').classList.add('activo');
            } else {
                window.open(videoUrlGlobal, '_blank');
            }
        }
        
        function cerrarVideoModal() {
            document.getElementById('videoModal').classList.remove('activo');
            document.getElementById('videoIframe').src = '';
        }
        
        document.getElementById('modalNoticia').addEventListener('click', function(e) { if (e.target === this) cerrarModal(); });
        document.getElementById('videoModal').addEventListener('click', function(e) { if (e.target === this) cerrarVideoModal(); });
        document.addEventListener('keydown', function(e) { if (e.key === 'Escape') { cerrarModal(); cerrarVideoModal(); } });
    </script>
</body>
</html>