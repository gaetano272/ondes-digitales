<?php
declare(strict_types=1);

// Espace admin Ondes Digitales : demandes, modèles, paiements, réglages.
require dirname(__DIR__) . '/_prive/lib/bootstrap.php';
require dirname(__DIR__) . '/_prive/lib/requests.php';
require dirname(__DIR__) . '/_prive/lib/models.php';
require dirname(__DIR__) . '/_prive/lib/payments.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

// ------------------------------------------------------------ Mise en page
function a_start(string $title, string $active = '', bool $nav = true): void {
    $items = ['tableau' => 'Tableau de bord', 'demandes' => 'Demandes', 'modeles' => 'Modèles', 'paiements' => 'Paiements', 'reglages' => 'Réglages', 'compte' => 'Mon compte'];
    $newCount = 0;
    if ($nav) {
        try { $newCount = (int)od_q("SELECT COUNT(*) FROM od_requests WHERE status = 'nouvelle'")->fetchColumn(); } catch (Throwable $e) {}
    }
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow">';
    echo '<title>' . od_e($title) . ' · Admin Ondes Digitales</title><link rel="stylesheet" href="admin.css?v=3"><link rel="icon" href="../assets/favicon-32.png"><script src="admin.js?v=2" defer></script></head><body class="' . ($nav ? 'a-app' : 'a-auth') . '">';
    if ($nav) {
        echo '<header class="a-top"><a class="a-brand" href="./"><img src="../assets/logo-ondes-digitales-horizontal-blanc.webp" alt="Ondes Digitales" width="716" height="120"><span>Admin</span></a>';
        echo '<button class="a-menu" type="button" aria-expanded="false" aria-controls="a-nav">Menu</button>';
        echo '<nav id="a-nav" class="a-nav" aria-label="Administration">';
        foreach ($items as $key => $label) {
            $badge = $key === 'demandes' && $newCount ? ' <b class="a-count">' . $newCount . '</b>' : '';
            echo '<a href="?p=' . $key . '"' . ($active === $key ? ' class="is-active" aria-current="page"' : '') . '>' . od_e($label) . $badge . '</a>';
        }
        echo '<a href="../" target="_blank" rel="noopener">Voir le site ↗</a>';
        echo '<form method="post" action="?p=deconnexion">' . a_csrf() . '<button type="submit" class="a-linkbtn">Se déconnecter</button></form>';
        echo '</nav></header>';
    }
    echo '<main class="a-main">';
    foreach ($_SESSION['flash'] ?? [] as [$type, $text]) echo '<p class="a-flash a-flash-' . od_e($type) . '" role="status">' . od_e($text) . '</p>';
    $_SESSION['flash'] = [];
}

function a_end(): never {
    echo '</main></body></html>';
    exit;
}

function a_flash(string $type, string $text): void {
    $_SESSION['flash'][] = [$type, $text];
}

function a_go(string $query): never {
    header('Location: ./' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
}

function a_csrf(): string {
    return '<input type="hidden" name="csrf" value="' . od_e($_SESSION['csrf'] ?? '') . '">';
}

function a_post(string $key, int $max = 500): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? od_clean_line($value, $max) : '';
}

function a_badge(string $status, array $labels): string {
    return '<span class="a-badge a-badge-' . od_e($status) . '">' . od_e($labels[$status] ?? $status) . '</span>';
}

function a_fail(string $title, string $text): never {
    http_response_code(503);
    a_start($title, '', false);
    echo '<section class="a-card a-auth-card"><h1>' . od_e($title) . '</h1><p>' . od_e($text) . '</p></section>';
    a_end();
}

// ------------------------------------------------------------ Démarrage
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '14400');
session_name('od_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => !od_dev() && (od_ready() || a_https()), 'httponly' => true, 'samesite' => 'Lax']);
session_start();
$_SESSION['csrf'] ??= od_token(32);
$_SESSION['flash'] ??= [];

$page = (string)($_GET['p'] ?? 'tableau');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if ($method === 'POST' && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    a_flash('error', 'Le formulaire a expiré. Merci de recommencer.');
    a_go($page === 'deconnexion' ? '' : 'p=' . rawurlencode($page) . (isset($_GET['id']) ? '&id=' . (int)$_GET['id'] : ''));
}

function a_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

// Emplacement de la configuration : hors du dossier public si possible.
function a_config_target(): ?string {
    $outside = dirname(OD_ROOT) . '/onde-private';
    if ((@is_dir($outside) || @mkdir($outside, 0700, true)) && @is_writable($outside)) return $outside . '/config.php';
    return @is_writable(OD_PRIVATE) ? OD_PRIVATE . '/config.php' : null;
}

// Première installation : connexion à la base saisie par le propriétaire du site.
// Les identifiants ne transitent que par ce formulaire (HTTPS) et restent sur le serveur.
function a_install_database(string $method): never {
    $setup = @is_file(OD_PRIVATE . '/setup.php') ? (require OD_PRIVATE . '/setup.php') : [];
    $hash = is_array($setup) ? (string)($setup['setup_code_hash'] ?? '') : '';
    if ($hash === '') a_fail('Installation en attente', 'Le code d’installation n’a pas encore été préparé sur le serveur.');
    $error = '';
    $values = ['db_name' => '', 'db_user' => '', 'db_host' => 'localhost'];
    if ($method === 'POST') {
        $_SESSION['setup_tries'] = (int)($_SESSION['setup_tries'] ?? 0) + 1;
        foreach ($values as $key => $default) $values[$key] = trim((string)($_POST[$key] ?? $default));
        $pass = (string)($_POST['db_pass'] ?? '');
        if ($_SESSION['setup_tries'] > 10) {
            $error = 'Trop de tentatives : fermez le navigateur puis réessayez plus tard.';
        } elseif (!password_verify(trim((string)($_POST['code'] ?? '')), $hash)) {
            usleep(400000);
            $error = 'Code d’installation incorrect.';
        } elseif (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $values['db_name']) || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $values['db_user']) || !preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{2,5})?$/', $values['db_host'])) {
            $error = 'Nom de base, utilisateur ou serveur invalide (lettres, chiffres et _ uniquement).';
        } else {
            [$dbHost, $dbPort] = array_pad(explode(':', $values['db_host'], 2), 2, '3306');
            try {
                new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbHost, (int)$dbPort, $values['db_name']), $values['db_user'], $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
            } catch (Throwable $e) {
                $error = 'La base refuse la connexion : vérifiez le nom de la base, l’utilisateur et le mot de passe (tels qu’affichés dans hPanel).';
            }
            if ($error === '') {
                $host = strtolower(preg_replace('/^www\./', '', (string)($_SERVER['HTTP_HOST'] ?? 'ondesdigitales.com')) ?? '');
                $config = [
                    'db' => ['host' => $dbHost, 'port' => (int)$dbPort, 'name' => $values['db_name'], 'user' => $values['db_user'], 'pass' => $pass],
                    'app_key' => base64_encode(random_bytes(32)),
                    'setup_code_hash' => $hash,
                    'site_url' => (a_https() ? 'https://' : 'http://') . $host,
                ];
                if (!a_https()) $config['cookie_secure'] = false;
                $php = "<?php\n// Configuration privée créée par l'installation du " . date('d/m/Y H:i') . ". Ne jamais partager ni publier.\nreturn " . var_export($config, true) . ";\n";
                $target = a_config_target();
                if ($target === null || file_put_contents($target, $php, LOCK_EX) === false) {
                    $error = 'Impossible d’enregistrer la configuration sur le serveur (droits d’écriture).';
                } else {
                    @chmod($target, 0600);
                    $_SESSION['setup_ok'] = true;
                    $_SESSION['setup_tries'] = 0;
                    a_flash('success', 'Base de données connectée. Dernière étape : créez votre accès administrateur.');
                    a_go('');
                }
            }
        }
    }
    a_start('Installation', '', false);
    echo '<section class="a-card a-auth-card"><img class="a-auth-logo" src="../assets/logo-ondes-digitales-horizontal.webp" alt="Ondes Digitales" width="716" height="120"><h1>Installation — étape 1 sur 2</h1>';
    echo '<p>Reliez le site à sa base de données. Dans hPanel : <em>Bases de données → Gestion</em>, créez une base MySQL, puis recopiez ici son nom, son utilisateur et son mot de passe.</p>';
    if ($error) echo '<p class="a-flash a-flash-error" role="alert">' . od_e($error) . '</p>';
    echo '<form method="post" class="a-form">' . a_csrf();
    echo '<label>Code d’installation<input name="code" required autocomplete="off" spellcheck="false"></label>';
    echo '<label>Nom de la base<input name="db_name" required value="' . od_e($values['db_name']) . '" placeholder="u447415015_onde" autocomplete="off" spellcheck="false"></label>';
    echo '<label>Utilisateur de la base<input name="db_user" required value="' . od_e($values['db_user']) . '" placeholder="u447415015_onde" autocomplete="off" spellcheck="false"></label>';
    echo '<label>Mot de passe de la base<input type="password" name="db_pass" required autocomplete="new-password"></label>';
    echo '<details><summary>Serveur (laisser « localhost »)</summary><label>Serveur MySQL<input name="db_host" value="' . od_e($values['db_host']) . '" spellcheck="false"></label></details>';
    echo '<button class="a-btn a-btn-primary" type="submit">Connecter la base</button></form></section>';
    a_end();
}

if (!od_ready()) a_install_database($method);
try {
    od_db();
} catch (Throwable $e) {
    error_log('Ondes Digitales admin: ' . $e->getMessage());
    a_fail('Base de données injoignable', 'La base de données ne répond pas. Réessayez dans quelques minutes.');
}

