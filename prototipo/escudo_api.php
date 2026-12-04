<?php
declare(strict_types=1);

const HOST = "127.0.0.1";
const PORT = 5000;
define("DB_PATH", __DIR__ . "/escudo_digital.db");

const TEXT_RULES = [
    ["/(*UCP)\b(urgente|inmediatamente|ahora mismo|última oportunidad|ultimo aviso)\b/iu", 10, "Lenguaje de urgencia"],
    ["/(*UCP)\b(suspendid[ao]|bloquead[ao]|cancelad[ao]|multa|recargo|penalización|penalizacion)\b/iu", 15, "Amenaza de bloqueo o sanción"],
    ["/(*UCP)\b(contraseña|contrasena|password|código de verificación|codigo de verificacion|otp|nip)\b/iu", 30, "Solicitud de credenciales o códigos"],
    ["/(*UCP)\b(transferencia|depósito|deposito|pago inmediato|pagar ahora|tarjeta|cvv)\b/iu", 25, "Solicitud de pago o datos financieros"],
    ["/(*UCP)\b(datos personales|curp|rfc|identificación|identificacion|fecha de nacimiento)\b/iu", 20, "Solicitud de datos personales"],
    ["/(*UCP)\b(ganaste|premio|sorteo|recompensa|bono exclusivo)\b/iu", 15, "Promesa de premio o beneficio inesperado"],
];

const SHORTENERS = ["bit.ly", "tinyurl.com", "t.co", "cutt.ly", "is.gd", "rb.gy", "rebrand.ly"];
const SUSPICIOUS_DOMAIN_WORDS = [
    "verify", "verifica", "secure", "seguridad", "login", "account", "cuenta",
    "update", "actualiza", "soporte", "support", "banco", "bank", "premio"
];
const URL_RE = "~https?://[^\s<>\"']+~i";
const ANALYSIS_PATH_RE = "~^/api/v1/analisis/([0-9a-fA-F-]{36})$~";

function db_connection(): PDO
{
    $conn = new PDO("sqlite:" . DB_PATH);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $conn;
}

