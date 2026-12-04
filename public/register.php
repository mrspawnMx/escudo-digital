<?php
require_once __DIR__ . '/functions.php';

if (current_user_id()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();

        $name = trim($_POST['nombre'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if (strlen($name) < 2) {
            throw new RuntimeException('Escribe un nombre válido.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Escribe un correo válido.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('La contraseña debe tener al menos 8 caracteres.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = db()->prepare('INSERT INTO usuarios (nombre, email, password_hash) VALUES (?, ?, ?)');
        $stmt->bind_param('sss', $name, $email, $hash);
        $stmt->execute();

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)db()->insert_id;
        $_SESSION['user_name'] = $name;

        header('Location: dashboard.php');
        exit;
    } catch (mysqli_sql_exception $ex) {
        $error = $ex->getCode() === 1062 ? 'Ese correo ya está registrado.' : (APP_DEBUG ? $ex->getMessage() : 'No fue posible crear la cuenta.');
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
    <title>Crear cuenta | Escudo Digital</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body class="auth-page">
<main class="auth-shell">
<section class="auth-card">
    <a class="brand compact" href="index.php">Escudo Digital</a>
    <h1>Crear cuenta</h1>
    <p class="muted">Continúa analizando mensajes y enlaces después de tu prueba gratuita.</p>
    <?php if ($error): ?><div class="alert danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="stack-form">
        <?= csrf_field() ?>
        <label>Nombre<input name="nombre" required maxlength="100"></label>
        <label>Correo<input type="email" name="email" required maxlength="150" autocomplete="email"></label>
        <label>Contraseña<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <button class="button primary" type="submit">Crear cuenta</button>
    </form>
    <p class="auth-switch">¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></p>
</section>
</main>
</body>
</html>
