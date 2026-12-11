-- ============================================================================
-- Escudo Digital · Proyecto Integrador de Base de Datos
-- Script completo: estructura (DDL), datos de prueba (DML), vistas y consultas.
-- SGBD: MariaDB 10.6 o superior (probado en MariaDB 10.11). Juego de caracteres utf8mb4.
--
-- Uso en un servidor propio:  mariadb -u root -p < escudo_digital_db.sql
-- Uso en phpMyAdmin (InfinityFree): selecciona tu base (if0_..._escudo), comenta las
-- dos líneas de CREATE DATABASE / USE de abajo e importa el archivo.
--
-- ATENCIÓN: el bloque 1 borra y vuelve a crear las tablas. Úsalo en una base nueva
-- o en la de pruebas; no en una que tenga información que quieras conservar.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS escudo_digital_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE escudo_digital_db;

SET NAMES utf8mb4;
SET time_zone = '-06:00';

-- ----------------------------------------------------------------------------
-- 1. ESTRUCTURA (DDL)
-- ----------------------------------------------------------------------------
DROP VIEW IF EXISTS vw_actividad_usuario;
DROP VIEW IF EXISTS vw_resumen_analisis;
DROP TABLE IF EXISTS encuestas_satisfaccion, reportes, pruebas_gratis,
                     analisis_indicador, indicadores, analisis, tecnicos, usuarios;