function init_db(): void
{
    db_connection()->exec("
        CREATE TABLE IF NOT EXISTS analisis (
            id TEXT PRIMARY KEY,
            tipo TEXT NOT NULL,
            dominio TEXT,
            puntuacion INTEGER NOT NULL,
            riesgo TEXT NOT NULL,
            indicadores TEXT NOT NULL,
            creado_en TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS reportes (
            id TEXT PRIMARY KEY,
            analisis_id TEXT,
            comentario TEXT NOT NULL,
            creado_en TEXT NOT NULL,
            FOREIGN KEY (analisis_id) REFERENCES analisis(id)
        );
    ");
}

function now_iso(): string
{
    return gmdate("Y-m-d\TH:i:s") . "+00:00";
}

function new_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf("%s%s-%s-%s-%s-%s%s%s", str_split(bin2hex($bytes), 4));
}

function risk_level(int $score): string
{
    if ($score >= 80) {
        return "crítico";
    }
    if ($score >= 60) {
        return "alto";
    }
    if ($score >= 30) {
        return "medio";
    }
    return "bajo";
}

function recommendation(int $score): string
{
    if ($score >= 80) {
        return "No abras el enlace ni proporciones datos. Verifica la situación desde un canal oficial.";
    }
    if ($score >= 60) {
        return "Evita interactuar con el mensaje hasta confirmar el remitente y la dirección desde un canal oficial.";
    }
    if ($score >= 30) {
        return "Revisa con atención el remitente, el dominio y cualquier solicitud de información antes de continuar.";
    }
    return "No se detectaron señales fuertes con estas reglas. Aun así, confirma el remitente si el mensaje no era esperado.";
}

function is_ip(string $hostname): bool
{
    return filter_var(trim($hostname, "[]"), FILTER_VALIDATE_IP) !== false;
}

function analyze_url(?string $url): array
{
    $original = trim($url ?? "");
    if ($original === "") {
        throw new InvalidArgumentException("La URL no puede estar vacía");
    }
    $normalized = $original;
    $schemeWasMissing = !str_contains($normalized, "://");
    if ($schemeWasMissing) {
        $normalized = "https://" . $normalized;
    }
    $parsed = parse_url($normalized);
    if ($parsed === false) {
        throw new InvalidArgumentException("La URL no contiene un dominio válido");
    }
    $hostname = strtolower($parsed["host"] ?? "");
    if ($hostname === "") {
        throw new InvalidArgumentException("La URL no contiene un dominio válido");
    }
    $scheme = strtolower($parsed["scheme"] ?? "");

    $score = 0;
    $indicators = [];
    $add = function (int $points, string $message) use (&$score, &$indicators): void {
        $score += $points;
        $indicators[] = $message;
    };

    if ($schemeWasMissing) {
        $add(5, "El protocolo no estaba especificado");
    } elseif ($scheme === "http") {
        $add(10, "El enlace utiliza HTTP sin cifrado");
    } elseif ($scheme !== "https") {
        throw new InvalidArgumentException("Solo se admiten enlaces HTTP o HTTPS");
    }
    foreach (SHORTENERS as $item) {
        if ($hostname === $item || str_ends_with($hostname, "." . $item)) {
            $add(20, "El enlace utiliza un acortador");
            break;
        }
    }
    if (is_ip($hostname)) {
        $add(20, "El enlace utiliza una dirección IP en lugar de un dominio");
    }
    if (str_contains($hostname, "xn--")) {
        $add(20, "El dominio utiliza codificación Punycode");
    }
    $parts = preg_split("/[.-]/", $hostname);
    if (array_intersect($parts, SUSPICIOUS_DOMAIN_WORDS)) {
        $add(15, "El dominio contiene términos asociados a verificación o acceso");
    }
    if (substr_count($hostname, "-") >= 3) {
        $add(10, "El dominio contiene una cantidad inusual de guiones");
    }
    if (mb_strlen($original) > 120) {
        $add(10, "El enlace es inusualmente largo");
    }
    if (isset($parsed["port"]) && !in_array($parsed["port"], [80, 443], true)) {
        $add(10, "El enlace utiliza un puerto poco habitual");
    }

    return [min($score, 100), array_values(array_unique($indicators)), $hostname];
}

function save_analysis(string $kind, int $score, array $indicators, ?string $hostname = null): array
{
    $analysisId = new_uuid();
    $created = now_iso();
    $stmt = db_connection()->prepare(
        "INSERT INTO analisis(id,tipo,dominio,puntuacion,riesgo,indicadores,creado_en) VALUES(?,?,?,?,?,?,?)"
    );
    $stmt->execute([
        $analysisId, $kind, $hostname, $score, risk_level($score),
        json_encode($indicators, JSON_UNESCAPED_UNICODE), $created,
    ]);
    return [$analysisId, $created];
}

function analyze_text(?string $text): array
{
    $clean = trim($text ?? "");
    if ($clean === "") {
        throw new InvalidArgumentException("El texto no puede estar vacío");
    }
    $score = 0;
    $indicators = [];
    foreach (TEXT_RULES as [$pattern, $points, $label]) {
        if (preg_match($pattern, $clean)) {
            $score += $points;
            $indicators[] = $label;
        }
    }
    $urlsDetected = [];
    preg_match_all(URL_RE, $clean, $found);
    foreach ($found[0] as $url) {
        [$urlScore, $urlIndicators, $hostname] = analyze_url($url);
        $score += $urlScore;
        $indicators = array_merge($indicators, $urlIndicators);
        $urlsDetected[] = ["url" => $url, "dominio" => $hostname];
    }
    $score = min($score, 100);
    $indicators = array_values(array_unique($indicators));
    [$analysisId, $created] = save_analysis("mensaje", $score, $indicators);
    return [
        "id" => $analysisId,
        "creado_en" => $created,
        "riesgo" => risk_level($score),
        "puntuacion" => $score,
        "indicadores" => $indicators,
        "urls_detectadas" => $urlsDetected,
        "recomendacion" => recommendation($score),
    ];
}

function analyze_url_and_save(string $url): array
{
    [$score, $indicators, $hostname] = analyze_url($url);
    [$analysisId, $created] = save_analysis("url", $score, $indicators, $hostname);
    return [
        "id" => $analysisId,
        "creado_en" => $created,
        "dominio" => $hostname,
        "riesgo" => risk_level($score),
        "puntuacion" => $score,
        "indicadores" => $indicators,
        "recomendacion" => recommendation($score),
    ];
}

function get_analysis(string $analysisId): ?array
{
    $stmt = db_connection()->prepare("SELECT * FROM analisis WHERE id = ?");
    $stmt->execute([$analysisId]);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }
    return [
        "id" => $row["id"],
        "tipo" => $row["tipo"],
        "dominio" => $row["dominio"],
        "puntuacion" => (int) $row["puntuacion"],
        "riesgo" => $row["riesgo"],
        "indicadores" => json_decode($row["indicadores"], true),
        "creado_en" => $row["creado_en"],
    ];
}

