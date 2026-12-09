<?php
declare(strict_types=1);

// Modèles de démonstration : stockés en base, publiés dans modeles.html
// entre les repères OD:MODELES (le reste de la page n'est jamais modifié).

const OD_MODEL_CATEGORIES = [
    'artisan' => 'Artisans',
    'commerce' => 'Restaurants & commerces',
    'sante' => 'Santé',
    'automobile' => 'Automobile',
    'service' => 'Services',
    'voyage' => 'Voyage',
];
const OD_MODEL_SECTIONS = [
    'outils' => '01 — Modèles avec leurs outils métier',
    'univers' => '02 — Univers visuels à adapter',
];
// Modèles déjà connus du simulateur (project.js) : pas besoin de transmettre leur nom.
const OD_PROJECT_JS_MODELS = ['luxury-location-v3', 'aquatherm', 'valmont', 'air-travel', 'atelier-vasseur', 'brasserie-tessier', 'maison-berthelot', 'maison-duchemin', 'cabinet-valois'];
const OD_MAX_MODEL_IMAGES = 4;

function od_models_page_path(): string {
    return OD_ROOT . '/modeles.html';
}

function od_model_decode(array $row): array {
    $row['tags'] = json_decode((string)$row['tags'], true) ?: [];
    $row['images'] = json_decode((string)$row['images'], true) ?: [];
    $row['id'] = (int)$row['id'];
    $row['position'] = (int)$row['position'];
    return $row;
}

function od_models_all(bool $publishedOnly = false): array {
    $sql = 'SELECT * FROM od_models' . ($publishedOnly ? " WHERE status = 'publie'" : '') . " ORDER BY FIELD(section, 'outils', 'univers'), position, id";
    return array_map('od_model_decode', od_q($sql)->fetchAll());
}

function od_model_get(int $id): ?array {
    $row = od_q('SELECT * FROM od_models WHERE id = ?', [$id])->fetch();
    return $row ? od_model_decode($row) : null;
}

function od_slugify(string $text): string {
    $text = mb_strtolower(trim($text));
    $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;
    if (is_string($ascii) && $ascii !== '') $text = strtolower($ascii);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return substr(trim($text, '-'), 0, 80);
}

function od_model_save(array $m, ?int $id = null): int {
    $now = od_now();
    $values = [
        $m['slug'], $m['section'], (int)$m['position'], $m['status'], $m['name'], $m['categories'], $m['family'], $m['sector'], $m['badge'],
        $m['description'], $m['positioning'], $m['ideal_for'], $m['strength'],
        json_encode(array_values($m['tags']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $m['demo_url'], $m['seo_description'],
        json_encode(array_values($m['images']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];
    if ($id) {
        od_q('UPDATE od_models SET slug=?, section=?, position=?, status=?, name=?, categories=?, family=?, sector=?, badge=?, description=?, positioning=?, ideal_for=?, strength=?, tags=?, demo_url=?, seo_description=?, images=?, updated_at=? WHERE id=?', [...$values, $now, $id]);
        return $id;
    }
    od_q('INSERT INTO od_models (slug, section, position, status, name, categories, family, sector, badge, description, positioning, ideal_for, strength, tags, demo_url, seo_description, images, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $now, $now]);
    return (int)od_db()->lastInsertId();
}

function od_model_delete(int $id): void {
    $model = od_model_get($id);
    if (!$model) return;
    od_q('DELETE FROM od_models WHERE id = ?', [$id]);
    foreach ($model['images'] as $image) od_model_image_unlink((string)($image['src'] ?? ''));
}

// Supprime seulement les images envoyées depuis l'admin (préfixe up-).
function od_model_image_unlink(string $src): void {
    if (!preg_match('#^assets/modeles/[a-z0-9-]+/up-[a-z0-9-]+\.webp$#', $src)) return;
    $path = OD_ROOT . '/' . $src;
    if (is_file($path)) @unlink($path);
}

// ------------------------------------------------------------ Images
// Convertit l'image envoyée en WebP (1600 px de large au plus) : le fichier
// d'origine n'est jamais conservé tel quel sur le serveur.
function od_model_image_store(array $file, string $slug): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new RuntimeException('Image non reçue (taille maximale du serveur dépassée ?).');
    }
    if (($file['size'] ?? 0) > 12 * 1024 * 1024) throw new RuntimeException('Image trop lourde (12 Mo maximum).');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        throw new RuntimeException('Format non pris en charge : utilisez JPG, PNG ou WebP.');
    }
    if ($info[0] < 200 || $info[1] < 150 || $info[0] * $info[1] > 40_000_000) throw new RuntimeException('Dimensions de l\'image inadaptées.');
    $source = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file['tmp_name']),
        IMAGETYPE_PNG => @imagecreatefrompng($file['tmp_name']),
        IMAGETYPE_WEBP => @imagecreatefromwebp($file['tmp_name']),
        IMAGETYPE_GIF => @imagecreatefromgif($file['tmp_name']),
    };
    if (!$source) throw new RuntimeException('Image illisible.');
    $width = imagesx($source);
    $height = imagesy($source);
    $targetW = min(1600, $width);
    $targetH = (int)round($height * $targetW / $width);
    $canvas = imagecreatetruecolor($targetW, $targetH);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetW, $targetH, $width, $height);
    $dir = OD_ROOT . '/assets/modeles/' . $slug;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Dossier d\'images impossible à créer.');
    $name = 'up-' . date('Ymd') . '-' . strtolower(bin2hex(random_bytes(4))) . '.webp';
    $ok = imagewebp($canvas, $dir . '/' . $name, 82);
    imagedestroy($canvas);
    imagedestroy($source);
    if (!$ok) throw new RuntimeException('Conversion WebP impossible.');
    return ['src' => 'assets/modeles/' . $slug . '/' . $name, 'width' => $targetW, 'height' => $targetH];
}