$hasAdmin = (int)od_q('SELECT COUNT(*) FROM od_admins')->fetchColumn() > 0;
$admin = null;
if (!empty($_SESSION['admin_id'])) {
    if (time() - (int)($_SESSION['seen'] ?? 0) > 14400) {
        $_SESSION = ['csrf' => od_token(32), 'flash' => [['info', 'Session expirée : reconnectez-vous.']]];
        session_regenerate_id(true);
    } else {
        $admin = od_q('SELECT * FROM od_admins WHERE id = ?', [(int)$_SESSION['admin_id']])->fetch() ?: null;
        $_SESSION['seen'] = time();
    }
}

function a_login(array $account): never {
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$account['id'];
    $_SESSION['seen'] = time();
    $_SESSION['csrf'] = od_token(32);
    od_q('UPDATE od_admins SET last_login_at = ? WHERE id = ?', [od_now(), $account['id']]);
    $next = (string)($_POST['next'] ?? '');
    a_go(preg_match('/^p=[a-z]+(&id=\d+)?$/', $next) ? $next : '');
}

function a_password_ok(string $password, string $confirm): ?string {
    if (mb_strlen($password) < 12) return 'Le mot de passe doit contenir au moins 12 caractères.';
    if ($password !== $confirm) return 'Les deux mots de passe ne correspondent pas.';
    return null;
}

// ------------------------------------------------------------ Installation
if (!$hasAdmin) {
    $error = '';
    if ($method === 'POST') {
        $hash = (string)(od_config()['setup_code_hash'] ?? '');
        if (!od_rate_allow('setup|' . $ip, 10, 3600)) {
            $error = 'Trop de tentatives. Réessayez dans une heure.';
        } elseif (empty($_SESSION['setup_ok']) && ($hash === '' || !password_verify(trim((string)($_POST['code'] ?? '')), $hash))) {
            $error = 'Code d’installation incorrect.';
        } else {
            $email = strtolower(a_post('email', 254));
            $password = (string)($_POST['password'] ?? '');
            $error = !filter_var($email, FILTER_VALIDATE_EMAIL) ? 'Adresse email invalide.' : (a_password_ok($password, (string)($_POST['password2'] ?? '')) ?? '');
            if ($error === '') {
                od_q('INSERT INTO od_admins (email, password_hash, created_at, must_change_password) VALUES (?, ?, ?, ?)', [$email, password_hash($password, PASSWORD_DEFAULT), od_now(), empty($_POST['temporary']) ? 0 : 1]);
                $account = od_q('SELECT * FROM od_admins WHERE email = ?', [$email])->fetch();
                $imported = od_models_import_page();
                if ($imported) od_models_publish();
                unset($_SESSION['setup_ok']);
                if (is_file(OD_PRIVATE . '/setup.php')) @unlink(OD_PRIVATE . '/setup.php');
                od_event('admin', 'Espace admin créé pour ' . $email);
                a_flash('success', 'Bienvenue ! Votre espace est prêt' . ($imported ? " : $imported modèles ont été repris de la page Modèles." : '.'));
                a_login($account);
            }
        }
    }
    a_start('Installation', '', false);
    $codeNeeded = empty($_SESSION['setup_ok']);
    echo '<section class="a-card a-auth-card"><img class="a-auth-logo" src="../assets/logo-ondes-digitales-horizontal.webp" alt="Ondes Digitales" width="716" height="120"><h1>' . ($codeNeeded ? 'Créer votre accès administrateur' : 'Installation — étape 2 sur 2') . '</h1>';
    echo '<p>' . ($codeNeeded ? 'Saisissez le code d’installation reçu, puis choisissez votre mot de passe. Ce code ne sert qu’une seule fois.' : 'Choisissez l’email et le mot de passe qui vous serviront à entrer dans votre espace.') . '</p>';
    if ($error) echo '<p class="a-flash a-flash-error" role="alert">' . od_e($error) . '</p>';
    echo '<form method="post" class="a-form">' . a_csrf();
    if ($codeNeeded) echo '<label>Code d’installation<input name="code" required autocomplete="off" spellcheck="false"></label>';
    echo '<label>Votre email<input type="email" name="email" required value="' . od_e(a_post('email') ?: 'contact@ondesdigitales.com') . '" autocomplete="username"></label>';
    echo '<label>Mot de passe (12 caractères minimum)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>';
    echo '<label>Confirmer le mot de passe<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>';
    echo '<label class="a-check"><input type="checkbox" name="temporary" value="1"> Mot de passe provisoire : en choisir un nouveau à la première connexion</label>';
    echo '<button class="a-btn a-btn-primary" type="submit">Créer mon accès</button></form></section>';
    a_end();
}

