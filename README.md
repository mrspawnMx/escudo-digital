# Escudo Digital

Aplicación web que analiza mensajes y enlaces sospechosos antes de que la persona interactúe con ellos. Devuelve una puntuación de 0 a 100, el nivel de riesgo, las señales detectadas y una recomendación. No abre los enlaces ni guarda el contenido analizado: solo conserva una huella SHA-256 de la entrada y metadatos.

Proyecto integrador de **Ingeniería de Software II** y **Bases de Datos** · Universidad Cuauhtémoc, Campus Guadalajara · Ingeniería en Sistemas Computacionales, grupo Sistemas.

- **Sitio publicado:** https://escudodigital.gamer.free/
- **Repositorio:** _agregar aquí el enlace público de este repositorio_

## Integrantes

| Integrante | Matrícula |
|---|---|
| Mauricio Rodolfo González Salmeron | 507876 |
| Julián Alejandro Apis Hernández | — |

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

## Publicación (GitHub + InfinityFree)

GitHub guarda el código y ejecuta las pruebas; InfinityFree aloja PHP y MariaDB. Cada `push` a la rama `main` vuelve a publicar el sitio.


GitHub guarda el código y ejecuta las pruebas; InfinityFree aloja PHP y MySQL sin costo. Cada `push` a la rama `main` vuelve a publicar el sitio.

1. **Hosting.** Crea una cuenta en InfinityFree y un sitio con un subdominio gratuito. En el panel, en *MySQL Databases*, crea una base. Anota: servidor MySQL (`sqlXXX.infinityfree.com`), usuario (`if0_...`), contraseña y nombre de la base. En *FTP Details* anota servidor, usuario y contraseña FTP.
2. **Repositorio.** Crea un repositorio en GitHub y sube el contenido de esta carpeta.
3. **Secretos.** En *Settings → Secrets and variables → Actions* crea:

   | Secreto | Valor |
   |---|---|
   | `FTP_SERVER` | servidor FTP de InfinityFree (`ftpupload.net`) |
   | `FTP_USERNAME` | usuario FTP (`if0_...`) |
   | `FTP_PASSWORD` | contraseña FTP |
   | `DB_HOST` | servidor MySQL (`sqlXXX.infinityfree.com`) |
   | `DB_USER` | usuario de la base |
   | `DB_PASS` | contraseña de la base |
   | `DB_NAME` | nombre de la base |
   | `APP_KEY` | cadena aleatoria larga (40+ caracteres) |
   | `SETUP_TOKEN` | contraseña que pedirá `setup.php` |

4. **Publicar.** En la pestaña *Actions* ejecuta **Despliegue a InfinityFree** (o haz un `push` a `main`). El flujo revisa la sintaxis, genera `config.local.php` con los secretos y sube `public/` a `htdocs/`.
5. **Preparar la base.** Abre `https://tu-sitio/setup.php`, escribe el `SETUP_TOKEN`, crea el acceso interno y el usuario de prueba. Después de esto `setup.php` queda bloqueado para cualquiera que no haya iniciado sesión en el centro de control.
6. **SSL.** Activa el certificado gratuito en el panel de InfinityFree y, cuando funcione, quita los `#` de la sección *Forzar HTTPS* en `public/.htaccess`.
7. **Comprobar.** `https://tu-sitio/api.php?action=status` debe responder `"database": "available"`.

Alternativa sin GitHub Actions: copia `public/config.local.example.php` como `public/config.local.php`, llena los datos y sube `public/` a `htdocs/` con el administrador de archivos o FileZilla.

Para cargar los datos de prueba en producción, importa `database/escudo_digital_db.sql` desde phpMyAdmin comentando antes las líneas `CREATE DATABASE` y `USE` (la base ya la creó el panel). El script reemplaza las tablas existentes.

## Rutas principales

| Ruta | Uso |
|---|---|
| `/` | Análisis de mensajes y URLs (un análisis gratuito para invitados) |
| `/register.php`, `/login.php` | Cuenta de usuario |
| `/dashboard.php` | Historial, reportes y encuesta de satisfacción |
| `/staff/access.php` | Centro de control del personal técnico |
| `/api.php?action=status` | Estado del servicio y de la base de datos |

## Pruebas

`tests/smoke_test.sh` recorre la preparación, el análisis de invitado, el bloqueo del segundo análisis, el inicio de sesión, reportes, encuesta y el centro de control:

```bash
BASE_URL=https://tu-sitio SETUP_TOKEN=... bash tests/smoke_test.sh
```

## Seguridad aplicada

- Contraseñas con `password_hash` y sesiones regeneradas al iniciar sesión.
- Token CSRF en formularios y en la cabecera `X-CSRF-Token` de la API.
- Consultas preparadas en todas las operaciones con datos.
- Cookies de sesión `HttpOnly` y `SameSite=Lax`; `Secure` cuando hay HTTPS.
- La IP del invitado se guarda como HMAC-SHA256, nunca en claro.
- `config.php`, `functions.php` y `schema.sql` no se pueden descargar desde el navegador.
- `setup.php` exige token en producción y se bloquea después de la primera preparación.
