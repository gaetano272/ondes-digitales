<?php
declare(strict_types=1);

// Page de paiement d'un lien envoyé au client (acompte, solde…).
// Le montant vient de la base : il ne peut pas être modifié depuis le navigateur.
ini_set('display_errors', '0');
require __DIR__ . '/_prive/lib/bootstrap.php';
require __DIR__ . '/_prive/lib/payments.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$token = (string)($_GET['t'] ?? '');
$payment = null;
$notice = '';
$error = '';
$stripeReady = false;
try {
    if (od_ready()) {
        $payment = od_payment_by_token($token);
        $stripeReady = od_stripe_ready();
    }
} catch (Throwable $e) {
    error_log('Ondes Digitales paiement: ' . $e->getMessage());
    $error = 'Le service de paiement est momentanément indisponible. Réessayez dans quelques minutes ou écrivez-moi.';
}

if ($payment && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') throw new RuntimeException('origine');
        if (!in_array($payment['status'], ['en_attente'], true)) throw new RuntimeException('statut');
        if (empty($_POST['cgv'])) {
            $error = 'Merci de cocher la case d’acceptation des conditions générales de vente pour continuer.';
        } elseif (!$stripeReady) {
            $error = 'Le paiement en ligne n’est pas encore activé. Écrivez-moi : je vous propose une autre solution.';
        } elseif (!od_rate_allow('checkout|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600)) {
            $error = 'Trop de tentatives en peu de temps. Réessayez dans une heure ou écrivez-moi.';
        } else {
            $url = od_payment_checkout($payment);
            header('Location: ' . $url, true, 303);
            exit;
        }
    } catch (Throwable $e) {
        od_event('paiement_alerte', 'Ouverture du paiement impossible : ' . mb_substr($e->getMessage(), 0, 200), 'P' . $payment['id']);
        $error = 'Le paiement n’a pas pu être ouvert. Aucun montant n’a été débité. Réessayez dans quelques minutes ou écrivez-moi.';
    }
}

// Retour depuis Stripe : on vérifie l'état réel de la session auprès de Stripe.
if ($payment && ($_GET['retour'] ?? '') === 'ok' && $payment['status'] === 'en_attente' && $stripeReady) {
    $sessionId = (string)($_GET['session_id'] ?? '');
    if (preg_match('/^cs_(test|live)_[A-Za-z0-9]{10,}$/', $sessionId)) {
        try {
            $session = od_stripe_request('GET', '/v1/checkout/sessions/' . $sessionId);
            if ((string)($session['metadata']['payment_id'] ?? '') === (string)$payment['id']) {
                $payment = od_payment_apply_session($session) ?? $payment;
            }
        } catch (Throwable $e) {
            od_event('paiement_alerte', 'Vérification du retour Stripe impossible : ' . mb_substr($e->getMessage(), 0, 200), 'P' . $payment['id']);
        }
    }
    if ($payment['status'] === 'en_attente') $notice = 'Votre paiement est en cours de confirmation. Vous recevrez un email dès sa validation ; inutile de payer une seconde fois.';
}
if ($payment && ($_GET['retour'] ?? '') === 'annule' && $payment['status'] === 'en_attente') {
    $notice = 'Le paiement n’a pas été finalisé : aucun montant n’a été débité. Vous pouvez réessayer quand vous le souhaitez.';
}
if (!$payment) http_response_code($error ? 503 : 404);

$amount = $payment ? od_money((int)$payment['amount_cents']) : '';
$kindLabel = $payment ? (OD_PAYMENT_KINDS[$payment['kind']] ?? 'Paiement') : '';
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title><?= $payment ? od_e($kindLabel . ' — ' . $payment['label']) . ' | Paiement sécurisé' : 'Paiement' ?> | Ondes Digitales</title>
<meta name="theme-color" content="#111c33">
<link rel="stylesheet" href="style.css?v=20261210">
<link rel="stylesheet" href="assets/paiement.css?v=1">
<link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32.png">
<link rel="icon" href="assets/favicon.ico" sizes="any">
</head>
<body class="od-pay-page">
<header class="od-pay-header">
  <div class="od-pay-wrap od-pay-header-inner">
    <a href="index.html" class="od-pay-brand" aria-label="Ondes Digitales — Accueil"><img src="assets/logo-ondes-digitales-horizontal.webp" alt="Ondes Digitales" width="716" height="120"></a>
    <span class="od-pay-secure"><svg aria-hidden="true" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>Paiement sécurisé</span>
  </div>
</header>
<main class="od-pay-wrap od-pay-main" id="contenu">
<?php if ($payment && $stripeReady && od_stripe_test_mode()): ?>
  <p class="od-pay-test">Mode test Stripe : aucun paiement réel n’est débité (carte de test 4242 4242 4242 4242).</p>
