<?php
declare(strict_types=1);

// Envoi d'emails : SMTP si configuré dans l'admin, sinon la fonction mail()
// de l'hébergement. Renvoie true seulement si le message a été accepté.

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;

function od_mail_from(): string {
    return od_setting('mail_from', 'contact@ondesdigitales.com');
}

function od_notify_email(): string {
    return od_setting('notify_email', 'contact@ondesdigitales.com');
}

function od_smtp_configured(): bool {
    return od_setting('smtp_host') !== '' && od_setting('smtp_user') !== '' && od_secret('smtp_pass') !== '';
}

function od_mail(string $to, string $subject, string $text, ?string $replyTo = null, string $replyName = ''): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    // Tests locaux : les messages sont écrits dans un journal au lieu d'être envoyés.
    if (!empty(od_config()['mail_log_only'])) {
        $dir = OD_PRIVATE . '/logs';
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $entry = "=== " . od_now() . "\nTo: $to\nReply-To: " . ($replyTo ?? '') . "\nSubject: $subject\n\n$text\n\n";
        return file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }
    try {
        $mail = new PHPMailer(true);
        if (od_smtp_configured()) {
            $mail->isSMTP();
            $mail->Host = od_setting('smtp_host');
            $mail->Port = (int)od_setting('smtp_port', '465');
            $mail->SMTPSecure = $mail->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->SMTPAuth = true;
            $mail->Username = od_setting('smtp_user');
            $mail->Password = od_secret('smtp_pass');
            $mail->Timeout = 12;
        } else {
            $mail->isMail();
        }
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
        $mail->setFrom(od_mail_from(), od_setting('mail_from_name', 'Ondes Digitales'));
        $mail->addAddress($to);
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $mail->addReplyTo($replyTo, $replyName);
        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body = $text;
        return $mail->send();
    } catch (Throwable $e) {
        od_event('email_echec', 'Email non envoyé à ' . $to . ' : ' . mb_substr($e->getMessage(), 0, 200));
        return false;
    }
}

function od_signature(): string {
    return "\n--\nGaetan Legar — Ondes Digitales\n" . od_mail_from() . "\n" . od_site_url() . "/";
}
