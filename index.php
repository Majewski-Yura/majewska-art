<?php
// Hostfly serves this entry point before index.html. The JSON catalogue and
// default homepage metadata stay in the static page, including for local use.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, max-age=0, must-revalidate');
header('X-LiteSpeed-Cache-Control: no-cache');

// Trust the web server's GeoIP environment when available. Never accept a country
// or client IP from user-controlled HTTP headers or URL parameters.
function rubFirst($server) {
    foreach (['GEOIP_COUNTRY_CODE', 'GEOIP2_COUNTRY_CODE'] as $key) {
        $country = strtoupper($server[$key] ?? '');
        if ($country === 'RU') return true;
        if ($country === 'BY') return false;
    }
    $address = $server['REMOTE_ADDR'] ?? '';
    if (!filter_var($address, FILTER_VALIDATE_IP)) return false;
    $ip = inet_pton($address);
    if (strlen($ip) === 4) $ip = inet_pton('::ffff:' . $address);

    // Ordered pairs of 16-byte network-order endpoints, inclusive. Search in
    // place so the browser never downloads the table and no visitor IP is sent out.
    $file = __DIR__ . '/media/russia-9c0bb9588fc4242c2467.bin';
    if (!is_readable($file)) return false;
    $fp = fopen($file, 'rb');
    if (!$fp) return false;
    try {
        $lo = 0;
        $hi = intdiv(filesize($file), 32) - 1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if (fseek($fp, $mid * 32) !== 0) break;
            $pair = fread($fp, 32);
            if (strlen($pair) !== 32) break;
            if (strcmp($ip, substr($pair, 0, 16)) < 0) $hi = $mid - 1;
            elseif (strcmp($ip, substr($pair, 16)) > 0) $lo = $mid + 1;
            else return true;
        }
        return false;
    } finally {
        fclose($fp);
    }
}

function russianPrices($html) {
    $html = str_replace('<html lang="ru">', '<html lang="ru" data-rub-first>', $html);
    // Keep the no-script catalogue and its Telegram order links consistent too.
    $html = preg_replace('~([0-9.,]+ BYN) (≈ [0-9 ]+ ₽)</p></figcaption>~u',
        '$2 · $1</p></figcaption>', $html);
    return preg_replace('~%20([0-9.,]+%20BYN)%20(%E2%89%88%20(?:[0-9]|%C2%A0)+%E2%82%BD)%29~',
        '%20$2%20%C2%B7%20$1%29', $html);
}

