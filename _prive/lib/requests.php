<?php
declare(strict_types=1);

require_once __DIR__ . '/mail.php';

const OD_MAINTENANCE_PLANS = ['essential' => 'Essentielle — 69 €/mois', 'serenity' => 'Sérénité — 149 €/mois', 'complete' => 'Complète — 249 €/mois'];

// Enregistre une demande déjà validée (validate_request) et renvoie sa référence.
function od_request_create(array $data, string $fingerprint): array {
    $existing = od_q('SELECT id, ref FROM od_requests WHERE fingerprint = ? AND created_at > ? LIMIT 1', [$fingerprint, date('Y-m-d H:i:s', time() - 86400)])->fetch();
    if ($existing) return ['id' => (int)$existing['id'], 'ref' => $existing['ref'], 'duplicate' => true];

    $now = od_now();
    $f = fn(string $key, int $max) => od_clean_line((string)($data[$key] ?? ''), $max);
    od_q('INSERT INTO od_requests (created_at, updated_at, status, name, email, phone, website, service, budget, stage, timeline, maintenance, origin, summary, message, fingerprint)
          VALUES (?, ?, \'nouvelle\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $now, $now, $f('name', 160), $f('email', 254), $f('phone', 40), $f('website', 500), $f('service', 100), $f('budget', 100),
        $f('stage', 100), $f('timeline', 100), $f('maintenance', 20), $f('origin', 700),
        od_clean_text((string)($data['summary'] ?? ''), 12000), od_clean_text((string)($data['message'] ?? ''), 6000), $fingerprint,
    ]);
    $id = (int)od_db()->lastInsertId();
    $ref = sprintf('OD-%s-%04d', date('Y'), $id);
    od_q('UPDATE od_requests SET ref = ? WHERE id = ?', [$ref, $id]);
    od_event('demande', 'Nouvelle demande : ' . $f('service', 100), $ref);
    return ['id' => $id, 'ref' => $ref, 'duplicate' => false];
}

function od_request_get(int $id): ?array {
    $row = od_q('SELECT * FROM od_requests WHERE id = ?', [$id])->fetch();
    return $row ?: null;
}

function od_request_lines(array $r): array {
    $lines = [
        'Référence' => $r['ref'],
        'Nom / entreprise' => $r['name'],
        'Email' => $r['email'],
        'Téléphone' => $r['phone'] ?: 'Non renseigné',
        'Besoin' => $r['service'],
        'Budget' => $r['budget'],
        'État du projet' => $r['stage'] ?: 'Non précisé',
        'Délai souhaité' => $r['timeline'] ?: 'Non précisé',
        'Site actuel' => $r['website'] ?: 'Non renseigné',
    ];
    if (isset(OD_MAINTENANCE_PLANS[$r['maintenance']])) $lines['Formule de suivi'] = OD_MAINTENANCE_PLANS[$r['maintenance']];
    if ($r['origin'] !== '') $lines['Origine'] = $r['origin'];
    return $lines;
}

function od_request_notify(array $r): void {
    $lines = [];
    foreach (od_request_lines($r) as $label => $value) $lines[] = "$label : $value";
    $admin = "Nouvelle demande sur ondesdigitales.com\n\n" . implode("\n", $lines)
        . "\n\nRécapitulatif du simulateur (indicatif) :\n" . (trim((string)$r['summary']) ?: 'Aucune simulation')
        . "\n\nDescription :\n" . $r['message']
        . "\n\nOuvrir dans l'espace admin : " . od_site_url() . '/admin/?p=demande&id=' . $r['id'];
    $adminOk = od_mail(od_notify_email(), 'Nouvelle demande ' . $r['ref'] . ' — ' . $r['service'], $admin, $r['email'], $r['name']);

    $first = trim(explode(' ', trim($r['name']))[0] ?? '');
    $delay = od_setting('reponse_delai');
    $next = $delay !== '' ? "Je reviens vers vous $delay pour en parler." : 'Je reviens vers vous rapidement pour en parler.';
    $client = "Bonjour" . ($first !== '' ? " $first" : '') . ",\n\n"
        . "Merci pour votre demande : elle est bien enregistrée sous la référence {$r['ref']}.\n\n"
        . "La suite, étape par étape :\n"
        . "1. Je lis votre demande. $next\n"
        . "2. Nous précisons ensemble votre besoin, sans engagement.\n"
        . "3. Je vous envoie un devis détaillé. Rien n'est dû tant que vous ne l'avez pas accepté.\n"
        . "4. Une fois le devis accepté, l'acompte se règle par un lien de paiement sécurisé, puis le projet démarre.\n\n"
        . "Votre demande :\n- Besoin : {$r['service']}\n- Budget : {$r['budget']}\n- Délai : " . ($r['timeline'] ?: 'Non précisé') . "\n\n"
        . "Vous pouvez répondre directement à cet email pour ajouter une précision ou un document.\n"
        . od_signature();
    $clientOk = od_mail($r['email'], 'Votre demande ' . $r['ref'] . ' est bien reçue — Ondes Digitales', $client, od_notify_email(), 'Ondes Digitales');

    od_q('UPDATE od_requests SET mail_admin_ok = ?, mail_client_ok = ? WHERE id = ?', [(int)$adminOk, (int)$clientOk, $r['id']]);
    if (!$adminOk) od_event('email_echec', 'Notification de demande non envoyée : consultez l\'admin', $r['ref']);
}
