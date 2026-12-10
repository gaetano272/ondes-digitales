<?php
declare(strict_types=1);

// Liens de paiement (acompte, solde…) réglés par carte via Stripe Checkout.
// Le montant est fixé dans l'admin : le navigateur du client ne peut pas le modifier.

require_once __DIR__ . '/mail.php';

const OD_STRIPE_VERSION = '2024-06-20';
const OD_STRIPE_EVENTS = ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed'];

function od_stripe_key(): string {
    return od_secret('stripe_secret');
}

function od_stripe_ready(): bool {
    return (bool)preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', od_stripe_key());
}

function od_stripe_test_mode(): bool {
    return str_contains(od_stripe_key(), '_test_');
}

function od_stripe_mode(?string $key = null): string {
    return str_contains($key ?? od_stripe_key(), '_live_') ? 'live' : 'test';
}

// Une adresse de confirmation Stripe appartient à un mode (test ou réel) :
// celle créée avec la clé de test ne reçoit pas les vrais paiements.
function od_stripe_webhook_ok(): bool {
    if (od_secret('stripe_webhook') === '') return false;
    $mode = od_setting('stripe_webhook_mode');
    return $mode === '' || $mode === od_stripe_mode();
}

function od_stripe_request(string $method, string $path, array $params = [], ?string $idempotency = null): array {
    $key = od_stripe_key();
    if ($key === '') throw new RuntimeException('Clé Stripe absente.');
    $base = rtrim((string)(od_config()['stripe_api_base'] ?? 'https://api.stripe.com'), '/');
    $url = $base . $path;
    $body = http_build_query($params, '', '&', PHP_QUERY_RFC1738);
    if ($method === 'GET' && $body !== '') $url .= '?' . $body;
    $headers = ['Stripe-Version: ' . OD_STRIPE_VERSION];
    if ($idempotency) $headers[] = 'Idempotency-Key: ' . $idempotency;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $key . ':',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CUSTOMREQUEST => $method,
    ]);
    if ($method !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new RuntimeException('Stripe injoignable : ' . $error);
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) throw new RuntimeException('Réponse Stripe illisible (HTTP ' . $status . ').');
    if ($status >= 400) throw new RuntimeException('Stripe : ' . (string)($data['error']['message'] ?? ('erreur HTTP ' . $status)));
    return $data;
}

// ------------------------------------------------------------ Liens
function od_payment_create(?int $requestId, string $kind, string $label, int $cents, string $name, string $email): array {
    $token = od_token(24);
    $now = od_now();
    od_q('INSERT INTO od_payments (token, request_id, kind, label, amount_cents, client_name, client_email, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, \'en_attente\', ?, ?)',
        [$token, $requestId, $kind, $label, $cents, $name, $email, $now, $now]);
    $id = (int)od_db()->lastInsertId();
    od_event('paiement', 'Lien créé : ' . $label . ' — ' . od_money($cents), 'P' . $id);
    return od_payment_get($id);
}

function od_payment_get(int $id): ?array {
    $row = od_q('SELECT p.*, r.ref AS request_ref FROM od_payments p LEFT JOIN od_requests r ON r.id = p.request_id WHERE p.id = ?', [$id])->fetch();
    return $row ?: null;
}

function od_payment_by_token(string $token): ?array {
    if (!preg_match('/^[A-Za-z0-9_-]{20,64}$/', $token)) return null;
    $row = od_q('SELECT p.*, r.ref AS request_ref FROM od_payments p LEFT JOIN od_requests r ON r.id = p.request_id WHERE p.token = ?', [$token])->fetch();
    return $row ?: null;
}

function od_payment_url(array $payment): string {
    return od_site_url() . '/paiement.php?t=' . rawurlencode($payment['token']);
}

function od_payment_title(array $p): string {
    return (OD_PAYMENT_KINDS[$p['kind']] ?? 'Paiement') . ' — ' . $p['label'] . ($p['request_ref'] ? ' (' . $p['request_ref'] . ')' : '');
}

