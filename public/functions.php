<?php
require_once __DIR__ . '/config.php';

// Detecta HTTPS también cuando el hosting termina el cifrado en un proxy.
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
}

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
}

if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
    session_name('escudo_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Conexión al servidor sin seleccionar una base. Solo la usa setup.php.
function db_server(): mysqli
{
    $cn = new mysqli(DB_HOST, DB_USER, DB_PASS, null, DB_PORT);
    $cn->set_charset('utf8mb4');
    return $cn;
}

// Conexión normal a la base de datos de Escudo Digital.
function db(): mysqli
{
    static $cn = null;

    if ($cn === null) {
        $cn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        $cn->set_charset('utf8mb4');
    }

    return $cn;
}

// Longitud en caracteres (no en bytes) para que los acentos no cuenten doble.
function text_length(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}

// Escapa texto antes de imprimirlo en HTML.
function e(?string $text): string
{
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

// Devuelve una respuesta JSON y termina la ejecución.
function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Genera un UUID v4 para identificar cada análisis.
function uuid_v4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

// IP del cliente. Detrás de un proxy de confianza se toma la primera de X-Forwarded-For.
function client_ip(): string
{
    if (TRUST_PROXY) {
        $forwarded = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        $first = trim(explode(',', $forwarded)[0] ?? '');
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }

    return $_SERVER['REMOTE_ADDR'] ?? 'desconocida';
}

// No guarda la IP directamente. Guarda un hash HMAC de la dirección del visitante.
function visitor_hash(): string
{
    return hash_hmac('sha256', client_ip(), APP_KEY);
}

// Usuario con sesión. Si un técnico bloqueó la cuenta, la sesión deja de ser válida de inmediato.
function current_user_id(): ?int
{
    static $checked = null;

    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    if ($checked === null) {
        $id = (int)$_SESSION['user_id'];

        try {
            $stmt = db()->prepare('SELECT activo FROM usuarios WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $checked = ($row && (int)$row['activo'] === 1) ? $id : 0;

            if ($checked === 0) {
                unset($_SESSION['user_id'], $_SESSION['user_name']);
            }
        } catch (mysqli_sql_exception) {
            $checked = 0; // Sin base de datos no se confía en la sesión.
        }
    }

    return $checked ?: null;
}

function current_tech_id(): ?int
{
    return isset($_SESSION['tech_id']) ? (int)$_SESSION['tech_id'] : null;
}

function require_user(): void
{
    if (!current_user_id()) {
        header('Location: login.php');
        exit;
    }
}

function require_tech(): void
{
    if (!current_tech_id()) {
        header('Location: access.php');
        exit;
    }
}

// Protección CSRF para formularios PHP tradicionales.
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }

    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';

    if (!$sent || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        throw new RuntimeException('La solicitud no pudo validarse. Recarga la página e inténtalo de nuevo.');
    }
}

// La API recibe el token en la cabecera X-CSRF-Token; la página lo publica en <meta name="csrf-token">.
function verify_api_csrf(): bool
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return $sent !== '' && hash_equals($_SESSION['csrf'] ?? '', $sent);
}

function csrf_meta(): string
{
    return '<meta name="csrf-token" content="' . e(csrf_token()) . '">';
}

function risk_level(int $score): string
{
    return match (true) {
        $score >= 80 => 'critico',
        $score >= 60 => 'alto',
        $score >= 30 => 'medio',
        default => 'bajo',
    };
}

// Texto para mostrar el nivel de riesgo con acentos.
function risk_label(string $risk): string
{
    return ['bajo' => 'Bajo', 'medio' => 'Medio', 'alto' => 'Alto', 'critico' => 'Crítico'][$risk] ?? ucfirst($risk);
}

function recommendation(int $score): string
{
    return match (true) {
        $score >= 80 => 'No abras enlaces ni proporciones datos. Verifica directamente con la institución.',
        $score >= 60 => 'No interactúes con el contenido hasta verificarlo por un canal oficial.',
        $score >= 30 => 'Revisa remitente, dominio y solicitudes antes de continuar.',
        default => 'No se detectaron señales fuertes. Aun así, verifica el remitente si no esperabas el mensaje.',
    };
}

// Analiza la estructura de una URL sin abrirla ni hacer solicitudes externas.
function analyze_url_value(string $url): array
{
    $url = trim($url);

    if (strlen($url) > 2048) {
        throw new InvalidArgumentException('La URL supera el tamaño permitido.');
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        throw new InvalidArgumentException('La URL no tiene un formato válido. Incluye http:// o https://');
    }

    $parts = parse_url($url);
    $scheme = strtolower($parts['scheme'] ?? '');
    $host = strtolower($parts['host'] ?? '');
    $port = $parts['port'] ?? null;

    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        throw new InvalidArgumentException('Solo se aceptan direcciones HTTP o HTTPS con dominio válido.');
    }

    $score = 0;
    $indicators = [];

    if ($scheme === 'http') {
        $score += 10;
        $indicators[] = 'HTTP sin cifrado';
    }

    $shorteners = ['bit.ly', 'tinyurl.com', 't.co', 'cutt.ly', 'is.gd', 'ow.ly'];
    if (in_array($host, $shorteners, true)) {
        $score += 20;
        $indicators[] = 'Acortador de URL';
    }

    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $score += 20;
        $indicators[] = 'Dirección IP como dominio';
    }

    if (str_contains($host, 'xn--')) {
        $score += 20;
        $indicators[] = 'Punycode en el dominio';
    }

    if (preg_match('/(login|secure|verify|account|bank|banco|pago|premio|soporte|actualiza)/i', $host)) {
        $score += 15;
        $indicators[] = 'Términos sospechosos en el dominio';
    }

    if (substr_count($host, '-') >= 3) {
        $score += 10;
        $indicators[] = 'Tres o más guiones en el dominio';
    }

    if (strlen($url) > 120) {
        $score += 10;
        $indicators[] = 'URL muy larga';
    }

    if ($port !== null && !in_array((int)$port, [80, 443], true)) {
        $score += 10;
        $indicators[] = 'Puerto poco habitual';
    }

    return [
        'score' => min($score, 100),
        'indicators' => array_values(array_unique($indicators)),
        'domain' => $host,
    ];
}

