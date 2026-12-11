<?php
declare(strict_types=1);

// Création et mise à jour des tables. Appelé automatiquement à la connexion.
function od_migrate(PDO $pdo): void {
    try {
        $version = (int)$pdo->query("SELECT value FROM od_settings WHERE name = 'schema_version'")->fetchColumn();
    } catch (PDOException $e) {
        $version = 0;
    }
    if ($version >= OD_SCHEMA_VERSION) return;

    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $tables = [
        "CREATE TABLE IF NOT EXISTS od_settings (
            name VARCHAR(64) NOT NULL PRIMARY KEY,
            value MEDIUMTEXT NULL,
            updated_at DATETIME NULL
        ) $options",
        "CREATE TABLE IF NOT EXISTS od_admins (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(254) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL,
            last_login_at DATETIME NULL,
            reset_hash CHAR(64) NULL,
            reset_expires INT UNSIGNED NULL,
            must_change_password TINYINT(1) NOT NULL DEFAULT 0
        ) $options",
        "CREATE TABLE IF NOT EXISTS od_rate (
            k CHAR(64) NOT NULL PRIMARY KEY,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            reset_at INT UNSIGNED NOT NULL,
            KEY reset_at (reset_at)
        ) $options",
        "CREATE TABLE IF NOT EXISTS od_requests (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ref VARCHAR(20) NULL UNIQUE,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'nouvelle',
            name VARCHAR(160) NOT NULL,
            email VARCHAR(254) NOT NULL,
            phone VARCHAR(40) NOT NULL DEFAULT '',
            website VARCHAR(500) NOT NULL DEFAULT '',
            service VARCHAR(100) NOT NULL DEFAULT '',
            budget VARCHAR(100) NOT NULL DEFAULT '',
            stage VARCHAR(100) NOT NULL DEFAULT '',
            timeline VARCHAR(100) NOT NULL DEFAULT '',
            maintenance VARCHAR(20) NOT NULL DEFAULT '',
            origin VARCHAR(700) NOT NULL DEFAULT '',
            summary TEXT NULL,
            message TEXT NULL,
            notes MEDIUMTEXT NULL,
            fingerprint CHAR(64) NULL,
            mail_admin_ok TINYINT(1) NOT NULL DEFAULT 0,
            mail_client_ok TINYINT(1) NOT NULL DEFAULT 0,
            KEY status (status),
            KEY created_at (created_at),
            KEY fingerprint (fingerprint)
        ) $options",
        "CREATE TABLE IF NOT EXISTS od_models (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(80) NOT NULL UNIQUE,
            section VARCHAR(20) NOT NULL DEFAULT 'outils',
            position INT NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'publie',
            name VARCHAR(120) NOT NULL,
            categories VARCHAR(120) NOT NULL DEFAULT '',
            family VARCHAR(80) NOT NULL DEFAULT '',
            sector VARCHAR(120) NOT NULL DEFAULT '',
            badge VARCHAR(80) NOT NULL DEFAULT 'Démonstration',
            description TEXT NULL,
            positioning VARCHAR(200) NOT NULL DEFAULT '',
            ideal_for VARCHAR(200) NOT NULL DEFAULT '',
            strength VARCHAR(200) NOT NULL DEFAULT '',
            tags TEXT NULL,
            demo_url VARCHAR(300) NOT NULL DEFAULT '',
            seo_description VARCHAR(400) NOT NULL DEFAULT '',
            images MEDIUMTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY section_position (section, position)
        ) $options",
        "CREATE TABLE IF NOT EXISTS od_payments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(64) NOT NULL UNIQUE,
            request_id INT UNSIGNED NULL,
            kind VARCHAR(20) NOT NULL DEFAULT 'acompte',
            label VARCHAR(200) NOT NULL,
            amount_cents INT UNSIGNED NOT NULL,
            client_name VARCHAR(160) NOT NULL,
            client_email VARCHAR(254) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'en_attente',
            stripe_session_id VARCHAR(255) NULL,
            stripe_payment_intent VARCHAR(255) NULL,
            livemode TINYINT(1) NULL,
            cgv_accepted_at DATETIME NULL,
            paid_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY request_id (request_id),
            KEY status (status)
        ) $options",
        "CREATE TABLE IF NOT EXISTS od_stripe_events (
            id VARCHAR(255) NOT NULL PRIMARY KEY,
            type VARCHAR(80) NOT NULL,
            received_at DATETIME NOT NULL
        ) $options",
        "CREATE TABLE IF NOT EXISTS od_events (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME NOT NULL,
            type VARCHAR(40) NOT NULL,
            message VARCHAR(500) NOT NULL,
            ref VARCHAR(60) NULL,
            KEY created_at (created_at)
        ) $options",
    ];
    foreach ($tables as $sql) $pdo->exec($sql);
    // Version 2 : mot de passe provisoire à remplacer à la première connexion.
    if (!$pdo->query("SHOW COLUMNS FROM od_admins LIKE 'must_change_password'")->fetch()) {
        $pdo->exec('ALTER TABLE od_admins ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0');
    }
    $stmt = $pdo->prepare("INSERT INTO od_settings (name, value, updated_at) VALUES ('schema_version', ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)");
    $stmt->execute([(string)OD_SCHEMA_VERSION, date('Y-m-d H:i:s')]);
}
