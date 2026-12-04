<?php
require_once __DIR__ . '/functions.php';
require_user();

$userId = current_user_id();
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

    <section class="panel">
        <div class="panel-head"><h2>Historial reciente</h2><span><?= count($analyses) ?> registros</span></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Fecha</th><th>Tipo</th><th>Dominio</th><th>Puntuación</th><th>Riesgo</th><th>ID</th></tr></thead>
                <tbody>
                <?php if (!$analyses): ?>
                    <tr><td colspan="6" class="empty">Todavía no tienes análisis guardados.</td></tr>
                <?php endif; ?>
                <?php foreach ($analyses as $row): $risk = risk_level((int)$row['puntuacion']); ?>
                    <tr>
                        <td><?= e($row['creado_en']) ?></td>
                        <td><?= e($row['tipo']) ?></td>
                        <td><?= e($row['dominio'] ?? '-') ?></td>
                        <td><strong><?= (int)$row['puntuacion'] ?></strong></td>
                        <td><span class="risk <?= e($risk) ?>"><?= e(risk_label($risk)) ?></span></td>
                        <td class="mono small-text"><?= e($row['id']) ?></td>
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
