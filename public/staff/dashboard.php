<?php
require_once __DIR__ . '/../functions.php';
require_tech();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'report_status') {
            $id = (int)($_POST['id'] ?? 0);
            $status = $_POST['estado'] ?? '';

            if (!in_array($status, ['pendiente', 'revisando', 'cerrado'], true)) {
                throw new RuntimeException('Estado no válido.');
            }

            $stmt = db()->prepare('UPDATE reportes SET estado = ? WHERE id = ?');
            $stmt->bind_param('si', $status, $id);
            $stmt->execute();
            $message = 'Reporte actualizado.';

        } elseif ($action === 'toggle_user') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = db()->prepare('UPDATE usuarios SET activo = IF(activo = 1, 0, 1) WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $message = 'Estado del usuario actualizado.';
        }
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
}

$analyses = db()->query(
    "SELECT a.id, a.tipo, a.dominio, a.puntuacion, a.creado_en, u.email
     FROM analisis a
     LEFT JOIN usuarios u ON u.id = a.usuario_id
     ORDER BY a.creado_en DESC
     LIMIT 100"
)->fetch_all(MYSQLI_ASSOC);

$reports = db()->query(
    "SELECT r.id, r.analisis_id, r.mensaje, r.estado, r.creado_en, u.email
     FROM reportes r
     JOIN usuarios u ON u.id = r.usuario_id
     ORDER BY r.creado_en DESC
     LIMIT 100"
)->fetch_all(MYSQLI_ASSOC);

$surveys = db()->query(
    "SELECT e.id, e.analisis_id, e.calificacion, e.comentario, e.creado_en, u.email
     FROM encuestas_satisfaccion e
     JOIN usuarios u ON u.id = e.usuario_id
     ORDER BY e.creado_en DESC
     LIMIT 100"
)->fetch_all(MYSQLI_ASSOC);

$users = db()->query(
    "SELECT id, nombre, email, activo, creado_en
     FROM usuarios
     ORDER BY creado_en DESC
     LIMIT 100"
)->fetch_all(MYSQLI_ASSOC);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Centro de control | Escudo Digital</title>
    <link rel="stylesheet" href="../assets/styles.css">
</head>
<body class="tech-dashboard">
<header class="tech-header">
    <div class="container nav-wrap">
        <strong>Escudo Digital · Centro de control</strong>
        <nav><span><?= e($_SESSION['tech_name'] ?? '') ?></span><a class="button small ghost-light" href="reportes.php">Reportes</a><a class="button small ghost-light" href="logout.php">Cerrar sesión</a></nav>
    </div>
</header>

<main class="container dashboard-shell">
    <div class="dashboard-title">
        <div><span class="eyebrow">Supervisión interna</span><h1>Actividad del sistema</h1><p class="muted">Historial, reportes, satisfacción y estado de cuentas.</p></div>
    </div>

    <?php if ($message): ?><div class="alert success"><?= e($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert danger"><?= e($error) ?></div><?php endif; ?>

    <div class="stats-grid">
        <article><span>Análisis recientes</span><strong><?= count($analyses) ?></strong></article>
        <article><span>Reportes visibles</span><strong><?= count($reports) ?></strong></article>
        <article><span>Encuestas visibles</span><strong><?= count($surveys) ?></strong></article>
        <article><span>Usuarios visibles</span><strong><?= count($users) ?></strong></article>
    </div>

    <section class="panel">
        <div class="panel-head"><h2>Historial de análisis</h2><span>Últimos 100</span></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Tipo</th><th>Dominio</th><th>Puntos</th><th>Riesgo</th><th>ID</th></tr></thead>
            <tbody>
            <?php if (!$analyses): ?><tr><td colspan="7" class="empty">No hay análisis.</td></tr><?php endif; ?>
            <?php foreach ($analyses as $row): $risk = risk_level((int)$row['puntuacion']); ?>
                <tr>
                    <td><?= e($row['creado_en']) ?></td>
                    <td><?= e($row['email'] ?? 'Invitado') ?></td>
                    <td><?= e($row['tipo']) ?></td>
                    <td><?= e($row['dominio'] ?? '-') ?></td>
                    <td><?= (int)$row['puntuacion'] ?></td>
                    <td><span class="risk <?= e($risk) ?>"><?= e(risk_label($risk)) ?></span></td>
                    <td class="mono small-text"><?= e($row['id']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Reportes</h2></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Análisis</th><th>Comentario</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
            <?php if (!$reports): ?><tr><td colspan="6" class="empty">No hay reportes.</td></tr><?php endif; ?>
            <?php foreach ($reports as $row): ?>
                <tr>
                    <td><?= e($row['creado_en']) ?></td>
                    <td><?= e($row['email']) ?></td>
                    <td class="mono small-text"><?= e($row['analisis_id'] ?? '-') ?></td>
                    <td><?= e($row['mensaje']) ?></td>
                    <td><?= e($row['estado']) ?></td>
                    <td>
                        <form method="post" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="report_status">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <select name="estado">
                                <?php foreach (['pendiente', 'revisando', 'cerrado'] as $status): ?>
                                    <option value="<?= $status ?>" <?= $row['estado'] === $status ? 'selected' : '' ?>><?= ucfirst($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="button tiny" type="submit">Guardar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Encuestas de satisfacción</h2></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Análisis</th><th>Calificación</th><th>Comentario</th></tr></thead>
            <tbody>
            <?php if (!$surveys): ?><tr><td colspan="5" class="empty">No hay respuestas.</td></tr><?php endif; ?>
            <?php foreach ($surveys as $row): ?>
                <tr>
                    <td><?= e($row['creado_en']) ?></td>
                    <td><?= e($row['email']) ?></td>
                    <td class="mono small-text"><?= e($row['analisis_id'] ?? '-') ?></td>
                    <td><?= (int)$row['calificacion'] ?>/5</td>
                    <td><?= e($row['comentario'] ?? '-') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Usuarios</h2></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Nombre</th><th>Correo</th><th>Alta</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
            <?php if (!$users): ?><tr><td colspan="5" class="empty">No hay usuarios.</td></tr><?php endif; ?>
            <?php foreach ($users as $user): ?>
                <tr>
                    <td><?= e($user['nombre']) ?></td>
                    <td><?= e($user['email']) ?></td>
                    <td><?= e($user['creado_en']) ?></td>
                    <td><?= (int)$user['activo'] ? 'Activo' : 'Bloqueado' ?></td>
                    <td>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_user">
                            <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
                            <button class="button tiny <?= (int)$user['activo'] ? 'danger-button' : '' ?>" type="submit">
                                <?= (int)$user['activo'] ? 'Bloquear' : 'Activar' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
</main>
</body>
</html>
