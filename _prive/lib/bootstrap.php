<?php
declare(strict_types=1);

// Socle commun : configuration privée, base de données, réglages chiffrés,
// petites fonctions utilitaires. Aucun affichage ici.

ini_set('display_errors', '0');
date_default_timezone_set('Europe/Paris');

const OD_SCHEMA_VERSION = 1;
define('OD_PRIVATE', dirname(__DIR__));
define('OD_ROOT', dirname(OD_PRIVATE));

const OD_REQUEST_STATUSES = [
    'nouvelle' => 'Nouvelle',
    'contactee' => 'Contactée',
    'devis' => 'Devis envoyé',
    'acompte' => 'Acompte payé',
    'realisation' => 'En réalisation',
    'livree' => 'Livrée',
    'sans_suite' => 'Sans suite',
];
const OD_PAYMENT_STATUSES = [
    'en_attente' => 'En attente',
    'en_cours' => 'Paiement en cours',
    'paye' => 'Payé',
    'annule' => 'Annulé',
    'rembourse' => 'Remboursé',
];
const OD_PAYMENT_KINDS = ['acompte' => 'Acompte', 'solde' => 'Solde', 'autre' => 'Paiement'];

function od_config(): array {
    static $config = null;
    if ($config !== null) return $config;
    $paths = [getenv('ONDE_CONFIG') ?: '', dirname(OD_ROOT) . '/onde-private/config.php', OD_PRIVATE . '/config.php'];
    foreach ($paths as $path) {
        if ($path !== '' && @is_file($path)) {
            $loaded = require $path;
            if (is_array($loaded)) return $config = $loaded;
        }
    }
    return $config = [];
}

function od_ready(): bool {
    $c = od_config();
    return is_array($c['db'] ?? null) && !empty($c['db']['name']) && strlen(od_app_key()) === 32;
}

function od_app_key(): string {
    $raw = base64_decode((string)(od_config()['app_key'] ?? ''), true);
    return is_string($raw) ? $raw : '';
}

function od_dev(): bool {
    return (od_config()['cookie_secure'] ?? true) === false;
}

function od_site_url(): string {
    return rtrim((string)(od_config()['site_url'] ?? 'https://ondesdigitales.com'), '/');
}

function od_db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c = od_config()['db'] ?? null;
    if (!is_array($c) || empty($c['name'])) throw new RuntimeException('Configuration de base absente');
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'] ?? 'localhost', (int)($c['port'] ?? 3306), $c['name']);
    $pdo = new PDO($dsn, (string)$c['user'], (string)$c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    require_once __DIR__ . '/schema.php';
    od_migrate($pdo);
    return $pdo;
}

function od_q(string $sql, array $params = []): PDOStatement {
    $stmt = od_db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function od_now(): string {
    return date('Y-m-d H:i:s');
}

// ---------------------------------------------------------------- Réglages
function od_settings_all(bool $reload = false): array {
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        foreach (od_q('SELECT name, value FROM od_settings')->fetchAll() as $row) $cache[$row['name']] = $row['value'];
    }
    return $cache;
}

function od_setting(string $name, string $default = ''): string {
    $all = od_settings_all();
    return isset($all[$name]) && $all[$name] !== '' ? (string)$all[$name] : $default;
}

function od_set_setting(string $name, ?string $value): void {
    if ($value === null) {
        od_q('DELETE FROM od_settings WHERE name = ?', [$name]);
    } else {
        od_q('INSERT INTO od_settings (name, value, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)', [$name, $value, od_now()]);
    }
    od_settings_all(true);
}

function od_encrypt(string $plain): string {
    $key = od_app_key();
    if (strlen($key) !== 32) throw new RuntimeException('Clé de chiffrement absente');
    if (function_exists('sodium_crypto_secretbox')) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'enc1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return 'enc2:' . base64_encode($iv . $tag . $cipher);
}