<?php endif; ?>
<?php if (!$payment): ?>
  <section class="od-pay-card">
    <h1><?= $error ? 'Service momentanément indisponible' : 'Lien de paiement introuvable' ?></h1>
    <p><?= od_e($error ?: 'Ce lien n’existe pas ou n’est plus valable. Vérifiez qu’il a été copié en entier, ou écrivez-moi pour en recevoir un nouveau.') ?></p>
    <p><a class="button button-primary" href="mailto:contact@ondesdigitales.com">Écrire à contact@ondesdigitales.com</a></p>
  </section>
<?php elseif ($payment['status'] === 'paye'): ?>
  <section class="od-pay-card od-pay-done">
    <span class="od-pay-check" aria-hidden="true">✓</span>
    <h1>Paiement reçu, merci <?= od_e(trim(explode(' ', trim($payment['client_name']))[0] ?? '')) ?> !</h1>
    <p>Votre paiement de <strong><?= od_e($amount) ?></strong> a bien été confirmé<?= $payment['paid_at'] ? ' le ' . od_e(od_date($payment['paid_at'])) : '' ?>. Un email de confirmation vous a été envoyé.</p>
    <dl class="od-pay-lines">
      <div><dt>Objet</dt><dd><?= od_e(od_payment_title($payment)) ?></dd></div>
      <div><dt>Montant</dt><dd><?= od_e($amount) ?></dd></div>
    </dl>
    <?php if ($payment['kind'] === 'acompte'): ?>
    <p>Votre projet est lancé. Je vous recontacte pour la suite : contenus, accès et premier point d’étape.</p>
    <?php endif; ?>
    <p><a class="button button-primary" href="index.html">Retour au site</a></p>
  </section>
<?php elseif ($payment['status'] === 'en_cours'): ?>
  <section class="od-pay-card">
    <h1>Paiement en cours de traitement</h1>
    <p>Votre banque traite le paiement de <strong><?= od_e($amount) ?></strong>. Vous recevrez un email dès sa confirmation ; inutile de payer une seconde fois.</p>
  </section>
<?php elseif ($payment['status'] !== 'en_attente'): ?>
  <section class="od-pay-card">
    <h1>Ce lien n’est plus actif</h1>
    <p>Ce lien de paiement a été désactivé. Écrivez-moi si vous pensez qu’il s’agit d’une erreur.</p>
    <p><a class="button button-primary" href="mailto:contact@ondesdigitales.com">Écrire à contact@ondesdigitales.com</a></p>
  </section>
<?php else: ?>
  <section class="od-pay-card">
    <span class="od-pay-eyebrow"><?= od_e($kindLabel) ?><?= $payment['request_ref'] ? ' · ' . od_e($payment['request_ref']) : '' ?></span>
    <h1><?= od_e($payment['label']) ?></h1>
    <?php if ($notice): ?><p class="od-pay-notice" role="status"><?= od_e($notice) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="od-pay-error" role="alert"><?= od_e($error) ?></p><?php endif; ?>
    <dl class="od-pay-lines">
      <div><dt>Client</dt><dd><?= od_e($payment['client_name']) ?></dd></div>
      <div><dt>Bénéficiaire</dt><dd>Ondes Digitales — Gaetan Legar EI</dd></div>
      <div><dt>Objet</dt><dd><?= od_e(od_payment_title($payment)) ?></dd></div>
      <div class="od-pay-total"><dt>Montant à régler</dt><dd><?= od_e($amount) ?></dd></div>
    </dl>
    <p class="od-pay-vat">TVA non applicable, art. 293 B du CGI.</p>
    <?php if ($stripeReady): ?>
    <form method="post" class="od-pay-form">
      <label class="od-pay-consent"><input type="checkbox" name="cgv" value="1" required> <span>J’ai lu et j’accepte les <a href="cgv.html" target="_blank" rel="noopener">conditions générales de vente</a> et le devis correspondant.</span></label>
      <button class="button button-primary od-pay-button" type="submit">Payer <?= od_e($amount) ?> par carte</button>
    </form>
    <?php else: ?>
    <p class="od-pay-notice">Le paiement en ligne sera disponible très prochainement. En attendant, écrivez-moi à <a href="mailto:contact@ondesdigitales.com">contact@ondesdigitales.com</a> : je vous indique comment régler.</p>
    <?php endif; ?>
    <ul class="od-pay-trust">
      <li><strong>Paiement traité par Stripe.</strong> Vos coordonnées bancaires ne passent jamais par ce site.</li>
      <li><strong>Confirmation immédiate.</strong> Un email vous est envoyé dès le paiement validé.</li>
      <li><strong>Une question avant de payer ?</strong> <a href="mailto:contact@ondesdigitales.com">contact@ondesdigitales.com</a></li>
    </ul>
  </section>
<?php endif; ?>
</main>
<footer class="od-pay-footer">
  <div class="od-pay-wrap">© <?= date('Y') ?> Ondes Digitales — Gaetan Legar EI · <a href="mentions-legales.html">Mentions légales</a> · <a href="cgv.html">CGV</a> · <a href="politique-confidentialite.html">Confidentialité</a></div>
</footer>
</body>
</html>
