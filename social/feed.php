<?php
require_once '../config/config.php';
if (!isLoggedIn()) redirect('../login.php');

$pdo = getDBConnection();
$club_id = $_SESSION['club_id'];
$user_id = $_SESSION['user_id'];

// Crear post
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_post'])) {
    $contenido = sanitize($_POST['contenido']);
    $privacidad = $_POST['privacidad'] ?? 'publico';
    $exercise_id = $_POST['exercise_id'] ?? null;
    
    if (!empty($contenido)) {
        // Moderación automática
        $palabras_prohibidas = ['insulto1', 'insulto2', 'spam'];
        $estado = 'aprobado';
        foreach ($palabras_prohibidas as $palabra) {
            if (stripos($contenido, $palabra) !== false) {
                $estado = 'pendiente';
                break;
            }
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO posts (user_id, club_id, exercise_id, contenido, privacidad, estado_moderacion)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $club_id, $exercise_id, $contenido, $privacidad, $estado]);
    }
}

// Like
if (isset($_GET['like']) && isset($_GET['post_id'])) {
    $post_id = (int)$_GET['post_id'];
    try {
        $pdo->prepare("INSERT INTO likes (post_id, user_id) VALUES (?, ?)")->execute([$post_id, $user_id]);
        $pdo->prepare("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?")->execute([$post_id]);
    } catch (Exception $e) {}
    header("Location: feed.php");
    exit();
}

// Comentar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_comment'])) {
    $post_id = (int)$_POST['post_id'];
    $contenido = sanitize($_POST['contenido']);
    if (!empty($contenido)) {
        $pdo->prepare("INSERT INTO comments (post_id, user_id, contenido) VALUES (?, ?, ?)")
            ->execute([$post_id, $user_id, $contenido]);
        $pdo->prepare("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?")
            ->execute([$post_id]);
    }
    header("Location: feed.php");
    exit();
}

