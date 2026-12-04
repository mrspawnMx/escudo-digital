<?php
require_once __DIR__ . '/functions.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'status') {
        db()->query('SELECT 1');
        json_response([
            'ok' => true,
            'service' => APP_NAME,
            'environment' => APP_ENV,
            'database' => 'available',
            'time' => date('c'),
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(['ok' => false, 'warning' => 'Método no permitido.'], 405);
    }

    // Solo se aceptan peticiones JSON hechas desde las páginas del sistema.
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0 || !verify_api_csrf()) {
        json_response([
            'ok' => false,
            'warning' => 'La sesión expiró o la solicitud no es válida. Recarga la página e inténtalo de nuevo.'
        ], 403);
    }

    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (!is_array($data)) {
        json_response(['ok' => false, 'warning' => 'El cuerpo debe ser JSON válido.'], 400);
    }

    $action = (string)($data['action'] ?? '');

    if ($action === 'analyze') {
        $userId = current_user_id();
        $guestHash = null;

        if (!$userId) {
            $guestHash = visitor_hash();

            if (guest_already_used($guestHash)) {
                json_response([
                    'ok' => false,
                    'warning' => 'Ya utilizaste tu análisis gratuito. Crea una cuenta o inicia sesión para continuar.',
                    'requires_auth' => true
                ], 403);
            }
        }

        $type = (string)($data['type'] ?? '');
        $content = (string)($data['content'] ?? '');
        $result = analyze_content($type, $content);
        $analysisId = save_analysis($result, $content, $userId, $guestHash);

        if (!$userId && $guestHash) {
            mark_guest_scan($guestHash, $analysisId);
        }

        json_response([
            'ok' => true,
            'id' => $analysisId,
            'risk' => $result['risk'],
            'score' => $result['score'],
            'domain' => $result['domain'],
            'indicators' => $result['indicators'],
            'recommendation' => $result['recommendation'],
            'saved' => true
        ]);
    }

    if ($action === 'report') {
        $userId = current_user_id();

        if (!$userId) {
            json_response(['ok' => false, 'warning' => 'Debes iniciar sesión para enviar un reporte.'], 401);
        }

        $analysisId = trim((string)($data['analysis_id'] ?? '')) ?: null;
        $message = trim((string)($data['message'] ?? ''));

        if (text_length($message) < 5 || text_length($message) > 500) {
            json_response(['ok' => false, 'warning' => 'El reporte debe tener entre 5 y 500 caracteres.'], 400);
        }

        if ($analysisId !== null && !analysis_belongs_to_user($analysisId, $userId)) {
            json_response(['ok' => false, 'warning' => 'El análisis seleccionado no existe o no pertenece a tu cuenta.'], 400);
        }

        $stmt = db()->prepare('INSERT INTO reportes (usuario_id, analisis_id, mensaje) VALUES (?, ?, ?)');
        $stmt->bind_param('iss', $userId, $analysisId, $message);
        $stmt->execute();

        json_response(['ok' => true, 'message' => 'Reporte enviado correctamente.']);
    }

    if ($action === 'satisfaction') {
        $userId = current_user_id();

        if (!$userId) {
            json_response(['ok' => false, 'warning' => 'Debes iniciar sesión para responder la encuesta.'], 401);
        }

        $analysisId = trim((string)($data['analysis_id'] ?? '')) ?: null;
        $rating = (int)($data['rating'] ?? 0);
        $comment = trim((string)($data['comment'] ?? '')) ?: null;

        if ($rating < 1 || $rating > 5) {
            json_response(['ok' => false, 'warning' => 'Selecciona una calificación entre 1 y 5.'], 400);
        }

        if ($comment !== null && text_length($comment) > 500) {
            json_response(['ok' => false, 'warning' => 'El comentario es demasiado largo.'], 400);
        }

        if ($analysisId !== null && !analysis_belongs_to_user($analysisId, $userId)) {
            json_response(['ok' => false, 'warning' => 'El análisis seleccionado no existe o no pertenece a tu cuenta.'], 400);
        }

        $stmt = db()->prepare(
            'INSERT INTO encuestas_satisfaccion (usuario_id, analisis_id, calificacion, comentario)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->bind_param('isis', $userId, $analysisId, $rating, $comment);
        $stmt->execute();

        json_response(['ok' => true, 'message' => 'Gracias por compartir tu opinión.']);
    }

    json_response(['ok' => false, 'warning' => 'Acción no reconocida.'], 404);

} catch (InvalidArgumentException $ex) {
    json_response(['ok' => false, 'warning' => $ex->getMessage()], 400);
} catch (mysqli_sql_exception $ex) {
    $message = APP_DEBUG ? $ex->getMessage() : 'No fue posible guardar la información en este momento.';
    json_response(['ok' => false, 'warning' => $message], 500);
} catch (Throwable $ex) {
    $message = APP_DEBUG ? $ex->getMessage() : 'Ocurrió un problema inesperado. Inténtalo de nuevo.';
    json_response(['ok' => false, 'warning' => $message], 500);
}
