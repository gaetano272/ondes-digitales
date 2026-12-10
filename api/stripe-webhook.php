<?php
declare(strict_types=1);

// Notifications Stripe : la signature est vérifiée avant toute action,
// chaque événement n'est traité qu'une fois.
ini_set('display_errors', '0');
require dirname(__DIR__) . '/_prive/lib/bootstrap.php';
require dirname(__DIR__) . '/_prive/lib/payments.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    od_json(405, ['received' => false]);
}
try {
    if (!od_ready()) od_json(503, ['received' => false]);
    $payload = (string)file_get_contents('php://input', false, null, 0, 262144);
    if (!od_stripe_verify_signature($payload, (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''), od_secret('stripe_webhook'))) {
        od_json(400, ['received' => false]);
    }
    $event = json_decode($payload, true);
    if (!is_array($event) || empty($event['id'])) od_json(400, ['received' => false]);
    $fresh = od_q('INSERT IGNORE INTO od_stripe_events (id, type, received_at) VALUES (?, ?, ?)', [substr((string)$event['id'], 0, 255), substr((string)($event['type'] ?? ''), 0, 80), od_now()])->rowCount();
    if ($fresh) {
        try {
            od_stripe_handle_event($event);
        } catch (Throwable $e) {
            // Stripe renverra l'événement : on autorise donc un nouveau traitement.
            od_q('DELETE FROM od_stripe_events WHERE id = ?', [(string)$event['id']]);
            throw $e;
        }
    }
    od_json(200, ['received' => true]);
} catch (Throwable $e) {
    error_log('Ondes Digitales webhook: ' . get_class($e) . ' ' . $e->getMessage());
    od_json(500, ['received' => false]);
}