function esc($s) {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Reuse the catalogue's images, regional prices and order links without JavaScript.
function catalogueView($html, $works, $heading, $multiple, $introText = '') {
    $main = strpos($html, '<main class="static wrap"');
    if ($main === false) return $html;
    $start = strpos($html, '<h1>', $main);
    if ($start === false) return $html;
    $end = strpos($html, '<section id="about">', $start);
    if ($end === false) return $html;
    $section = substr($html, $start, $end - $start);
    preg_match_all('~<figure class="work">.*?</figure>~s', $section, $matches);
    $cards = [];
    foreach ($matches[0] as $card) {
        if (preg_match('~href="\?art=([a-z0-9-]+)"~', $card, $match)) $cards[$match[1]] = $card;
    }
    $content = '<section id="works"><h1>' . esc($heading) . '</h1>';
    if ($introText !== '') $content .= '<p>' . esc($introText) . '</p>';
    foreach ($works as $work) {
        $slug = $work['slug'];
        if (!isset($cards[$slug])) return $html;
        $status = $work['status'] === 'in' ? 'В наличии' : 'Повтор на заказ';
        $intro = '<p>' . esc($work['story'] ?? '') . '</p><strong>' . $status . '</strong>';
        $card = $cards[$slug];
        if ($multiple) {
            $content .= str_replace(['<h3>', '</h3>'], ['<h2>', '</h2>' . $intro], $card);
        } else {
            $content .= $intro . preg_replace('~<h3>.*?</h3>~s', '', $card);
        }
    }
    $content .= '<p>Доставка по Беларуси и России.</p><a class="link" href="/#works">Все картины</a></section>';
    return substr_replace($html, $content, $start, $end - $start);
}

function sitePage($html, $slug, $collection, $galleryKey) {
    $shared = $slug === '' && is_string($collection) && $collection !== '' && strlen($collection) <= 2000;
    $curated = $slug === '' && $collection === '' && is_string($galleryKey) && preg_match('/^[a-z0-9-]+$/D', $galleryKey);
    if (!$shared && !$curated && (!is_string($slug) || !preg_match('/^[a-z0-9-]+$/D', $slug))) return $html;
    if (!preg_match('~<script type="application/json" id="site-data">(.*?)</script>~s', $html, $match)) return $html;
    $catalogue = json_decode($match[1], true);
    $bySlug = array_column($catalogue['works'] ?? [], null, 'slug');
    $gallery = $curated ? ($catalogue['galleries'][$galleryKey] ?? null) : null;
    if ($curated && !$gallery) return $html;
    $keys = $curated ? $gallery['slugs'] : ($shared ? explode(',', $collection) : [$slug]);
    $works = [];
    foreach ($keys as $key) {
        if (isset($bySlug[$key]) && preg_match('/^[a-z0-9-]+$/D', $key)) $works[$key] = $bySlug[$key];
    }
    if (!$works) return $html;
    $work = reset($works);
    $path = $work['shareImage'] ?? '';
    if (!preg_match('~^media/share-[a-f0-9]{20}\.jpg$~D', $path)) return $html;
    $home = 'https://majewska-art.by/';
    $image = $home . $path;
    $artist = $catalogue['brand'];
    $name = $work['title'];
    $story = $work['story'] ?? '';
    $alt = '«' . $name . '». ' . $story;
    $hasPrice = false;
    if ($curated) {
        $url = $home . '?gallery=' . $galleryKey;
        $title = $gallery['title'] . ' — ' . $artist;
        $description = $gallery['description'];
    } elseif ($shared) {
        $url = $home . '?collection=' . implode(',', array_keys($works));
        $title = 'Подборка картин Ангелины Маевской';
        $titles = array_slice(array_column($works, 'title'), 0, 3);
        $description = '«' . implode('», «', $titles) . '»' . (count($works) > 3 ? ' и другие работы' : '')
            . '. Посмотрите картины в интерьере или примерьте на своей стене.';
        $html = str_replace('<meta name="robots" content="index,follow,max-image-preview:large">',
            '<meta name="robots" content="noindex,follow">', $html);
    } else {
        $url = $home . '?art=' . $slug;
        $size = $work['shape'] === 'round' ? 'Ø ' . $work['w'] : $work['w'] . ' × ' . $work['h'];
        $title = 'Картина «' . $name . '» · ' . $size . ' см — ' . $artist;
        $available = $work['status'] === 'in';
        $hasPrice = $available && is_numeric($work['price'] ?? null) && $work['price'] > 0;
        $description = '«' . $name . '», ' . $size . ' см. ' . $story . ' '
            . ($available ? 'В наличии' : 'Повтор на заказ')
            . ($hasPrice ? ' за ' . $work['price'] . ' BYN' : '') . '.';
    }
    $meta = [
        'description' => $description,
        'og:title' => $shared || $curated ? $title : $name,
        'og:site_name' => $artist,
        'og:description' => $description,
        'og:type' => $hasPrice ? 'product' : 'website',
        'og:url' => $url,
        'og:image' => $image,
        'og:image:secure_url' => $image,
        'og:image:type' => 'image/jpeg',
        'og:image:width' => '1200',
        'og:image:height' => '630',
        'og:image:alt' => $alt,
        'twitter:card' => 'summary_large_image',
        'twitter:title' => $shared || $curated ? $title : $name,
        'twitter:description' => $description,
        'twitter:image' => $image,
        'twitter:image:alt' => $alt,
    ];
    if ($hasPrice) {
        $meta['product:price:amount'] = (float)$work['price'];
        $meta['product:price:currency'] = 'BYN';
        $meta['product:availability'] = 'in stock';
    }
    $head = '<title>' . esc($title) . "</title>\n";
    $head .= '<link rel="canonical" href="' . ($shared ? $home : $url) . '">' . "\n";
    foreach ($meta as $key => $value) {
        $attribute = strpos($key, 'og:') === 0 || strpos($key, 'product:') === 0 ? 'property' : 'name';
        $head .= '<meta ' . $attribute . '="' . $key . '" content="' . esc($value) . '">' . "\n";
    }
    if ($curated) {
        $items = [];
        foreach ($works as $item) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1,
                'name' => $item['title'], 'url' => $home . '?art=' . $item['slug']];
        }
        $schema = [
            '@context' => 'https://schema.org', '@type' => 'CollectionPage',
            'url' => $url, 'name' => $gallery['title'], 'description' => $description,
            'inLanguage' => 'ru', 'isPartOf' => ['@id' => $home . '#website'],
            'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($items), 'itemListElement' => $items]
        ];
    } elseif (!$shared) {
        $art = [
            '@context' => 'https://schema.org', '@type' => 'VisualArtwork',
            '@id' => $url . '#artwork', 'mainEntityOfPage' => $url,
            'name' => $name, 'url' => $url, 'image' => $home . $work['img'],
            'description' => $description, 'artform' => 'Живопись',
            'artworkSurface' => 'Холст',
            'width' => ['@type' => 'QuantitativeValue', 'value' => (float)$work['w'], 'unitCode' => 'CMT'],
            'height' => ['@type' => 'QuantitativeValue', 'value' => (float)$work['h'], 'unitCode' => 'CMT'],
            'creator' => ['@type' => 'Person', '@id' => $home . '#artist', 'name' => $artist, 'url' => $home]
        ];
        if (strpos($work['material'] ?? '', 'акрил') !== false) $art['artMedium'] = 'Акрил';
        if ($hasPrice) {
            // One physical artwork with one offer. RUB on the page is only an estimate.
            $art['@type'] = ['Product', 'VisualArtwork'];
            $art['category'] = $catalogue['productCategory'];
            $art['material'] = $work['material'];
            $art['offers'] = [
                '@type' => 'Offer', 'url' => $url, 'price' => (float)$work['price'],
                'priceCurrency' => 'BYN', 'availability' => 'https://schema.org/InStock'
            ];
        }
        $schema = $art;
    }
    if (!$shared) {
        $head .= '<script type="application/ld+json">' . json_encode($schema,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
    }
    $start = strpos($html, '<!-- social:start -->');
    $end = strpos($html, '<!-- social:end -->');
    if ($start === false || $end === false || $end < $start) return $html;
    $html = substr($html, 0, $start) . $head . "\n" . substr($html, $end + strlen('<!-- social:end -->'));
    return catalogueView($html, $works, $gallery['title'] ?? ($shared ? $title : $name),
        $shared || $curated, $gallery['description'] ?? '');
}

$html = file_get_contents(__DIR__ . '/index.html');
if (rubFirst($_SERVER)) $html = russianPrices($html);
// Give the portrait link a separate social preview without changing the SEO canonical.
if (!isset($_GET['art']) && ($_GET['share'] ?? '') === 'angelina') {
    $html = str_replace(
        '<meta property="og:url" content="https://majewska-art.by/">',
        '<meta property="og:url" content="https://majewska-art.by/?share=angelina">',
        $html
    );
}
echo sitePage($html, $_GET['art'] ?? '', $_GET['collection'] ?? '', $_GET['gallery'] ?? '');