// ------------------------------------------------------------ Accès sans connexion
if (!$admin) {
    if ($page === 'oubli') {
        if ($method === 'POST') {
            $email = strtolower(a_post('email', 254));
            if (od_rate_allow('reset|' . $ip, 5, 3600)) {
                $account = od_q('SELECT * FROM od_admins WHERE email = ?', [$email])->fetch();
                if ($account) {
                    $token = od_token(32);
                    od_q('UPDATE od_admins SET reset_hash = ?, reset_expires = ? WHERE id = ?', [hash('sha256', $token), time() + 3600, $account['id']]);
                    od_mail($account['email'], 'Réinitialiser votre mot de passe — Admin Ondes Digitales',
                        "Bonjour,\n\nPour choisir un nouveau mot de passe, ouvrez ce lien (valable 1 heure) :\n" . od_site_url() . '/admin/?p=reinitialiser&token=' . $token
                        . "\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez cet email : votre mot de passe actuel reste valable.\n");
                    od_event('admin', 'Demande de réinitialisation du mot de passe');
                }
            }
            a_flash('info', 'Si cette adresse correspond au compte administrateur, un lien de réinitialisation vient d’être envoyé.');
            a_go('p=connexion');
        }
        a_start('Mot de passe oublié', '', false);
        echo '<section class="a-card a-auth-card"><h1>Mot de passe oublié</h1><p>Indiquez votre email : vous recevrez un lien pour choisir un nouveau mot de passe.</p>';
        echo '<form method="post" class="a-form">' . a_csrf() . '<label>Email<input type="email" name="email" required autocomplete="username"></label><button class="a-btn a-btn-primary" type="submit">Recevoir le lien</button></form><p><a href="./">← Retour à la connexion</a></p></section>';
        a_end();
    }
    if ($page === 'reinitialiser') {
        $token = (string)($_GET['token'] ?? '');
        $account = preg_match('/^[A-Za-z0-9_-]{40,64}$/', $token) ? od_q('SELECT * FROM od_admins WHERE reset_hash = ? AND reset_expires > ?', [hash('sha256', $token), time()])->fetch() : null;
        $error = '';
        if ($account && $method === 'POST') {
            $password = (string)($_POST['password'] ?? '');
            $error = a_password_ok($password, (string)($_POST['password2'] ?? '')) ?? '';
            if ($error === '') {
                od_q('UPDATE od_admins SET password_hash = ?, reset_hash = NULL, reset_expires = NULL, must_change_password = 0 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $account['id']]);
                od_rate_reset('login|' . $account['email']);
                od_event('admin', 'Mot de passe réinitialisé');
                a_flash('success', 'Mot de passe modifié : vous pouvez vous connecter.');
                a_go('p=connexion');
            }
        }
        a_start('Nouveau mot de passe', '', false);
        echo '<section class="a-card a-auth-card"><h1>Nouveau mot de passe</h1>';
        if (!$account) {
            echo '<p>Ce lien n’est plus valable. <a href="?p=oubli">Demander un nouveau lien</a>.</p></section>';
            a_end();
        }
        if ($error) echo '<p class="a-flash a-flash-error" role="alert">' . od_e($error) . '</p>';
        echo '<form method="post" class="a-form">' . a_csrf() . '<label>Nouveau mot de passe (12 caractères minimum)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label><label>Confirmer<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label><button class="a-btn a-btn-primary" type="submit">Enregistrer</button></form></section>';
        a_end();
    }
    // Connexion
    $error = '';
    $next = $method === 'POST' ? (string)($_POST['next'] ?? '') : (string)($_SERVER['QUERY_STRING'] ?? '');
    if ($method === 'POST' && $page === 'connexion') {
        $email = strtolower(a_post('email', 254));
        $password = (string)($_POST['password'] ?? '');
        if (!od_rate_allow('login-ip|' . $ip, 10, 900, false) || !od_rate_allow('login|' . $email, 8, 900, false)) {
            $error = 'Trop de tentatives. Patientez 15 minutes ou utilisez « Mot de passe oublié ».';
        } else {
            $account = od_q('SELECT * FROM od_admins WHERE email = ?', [$email])->fetch();
            $valid = password_verify($password, $account['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuJ0yC3Q0bq6M7sW9z1y2x3w4v5u6t7s8');
            if ($account && $valid) {
                if (password_needs_rehash($account['password_hash'], PASSWORD_DEFAULT)) {
                    od_q('UPDATE od_admins SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $account['id']]);
                }
                od_rate_reset('login|' . $email);
                a_login($account);
            }
            od_rate_allow('login-ip|' . $ip, 10, 900);
            od_rate_allow('login|' . $email, 8, 900);
            od_event('admin_alerte', 'Connexion refusée pour ' . mb_substr($email, 0, 80));
            $error = 'Email ou mot de passe incorrect.';
        }
    }
    a_start('Connexion', '', false);
    echo '<section class="a-card a-auth-card"><img class="a-auth-logo" src="../assets/logo-ondes-digitales-horizontal.webp" alt="Ondes Digitales" width="716" height="120"><h1>Espace admin</h1>';
    if ($error) echo '<p class="a-flash a-flash-error" role="alert">' . od_e($error) . '</p>';
    echo '<form method="post" action="?p=connexion" class="a-form">' . a_csrf() . '<input type="hidden" name="next" value="' . od_e($next) . '">';
    echo '<label>Email<input type="email" name="email" required autocomplete="username" value="' . od_e(a_post('email')) . '"></label>';
    echo '<label>Mot de passe<input type="password" name="password" required autocomplete="current-password"></label>';
    echo '<button class="a-btn a-btn-primary" type="submit">Se connecter</button></form><p><a href="?p=oubli">Mot de passe oublié ?</a></p></section>';
    a_end();
}

// ------------------------------------------------------------ Pages connectées
if ($page === 'deconnexion' && $method === 'POST') {
    $_SESSION = [];
    session_destroy();
    header('Location: ./', true, 303);
    exit;
}

// Mot de passe provisoire : rien d'autre n'est accessible avant d'en choisir un nouveau.
if (!empty($admin['must_change_password'])) {
    $error = '';
    if ($method === 'POST' && $page === 'nouveau-mot-de-passe') {
        $password = (string)($_POST['password'] ?? '');
        $error = a_password_ok($password, (string)($_POST['password2'] ?? '')) ?? '';
        if ($error === '' && password_verify($password, $admin['password_hash'])) $error = 'Choisissez un mot de passe différent du mot de passe provisoire.';
        if ($error === '') {
            od_q('UPDATE od_admins SET password_hash = ?, must_change_password = 0 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
            session_regenerate_id(true);
            od_event('admin', 'Mot de passe provisoire remplacé');
            a_flash('success', 'Mot de passe enregistré : c’est désormais le vôtre.');
            a_go('');
        }
    }
    a_start('Choisir votre mot de passe', '', false);
    echo '<section class="a-card a-auth-card"><img class="a-auth-logo" src="../assets/logo-ondes-digitales-horizontal.webp" alt="Ondes Digitales" width="716" height="120"><h1>Choisissez votre mot de passe</h1>';
    echo '<p>Vous êtes connecté avec un mot de passe provisoire. Choisissez maintenant le vôtre : il remplacera le provisoire, qui ne fonctionnera plus.</p>';
    if ($error) echo '<p class="a-flash a-flash-error" role="alert">' . od_e($error) . '</p>';
    echo '<form method="post" action="?p=nouveau-mot-de-passe" class="a-form">' . a_csrf();
    echo '<input type="email" name="email" value="' . od_e($admin['email']) . '" autocomplete="username" hidden>';
    echo '<label>Nouveau mot de passe (12 caractères minimum)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>';
    echo '<label>Confirmer le nouveau mot de passe<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>';
    echo '<button class="a-btn a-btn-primary" type="submit">Enregistrer mon mot de passe</button></form>';
    echo '<form method="post" action="?p=deconnexion">' . a_csrf() . '<button class="a-btn" type="submit">Se déconnecter</button></form></section>';
    a_end();
}

function a_request_payments(int $requestId): array {
    return od_q('SELECT p.*, r.ref AS request_ref FROM od_payments p LEFT JOIN od_requests r ON r.id = p.request_id WHERE p.request_id = ? ORDER BY p.id DESC', [$requestId])->fetchAll();
}

function a_payments_table(array $payments, bool $showClient = true): void {
    if (!$payments) { echo '<p class="a-muted">Aucun lien de paiement pour le moment.</p>'; return; }
    $from = $showClient ? '<input type="hidden" name="from" value="liste">' : '';
    echo '<div class="a-table-wrap"><table class="a-table"><thead><tr><th>Créé le</th>' . ($showClient ? '<th>Client</th>' : '') . '<th>Objet</th><th>Montant</th><th>Statut</th><th>Lien et actions</th></tr></thead><tbody>';
    foreach ($payments as $p) {
        $url = od_payment_url($p);
        echo '<tr><td data-label="Créé le">' . od_e(od_date($p['created_at'], false)) . '</td>';
        if ($showClient) echo '<td data-label="Client">' . od_e($p['client_name']) . '<br><small>' . od_e($p['client_email']) . '</small></td>';
        echo '<td data-label="Objet">' . od_e(OD_PAYMENT_KINDS[$p['kind']] ?? '') . ' — ' . od_e($p['label']) . ($p['request_ref'] ? '<br><a href="?p=demande&id=' . (int)$p['request_id'] . '"><small>' . od_e($p['request_ref']) . '</small></a>' : '') . '</td>';
        echo '<td data-label="Montant"><strong>' . od_e(od_money((int)$p['amount_cents'])) . '</strong></td>';
        echo '<td data-label="Statut">' . a_badge($p['status'], OD_PAYMENT_STATUSES) . ($p['livemode'] !== null && (int)$p['livemode'] === 0 ? ' <span class="a-badge a-badge-test" title="Payé avec la clé de test Stripe : aucun argent réel">Test</span>' : '') . ($p['paid_at'] ? '<br><small>' . od_e(od_date($p['paid_at'])) . '</small>' : '') . '</td><td data-label="Actions" class="a-actions">';
        if ($p['status'] === 'en_attente') {
            echo '<div class="a-copy"><input readonly value="' . od_e($url) . '" aria-label="Lien de paiement"><button type="button" class="a-btn a-btn-small" data-copy>Copier</button></div>';
            echo '<form method="post" action="?p=paiement-action">' . a_csrf() . $from . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><button class="a-btn a-btn-small" name="action" value="envoyer">Envoyer par email</button> <button class="a-btn a-btn-small a-btn-ghost" name="action" value="annuler" data-confirm="Désactiver ce lien de paiement ?">Désactiver</button></form>';
        } elseif ($p['status'] === 'paye') {
            echo '<a class="a-btn a-btn-small a-btn-ghost" href="' . od_e($url) . '" target="_blank" rel="noopener">Reçu</a> ';
            echo '<form method="post" action="?p=paiement-action">' . a_csrf() . $from . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><button class="a-btn a-btn-small a-btn-ghost" name="action" value="rembourse" data-confirm="Marquer ce paiement comme remboursé ? (Le remboursement lui-même se fait dans votre tableau de bord Stripe.)">Marquer remboursé</button></form>';
        } else {
            echo '<span class="a-muted">—</span>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}

function a_payment_form(?array $request): void {
    $service = $request['service'] ?? '';
    echo '<form method="post" action="?p=paiement-nouveau" class="a-form a-form-grid">' . a_csrf();
    if ($request) {
        echo '<input type="hidden" name="request_id" value="' . (int)$request['id'] . '">';
        echo '<input type="hidden" name="client_name" value="' . od_e($request['name']) . '"><input type="hidden" name="client_email" value="' . od_e($request['email']) . '">';
    } else {
        echo '<label>Nom du client *<input name="client_name" required maxlength="160"></label><label>Email du client *<input type="email" name="client_email" required maxlength="254"></label>';
        echo '<label>Référence de demande (facultatif)<input name="request_ref" placeholder="OD-2026-0001" maxlength="20"></label>';
    }
    echo '<label>Type<select name="kind"><option value="acompte">Acompte</option><option value="solde">Solde</option><option value="autre">Autre paiement</option></select></label>';
    echo '<label class="a-span2">Objet (visible par le client) *<input name="label" required maxlength="200" value="' . od_e($service ? $service : '') . '" placeholder="Création de site vitrine"></label>';
    echo '<label>Montant total du devis (aide au calcul)<input inputmode="decimal" data-quote placeholder="ex. 1 290"></label>';
    echo '<label>Montant à payer (€) *<input name="amount" required inputmode="decimal" data-amount placeholder="ex. 645"><small>Avec un devis, « Calculer 50 % » remplit l’acompte (ou le solde) prévu par les CGV.</small></label>';
    echo '<div class="a-span2 a-inline"><button type="button" class="a-btn a-btn-small a-btn-ghost" data-deposit>Calculer 50 %</button><label class="a-check"><input type="checkbox" name="send" value="1" checked> Envoyer le lien par email au client</label></div>';
    echo '<div class="a-span2"><button class="a-btn a-btn-primary" type="submit">Créer le lien de paiement</button></div></form>';
}

switch ($page) {
// ============================================================ Tableau de bord
case 'tableau':
default:
    $month = date('Y-m-01 00:00:00');
    $stats = [
        'nouvelles' => (int)od_q("SELECT COUNT(*) FROM od_requests WHERE status = 'nouvelle'")->fetchColumn(),
        'mois' => (int)od_q('SELECT COUNT(*) FROM od_requests WHERE created_at >= ?', [$month])->fetchColumn(),
        'encaisse' => (int)od_q("SELECT COALESCE(SUM(amount_cents), 0) FROM od_payments WHERE status = 'paye' AND COALESCE(livemode, 1) = 1 AND paid_at >= ?", [$month])->fetchColumn(),
        'attente' => (int)od_q("SELECT COALESCE(SUM(amount_cents), 0) FROM od_payments WHERE status IN ('en_attente', 'en_cours')")->fetchColumn(),
    ];
    a_start('Tableau de bord', 'tableau');
    echo '<h1>Bonjour Gaetan 👋</h1>';
    echo '<div class="a-stats"><a class="a-stat" href="?p=demandes&statut=nouvelle"><strong>' . $stats['nouvelles'] . '</strong><span>demande' . ($stats['nouvelles'] > 1 ? 's' : '') . ' à traiter</span></a>';
    echo '<a class="a-stat" href="?p=demandes"><strong>' . $stats['mois'] . '</strong><span>demande' . ($stats['mois'] > 1 ? 's' : '') . ' ce mois-ci</span></a>';
    echo '<a class="a-stat a-stat-gold" href="?p=paiements"><strong>' . od_e(od_money($stats['encaisse'])) . '</strong><span>encaissés ce mois-ci</span></a>';
    echo '<a class="a-stat" href="?p=paiements"><strong>' . od_e(od_money($stats['attente'])) . '</strong><span>en attente de paiement</span></a></div>';

    $checks = [
        ['Emails : serveur d’envoi (SMTP) configuré', od_smtp_configured(), '?p=reglages#emails'],
        ['Paiement : clé Stripe enregistrée', od_stripe_ready(), '?p=reglages#stripe'],
        ['Paiement : confirmation automatique Stripe (webhook)', od_stripe_webhook_ok(), '?p=reglages#stripe'],
        ['Page Modèles à jour', od_models_page_up_to_date(), '?p=modeles'],
        ['Délai de réponse annoncé aux clients', od_setting('reponse_delai') !== '', '?p=reglages#parcours'],
    ];
    $todo = array_filter($checks, fn($c) => !$c[1]);
    if ($todo) {
        echo '<section class="a-card"><h2>Mise en route</h2><ul class="a-checklist">';
        foreach ($checks as [$label, $ok, $link]) echo '<li class="' . ($ok ? 'is-ok' : 'is-todo') . '">' . ($ok ? od_e($label) : '<a href="' . od_e($link) . '">' . od_e($label) . ' →</a>') . '</li>';
        echo '</ul></section>';
    }
    $latest = od_q('SELECT * FROM od_requests ORDER BY id DESC LIMIT 6')->fetchAll();
    echo '<section class="a-card"><div class="a-card-head"><h2>Dernières demandes</h2><a href="?p=demandes">Tout voir →</a></div>';
    if (!$latest) echo '<p class="a-muted">Aucune demande pour le moment. Elles apparaîtront ici dès qu’un visiteur remplit le formulaire de contact.</p>';
    else {
        echo '<ul class="a-list">';
        foreach ($latest as $r) echo '<li><a href="?p=demande&id=' . (int)$r['id'] . '"><strong>' . od_e($r['name']) . '</strong><span>' . od_e($r['service']) . ' · ' . od_e($r['budget']) . '</span></a>' . a_badge($r['status'], OD_REQUEST_STATUSES) . '<small>' . od_e(od_date($r['created_at'])) . '</small></li>';
        echo '</ul>';
    }
    echo '</section>';
    $events = od_q('SELECT * FROM od_events ORDER BY id DESC LIMIT 12')->fetchAll();
    echo '<section class="a-card"><h2>Activité récente</h2>';
    if (!$events) echo '<p class="a-muted">Rien à signaler.</p>';
    else {
        echo '<ul class="a-log">';
        foreach ($events as $ev) echo '<li class="' . (str_contains($ev['type'], 'alerte') || str_contains($ev['type'], 'echec') ? 'is-alert' : '') . '"><small>' . od_e(od_date($ev['created_at'])) . '</small> ' . od_e($ev['message']) . ($ev['ref'] ? ' <code>' . od_e($ev['ref']) . '</code>' : '') . '</li>';
        echo '</ul>';
    }
    echo '</section>';
    a_end();

// ============================================================ Demandes
case 'demandes':
    $status = (string)($_GET['statut'] ?? '');
    $search = od_clean_line((string)($_GET['q'] ?? ''), 80);
    $where = [];
    $params = [];
    if (isset(OD_REQUEST_STATUSES[$status])) { $where[] = 'status = ?'; $params[] = $status; }
    if ($search !== '') { $where[] = '(name LIKE ? OR email LIKE ? OR ref LIKE ?)'; $like = '%' . addcslashes($search, '%_\\') . '%'; array_push($params, $like, $like, $like); }
    $rows = od_q('SELECT * FROM od_requests' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 300', $params)->fetchAll();
    $counts = [];
    foreach (od_q('SELECT status, COUNT(*) n FROM od_requests GROUP BY status')->fetchAll() as $c) $counts[$c['status']] = (int)$c['n'];
    a_start('Demandes', 'demandes');
    echo '<h1>Demandes clients</h1><nav class="a-tabs" aria-label="Filtrer par statut"><a href="?p=demandes"' . ($status === '' ? ' class="is-active"' : '') . '>Toutes (' . array_sum($counts) . ')</a>';
    foreach (OD_REQUEST_STATUSES as $key => $label) echo '<a href="?p=demandes&statut=' . $key . '"' . ($status === $key ? ' class="is-active"' : '') . '>' . od_e($label) . ' (' . ($counts[$key] ?? 0) . ')</a>';
    echo '</nav><form class="a-search" method="get"><input type="hidden" name="p" value="demandes"><input type="search" name="q" value="' . od_e($search) . '" placeholder="Rechercher un nom, un email, une référence"><button class="a-btn a-btn-small">Rechercher</button></form>';
    if (!$rows) echo '<p class="a-card a-muted">Aucune demande ici.</p>';
    else {
        echo '<div class="a-table-wrap"><table class="a-table a-table-click"><thead><tr><th>Référence</th><th>Reçue le</th><th>Client</th><th>Besoin</th><th>Budget</th><th>Statut</th></tr></thead><tbody>';
        foreach ($rows as $r) echo '<tr><td data-label="Référence"><a href="?p=demande&id=' . (int)$r['id'] . '">' . od_e($r['ref']) . '</a></td><td data-label="Reçue le">' . od_e(od_date($r['created_at'])) . '</td><td data-label="Client"><strong>' . od_e($r['name']) . '</strong><br><small>' . od_e($r['email']) . '</small></td><td data-label="Besoin">' . od_e($r['service']) . '</td><td data-label="Budget">' . od_e($r['budget']) . '</td><td data-label="Statut">' . a_badge($r['status'], OD_REQUEST_STATUSES) . '</td></tr>';
        echo '</tbody></table></div>';
    }
    a_end();

case 'demande':
    $id = (int)($_GET['id'] ?? 0);
    $r = od_request_get($id);
    if (!$r) { a_flash('error', 'Demande introuvable.'); a_go('p=demandes'); }
    if ($method === 'POST') {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'statut' && isset(OD_REQUEST_STATUSES[$_POST['status'] ?? ''])) {
            od_q('UPDATE od_requests SET status = ?, updated_at = ? WHERE id = ?', [$_POST['status'], od_now(), $id]);
            od_event('demande', 'Statut : ' . OD_REQUEST_STATUSES[$_POST['status']], $r['ref']);
            a_flash('success', 'Statut mis à jour.');
        } elseif ($action === 'note') {
            $note = od_clean_text((string)($_POST['note'] ?? ''), 4000);
            if ($note !== '') {
                $notes = trim('[' . date('d/m/Y H:i') . "] $note\n\n" . (string)$r['notes']);
                od_q('UPDATE od_requests SET notes = ?, updated_at = ? WHERE id = ?', [mb_substr($notes, 0, 60000), od_now(), $id]);
                a_flash('success', 'Note ajoutée.');
            }
        } elseif ($action === 'renvoyer') {
            od_request_notify($r);
            $fresh = od_request_get($id);
            a_flash($fresh['mail_client_ok'] ? 'success' : 'error', $fresh['mail_client_ok'] ? 'Accusé de réception renvoyé au client.' : 'L’email n’a pas pu partir : vérifiez les réglages email.');
        } elseif ($action === 'supprimer') {
            od_q('UPDATE od_payments SET request_id = NULL WHERE request_id = ?', [$id]);
            od_q('DELETE FROM od_requests WHERE id = ?', [$id]);
            od_event('demande', 'Demande supprimée', $r['ref']);
            a_flash('success', 'Demande ' . $r['ref'] . ' supprimée.');
            a_go('p=demandes');
        }
        a_go('p=demande&id=' . $id);
    }
    a_start($r['ref'], 'demandes');
    echo '<p><a href="?p=demandes">← Toutes les demandes</a></p><div class="a-head"><div><h1>' . od_e($r['name']) . '</h1><p class="a-muted">' . od_e($r['ref']) . ' · reçue le ' . od_e(od_date($r['created_at'])) . '</p></div>';
    echo '<form method="post" class="a-inline">' . a_csrf() . '<input type="hidden" name="action" value="statut"><label class="a-sr" for="status">Statut</label><select id="status" name="status" data-autosubmit>';
    foreach (OD_REQUEST_STATUSES as $key => $label) echo '<option value="' . $key . '"' . ($r['status'] === $key ? ' selected' : '') . '>' . od_e($label) . '</option>';
    echo '</select><button class="a-btn a-btn-small">Changer</button></form></div>';
    $reply = 'mailto:' . rawurlencode($r['email']) . '?subject=' . rawurlencode('Votre demande ' . $r['ref'] . ' — Ondes Digitales') . '&body=' . rawurlencode("Bonjour " . trim(explode(' ', $r['name'])[0]) . ",\n\n");
    echo '<div class="a-inline a-quick"><a class="a-btn a-btn-primary" href="' . od_e($reply) . '">Répondre par email</a>' . ($r['phone'] ? '<a class="a-btn" href="tel:' . od_e(preg_replace('/[^0-9+]/', '', $r['phone'])) . '">Appeler ' . od_e($r['phone']) . '</a>' : '') . '</div>';
    echo '<div class="a-grid2"><section class="a-card"><h2>Le besoin</h2><dl class="a-dl">';
    foreach (od_request_lines($r) as $label => $value) echo '<div><dt>' . od_e($label) . '</dt><dd>' . ($label === 'Site actuel' && filter_var($value, FILTER_VALIDATE_URL) ? '<a href="' . od_e($value) . '" target="_blank" rel="noopener noreferrer">' . od_e($value) . '</a>' : od_e($value)) . '</dd></div>';
    echo '</dl><h3>Description</h3><div class="a-pre">' . od_e($r['message']) . '</div>';
    if (trim((string)$r['summary']) !== '') echo '<h3>Estimation du simulateur (indicative)</h3><div class="a-pre">' . od_e($r['summary']) . '</div>';
    echo '<p class="a-muted">Notification : ' . ($r['mail_admin_ok'] ? 'envoyée' : 'non envoyée') . ' · Accusé de réception client : ' . ($r['mail_client_ok'] ? 'envoyé' : 'non envoyé') . '</p>';
    echo '<form method="post">' . a_csrf() . '<button class="a-btn a-btn-small a-btn-ghost" name="action" value="renvoyer">Renvoyer les emails</button></form></section>';
    echo '<section class="a-card"><h2>Notes privées</h2><form method="post" class="a-form">' . a_csrf() . '<input type="hidden" name="action" value="note"><label class="a-sr" for="note">Nouvelle note</label><textarea id="note" name="note" rows="3" placeholder="Appel du 12/12 : souhaite un devis pour 5 pages…"></textarea><button class="a-btn a-btn-small">Ajouter la note</button></form>';
    echo $r['notes'] ? '<div class="a-pre">' . od_e($r['notes']) . '</div>' : '<p class="a-muted">Aucune note.</p>';
    echo '</section></div>';
    echo '<section class="a-card"><h2>Paiements</h2>';
    a_payments_table(a_request_payments($id), false);
    echo '<h3>Nouveau lien de paiement</h3>';
    if (!od_stripe_ready()) echo '<p class="a-flash a-flash-info">Le lien peut être créé maintenant, mais le client ne pourra payer qu’une fois la clé Stripe enregistrée dans <a href="?p=reglages#stripe">Réglages</a>.</p>';
    a_payment_form($r);
    echo '</section>';
    echo '<form method="post" class="a-danger">' . a_csrf() . '<button class="a-btn a-btn-small a-btn-danger" name="action" value="supprimer" data-confirm="Supprimer définitivement cette demande ? Les paiements associés sont conservés pour la comptabilité.">Supprimer cette demande</button></form>';
    a_end();

// ============================================================ Paiements
case 'paiement-nouveau':
    if ($method !== 'POST') a_go('p=paiements');
    $requestId = (int)($_POST['request_id'] ?? 0) ?: null;
    $ref = strtoupper(a_post('request_ref', 20));
    if (!$requestId && $ref !== '') $requestId = (int)od_q('SELECT id FROM od_requests WHERE ref = ?', [$ref])->fetchColumn() ?: null;
    $kind = isset(OD_PAYMENT_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'acompte';
    $label = a_post('label', 200);
    $name = a_post('client_name', 160);
    $email = strtolower(a_post('client_email', 254));
    $cents = od_parse_euros((string)($_POST['amount'] ?? ''));
    $back = $requestId ? 'p=demande&id=' . $requestId : 'p=paiements';
    if ($label === '' || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$cents || $cents < 100) {
        a_flash('error', 'Lien non créé : vérifiez le client, l’objet et le montant (1 € minimum).');
        a_go($back);
    }
    $payment = od_payment_create($requestId, $kind, $label, $cents, $name, $email);
    if (!empty($_POST['send'])) {
        $sent = od_payment_send_link($payment);
        a_flash($sent ? 'success' : 'error', $sent ? 'Lien créé et envoyé à ' . $email . '.' : 'Lien créé, mais l’email n’est pas parti : copiez le lien ci-dessous et envoyez-le vous-même.');
    } else {
        a_flash('success', 'Lien de paiement créé : copiez-le ci-dessous.');
    }
    if ($requestId && $kind === 'acompte') od_q("UPDATE od_requests SET status = 'devis', updated_at = ? WHERE id = ? AND status IN ('nouvelle', 'contactee')", [od_now(), $requestId]);
    a_go($back);

case 'paiement-action':
    if ($method !== 'POST') a_go('p=paiements');
    $p = od_payment_get((int)($_POST['id'] ?? 0));
    if (!$p) a_go('p=paiements');
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'envoyer' && $p['status'] === 'en_attente') {
        $sent = od_payment_send_link($p);
        a_flash($sent ? 'success' : 'error', $sent ? 'Lien envoyé à ' . $p['client_email'] . '.' : 'L’email n’a pas pu partir : vérifiez les réglages email.');
    } elseif ($action === 'annuler' && $p['status'] === 'en_attente') {
        od_q("UPDATE od_payments SET status = 'annule', updated_at = ? WHERE id = ?", [od_now(), $p['id']]);
        od_event('paiement', 'Lien désactivé', 'P' . $p['id']);
        a_flash('success', 'Lien désactivé : le client ne peut plus payer avec.');
    } elseif ($action === 'rembourse' && $p['status'] === 'paye') {
        od_q("UPDATE od_payments SET status = 'rembourse', updated_at = ? WHERE id = ?", [od_now(), $p['id']]);
        od_event('paiement', 'Paiement marqué remboursé', 'P' . $p['id']);
        a_flash('success', 'Paiement marqué comme remboursé.');
    }
    a_go($p['request_id'] && ($_POST['from'] ?? '') !== 'liste' ? 'p=demande&id=' . (int)$p['request_id'] : 'p=paiements');

case 'paiements':
    $rows = od_q('SELECT p.*, r.ref AS request_ref FROM od_payments p LEFT JOIN od_requests r ON r.id = p.request_id ORDER BY p.id DESC LIMIT 300')->fetchAll();
    // Les paiements faits avec la clé de test Stripe ne sont pas de l'argent réel : hors total.
    $total = (int)od_q("SELECT COALESCE(SUM(amount_cents), 0) FROM od_payments WHERE status = 'paye' AND COALESCE(livemode, 1) = 1")->fetchColumn();
    $tests = (int)od_q("SELECT COUNT(*) FROM od_payments WHERE status IN ('paye', 'rembourse') AND livemode = 0")->fetchColumn();
    a_start('Paiements', 'paiements');
    echo '<h1>Paiements</h1><p class="a-muted">Total encaissé via le site : <strong>' . od_e(od_money($total)) . '</strong>' . ($tests ? ' (paiements de test exclus)' : '') . '. Les fonds sont versés par Stripe sur votre compte bancaire (Qonto) selon votre calendrier de versement.</p>';
    if (!od_stripe_ready()) echo '<p class="a-flash a-flash-info">Paiement en ligne pas encore activé : enregistrez votre clé Stripe dans <a href="?p=reglages#stripe">Réglages</a>.</p>';
    echo '<section class="a-card"><h2>Tous les liens</h2>';
    a_payments_table($rows);
    echo '</section><section class="a-card"><h2>Nouveau lien de paiement</h2><p class="a-muted">Pour un client qui ne vient pas du formulaire (téléphone, bouche-à-oreille…). Depuis une demande, utilisez plutôt le bloc « Paiements » de la demande.</p>';
    a_payment_form(null);
    echo '</section>';
    a_end();

// ============================================================ Modèles
case 'modeles':
    if ($method === 'POST') {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'publier') {
            [$ok, $message] = od_models_publish();
            a_flash($ok ? 'success' : 'error', $message);
        } elseif ($action === 'importer') {
            $n = od_models_import_page();
            a_flash('success', $n ? "$n modèles repris depuis la page." : 'Aucun modèle à reprendre.');
        } elseif (in_array($action, ['monter', 'descendre'], true)) {
            $model = od_model_get((int)($_POST['id'] ?? 0));
            if ($model) {
                $same = array_values(array_filter(od_models_all(), fn($m) => $m['section'] === $model['section']));
                $index = array_search($model['id'], array_column($same, 'id'), true);
                $swap = $same[$index + ($action === 'monter' ? -1 : 1)] ?? null;
                if ($swap) {
                    foreach ($same as $i => $m) od_q('UPDATE od_models SET position = ? WHERE id = ?', [($i + 1) * 10, $m['id']]);
                    od_q('UPDATE od_models SET position = ? WHERE id = ?', [($index + 1 + ($action === 'monter' ? -1 : 1)) * 10, $model['id']]);
                    od_q('UPDATE od_models SET position = ? WHERE id = ?', [($index + 1) * 10, $swap['id']]);
                    [$ok, $message] = od_models_publish();
                    a_flash($ok ? 'success' : 'error', $ok ? 'Ordre modifié et page mise à jour.' : $message);
                }
            }
        }
        a_go('p=modeles');
    }
    $models = od_models_all();
    a_start('Modèles', 'modeles');
    echo '<div class="a-head"><div><h1>Modèles de démonstration</h1><p class="a-muted">Chaque enregistrement met à jour la page <a href="../modeles.html" target="_blank" rel="noopener">Modèles</a> en ligne.</p></div><a class="a-btn a-btn-primary" href="?p=modele">+ Ajouter un modèle</a></div>';
    if (!$models) echo '<section class="a-card"><p>Aucun modèle en base.</p><form method="post">' . a_csrf() . '<button class="a-btn" name="action" value="importer">Reprendre les modèles de la page actuelle</button></form></section>';
    if ($models && !od_models_page_up_to_date()) echo '<form method="post" class="a-flash a-flash-info a-inline">' . a_csrf() . '<span>La page Modèles en ligne ne reflète pas encore la base (après une mise à jour du site par exemple).</span><button class="a-btn a-btn-small a-btn-primary" name="action" value="publier">Republier la page</button></form>';
    foreach (OD_MODEL_SECTIONS as $section => $sectionLabel) {
        $list = array_values(array_filter($models, fn($m) => $m['section'] === $section));
        echo '<section class="a-card"><h2>' . od_e($sectionLabel) . '</h2>';
        if (!$list) { echo '<p class="a-muted">Aucun modèle dans cette section.</p></section>'; continue; }
        echo '<ul class="a-models">';
        foreach ($list as $i => $m) {
            $img = $m['images'][0]['src'] ?? '';
            echo '<li>' . ($img ? '<img src="../' . od_e($img) . '" alt="" width="120" height="90" loading="lazy">' : '<span class="a-noimg">Sans image</span>');
            echo '<div><strong>' . od_e($m['name']) . '</strong><small>' . od_e(implode(' · ', array_filter([$m['family'], $m['sector']]))) . '</small>' . a_badge($m['status'], ['publie' => 'En ligne', 'brouillon' => 'Brouillon']) . '</div>';
            echo '<div class="a-inline"><form method="post">' . a_csrf() . '<input type="hidden" name="id" value="' . $m['id'] . '"><button class="a-btn a-btn-small a-btn-ghost" name="action" value="monter" aria-label="Monter ' . od_e($m['name']) . '"' . ($i === 0 ? ' disabled' : '') . '>↑</button><button class="a-btn a-btn-small a-btn-ghost" name="action" value="descendre" aria-label="Descendre ' . od_e($m['name']) . '"' . ($i === count($list) - 1 ? ' disabled' : '') . '>↓</button></form><a class="a-btn a-btn-small" href="?p=modele&id=' . $m['id'] . '">Modifier</a></div></li>';
        }
        echo '</ul></section>';
    }
    a_end();

case 'modele':
    $id = (int)($_GET['id'] ?? 0);
    $model = $id ? od_model_get($id) : null;
    if ($id && !$model) { a_flash('error', 'Modèle introuvable.'); a_go('p=modeles'); }
    $errors = [];
    if ($method === 'POST' && ($_POST['action'] ?? '') === 'supprimer' && $model) {
        od_model_delete($model['id']);
        [$ok, $message] = od_models_publish();
        a_flash($ok ? 'success' : 'error', $ok ? 'Modèle « ' . $model['name'] . ' » supprimé et page mise à jour.' : $message);
        a_go('p=modeles');
    }
    $m = $model ?? ['slug' => '', 'section' => 'outils', 'position' => 0, 'status' => 'publie', 'name' => '', 'categories' => '', 'family' => '', 'sector' => '', 'badge' => 'Démonstration', 'description' => '', 'positioning' => '', 'ideal_for' => '', 'strength' => '', 'tags' => [], 'demo_url' => '', 'seo_description' => '', 'images' => []];
    if ($method === 'POST' && ($_POST['action'] ?? '') === 'enregistrer') {
        $m['name'] = a_post('name', 120);
        $m['slug'] = od_slugify(a_post('slug', 80) ?: $m['name']);
        $m['section'] = isset(OD_MODEL_SECTIONS[$_POST['section'] ?? '']) ? $_POST['section'] : 'outils';
        $m['status'] = ($_POST['status'] ?? '') === 'brouillon' ? 'brouillon' : 'publie';
        $cats = array_values(array_intersect(array_keys(OD_MODEL_CATEGORIES), (array)($_POST['categories'] ?? [])));
        $m['categories'] = implode(' ', $cats);
        foreach (['family' => 80, 'sector' => 120, 'badge' => 80, 'positioning' => 200, 'ideal_for' => 200, 'strength' => 200, 'seo_description' => 400] as $key => $max) $m[$key] = a_post($key, $max);
        $m['description'] = od_clean_line((string)($_POST['description'] ?? ''), 600);
        $m['tags'] = array_slice(array_values(array_filter(array_map(fn($t) => od_clean_line($t, 40), explode(',', (string)($_POST['tags'] ?? ''))))), 0, 8);
        $m['demo_url'] = a_post('demo_url', 300);
        if (!$model) $m['position'] = 10 * (1 + (int)od_q('SELECT COUNT(*) FROM od_models WHERE section = ?', [$m['section']])->fetchColumn());
        if ($m['name'] === '') $errors[] = 'Le nom est obligatoire.';
        if ($m['slug'] === '') $errors[] = 'L’identifiant est invalide.';
        elseif (od_q('SELECT id FROM od_models WHERE slug = ? AND id <> ?', [$m['slug'], $id])->fetchColumn()) $errors[] = 'Un autre modèle utilise déjà l’identifiant « ' . $m['slug'] . ' ».';
        if (!$cats) $errors[] = 'Choisissez au moins une catégorie (elle sert aux filtres de la page).';
        if (mb_strlen($m['description']) < 20) $errors[] = 'La description doit faire au moins 20 caractères.';
        if ($m['demo_url'] !== '' && (!filter_var($m['demo_url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $m['demo_url']))) $errors[] = 'L’adresse de la démo doit commencer par https://';
        // Images existantes : libellés, ordre, suppression.
        $kept = [];
        $removed = [];
        foreach ($m['images'] as $index => $image) {
            if (!empty($_POST['img_remove'][$index])) { $removed[] = $image['src']; continue; }
            $image['label'] = od_clean_line((string)($_POST['img_label'][$index] ?? $image['label']), 60);
            $image['alt'] = od_clean_line((string)($_POST['img_alt'][$index] ?? $image['alt']), 160);
            $image['order'] = (int)($_POST['img_order'][$index] ?? $index);
            $kept[] = $image;
        }
        $uploads = [];
        $files = $_FILES['new_img'] ?? null;
        if (is_array($files) && is_array($files['name'] ?? null)) {
            foreach ($files['name'] as $i => $fileName) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $uploads[] = ['file' => ['name' => $fileName, 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]],
                    'label' => od_clean_line((string)($_POST['new_label'][$i] ?? ''), 60), 'alt' => od_clean_line((string)($_POST['new_alt'][$i] ?? ''), 160), 'order' => 100 + $i];
            }
        }
        if (count($kept) + count($uploads) > OD_MAX_MODEL_IMAGES) $errors[] = 'Quatre images au maximum par modèle.';
        if (count($kept) + count($uploads) === 0 && $m['status'] === 'publie') $errors[] = 'Ajoutez au moins une image pour mettre le modèle en ligne.';
        $stored = [];
        if (!$errors) {
            try {
                foreach ($uploads as $up) {
                    $saved = od_model_image_store($up['file'], $m['slug']);
                    $stored[] = $saved['src'];
                    $kept[] = $saved + ['label' => $up['label'], 'alt' => $up['alt'] !== '' ? $up['alt'] : $m['name'] . ($up['label'] !== '' ? ' — ' . $up['label'] : ''), 'aria' => '', 'order' => $up['order']];
                }
            } catch (RuntimeException $e) {
                foreach ($stored as $src) od_model_image_unlink($src);
                $errors[] = $e->getMessage();
            }
        }
        if (!$errors) {
            usort($kept, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
            $m['images'] = array_map(function ($image) use ($m) {
                unset($image['order']);
                if (($image['alt'] ?? '') === '') $image['alt'] = $m['name'];
                return $image;
            }, $kept);
            $savedId = od_model_save($m, $model['id'] ?? null);
            foreach ($removed as $src) od_model_image_unlink($src);
            [$ok, $message] = od_models_publish();
            od_event('modeles', ($model ? 'Modèle modifié : ' : 'Modèle ajouté : ') . $m['name']);
            a_flash($ok ? 'success' : 'error', $ok ? '« ' . $m['name'] . ' » est enregistré' . ($m['status'] === 'publie' ? ' et visible sur la page Modèles.' : ' en brouillon (non visible sur le site).') : 'Enregistré, mais la page n’a pas pu être mise à jour : ' . $message);
            a_go('p=modele&id=' . $savedId);
        }
    }
    a_start($model ? $model['name'] : 'Nouveau modèle', 'modeles');
    echo '<p><a href="?p=modeles">← Tous les modèles</a></p><div class="a-head"><h1>' . od_e($model ? 'Modifier « ' . $model['name'] . ' »' : 'Ajouter un modèle') . '</h1>';
    if ($model && $model['status'] === 'publie') echo '<a class="a-btn" href="../modeles.html#catalogue" target="_blank" rel="noopener">Voir sur le site ↗</a>';
    echo '</div>';
    if ($errors) { echo '<div class="a-flash a-flash-error" role="alert"><strong>À corriger :</strong><ul>'; foreach ($errors as $err) echo '<li>' . od_e($err) . '</li>'; echo '</ul></div>'; }
    echo '<form method="post" enctype="multipart/form-data" class="a-form">' . a_csrf() . '<input type="hidden" name="action" value="enregistrer">';
    echo '<section class="a-card"><h2>L’essentiel</h2><div class="a-form-grid">';
    echo '<label>Nom du modèle *<input name="name" required maxlength="120" value="' . od_e($m['name']) . '" data-slug-source placeholder="Studio Lumière"></label>';
    echo '<label>Identifiant (adresse)<input name="slug" maxlength="80" value="' . od_e($m['slug']) . '" data-slug-target pattern="[a-z0-9\\-]*" placeholder="studio-lumiere"><small>Lettres minuscules, chiffres et tirets. Rempli automatiquement.</small></label>';
    echo '<label>Adresse de la démo<input type="url" name="demo_url" maxlength="300" value="' . od_e($m['demo_url']) . '" placeholder="https://studio.ondesdigitales.com/"><small>Laissez vide si le modèle n’a que des captures.</small></label>';
    echo '<label>Section<select name="section">';
    foreach (OD_MODEL_SECTIONS as $key => $label) echo '<option value="' . $key . '"' . ($m['section'] === $key ? ' selected' : '') . '>' . od_e($label) . '</option>';
    echo '</select></label>';
    echo '<fieldset class="a-span2"><legend>Catégories (filtres de la page) *</legend><div class="a-checks">';
    $current = explode(' ', $m['categories']);
    foreach (OD_MODEL_CATEGORIES as $key => $label) echo '<label class="a-check"><input type="checkbox" name="categories[]" value="' . $key . '"' . (in_array($key, $current, true) ? ' checked' : '') . '> ' . od_e($label) . '</label>';
    echo '</div></fieldset>';
    echo '<label>Visibilité<select name="status"><option value="publie"' . ($m['status'] === 'publie' ? ' selected' : '') . '>En ligne</option><option value="brouillon"' . ($m['status'] === 'brouillon' ? ' selected' : '') . '>Brouillon (caché)</option></select></label>';
    echo '</div></section>';
    echo '<section class="a-card"><h2>Texte de la carte</h2><div class="a-form-grid">';
    echo '<label>Famille<input name="family" maxlength="80" value="' . od_e($m['family']) . '" placeholder="Artisan"></label>';
    echo '<label>Secteur<input name="sector" maxlength="120" value="' . od_e($m['sector']) . '" placeholder="Photographe"></label>';
    echo '<label>Étiquette<input name="badge" maxlength="80" value="' . od_e($m['badge']) . '" list="badges"><datalist id="badges"><option value="Démonstration"><option value="Démonstration premium"><option value="Démonstration immersive"></datalist></label>';
    echo '<label class="a-span2">Description *<textarea name="description" rows="3" maxlength="600" required>' . od_e($m['description']) . '</textarea><small>Deux phrases : ce que le site permet au visiteur de faire.</small></label>';
    echo '<label>Positionnement<input name="positioning" maxlength="200" value="' . od_e($m['positioning']) . '" placeholder="Élégant, lumineux"></label>';
    echo '<label>Idéal pour<input name="ideal_for" maxlength="200" value="' . od_e($m['ideal_for']) . '" placeholder="Photographe, vidéaste"></label>';
    echo '<label>Force<input name="strength" maxlength="200" value="' . od_e($m['strength']) . '" placeholder="Galerie et réservation"></label>';
    echo '<label>Mots-clés (séparés par des virgules)<input name="tags" maxlength="400" value="' . od_e(implode(', ', $m['tags'])) . '" placeholder="Galerie, Réservation, Responsive"></label>';
    echo '<label class="a-span2">Description pour Google (facultatif)<input name="seo_description" maxlength="400" value="' . od_e($m['seo_description']) . '"><small>Sinon, la description de la carte est utilisée.</small></label>';
    echo '</div></section>';
    echo '<section class="a-card"><h2>Images</h2><p class="a-muted">Jusqu’à 4 captures (JPG, PNG ou WebP). La première est l’image principale. Elles sont converties automatiquement en WebP optimisé.</p>';
    if ($m['images']) {
        echo '<ul class="a-images">';
        foreach ($m['images'] as $index => $image) {
            echo '<li><img src="../' . od_e($image['src']) . '" alt="" width="160" height="120" loading="lazy"><div class="a-form-grid">';
            echo '<label>Libellé<input name="img_label[' . $index . ']" maxlength="60" value="' . od_e($image['label'] ?? '') . '"></label>';
            echo '<label>Texte alternatif<input name="img_alt[' . $index . ']" maxlength="160" value="' . od_e($image['alt'] ?? '') . '"></label>';
            echo '<label>Ordre<input type="number" name="img_order[' . $index . ']" value="' . $index . '" min="0" max="99"></label>';
            echo '<label class="a-check"><input type="checkbox" name="img_remove[' . $index . ']" value="1"> Retirer cette image</label></div></li>';
        }
        echo '</ul>';
    }
    $free = OD_MAX_MODEL_IMAGES - count($m['images']);
    if ($free > 0) {
        echo '<div class="a-uploads">';
        for ($i = 0; $i < $free; $i++) {
            echo '<div class="a-upload"><label>Nouvelle image ' . ($i + 1) . '<input type="file" name="new_img[' . $i . ']" accept="image/jpeg,image/png,image/webp"></label>';
            echo '<label>Libellé<input name="new_label[' . $i . ']" maxlength="60" placeholder="' . ($i === 0 && !$m['images'] ? 'ex. Accueil' : 'ex. Réservation, Galerie…') . '"></label>';
            echo '<label>Texte alternatif<input name="new_alt[' . $i . ']" maxlength="160" placeholder="Décrit l’image (rempli automatiquement si vide)"></label></div>';
        }
        echo '</div>';
    }
    echo '</section><div class="a-sticky"><button class="a-btn a-btn-primary" type="submit">' . ($model ? 'Enregistrer les modifications' : 'Ajouter le modèle') . '</button><a class="a-btn a-btn-ghost" href="?p=modeles">Annuler</a></div></form>';
    if ($model) echo '<form method="post" class="a-danger">' . a_csrf() . '<button class="a-btn a-btn-small a-btn-danger" name="action" value="supprimer" data-confirm="Supprimer définitivement ce modèle ? Il disparaîtra de la page Modèles.">Supprimer ce modèle</button></form>';
    a_end();

// ============================================================ Réglages
case 'reglages':
    if ($method === 'POST') {
        $section = (string)($_POST['section'] ?? '');
        try {
            if ($section === 'emails') {
                foreach (['mail_from' => 'Adresse d’envoi', 'notify_email' => 'Adresse de notification'] as $key => $label) {
                    $value = strtolower(a_post($key, 254));
                    if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException($label . ' invalide.');
                    od_set_setting($key, $value ?: null);
                }
                od_set_setting('smtp_host', a_post('smtp_host', 120) ?: null);
                $port = (int)($_POST['smtp_port'] ?? 465);
                od_set_setting('smtp_port', (string)(in_array($port, [465, 587], true) ? $port : 465));
                od_set_setting('smtp_user', a_post('smtp_user', 254) ?: null);
                $pass = (string)($_POST['smtp_pass'] ?? '');
                if (!empty($_POST['smtp_pass_clear'])) od_set_secret('smtp_pass', '');
                elseif ($pass !== '') od_set_secret('smtp_pass', mb_substr($pass, 0, 300));
                a_flash('success', 'Réglages email enregistrés.');
            } elseif ($section === 'email-test') {
                $ok = od_mail(od_notify_email(), 'Test d’envoi — Admin Ondes Digitales', "Ceci est un email de test envoyé depuis votre espace admin.\n\nSi vous le lisez, les notifications de demandes et de paiements fonctionnent.\n" . od_signature());
                a_flash($ok ? 'success' : 'error', $ok ? 'Email de test envoyé à ' . od_notify_email() . ' : vérifiez votre boîte (et les indésirables).' : 'L’envoi a échoué : vérifiez le serveur, le port, l’identifiant et le mot de passe. Détail dans l’activité du tableau de bord.');
            } elseif ($section === 'stripe') {
                $key = trim((string)($_POST['stripe_secret'] ?? ''));
                if (!empty($_POST['stripe_clear'])) {
                    od_set_secret('stripe_secret', '');
                    od_set_secret('stripe_webhook', '');
                    od_set_setting('stripe_webhook_id', null);
                    od_set_setting('stripe_webhook_mode', null);
                    a_flash('success', 'Clés Stripe effacées : le paiement en ligne est désactivé.');
                } else {
                    $hook = trim((string)($_POST['stripe_webhook'] ?? ''));
                    if ($hook !== '' && !preg_match('/^whsec_[A-Za-z0-9]{10,}$/', $hook)) throw new InvalidArgumentException('Le secret de webhook commence par whsec_.');
                    if ($key !== '') {
                        if (!preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', $key)) throw new InvalidArgumentException('La clé doit commencer par sk_live_ (ou sk_test_ pour essayer).');
                        $previous = od_stripe_key();
                        od_set_secret('stripe_secret', $key);
                        try {
                            od_stripe_request('GET', '/v1/checkout/sessions', ['limit' => 1]);
                        } catch (Throwable $e) {
                            od_set_secret('stripe_secret', $previous);
                            throw new InvalidArgumentException('Clé refusée par Stripe, rien n’a été changé. ' . mb_substr($e->getMessage(), 0, 200));
                        }
                        $modeLabel = od_stripe_test_mode() ? 'mode test' : 'mode réel';
                        if ($hook === '' && !od_stripe_webhook_ok()) {
                            // Première clé, ou passage test ↔ réel : la confirmation automatique est (re)créée dans le bon mode.
                            try {
                                od_stripe_create_webhook();
                                a_flash('success', 'Clé Stripe enregistrée et vérifiée (' . $modeLabel . '). Confirmation automatique des paiements activée.');
                            } catch (Throwable $e) {
                                od_set_secret('stripe_webhook', '');
                                od_set_setting('stripe_webhook_mode', null);
                                a_flash('error', 'Clé Stripe enregistrée (' . $modeLabel . '), mais la confirmation automatique n’a pas pu être activée : cliquez sur « Activer la confirmation automatique ». ' . mb_substr($e->getMessage(), 0, 200));
                            }
                        } else {
                            a_flash('success', 'Clé Stripe enregistrée et vérifiée (' . $modeLabel . ').');
                        }
                    }
                    if ($hook !== '') {
                        od_set_secret('stripe_webhook', $hook);
                        od_set_setting('stripe_webhook_id', null);
                        od_set_setting('stripe_webhook_mode', od_stripe_ready() ? od_stripe_mode() : null);
                        a_flash('success', 'Secret de webhook enregistré.');
                    }
                }
            } elseif ($section === 'stripe-webhook') {
                if (!od_stripe_ready()) throw new InvalidArgumentException('Enregistrez d’abord la clé secrète Stripe.');
                od_stripe_create_webhook();
                a_flash('success', 'Confirmation automatique activée : Stripe préviendra le site à chaque paiement.');
            } elseif ($section === 'parcours') {
                od_set_setting('reponse_delai', a_post('reponse_delai', 80) ?: null);
                a_flash('success', 'Réglage enregistré.');
            }
        } catch (InvalidArgumentException $e) {
            a_flash('error', $e->getMessage());
        } catch (Throwable $e) {
            a_flash('error', mb_substr($e->getMessage(), 0, 300));
        }
        a_go('p=reglages');
    }
    $stripeKey = od_stripe_key();
    a_start('Réglages', 'reglages');
    echo '<h1>Réglages</h1>';
    echo '<section class="a-card" id="emails"><h2>Emails</h2><p class="a-muted">Le site vous prévient à chaque demande et envoie un accusé de réception au client. Pour une bonne délivrabilité, utilisez la boîte mail de votre domaine (Hostinger : serveur smtp.hostinger.com, port 465).</p>';
    echo '<form method="post" class="a-form a-form-grid">' . a_csrf() . '<input type="hidden" name="section" value="emails">';
    echo '<label>Adresse d’envoi<input type="email" name="mail_from" value="' . od_e(od_mail_from()) . '"></label>';
    echo '<label>Recevoir les notifications sur<input type="email" name="notify_email" value="' . od_e(od_notify_email()) . '"></label>';
    echo '<label>Serveur SMTP<input name="smtp_host" value="' . od_e(od_setting('smtp_host', 'smtp.hostinger.com')) . '"></label>';
    echo '<label>Port<select name="smtp_port"><option value="465"' . (od_setting('smtp_port', '465') === '465' ? ' selected' : '') . '>465 (SSL)</option><option value="587"' . (od_setting('smtp_port') === '587' ? ' selected' : '') . '>587 (STARTTLS)</option></select></label>';
    echo '<label>Identifiant<input name="smtp_user" value="' . od_e(od_setting('smtp_user', od_mail_from())) . '" autocomplete="off"></label>';
    echo '<label>Mot de passe de la boîte mail<input type="password" name="smtp_pass" autocomplete="new-password" placeholder="' . (od_secret('smtp_pass') !== '' ? '•••••••• (enregistré — laisser vide pour garder)' : 'Mot de passe de ' . od_e(od_mail_from())) . '"></label>';
    if (od_secret('smtp_pass') !== '') echo '<label class="a-check a-span2"><input type="checkbox" name="smtp_pass_clear" value="1"> Effacer le mot de passe enregistré</label>';
    echo '<div class="a-span2"><button class="a-btn a-btn-primary">Enregistrer</button></div></form>';
    echo '<form method="post" class="a-inline">' . a_csrf() . '<input type="hidden" name="section" value="email-test"><button class="a-btn">Envoyer un email de test</button><span class="a-muted">' . (od_smtp_configured() ? 'Envoi par SMTP' : 'Envoi par la messagerie de l’hébergement (SMTP non configuré)') . '</span></form></section>';

    echo '<section class="a-card" id="stripe"><h2>Paiement en ligne (Stripe → Qonto)</h2>';
    echo '<ol class="a-steps"><li>Créez votre compte sur <strong>stripe.com</strong> et ajoutez votre IBAN Qonto comme compte de versement.</li><li>Dans Stripe : <em>Développeurs → Clés API</em>, copiez la <strong>clé secrète</strong> (sk_live_…) et collez-la ci-dessous. Pour essayer sans argent réel, utilisez d’abord la clé de test (sk_test_…).</li><li>Cliquez sur « Enregistrer » : la clé est vérifiée et la confirmation automatique des paiements s’active toute seule (elle se refait quand vous passez de la clé de test à la vraie clé).</li></ol>';
    echo '<p>État : ' . (od_stripe_ready() ? '<span class="a-badge a-badge-paye">Clé enregistrée — ' . (od_stripe_test_mode() ? 'mode test' : 'mode réel') . '</span> <code>' . od_e(substr($stripeKey, 0, 8) . '…' . substr($stripeKey, -4)) . '</code>' : '<span class="a-badge a-badge-en_attente">Non configuré</span>');
    echo ' · Confirmation automatique : ' . (od_stripe_webhook_ok() ? '<span class="a-badge a-badge-paye">active</span>' : (od_secret('stripe_webhook') !== '' ? '<span class="a-badge a-badge-en_attente">à recréer pour le ' . (od_stripe_test_mode() ? 'mode test' : 'mode réel') . '</span>' : '<span class="a-badge a-badge-en_attente">inactive</span>')) . '</p>';
    echo '<form method="post" class="a-form a-form-grid">' . a_csrf() . '<input type="hidden" name="section" value="stripe">';
    echo '<label class="a-span2">Clé secrète Stripe<input type="password" name="stripe_secret" autocomplete="off" placeholder="' . (od_stripe_ready() ? 'Enregistrée — laisser vide pour garder' : 'sk_live_…') . '"></label>';
    echo '<details class="a-span2"><summary>Saisir le secret de webhook à la main (option avancée)</summary><label>Secret de signature<input type="password" name="stripe_webhook" autocomplete="off" placeholder="whsec_…"></label><p class="a-muted">Adresse à déclarer dans Stripe : <code>' . od_e(od_site_url() . '/api/stripe-webhook.php') . '</code> — événements : ' . od_e(implode(', ', OD_STRIPE_EVENTS)) . '.</p></details>';
    if (od_stripe_ready()) echo '<label class="a-check a-span2"><input type="checkbox" name="stripe_clear" value="1"> Effacer les clés Stripe (désactive le paiement en ligne)</label>';
    echo '<div class="a-span2"><button class="a-btn a-btn-primary">Enregistrer</button></div></form>';
    if (od_stripe_ready()) echo '<form method="post">' . a_csrf() . '<input type="hidden" name="section" value="stripe-webhook"><button class="a-btn">' . (od_stripe_webhook_ok() ? 'Recréer la confirmation automatique' : 'Activer la confirmation automatique') . '</button></form>';
    echo '</section>';

    echo '<section class="a-card" id="parcours"><h2>Parcours client</h2><form method="post" class="a-form">' . a_csrf() . '<input type="hidden" name="section" value="parcours">';
    echo '<label>Délai de réponse annoncé dans l’accusé de réception<input name="reponse_delai" maxlength="80" value="' . od_e(od_setting('reponse_delai')) . '" placeholder="sous 48 h ouvrées"><small>Exemple d’email : « Je reviens vers vous <em>sous 48 h ouvrées</em> pour en parler. » Laissez vide pour « rapidement ».</small></label>';
    echo '<button class="a-btn a-btn-primary">Enregistrer</button></form></section>';
    a_end();

// ============================================================ Compte
case 'compte':
    if ($method === 'POST') {
        $current = (string)($_POST['current'] ?? '');
        if (!password_verify($current, $admin['password_hash'])) {
            a_flash('error', 'Mot de passe actuel incorrect.');
        } else {
            $email = strtolower(a_post('email', 254));
            $password = (string)($_POST['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                a_flash('error', 'Adresse email invalide.');
            } elseif ($password !== '' && ($error = a_password_ok($password, (string)($_POST['password2'] ?? '')))) {
                a_flash('error', $error);
            } else {
                od_q('UPDATE od_admins SET email = ? WHERE id = ?', [$email, $admin['id']]);
                if ($password !== '') {
                    od_q('UPDATE od_admins SET password_hash = ?, must_change_password = 0 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
                    session_regenerate_id(true);
                }
                od_event('admin', 'Compte administrateur modifié');
                a_flash('success', 'Compte mis à jour.');
            }
        }
        a_go('p=compte');
    }
    a_start('Mon compte', 'compte');
    echo '<h1>Mon compte</h1><section class="a-card"><form method="post" class="a-form">' . a_csrf();
    echo '<label>Email de connexion<input type="email" name="email" required value="' . od_e($admin['email']) . '" autocomplete="username"></label>';
    echo '<label>Nouveau mot de passe (laisser vide pour garder l’actuel)<input type="password" name="password" minlength="12" autocomplete="new-password"></label>';
    echo '<label>Confirmer le nouveau mot de passe<input type="password" name="password2" minlength="12" autocomplete="new-password"></label>';
    echo '<label>Mot de passe actuel *<input type="password" name="current" required autocomplete="current-password"></label>';
    echo '<button class="a-btn a-btn-primary">Enregistrer</button></form><p class="a-muted">Dernière connexion : ' . od_e(od_date($admin['last_login_at'])) . '</p></section>';
    a_end();
}