-- Personas con cuenta que analizan contenido y guardan su historial.
CREATE TABLE usuarios (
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
CREATE TABLE tecnicos (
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
CREATE TABLE analisis (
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
CREATE TABLE indicadores (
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
CREATE TABLE analisis_indicador (
    analisis_id  CHAR(36)          NOT NULL,
    indicador_id SMALLINT UNSIGNED NOT NULL,
    CONSTRAINT pk_analisis_indicador PRIMARY KEY (analisis_id, indicador_id),
    CONSTRAINT fk_ai_analisis  FOREIGN KEY (analisis_id)  REFERENCES analisis (id)
        ON DELETE CASCADE  ON UPDATE CASCADE,
    CONSTRAINT fk_ai_indicador FOREIGN KEY (indicador_id) REFERENCES indicadores (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Control del análisis gratuito: una fila por IP de invitado, guardada como HMAC-SHA256.
CREATE TABLE pruebas_gratis (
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
CREATE TABLE reportes (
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
CREATE TABLE encuestas_satisfaccion (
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

-- ----------------------------------------------------------------------------
-- 2. DATOS DE PRUEBA (DML)
-- ----------------------------------------------------------------------------

-- 2.1 Catálogo de indicadores (el mismo que carga install/schema.sql)
INSERT INTO indicadores (id, clave, nombre, peso, activo) VALUES
    (1,  'urgencia',         'Lenguaje de urgencia',                  10, 1),
    (2,  'bloqueo',          'Amenaza de bloqueo o sanción',          15, 1),
    (3,  'credenciales',     'Solicitud de credenciales o códigos',   30, 1),
    (4,  'pago',             'Solicitud de pago o datos financieros', 25, 1),
    (5,  'datos_personales', 'Solicitud de datos personales',         20, 1),
    (6,  'premio',           'Promesa de premio inesperado',          15, 1),
    (7,  'http',             'HTTP sin cifrado',                      10, 1),
    (8,  'acortador',        'Acortador de URL',                      20, 1),
    (9,  'ip_dominio',       'Dirección IP como dominio',             20, 1),
    (10, 'punycode',         'Punycode en el dominio',                20, 1),
    (11, 'terminos_dominio', 'Términos sospechosos en el dominio',    15, 1),
    (12, 'guiones',          'Tres o más guiones en el dominio',      10, 1),
    (13, 'url_larga',        'URL muy larga',                         10, 1),
    (14, 'puerto',           'Puerto poco habitual',                  10, 1);

-- 2.2 Usuarios registrados (12). Contraseña de prueba para todos: Prueba2026!
INSERT INTO usuarios (id, nombre, email, password_hash, activo, creado_en) VALUES
    (1, 'Lucía Hernández', 'lucia.hernandez@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-20 10:15:00'),
    (2, 'Andrés Ramírez', 'andres.ramirez@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-20 18:40:00'),
    (3, 'Marta Ortiz', 'marta.ortiz@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-21 09:05:00'),
    (4, 'Jorge Medina', 'jorge.medina@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-21 13:22:00'),
    (5, 'Sofía Navarro', 'sofia.navarro@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-22 08:47:00'),
    (6, 'Ricardo Salas', 'ricardo.salas@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-23 20:10:00'),
    (7, 'Daniela Fuentes', 'daniela.fuentes@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-24 11:30:00'),
    (8, 'Héctor Villalobos', 'hector.villalobos@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-25 16:05:00'),
    (9, 'Paola Castañeda', 'paola.castaneda@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-26 07:58:00'),
    (10, 'Emilio Rangel', 'emilio.rangel@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-27 19:44:00'),
    (11, 'Valeria Montoya', 'valeria.montoya@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-11-29 12:12:00'),
    (12, 'Tomás Gallegos', 'tomas.gallegos@correo-prueba.mx', '$2y$10$0NCAoD6fhH65459HeLha2ua8LWBobDDALPsa8tuliSoRLvSCn9606', 1, '2026-12-01 17:36:00');

-- 2.3 Personal técnico del centro de control. Contraseña de prueba: Soporte2026!
INSERT INTO tecnicos (id, alias, nombre, password_hash, activo, creado_en) VALUES
    (1, 'soporte', 'Mauricio Rodolfo González Salmeron', '$2y$10$Ao01WoAjO9ku6xjXnwNkhurrc7dJ7fkRmDVKGsutnptZI9VBm5z4W', 1, '2026-11-19 09:00:00'),
    (2, 'jalejandro', 'Julián Alejandro Apis Hernández', '$2y$10$Ao01WoAjO9ku6xjXnwNkhurrc7dJ7fkRmDVKGsutnptZI9VBm5z4W', 1, '2026-11-19 09:10:00'),
    (3, 'guardia', 'Turno nocturno', '$2y$10$Ao01WoAjO9ku6xjXnwNkhurrc7dJ7fkRmDVKGsutnptZI9VBm5z4W', 0, '2026-11-19 09:20:00');

-- 2.4 Análisis (25): 16 de usuarios registrados y 9 de invitados. Puntuación e indicadores
--    calculados por el motor de reglas de Escudo Digital para cada entrada.
INSERT INTO analisis (id, usuario_id, visitante_hash, tipo, dominio, puntuacion, entrada_hash, creado_en) VALUES
    ('01861ab8-4d4d-4d74-9cb3-ffc5cc1c82b6', 1, NULL, 'mensaje', NULL, 0, SHA2('Hola, nos vemos mañana a las 5 en la cafetería.', 256), '2026-11-20 10:20:00'),
    ('cd1be0f9-0760-476f-94a1-30261944f370', 1, NULL, 'url', 'bit.ly', 30, SHA2('http://bit.ly/promo-navidad', 256), '2026-11-20 10:26:00'),
    ('3c11fac9-742f-4f9d-9469-5fdd46b6f928', NULL, '8835b53427dc218627e517d46329113c2b78a620a24e76348f6cb69deaaee321', 'mensaje', 'banco-seguro-verificacion.com', 80, SHA2('URGENTE: tu cuenta será suspendida hoy. Confirma tu contraseña y el código que te enviamos en http://banco-seguro-verificacion.com/login', 256), '2026-11-21 12:02:00'),
    ('f5c0cf03-24e1-4589-9831-d3e223d89f37', 2, NULL, 'url', 'www.gob.mx', 0, SHA2('https://www.gob.mx/tramites', 256), '2026-11-21 18:55:00'),
    ('03492620-6d65-4a16-984f-4b8b9d8cfb0e', 2, NULL, 'mensaje', NULL, 35, SHA2('Felicidades, ganaste un premio. Para recibirlo envía tu nombre completo, CURP y dirección.', 256), '2026-11-22 08:30:00'),
    ('872087c2-143d-4420-94a1-42cf408e2ba1', NULL, '3fb4092099a97f24b3db302295a559b0ed208e399b43ebed47c2f47b3a9d1634', 'url', '192.168.10.5', 40, SHA2('http://192.168.10.5:8080/acceso', 256), '2026-11-22 21:14:00'),
    ('4efcdea0-f333-40bc-b443-1302594537a5', 3, NULL, 'mensaje', 'correos-mx-envios.info', 25, SHA2('Tu paquete no pudo entregarse. Paga 35 pesos de envío con tu tarjeta en https://correos-mx-envios.info/pago', 256), '2026-11-23 09:41:00'),
    ('0e676cf9-d7b0-4315-a1e5-fbdd91a20dd6', 3, NULL, 'url', 'xn--bancomr-0wa.com', 45, SHA2('https://xn--bancomr-0wa.com/inicio', 256), '2026-11-23 09:50:00'),
    ('7155a353-0823-418e-9f84-265c16fc6200', 4, NULL, 'mensaje', NULL, 30, SHA2('Aviso: detectamos un acceso inusual. Ingresa tu usuario y contraseña para evitar el bloqueo de tu cuenta.', 256), '2026-11-24 14:03:00'),
    ('b6f67c20-6c7f-4810-99d6-ab5961443f0a', NULL, 'e3ef073bfb1f099ce8b4019d3307e26a6200e6a8a1977f9015b138d5c3d69f4f', 'url', 'facturacion-sat-mx-verificar-cuenta.com', 10, SHA2('https://facturacion-sat-mx-verificar-cuenta.com/inicio-sesion', 256), '2026-11-24 22:37:00'),
    ('d1d5147a-3f46-4cbe-b533-dbca89d7a0e7', 5, NULL, 'mensaje', NULL, 35, SHA2('Mamá, cambié de número. ¿Me puedes hacer una transferencia hoy? Es urgente, luego te explico.', 256), '2026-11-25 07:52:00'),
    ('c08830da-3ba7-457b-b05d-b2c6bb6a0899', 5, NULL, 'url', 'www.unam.mx', 0, SHA2('https://www.unam.mx', 256), '2026-11-25 08:05:00'),
    ('dce0c0a6-2ff1-4729-912d-ce74bfdc438d', NULL, '81c1dd7b3e05b79beb4e75027e0636d4995fe89d4333ba7713ef3af0e972701b', 'mensaje', 'sorteos-premios-mx.shop', 55, SHA2('Ganaste un iPhone 17 en nuestro sorteo. Solo cubre el envío con tu tarjeta de crédito: https://sorteos-premios-mx.shop/reclamar', 256), '2026-11-26 19:20:00'),
    ('b5d4b3e4-5239-4176-99bc-4d600be844e4', 6, NULL, 'url', 'tinyurl.com', 30, SHA2('http://tinyurl.com/bono-gobierno-2026', 256), '2026-11-27 11:11:00'),
    ('24f3ee1e-a1df-4178-9fdb-0d4693dea66c', 7, NULL, 'mensaje', NULL, 0, SHA2('Recordatorio: la junta de padres de familia es el viernes a las 6 p. m. en el auditorio.', 256), '2026-11-28 16:44:00'),
    ('b6099a68-8d56-4454-8dd7-93cb92edb959', NULL, 'ff39716bb06696de695cd18cc4021f5eb4eeb7c6540d019d1c8fe524d7dd9e8e', 'url', '10.0.0.25', 40, SHA2('http://10.0.0.25:8443/banca/login', 256), '2026-11-29 03:15:00'),
    ('1fc2d459-9bf6-40de-8d2d-91e7b033ae8d', 8, NULL, 'mensaje', NULL, 65, SHA2('URGENTE: su crédito fue aprobado. Para liberar el depósito hoy mismo proporcione su número de tarjeta, fecha de vencimiento y el código de seguridad.', 256), '2026-11-30 10:28:00'),
    ('c82fe794-4f00-4467-8f78-278b8e960e78', NULL, '70874bcb89ecf1df319ede7dff8e5e86081aedcd550163725520e735fc2f45e8', 'mensaje', 'netflix-pagos-mx.com', 15, SHA2('Tu suscripción de streaming fue cancelada por un problema de pago. Actualiza tus datos en https://netflix-pagos-mx.com/actualizar', 256), '2026-12-01 20:02:00'),
    ('5509e3d3-6e68-4e22-b619-34cc5d95d108', 9, NULL, 'url', 'www.mercadolibre.com.mx', 0, SHA2('https://www.mercadolibre.com.mx/ofertas', 256), '2026-12-02 13:37:00'),
    ('774fb0d9-1324-4b4d-a32d-6d4eb21a3309', NULL, 'd7bfa242bcd8945f20cf8ec447014a28cbd8885c722d1a6bd7078c21b7da087b', 'url', 'xn--pypal-4ve.com', 30, SHA2('https://xn--pypal-4ve.com/signin', 256), '2026-12-03 09:09:00'),
    ('72165d6f-df5b-49a9-8137-4146c6fec904', 10, NULL, 'mensaje', NULL, 25, SHA2('Último aviso: su línea será suspendida en 24 horas por adeudo. Pague de inmediato para evitar el corte.', 256), '2026-12-04 18:25:00'),
    ('eab4558c-a5c7-41d0-b5b4-8a2b997a5ef1', NULL, 'cb42526410db86ccc52a3151d657827b72464226dc557f161a445b54546ccaee', 'mensaje', NULL, 20, SHA2('Hola, soy de recursos humanos. Para tu alta en nómina necesito tu RFC, CURP y número de cuenta bancaria.', 256), '2026-12-05 12:48:00'),
    ('e72eed20-45c5-49fc-9b72-73c06eb83e20', 11, NULL, 'url', 'banco-verificacion-clientes-seguridad-mx.com', 25, SHA2('https://banco-verificacion-clientes-seguridad-mx.com/acceso/confirmar?id=88271&token=af83kdl02mxa77qp&redirect=inicio', 256), '2026-12-06 10:14:00'),
    ('13ffe834-58fa-42ba-849b-f83b0dbeed2e', NULL, 'b0d6b84fced6de2680a0b708e4f60b76ca2fee907b18a9fcffb3ee6701a20323', 'url', 'www.ucq.edu.mx', 0, SHA2('https://www.ucq.edu.mx/admisiones', 256), '2026-12-07 15:31:00'),
    ('78162e91-ed2b-42f8-bd1d-324aa15d7552', 12, NULL, 'mensaje', NULL, 0, SHA2('Confirma tu cita médica del lunes respondiendo SÍ a este mensaje.', 256), '2026-12-08 08:00:00');

-- 2.5 Indicadores detectados en cada análisis (tabla intermedia N:M)
INSERT INTO analisis_indicador (analisis_id, indicador_id) VALUES
    ('cd1be0f9-0760-476f-94a1-30261944f370', 7),
    ('cd1be0f9-0760-476f-94a1-30261944f370', 8),
    ('3c11fac9-742f-4f9d-9469-5fdd46b6f928', 1),
    ('3c11fac9-742f-4f9d-9469-5fdd46b6f928', 2),
    ('3c11fac9-742f-4f9d-9469-5fdd46b6f928', 3),
    ('3c11fac9-742f-4f9d-9469-5fdd46b6f928', 7),
    ('3c11fac9-742f-4f9d-9469-5fdd46b6f928', 11),
    ('03492620-6d65-4a16-984f-4b8b9d8cfb0e', 5),
    ('03492620-6d65-4a16-984f-4b8b9d8cfb0e', 6),
    ('872087c2-143d-4420-94a1-42cf408e2ba1', 7),
    ('872087c2-143d-4420-94a1-42cf408e2ba1', 9),
    ('872087c2-143d-4420-94a1-42cf408e2ba1', 14),
    ('4efcdea0-f333-40bc-b443-1302594537a5', 4),
    ('0e676cf9-d7b0-4315-a1e5-fbdd91a20dd6', 10),
    ('0e676cf9-d7b0-4315-a1e5-fbdd91a20dd6', 11),
    ('0e676cf9-d7b0-4315-a1e5-fbdd91a20dd6', 12),
    ('7155a353-0823-418e-9f84-265c16fc6200', 3),
    ('b6f67c20-6c7f-4810-99d6-ab5961443f0a', 12),
    ('d1d5147a-3f46-4cbe-b533-dbca89d7a0e7', 1),
    ('d1d5147a-3f46-4cbe-b533-dbca89d7a0e7', 4),
    ('dce0c0a6-2ff1-4729-912d-ce74bfdc438d', 4),
    ('dce0c0a6-2ff1-4729-912d-ce74bfdc438d', 6),
    ('dce0c0a6-2ff1-4729-912d-ce74bfdc438d', 11),
    ('b5d4b3e4-5239-4176-99bc-4d600be844e4', 7),
    ('b5d4b3e4-5239-4176-99bc-4d600be844e4', 8),
    ('b6099a68-8d56-4454-8dd7-93cb92edb959', 7),
    ('b6099a68-8d56-4454-8dd7-93cb92edb959', 9),
    ('b6099a68-8d56-4454-8dd7-93cb92edb959', 14),
    ('1fc2d459-9bf6-40de-8d2d-91e7b033ae8d', 1),
    ('1fc2d459-9bf6-40de-8d2d-91e7b033ae8d', 3),
    ('1fc2d459-9bf6-40de-8d2d-91e7b033ae8d', 4),
    ('c82fe794-4f00-4467-8f78-278b8e960e78', 11),
    ('774fb0d9-1324-4b4d-a32d-6d4eb21a3309', 10),
    ('774fb0d9-1324-4b4d-a32d-6d4eb21a3309', 12),
    ('72165d6f-df5b-49a9-8137-4146c6fec904', 1),
    ('72165d6f-df5b-49a9-8137-4146c6fec904', 2),
    ('eab4558c-a5c7-41d0-b5b4-8a2b997a5ef1', 5),
    ('e72eed20-45c5-49fc-9b72-73c06eb83e20', 11),
    ('e72eed20-45c5-49fc-9b72-73c06eb83e20', 12);

-- 2.6 Análisis gratuito de cada invitado (una fila por IP, guardada como hash)
INSERT INTO pruebas_gratis (ip_hash, analisis_id, usado_en) VALUES
    ('8835b53427dc218627e517d46329113c2b78a620a24e76348f6cb69deaaee321', '3c11fac9-742f-4f9d-9469-5fdd46b6f928', '2026-11-21 12:02:00'),
    ('3fb4092099a97f24b3db302295a559b0ed208e399b43ebed47c2f47b3a9d1634', '872087c2-143d-4420-94a1-42cf408e2ba1', '2026-11-22 21:14:00'),
    ('e3ef073bfb1f099ce8b4019d3307e26a6200e6a8a1977f9015b138d5c3d69f4f', 'b6f67c20-6c7f-4810-99d6-ab5961443f0a', '2026-11-24 22:37:00'),
    ('81c1dd7b3e05b79beb4e75027e0636d4995fe89d4333ba7713ef3af0e972701b', 'dce0c0a6-2ff1-4729-912d-ce74bfdc438d', '2026-11-26 19:20:00'),
    ('ff39716bb06696de695cd18cc4021f5eb4eeb7c6540d019d1c8fe524d7dd9e8e', 'b6099a68-8d56-4454-8dd7-93cb92edb959', '2026-11-29 03:15:00'),
    ('70874bcb89ecf1df319ede7dff8e5e86081aedcd550163725520e735fc2f45e8', 'c82fe794-4f00-4467-8f78-278b8e960e78', '2026-12-01 20:02:00'),
    ('d7bfa242bcd8945f20cf8ec447014a28cbd8885c722d1a6bd7078c21b7da087b', '774fb0d9-1324-4b4d-a32d-6d4eb21a3309', '2026-12-03 09:09:00'),
    ('cb42526410db86ccc52a3151d657827b72464226dc557f161a445b54546ccaee', 'eab4558c-a5c7-41d0-b5b4-8a2b997a5ef1', '2026-12-05 12:48:00'),
    ('b0d6b84fced6de2680a0b708e4f60b76ca2fee907b18a9fcffb3ee6701a20323', '13ffe834-58fa-42ba-849b-f83b0dbeed2e', '2026-12-07 15:31:00');

-- 2.7 Reportes enviados por los usuarios (13)
INSERT INTO reportes (id, usuario_id, analisis_id, mensaje, estado, creado_en) VALUES
    (1, 1, 'cd1be0f9-0760-476f-94a1-30261944f370', 'El enlace acortado salió con riesgo medio, pero me lo mandó mi tienda de confianza. ¿Pueden revisarlo?', 'cerrado', '2026-11-20 10:40:00'),
    (2, 2, '03492620-6d65-4a16-984f-4b8b9d8cfb0e', 'Me llegó este mensaje de un supuesto sorteo; quiero saber si ya lo tienen identificado.', 'cerrado', '2026-11-22 08:45:00'),
    (3, 3, '4efcdea0-f333-40bc-b443-1302594537a5', 'El cobro de envío parece falso, pero el resultado salió en riesgo bajo. Sugiero revisar la regla de pagos.', 'revisando', '2026-11-23 10:02:00'),
    (4, 3, '0e676cf9-d7b0-4315-a1e5-fbdd91a20dd6', 'El dominio con punycode imita a un banco; el análisis acertó, solo lo reporto para su registro.', 'cerrado', '2026-11-23 10:15:00'),
    (5, 4, '7155a353-0823-418e-9f84-265c16fc6200', 'Recibí este aviso de bloqueo por SMS y también por correo electrónico.', 'revisando', '2026-11-24 14:20:00'),
    (6, 5, 'd1d5147a-3f46-4cbe-b533-dbca89d7a0e7', 'El mensaje del supuesto familiar pidiendo transferencia debería marcarse más alto.', 'pendiente', '2026-11-25 08:10:00'),
    (7, 6, 'b5d4b3e4-5239-4176-99bc-4d600be844e4', 'El link del bono del gobierno circula en grupos de mensajería de mi colonia.', 'pendiente', '2026-11-27 11:30:00'),
    (8, 7, NULL, 'No pude iniciar sesión desde el celular; desde la computadora sí funciona.', 'cerrado', '2026-11-28 17:02:00'),
    (9, 8, '1fc2d459-9bf6-40de-8d2d-91e7b033ae8d', 'Me pidieron el código de seguridad de la tarjeta para liberar un crédito que nunca solicité.', 'revisando', '2026-11-30 10:45:00'),
    (10, 9, NULL, 'Sería útil poder descargar mi historial de análisis en PDF.', 'pendiente', '2026-12-02 13:50:00'),
    (11, 10, '72165d6f-df5b-49a9-8137-4146c6fec904', 'El aviso de corte de línea llegó a nombre de mi compañía telefónica.', 'pendiente', '2026-12-04 18:40:00'),
    (12, 11, 'e72eed20-45c5-49fc-9b72-73c06eb83e20', 'La URL era muy larga y tenía un token; quiero confirmar que no guardan la dirección completa.', 'pendiente', '2026-12-06 10:30:00'),
    (13, 12, NULL, 'Prueba de reporte duplicado, por favor ignorar.', 'pendiente', '2026-12-08 08:12:00');

-- 2.8 Encuestas de satisfacción (13)
INSERT INTO encuestas_satisfaccion (id, usuario_id, analisis_id, calificacion, comentario, creado_en) VALUES
    (1, 1, '01861ab8-4d4d-4d74-9cb3-ffc5cc1c82b6', 5, 'Rápido y claro.', '2026-11-20 10:25:00'),
    (2, 1, 'cd1be0f9-0760-476f-94a1-30261944f370', 4, 'Me gustaría ver por qué un acortador suma puntos.', '2026-11-20 10:30:00'),
    (3, 2, 'f5c0cf03-24e1-4589-9831-d3e223d89f37', 5, NULL, '2026-11-21 19:00:00'),
    (4, 2, '03492620-6d65-4a16-984f-4b8b9d8cfb0e', 4, 'Detectó bien el sorteo falso.', '2026-11-22 08:35:00'),
    (5, 3, '4efcdea0-f333-40bc-b443-1302594537a5', 3, 'Esperaba un riesgo más alto en el cobro de paquetería.', '2026-11-23 09:45:00'),
    (6, 4, '7155a353-0823-418e-9f84-265c16fc6200', 4, 'La recomendación fue útil.', '2026-11-24 14:10:00'),
    (7, 5, 'c08830da-3ba7-457b-b05d-b2c6bb6a0899', 5, NULL, '2026-11-25 08:07:00'),
    (8, 6, 'b5d4b3e4-5239-4176-99bc-4d600be844e4', 4, 'Buena explicación de las señales.', '2026-11-27 11:15:00'),
    (9, 7, '24f3ee1e-a1df-4178-9fdb-0d4693dea66c', 5, 'Muy fácil de usar.', '2026-11-28 16:50:00'),
    (10, 8, '1fc2d459-9bf6-40de-8d2d-91e7b033ae8d', 4, NULL, '2026-11-30 10:35:00'),
    (11, 9, '5509e3d3-6e68-4e22-b619-34cc5d95d108', 5, 'Confirmó que la tienda era legítima.', '2026-12-02 13:40:00'),
    (12, 10, '72165d6f-df5b-49a9-8137-4146c6fec904', 3, 'Debería explicar qué hacer después.', '2026-12-04 18:30:00'),
    (13, 11, 'e72eed20-45c5-49fc-9b72-73c06eb83e20', 4, 'Me gustó que no guarden la URL completa.', '2026-12-06 10:20:00');

-- 2.9 Modificaciones (UPDATE) que hace el centro de control
UPDATE reportes SET estado = 'revisando' WHERE id IN (6, 7);      -- el técnico toma dos reportes
UPDATE reportes SET estado = 'cerrado'   WHERE id = 3;            -- y cierra uno ya atendido
UPDATE usuarios SET nombre = 'Jorge Medina Ruiz' WHERE id = 4;    -- corrección de nombre
UPDATE indicadores SET activo = 0 WHERE clave = 'url_larga';      -- regla en revisión (se desactiva, no se borra)

-- 2.10 Eliminación (DELETE): el usuario borra su reporte duplicado mientras sigue pendiente
DELETE FROM reportes WHERE id = 13 AND estado = 'pendiente';

-- 2.11 Integridad referencial dentro de una transacción (se revierte al final)
START TRANSACTION;
    -- Al borrar al usuario 12: sus encuestas y reportes se eliminan (CASCADE)
    -- y sus análisis se conservan como anónimos (SET NULL).
    DELETE FROM usuarios WHERE id = 12;
    SELECT COUNT(*) AS analisis_anonimizados FROM analisis WHERE usuario_id IS NULL AND visitante_hash IS NULL;
ROLLBACK;

-- Ejemplos de lo que la base de datos rechaza (descomentar para probar):
-- INSERT INTO encuestas_satisfaccion (usuario_id, calificacion) VALUES (1, 9);   -- error 4025: viola ck_encuestas_calificacion
-- INSERT INTO usuarios (nombre, email, password_hash) VALUES ('Ana', 'lucia.hernandez@correo-prueba.mx', 'x');  -- error 1062: correo duplicado
-- DELETE FROM indicadores WHERE id = 3;                                          -- error 1451: el indicador ya se usó (RESTRICT)

-- ----------------------------------------------------------------------------
-- 3. VISTAS
-- ----------------------------------------------------------------------------

-- Cada análisis con su nivel de riesgo, su origen y el número de señales detectadas.
CREATE OR REPLACE VIEW vw_resumen_analisis AS
SELECT a.id,
       a.creado_en,
       a.tipo,
       a.dominio,
       a.puntuacion,
       CASE
           WHEN a.puntuacion >= 80 THEN 'critico'
           WHEN a.puntuacion >= 60 THEN 'alto'
           WHEN a.puntuacion >= 30 THEN 'medio'
           ELSE 'bajo'
       END AS nivel_riesgo,
       COALESCE(u.nombre, 'Invitado') AS origen,
       COUNT(ai.indicador_id) AS senales
FROM analisis a
LEFT JOIN usuarios u            ON u.id = a.usuario_id
LEFT JOIN analisis_indicador ai ON ai.analisis_id = a.id
GROUP BY a.id, a.creado_en, a.tipo, a.dominio, a.puntuacion, u.nombre;

-- Actividad acumulada de cada usuario registrado (base del reporte 3 del sitio).
CREATE OR REPLACE VIEW vw_actividad_usuario AS
SELECT u.id,
       u.nombre,
       u.email,
       (SELECT COUNT(*) FROM analisis a WHERE a.usuario_id = u.id)                      AS analisis,
       (SELECT COALESCE(SUM(a.puntuacion >= 30), 0) FROM analisis a WHERE a.usuario_id = u.id) AS con_riesgo,
       (SELECT COUNT(*) FROM reportes r WHERE r.usuario_id = u.id)                      AS reportes,
       (SELECT ROUND(AVG(e.calificacion), 1) FROM encuestas_satisfaccion e WHERE e.usuario_id = u.id) AS satisfaccion
FROM usuarios u;

-- ----------------------------------------------------------------------------
-- 4. CATÁLOGO DE CONSULTAS DEL NEGOCIO (12)
-- ----------------------------------------------------------------------------

-- ===== A. Consultas básicas e intermedias =====

-- C1. URLs y mensajes con riesgo medio o mayor, del más peligroso al menos peligroso.
SELECT DATE_FORMAT(creado_en, '%d/%m/%Y %H:%i') AS fecha, tipo, dominio, puntuacion
FROM analisis
WHERE puntuacion >= 30
  AND tipo IN ('url', 'mensaje')
ORDER BY puntuacion DESC, creado_en;

-- C2. Dominios analizados que imitan a bancos, al SAT o a servicios de pago.
SELECT DISTINCT LOWER(dominio) AS dominio, CHAR_LENGTH(dominio) AS longitud, puntuacion
FROM analisis
WHERE dominio LIKE '%banco%' OR dominio LIKE '%sat%'
   OR dominio LIKE '%pago%'  OR dominio LIKE 'xn--%'
ORDER BY puntuacion DESC;

-- C3. Análisis hechos en la última semana de noviembre, con el día de la semana.
SELECT DATE(creado_en) AS dia,
       ELT(DAYOFWEEK(creado_en), 'domingo', 'lunes', 'martes', 'miércoles',
           'jueves', 'viernes', 'sábado') AS dia_semana,
       tipo, puntuacion
FROM analisis
WHERE creado_en BETWEEN '2026-11-24 00:00:00' AND '2026-11-30 23:59:59'
ORDER BY creado_en;

-- C4. Reportes abiertos y cuántos días llevan esperando respuesta (al 9 de diciembre de 2026).
SELECT id,
       UPPER(estado) AS estado,
       CONCAT(LEFT(mensaje, 45), '...') AS resumen,
       DATEDIFF('2026-12-09', creado_en) AS dias_abierto
FROM reportes
WHERE estado IN ('pendiente', 'revisando')
ORDER BY dias_abierto DESC;

-- ===== B. Consultas multitabla =====

-- C5. (INNER JOIN) Análisis de usuarios registrados con el nombre de quien los hizo.
SELECT u.nombre, a.tipo, a.dominio, a.puntuacion, DATE(a.creado_en) AS fecha
FROM analisis a
INNER JOIN usuarios u ON u.id = a.usuario_id
WHERE a.puntuacion > 0
ORDER BY u.nombre, a.creado_en;

-- C6. (INNER JOIN de tres tablas) Señales que se encontraron en cada análisis de riesgo alto o crítico.
SELECT LEFT(a.id, 8) AS analisis, a.tipo, a.puntuacion, i.nombre AS senal, i.peso
FROM analisis a
INNER JOIN analisis_indicador ai ON ai.analisis_id = a.id
INNER JOIN indicadores i         ON i.id = ai.indicador_id
WHERE a.puntuacion >= 40
ORDER BY a.puntuacion DESC, a.id, i.peso DESC;

-- C7. (LEFT JOIN) Todos los usuarios con sus reportes, incluidos los que nunca han reportado.
SELECT u.nombre, r.id AS reporte, r.estado, DATE(r.creado_en) AS fecha
FROM usuarios u
LEFT JOIN reportes r ON r.usuario_id = u.id
ORDER BY u.id, r.creado_en;

-- C8. (RIGHT JOIN) Catálogo completo de indicadores y en cuántos análisis aparece cada uno.
SELECT i.clave, i.nombre, i.activo, COUNT(ai.analisis_id) AS detecciones
FROM analisis_indicador ai
RIGHT JOIN indicadores i ON i.id = ai.indicador_id
GROUP BY i.id, i.clave, i.nombre, i.activo
ORDER BY detecciones DESC, i.id;

-- ===== C. Consultas de agrupación y análisis =====

-- C9. Análisis por nivel de riesgo: total, porcentaje, promedio, mínimo y máximo (reporte 1 del sitio).
SELECT nivel_riesgo,
       COUNT(*) AS total,
       ROUND(COUNT(*) * 100 / (SELECT COUNT(*) FROM analisis), 1) AS porcentaje,
       ROUND(AVG(puntuacion), 1) AS promedio,
       MIN(puntuacion) AS minimo,
       MAX(puntuacion) AS maximo
FROM vw_resumen_analisis
GROUP BY nivel_riesgo
ORDER BY MIN(puntuacion);

-- C10. Señales detectadas al menos 3 veces y puntos que sumaron en total (reporte 2 del sitio).
SELECT i.nombre, COUNT(*) AS veces, SUM(i.peso) AS puntos_aportados
FROM analisis_indicador ai
INNER JOIN indicadores i ON i.id = ai.indicador_id
GROUP BY i.id, i.nombre
HAVING COUNT(*) >= 3
ORDER BY veces DESC, puntos_aportados DESC;

-- C11. (Subconsulta) Usuarios cuyo promedio de puntuación supera el promedio general de los análisis.
SELECT u.nombre, COUNT(a.id) AS analisis, ROUND(AVG(a.puntuacion), 1) AS promedio_usuario
FROM usuarios u
INNER JOIN analisis a ON a.usuario_id = u.id
GROUP BY u.id, u.nombre
HAVING AVG(a.puntuacion) > (SELECT AVG(puntuacion) FROM analisis)
ORDER BY promedio_usuario DESC;

-- C12. (Vista) Actividad por usuario: análisis, análisis con riesgo, reportes y satisfacción (reporte 3 del sitio).
SELECT nombre, analisis, con_riesgo, reportes, COALESCE(satisfaccion, '—') AS satisfaccion
FROM vw_actividad_usuario
ORDER BY analisis DESC, nombre;
