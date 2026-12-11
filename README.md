# Escudo Digital

Aplicación web que analiza mensajes y enlaces sospechosos antes de que la persona interactúe con ellos. Devuelve una puntuación de 0 a 100, el nivel de riesgo, las señales detectadas y una recomendación. No abre los enlaces ni guarda el contenido analizado: solo conserva una huella SHA-256 de la entrada y metadatos.

Proyecto integrador de **Ingeniería de Software II** y **Bases de Datos** · Universidad Cuauhtémoc, Campus Guadalajara · Ingeniería en Sistemas Computacionales, grupo Sistemas.

- **Sitio publicado:** https://escudodigital.gamer.free/
- **Repositorio:** https://github.com/mrspawnMx/escudo-digital

## Integrantes

| Integrante | Matrícula |
|---|---|
| Mauricio Rodolfo González Salmeron
| Julián Alejandro Apis Hernández

## Arquitectura

```
Navegador (HTML, CSS, JavaScript)
   │  formularios POST y fetch() con JSON + token CSRF
   ▼
PHP 8.3  ── public/*.php  (mysqli, consultas preparadas, transacciones)
   │
   ▼
MariaDB  ── escudo_digital_db: 8 tablas InnoDB, 2 vistas, utf8mb4
```

| Capa | Tecnología |
|---|---|
| Interfaz | HTML, CSS y JavaScript |
| Aplicación | PHP 8.3 con mysqli |
| Base de datos | MariaDB (InnoDB, utf8mb4_unicode_ci) |
| Repositorio y CI/CD | GitHub + GitHub Actions |
| Hosting | InfinityFree (PHP + MariaDB/MySQL). El `Dockerfile` permite ejecutarlo también en Render u otro servicio de contenedores. |

### Base de datos

| Tabla | Contenido |
|---|---|
| `usuarios` | Cuentas de usuarios registrados (correo único, contraseña cifrada) |
| `tecnicos` | Personal del centro de control (alias único) |
| `analisis` | Cada análisis: tipo, dominio, puntuación, huella SHA-256 y fecha |
| `indicadores` | Catálogo de las 14 señales del motor de reglas y su peso |
| `analisis_indicador` | Señales que se detectaron en cada análisis (N:M) |
| `pruebas_gratis` | HMAC de la IP de cada invitado que usó su análisis gratuito |
| `reportes` | Reportes de los usuarios (pendiente, revisando, cerrado) |
| `encuestas_satisfaccion` | Calificación de 1 a 5 y comentario |

Todas las llaves foráneas declaran `ON DELETE` (CASCADE, SET NULL o RESTRICT) y `ON UPDATE CASCADE`, y hay restricciones `UNIQUE`, `NOT NULL` y `CHECK`. Las vistas `vw_resumen_analisis` y `vw_actividad_usuario` alimentan los reportes.

## Estructura del repositorio

```
escudo-digital/
├── .github/workflows/     ci.yml (pruebas) y deploy.yml (publicación por FTP)
├── database/
│   └── escudo_digital_db.sql   Estructura, datos de prueba, vistas y 12 consultas
├── docs/                  Documento técnico y ejemplos de la API
├── public/                Código fuente del sitio (src): lo que publica el servidor
│   ├── index.php · api.php · functions.php · config.php
│   ├── register.php · login.php · logout.php · dashboard.php (CRUD «Mis reportes»)
│   ├── staff/             Centro de control y página de reportes
│   ├── assets/            Estilos y JavaScript
│   └── install/schema.sql Estructura que usa setup.php
├── prototipo/             API del primer parcial (SQLite)
├── tests/smoke_test.sh    Prueba de humo
├── Dockerfile · docker-compose.yml
├── .env.example           Plantilla de variables de entorno locales
└── README.md
```

## Funcionalidades que usan la base de datos

- **CRUD de reportes** (`dashboard.php`, sección «Mis reportes»): crear, consultar, editar y eliminar los reportes propios mientras están pendientes. El historial permite eliminar un análisis (borra en cascada sus señales y deja en NULL los reportes y encuestas que lo mencionan).
- **Reportes del negocio** (`staff/reportes.php`): distribución por nivel de riesgo, señales más detectadas y actividad por usuario.
- **Centro de control** (`staff/dashboard.php`): cambia el estado de los reportes y bloquea o reactiva cuentas.

## Ejecutarlo en local

Requisitos: PHP 8.1 o superior con `mysqli` y MariaDB 10.6 o superior.

1. Importa la base:
   ```bash
   mariadb -u root -p < database/escudo_digital_db.sql
   ```
2. Copia `.env.example` como `.env` y escribe tus datos de conexión. `.env` está en `.gitignore`.
3. Inicia el servidor:
   ```bash
   php -S localhost:8000 -t public
   ```
4. Abre `http://localhost:8000`. Cuentas de prueba del script: usuarios `@correo-prueba.mx` con contraseña `Prueba2026!` (por ejemplo `lucia.hernandez@correo-prueba.mx`) y técnico `soporte` con `Soporte2026!` en `/staff/access.php`. Son datos de demostración: cámbialos o bórralos en un entorno real.

Con Docker: `docker compose up -d` y abre `http://localhost:8000/setup.php`.

## Variables de entorno

| Variable | Uso |
|---|---|
| `DB_HOST`, `DB_PORT` | Servidor y puerto de MariaDB |
| `DB_USER`, `DB_PASSWORD` (o `DB_PASS`) | Usuario y contraseña de la base |
| `DB_NAME` | Nombre de la base |
| `APP_KEY` | Clave privada para el HMAC de la IP |
| `APP_ENV` | `local` o `production` |
| `SETUP_TOKEN` | Contraseña que pide `setup.php` en producción |

`config.php` las lee en este orden: variables de entorno del servidor, `.env` (local), `config.local.php` (lo genera el despliegue) y valores de desarrollo. Ninguna contraseña está escrita en el repositorio.

## Seguridad aplicada

- Contraseñas con `password_hash` y sesiones regeneradas al iniciar sesión.
- Token CSRF en formularios y en la cabecera `X-CSRF-Token` de la API.
- Consultas preparadas en todas las operaciones con datos.
- Cookies de sesión `HttpOnly` y `SameSite=Lax`; `Secure` cuando hay HTTPS.
- La IP del invitado se guarda como HMAC-SHA256, nunca en claro.
- `config.php`, `functions.php` y `schema.sql` no se pueden descargar desde el navegador.
- `setup.php` exige token en producción y se bloquea después de la primera preparación.
