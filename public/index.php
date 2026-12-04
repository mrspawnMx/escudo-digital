<?php
require_once __DIR__ . '/functions.php';
$userLogged = current_user_id();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Escudo Digital | Analiza antes de abrir</title>
    <meta name="description" content="Analiza mensajes y enlaces sospechosos antes de interactuar con ellos.">
    <?= csrf_meta() ?>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
<header class="site-header">
    <div class="container nav-wrap">
        <a class="brand" href="index.php"><span class="shield">ED</span><span>Escudo Digital</span></a>
        <nav>
            <?php if ($userLogged): ?>
                <a href="dashboard.php">Mi cuenta</a>
                <a class="button small ghost" href="logout.php">Salir</a>
            <?php else: ?>
                <a href="login.php">Iniciar sesión</a>
                <a class="button small primary" href="register.php">Crear cuenta</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main>
<section class="hero">
    <div class="container hero-grid">
        <div>
            <span class="eyebrow">Revisión preventiva</span>
            <h1>Analiza antes de confiar.</h1>
            <p class="lead">Revisa mensajes y enlaces sospechosos sin abrir la dirección. Obtén una puntuación, señales detectadas y una recomendación clara.</p>
            <div class="trust-row"><span>No abrimos enlaces</span><span>Resultado explicable</span><span>Respuesta inmediata</span></div>
        </div>

        <section class="scan-card">
            <div class="card-head">
                <div>
                    <h2>Analizar contenido</h2>
                    <p><?= $userLogged ? 'Tus análisis se guardarán en tu historial.' : 'Tienes un análisis gratuito antes de registrarte.' ?></p>
                </div>
            </div>
            <div id="scanAlert" class="alert hidden"></div>
            <form id="scanForm" class="stack-form">
                <label>Tipo de análisis
                    <select id="scanType" name="type">
                        <option value="mensaje">Mensaje</option>
                        <option value="url">URL</option>
                    </select>
                </label>
                <label id="contentLabel">Mensaje o contenido
                    <textarea id="scanContent" name="content" rows="7" maxlength="5000" placeholder="Pega aquí el mensaje que deseas revisar..." required></textarea>
                </label>
                <button class="button primary wide" type="submit">Analizar ahora</button>
            </form>
            <div id="scanLoading" class="loading hidden">Analizando contenido...</div>
            <div id="scanResult" class="result-card hidden"></div>
        </section>
    </div>
</section>

<section class="how">
    <div class="container">
        <div class="section-title"><span class="eyebrow">Cómo te ayuda</span><h2>Una respuesta sencilla, no una caja negra</h2></div>
        <div class="feature-grid">
            <article><div class="feature-icon">01</div><h3>Puntuación de riesgo</h3><p>Clasifica el resultado de 0 a 100 para facilitar la decisión.</p></article>
            <article><div class="feature-icon">02</div><h3>Señales detectadas</h3><p>Muestra qué elementos del mensaje o dominio aumentaron el riesgo.</p></article>
            <article><div class="feature-icon">03</div><h3>Recomendación</h3><p>Indica qué hacer antes de abrir un enlace o proporcionar información.</p></article>
        </div>
    </div>
</section>
</main>

<footer><div class="container footer-wrap"><strong>Escudo Digital</strong><span>Herramienta preventiva. Verifica siempre por canales oficiales.</span></div></footer>
<script src="assets/app.js"></script>
</body>
</html>