function save_report(string $analysisId, ?string $comment): array
{
    $clean = trim($comment ?? "");
    if ($clean === "") {
        throw new InvalidArgumentException("El comentario del reporte es obligatorio");
    }
    if (mb_strlen($clean) > 500) {
        throw new InvalidArgumentException("El comentario supera el límite de 500 caracteres");
    }
    if ($analysisId !== "" && get_analysis($analysisId) === null) {
        throw new InvalidArgumentException("El análisis indicado no existe");
    }
    $reportId = new_uuid();
    $created = now_iso();
    $stmt = db_connection()->prepare(
        "INSERT INTO reportes(id,analisis_id,comentario,creado_en) VALUES(?,?,?,?)"
    );
    $stmt->execute([$reportId, $analysisId ?: null, $clean, $created]);
    return ["id" => $reportId, "analisis_id" => $analysisId ?: null, "creado_en" => $created];
}

class EscudoHandler
{
    private string $path;

    public function __construct()
    {
        $this->path = parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH) ?: "/";
    }

    private function sendJson(int $status, array $payload): void
    {
        $data = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        http_response_code($status);
        header("Content-Type: application/json; charset=utf-8");
        header("Content-Length: " . strlen($data));
        header("X-Powered-By: EscudoDigital/1.0");
        echo $data;
    }

    private function readJson(): array
    {
        $length = (int) ($_SERVER["CONTENT_LENGTH"] ?? 0);
        if ($length <= 0 || $length > 20000) {
            throw new InvalidArgumentException("Cuerpo de solicitud vacío o demasiado grande");
        }
        $data = json_decode((string) file_get_contents("php://input"), true);
        if (!is_array($data)) {
            throw new InvalidArgumentException("El cuerpo debe ser JSON válido");
        }
        return $data;
    }

    public function doGet(): void
    {
        if ($this->path === "/api/v1/health") {
            $this->sendJson(200, ["estado" => "ok", "servicio" => "Escudo Digital API"]);
            return;
        }
        if (preg_match(ANALYSIS_PATH_RE, $this->path, $match)) {
            $item = get_analysis($match[1]);
            if ($item === null) {
                $this->sendJson(404, ["error" => "Análisis no encontrado"]);
            } else {
                $this->sendJson(200, $item);
            }
            return;
        }
        $this->sendJson(404, ["error" => "Ruta no encontrada"]);
    }

    public function doPost(): void
    {
        try {
            $data = $this->readJson();
            if ($this->path === "/api/v1/analizar-mensaje") {
                $text = trim((string) ($data["texto"] ?? ""));
                if ($text === "") {
                    throw new InvalidArgumentException("El campo 'texto' es obligatorio");
                }
                if (mb_strlen($text) > 5000) {
                    throw new InvalidArgumentException("El texto supera el límite de 5000 caracteres");
                }
                $this->sendJson(200, analyze_text($text));
                return;
            }
            if ($this->path === "/api/v1/analizar-url") {
                $url = trim((string) ($data["url"] ?? ""));
                if ($url === "") {
                    throw new InvalidArgumentException("El campo 'url' es obligatorio");
                }
                if (mb_strlen($url) > 2048) {
                    throw new InvalidArgumentException("La URL supera el límite permitido");
                }
                $this->sendJson(200, analyze_url_and_save($url));
                return;
            }
            if ($this->path === "/api/v1/reportes") {
                $analysisId = trim((string) ($data["analisis_id"] ?? ""));
                $comment = trim((string) ($data["comentario"] ?? ""));
                $this->sendJson(201, save_report($analysisId, $comment));
                return;
            }
            $this->sendJson(404, ["error" => "Ruta no encontrada"]);
        } catch (InvalidArgumentException $exc) {
            $this->sendJson(400, ["error" => $exc->getMessage()]);
        } catch (Throwable $exc) {
            $this->sendJson(500, ["error" => "Error interno del servidor"]);
        }
    }
}

function run(): void
{
    if (PHP_SAPI === "cli") {
        echo "Inicia el servicio con: php -S " . HOST . ":" . PORT . " escudo_api.php" . PHP_EOL;
        return;
    }
    init_db();
    $handler = new EscudoHandler();
    match ($_SERVER["REQUEST_METHOD"] ?? "GET") {
        "GET" => $handler->doGet(),
        "POST" => $handler->doPost(),
        default => http_response_code(405),
    };
}

run();
