<?php
// Reportes del negocio para el centro de control.
// Cada consulta es una de las del catálogo SQL del proyecto (ver database/escudo_digital_db.sql).
require_once __DIR__ . '/../functions.php';
require_tech();

// Reporte 1. Análisis por nivel de riesgo: cuántos hay, promedio de puntuación y rango.
$byRisk = db()->query(
    "SELECT CASE
                WHEN puntuacion >= 80 THEN 'critico'
                WHEN puntuacion >= 60 THEN 'alto'
                WHEN puntuacion >= 30 THEN 'medio'
                ELSE 'bajo'
            END AS nivel,
            COUNT(*) AS total,
            ROUND(AVG(puntuacion), 1) AS promedio,
            MIN(puntuacion) AS minimo,
            MAX(puntuacion) AS maximo
     FROM analisis
     GROUP BY nivel
     ORDER BY MIN(puntuacion)"
)->fetch_all(MYSQLI_ASSOC);

// Reporte 2. Señales de fraude más frecuentes (une analisis_indicador con indicadores).
$topIndicators = db()->query(
    "SELECT i.nombre, i.peso, COUNT(ai.analisis_id) AS veces
     FROM indicadores i
     INNER JOIN analisis_indicador ai ON ai.indicador_id = i.id
     GROUP BY i.id, i.nombre, i.peso
     ORDER BY veces DESC, i.peso DESC
     LIMIT 10"
)->fetch_all(MYSQLI_ASSOC);

// Reporte 3. Actividad por usuario registrado: análisis, reportes y satisfacción promedio.
$activity = db()->query(
    "SELECT u.nombre, u.email,
            (SELECT COUNT(*) FROM analisis a WHERE a.usuario_id = u.id) AS analisis,
            (SELECT COUNT(*) FROM reportes r WHERE r.usuario_id = u.id) AS reportes,
            (SELECT ROUND(AVG(e.calificacion), 1)
               FROM encuestas_satisfaccion e WHERE e.usuario_id = u.id) AS satisfaccion
     FROM usuarios u
     ORDER BY analisis DESC, u.nombre
     LIMIT 50"
)->fetch_all(MYSQLI_ASSOC);

$totalAnalyses = array_sum(array_map(fn ($r) => (int)$r['total'], $byRisk)) ?: 1;
$maxTimes = max(array_map(fn ($r) => (int)$r['veces'], $topIndicators) ?: [1]);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reportes | Escudo Digital</title>
    <link rel="stylesheet" href="../assets/styles.css">
</head>
<body class="tech-dashboard">
<header class="tech-header">
    <div class="container nav-wrap">
        <strong>Escudo Digital · Centro de control</strong>
        <nav>
            <a class="button small ghost-light" href="dashboard.php">Actividad</a>
            <a class="button small ghost-light" href="logout.php">Cerrar sesión</a>
        </nav>
    </div>
</header>

<main class="container dashboard-shell">
    <div class="dashboard-title">
        <div><span class="eyebrow">Consultas del negocio</span><h1>Reportes</h1>
            <p class="muted">Datos calculados en el momento desde la base de datos escudo_digital_db.</p></div>
    </div>

    <div class="report-grid">
        <section class="panel">
            <div class="panel-head"><h2>1. Análisis por nivel de riesgo</h2><span><?= $totalAnalyses ?> análisis</span></div>
            <div class="table-wrap"><table>
                <thead><tr><th>Nivel</th><th>Total</th><th>Porcentaje</th><th>Promedio</th><th>Mínimo</th><th>Máximo</th></tr></thead>
                <tbody>
                <?php if (!$byRisk): ?><tr><td colspan="6" class="empty">Aún no hay análisis.</td></tr><?php endif; ?>
                <?php foreach ($byRisk as $r): $pct = round((int)$r['total'] * 100 / $totalAnalyses); ?>
                    <tr>
                        <td><span class="risk <?= e($r['nivel']) ?>"><?= e(risk_label($r['nivel'])) ?></span></td>
                        <td><strong><?= (int)$r['total'] ?></strong></td>
                        <td class="bar-cell"><div class="bar-row"><div class="bar-track"><div class="bar" style="width: <?= $pct ?>%"></div></div><span><?= $pct ?> %</span></div></td>
                        <td><?= e($r['promedio']) ?></td>
                        <td><?= (int)$r['minimo'] ?></td>
                        <td><?= (int)$r['maximo'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p class="sql-note">Consulta con CASE, COUNT, AVG, MIN y MAX agrupada por nivel (GROUP BY).</p>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>2. Señales de fraude más detectadas</h2><span>Top 10</span></div>
            <div class="table-wrap"><table>
                <thead><tr><th>Señal</th><th>Peso</th><th>Veces detectada</th></tr></thead>
                <tbody>
                <?php if (!$topIndicators): ?><tr><td colspan="3" class="empty">Aún no hay señales registradas.</td></tr><?php endif; ?>
                <?php foreach ($topIndicators as $r): $w = round((int)$r['veces'] * 100 / $maxTimes); ?>
                    <tr>
                        <td><?= e($r['nombre']) ?></td>
                        <td><?= (int)$r['peso'] ?></td>
                        <td class="bar-cell"><div class="bar-row"><div class="bar-track"><div class="bar" style="width: <?= $w ?>%"></div></div><span><?= (int)$r['veces'] ?></span></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p class="sql-note">Consulta multitabla (INNER JOIN entre indicadores y analisis_indicador) con COUNT y GROUP BY.</p>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>3. Actividad por usuario registrado</h2><span><?= count($activity) ?> usuarios</span></div>
            <div class="table-wrap"><table>
                <thead><tr><th>Usuario</th><th>Correo</th><th>Análisis</th><th>Reportes</th><th>Satisfacción promedio</th></tr></thead>
                <tbody>
                <?php if (!$activity): ?><tr><td colspan="5" class="empty">Aún no hay usuarios.</td></tr><?php endif; ?>
                <?php foreach ($activity as $r): ?>
                    <tr>
                        <td><?= e($r['nombre']) ?></td>
                        <td><?= e($r['email']) ?></td>
                        <td><strong><?= (int)$r['analisis'] ?></strong></td>
                        <td><?= (int)$r['reportes'] ?></td>
                        <td><?= $r['satisfaccion'] !== null ? e($r['satisfaccion']) . ' / 5' : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p class="sql-note">Consulta con subconsultas correlacionadas (COUNT y AVG por cada usuario).</p>
        </section>
    </div>
</main>
</body>
</html>
