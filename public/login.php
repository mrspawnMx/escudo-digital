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

        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            throw new RuntimeException('Escribe un correo y una contraseña válidos.');
        }

        $stmt = db()->prepare('SELECT id, nombre, password_hash, activo FROM usuarios WHERE email = ? LIMIT 1');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            throw new RuntimeException('Correo o contraseña incorrectos.');
        }

        if (!(int)$user['activo']) {
            throw new RuntimeException('Esta cuenta se encuentra desactivada.');
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_name'] = $user['nombre'];

        header('Location: dashboard.php');
        exit;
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
    <title>Acceder | Escudo Digital</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body class="auth-page">
<main class="auth-shell">
<section class="auth-card">
    <a class="brand compact" href="index.php">Escudo Digital</a>
    <h1>Bienvenido</h1>
    <p class="muted">Accede a tu historial y continúa analizando.</p>

    <?php if ($error): ?><div class="alert danger"><?= e($error) ?></div><?php endif; ?>

    <form method="post" class="stack-form">
        <?= csrf_field() ?>
        <label>Correo<input type="email" name="email" required autocomplete="email"></label>
        <label>Contraseña<input type="password" name="password" required autocomplete="current-password"></label>
        <button class="button primary" type="submit">Iniciar sesión</button>
    </form>
    <p class="auth-switch">¿No tienes cuenta? <a href="register.php">Regístrate</a></p>
</section>
</main>
</body>
</html>