// Analiza mensajes o URLs usando reglas explicables.
function analyze_content(string $type, string $content): array
{
    $type = strtolower(trim($type));
    $content = trim($content);

    if (!in_array($type, ['mensaje', 'url'], true)) {
        throw new InvalidArgumentException('Tipo de análisis no válido.');
    }

    if ($content === '') {
        throw new InvalidArgumentException('Escribe un mensaje o una URL para analizar.');
    }

    if ($type === 'mensaje' && text_length($content) > 5000) {
        throw new InvalidArgumentException('El mensaje supera el límite de 5000 caracteres.');
    }

    if ($type === 'url') {
        $urlResult = analyze_url_value($content);
        $score = $urlResult['score'];
        $indicators = $urlResult['indicators'];
        $domain = $urlResult['domain'];
    } else {
        $score = 0;
        $indicators = [];
        $domain = null;

        $rules = [
            ['/(urgente|inmediatamente|ahora mismo|último aviso|ultimo aviso)/iu', 10, 'Lenguaje de urgencia'],
            ['/(suspendid[ao]|bloquead[ao]|cancelaremos|multa|sanción|sancion)/iu', 15, 'Amenaza de bloqueo o sanción'],
            ['/(contraseña|contrasena|password|código de seguridad|codigo de seguridad|otp|pin)/iu', 30, 'Solicitud de credenciales o códigos'],
            ['/(pago inmediato|transferencia|tarjeta|datos bancarios|depósito|deposito)/iu', 25, 'Solicitud de pago o datos financieros'],
            ['/(curp|ine|documento de identidad|datos personales|fecha de nacimiento)/iu', 20, 'Solicitud de datos personales'],
            ['/(ganaste|premio|regalo|sorteo|felicidades.*ganador)/iu', 15, 'Promesa de premio inesperado'],
        ];

        foreach ($rules as [$pattern, $points, $label]) {
            if (preg_match($pattern, $content)) {
                $score += $points;
                $indicators[] = $label;
            }
        }

        preg_match_all('~https?://[^\s<>"\']+~i', $content, $matches);

        foreach ($matches[0] as $foundUrl) {
            try {
                $urlResult = analyze_url_value(rtrim($foundUrl, '.,;:)'));
                $score += $urlResult['score'];
                $indicators = array_merge($indicators, $urlResult['indicators']);
                $domain ??= $urlResult['domain'];
            } catch (InvalidArgumentException) {
                // Una URL mal formada dentro del mensaje no detiene todo el análisis.
            }
        }
    }

    $score = min($score, 100);
    $indicators = array_values(array_unique($indicators));

    return [
        'type' => $type,
        'domain' => $domain,
        'score' => $score,
        'risk' => risk_level($score),
        'indicators' => $indicators,
        'recommendation' => recommendation($score),
    ];
}

function guest_already_used(string $hash): bool
{
    $stmt = db()->prepare('SELECT ip_hash FROM pruebas_gratis WHERE ip_hash = ? LIMIT 1');
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    return (bool)$stmt->get_result()->fetch_assoc();
}

// Comprueba que un análisis pertenezca al usuario autenticado.
function analysis_belongs_to_user(string $analysisId, int $userId): bool
{
    $stmt = db()->prepare('SELECT id FROM analisis WHERE id = ? AND usuario_id = ? LIMIT 1');
    $stmt->bind_param('si', $analysisId, $userId);
    $stmt->execute();
    return (bool)$stmt->get_result()->fetch_assoc();
}

// Guarda solo metadatos; no almacena el mensaje ni la URL completa.
function save_analysis(array $result, string $content, ?int $userId, ?string $visitorHash): string
{
    $cn = db();
    $id = uuid_v4();
    $inputHash = hash('sha256', $content);

    $cn->begin_transaction();

    try {
        $stmt = $cn->prepare(
            'INSERT INTO analisis
            (id, usuario_id, visitante_hash, tipo, dominio, puntuacion, entrada_hash)
            VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param(
            'sisssis',
            $id,
            $userId,
            $visitorHash,
            $result['type'],
            $result['domain'],
            $result['score'],
            $inputHash
        );
        $stmt->execute();

        if (!empty($result['indicators'])) {
            $find = $cn->prepare('SELECT id FROM indicadores WHERE nombre = ? LIMIT 1');
            $link = $cn->prepare(
                'INSERT IGNORE INTO analisis_indicador (analisis_id, indicador_id)
                 VALUES (?, ?)'
            );

            foreach ($result['indicators'] as $indicatorName) {
                $find->bind_param('s', $indicatorName);
                $find->execute();
                $row = $find->get_result()->fetch_assoc();

                if ($row) {
                    $indicatorId = (int)$row['id'];
                    $link->bind_param('si', $id, $indicatorId);
                    $link->execute();
                }
            }
        }

        $cn->commit();
        return $id;
    } catch (Throwable $ex) {
        $cn->rollback();
        throw $ex;
    }
}

function mark_guest_scan(string $hash, string $analysisId): void
{
    $stmt = db()->prepare('INSERT INTO pruebas_gratis (ip_hash, analisis_id) VALUES (?, ?)');
    $stmt->bind_param('ss', $hash, $analysisId);
    $stmt->execute();
}
