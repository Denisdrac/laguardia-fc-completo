-- Crear base de datos
CREATE DATABASE IF NOT EXISTS laguardia_fc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE laguardia_fc;

-- TABLA: CLUBS
CREATE TABLE IF NOT EXISTS clubs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    slug VARCHAR(100) UNIQUE NOT NULL,
    logo VARCHAR(255),
    colores_primario VARCHAR(7) DEFAULT '#00A8E8',
    colores_secundario VARCHAR(7) DEFAULT '#009B4D',
    colores_acento VARCHAR(7) DEFAULT '#FF6B35',
    historia TEXT,
    fundacion DATE,
    estadio VARCHAR(100),
    direccion VARCHAR(255),
    telefono VARCHAR(20),
    email VARCHAR(100),
    facebook VARCHAR(255),
    instagram VARCHAR(255),
    twitter VARCHAR(255),
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: USERS
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    club_id INT NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('super_admin', 'club_admin', 'entrenador', 'jugador') NOT NULL,
    nombre VARCHAR(50) NOT NULL,
    apellido VARCHAR(50) NOT NULL,
    avatar VARCHAR(255),
    fecha_nacimiento DATE,
    telefono VARCHAR(20),
    genero ENUM('M', 'F') DEFAULT 'M',
    idioma_preferido ENUM('es', 'en') DEFAULT 'es',
    tema_preferido ENUM('light', 'dark') DEFAULT 'light',
    activo TINYINT(1) DEFAULT 1,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    INDEX idx_club_role (club_id, role),
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: JUGADORES
CREATE TABLE IF NOT EXISTS players (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    club_id INT NOT NULL,
    numero_camiseta VARCHAR(5),
    posicion ENUM('portero', 'defensa', 'centrocampista', 'delantero') NOT NULL,
    posicion_especifica VARCHAR(50),
    altura DECIMAL(4,2),
    peso_actual DECIMAL(5,2),
    pie_preferido ENUM('derecho', 'izquierdo', 'ambos') DEFAULT 'derecho',
    fecha_registro DATE NOT NULL,
    estado ENUM('activo', 'lesionado', 'sancionado', 'inactivo') DEFAULT 'activo',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    INDEX idx_club_posicion (club_id, posicion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: WEIGHT_LOGS
CREATE TABLE IF NOT EXISTS weight_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    peso DECIMAL(5,2) NOT NULL,
    imc DECIMAL(5,2),
    grasa_corporal DECIMAL(5,2),
    masa_muscular DECIMAL(5,2),
    fecha_medicion DATE NOT NULL,
    notas TEXT,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_player_fecha (player_id, fecha_medicion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: EXERCISES
CREATE TABLE IF NOT EXISTS exercises (
    id VARCHAR(10) PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    name_es VARCHAR(255),
    category ENUM('fuerza', 'potencia', 'velocidad', 'peso', 'reaccion') NOT NULL,
    subcategory VARCHAR(100),
    bodyPart VARCHAR(50),
    equipment VARCHAR(50),
    target VARCHAR(50),
    secondaryMuscles TEXT,
    instructions TEXT,
    instructions_es TEXT,
    gifUrl VARCHAR(255),
    videoUrl VARCHAR(255),
    difficulty ENUM('principiante', 'intermedio', 'avanzado') DEFAULT 'intermedio',
    is_weight_equipment TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_category (category),
    INDEX idx_equipment (equipment),
    INDEX idx_bodypart (bodyPart)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: DIETS
CREATE TABLE IF NOT EXISTS diets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    coach_id INT NOT NULL,
    tipo ENUM('fuerza', 'potencia', 'velocidad', 'bajar_peso', 'mantenimiento') NOT NULL,
    duracion ENUM('10', '20', '30') NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    calorias_objetivo INT,
    proteinas_gramos INT,
    carbohidratos_gramos INT,
    grasas_gramos INT,
    agua_litros DECIMAL(3,1),
    activa TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_player_activa (player_id, activa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: DIET_MEALS
CREATE TABLE IF NOT EXISTS diet_meals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    diet_id INT NOT NULL,
    dia_numero INT NOT NULL,
    tipo_comida ENUM('desayuno', 'media_manana', 'almuerzo', 'merienda', 'cena') NOT NULL,
    nombre_plato VARCHAR(255) NOT NULL,
    nombre_plato_en VARCHAR(255),
    descripcion TEXT,
    descripcion_en TEXT,
    calorias INT,
    proteinas DECIMAL(5,1),
    carbohidratos DECIMAL(5,1),
    grasas DECIMAL(5,1),
    hora_sugerida TIME,
    FOREIGN KEY (diet_id) REFERENCES diets(id) ON DELETE CASCADE,
    INDEX idx_diet_dia (diet_id, dia_numero)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: ROUTINES
CREATE TABLE IF NOT EXISTS routines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    coach_id INT NOT NULL,
    club_id INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    nombre_en VARCHAR(100),
    objetivo ENUM('fuerza', 'potencia', 'velocidad', 'resistencia', 'peso', 'reaccion') NOT NULL,
    tipo_lugar ENUM('gimnasio', 'cancha', 'mixto') DEFAULT 'gimnasio',
    descripcion TEXT,
    descripcion_en TEXT,
    fecha_inicio DATE,
    fecha_fin DATE,
    dias_semana VARCHAR(20),
    activa TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    INDEX idx_player_activa (player_id, activa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: ROUTINE_EXERCISES
CREATE TABLE IF NOT EXISTS routine_exercises (
    id INT AUTO_INCREMENT PRIMARY KEY,
    routine_id INT NOT NULL,
    exercise_id VARCHAR(10) NOT NULL,
    orden INT NOT NULL,
    series INT NOT NULL,
    repeticiones VARCHAR(20),
    descanso_segundos INT,
    peso_sugerido DECIMAL(5,2),
    notas TEXT,
    notas_en TEXT,
    FOREIGN KEY (routine_id) REFERENCES routines(id) ON DELETE CASCADE,
    FOREIGN KEY (exercise_id) REFERENCES exercises(id) ON DELETE CASCADE,
    INDEX idx_routine_orden (routine_id, orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: ATTENDANCE
CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    coach_id INT NOT NULL,
    club_id INT NOT NULL,
    fecha DATE NOT NULL,
    hora TIME,
    tipo ENUM('entrenamiento', 'partido', 'charla', 'evaluacion') NOT NULL,
    estado ENUM('presente', 'ausente', 'tarde', 'justificado') NOT NULL,
    notas TEXT,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    INDEX idx_fecha_club (fecha, club_id),
    INDEX idx_player_fecha (player_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: POSTS (Red Social)
CREATE TABLE IF NOT EXISTS posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    club_id INT NOT NULL,
    exercise_id VARCHAR(10) NULL,
    contenido TEXT NOT NULL,
    tipo ENUM('texto', 'foto', 'video', 'logro') DEFAULT 'texto',
    imagen_url VARCHAR(255),
    video_url VARCHAR(255),
    ubicacion VARCHAR(100),
    privacidad ENUM('publico', 'club', 'privado') DEFAULT 'publico',
    likes_count INT DEFAULT 0,
    comments_count INT DEFAULT 0,
    estado_moderacion ENUM('pendiente', 'aprobado', 'rechazado') DEFAULT 'aprobado',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (exercise_id) REFERENCES exercises(id) ON DELETE SET NULL,
    INDEX idx_club_fecha (club_id, created_at DESC),
    INDEX idx_user_fecha (user_id, created_at DESC),
    FULLTEXT idx_search (contenido)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: LIKES
CREATE TABLE IF NOT EXISTS likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_like (post_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: COMMENTS
CREATE TABLE IF NOT EXISTS comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT NOT NULL,
    parent_id INT NULL,
    contenido TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_id) REFERENCES comments(id) ON DELETE CASCADE,
    INDEX idx_post_fecha (post_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: COGNITIVE_EXAMS
CREATE TABLE IF NOT EXISTS cognitive_exams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    coach_id INT NOT NULL,
    tipo ENUM('reaccion', 'memoria', 'atencion', 'decision', 'personalizado') NOT NULL,
    nombre_personalizado VARCHAR(100),
    nombre_personalizado_en VARCHAR(100),
    puntaje_total DECIMAL(5,2),
    tiempo_reaccion_ms INT,
    precision_porcentaje DECIMAL(5,2),
    detalles JSON,
    fecha_realizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_player_fecha (player_id, fecha_realizacion),
    INDEX idx_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: NEWS
CREATE TABLE IF NOT EXISTS news (
    id INT AUTO_INCREMENT PRIMARY KEY,
    club_id INT NOT NULL,
    author_id INT NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    titulo_en VARCHAR(255),
    slug VARCHAR(255) UNIQUE NOT NULL,
    resumen TEXT,
    resumen_en TEXT,
    contenido LONGTEXT NOT NULL,
    contenido_en LONGTEXT,
    imagen_principal VARCHAR(255),
    galeria JSON,
    categoria ENUM('noticia', 'partido', 'entrenamiento', 'evento', 'historia') DEFAULT 'noticia',
    destacado TINYINT(1) DEFAULT 0,
    visitas INT DEFAULT 0,
    publicado TINYINT(1) DEFAULT 0,
    fecha_publicacion TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_club_publicado (club_id, publicado),
    INDEX idx_fecha_pub (fecha_publicacion DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLA: PROGRESS
CREATE TABLE IF NOT EXISTS progress (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    tipo_metrica ENUM('peso', 'fuerza', 'velocidad', 'resistencia', 'potencia', 'cognitivo') NOT NULL,
    nombre_prueba VARCHAR(100),
    nombre_prueba_en VARCHAR(100),
    valor_anterior DECIMAL(10,2),
    valor_nuevo DECIMAL(10,2),
    unidad VARCHAR(20),
    porcentaje_mejora DECIMAL(5,2),
    fecha_evaluacion DATE NOT NULL,
    notas TEXT,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_player_tipo (player_id, tipo_metrica)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- DATOS INICIALES - CLUB LA GUARDIA FC
INSERT INTO clubs (nombre, slug, logo, colores_primario, colores_secundario, colores_acento, historia, fundacion, estadio) VALUES
('Club Deportivo La Guardia F.C.', 'la-guardia-fc', 'uploads/clubs/logo_laguardia.png', '#00A8E8', '#009B4D', '#FF6B35', 
'Club Deportivo La Guardia F.C. es un club de fútbol comprometido con el desarrollo deportivo y formativo de jóvenes talentos.', 
'2020-01-15', 'Estadio Municipal La Guardia');

-- USUARIO SUPER ADMIN
INSERT INTO users (club_id, email, password, role, nombre, apellido, idioma_preferido, tema_preferido) VALUES
(1, 'admin@laguardia-fc.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'super_admin', 'Administrador', 'Sistema', 'es', 'light');
-- Password por defecto: password