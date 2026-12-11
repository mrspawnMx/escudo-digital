-- Escudo Digital - estructura de la base de datos (MariaDB 10.6+ / MySQL 8.0.16+)
-- Se puede importar desde phpMyAdmin o ejecutar con setup.php.
-- No guarda el mensaje ni la URL analizada: solo un hash de la entrada y metadatos.
-- Incluye llaves foráneas con ON DELETE / ON UPDATE y restricciones CHECK.

-- Personas con cuenta que analizan contenido y guardan su historial.
CREATE TABLE IF NOT EXISTS usuarios (
    id            INT UNSIGNED AUTO_INCREMENT,
    nombre        VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    activo        TINYINT(1)   NOT NULL DEFAULT 1,
    creado_en     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_usuarios PRIMARY KEY (id),
    CONSTRAINT uq_usuarios_email UNIQUE (email),
    CONSTRAINT ck_usuarios_nombre CHECK (CHAR_LENGTH(nombre) >= 2),
    CONSTRAINT ck_usuarios_email  CHECK (email LIKE '%_@_%._%'),
    CONSTRAINT ck_usuarios_activo CHECK (activo IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Personal del centro de control (consulta y actualiza; no genera análisis).
CREATE TABLE IF NOT EXISTS tecnicos (
    id            INT UNSIGNED AUTO_INCREMENT,
    alias         VARCHAR(80)  NOT NULL,
    nombre        VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    activo        TINYINT(1)   NOT NULL DEFAULT 1,
    creado_en     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_tecnicos PRIMARY KEY (id),
    CONSTRAINT uq_tecnicos_alias UNIQUE (alias),
    CONSTRAINT ck_tecnicos_alias  CHECK (CHAR_LENGTH(alias) >= 3),
    CONSTRAINT ck_tecnicos_activo CHECK (activo IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada evaluación de un mensaje o de una URL. No guarda el contenido, solo su huella SHA-256.
CREATE TABLE IF NOT EXISTS analisis (
    id             CHAR(36)         NOT NULL,
    usuario_id     INT UNSIGNED     NULL,
    visitante_hash CHAR(64)         NULL,
    tipo           VARCHAR(10)      NOT NULL,
    dominio        VARCHAR(253)     NULL,
    puntuacion     TINYINT UNSIGNED NOT NULL,
    entrada_hash   CHAR(64)         NOT NULL,
    creado_en      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_analisis PRIMARY KEY (id),
    CONSTRAINT fk_analisis_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT ck_analisis_tipo       CHECK (tipo IN ('mensaje', 'url')),
    CONSTRAINT ck_analisis_puntuacion CHECK (puntuacion BETWEEN 0 AND 100),
    CONSTRAINT ck_analisis_hash       CHECK (CHAR_LENGTH(entrada_hash) = 64),
    INDEX idx_analisis_usuario (usuario_id),
    INDEX idx_analisis_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de señales de fraude que reconoce el motor de reglas.
CREATE TABLE IF NOT EXISTS indicadores (
    id     SMALLINT UNSIGNED AUTO_INCREMENT,
    clave  VARCHAR(50)       NOT NULL,
    nombre VARCHAR(120)      NOT NULL,
    peso   TINYINT UNSIGNED  NOT NULL,
    activo TINYINT(1)        NOT NULL DEFAULT 1,
    CONSTRAINT pk_indicadores PRIMARY KEY (id),
    CONSTRAINT uq_indicadores_clave  UNIQUE (clave),
    CONSTRAINT uq_indicadores_nombre UNIQUE (nombre),
    CONSTRAINT ck_indicadores_peso   CHECK (peso BETWEEN 1 AND 100),
    CONSTRAINT ck_indicadores_activo CHECK (activo IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relación N:M entre análisis e indicadores (qué señales se encontraron en cada análisis).
CREATE TABLE IF NOT EXISTS analisis_indicador (
    analisis_id  CHAR(36)          NOT NULL,
    indicador_id SMALLINT UNSIGNED NOT NULL,
    CONSTRAINT pk_analisis_indicador PRIMARY KEY (analisis_id, indicador_id),
    CONSTRAINT fk_ai_analisis  FOREIGN KEY (analisis_id)  REFERENCES analisis (id)
        ON DELETE CASCADE  ON UPDATE CASCADE,
    CONSTRAINT fk_ai_indicador FOREIGN KEY (indicador_id) REFERENCES indicadores (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Control del análisis gratuito: una fila por IP de invitado, guardada como HMAC-SHA256.
CREATE TABLE IF NOT EXISTS pruebas_gratis (
    ip_hash     CHAR(64) NOT NULL,
    analisis_id CHAR(36) NULL,
    usado_en    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_pruebas_gratis PRIMARY KEY (ip_hash),
    CONSTRAINT uq_pruebas_analisis UNIQUE (analisis_id),
    CONSTRAINT fk_prueba_analisis FOREIGN KEY (analisis_id) REFERENCES analisis (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT ck_pruebas_hash CHECK (CHAR_LENGTH(ip_hash) = 64)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Problemas que los usuarios reportan al centro de control.
CREATE TABLE IF NOT EXISTS reportes (
    id          INT UNSIGNED AUTO_INCREMENT,
    usuario_id  INT UNSIGNED NOT NULL,
    analisis_id CHAR(36)     NULL,
    mensaje     VARCHAR(500) NOT NULL,
    estado      VARCHAR(20)  NOT NULL DEFAULT 'pendiente',
    creado_en   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_reportes PRIMARY KEY (id),
    CONSTRAINT fk_reporte_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios (id)
        ON DELETE CASCADE  ON UPDATE CASCADE,
    CONSTRAINT fk_reporte_analisis FOREIGN KEY (analisis_id) REFERENCES analisis (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT ck_reportes_estado  CHECK (estado IN ('pendiente', 'revisando', 'cerrado')),
    CONSTRAINT ck_reportes_mensaje CHECK (CHAR_LENGTH(mensaje) >= 5),
    INDEX idx_reporte_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Opinión del usuario sobre el servicio (calificación de 1 a 5).
CREATE TABLE IF NOT EXISTS encuestas_satisfaccion (
    id           INT UNSIGNED AUTO_INCREMENT,
    usuario_id   INT UNSIGNED     NOT NULL,
    analisis_id  CHAR(36)         NULL,
    calificacion TINYINT UNSIGNED NOT NULL,
    comentario   VARCHAR(500)     NULL,
    creado_en    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_encuestas PRIMARY KEY (id),
    CONSTRAINT fk_encuesta_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios (id)
        ON DELETE CASCADE  ON UPDATE CASCADE,
    CONSTRAINT fk_encuesta_analisis FOREIGN KEY (analisis_id) REFERENCES analisis (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT ck_encuestas_calificacion CHECK (calificacion BETWEEN 1 AND 5),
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