function od_payment_send_link(array $p): bool {
    $first = trim(explode(' ', trim($p['client_name']))[0] ?? '');
    $text = "Bonjour" . ($first !== '' ? " $first" : '') . ",\n\n"
        . "Comme convenu, voici le lien pour régler en ligne :\n\n"
        . "Objet : " . od_payment_title($p) . "\n"
        . "Montant : " . od_money((int)$p['amount_cents']) . " (TVA non applicable, art. 293 B du CGI)\n\n"
        . od_payment_url($p) . "\n\n"
        . "Le paiement par carte est traité par Stripe : vos coordonnées bancaires ne passent jamais par mon site. "
        . "Un reçu vous est envoyé dès le paiement validé.\n\n"
        . "Une question avant de payer ? Répondez simplement à cet email.\n"
        . od_signature();
    $ok = od_mail($p['client_email'], 'Votre lien de paiement — ' . $p['label'], $text, od_notify_email(), 'Ondes Digitales');
    od_event('paiement', $ok ? 'Lien envoyé par email à ' . $p['client_email'] : 'Échec d\'envoi du lien à ' . $p['client_email'], 'P' . $p['id']);
    return $ok;
}

// ------------------------------------------------------------ Stripe Checkout
function od_payment_checkout(array $p): string {
    $url = od_payment_url($p);
    $session = od_stripe_request('POST', '/v1/checkout/sessions', [
        'mode' => 'payment',
        'locale' => 'fr',
        'customer_email' => $p['client_email'],
        'client_reference_id' => (string)$p['id'],
        'expires_at' => time() + 3600,
        'success_url' => $url . '&retour=ok&session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => $url . '&retour=annule',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'eur',
                'unit_amount' => (int)$p['amount_cents'],
                'product_data' => ['name' => mb_substr(od_payment_title($p), 0, 250)],
            ],
        ]],
        'metadata' => ['payment_id' => (string)$p['id'], 'ref' => (string)($p['request_ref'] ?? '')],
        'payment_intent_data' => [
            'description' => mb_substr('Ondes Digitales — ' . od_payment_title($p), 0, 250),
            'metadata' => ['payment_id' => (string)$p['id'], 'ref' => (string)($p['request_ref'] ?? '')],
        ],
    ]);
    if (empty($session['url']) || empty($session['id'])) throw new RuntimeException('Session Stripe incomplète.');
    od_q('UPDATE od_payments SET stripe_session_id = ?, cgv_accepted_at = ?, updated_at = ? WHERE id = ?', [$session['id'], od_now(), od_now(), $p['id']]);
    return (string)$session['url'];
}

// Applique l'état d'une session Checkout (webhook ou retour du client). Idempotent.
function od_payment_apply_session(array $session): ?array {
    $id = (int)($session['metadata']['payment_id'] ?? $session['client_reference_id'] ?? 0);
    $p = $id ? od_payment_get($id) : null;
    if (!$p) return null;
    if (in_array($p['status'], ['paye', 'rembourse', 'annule'], true)) return $p;
    if ((int)($session['amount_total'] ?? -1) !== (int)$p['amount_cents'] || strtolower((string)($session['currency'] ?? '')) !== 'eur') {
        od_event('paiement_alerte', 'Montant Stripe différent du lien : vérification manuelle nécessaire', 'P' . $p['id']);
        return $p;
    }
    $intent = is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null;
    if (($session['payment_status'] ?? '') === 'paid') {
        $updated = od_q("UPDATE od_payments SET status = 'paye', paid_at = ?, stripe_session_id = ?, stripe_payment_intent = ?, livemode = ?, updated_at = ? WHERE id = ? AND status IN ('en_attente', 'en_cours')",
            [od_now(), $session['id'] ?? null, $intent, (int)!empty($session['livemode']), od_now(), $p['id']])->rowCount();
        if ($updated) od_payment_paid($p['id']);
    } elseif (($session['status'] ?? '') === 'complete') {
        od_q("UPDATE od_payments SET status = 'en_cours', stripe_session_id = ?, stripe_payment_intent = ?, updated_at = ? WHERE id = ? AND status = 'en_attente'",
            [$session['id'] ?? null, $intent, od_now(), $p['id']]);
    }
    return od_payment_get($p['id']);
}

