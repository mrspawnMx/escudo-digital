<?php
require_once __DIR__ . '/functions.php';
require_user();

$userId = current_user_id();

// Operaciones del módulo «Mis reportes» (actualizar y eliminar) y borrado de análisis propios.
// El alta del reporte se hace desde el formulario de abajo, que llama a api.php.
$postAction = (string)($_POST['action'] ?? '');

// Solo se procesan las acciones propias de esta página; cualquier otro POST
// (por ejemplo, un formulario reenviado tras una redirección) muestra la página normal.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($postAction, ['report_update', 'report_delete', 'analysis_delete'], true)) {
    try {
        verify_csrf();
        $action = $postAction;

        if ($action === 'report_update') {
            $reportId = (int)($_POST['id'] ?? 0);
            $text = trim((string)($_POST['mensaje'] ?? ''));
            $length = text_length($text);

            if ($length < 5 || $length > 500) {
                throw new RuntimeException('El comentario debe tener entre 5 y 500 caracteres.');
            }

            // Solo el dueño puede editarlo y solo mientras nadie lo ha revisado.
            $stmt = db()->prepare(
                "UPDATE reportes SET mensaje = ?
                 WHERE id = ? AND usuario_id = ? AND estado = 'pendiente'"
            );
            $stmt->bind_param('sii', $text, $reportId, $userId);
            $stmt->execute();
            $_SESSION['flash'] = $stmt->affected_rows > 0
                ? ['success', 'Reporte actualizado.']
                : ['danger', 'Ese reporte ya no se puede editar.'];

        } elseif ($action === 'report_delete') {
            $reportId = (int)($_POST['id'] ?? 0);
            $stmt = db()->prepare(
                "DELETE FROM reportes
                 WHERE id = ? AND usuario_id = ? AND estado = 'pendiente'"
            );
            $stmt->bind_param('ii', $reportId, $userId);
            $stmt->execute();
            $_SESSION['flash'] = $stmt->affected_rows > 0
                ? ['success', 'Reporte eliminado.']
                : ['danger', 'Ese reporte ya no se puede eliminar.'];

        } elseif ($action === 'analysis_delete') {
            $analysisId = (string)($_POST['id'] ?? '');
            // ON DELETE CASCADE borra sus indicadores; reportes y encuestas quedan con analisis_id = NULL.
            $stmt = db()->prepare('DELETE FROM analisis WHERE id = ? AND usuario_id = ?');
            $stmt->bind_param('si', $analysisId, $userId);
            $stmt->execute();
            $_SESSION['flash'] = $stmt->affected_rows > 0
                ? ['success', 'Análisis eliminado de tu historial.']
                : ['danger', 'No se encontró ese análisis.'];
        }
    } catch (RuntimeException $ex) {
        $_SESSION['flash'] = ['danger', $ex->getMessage()];
    }

    header('Location: dashboard.php');
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$stmt = db()->prepare(
    'SELECT id, tipo, dominio, puntuacion, creado_en
     FROM analisis
     WHERE usuario_id = ?
     ORDER BY creado_en DESC
     LIMIT 30'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$analyses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = db()->prepare(
    'SELECT id, analisis_id, mensaje, estado, creado_en
     FROM reportes
     WHERE usuario_id = ?
     ORDER BY creado_en DESC'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$myReports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mi cuenta | Escudo Digital</title>
    <?= csrf_meta() ?>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body class="dashboard-page">
<header class="site-header">
    <div class="container nav-wrap">
        <a class="brand" href="index.php"><span class="shield">ED</span><span>Escudo Digital</span></a>
        <nav><a href="index.php">Nuevo análisis</a><a class="button small ghost" href="logout.php">Salir</a></nav>
    </div>
</header>

<main class="container dashboard-shell">
    <div class="dashboard-title">
        <div>
            <span class="eyebrow">Cuenta personal</span>
            <h1>Hola, <?= e($_SESSION['user_name'] ?? 'usuario') ?></h1>
            <p class="muted">Consulta tus resultados y comparte comentarios cuando lo necesites.</p>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert <?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif; ?>

    <section class="panel">
        <div class="panel-head"><h2>Historial reciente</h2><span><?= count($analyses) ?> registros</span></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Fecha</th><th>Tipo</th><th>Dominio</th><th>Puntuación</th><th>Riesgo</th><th>ID</th><th></th></tr></thead>
                <tbody>
                <?php if (!$analyses): ?>
                    <tr><td colspan="7" class="empty">Todavía no tienes análisis guardados.</td></tr>
                <?php endif; ?>
                <?php foreach ($analyses as $row): $risk = risk_level((int)$row['puntuacion']); ?>
                    <tr>
                        <td><?= e($row['creado_en']) ?></td>
                        <td><?= e($row['tipo']) ?></td>
                        <td><?= e($row['dominio'] ?? '-') ?></td>
                        <td><strong><?= (int)$row['puntuacion'] ?></strong></td>
                        <td><span class="risk <?= e($risk) ?>"><?= e(risk_label($risk)) ?></span></td>
                        <td class="mono small-text"><?= e($row['id']) ?></td>
                        <td>
                            <form method="post" class="inline-form" onsubmit="return confirm('¿Eliminar este análisis de tu historial?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="analysis_delete">
                                <input type="hidden" name="id" value="<?= e($row['id']) ?>">
                                <button class="button small danger-ghost" type="submit">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Mis reportes</h2><span><?= count($myReports) ?> registros</span></div>
        <p class="muted">Mientras un reporte siga pendiente puedes corregir el comentario o eliminarlo. Cuando el centro de control lo revisa ya no se modifica.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Fecha</th><th>Comentario</th><th>Análisis</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php if (!$myReports): ?>
                    <tr><td colspan="5" class="empty">Todavía no has enviado reportes.</td></tr>
                <?php endif; ?>
                <?php foreach ($myReports as $rep): $editable = $rep['estado'] === 'pendiente'; ?>
                    <tr>
                        <td><?= e($rep['creado_en']) ?></td>
                        <td class="report-text"><?= e($rep['mensaje']) ?></td>
                        <td class="mono small-text"><?= e($rep['analisis_id'] ? substr($rep['analisis_id'], 0, 8) . '…' : 'Sin relacionar') ?></td>
                        <td><span class="status <?= e($rep['estado']) ?>"><?= e(ucfirst($rep['estado'])) ?></span></td>
                        <td>
                            <?php if ($editable): ?>
                                <details class="edit-box">
                                    <summary class="button small ghost">Editar</summary>
                                    <form method="post" class="stack-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="report_update">
                                        <input type="hidden" name="id" value="<?= (int)$rep['id'] ?>">
                                        <textarea name="mensaje" rows="3" minlength="5" maxlength="500" required><?= e($rep['mensaje']) ?></textarea>
                                        <button class="button small primary" type="submit">Guardar cambios</button>
                                    </form>
                                </details>
                                <form method="post" class="inline-form" onsubmit="return confirm('¿Eliminar este reporte?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="report_delete">
                                    <input type="hidden" name="id" value="<?= (int)$rep['id'] ?>">
                                    <button class="button small danger-ghost" type="submit">Eliminar</button>
                                </form>
                            <?php else: ?>
                                <span class="muted small-text"><?= $rep['estado'] === 'cerrado' ? 'Atendido por el centro de control' : 'En revisión por el centro de control' ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="two-panels">
        <section class="panel">
            <h2>Reportar un problema</h2>
            <p class="muted">Puedes relacionar el reporte con uno de tus análisis.</p>
            <div id="reportAlert" class="alert hidden"></div>
            <form id="reportForm" class="stack-form">
                <label>Análisis relacionado (opcional)
                    <select name="analysis_id">
                        <option value="">Sin relacionar</option>
                        <?php foreach ($analyses as $row): ?>
                            <option value="<?= e($row['id']) ?>"><?= e($row['creado_en']) ?> · <?= e($row['tipo']) ?> · <?= (int)$row['puntuacion'] ?>/100</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Comentario<textarea name="message" rows="4" minlength="5" maxlength="500" required></textarea></label>
                <button class="button primary" type="submit">Enviar reporte</button>
            </form>
        </section>

        <section class="panel">
            <h2>Encuesta de satisfacción</h2>
            <p class="muted">Tu respuesta ayuda a mejorar la experiencia.</p>
            <div id="surveyAlert" class="alert hidden"></div>
            <form id="surveyForm" class="stack-form">
                <label>Análisis relacionado (opcional)
                    <select name="analysis_id">
                        <option value="">Sin relacionar</option>
                        <?php foreach ($analyses as $row): ?>
                            <option value="<?= e($row['id']) ?>"><?= e($row['creado_en']) ?> · <?= e($row['tipo']) ?> · <?= (int)$row['puntuacion'] ?>/100</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Calificación
                    <select name="rating" required>
                        <option value="">Selecciona</option>
                        <option value="5">5 - Excelente</option>
                        <option value="4">4 - Buena</option>
                        <option value="3">3 - Regular</option>
                        <option value="2">2 - Mala</option>
                        <option value="1">1 - Muy mala</option>
                    </select>
                </label>
                <label>Comentario (opcional)<textarea name="comment" rows="4" maxlength="500"></textarea></label>
                <button class="button primary" type="submit">Enviar opinión</button>
            </form>
        </section>
    </div>
</main>
<script src="assets/app.js"></script>
</body>
</html>
