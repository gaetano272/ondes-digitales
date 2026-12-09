<?php
// Modèle de configuration. Le vrai fichier s'appelle config.php, il reste
// sur le serveur et n'est jamais envoyé sur GitHub (voir .gitignore).
// Les mots de passe SMTP et les clés Stripe ne sont PAS ici : ils se
// saisissent dans l'espace admin (Réglages) et sont stockés chiffrés.
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'u000000000_onde',
        'user' => 'u000000000_onde',
        'pass' => 'mot-de-passe-genere',
    ],
    // 32 octets aléatoires encodés en base64 : sert à chiffrer les réglages sensibles.
    // php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
    'app_key' => 'remplacer-par-une-cle-base64',
    // Empreinte du code d'installation à usage unique (password_hash du code).
    'setup_code_hash' => '',
    'site_url' => 'https://ondesdigitales.com',
    // Tests locaux uniquement : cookies sans HTTPS, adresse d'API Stripe simulée.
    // 'cookie_secure' => false,
    // 'stripe_api_base' => 'http://127.0.0.1:9911',
];