function od_decrypt(string $stored): string {
    $key = od_app_key();
    $raw = base64_decode(substr($stored, 5), true);
    if (strlen($key) !== 32 || !is_string($raw)) return '';
    if (str_starts_with($stored, 'enc1:') && function_exists('sodium_crypto_secretbox_open')) {
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);
        return is_string($plain) ? $plain : '';
    }
    if (str_starts_with($stored, 'enc2:')) {
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return is_string($plain) ? $plain : '';
    }
    return '';
}

function od_secret(string $name): string {
    $stored = od_setting('secret_' . $name);
    return $stored === '' ? '' : od_decrypt($stored);
}

function od_set_secret(string $name, string $plain): void {
    od_set_setting('secret_' . $name, $plain === '' ? null : od_encrypt($plain));
}

// ---------------------------------------------------------------- Outils
function od_e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function od_json(int $status, array $data): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function od_token(int $bytes = 32): string {
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

function od_hmac(string $value): string {
    return hash_hmac('sha256', $value, od_app_key() ?: 'onde');
}

function od_ip_hash(): string {
    return od_hmac('ip|' . ($_SERVER['REMOTE_ADDR'] ?? 'inconnue'));
}

function od_event(string $type, string $message, ?string $ref = null): void {
    try {
        od_q('INSERT INTO od_events (created_at, type, message, ref) VALUES (?, ?, ?, ?)', [od_now(), substr($type, 0, 40), mb_substr($message, 0, 500), $ref === null ? null : substr($ref, 0, 60)]);
    } catch (Throwable $e) {
        error_log('Ondes Digitales event: ' . $type . ' ' . $message);
    }
}

// Compteur glissant simple : true si l'action est encore permise.
function od_rate_allow(string $key, int $limit, int $window, bool $count = true): bool {
    $k = od_hmac('rate|' . $key);
    $now = time();
    $db = od_db();
    $db->beginTransaction();
    try {
        $row = od_q('SELECT hits, reset_at FROM od_rate WHERE k = ? FOR UPDATE', [$k])->fetch();
        if (!$row || (int)$row['reset_at'] <= $now) $row = ['hits' => 0, 'reset_at' => $now + $window];
        $allowed = (int)$row['hits'] < $limit;
        if ($allowed && $count) {
            od_q('INSERT INTO od_rate (k, hits, reset_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE hits = VALUES(hits), reset_at = VALUES(reset_at)', [$k, (int)$row['hits'] + 1, (int)$row['reset_at']]);
        }
        if (random_int(1, 50) === 1) od_q('DELETE FROM od_rate WHERE reset_at < ?', [$now]);
        $db->commit();
        return $allowed;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function od_rate_reset(string $key): void {
    od_q('DELETE FROM od_rate WHERE k = ?', [od_hmac('rate|' . $key)]);
}

// Montants : stockés en centimes, affichés à la française.
function od_money(int $cents): string {
    $decimals = $cents % 100 === 0 ? 0 : 2;
    return number_format($cents / 100, $decimals, ',', "\u{202F}") . "\u{00A0}€";
}

function od_parse_euros(string $input): ?int {
    $clean = str_replace([' ', "\u{00A0}", "\u{202F}", '€'], '', trim($input));
    $clean = str_replace(',', '.', $clean);
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $clean)) return null;
    $cents = (int)round(((float)$clean) * 100);
    return $cents > 0 ? $cents : null;
}

function od_date(?string $datetime, bool $withTime = true): string {
    if (!$datetime) return '—';
    $ts = strtotime($datetime);
    return $ts ? date($withTime ? 'd/m/Y à H\hi' : 'd/m/Y', $ts) : '—';
}

function od_clean_line(string $value, int $max): string {
    $value = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '');
    return mb_substr($value, 0, $max);
}

function od_clean_text(string $value, int $max): string {
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $value) ?? '';
    return mb_substr(trim($value), 0, $max);
}
