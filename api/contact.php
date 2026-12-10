<?php
declare(strict_types=1);

// Formulaire de contact : la demande est d'abord enregistrée en base, puis
// notifiée par email. La confirmation affichée au visiteur correspond à
// l'enregistrement réel (référence), jamais à une supposition.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require __DIR__ . '/validation.php';
require dirname(__DIR__) . '/_prive/lib/bootstrap.php';
require dirname(__DIR__) . '/_prive/lib/requests.php';

function respond(int $status, array $data): never {
    od_json($status, $data);
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        respond(405, ['ok' => false]);
    }
    if (!od_ready()) respond(503, ['ok' => false, 'ready' => false]);
    od_db();

    $site = od_site_url();
    $origins = [$site, preg_replace('#^https://#', 'https://www.', $site)];
    if (isset($_SERVER['HTTP_ORIGIN']) && !in_array($_SERVER['HTTP_ORIGIN'], $origins, true)) respond(403, ['ok' => false]);
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') respond(403, ['ok' => false]);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('onde_contact');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !od_dev(), 'httponly' => true, 'samesite' => 'Lax']);
    if (!session_start()) respond(503, ['ok' => false]);
    if ($method === 'GET' && time() - ($_SESSION['issued'] ?? 0) > 86400) {
        unset($_SESSION['csrf'], $_SESSION['issued']);
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $_SESSION['issued'] ??= time();
    if ($method === 'GET') respond(200, ['ready' => true, 'csrf' => $_SESSION['csrf']]);

    if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) respond(403, ['ok' => false]);
    if (time() - $_SESSION['issued'] < 2) respond(429, ['ok' => false]);
    if (time() - $_SESSION['issued'] > 86400) { session_destroy(); respond(403, ['ok' => false]); }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 30000) respond(413, ['ok' => false]);
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) respond(415, ['ok' => false]);
    $raw = file_get_contents('php://input', false, null, 0, 30001);
    if ($raw === false || strlen($raw) > 30000) respond(413, ['ok' => false]);
    $data = json_decode($raw, true);
    [$valid, $fields] = validate_request($data);
    if (!$valid) respond(422, ['ok' => false, 'fields' => $fields]);

    // Double clic ou renvoi identique : même référence, aucun second email.
    $fingerprint = hash('sha256', $raw);
    $known = od_q('SELECT ref FROM od_requests WHERE fingerprint = ? AND created_at > ? LIMIT 1', [$fingerprint, date('Y-m-d H:i:s', time() - 86400)])->fetchColumn();
    if ($known) respond(200, ['ok' => true, 'ref' => $known]);

    // Limites : 5 demandes par heure et par visiteur, 80 par jour au total.
    if (!od_rate_allow('contact-ip|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 5, 3600) || !od_rate_allow('contact-global', 80, 86400)) {
        header('Retry-After: 3600');
        respond(429, ['ok' => false]);
    }

    $created = od_request_create($data, $fingerprint);
    $request = od_request_get($created['id']);
    if (!$created['duplicate'] && $request) od_request_notify($request);
    $request = od_request_get($created['id']) ?? ['mail_client_ok' => 0];
    respond(200, ['ok' => true, 'ref' => $created['ref'], 'ack' => (bool)$request['mail_client_ok']]);
} catch (Throwable $error) {
    // Aucun contenu de message, identifiant ou réponse technique exposé au visiteur.
    error_log('Ondes Digitales contact: ' . get_class($error) . ' ' . $error->getMessage());
    respond(503, ['ok' => false]);
}
