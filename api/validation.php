<?php
declare(strict_types=1);

function validate_request(mixed $data): array {
    if (!is_array($data) || array_is_list($data)) return [false, ['request']];
    $limits = ['name'=>160,'email'=>254,'phone'=>40,'website'=>500,'service'=>100,'budget'=>100,'stage'=>100,'timeline'=>100,'message'=>6000,'maintenance'=>20,'summary'=>12000,'origin'=>700,'companyFax'=>200];
    $errors = [];
    foreach ($limits as $key => $max) {
        if (isset($data[$key]) && (!is_string($data[$key]) || !preg_match('//u', $data[$key]) || strlen($data[$key]) > $max * 4)) { $errors[] = $key; continue; }
        if (isset($data[$key]) && (preg_match_all('/./us', $data[$key]) > $max || str_contains($data[$key], "\0"))) $errors[] = $key;
    }
    if ($errors) return [false, array_values(array_unique($errors))];
    foreach (['name','email','service','budget','message'] as $key) if (trim($data[$key] ?? '') === '') $errors[] = $key;
    if (!filter_var(trim($data['email'] ?? ''), FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', ($data['email'] ?? '') . ($data['name'] ?? ''))) $errors[] = 'email';
    if (preg_match_all('/./us', trim($data['message'] ?? '')) < 10) $errors[] = 'message';
    if (!in_array($data['service'] ?? '', ['Création de site','Refonte / amélioration','E-commerce','Fonctionnalité sur mesure','SEO / visibilité','Maintenance / correction','Identité visuelle / communication','Autre besoin'], true)) $errors[] = 'service';
    if (!in_array($data['budget'] ?? '', ['À définir ensemble','Moins de 500 €','500 à 1 000 €','1 000 à 2 500 €','2 500 à 5 000 €','5 000 à 10 000 €','Plus de 10 000 €'], true)) $errors[] = 'budget';
    $website = trim($data['website'] ?? '');
    if (($data['service'] ?? '') === 'Maintenance / correction' && $website === '') $errors[] = 'website';
    if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($website, PHP_URL_SCHEME) ?: ''), ['http','https'], true))) $errors[] = 'website';
    if (!in_array($data['maintenance'] ?? '', ['','essential','serenity','complete'], true)) $errors[] = 'maintenance';
    if (($data['maintenance'] ?? '') !== '' && ($data['service'] ?? '') !== 'Maintenance / correction') $errors[] = 'maintenance';
    if (trim($data['companyFax'] ?? '') !== '') $errors[] = 'request';
    return [!$errors, array_values(array_unique($errors))];
}

function request_body(array $data): string {
    $labels = ['name'=>'Nom / entreprise','email'=>'Email','phone'=>'Téléphone','website'=>'Site actuel','service'=>'Besoin','budget'=>'Budget','stage'=>'État du projet','timeline'=>'Délai souhaité','origin'=>'Origine'];
    $lines = ['Demande depuis Ondes Digitales', ''];
    foreach ($labels as $key => $label) $lines[] = $label . ' : ' . trim($data[$key] ?? 'Non précisé');
    $plans = ['essential'=>'Essentielle — 69 €/mois','serenity'=>'Sérénité — 149 €/mois','complete'=>'Complète — 249 €/mois'];
    if (isset($plans[$data['maintenance'] ?? ''])) $lines[] = 'Formule souhaitée : ' . $plans[$data['maintenance']];
    $lines[] = "\nRécapitulatif indicatif fourni par le visiteur (à vérifier, aucun devis ni paiement) :\n" . ($data['summary'] ?? 'Aucune simulation');
    $lines[] = "\nDescription :\n" . trim($data['message']);
    return implode("\n", $lines);
}
