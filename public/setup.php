<?php
require_once __DIR__ . '/functions.php';

$message = '';
$error = '';

function setup_table_exists(mysqli $cn, string $table): bool
{
    $stmt = $cn->prepare(
        'SELECT COUNT(*) total FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?'
    );
    $dbName = DB_NAME;
    $stmt->bind_param('ss', $dbName, $table);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_assoc()['total'] > 0;
}

function setup_column_exists(mysqli $cn, string $table, string $column): bool
{
    $stmt = $cn->prepare(
        'SELECT COUNT(*) total
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $dbName = DB_NAME;
    $stmt->bind_param('sss', $dbName, $table, $column);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_assoc()['total'] > 0;
}

function setup_ensure_column(mysqli $cn, string $table, string $column, string $definition): void
{
    if (!setup_column_exists($cn, $table, $column)) {
        $cn->query("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

// Abre la base. En hostings gratuitos la base se crea desde el panel y CREATE DATABASE no está permitido.
function setup_open_database(): mysqli
{
    $server = db_server();
    $dbName = DB_NAME;

    try {
        $server->select_db($dbName);
    } catch (mysqli_sql_exception) {
        try {
            $server->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $server->select_db($dbName);
        } catch (mysqli_sql_exception) {
            throw new RuntimeException('La base de datos ' . $dbName . ' no existe y el servidor no permite crearla. Créala desde el panel del hosting.');
        }
    }

    return $server;
}

// Una vez que existe un responsable interno, solo él puede volver a ejecutar la preparación.
function setup_is_locked(): bool
{
    try {
        $cn = setup_open_database();
        if (!setup_table_exists($cn, 'tecnicos')) {
            return false;
        }
        $total = (int)$cn->query('SELECT COUNT(*) total FROM tecnicos')->fetch_assoc()['total'];
        return $total > 0 && !current_tech_id();
    } catch (Throwable) {
        return false;
    }
}

$requiresToken = SETUP_TOKEN !== '' || APP_ENV === 'production';
$locked = setup_is_locked();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$locked) {
    try {
        verify_csrf();

        if ($requiresToken && (SETUP_TOKEN === '' || !hash_equals(SETUP_TOKEN, (string)($_POST['token'] ?? '')))) {
            throw new RuntimeException('El token de instalación no es válido.');
        }

        $alias = trim($_POST['alias'] ?? '');
        $name = trim($_POST['nombre'] ?? '');
        $password = $_POST['password'] ?? '';
        $demoEmail = strtolower(trim($_POST['demo_email'] ?? ''));
        $demoPassword = $_POST['demo_password'] ?? '';

        if ($alias === '' || $name === '' || strlen($password) < 8) {
            throw new RuntimeException('Completa los datos. La contraseña interna debe tener al menos 8 caracteres.');
        }
        if ($demoEmail !== '' && (!filter_var($demoEmail, FILTER_VALIDATE_EMAIL) || strlen($demoPassword) < 8)) {
            throw new RuntimeException('El usuario de prueba necesita un correo válido y una contraseña de al menos 8 caracteres.');
        }

        $server = setup_open_database();

        // El proyecto actual ya no utiliza las tablas de entrevistas de versiones anteriores.
        $server->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['respuesta_entrevista', 'pregunta_entrevista', 'entrevista', 'perfil_entrevistado', 'indicador'] as $old) {
            $server->query("DROP TABLE IF EXISTS `$old`");
        }
        $server->query('SET FOREIGN_KEY_CHECKS = 1');

        $schema = file_get_contents(__DIR__ . '/install/schema.sql');
        $statements = array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $schema))));
        foreach ($statements as $statement) {
            $server->query($statement);
        }

        // Repara instalaciones anteriores sin borrar usuarios ni historial.
        setup_ensure_column($server, 'analisis', 'usuario_id', 'INT UNSIGNED NULL');
        setup_ensure_column($server, 'analisis', 'visitante_hash', 'CHAR(64) NULL');
        setup_ensure_column($server, 'analisis', 'tipo', "VARCHAR(10) NOT NULL DEFAULT 'mensaje'");
        setup_ensure_column($server, 'analisis', 'dominio', 'VARCHAR(253) NULL');
        setup_ensure_column($server, 'analisis', 'puntuacion', 'TINYINT UNSIGNED NOT NULL DEFAULT 0');
        setup_ensure_column($server, 'analisis', 'entrada_hash', 'CHAR(64) NULL');
        setup_ensure_column($server, 'analisis', 'creado_en', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');

        if (setup_column_exists($server, 'analisis', 'riesgo')) {
            $server->query('ALTER TABLE analisis MODIFY riesgo VARCHAR(10) NULL DEFAULT NULL');
        }
        if (setup_column_exists($server, 'analisis', 'indicadores_json')) {
            $server->query('ALTER TABLE analisis MODIFY indicadores_json LONGTEXT NULL');
        }

        setup_ensure_column($server, 'indicadores', 'clave', 'VARCHAR(50) NULL');
        setup_ensure_column($server, 'indicadores', 'peso', 'TINYINT UNSIGNED NOT NULL DEFAULT 0');
        setup_ensure_column($server, 'indicadores', 'activo', 'TINYINT(1) NOT NULL DEFAULT 1');

        setup_ensure_column($server, 'reportes', 'usuario_id', 'INT UNSIGNED NULL');
        setup_ensure_column($server, 'reportes', 'analisis_id', 'CHAR(36) NULL');
        setup_ensure_column($server, 'reportes', 'mensaje', "VARCHAR(500) NOT NULL DEFAULT ''");
        setup_ensure_column($server, 'reportes', 'estado', "VARCHAR(20) NOT NULL DEFAULT 'pendiente'");
        setup_ensure_column($server, 'reportes', 'creado_en', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');

        setup_ensure_column($server, 'encuestas_satisfaccion', 'usuario_id', 'INT UNSIGNED NULL');
        setup_ensure_column($server, 'encuestas_satisfaccion', 'analisis_id', 'CHAR(36) NULL');
        setup_ensure_column($server, 'encuestas_satisfaccion', 'calificacion', 'TINYINT UNSIGNED NOT NULL DEFAULT 5');
        setup_ensure_column($server, 'encuestas_satisfaccion', 'comentario', 'VARCHAR(500) NULL');
        setup_ensure_column($server, 'encuestas_satisfaccion', 'creado_en', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $server->prepare(
            'INSERT INTO tecnicos (alias, nombre, password_hash)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), password_hash = VALUES(password_hash), activo = 1'
        );
        $stmt->bind_param('sss', $alias, $name, $hash);
        $stmt->execute();

        if ($demoEmail !== '') {
            $demoHash = password_hash($demoPassword, PASSWORD_DEFAULT);
            $demoName = 'Usuario de prueba';
            $stmt = $server->prepare(
                'INSERT INTO usuarios (nombre, email, password_hash)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), activo = 1'
            );
            $stmt->bind_param('sss', $demoName, $demoEmail, $demoHash);
            $stmt->execute();
        }

        $message = 'Sistema preparado y estructura revisada correctamente.';
        $locked = !current_tech_id();
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Preparar Escudo Digital</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body class="setup-page">
<main class="auth-shell">
    <section class="auth-card">
        <span class="eyebrow">Configuración inicial</span>
        <h1>Preparar Escudo Digital</h1>
        <p class="muted">Crea o repara la estructura y configura el acceso interno.</p>

        <?php if ($message): ?><div class="alert success"><?= e($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert danger"><?= e($error) ?></div><?php endif; ?>

        <?php if ($locked): ?>
            <div class="alert">El sistema ya está preparado. Para volver a ejecutar este paso inicia sesión en el acceso interno.</div>
            <a class="button primary" href="staff/access.php">Ir al acceso interno</a>
        <?php else: ?>
        <form method="post" class="stack-form">
            <?= csrf_field() ?>
            <?php if ($requiresToken): ?>
            <label>Token de instalación
                <input type="password" name="token" required autocomplete="off">
            </label>
            <?php endif; ?>
            <label>Alias de acceso interno
                <input name="alias" required maxlength="80" autocomplete="username">
            </label>
            <label>Nombre del responsable
                <input name="nombre" required maxlength="100">
            </label>
            <label>Contraseña interna
                <input type="password" name="password" required minlength="8" autocomplete="new-password">
            </label>
            <label>Correo del usuario de prueba (opcional)
                <input type="email" name="demo_email" maxlength="150">
            </label>
            <label>Contraseña del usuario de prueba
                <input type="password" name="demo_password" minlength="8" autocomplete="new-password">
            </label>
            <button class="button primary" type="submit">Preparar sistema</button>
        </form>
        <?php endif; ?>
        <a class="text-link" href="index.php">Ir a la página principal</a>
    </section>
</main>
</body>
</html>
