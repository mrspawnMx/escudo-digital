-- Escudo Digital - estructura de la base de datos (MySQL 5.7+ / MariaDB 10.3+)
-- Se puede importar desde phpMyAdmin o ejecutar con setup.php.
-- No guarda el mensaje ni la URL analizada: solo un hash de la entrada y metadatos.

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tecnicos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alias VARCHAR(80) NOT NULL UNIQUE,
    nombre VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analisis (
    id CHAR(36) PRIMARY KEY,
    usuario_id INT UNSIGNED NULL,
    visitante_hash CHAR(64) NULL,
    tipo VARCHAR(10) NOT NULL,
    dominio VARCHAR(253) NULL,
    puntuacion TINYINT UNSIGNED NOT NULL,
    entrada_hash CHAR(64) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_analisis_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_analisis_usuario (usuario_id),
    INDEX idx_analisis_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS indicadores (
    id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(50) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL UNIQUE,
    peso TINYINT UNSIGNED NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analisis_indicador (
    analisis_id CHAR(36) NOT NULL,
    indicador_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (analisis_id, indicador_id),
    CONSTRAINT fk_ai_analisis FOREIGN KEY (analisis_id) REFERENCES analisis(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_indicador FOREIGN KEY (indicador_id) REFERENCES indicadores(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pruebas_gratis (
    ip_hash CHAR(64) PRIMARY KEY,
    analisis_id CHAR(36) NULL UNIQUE,
    usado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_prueba_analisis FOREIGN KEY (analisis_id) REFERENCES analisis(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reportes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    analisis_id CHAR(36) NULL,
    mensaje VARCHAR(500) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reporte_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_reporte_analisis FOREIGN KEY (analisis_id) REFERENCES analisis(id) ON DELETE SET NULL,
    INDEX idx_reporte_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS encuestas_satisfaccion (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    analisis_id CHAR(36) NULL,
    calificacion TINYINT UNSIGNED NOT NULL,
    comentario VARCHAR(500) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_encuesta_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_encuesta_analisis FOREIGN KEY (analisis_id) REFERENCES analisis(id) ON DELETE SET NULL,
    INDEX idx_encuesta_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO indicadores (clave, nombre, peso, activo) VALUES
    ('urgencia', 'Lenguaje de urgencia', 10, 1),
    ('bloqueo', 'Amenaza de bloqueo o sanción', 15, 1),
    ('credenciales', 'Solicitud de credenciales o códigos', 30, 1),
    ('pago', 'Solicitud de pago o datos financieros', 25, 1),
    ('datos_personales', 'Solicitud de datos personales', 20, 1),
    ('premio', 'Promesa de premio inesperado', 15, 1),
    ('http', 'HTTP sin cifrado', 10, 1),
    ('acortador', 'Acortador de URL', 20, 1),
    ('ip_dominio', 'Dirección IP como dominio', 20, 1),
    ('punycode', 'Punycode en el dominio', 20, 1),
    ('terminos_dominio', 'Términos sospechosos en el dominio', 15, 1),
    ('guiones', 'Tres o más guiones en el dominio', 10, 1),
    ('url_larga', 'URL muy larga', 10, 1),
    ('puerto', 'Puerto poco habitual', 10, 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), peso = VALUES(peso), activo = 1;