// ------------------------------------------------------------ Rendu HTML
function od_attr(string $value): string {
    return htmlspecialchars($value, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function od_text(string $value): string {
    return htmlspecialchars($value, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function od_model_host(string $url): string {
    $host = (string)parse_url($url, PHP_URL_HOST);
    $path = rtrim((string)parse_url($url, PHP_URL_PATH), '/');
    return $host . $path;
}

function od_model_card_html(array $m): string {
    $ext = '<svg aria-hidden="true" class="ico ico-ext" fill="none" focusable="false" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" viewBox="0 0 24 24"><path d="M7 17 17 7"/><path d="M8.5 7H17v8.5"/></svg>';
    $name = (string)$m['name'];
    $url = (string)$m['demo_url'];
    $images = array_values(array_filter($m['images'], fn($i) => !empty($i['src'])));
    $main = $images[0] ?? null;
    $h = [];
    $h[] = '<article class="models-pro-card" data-model-category="' . od_attr($m['categories']) . '">';
    $h[] = '<div class="models-pro-showcase">';
    $h[] = $url !== ''
        ? '<a aria-label="' . od_attr('Ouvrir ' . $name) . '" class="models-pro-main" href="' . od_attr($url) . '" rel="noopener noreferrer" target="_blank">'
        : '<div class="models-pro-main">';
    $h[] = '<span class="models-pro-browserbar">';
    $h[] = '<span class="models-pro-dots"><i></i><i></i><i></i></span>';
    $h[] = '<span class="models-pro-address">' . od_text($url !== '' ? od_model_host($url) : 'Aperçu') . '</span>';
    $h[] = '<span></span>';
    $h[] = '</span>';
    $h[] = '<span class="models-pro-main-image">';
    if ($main) {
        $h[] = '<img alt="' . od_attr((string)$main['alt']) . '" data-gallery-main="" loading="lazy" src="' . od_attr((string)$main['src']) . '" width="' . (int)$main['width'] . '" height="' . (int)$main['height'] . '"/>';
    }
    $h[] = '</span>';
    if ($url !== '') {
        $h[] = '<span class="models-pro-badge">Voir la démo' . $ext . '</span>';
        $h[] = '</a>';
    } else {
        $h[] = '</div>';
    }
    if (count($images) > 1) {
        $h[] = '<div aria-label="' . od_attr('Aperçus de ' . $name) . '" class="models-pro-thumbs">';
        foreach ($images as $index => $image) {
            $label = (string)($image['label'] ?? '');
            $aria = (string)($image['aria'] ?? '') ?: 'Afficher : ' . ($label ?: 'aperçu ' . ($index + 1));
            $h[] = '<button aria-label="' . od_attr($aria) . '" class="models-pro-thumb' . ($index === 0 ? ' is-active' : '') . '" data-gallery-alt="' . od_attr((string)$image['alt']) . '" data-gallery-src="' . od_attr((string)$image['src']) . '" type="button">';
            $h[] = '<img alt="' . od_attr((string)$image['alt']) . '" loading="lazy" src="' . od_attr((string)$image['src']) . '" width="' . (int)$image['width'] . '" height="' . (int)$image['height'] . '"/>';
            $h[] = '<span>' . od_text($label) . '</span>';
            $h[] = '</button>';
        }
        $h[] = '</div>';
    }
    $h[] = '</div>';
    $h[] = '<div class="models-pro-body">';
    $meta = array_filter([(string)$m['family'], (string)$m['sector'], (string)$m['badge']], fn($v) => $v !== '');
    $h[] = '<div class="models-pro-meta">' . implode('', array_map(fn($v) => '<span>' . od_text($v) . '</span>', $meta)) . '</div>';
    $h[] = '<h4>' . od_text($name) . '</h4>';
    $h[] = '<p>' . od_text((string)$m['description']) . '</p>';
    $highlights = array_filter(['Positionnement' => (string)$m['positioning'], 'Idéal pour' => (string)$m['ideal_for'], 'Force' => (string)$m['strength']], fn($v) => $v !== '');
    if ($highlights) {
        $h[] = '<div class="models-pro-highlights">';
        foreach ($highlights as $title => $value) $h[] = '<article><strong>' . $title . '</strong><span>' . od_text($value) . '</span></article>';
        $h[] = '</div>';
    }
    if ($m['tags']) $h[] = '<div class="models-pro-tags">' . implode('', array_map(fn($t) => '<span>' . od_text((string)$t) . '</span>', $m['tags'])) . '</div>';
    $h[] = '<div class="models-pro-actions-row">';
    if ($url !== '') $h[] = '<a class="models-pro-link" href="' . od_attr($url) . '" rel="noopener noreferrer" target="_blank">Voir le site' . $ext . '</a>';
    $choice = 'simulateur.html?modele=' . rawurlencode((string)$m['slug']);
    if (!in_array($m['slug'], OD_PROJECT_JS_MODELS, true)) $choice .= '&nom=' . rawurlencode($name);
    $h[] = '<a class="models-pro-choice" href="' . od_attr($choice) . '">Utiliser cette inspiration →</a>';
    $h[] = '</div>';
    $h[] = '</div>';
    $h[] = '</article>';
    return implode("\n", $h) . "\n";
}

function od_models_section_html(array $models, string $section): string {
    $html = '';
    foreach ($models as $m) if ($m['section'] === $section && $m['status'] === 'publie') $html .= od_model_card_html($m);
    return $html;
}

function od_models_itemlist(array $models): array {
    $items = [];
    $position = 0;
    foreach ($models as $m) {
        if ($m['status'] !== 'publie') continue;
        $image = $m['images'][0]['src'] ?? '';
        $item = [
            '@type' => 'WebSite',
            'name' => $m['name'],
        ];
        if ($m['demo_url'] !== '') $item['url'] = $m['demo_url'];
        $item['description'] = $m['seo_description'] !== '' ? $m['seo_description'] : $m['description'];
        if ($image !== '') $item['image'] = 'https://ondesdigitales.com/' . $image;
        $item['creator'] = ['@id' => 'https://ondesdigitales.com/#organization'];
        $item['inLanguage'] = 'fr-FR';
        $items[] = ['@type' => 'ListItem', 'position' => ++$position, 'item' => $item];
    }
    return $items;
}

// Construit la nouvelle page sans l'écrire. Renvoie [html, erreur].
function od_models_build_page(?string $current = null): array {
    $path = od_models_page_path();
    $html = $current ?? (string)@file_get_contents($path);
    if ($html === '') return [null, 'Page modeles.html introuvable.'];
    $models = od_models_all(true);
    foreach (array_keys(OD_MODEL_SECTIONS) as $section) {
        $pattern = '/(<!-- OD:MODELES:' . $section . ':DEBUT[^>]*-->\n)(.*?)(<!-- OD:MODELES:' . $section . ':FIN -->)/s';
        if (!preg_match($pattern, $html)) return [null, 'Repères OD:MODELES absents de modeles.html (section ' . $section . ').'];
        $content = od_models_section_html($models, $section);
        $html = preg_replace_callback($pattern, fn($m) => $m[1] . $content . $m[3], $html, 1);
    }
    // Données structurées : liste des modèles publiés.
    $html = preg_replace_callback('#(<script type="application/ld\+json">\n)(.*?)(\n</script>)#s', function ($match) use ($models) {
        if (!str_contains($match[2], '#catalogue')) return $match[0];
        $data = json_decode($match[2], true);
        if (!is_array($data) || !isset($data['@graph']) || !is_array($data['@graph'])) return $match[0];
        foreach ($data['@graph'] as &$node) {
            if (is_array($node) && str_ends_with((string)($node['@id'] ?? ''), '#catalogue')) {
                $node['itemListElement'] = od_models_itemlist($models);
                $node['numberOfItems'] = count($node['itemListElement']);
            }
        }
        unset($node);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $json = preg_replace_callback('/^( +)/m', fn($s) => str_repeat(' ', intdiv(strlen($s[1]), 2)), (string)$json);
        return $match[1] . $json . $match[3];
    }, $html);
    return [$html, null];
}

function od_models_page_up_to_date(): bool {
    $current = (string)@file_get_contents(od_models_page_path());
    [$html] = od_models_build_page($current);
    return $html !== null && $html === $current;
}

function od_models_publish(): array {
    $path = od_models_page_path();
    $current = (string)@file_get_contents($path);
    [$html, $error] = od_models_build_page($current);
    if ($html === null) return [false, $error];
    if ($html === $current) return [true, 'La page Modèles était déjà à jour.'];
    $backupDir = OD_PRIVATE . '/sauvegardes';
    if (!is_dir($backupDir)) @mkdir($backupDir, 0700, true);
    if (is_dir($backupDir)) {
        @file_put_contents($backupDir . '/modeles-' . date('Ymd-His') . '.html', $current);
        $old = glob($backupDir . '/modeles-*.html') ?: [];
        sort($old);
        foreach (array_slice($old, 0, max(0, count($old) - 15)) as $file) @unlink($file);
    }
    $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $html, LOCK_EX) === false || !rename($tmp, $path)) {
        @unlink($tmp);
        return [false, 'Écriture de modeles.html impossible (droits du fichier ?).'];
    }
    @chmod($path, 0644);
    od_sitemap_touch('modeles.html');
    od_event('modeles', 'Page Modèles republiée (' . count(od_models_all(true)) . ' modèles en ligne)');
    return [true, 'Page Modèles mise à jour en ligne.'];
}

function od_sitemap_touch(string $page): void {
    $path = OD_ROOT . '/sitemap.xml';
    $xml = (string)@file_get_contents($path);
    if ($xml === '') return;
    $loc = preg_quote(od_site_url() . '/' . $page, '#');
    $updated = preg_replace('#(<loc>' . $loc . '</loc><lastmod>)\d{4}-\d{2}-\d{2}(</lastmod>)#', '${1}' . date('Y-m-d') . '${2}', $xml);
    if (is_string($updated) && $updated !== $xml) @file_put_contents($path, $updated, LOCK_EX);
}

// ------------------------------------------------------------ Import initial
// Lit les cartes existantes de modeles.html pour remplir la base une seule fois.
function od_models_import_page(): int {
    if ((int)od_q('SELECT COUNT(*) FROM od_models')->fetchColumn() > 0) return 0;
    $html = (string)@file_get_contents(od_models_page_path());
    if ($html === '') return 0;
    $seo = [];
    if (preg_match('#<script type="application/ld\+json">\n(.*?)\n</script>#s', $html, $match)) {
        $data = json_decode($match[1], true);
        foreach (($data['@graph'] ?? []) as $node) {
            if (str_ends_with((string)($node['@id'] ?? ''), '#catalogue')) {
                foreach ($node['itemListElement'] ?? [] as $entry) {
                    if (!empty($entry['item']['url'])) $seo[$entry['item']['url']] = (string)($entry['item']['description'] ?? '');
                }
            }
        }
    }
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $cls = fn(string $c) => "contains(concat(' ', normalize-space(@class), ' '), ' $c ')";
    $text = fn(?DOMNode $n) => $n ? trim(preg_replace('/\s+/u', ' ', $n->textContent) ?? '') : '';
    $count = 0;
    foreach ($xp->query("//section[{$cls('models-pro-section')}]") as $sectionNode) {
        $heading = $xp->query('.//h3', $sectionNode)->item(0);
        $section = $heading && $heading->getAttribute('id') === 'section-modeles' ? 'univers' : 'outils';
        $position = 0;
        foreach ($xp->query(".//article[{$cls('models-pro-card')}]", $sectionNode) as $card) {
            $mainLink = $xp->query(".//*[{$cls('models-pro-main')}]", $card)->item(0);
            $url = $mainLink instanceof DOMElement ? $mainLink->getAttribute('href') : '';
            $name = $text($xp->query('.//h4', $card)->item(0));
            $meta = array_map($text, iterator_to_array($xp->query(".//div[{$cls('models-pro-meta')}]/span", $card)));
            $highlights = [];
            foreach ($xp->query(".//div[{$cls('models-pro-highlights')}]/article", $card) as $article) {
                $highlights[$text($xp->query('strong', $article)->item(0))] = $text($xp->query('span', $article)->item(0));
            }
            $choice = $xp->query(".//a[{$cls('models-pro-choice')}]", $card)->item(0);
            $slug = '';
            if ($choice instanceof DOMElement) {
                parse_str((string)parse_url($choice->getAttribute('href'), PHP_URL_QUERY), $query);
                $slug = (string)($query['modele'] ?? '');
            }
            $slug = $slug !== '' ? $slug : od_slugify($name);
            $images = [];
            foreach ($xp->query(".//button[{$cls('models-pro-thumb')}]", $card) as $button) {
                $img = $xp->query('img', $button)->item(0);
                $images[] = [
                    'src' => $button->getAttribute('data-gallery-src'),
                    'alt' => $button->getAttribute('data-gallery-alt'),
                    'label' => $text($xp->query('span', $button)->item(0)),
                    'aria' => $button->getAttribute('aria-label'),
                    'width' => $img instanceof DOMElement ? (int)$img->getAttribute('width') : 1200,
                    'height' => $img instanceof DOMElement ? (int)$img->getAttribute('height') : 750,
                ];
            }
            if (!$images) {
                $img = $xp->query('.//img[@data-gallery-main]', $card)->item(0);
                if ($img instanceof DOMElement) $images[] = ['src' => $img->getAttribute('src'), 'alt' => $img->getAttribute('alt'), 'label' => '', 'aria' => '', 'width' => (int)$img->getAttribute('width'), 'height' => (int)$img->getAttribute('height')];
            }
            if ($name === '' || od_q('SELECT 1 FROM od_models WHERE slug = ?', [$slug])->fetchColumn()) continue;
            od_model_save([
                'slug' => $slug, 'section' => $section, 'position' => ++$position * 10, 'status' => 'publie', 'name' => $name,
                'categories' => $card->getAttribute('data-model-category'),
                'family' => $meta[0] ?? '', 'sector' => $meta[1] ?? '', 'badge' => $meta[2] ?? '',
                'description' => $text($xp->query(".//div[{$cls('models-pro-body')}]/p", $card)->item(0)),
                'positioning' => $highlights['Positionnement'] ?? '', 'ideal_for' => $highlights['Idéal pour'] ?? '', 'strength' => $highlights['Force'] ?? '',
                'tags' => array_map($text, iterator_to_array($xp->query(".//div[{$cls('models-pro-tags')}]/span", $card))),
                'demo_url' => $url, 'seo_description' => $seo[$url] ?? '', 'images' => $images,
            ]);
            $count++;
        }
    }
    if ($count) od_event('modeles', "Import initial : $count modèles repris depuis modeles.html");
    return $count;
}