function od_payment_paid(int $id): void {
    $p = od_payment_get($id);
    if (!$p) return;
    od_event('paiement_recu', 'Paiement reçu : ' . od_money((int)$p['amount_cents']) . ' — ' . $p['client_name'], 'P' . $id);
    if ($p['request_id'] && $p['kind'] === 'acompte') {
        od_q("UPDATE od_requests SET status = 'acompte', updated_at = ? WHERE id = ? AND status IN ('nouvelle', 'contactee', 'devis')", [od_now(), $p['request_id']]);
    }
    od_mail(od_notify_email(), 'Paiement reçu : ' . od_money((int)$p['amount_cents']) . ' — ' . $p['client_name'],
        "Paiement confirmé par Stripe.\n\nClient : {$p['client_name']} <{$p['client_email']}>\nObjet : " . od_payment_title($p)
        . "\nMontant : " . od_money((int)$p['amount_cents']) . "\n\nLe virement vers votre compte bancaire suit le calendrier de versement Stripe."
        . "\n\nDétail : " . od_site_url() . '/admin/?p=paiements', $p['client_email'], $p['client_name']);
    $first = trim(explode(' ', trim($p['client_name']))[0] ?? '');
    $next = $p['kind'] === 'acompte'
        ? "Votre projet est maintenant lancé. Je vous recontacte pour la suite : contenus, accès et premier point d'étape."
        : 'Merci pour votre confiance.';
    od_mail($p['client_email'], 'Paiement bien reçu — Ondes Digitales',
        "Bonjour" . ($first !== '' ? " $first" : '') . ",\n\nJe confirme la bonne réception de votre paiement.\n\n"
        . "Objet : " . od_payment_title($p) . "\nMontant : " . od_money((int)$p['amount_cents']) . " (TVA non applicable, art. 293 B du CGI)\n"
        . "Date : " . date('d/m/Y') . "\n\n$next\n\nLa facture correspondante vous sera adressée par email.\n" . od_signature(),
        od_notify_email(), 'Ondes Digitales');
}

// ------------------------------------------------------------ Webhook
function od_stripe_verify_signature(string $payload, string $header, string $secret, int $tolerance = 300): bool {
    if ($secret === '' || $header === '') return false;
    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') $timestamp = (int)$v;
        if ($k === 'v1') $signatures[] = $v;
    }
    if (!$timestamp || !$signatures || abs(time() - $timestamp) > $tolerance) return false;
    $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    foreach ($signatures as $signature) if (hash_equals($expected, $signature)) return true;
    return false;
}

function od_stripe_handle_event(array $event): void {
    $type = (string)($event['type'] ?? '');
    $object = $event['data']['object'] ?? null;
    if (!is_array($object) || !in_array($type, OD_STRIPE_EVENTS, true)) return;
    if ($type === 'checkout.session.async_payment_failed') {
        $id = (int)($object['metadata']['payment_id'] ?? 0);
        if ($id) {
            od_q("UPDATE od_payments SET status = 'en_attente', updated_at = ? WHERE id = ? AND status = 'en_cours'", [od_now(), $id]);
            od_event('paiement_alerte', 'Paiement différé refusé par la banque du client', 'P' . $id);
        }
        return;
    }
    od_payment_apply_session($object);
}

function od_stripe_create_webhook(): string {
    $url = od_site_url() . '/api/stripe-webhook.php';
    $endpoint = od_stripe_request('POST', '/v1/webhook_endpoints', [
        'url' => $url,
        'enabled_events' => OD_STRIPE_EVENTS,
        'description' => 'Ondes Digitales — paiements du site',
        'api_version' => OD_STRIPE_VERSION,
    ]);
    if (empty($endpoint['secret'])) throw new RuntimeException('Stripe n\'a pas renvoyé de secret de webhook.');
    $id = (string)($endpoint['id'] ?? '');
    od_set_secret('stripe_webhook', (string)$endpoint['secret']);
    od_set_setting('stripe_webhook_id', $id);
    od_set_setting('stripe_webhook_mode', od_stripe_mode());
    // Les anciennes adresses du site dans ce mode signeraient avec un autre secret : on les retire.
    try {
        $list = od_stripe_request('GET', '/v1/webhook_endpoints', ['limit' => 100]);
        foreach ($list['data'] ?? [] as $old) {
            $oldId = (string)($old['id'] ?? '');
            if ($oldId !== '' && $oldId !== $id && ($old['url'] ?? '') === $url) {
                od_stripe_request('DELETE', '/v1/webhook_endpoints/' . rawurlencode($oldId));
            }
        }
    } catch (Throwable $e) {
        od_event('stripe', 'Ancienne confirmation automatique non supprimée : ' . mb_substr($e->getMessage(), 0, 200));
    }
    return $id;
}