// Obtener posts
$postsStmt = $pdo->prepare("
    SELECT p.*, u.nombre, u.apellido, u.avatar, e.name as exercise_name,
    (SELECT COUNT(*) FROM likes WHERE post_id = p.id) as total_likes,
    (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as total_comments,
    (SELECT COUNT(*) FROM likes WHERE post_id = p.id AND user_id = ?) as user_liked
    FROM posts p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN exercises e ON p.exercise_id = e.id
    WHERE p.club_id = ? AND p.privacidad = 'publico' AND p.estado_moderacion = 'aprobado'
    ORDER BY p.created_at DESC
    LIMIT 50
");
$postsStmt->execute([$user_id, $club_id]);
$posts = $postsStmt->fetchAll();

// Obtener comentarios
$commentsStmt = $pdo->prepare("
    SELECT c.*, u.nombre, u.apellido, u.avatar
    FROM comments c
    JOIN users u ON c.user_id = u.id
    WHERE c.post_id IN (SELECT id FROM posts WHERE club_id = ?)
    ORDER BY c.created_at ASC
");
$commentsStmt->execute([$club_id]);
$allComments = $commentsStmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="<?php echo getCurrentLanguage(); ?>" data-theme="light">
<head>
    <meta charset="UTF-8">
    <title><?php echo t('social'); ?> - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .post-card { margin-bottom: 1.5rem; border-radius: 15px; overflow: hidden; }
        .post-header { padding: 1rem; display: flex; align-items: center; gap: 1rem; }
        .post-avatar { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 3px solid var(--color-primary); }
        .post-body { padding: 1rem; }
        .post-actions { padding: 0.75rem 1rem; border-top: 1px solid var(--border-color); display: flex; gap: 1rem; }
        .post-action { flex: 1; text-align: center; padding: 0.5rem; cursor: pointer; border-radius: 8px; transition: all 0.2s; }
        .post-action:hover { background: var(--bg-secondary); }
        .post-action.liked { color: #e74c3c; }
        .comments-section { padding: 1rem; background: var(--bg-secondary); max-height: 300px; overflow-y: auto; }
        .comment { display: flex; gap: 0.75rem; margin-bottom: 1rem; padding: 0.75rem; background: var(--card-bg); border-radius: 10px; }
        .comment-avatar { width: 35px; height: 35px; border-radius: 50%; }
        .create-post { border-radius: 15px; padding: 1.5rem; margin-bottom: 2rem; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg" style="background: linear-gradient(135deg, var(--color-primary), var(--color-secondary));">
        <div class="container">
            <a class="navbar-brand text-white" href="../index.php"><?php echo SITE_NAME; ?></a>
            <div class="d-flex gap-2">
                <a href="../player/dashboard.php" class="btn btn-outline-light btn-sm"><?php echo t('dashboard'); ?></a>
                <button class="theme-toggle btn-sm" onclick="toggleTheme()"><i class="fas fa-moon"></i></button>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <h2 class="mb-4"><i class="fas fa-users me-2"></i><?php echo t('social'); ?></h2>
        
        <!-- Crear Post -->
        <div class="card create-post">
            <form method="POST">
                <div class="mb-3">
                    <textarea name="contenido" class="form-control" rows="3" placeholder="<?php echo t('write_post'); ?>" required></textarea>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <select name="privacidad" class="form-select" style="width: auto;">
                        <option value="publico">Público</option>
                        <option value="club">Solo mi club</option>
                    </select>
                    <button type="submit" name="create_post" class="btn btn-primary">
                        <i class="fas fa-paper-plane me-2"></i><?php echo t('publish'); ?>
                    </button>
                </div>
            </form>
        </div>

        <!-- Feed -->
        <div class="posts-feed">
            <?php foreach ($posts as $post): ?>
            <div class="card post-card">
                <div class="post-header">
                    <img src="<?php echo $post['avatar'] ?? '../assets/images/default-avatar.png'; ?>" class="post-avatar" alt="Avatar">
                    <div>
                        <h6 class="mb-0"><?php echo htmlspecialchars($post['nombre'] . ' ' . $post['apellido']); ?></h6>
                        <small class="text-muted"><?php echo date('d/m/Y H:i', strtotime($post['created_at'])); ?></small>
                        <?php if ($post['exercise_name']): ?>
                            <br><span class="badge bg-primary mt-1"><i class="fas fa-dumbbell me-1"></i><?php echo htmlspecialchars($post['exercise_name']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="post-body">
                    <p class="mb-0"><?php echo nl2br(htmlspecialchars($post['contenido'])); ?></p>
                </div>
                
                <div class="post-actions">
                    <div class="post-action <?php echo $post['user_liked'] ? 'liked' : ''; ?>" onclick="toggleLike(<?php echo $post['id']; ?>)">
                        <i class="<?php echo $post['user_liked'] ? 'fas' : 'far'; ?> fa-heart me-1"></i>
                        <?php echo $post['total_likes']; ?> <?php echo t('like'); ?>
                    </div>
                    <div class="post-action" onclick="toggleComments(<?php echo $post['id']; ?>)">
                        <i class="far fa-comment me-1"></i>
                        <?php echo $post['total_comments']; ?> <?php echo t('comment'); ?>
                    </div>
                    <div class="post-action">
                        <i class="fas fa-share me-1"></i><?php echo t('share'); ?>
                    </div>
                </div>
                
                <!-- Comentarios -->
                <div class="comments-section d-none" id="comments-<?php echo $post['id']; ?>">
                    <?php if (isset($allComments[$post['id']])): ?>
                        <?php foreach ($allComments[$post['id']] as $comment): ?>
                        <div class="comment">
                            <img src="<?php echo $comment['avatar'] ?? '../assets/images/default-avatar.png'; ?>" class="comment-avatar" alt="Avatar">
                            <div class="flex-grow-1">
                                <strong><?php echo htmlspecialchars($comment['nombre']); ?></strong>
                                <p class="mb-1 small"><?php echo htmlspecialchars($comment['contenido']); ?></p>
                                <small class="text-muted"><?php echo date('d/m H:i', strtotime($comment['created_at'])); ?></small>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <form method="POST" class="mt-3 d-flex gap-2">
                        <input type="hidden" name="post_id" value="<?php echo $post['id']; ?>">
                        <input type="text" name="contenido" class="form-control form-control-sm" placeholder="Escribe un comentario..." required>
                        <button type="submit" name="add_comment" class="btn btn-sm btn-primary"><i class="fas fa-paper-plane"></i></button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if (empty($posts)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                    <p class="text-muted">No hay publicaciones aún. ¡Sé el primero en publicar!</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleTheme() {
            const html = document.documentElement;
            const theme = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', theme);
            localStorage.setItem('theme', theme);
        }
        document.documentElement.setAttribute('data-theme', localStorage.getItem('theme') || 'light');
        
        function toggleLike(postId) {
            window.location.href = `feed.php?like=1&post_id=${postId}`;
        }
        
        function toggleComments(postId) {
            document.getElementById(`comments-${postId}`).classList.toggle('d-none');
        }
    </script>
</body>
</html>