<?php
require_once __DIR__ . '/../functions.php';

if (current_tech_id()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $alias = trim($_POST['alias'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = db()->prepare('SELECT id, nombre, password_hash, activo FROM tecnicos WHERE alias = ? LIMIT 1');
        $stmt->bind_param('s', $alias);
        $stmt->execute();
        $tech = $stmt->get_result()->fetch_assoc();

        if (!$tech || !password_verify($password, $tech['password_hash'])) {
            throw new RuntimeException('Credenciales no válidas.');
        }
        if (!(int)$tech['activo']) {
            throw new RuntimeException('El acceso interno está deshabilitado.');
        }

        session_regenerate_id(true);
        $_SESSION['tech_id'] = (int)$tech['id'];
        $_SESSION['tech_name'] = $tech['nombre'];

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
    <title>Acceso interno</title>
    <link rel="stylesheet" href="../assets/styles.css">
</head>
<body class="internal-page">
<main class="auth-shell">
<section class="auth-card internal-card">
    <span class="eyebrow">Acceso restringido</span>
    <h1>Centro de control</h1>
    <p class="muted">Autenticación para personal autorizado.</p>
    <?php if ($error): ?><div class="alert danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="stack-form">
        <?= csrf_field() ?>
        <label>Alias<input name="alias" required autocomplete="username"></label>
        <label>Contraseña<input type="password" name="password" required autocomplete="current-password"></label>
        <button class="button dark" type="submit">Entrar</button>
    </form>
</section>
</main>
</body>
</html>
