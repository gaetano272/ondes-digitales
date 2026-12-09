<?php
declare(strict_types=1);

// No credentials, recipients or transport settings are supplied by the browser.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require __DIR__ . '/validation.php';

function respond(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        respond(405, ['ok' => false]);
    }
    $configPath = getenv('ONDE_CONTACT_CONFIG') ?: dirname(__DIR__, 2) . '/onde-private/contact-config.php';
    $config = is_file($configPath) ? require $configPath : [];
    $autoload = dirname($configPath) . '/vendor/autoload.php';
    if (!is_array($config) || ($config['enabled'] ?? false) !== true || !is_file($autoload)
        || empty($config['smtp_host']) || empty($config['smtp_user']) || empty($config['smtp_password'])
        || strlen($config['rate_secret'] ?? '') < 32
        || !filter_var($config['from'] ?? '', FILTER_VALIDATE_EMAIL)
        || !filter_var($config['to'] ?? '', FILTER_VALIDATE_EMAIL)) {
        respond(503, ['ok' => false, 'ready' => false]);
    }
    $origins = $config['origins'] ?? ['https://ondesdigitales.com', 'https://www.ondesdigitales.com'];
    if (isset($_SERVER['HTTP_ORIGIN']) && !in_array($_SERVER['HTTP_ORIGIN'], $origins, true)) respond(403, ['ok' => false]);
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') respond(403, ['ok' => false]);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('onde_contact');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    if (!session_start()) respond(503, ['ok' => false]);
    if ($method === 'GET' && time() - ($_SESSION['issued'] ?? 0) > 86400) {
        unset($_SESSION['csrf'], $_SESSION['issued'], $_SESSION['sent']);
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

    // One private, locked file; stale counters pruned on each request.
    // Counts by IP hash and globally, so new sessions do not reset the limits.
    $statePath = dirname($configPath) . '/contact-rate.json';
    $handle = fopen($statePath, 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) respond(503, ['ok' => false]);
    $now = time();
    $state = json_decode(stream_get_contents($handle), true) ?: [];
    foreach ($state as $key => $entry) if (!is_array($entry) || ($entry['reset'] ?? 0) <= $now) unset($state[$key]);
    $ipKey = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown', $config['rate_secret']);
    $state[$ipKey] ??= ['count' => 0, 'reset' => $now + 3600];
    $state['global'] ??= ['count' => 0, 'reset' => $now + 86400];
    if ($state[$ipKey]['count'] >= 5 || $state['global']['count'] >= 80) {
        flock($handle, LOCK_UN); fclose($handle); header('Retry-After: 3600'); respond(429, ['ok' => false]);
    }
    ++$state[$ipKey]['count']; ++$state['global']['count'];
    rewind($handle); ftruncate($handle, 0);
    if (fwrite($handle, json_encode($state)) === false) { fclose($handle); respond(503, ['ok' => false]); }
    fflush($handle); flock($handle, LOCK_UN); fclose($handle);

    // Idempotence for an identical request in this session (e.g. a double click).
    $fingerprint = hash('sha256', $raw);
    if (($_SESSION['sent'] ?? '') === $fingerprint) respond(200, ['ok' => true]);
    require $autoload;
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $config['smtp_host'];
    $mail->Port = (int)($config['smtp_port'] ?? 465);
    $mail->SMTPSecure = $mail->Port === 465 ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPAuth = true;
    $mail->Username = $config['smtp_user'];
    $mail->Password = $config['smtp_password'];
    $mail->Timeout = 10;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($config['from'], 'Onde Digital');
    $mail->addAddress($config['to']);
    $mail->addReplyTo(trim($data['email']), trim($data['name']));
    $mail->isHTML(false);
    $mail->Subject = 'Demande Onde Digital — ' . $data['service'];
    $mail->Body = request_body($data);
    if (!$mail->send()) respond(502, ['ok' => false]);
    $_SESSION['sent'] = $fingerprint;
    respond(200, ['ok' => true]);
} catch (Throwable $error) {
    // No message contents, credentials or SMTP responses exposed to visitors.
    error_log('Onde Digital contact: ' . get_class($error));
    respond(503, ['ok' => false]);
}
