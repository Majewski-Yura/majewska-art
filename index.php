<?php
// Hostfly serves this entry point before index.html. The JSON catalogue and
// default homepage metadata stay in the static page, including for local use.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, max-age=0, must-revalidate');
header('X-LiteSpeed-Cache-Control: no-cache');

// Trust the web server's GeoIP environment when available. Never accept a country
// or client IP from user-controlled HTTP headers or URL parameters.
function visitorCurrency($server) {
    foreach (['GEOIP_COUNTRY_CODE', 'GEOIP2_COUNTRY_CODE'] as $key) {
        $country = strtoupper($server[$key] ?? '');
        if ($country === 'RU') return 'RUB';
        if ($country === 'BY') return 'BYN';
        if (preg_match('/^[A-Z]{2}$/D', $country) && !in_array($country, ['XX', 'ZZ'], true)) return 'USD';
    }
    $address = $server['REMOTE_ADDR'] ?? '';
    if (!filter_var($address, FILTER_VALIDATE_IP)) return 'BYN';
    $ip = inet_pton($address);
    if (strlen($ip) === 4) $ip = inet_pton('::ffff:' . $address);

    // Ordered pairs of 16-byte network-order endpoints, inclusive, then 3-byte ISO currency. Search in
    // place so the browser never downloads the table and no visitor IP is sent out.
    $file = __DIR__ . '/media/markets-519ac41c0ba3a867e5ed.bin';
    if (!is_readable($file)) return 'BYN';
    $fp = fopen($file, 'rb');
    if (!$fp) return 'BYN';
    try {
        $lo = 0;
        $hi = intdiv(filesize($file), 35) - 1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if (fseek($fp, $mid * 35) !== 0) break;
            $pair = fread($fp, 35);
            if (strlen($pair) !== 35) break;
            if (strcmp($ip, substr($pair, 0, 16)) < 0) $hi = $mid - 1;
            elseif (strcmp($ip, substr($pair, 16, 16)) > 0) $lo = $mid + 1;
            else return substr($pair, 32, 3);
        }
        return 'BYN';
    } finally {
        fclose($fp);
    }
}

// Insert the notice before sending the HTML, including the no-JS catalogue.
const IG_MARK = '<sup class="ig-mark" aria-hidden="true">*</sup>';
const IG_NOTE = '<p class="ig-note" id="ig-note"><span class="ig-mark" aria-hidden="true">*</span> Instagram принадлежит компании Meta, признанной экстремистской организацией и запрещённой в России</p>';
const IG_DESCRIPTION = 'aria-describedby="ig-note"';

// Same fallback quote and rounding as the JS price calculator (22 December 2026).
function priceAmount($price, $currency) {
    $byn = (float)str_replace(',', '.', $price);
    if ($currency === 'USD') return (int)round($byn / 3.0367);
    if ($currency === 'RUB') return (int)(round($byn * 100 / 3.6565 / 500) * 500);
    return $byn;
}
function convertedPrice($price, $currency) {
    return number_format(priceAmount($price, $currency), 0, '', ' ') . ($currency === 'USD' ? ' USD' : ' ₽');
}

function regionalPage($html, $currency) {
    // Keep the editor source and IndexNow catalogue intact. Both versions of the
    // storefront (with and without JS) use the same regional copy.
    $start = strpos($html, '<script type="application/json" id="site-data">');
    if ($start === false) return $html;
    $template = substr($html, 0, $start);
    $source = substr($html, $start);
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
    $template = str_replace('<html lang="ru">', '<html lang="ru" data-currency="'.$currency.'">', $template);
    if ($currency === 'RUB') {
        preg_match('~id="site-data">(.*?)</script>~s', $source, $data);
        $base = json_decode($data[1], true);
        $copy = [
            'siteTitle' => $base['brand'].' | Картины в наличии и на заказ с доставкой по России',
            'heroLabel' => 'Художник · акрил на холсте',
            'aboutBody' => strtr($base['aboutBody'], ['художница из Могилёва' => 'художница', 'Отправляю картины в Минск и другие города Беларуси.' => 'Отправляю картины по России.', 'по Беларуси' => 'по России']),
            'advance' => 'Способ оплаты согласуем в переписке',
            'shipping' => 'По России в деревянном кейсе. Оплата остатка при получении',
            'paymentAnswer' => 'Для картины на заказ предоплата составляет 10% от согласованной стоимости. Остаток вы оплачиваете при получении. До заказа договоримся о способе оплаты. Если планы изменились, свяжитесь со мной как можно раньше.',
            'deliveryAnswer' => 'Подарочная упаковка и деревянный кейс входят в стоимость картины. Доставка по России оплачивается отдельно. Напишите свой город, и мы подберём перевозчика. До оформления заказа согласуем стоимость, способ оплаты и дату получения.',
            'delivery' => [
                'title' => 'Доставка по России',
                'items' => "* Доставка оплачивается отдельно\nПодберём перевозчика для вашего города\nСтоимость и срок согласуем до заказа\nСпособ оплаты обсудим в переписке"
            ],
            'legal' => "Продавец: Маевская Ангелина Василиевна\nКартины созданы и продаются самим автором\nТелефон: +375 (29) 722‑98‑30\nДоставка по России оплачивается отдельно. Итоговую сумму и способ оплаты согласуем до заказа."
        ];
        $template = strtr($template, [
            'data-ig-link' => IG_DESCRIPTION, '<!--ig-mark-->' => IG_MARK, '<!--ig-note-->' => IG_NOTE,
            $base['siteTitle'] => $copy['siteTitle'], $base['heroLabel'] => $copy['heroLabel'],
            'Картины Ангелины Маевской из Могилёва' => 'Картины Ангелины Маевской',
            'художница из Могилёва' => 'художница',
            'доставка в Минск и по Беларуси' => 'доставка по России',
            'Отправляю картины в Минск и другие города Беларуси.' => 'Отправляю картины по России.', 'по Беларуси' => 'по России',
            ltrim($base['details'][0]['items'], '* ') => ltrim($copy['delivery']['items'], '* '),
            $base['legal'] => $copy['legal']
        ]);
        $source = '<script type="application/json" id="regional-copy">' . json_encode($copy, $flags) . '</script>' . "\n" . $source;
    }
    $template = preg_replace_callback('~([0-9.,]+) BYN</p></figcaption>~u', function ($m) use ($currency) {
        return convertedPrice($m[1], $currency) . '</p></figcaption>';
    }, $template);
    $template = preg_replace_callback('~%20([0-9.,]+)%20BYN%29~', function ($m) use ($currency) {
        return '%20' . rawurlencode(convertedPrice($m[1], $currency)) . '%29';
    }, $template);
    $template = preg_replace_callback('~<script type="application/ld\+json">(.*?)</script>~s', function ($m) use ($flags, $currency) {
        $schema = json_decode($m[1], true);
        foreach ($schema['@graph'] as &$node) {
            if ($currency === 'RUB' && $node['@type'] === 'Person') unset($node['homeLocation']);
            if ($node['@type'] !== 'CollectionPage') continue;
            foreach ($node['mainEntity']['itemListElement'] as &$art) {
                if (!isset($art['offers'])) continue;
                $art['offers']['price'] = priceAmount($art['offers']['price'], $currency);
                $art['offers']['priceCurrency'] = $currency;
            }
        }
        return '<script type="application/ld+json">' . json_encode($schema, $flags) . '</script>';
    }, $template);
    return $template . $source;
}

function esc($s) {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Reuse the catalogue's images, regional prices and order links without JavaScript.
function catalogueView($html, $works, $heading, $multiple, $introText, $russian) {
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
    $content .= '<p>Доставка ' . ($russian ? 'по России' : 'по Беларуси, в том числе в Минск') . '.</p><a class="link" href="/#works">Все картины</a></section>';
    return substr_replace($html, $content, $start, $end - $start);
}

// Inline only the requested work. File hashes keep previews tied to the exact original.
function artPreview($html, $src) {
    if (!preg_match('~<script type="application/json" id="art-previews">(.*?)</script>~s', $html, $match)) return '';
    $previews = json_decode($match[1], true);
    $file = $previews[$src] ?? '';
    if (!is_string($file) || !preg_match('~^media/quick-[a-f0-9]{20}\.webp$~D', $file)) return '';
    $path = __DIR__ . '/' . $file;
    if (!is_readable($path)) return '';
    $bytes = file_get_contents($path);
    if (!$bytes) return '';
    return '<meta name="art-preview" content="data:image/webp;base64,' . base64_encode($bytes) . '">';
}

function sitePage($html, $slug, $collection, $galleryKey, $currency) {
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
            . ($hasPrice ? ($currency !== 'BYN' ? ' · ' . convertedPrice($work['price'], $currency) : ' за ' . $work['price'] . ' BYN') : '') . '.';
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
        $meta['product:price:amount'] = priceAmount($work['price'], $currency);
        $meta['product:price:currency'] = $currency;
        $meta['product:availability'] = 'in stock';
    }
    $head = '<title>' . esc($title) . "</title>\n";
    $head .= '<link rel="canonical" href="' . ($shared ? $home : $url) . '">' . "\n";
    if (!$shared && !$curated) {
        $src = !empty($work['wallImg']) ? $work['wallImg'] : $work['img'];
        $head .= '<link rel="preload" as="image" data-art-preload href="' . esc($src) . '" fetchpriority="high">' . "\n";
    }
    foreach ($meta as $key => $value) {
        $attribute = strpos($key, 'og:') === 0 || strpos($key, 'product:') === 0 ? 'property' : 'name';
        $head .= '<meta ' . $attribute . '="' . $key . '" content="' . esc($value) . '">' . "\n";
    }
    if ($curated) {
        $items = [];
        foreach ($works as $item) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1,
                'name' => $item['title'], 'url' => $home . '?art=' . $item['slug'],
                'image' => $home . $item['img'], 'item' => ['@id' => $home . '?art=' . $item['slug'] . '#artwork']];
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
                '@type' => 'Offer', 'url' => $url, 'price' => $meta['product:price:amount'],
                'priceCurrency' => $meta['product:price:currency'], 'availability' => 'https://schema.org/InStock'
            ];
        }
        $schema = $art;
    }
    if (!$shared) {
        $head .= '<script type="application/ld+json">' . json_encode($schema,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
    }
    if (!$shared && !$curated) $head .= "\n" . artPreview($html, $src);
    $start = strpos($html, '<!-- social:start -->');
    $end = strpos($html, '<!-- social:end -->');
    if ($start === false || $end === false || $end < $start) return $html;
    $html = substr($html, 0, $start) . $head . "\n" . substr($html, $end + strlen('<!-- social:end -->'));
    return catalogueView($html, $works, $gallery['title'] ?? ($shared ? $title : $name),
        $shared || $curated, $gallery['description'] ?? '', $currency === 'RUB');
}

// Article text comes from the catalogue. Only known work references and emphasis
// are rendered as markup. The scene uses the same 1264 × 848 grid as the viewer.
function articleText($text, $works) {
    $text = preg_replace('~\*([^*]+)\*~u', '<strong>$1</strong>', esc($text));
    return preg_replace_callback('~\[([a-z0-9-]+)\]~', function ($match) use ($works) {
        $slug = $match[1];
        if (!isset($works[$slug])) return $match[0];
        return '<a href="/?art=' . $slug . '">«' . esc($works[$slug]['title']) . '»</a>';
    }, $text);
}

// A generated room is an empty wall. Project the unmodified catalogue image
// using the horizontal span (l, r) of the furniture at the wall, in pixels.
function singleWall($photo, $work, $quick = []) {
    $light = [
        'media/journal-69d6ebef01929340fa7d.webp' => ['exposure'=>2.7, 'fill'=>.55, 'shadow'=>[5,4], 'lamp'=>[318,735,640]],
        'media/journal-9a27ba8f24565dff9f24.webp' => ['exposure'=>1.02, 'shadow'=>[4,5]],
        'media/journal-71e7965ff0fb44410983.webp' => ['exposure'=>1.19, 'shadow'=>[4,5], 'lamp'=>[338,588,571]]
    ];
    $photo['light'] = $light[$photo['bg']] ?? ['exposure'=>1.08, 'shadow'=>[4,5]];
    $scale = ($photo['r'] - $photo['l']) / $photo['ref'];
    $src = $work['wallImg'] ?? $work['img'];
    litCanvas($work, $quick[$src] ?? $src, $quick ? '' : $photo['alt'], $photo,
        ($photo['l'] + $photo['r'])/2, $photo['top'] - $photo['gap']*$scale, $scale, '', $photo['frameMargin'] ?? 0);
}

function articleRoom($photo, $work) {
    $size = $work['shape'] === 'round' ? 'Ø ' . $work['w'] : $work['w'] . ' × ' . $work['h'];
    ?>
    <figure class="room-photo" id="<?= esc($work['slug']) ?>">
      <a class="room-wall" href="/?art=<?= esc($work['slug']) ?>" aria-label="Открыть картину «<?= esc($work['title']) ?>»">
        <img loading="lazy" decoding="async" width="<?= $photo['width'] ?>" height="<?= $photo['height'] ?>" src="<?= esc($photo['bg']) ?>" alt="">
        <?php singleWall($photo, $work); ?>
      </a>
      <figcaption><a href="/?art=<?= esc($work['slug']) ?>">«<?= esc($work['title']) ?>»</a> · <?= esc($size) ?> см
      <span>Визуализация · <?= esc($photo['furniture']) ?> шириной <?= (int)$photo['ref'] ?> см</span></figcaption>
    </figure>
    <?php
}

// One SVG unit is one centimetre. All three examples share the same reference.
function sofaDrawing($choices, $works, $sofa) {
    ?>
    <figure class="plan">
      <fieldset>
        <legend>Сравните размеры на схеме</legend>
        <?php foreach ($choices as $i => [$slug, , $label]): ?>
          <input type="radio" name="plan" value="<?= esc($slug) ?>" id="plan<?= $i ?>" <?= $i === 0 ? 'checked' : '' ?>>
        <?php endforeach; ?>
        <svg viewBox="0 0 320 238" role="img" aria-label="Диван шириной 220 см. От спинки до нижнего края картины 25 см. Выберите размер холста под схемой.">
          <g class="sketch">
            <path d="M25 202H295" opacity=".32"/>
            <path d="M65 152V139Q65 132 72 132H248Q255 132 255 139V152 M160 132V166"/>
            <rect x="50" y="150" width="19" height="43" rx="5"/>
            <rect x="251" y="150" width="19" height="43" rx="5"/>
            <rect x="69" y="166" width="91" height="15" rx="4"/>
            <rect x="160" y="166" width="91" height="15" rx="4"/>
            <path d="M66 193H254 M58 193v9h4l2-9 M262 193v9h-4l-2-9"/>
            <path d="M76 162Q84 150 81 139Q97 142 111 139Q106 155 108 166H77Z M215 165Q216 152 211 144Q226 146 240 142L246 165Z" fill="var(--paper)"/>
          </g>
          <g class="measure">
            <path d="M50 205v14M270 205v14M50 214H270 M47 217l6-6M267 217l6-6"/>
            <path d="M227 107h25M232 132h20M246 107v25M243 110l6-6M243 135l6-6"/>
          </g>
          <text x="160" y="230">220 см</text><text x="273" y="123">25 см</text>
          <?php foreach ($choices as $i => [$slug]):
              $w = $works[$slug];
              $x = 160 - $w['w']/2;
              $y = 132 - $sofa['gap'] - $w['h'];
              $width = $w['w'];
              $height = $w['h']; ?>
            <g class="format v<?= $i ?>" transform="translate(<?= $x ?> <?= $y ?>)">
              <g class="measure">
                <path d="M0 -4v-10M<?= $width ?> -4v-10M0 -9h<?= $width ?>m-3 3l6-6M-3 -6l6-6"/>
                <path d="M-4 0h-10M-4 <?= $height ?>h-10M-9 0v<?= $height ?>m-3 3l6-6M-12 3l6-6"/>
                <?php if ($w['shape'] === 'arch'): ?>
                  <path class="frame" d="M0 80V25a25 25 0 0 1 50 0V80Z"/>
                <?php else: ?>
                  <rect class="frame" width="<?= $width ?>" height="<?= $height ?>"/>
                <?php endif; ?>
                <path stroke-dasharray="2 3" d="M<?= $width ?> <?= $height ?>H<?= 228-$x ?>"/>
              </g>
              <text x="<?= $width/2 ?>" y="-15"><?= $width ?> см</text>
              <text x="-35" y="<?= $height/2+4 ?>"><?= $height ?> см</text>
            </g>
          <?php endforeach; ?>
        </svg>
        <div class="choice">
          <?php foreach ($choices as $i => [$slug, , $label]): ?>
            <label for="plan<?= $i ?>"><?= esc($label) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <figcaption>Все размеры в сантиметрах. Расстояние над спинкой в этом примере одинаковое для всех трёх картин.</figcaption>
    </figure>
    <?php
}

function windowDrawing() {
    ?>
    <figure class="plan window">
      <svg viewBox="0 0 256 197" role="img" aria-label="Между окнами 90 см. Арочный холст 50 на 80 см расположен по центру. С каждой стороны остаётся 20 см.">
        <g class="sketch">
          <path d="M5 49H48V180H5 M4 55H42V174H4 M5 99H42 M5 103H42M24 55V99 M208 49H251 M208 49V180H251 M252 55H214V174H252 M214 99H251 M214 103H251M232 55V99"/>
          <path d="M5 180H52V184H5M251 180H204V184H251"/>
        </g>
        <g class="measure">
          <path class="frame" d="M88 180V92a40 40 0 0 1 80 0V180Z"/>
          <path d="M48 45V10 M208 45V10 M48 16H105M151 16H208 M48 40H208 M88 36V84 M168 36V84"/>
          <path d="M46 18l4-4M206 18l4-4 M46 42l4-4M206 42l4-4 M86 42l4-4M166 42l4-4"/>
          <path d="M128 52V100M128 130V180M126 54l4-4M126 182l4-4"/>
        </g>
        <text x="128" y="19">90 см</text>
        <text x="68" y="35">20</text><text x="128" y="35">50 см</text><text x="188" y="35">20</text>
        <text x="128" y="119">80 см</text>
      </svg>
      <figcaption>«Хранители дома» · Размеры на схеме даны в сантиметрах.</figcaption>
    </figure>
    <?php
}

// The issue contains public text and layout data only. Read it on journal requests.
function journalData($catalogue) {
    $file = $catalogue['journal']['source'] ?? '';
    if (!preg_match('~^media/issue-[a-f0-9]{20}\.bin$~D', $file)) return [];
    $data = json_decode(file_get_contents(__DIR__ . '/' . $file), true);
    return $data ?? [];
}

function journalSubject($post) {
    return ['Композиция' => 'Примерка', 'Свет и цвет' => 'Цвет и свет',
            'Форма холста' => 'Развеска'][$post['tag']] ?? $post['tag'];
}

// Furniture endpoints and vanishing point share the plane of the wall. Keep the
// verticals upright and measure both canvas axes at its own depth in the room.
function wallPosition($room, $along, $up) {
    $span = $room['r'] - $room['l'];
    $scale = $span / $room['cm'];
    if (!isset($room['plane'])) {
        return [$room['cx'] + $scale*$along, $room['bottom'] - $scale*$up, $scale, ''];
    }
    $p = $room['plane'];
    $vx = $p['vx'];
    $depth = ($vx - $room['l']) / ($vx - $room['r']);
    $t = .5 + ($along + $p['offset']) / $room['cm'];
    $z = 1 + ($depth - 1)*$t;
    $cx = $room['l'] + $span*$t*$depth/$z;
    $slope = ($p['rightY'] - $p['leftY']) / $span;
    $vy = $p['leftY'] + ($vx - $room['l'])*$slope;
    $angle = atan($p['focal'] / ($vx - 384));
    // Projecting about the canvas centre shifts the optical axis. Correct the
    // horizontal derivative there before deriving vertical pixels per cm.
    $axis = ($vx - $cx) / ($vx - 384);
    $scale *= $depth / ($z*$z*cos($angle)*$axis);
    $base = $vy + ($cx - $vx)*$slope - ($p['gap'] + $up)*$scale;
    $skew = atan(($vy - $base)*sin($angle)/$p['focal']);
    // Applying the inverse homography to the light keeps it in room coordinates.
    $style = sprintf(';--d:%.5fcqw;--yaw:%.5fdeg;--tilt:%.5fdeg;--axis:%.6f;--stretch:%.6f;--edge:%.4fcqw',
        100*$p['focal']/768, rad2deg($angle), rad2deg($skew), $axis, 1/cos($angle), -0.63*sin($angle));
    return [$cx, $base, $scale, $style];
}

// Sample the same patch of the empty wall as a diffuse light map. Desaturating
// and blurring removes paint colour and wallpaper detail but preserves sunbeams.
function litCanvas($work, $src, $alt, $wall, $cx, $base, $scale, $projection = '', $margin = 0) {
    $w = $work['w'] * $scale;
    $h = $work['h'] * $scale;
    $left = $cx - $w/2;
    $top = $base - $h;
    $light = $wall['light'];
    [$dx,$dy] = $light['shadow'];
    $style = sprintf('left:%.4f%%;top:%.4f%%;width:%.4f%%;height:%.4f%%;--dx:%.3fcqw;--dy:%.3fcqw;--exposure:%.3f;--blur:%.3fcqw',
        100*$left/$wall['width'], 100*$top/$wall['height'], 100*$w/$wall['width'], 100*$h/$wall['height'],
        $dx*100/768, $dy*100/768, $light['exposure'], ($light['blur'] ?? 2)*100/768) . $projection;
    // A coloured wall absorbs light too. Only the directional fraction of the
    // illumination should be modulated by its brightness.
    $style .= sprintf(';--direct:%.3f', 1 - ($light['fill'] ?? .55));
    if ($work['shape'] === 'arch') $style .= sprintf(';--curve:%.4f%%', 50*$w/$h);
    if (isset($light['lamp'])) {
        [$x,$y,$radius] = $light['lamp'];
        $style .= sprintf(';--spill:radial-gradient(circle %.3fcqw at %.3f%% %.3f%%, #ffd691ed, #ffb25b63 50%%,transparent)',
            $radius*100/768, 25+50*($x-$left)/$w, 25+50*($y-$top)/$h);
    }
    $sample = sprintf('left:%.5f%%;top:%.5f%%;width:%.5f%%;height:%.5f%%',
        -100*($left + ($wall['x'] ?? 0))/$w, -100*($top + ($wall['y'] ?? 0))/$h,
        100*($wall['sheetWidth'] ?? $wall['width'])/$w, 100*($wall['sheetHeight'] ?? $wall['height'])/$h);
    // A photographed border may be wider, proportionally, on the short axis.
    [$mx, $my] = is_array($margin) ? $margin : [$margin, $margin];
    ?>
    <span class="canvas <?= esc($work['shape']) ?><?= $projection ? ' angled' : '' ?>" style="<?= $style ?>">
      <span class="surface">
      <img class="pigment" loading="lazy" decoding="async" alt="<?= esc($alt) ?>" src="<?= esc($src) ?>"
        <?= $margin ? sprintf('style="transform:scale(%.5f,%.5f)"',100/(100-2*$mx),100/(100-2*$my)) : '' ?>>
      <span class="diffuse" aria-hidden="true"><span class="light"><img loading="lazy" decoding="async" alt="" src="<?= esc($wall['bg']) ?>" style="<?= $sample ?>"></span></span>
      <?php if (isset($light['sun'])): // Only the brightest patches produce a reflection on the varnish. ?>
        <span class="glint" aria-hidden="true"><span class="light"><img alt="" src="<?= esc($wall['bg']) ?>" style="<?= $sample ?>;--threshold:<?= sprintf('%.5f', 114.75/$light['sun']) ?>"></span></span>
      <?php endif; ?>
      </span>
    </span>
    <?php
}

function journalWall($room, $works, $choice, $quick = []) {
    $height = $room['height'] ?? 512;
    if (isset($room['renders'][$choice])) {
        $alt = $quick ? '' : implode(' ', array_map(function ($slug) use ($works) {
            return '«' . $works[$slug]['title'] . '» в интерьере. ' . $works[$slug]['story'];
        }, $room['options'][$choice]));
        ?>
        <span class="plate" style="aspect-ratio:768/<?= (int)$height ?>">
          <img class="bg render" loading="lazy" decoding="async" alt="<?= esc($alt) ?>" src="<?= esc($room['renders'][$choice]) ?>">
        </span>
        <?php
        return;
    }
    $tile = $room['tile'];
    $start = $room['start'] ?? (intdiv($tile, 2) * 512);
    $wall = ['width'=>768, 'height'=>$height, 'bg'=>$room['background'], 'light'=>$room['light'],
             'x'=>768*($tile%2), 'y'=>$start, 'sheetWidth'=>1536, 'sheetHeight'=>1024];
    $set = $room['options'][$choice];
    $width = 10 * (count($set)-1); // gap between canvases, cm
    foreach ($set as $slug) $width += $works[$slug]['w'];
    $along = -$width/2;
    ?>
    <span class="plate" style="aspect-ratio:768/<?= (int)$height ?>">
      <img class="wall-tile t<?= $tile ?>" style="<?= sprintf('height:%.5f%%;top:%.5f%%',102400/$height,-100*$start/$height) ?>" loading="lazy" decoding="async" alt="" src="<?= esc($room['background']) ?>">
      <?php foreach ($set as $slug):
          $work = $works[$slug];
          $src = $work['wallImg'] ?? $work['img'];
          [$cx,$base,$scale,$projection] = wallPosition($room, $along + $work['w']/2, $room['offsets'][$choice] ?? 0);
          $along += $work['w'] + 10;
          // Only trim the white margin outside a photographed frame.
          litCanvas($work, $quick[$src] ?? $src, $quick ? '' : $work['story'], $wall, $cx, $base,
              $scale, $projection, $room['frameMargin'][$slug] ?? 0);
      endforeach; ?>
    </span>
    <?php
}

function journalExample($room, $works, $prefix = 'ex') {
    $multiple = count($room['options']) > 1;
    ?>
    <figure class="example"<?= $prefix === 'ex' ? '' : ' id="'.esc($room['options'][0][0]).'"' ?>>
    <fieldset>
      <legend><?= esc($room['caption']) ?></legend>
      <?php if ($multiple): foreach ($room['labels'] as $j => $label): ?>
        <input type="radio" name="<?= $prefix ?>" id="<?= $prefix . $j ?>" <?= $j === 0 ? 'checked' : '' ?>>
      <?php endforeach; endif; ?>
      <div class="alternatives">
      <?php foreach ($room['options'] as $j => $set): ?>
        <a class="sample v<?= $j ?>" href="/?art=<?= esc($set[0]) ?>" aria-label="Открыть картину «<?= esc($works[$set[0]]['title']) ?>»"><?php journalWall($room, $works, $j); ?></a>
      <?php endforeach; ?>
      </div>
      <?php if ($multiple): ?>
        <div class="choice" style="--count:<?= count($room['options']) ?>">
        <?php foreach ($room['labels'] as $j => $label): ?>
          <label for="<?= $prefix . $j ?>"><?= esc($label) ?></label>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php foreach ($room['options'] as $j => $set): ?>
        <div class="legend v<?= $j ?>">
        <?php foreach ($set as $slug):
            $w = $works[$slug];
            $size = $w['shape'] === 'round' ? 'Ø '.$w['w'] : $w['w'].' × '.$w['h']; ?>
          <div><a href="/?art=<?= esc($slug) ?>">«<?= esc($w['title']) ?>»</a> · <?= esc($size) ?> см
          <small><?= $w['status'] === 'archive' ? 'Архив · на заказ' : 'В наличии' ?></small></div>
        <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </fieldset>
    <figcaption>Визуализация · <?= esc($room['ref']) ?> <?= (int)$room['cm'] ?> см</figcaption>
    </figure>
    <?php
}

function journalCard($key, $post, $works, $quick, $feature = false) {
    ?>
    <a class="entry<?= $feature ? ' feature' : '' ?>" href="/?article=<?= esc($key) ?>" data-topic="<?= esc(journalSubject($post)) ?>">
    <?php if (isset($post['room'])) {
        $room = $post['room']['variants'][$post['cover']['slug'] ?? ''] ?? $post['room'];
        journalWall($room, $works, 0, $quick);
    } else {
        $photo = $post['photos'][$post['cover']['photo'] ?? ''] ?? reset($post['photos']);
        $w = $works[$post['cover']['slug'] ?? $photo['slug']];
        ?>
        <span class="plate" style="aspect-ratio:<?= $photo['width'] ?>/<?= $photo['height'] ?>">
          <img alt="" loading="lazy" class="bg" src="<?= esc($photo['bg']) ?>">
          <?php singleWall($photo, $w, $quick); ?>
        </span>
    <?php } ?>
      <div class="entry-copy"><span class="topic"><?= esc(journalSubject($post)) ?></span>
      <h2><?= esc($post['name']) ?></h2>
      <?php if ($feature): ?><p><?= esc($post['intro']) ?></p><span class="read">Читать статью →</span><?php endif; ?></div>
    </a>
    <?php
}

function journalList($articles, $works, $quick) {
    ?>
    <div class="mast"><h1>Журнал</h1><p>Как выбрать картину, найти для неё место в доме и увидеть результат ещё до покупки.</p></div>
    <div class="filters" hidden role="group" aria-label="Темы журнала">
      <button type="button" aria-pressed="true" data-filter="">Все статьи</button>
      <?php foreach (array_unique(array_map('journalSubject', $articles)) as $topic): ?>
        <button type="button" aria-pressed="false" data-filter="<?= esc($topic) ?>"><?= esc($topic) ?></button>
      <?php endforeach; ?>
    </div>
    <section class="entries" aria-label="Статьи">
    <?php foreach ($articles as $key => $item) journalCard($key, $item, $works, $quick, $key === array_key_first($articles)); ?>
    </section>
    <script>
    const filters=document.querySelector('.filters');
    const items=document.querySelectorAll('.entries .entry');
    filters.hidden=false;
    filters.addEventListener('click',event=>{
        const b=event.target.closest('button');
        if(!b)return;
        filters.querySelectorAll('button').forEach(el=>el.setAttribute('aria-pressed',String(el===b)));
        items.forEach(item=>{item.hidden=!!b.dataset.filter && item.dataset.topic!==b.dataset.filter});
    });
    </script>
    <?php
}

function journalStory($post, $heading, $works, $author, $key) {
    ?>
    <article class="story">
      <div class="cap"><?= esc($post['tag']) ?><span></span><?= esc($author) ?></div>
      <h1><?= $heading ?></h1>
      <p class="intro"><?= esc($post['intro']) ?></p>
      <?php if ($key === 'primerit-kartinu-po-foto'): ?>
        <p><a class="read" href="/?try=1">Примерить на своей стене →</a></p>
        <p>Бесплатная примерка по фото или через камеру. Меняйте картины свайпом.</p>
      <?php elseif ($key === 'kartina-nad-vysokim-izgolovem'): ?>
        <p><a class="read" href="/?gallery=kartiny-dlya-spalni">Картины для спальни →</a></p>
      <?php elseif ($key === 'kartina-v-uzkom-koridore'): ?>
        <p><a class="read" href="/?gallery=kartiny-dlya-prihozhey">Картины для прихожей →</a></p>
      <?php elseif ($key === 'stena-vmesto-televizora'): ?>
        <p><a class="read" href="/?gallery=sovremennyy-interer">Картины для современного интерьера →</a></p>
      <?php endif; ?>
      <section class="copy">
      <?php foreach ($post['body'] as $part) {
          if ($part === '@room') journalExample($post['room'], $works);
          elseif (strpos($part, '@compare ') === 0) {
              $variant = substr($part, 9);
              journalExample($post['room']['variants'][$variant], $works, 'ex-'.esc($variant).'-');
          }
          elseif ($part === '@plan') journalPlan($post['room']['diagram']);
          elseif (strpos($part, '## ') === 0) echo '<h2>'.esc(substr($part,3)).'</h2>';
          else echo '<p>'.articleText($part,$works).'</p>';
      } ?>
      <a href="/#works" class="read">Смотреть картины →</a>
      </section>
    </article>
    <?php
}

function journalPlan($key) {
    $labels = [
        'bed'=>'От спинки до потолка 95 см. Для панорамы высотой 40 см остаётся 20 см снизу и 35 см сверху.',
        'hall'=>'Вид сверху. Из прихожей видна торцевая стена, из соседней комнаты — боковая.',
        'table'=>'Посмотрите на картину из-за стола и с дивана. На второй линии взгляда оказался светильник.',
        'stairs'=>'На каждые две ступени по 17 см центр следующей картины поднимается на 34 см.',
        'call'=>'Камера видит только часть стены. Отметьте свободное место сбоку от плеча.',
        'large'=>'140 см между шкафом и шторой. По обе стороны холста шириной 80 см останется по 30 см.',
        'photos'=>'Четыре рамки 20 × 25 см, картина 60 × 80 см и промежутки по 6 см. Обе раскладки занимают 112 см.',
        'pair'=>'Два холста по 60 см и промежуток 10 см. Горизонты показаны условно.',
        'chair'=>'Пример для уровня взгляда 115 см. У круглого холста диаметром 70 см края окажутся на высоте 80 и 150 см.',
        'light'=>'Вид сверху. Сместите лампу в сторону, чтобы отражённый свет прошёл мимо вас.',
        'scale'=>'Измеряйте расстояние между теми же точками, которые отметите на фотографии. Здесь это края подлокотников.'
    ];
    $caption = $labels[$key];
    ?>
    <figure class="plan">
      <svg viewBox="0 0 320 172" role="img" aria-label="<?= esc($caption) ?>">
      <?php if ($key === 'bed'): ?>
        <g class="sketch"><path d="M18 12H302M62 157V113Q62 107 68 107H236Q242 107 242 113V157"/>
          <path d="M77 151L80 124Q112 128 145 124L149 151M155 151L159 124Q192 128 225 124L227 151M43 163V156Q43 151 49 151H255Q261 151 261 156V163"/></g>
        <rect class="frame" x="97" y="47" width="110" height="40"/>
        <path class="measure" d="M239 12H268M239 107H268M262 12V107M213 47H234M213 87H234M229 12V107"/>
        <text x="151" y="72">110 × 40 см</text><text x="201" y="34">35 см</text><text x="201" y="102">20 см</text><text x="285" y="64">95 см</text>
      <?php elseif ($key === 'hall'): ?>
        <path class="sketch" d="M17 48H291V128H17M111 128V163M180 128V163M111 128H180" />
        <path class="measure" stroke-width="3" d="M291 62V114M116 48H175"/>
        <g class="measure"><path stroke-dasharray="4 3" d="M34 88H284M145 152V54"/><path d="M278 83l7 5-7 5M140 60l5-7 5 7"/></g>
        <text x="145" y="33">Боковая стена</text><text x="271" y="33">Торец</text><text x="39" y="78">Вход</text><text x="222" y="155">Комната</text>
      <?php elseif ($key === 'table'): ?>
        <g class="sketch"><path d="M22 10H300V160H22M82 10V78M69 92L75 78H89L96 92ZM183 117H291M189 117V159M286 117V159"/>
        <circle cx="32" cy="98" r="9"/><circle cx="161" cy="89" r="9"/><path d="M19 156V122Q31 107 43 122V156M149 148V113Q161 98 173 113V148"/></g>
        <path class="measure" d="M41 98L295 47M170 89L295 47" stroke-dasharray="4 3"/>
        <path class="frame" d="M295 23h5v53h-5z"/>
        <text x="42" y="81">Диван</text><text x="160" y="69">Стол</text><text x="248" y="31">Картина</text>
      <?php elseif ($key === 'stairs'): ?>
        <path class="sketch" d="M18 156h95v-17h32v-17h32v-17h32V88h32V71h62"/>
        <rect class="frame" x="84" y="62" width="48" height="54"/><rect class="frame" x="148" y="28" width="48" height="54"/>
        <path class="measure" d="M54 118L225 27M108 89H237M172 55H237M232 55V89M229 58l6-6M229 92l6-6"/>
        <g fill="var(--gold)"><circle cx="108" cy="89" r="2.5"/><circle cx="172" cy="55" r="2.5"/></g>
        <text x="261" y="49">34 см</text><text x="195" y="153">2 × 17 см</text>
      <?php elseif ($key === 'call'): ?>
        <rect class="sketch" x="21" y="13" width="278" height="146" rx="8"/>
        <rect class="frame" x="42" y="38" width="92" height="69"/>
        <path class="sketch" d="M145 159V140Q145 127 187 116V104Q171 95 171 69A33 33 0 0 1 237 69Q237 94 221 104V116Q263 127 263 140V159"/>
        <path class="measure" d="M103 13V159M249 13V159" stroke-dasharray="4 4"/>
        <text x="88" y="76">Картина</text><text x="180" y="148">Узкий кадр</text>
      <?php elseif ($key === 'large'): ?>
        <rect class="frame" x="112" y="35" width="96" height="120"/>
        <path class="sketch" d="M76 28V161M244 28V161"/>
        <path class="measure" d="M76 33V15H126M194 15H244V33M76 98H112M208 98H244M73 101l6-6M109 101l6-6M205 101l6-6M241 101l6-6"/>
        <text x="160" y="19">140 см</text><text x="160" y="100">80 × 100 см</text><text x="94" y="90">30</text><text x="226" y="90">30</text>
      <?php elseif ($key === 'photos'): ?>
        <?php foreach ([25,183] as $i=>$x): ?>
          <g transform="translate(<?= $x ?> 40)">
            <rect class="frame" x="<?= $i ? 0 : 26 ?>" y="0" width="60" height="80"/>
            <g class="sketch">
              <?php foreach ([$i ? 66 : 0,92] as $fx): ?>
                <rect x="<?= $fx ?>" y="12" width="20" height="25"/>
                <rect x="<?= $fx ?>" y="43" width="20" height="25"/>
              <?php endforeach; ?>
            </g>
            <path class="measure" d="M0 88V98M112 88V98M0 94H112"/>
            <text x="56" y="112">112 см</text>
          </g>
        <?php endforeach; ?>
        <text x="81" y="24">По бокам</text><text x="239" y="24">С одной стороны</text>
      <?php elseif ($key === 'pair'): ?>
        <rect class="frame" x="69" y="27" width="84" height="112"/><rect class="frame" x="167" y="27" width="84" height="112"/>
        <path class="sketch" d="M69 72H153M167 60H251"/>
        <path class="measure" d="M153 22V11H167V22M69 144V156H127M193 156H251V144"/>
        <text x="199" y="16">10 см</text><text x="111" y="104">60 × 80</text><text x="209" y="104">60 × 80</text><text x="160" y="160">130 см</text>
      <?php elseif ($key === 'chair'): ?>
        <g class="sketch"><path d="M12 159H309M26 78Q16 108 35 123H94V110H45L39 78ZM39 123L30 159M84 123L94 159"/>
        <circle cx="61" cy="48" r="12"/><path d="M49 61L45 109H92Q103 111 105 124L108 154H124M62 64L64 90H91"/></g>
        <circle class="frame" cx="219" cy="49.75" r="33.25"/>
        <path class="measure" d="M73 49.75H270M255 16.5H270M255 83H270M142 50V94M142 119V159" stroke-dasharray="3 3"/>
        <text x="142" y="111">115 см</text><text x="291" y="21">150</text><text x="291" y="54">115</text><text x="291" y="87">80</text>
      <?php elseif ($key === 'light'): ?>
        <path class="sketch" d="M16 18H304"/><path class="frame" d="M107 15H213V22H107Z"/>
        <path class="measure" d="M61 117L160 22L259 117M253 117H259V111"/>
        <path class="measure" stroke-dasharray="3 3" d="M160 22V123"/>
        <circle class="frame" cx="61" cy="117" r="10"/><circle class="sketch" cx="160" cy="129" r="8"/>
        <text x="61" y="149">Лампа</text><text x="160" y="153">Вы</text><text x="259" y="149">Отражение</text>
      <?php elseif ($key === 'scale'): ?>
        <path class="sketch" d="M51 107V62Q51 54 60 54H260Q269 54 269 62V107M160 54V88M56 104H264M48 111V121M272 111V121"/>
        <rect class="sketch" x="40" y="77" width="16" height="34" rx="4"/><rect class="sketch" x="264" y="77" width="16" height="34" rx="4"/>
        <rect class="sketch" x="56" y="88" width="208" height="14" rx="4"/>
        <path class="measure" d="M40 77V33H280V77"/><circle class="frame" cx="40" cy="77" r="4"/><circle class="frame" cx="280" cy="77" r="4"/>
        <text x="160" y="24">240 см</text><text x="64" y="147">Точка 1</text><text x="256" y="147">Точка 2</text>
      <?php endif; ?>
      </svg>
      <figcaption><?= esc($caption) ?></figcaption>
    </figure>
    <?php
}


function articlePage($html, $key) {
    if (!preg_match('~<script type="application/json" id="site-data">(.*?)</script>~s', $html, $match)) return false;
    $catalogue = json_decode($match[1], true);
    $issue = journalData($catalogue);
    $articles = $issue + $catalogue['articles'];
    $listing = $key === null;
    if (!$listing && !isset($articles[$key])) return false;
    $post = $listing ? reset($articles) : $articles[$key];
    $works = array_column($catalogue['works'], null, 'slug');
    $author = $catalogue['brand'];
    preg_match('~<style id="site-fonts">.*?</style>~s', $html, $fonts);
    preg_match('~<script id="initial-theme">.*?</script>~s', $html, $theme);
    preg_match('~id="art-previews">(.*?)</script>~s', $html, $previews);
    $quick = json_decode($previews[1], true);
    $home = 'https://majewska-art.by/';
    $url = $home . ($listing ? '?journal' : '?article=' . $key);
    $title = ($listing ? 'Журнал о картинах в интерьере' : $post['name']) . ' — ' . $author;
    if (!$listing && $key === 'primerit-kartinu-po-foto') {
        $title = 'Примерить картину в интерьере онлайн бесплатно — по фото или через камеру | ' . $author;
    }
    $description = $listing ? 'Советы Ангелины Маевской по выбору картин для дома, примеры в интерьере и схемы развески с размерами.' : $post['description'];
    $cover = $works[$post['cover']['slug'] ?? $post['room']['options'][0][0] ?? $post['options'][$post['default']][0]];
    $person = ['@type'=>'Person','@id'=>$home.'#artist','name'=>$author,'url'=>$home];
    if ($listing) {
        $rows = [];
        foreach ($articles as $id=>$item) {
            $rows[] = ['@type'=>'ListItem','position'=>count($rows)+1,'name'=>$item['name'],'url'=>$home.'?article='.$id];
        }
        $schema = ['@context'=>'https://schema.org','@type'=>'CollectionPage','url'=>$url,'name'=>$title,
            'author'=>$person,'description'=>$description,'inLanguage'=>'ru','image'=>$home.$cover['shareImage'],
            'mainEntity'=>['@type'=>'ItemList','numberOfItems'=>count($rows),'itemListElement'=>$rows]];
    } else {
        $schema = [
            '@context'=>'https://schema.org', '@type'=>'Article', '@id'=>$url.'#article',
            'url'=>$url, 'mainEntityOfPage'=>$url, 'isPartOf'=>['@type'=>'CollectionPage','url'=>$home.'?journal'],
            'headline'=>$post['name'], 'inLanguage'=>'ru', 'description'=>$description,
            'datePublished'=>$post['date'], 'image'=>$home.$cover['shareImage'], 'author'=>$person,
        ];
        $schema['publisher'] = $person;
        $schema['mentions'] = [];
        $slugs = [$cover['slug']];
        if (isset($issue[$key])) {
            foreach ($catalogue['journal']['posts'][$key][1] as $slug) $slugs[] = $slug;
        } else {
            foreach ($post['options'] as $option) $slugs[] = $option[0];
        }
        foreach (array_unique($slugs) as $slug) {
            if (!isset($works[$slug])) continue;
            $artUrl = $home . '?art=' . $slug;
            $schema['mentions'][] = ['@type'=>'VisualArtwork', '@id'=>$artUrl.'#artwork',
                'name'=>$works[$slug]['title'], 'url'=>$artUrl, 'image'=>$home.$works[$slug]['img'],
                'creator'=>['@id'=>$home.'#artist']];
        }
        if ($key === 'primerit-kartinu-po-foto') {
            $schema['about'] = ['@type'=>'WebApplication', 'name'=>'Примерка картины на своей стене',
                'url'=>$home.'?try=1', 'isAccessibleForFree'=>true, 'inLanguage'=>'ru',
                'featureList'=>['Примерка по фотографии комнаты', 'Примерка через камеру']];
        }
        $heading = str_replace(esc($post['em']), '<i>'.esc($post['em']).'</i>', esc($post['name']));
        if (!isset($issue[$key])) {
            $gallery = $catalogue['galleries'][$post['gallery']];
            preg_match('~var INTERIORS = (.*);~', $html, $scenes);
            $sofa = array_column(json_decode($scenes[1], true), null, 'key')['sofa'];
            $choices = $post['options'];
            $number = array_search($key, array_keys($catalogue['articles']), true) + 1;
        }
    }
    ?>
<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($title) ?></title>
<link rel="canonical" href="<?= esc($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="description" content="<?= esc($description) ?>">
<meta property="og:type" content="<?= $listing ? 'website' : 'article' ?>">
<meta property="og:url" content="<?= esc($url) ?>">
<meta property="og:title" content="<?= esc($title) ?>">
<meta property="og:description" content="<?= esc($description) ?>">
<meta property="og:image" content="<?= esc($home . $cover['shareImage']) ?>">
<meta property="og:image:alt" content="<?= esc($cover['story']) ?>">
<meta name="twitter:card" content="summary_large_image">
<script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?= $theme[0] ?? '' ?>
<?= $fonts[0] ?? '' ?>
<style>
* { box-sizing:border-box }
:root { --bg:#f5f2ee;--ink:#2b2622;--gold:#846134;--quiet:#675f57;--line:#d8d0c4;--accent:#b5986c;--selected:#e6dac7;--display:"Cormorant Garamond",Georgia,serif }
:root[data-theme=dark] { color-scheme:dark;--bg:#191816;--ink:#f5f0e8;--quiet:#c9bfb6;--line:#514a41;--gold:#ddbb85;--selected:#4b3c26 }
body { margin:0; color:var(--ink); background:var(--bg); font:400 17px/1.78 Manrope,Arial,sans-serif }
header,main,footer { width:min(1120px,90%); margin:auto }
header,footer,nav { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap }
header { padding:25px 0 22px; border-bottom:1px solid var(--line) }
a { color:inherit; text-decoration-color:var(--accent); text-underline-offset:4px; text-decoration-thickness:1px }
a:hover { color:var(--gold) }
.brand { font:400 33px/1.12 "Great Vibes",cursive; text-decoration:none }
header small,.cap,footer { letter-spacing:.14em; text-transform:uppercase; color:var(--quiet); font-size:11px; font-weight:500 }
nav { gap:26px; justify-content:center }
nav a { display:block; padding:10px 0; font-size:14px; color:var(--quiet); text-decoration:none }
nav a[aria-current],nav a:hover { text-decoration:underline; text-underline-offset:7px; color:var(--gold) }
.lead { display:grid; grid-template-columns:.87fr 1.13fr; gap:5.1%; align-items:center; padding:64px 0 52px }
.cap { color:var(--gold); letter-spacing:.19em }
.cap span { display:inline-block; background:var(--gold); width:29px; height:1px; margin:0 12px 3px }
h1,h2,blockquote { font-family:var(--display); font-weight:400; line-height:1.055; text-wrap:balance; letter-spacing:-.017em; margin:0 }
h1 { font-size:clamp(40px,4.55vw,62px); margin:19px 0 22px }
h1 i { font-weight:300; color:var(--gold) }
p { text-wrap:pretty; margin:0 0 1.18em }
.intro { margin:0; color:var(--quiet); font-size:clamp(15px,1.35vw,17px); max-width:46ch; line-height:1.72 }
fieldset { padding:0; margin:0; border:0; min-width:0 }
legend { padding:0 0 10px; font-size:13px; color:var(--quiet) }
.choice { display:grid; grid-template-columns:repeat(var(--count,3),minmax(0,1fr)); gap:6px }
.choice label { display:flex; align-items:center; justify-content:center; border:1px solid var(--line); border-radius:32px; font-size:14px; min-height:44px; cursor:pointer; line-height:1.25 }
.choice label:hover { border-color:var(--accent) }
input[type=radio] { position:absolute; opacity:0; width:1px; height:1px }
.scene { position:relative; aspect-ratio:1264/848; overflow:hidden; border-radius:9px; background:var(--line); margin:0 0 12px }
.view,.bg { width:100%; height:100%; position:absolute; inset:0 }
.view { opacity:0; visibility:hidden }
.note { display:none; font-size:14px; line-height:1.45; padding-top:11px; align-items:center; gap:8px; flex-wrap:wrap }
.note small { color:var(--quiet); font-size:12px }
.note a { font-weight:500 }
.room-photo,.plan { margin:32px 0 36px }
.room-photo { scroll-margin-top:24px }
.room-wall { display:block; position:relative; overflow:hidden; border-radius:9px }
.room-wall > img:first-child { width:100%; height:auto; display:block; background:var(--line) }
figcaption { color:var(--quiet); font-size:13px; line-height:1.62; margin-top:11px }
.room-photo figcaption { display:flex; flex-wrap:wrap; gap:2px 6px; align-items:baseline }
.room-photo figcaption span { margin-left:auto }
.room-photo figcaption a { color:var(--ink) }
.plan { --paper:#fffefa; border:1px solid var(--line); border-radius:10px; padding:20px clamp(8px,3vw,28px); background:var(--paper); text-align:center }
:root[data-theme=dark] .plan { --paper:#24221f }
.plan legend { font:400 clamp(24px,4.2vw,32px)/1.14 var(--display); color:var(--ink); width:100%; text-align:center }
.plan svg { display:block; width:100%; max-width:480px; margin:6px auto 16px }
.window svg { max-width:420px; margin:0 auto }
.plan text { font:500 12px Manrope,Arial,sans-serif; fill:var(--ink); text-anchor:middle }
.window text { font-size:10px }
.sketch,.measure { stroke:var(--ink); stroke-width:.9; stroke-linejoin:round; stroke-linecap:round; fill:none }
.measure { stroke:var(--accent) }
.frame { fill:var(--selected); fill-opacity:.68; stroke:var(--gold); stroke-width:1.2 }
.plan figcaption { margin:15px auto 0; max-width:50ch }
.format { display:none }
@media(max-width:620px) {
  .room-photo figcaption span { width:100%; margin:0 }
  .plan figcaption { font-size:12px }
}

<?php foreach (($choices ?? []) as $i => $_): ?>
#plan<?= $i ?>:checked ~ svg .v<?= $i ?> { display:inline }
#plan<?= $i ?>:checked ~ .choice [for="plan<?= $i ?>"] { background:var(--selected); border-color:var(--accent) }
#plan<?= $i ?>:focus-visible ~ .choice [for="plan<?= $i ?>"] { outline:2px solid var(--gold); outline-offset:2px }
#opt<?= $i ?>:checked ~ .scene .v<?= $i ?> { opacity:1; visibility:visible }
#opt<?= $i ?>:checked ~ .note.v<?= $i ?> { display:flex }
#opt<?= $i ?>:checked ~ .choice [for="opt<?= $i ?>"] { background:var(--selected); border-color:var(--accent) }
#opt<?= $i ?>:focus-visible ~ .choice [for="opt<?= $i ?>"] { outline:2px solid var(--gold); outline-offset:2px }
<?php endforeach; ?>
@media(prefers-reduced-motion:no-preference) {
  .choice label { transition:background .22s }
  .view { transition:opacity .23s ease,visibility .23s }
}
.copy { max-width:685px; margin:auto; padding-bottom:20px }
.copy strong { font-weight:500; color:var(--gold) }
h2 { font-size:clamp(33px,4vw,43px); margin:1.25em 0 .46em }
.copy h2:first-child { margin-top:0 }
.line { border-top:1px solid var(--line); padding-top:42px }
blockquote { padding-left:24px; border-left:2px solid var(--accent); font-size:clamp(25px,3vw,31px); line-height:1.22; margin:35px 0; color:var(--gold) }
.read { font-size:14px; letter-spacing:.06em; text-transform:uppercase; display:inline-block; text-decoration:none; border-bottom:1px solid var(--gold); padding-bottom:5px; margin:12px 0 25px }
main nav { margin:0 0 25px }
footer { border-top:1px solid var(--line); padding:27px 0 43px }
@media(max-width:900px) {
  .lead { grid-template-columns:1fr; gap:26px; padding:38px 0 33px }
  article { max-width:685px; margin:auto }
  .intro { max-width:64ch; font-size:16px }
  h1 { font-size:clamp(38px,6.5vw,52px); margin:14px 0 18px }
  header small { display:none }
  .brand { font-size:29px }
  header { padding:20px 0 }
  nav { gap:18px }
  .line { padding-top:32px }
}
@media(max-width:620px) {
  header { display:block; text-align:center; padding-bottom:6px }
  nav { gap:12px; justify-content:space-evenly }
  nav a { font-size:13px }
  body { font-size:16px; line-height:1.65 }
  .cap { font-size:10px }
  .intro { font-size:15px }
  .lead { padding:28px 0 26px; gap:22px }
  .choice label { font-size:clamp(11px,3.2vw,14px); overflow-wrap:anywhere; text-align:center }
  .choice { gap:5px }
  .note { gap:5px 10px; font-size:13px }
  legend { font-size:12px }
  .read { font-size:12px }
  blockquote { padding-left:15px; margin:26px 0 }
  footer { font-size:10px }
  .scene { margin:0 -1.5vw 11px }
}
[hidden] {display:none!important}
.mast {display:flex;align-items:center;justify-content:space-between;gap:30px;padding:clamp(32px,5vw,65px) 0 32px}
.mast h1 {font-size:clamp(66px,8vw,112px);margin:0;font-style:italic;color:var(--gold);line-height:1.04}
.mast p {max-width:38ch;color:var(--quiet);margin:0;font-size:clamp(15px,1.6vw,18px)}
.filters {display:flex;flex-wrap:wrap;gap:8px;margin:0 0 32px}
.filters button {font:inherit;font-size:14px;line-height:1.2;min-height:42px;border-radius:24px;background:none;color:var(--ink);border:1px solid var(--line);cursor:pointer;padding:7px 20px}
.filters button:hover {border-color:var(--gold)}
.filters [aria-pressed=true] {background:var(--ink);color:var(--bg);border-color:var(--ink)}
.entries,.more-stories {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:46px 28px;margin-bottom:72px}
.entry {display:block;text-decoration:none}
.entry.feature {grid-column:1/-1;display:grid;grid-template-columns:1.3fr 1fr;align-items:center;gap:5%;padding-bottom:42px;border-bottom:1px solid var(--line)}
.entry h2 {font-size:clamp(26px,2.5vw,33px);margin:8px 0 0;line-height:1.08}
.entry.feature h2 {font-size:clamp(36px,3.45vw,51px)}
.feature p {font-size:15px;line-height:1.65;color:var(--quiet);margin:17px 0 8px}
.feature .read {font-size:12px;margin-bottom:0}
.topic {display:block;margin-top:19px;font-size:11px;letter-spacing:.16em;text-transform:uppercase;color:var(--gold)}
.feature .topic {margin-top:0}
/* Journal scene styles */
.plate {display:block;position:relative;aspect-ratio:3/2;overflow:hidden;border-radius:9px;background:var(--line);isolation:isolate}
.wall-tile {position:absolute;display:block;width:200%;height:200%;max-width:none;left:0;top:0}
.t1,.t3 {left:-100%}.t2,.t3 {top:-100%}
.plate,.room-wall,.view {container-type:inline-size}
.canvas {
  position:absolute;display:block;isolation:isolate;overflow:hidden;transform-origin:50% 100%;
  box-shadow:var(--edge,0px) 0 .1cqw #554435,0 .18cqw .35cqw #24190f59,
    var(--dx) var(--dy) 1.05cqw #28170752;
}
.canvas.round {border-radius:50%}
.canvas.arch {border-radius:50% 50% 0 0 / var(--curve) var(--curve) 0 0}
/* Clip the artwork and the blended light together, keeping the shadow outside. */
.canvas .surface {position:absolute;inset:0}
.canvas.round .surface {clip-path:circle(50%)}
.canvas.arch .surface {clip-path:inset(0 round 50% 50% 0 0 / var(--curve) var(--curve) 0 0)}
.canvas .pigment {display:block;width:100%;height:100%;filter:saturate(.97)}
.canvas .diffuse {position:absolute;inset:0;overflow:hidden;opacity:var(--direct);mix-blend-mode:multiply;pointer-events:none}
.canvas .light {position:absolute;inset:0;transform-origin:50% 100%}
.canvas .light img {position:absolute;display:block;max-width:none;filter:saturate(.09) brightness(var(--exposure)) blur(var(--blur))}
.canvas .light::after {content:"";position:absolute;inset:-50%;background:var(--spill,transparent);mix-blend-mode:screen}
.canvas .surface::after {content:"";position:absolute;inset:-50%;background:var(--spill,transparent);opacity:.18;mix-blend-mode:screen;pointer-events:none}
.canvas .glint {position:absolute;inset:0;overflow:hidden;mix-blend-mode:screen;opacity:.19;pointer-events:none}
.canvas .glint img {filter:grayscale(1) brightness(var(--threshold)) contrast(10) blur(.24cqw) sepia(.28)}
.canvas.angled {transform:scaleX(var(--axis)) perspective(var(--d)) rotateY(var(--yaw)) skewY(var(--tilt))}
.canvas.angled .light {transform:scaleX(var(--stretch)) perspective(var(--d)) rotateY(calc(-1 * var(--yaw))) skewY(calc(-1 * var(--tilt))) scaleX(calc(var(--stretch) / var(--axis)))}
/* End journal scene styles */
.story {max-width:760px;margin:0 auto;padding-top:clamp(32px,5vw,72px)}
.story .intro {max-width:630px;font-size:clamp(17px,1.75vw,20px);margin-bottom:32px}
.story .copy {max-width:none}
.story .copy>p,.story .copy>h2 {max-width:665px}
.story .copy>h2 {margin-top:1.1em}
.story .copy>h2:first-child {border-top:1px solid var(--line);padding-top:32px}
.example {margin:32px 0 40px;scroll-margin-top:24px}
.example .choice {margin-top:12px}
.example .legend {font-size:15px;margin-top:12px}
.legend small {color:var(--quiet);margin-left:8px;white-space:nowrap}
.example figcaption {margin-top:4px}
.sample {display:block}
.example input~.alternatives .sample,.example input~.legend {display:none}
<?php foreach ([0,1,2] as $j): ?>
.example input:nth-of-type(<?= $j+1 ?>):checked~.alternatives .v<?= $j ?>,.example input:nth-of-type(<?= $j+1 ?>):checked~.legend.v<?= $j ?> {display:block}
.example input:nth-of-type(<?= $j+1 ?>):checked~.choice label:nth-child(<?= $j+1 ?>) {background:var(--selected);border-color:var(--accent)}
.example input:nth-of-type(<?= $j+1 ?>):focus-visible~.choice label:nth-child(<?= $j+1 ?>) {outline:2px solid var(--gold);outline-offset:2px}
<?php endforeach; ?>
.more-stories {grid-template-columns:repeat(2,minmax(0,1fr));max-width:820px;margin:0 auto 52px;gap:24px;padding-top:25px;border-top:1px solid var(--line)}
.more-stories>div {grid-column:1/-1;display:flex;justify-content:space-between;align-items:center}
.more-stories>div a {font-size:14px}
.more-stories>div h2 {margin:0;font-size:34px}
.story .plan svg {max-width:560px;margin:0 auto}
.story .plan text {font-size:12px}
.plan .hint {fill:var(--gold)}
.plan .faint {stroke:var(--accent);stroke-dasharray:3 3}
@media(max-width:950px){
 .entries {grid-template-columns:repeat(2,minmax(0,1fr))}
 .entry.feature {grid-template-columns:1fr 1fr;gap:24px}
 .feature p {display:none}
}
@media(max-width:680px){
 .mast {display:block;padding:24px 0}
 .mast p {margin-top:12px}
 .filters {gap:6px;margin-bottom:24px}
 .filters button {font-size:13px;min-height:38px;padding-inline:13px}
 .entries,.entry.feature,.more-stories {display:block;margin-bottom:32px}
 .entry,.entry.feature {margin-bottom:32px;padding-bottom:0;border:0}
 .entry .entry-copy .topic {margin-top:14px;font-size:10px}
 .entry h2,.entry.feature h2 {font-size:30px}
 .feature .read {display:none}
 .story h1 {font-size:clamp(36px,8vw,43px)}
 .story .cap {font-size:9px;letter-spacing:.1em}
 .story .cap span {margin-inline:9px;width:21px}
 .story .intro {margin-bottom:25px;font-size:16px}
 .story .copy>h2:first-child {padding-top:24px}
 .more-stories>div {margin-bottom:22px}
 .more-stories>div h2 {font-size:29px}
 .story .plan {padding:14px 5px}
 .example .legend {font-size:14px}
 .example legend {font-size:13px}
}
</style></head>
<body>
<header><a class="brand" href="/"><?= esc($author) ?></a>
<nav aria-label="Разделы">
  <a href="/#works">Картины</a>
  <a href="/?journal" <?= $listing ? 'aria-current="page"' : '' ?>>Журнал</a>
  <a href="/#about">Обо мне</a>
</nav><small>Об искусстве дома</small></header>
<main>
<?php if ($listing): journalList($articles, $works, $quick);
elseif (isset($issue[$key])): journalStory($post,$heading,$works,$author,$key);
else: ?>
<article>
<div class="lead">
  <div><div class="cap"><?= sprintf('%02d', $number) ?><span></span><?= esc($post['tag']) ?></div>
  <h1><?= $heading ?></h1><p class="intro"><?= esc($post['intro']) ?></p></div>
  <fieldset>
  <legend><?= esc($post['choose']) ?></legend>
  <?php foreach ($choices as $i => $option): ?>
  <input type="radio" name="view" id="opt<?= $i ?>" <?= $post['default'] === $i ? 'checked' : '' ?>>
  <?php endforeach; ?>
  <div class="scene">
  <?php foreach ($choices as $i => [$slug, $room, $label]):
      $w = $works[$slug];
      $v = $sofa['variants'][$room];
      $scale = ($v['r'] - $v['l']) / $sofa['ref'];
      $wall = ['bg'=>$v['img'], 'width'=>1264, 'height'=>848,
               'light'=>['exposure'=>[0=>1.16, 1=>1.38, 3=>3.2][$room] ?? 1.1, 'shadow'=>[4,5]]];
      $priority = $i === $post['default'] ? 'high' : 'low';
  ?>
    <div class="view v<?= $i ?>">
      <img class="bg" src="<?= esc($v['img']) ?>" alt="" fetchpriority="<?= $priority ?>">
      <?php $margin = $slug === $cover['slug'] ? ($post['photos'][$post['cover']['photo']]['frameMargin'] ?? 0) : 0;
      litCanvas($w, $w['wallImg'] ?? $w['img'], $w['story'], $wall,
          ($v['l'] + $v['r'])/2, $v['top'] - $sofa['gap']*$scale, $scale, '', $margin); ?>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="choice" style="--count:<?= count($choices) ?>">
    <?php foreach ($choices as $i => $option): ?>
    <label for="opt<?= $i ?>"><?= esc($option[2]) ?></label>
    <?php endforeach; ?>
  </div>
  <?php foreach ($choices as $i => [$slug]):
      $w = $works[$slug];
      $size = $w['shape'] === 'round' ? 'Ø ' . $w['w'] : $w['w'] . ' × ' . $w['h'];
  ?>
  <div class="note v<?= $i ?>"><a href="/?art=<?= esc($slug) ?>">«<?= esc($w['title']) ?>»</a>
    <small><?= esc($size) ?> см · <?= $w['status'] === 'archive' ? 'Архив · на заказ' : 'В наличии' ?></small></div>
  <?php endforeach; ?>
  </fieldset>
</div>
<div class="line"><section class="copy">
<?php foreach ($post['body'] as [$tag, $text]):
    if ($tag === 'photo' && isset($post['photos'][$text])) {
        $photo = $post['photos'][$text];
        articleRoom($photo, $works[$photo['slug']]);
        continue;
    }
    if ($tag === 'diagram') {
        if ($text === 'sofa') sofaDrawing($choices, $works, $sofa);
        if ($text === 'arch') windowDrawing();
        continue;
    }
    if (!in_array($tag, ['p', 'h2', 'blockquote'], true)) continue; ?>
  <<?= $tag ?>><?= articleText($text, $works) ?></<?= $tag ?>>
<?php endforeach; ?>
<a class="read" href="/?gallery=<?= esc($post['gallery']) ?>"><?= esc($gallery['title']) ?> ↗</a>
</section></div>
</article>
<?php endif; ?>
<?php if (!$listing):
    $related = $post['room']['related'] ?? [
        'kartiny-dlya-gostinoy'=>['bolshaya-kartina-v-malenkoy-komnate','primerit-kartinu-po-foto'],
        'kartiny-s-zolotom'=>['bezhevaya-gostinaya','bliki-na-kartine'],
        'kartiny-s-ptitsami'=>['dekor-komoda-v-prihozhey','kartiny-vdol-lestnitsy']
    ][$post['gallery']]; ?>
<section class="more-stories">
  <div><h2>Читайте дальше</h2><a href="/?journal">Весь журнал →</a></div>
  <?php foreach ($related as $slug) if (isset($articles[$slug])) journalCard($slug,$articles[$slug],$works,$quick); ?>
</section>
<?php endif; ?>
</main>
<footer><a href="/#contact">Связаться с Ангелиной</a><a href="/">Каталог картин ↗</a></footer>
</body></html>
<?php
    return true;
}

// The legal pages work without JavaScript or analytics, including from the cookie notice.
function infoPage($html, $page, $currency) {
    $russian = $currency === 'RUB';
    $privacy = $page === 'privacy';
    $title = $privacy ? 'Политика конфиденциальности' : 'Заказ, доставка и возврат';
    preg_match('~<style id="site-fonts">.*?</style>~s', $html, $fonts);
    preg_match('~<script id="initial-theme">.*?</script>~s', $html, $theme);
    ?>
<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,follow">
<meta name="referrer" content="no-referrer">
<title><?= esc($title) ?> — Ангелина Маевская</title>
<?= $theme[0] ?? '' ?>
<?= $fonts[0] ?? '' ?>
<style>
:root { color-scheme:light; --paper:#F5F2EE; --text:#2B2622; --line:#DDD6CE; --muted:#70665F }
:root[data-theme=dark] { color-scheme:dark; --paper:#191816; --text:#F5F0E8; --line:#423D36; --muted:#BEB6AA }
body { margin:auto; padding:0 clamp(18px,5vw,54px) 48px; max-width:740px; background:var(--paper); color:var(--text); font:400 16px/1.65 Manrope,system-ui,sans-serif; overflow-wrap:anywhere }
a { color:inherit; text-underline-offset:4px; text-decoration-thickness:1px }
header,footer,nav { display:flex; flex-wrap:wrap; align-items:center; gap:8px 20px; font-size:14px }
header,footer { justify-content:space-between; padding:22px 0; border-bottom:1px solid var(--line) }
header a:first-child { font:400 26px/1.3 "Great Vibes",cursive; text-decoration:none }
h1,h2 { font-family:"Cormorant Garamond",Georgia,serif; font-weight:400; line-height:1.08; text-wrap:balance; hyphens:auto }
h1 { margin:32px 0 12px; font-size:clamp(30px,7.5vw,54px) }
h2 { margin:36px 0 12px; font-size:clamp(27px,5.7vw,34px); scroll-margin-top:18px }
p { margin:0 0 13px }
small,nav,footer,.ig-note { color:var(--muted) }
.ig-note { font-size:smaller }
.ig-mark { color:#B0915E; font-weight:600 }
:root[data-theme=dark] .ig-mark { color:#D6B47C }
nav { margin:18px 0 26px }
footer { margin-top:40px; border-top:1px solid var(--line); border-bottom:0 }
@media print { :root[data-theme] { --text:black; --paper:white; --muted:#333 } body { font-size:11pt } header,footer,nav {display:none} h2 {break-after:avoid} p {orphans:3; widows:3} }
</style>
</head><body>
<header><a href="/">Ангелина Маевская</a><a href="/#works">К картинам</a></header>
<main>
<h1><?= esc($title) ?></h1>
<small>Обновлено 24 декабря 2026 года</small>
<?php if ($privacy): ?>
<nav aria-label="Содержание"><a href="#orders">Переписка</a><a href="#analytics">Cookie и статистика</a><a href="#rights">Ваши права</a></nav>
<p>За обработку данных на majewska-art.by отвечает Маевская Ангелина Василиевна, г. Могилёв, Республика Беларусь. Связаться со мной можно по телефону <a href="tel:+375297229830">+375 29 722-98-30</a> или в <a href="https://t.me/majewska_art">Telegram</a>.</p>
<h2 id="orders">Обсуждение картины и доставка</h2>
<p>Кнопки «Купить» и «Заказать» открывают Telegram с текстом о выбранной картине. Вы можете изменить его или закрыть окно. Сообщение отправляете вы. Формы для ввода адреса, паспорта и банковских данных на сайте нет.</p>
<p>Для первого обращения достаточно названия работы и города. Когда вы пишете мне, я вижу доступные в мессенджере сведения профиля и то, что вы присылаете. Использую их для ответа и согласования заказа. Для доставки могут понадобиться имя получателя, телефон и пункт выдачи или адрес. Перевозчику нужны только данные для передачи картины.</p>
<p>Если вы решите заказать картину, использую эти сведения для заключения и исполнения договора. Сохраняю их на время исполнения заказа и рассмотрения связанных с ним требований, а при обязанности по закону — в течение установленного срока. Я не использую эти сведения для рекламных рассылок. Публикацию фото или отзыва согласую с вами отдельно.</p>
<?php if ($russian): ?>
<h2 id="russia">Если вы обращаетесь из России</h2>
<p>В переписке пока обсуждаем картину, город, стоимость и сроки. Не отправляйте полный адрес, данные получателя и документы в первом сообщении. До оформления доставки нужно согласовать способ передачи данных и сообщить, кому и для чего они понадобятся. На сайте нет отдельной формы сбора данных получателей из России.</p>
<?php endif; ?>
<h2>Примерка и фото комнаты</h2>
<p>При примерке браузер обрабатывает выбранное фото и изображение с камеры на вашем устройстве. Сайт не загружает их на сервер и не передаёт в статистику. Доступ к камере можно отозвать в настройках браузера.</p>
<p>Перед отправкой снимка для подбора картины уберите из кадра людей, личные вещи и документы. Снимок нужен только для подбора и согласования эскиза. Когда подбор завершён, его можно удалить из переписки. Вы можете попросить меня удалить мою копию.</p>
<h2>Что нужно для работы сайта</h2>
<p>Браузер передаёт серверу IP-адрес и технические сведения запроса, в том числе адрес страницы, время и тип браузера. Они нужны для выдачи страниц и защиты сайта. У хостинга могут оставаться технические журналы. Для выбора валюты и условий доставки сервер определяет страну по IP-адресу без обращения к внешнему сервису геолокации. При использовании VPN результат может отличаться от вашего местоположения.</p>
<p>Тема, настройка анимации и избранные картины сохраняются в локальном хранилище браузера до изменения или очистки данных сайта. Эти функции доступны и при отказе от статистики.</p>
<?php if ($currency !== 'BYN'): ?>
<p>Последняя котировка для расчёта цен сохраняется в браузере до обновления или очистки данных. Для обновления курса браузер запрашивает у api.nbrb.by котировку на вторник. Сервер банка при этом видит IP-адрес и технические сведения запроса. Сайт не передаёт ему cookie, адрес просмотренной страницы, сведения о картине или заказе.</p>
<?php endif; ?>
<h2 id="analytics">Cookie и Яндекс Метрика</h2>
<p>Разрешение на статистику добровольное. Оно действует 180 дней с момента выбора или до отзыва. При отказе каталог, примерка и связь со мной остаются доступны. Сайт запоминает решение, его дату и версию уведомления в этом браузере на 180 дней. После истечения срока предлагается выбрать заново.</p>
<p>Только после разрешения загружается счётчик Яндекс Метрики № 115357610. Он помогает понять, какие картины чаще открывают, примеряют и по каким нажимают «Купить» или «Заказать». Нажатие не подтверждает покупку. Вебвизор, карта кликов и отслеживание внешних ссылок в коде сайта отключены.</p>
<p>При включении статистики браузер передаёт ООО «Яндекс» (Россия) технические сведения, в том числе IP-адрес, идентификаторы браузера, сведения об устройстве, странице, источнике перехода и времени визита. Для событий передаются действие, раздел, название, размер и код работы. Доступа к переписке и адресу доставки у счётчика нет.</p>
<p>Метрика записывает и считывает cookie и данные локального хранилища, связывает события визита и формирует отчёты. Например, файл _ym_uid различает посетителей и может храниться до года, _ym_isad — до 20 часов. Сроки отдельных файлов отличаются от срока вашего разрешения. Подробности приведены в <a href="https://yandex.ru/support/metrica/ru/general/cookie-usage">перечне cookie</a> и <a href="https://yandex.ru/legal/confidential/">политике Яндекса</a>.</p>
<h2 id="rights">Как изменить выбор и защитить свои права</h2>
<p>Откройте <a href="/#stats-settings">«Настройки статистики»</a> и нажмите «Отказаться». Сайт остановит сбор статистики в этом браузере и удалит доступные ему файлы Метрики и её записи в хранилище браузера. Отзыв не удаляет уже сформированные отчёты. Для очистки оставшихся файлов используйте настройки браузера. Если вы очистите все данные сайта, он снова спросит о вашем выборе.</p>
<p>Вы можете узнать, какие ваши данные обрабатываются, кому они переданы, попросить об их исправлении, прекращении обработки или удалении, отозвать согласие и обжаловать действия в уполномоченный орган или суд. Если информация нужна для исполнения договора или её хранения требует закон, удаление может быть ограничено.</p>
<p>Чтобы уточнить порядок подачи заявления, позвоните по номеру <a href="tel:+375297229830">+375 29 722-98-30</a> или напишите в <a href="https://t.me/majewska_art">Telegram</a>. Скан паспорта в чат не присылайте.</p>
<h2>Сторонние сервисы</h2>
<p>При переходе в <a href="https://telegram.org/privacy">Telegram</a> или <a href="https://privacycenter.instagram.com/policy/"<?= $russian ? ' ' . IG_DESCRIPTION : '' ?>>Instagram<?= $russian ? IG_MARK : '' ?></a> сервисы обрабатывают данные по своим правилам. Использование внешних сервисов и доставка в другую страну могут включать передачу сведений за границу. Сроки хранения копий у самих сервисов определяются их правилами.</p>
<?= $russian ? IG_NOTE : '' ?>
<?php else: ?>
<nav aria-label="Содержание"><a href="#order">Оформление</a><a href="#delivery">Доставка</a><a href="#returns">Отмена и возврат</a><a href="#damage">Повреждения</a></nav>
<p>Я Ангелина Маевская, художница<?= $russian ? '' : ' из Могилёва' ?>. Продаю свои работы и пишу картины на заказ. По любому вопросу можно написать в <a href="https://t.me/majewska_art">Telegram</a> или позвонить по номеру <a href="tel:+375297229830">+375 29 722-98-30</a>.</p>
<h2 id="order">Как оформить заказ</h2>
<p>Выберите картину и нажмите «Купить» или «Заказать». Откроется черновик сообщения в Telegram. Для начала достаточно названия картины и города. Нажатие кнопки ничего не списывает и не отправляет сообщение автоматически.</p>
<p>Для готовой работы я подтвержу наличие, материал, размер и цену. Для повтора или нового сюжета мы согласуем эскиз, размер, оттенки, сроки и стоимость. Каждую картину пишу вручную, поэтому повтор может отличаться деталями. Примерка помогает оценить размер и сочетание цветов, которые зависят от освещения и экрана.</p>
<p>До оформления заказа я укажу в переписке итоговую сумму и валюту оплаты, стоимость доставки, порядок расчёта, дату готовности и срок передачи картины. Проверьте эти условия и подтвердите их в ответном сообщении. Сохраните переписку.</p>
<h2>Оплата и срок работы</h2>
<p>Для картины на заказ предоплата составляет 10% от согласованной цены картины, остаток — при получении. Обычно на работу уходит 2–3 недели. Время в пути учитываем отдельно. Если картина нужна к определённой дате, сообщите об этом до согласования заказа.</p>
<?php if ($russian): ?>
<p>Цены в рублях ориентировочные. Итоговую сумму и способ оплаты согласуем в переписке до оформления заказа. Не сообщайте коды из СМС и данные карты.</p>
<?php elseif ($currency === 'USD'): ?>
<p>Цены в долларах США указаны для ориентира. Возможность доставки в вашу страну, итоговую сумму и валюту оплаты обсудим до оформления заказа. Не сообщайте коды из СМС и данные карты.</p>
<?php else: ?>
<p>Оплату через ЕРИП или переводом на карту согласуем заранее. В Могилёве возможна оплата наличными при получении. Не сообщайте коды из СМС и данные карты.</p>
<?php endif; ?>
<h2 id="delivery">Сколько стоит доставка</h2>
<p>Подарочная упаковка и деревянный кейс входят в цену картины. <?php if ($russian): ?>Для доставки по России подберём подходящего перевозчика в переписке.<?php else: ?>В Могилёве передам её лично и бесплатно. В Минск и другие города Беларуси отправляю картины Европочтой или курьерской службой.<?php endif; ?></p>
<p><?= $russian ? 'Доставка' : 'За пределами Могилёва доставка' ?> оплачивается отдельно. При расчёте учитываем тариф перевозчика, город, размеры и вес упакованной картины и способ получения. Стоимость и срок доставки согласуем для каждого заказа отдельно. До подтверждения заказа уточним, кому и когда платить и к какой дате вы получите картину. Если возникнет задержка, сообщу об этом и согласуем решение.</p>
<h2 id="returns">Как отменить заказ или вернуть картину</h2>
<p>Напишите в <a href="https://t.me/majewska_art">Telegram</a> или позвоните по номеру <a href="tel:+375297229830">+375 29 722-98-30</a>. Назовите работу, дату заказа или получения и сообщите, чего вы хотите — отменить заказ, обменять или вернуть картину. Я сообщу адрес и способ передачи. Сохраните подтверждение покупки и отправки.</p>
<?php if (!$russian): ?>
<p><strong>Готовая работа в Беларуси.</strong> До передачи картины, выбранной по описанию, можно отказаться от заказа. Закон может предусматривать возмещение необходимых расходов на его исполнение. Для качественной картины, которой не пользовались и которая сохранила свои свойства, общий срок обращения за обменом — 14 дней с момента передачи. Если подходящей замены нет, можно потребовать возврата денег. Право на прямой возврат в предусмотренных законом случаях сохраняется.</p>
<?php else: ?>
<p><strong>Дистанционная покупка в России.</strong> Если применяется российское законодательство о дистанционной продаже, от качественного товара можно отказаться до передачи и в течение 7 дней после. Если при доставке письменно не предоставили информацию о порядке и сроках возврата, срок составляет 3 месяца. Важно сохранить товарный вид и потребительские свойства. При отсутствии документа о покупке можно использовать другие доказательства.</p>
<p>Вернуть картину можно в том числе через службу доставки. При таком отказе от качественного товара по российским правилам покупатель несёт расходы и риск обратной перевозки. Возврат уплаченной суммы производится в течение 10 дней с даты требования за вычетом расходов продавца на доставку возвращённого товара от покупателя, если они возникли.</p>
<?php endif; ?>
<p><strong>Работа на заказ.</strong> Если решите отменить заказ, свяжитесь со мной как можно раньше. При отказе от договора на выполнение работы учитываются фактически понесённые расходы, которые можно подтвердить.<?php if (!$russian): ?> По применимым белорусским правилам сумма предоплаты сверх этих расходов возвращается в течение 14 дней с даты требования, если мы не договорились о более коротком сроке.<?php endif; ?></p>
<?php if ($russian): ?>
<p>Для качественного товара по российским правилам исключение из права отказа при дистанционной продаже возможно, если вещь имеет индивидуально определённые свойства и может использоваться исключительно этим покупателем. Одного факта ручной работы для этого недостаточно.</p>
<?php endif; ?>
<h2 id="damage">Если картина повреждена или есть недостаток</h2>
<p>По возможности осмотрите упаковку при получении, сфотографируйте повреждение и попросите перевозчика составить акт. Свяжитесь со мной, даже если у вас нет фото или видео распаковки. В зависимости от обстоятельств вы вправе требовать устранения недостатка, замены, уменьшения цены или возврата денег.</p>
<p>Ограничения для возврата качественной работы не распространяются на претензии по недостаткам. Обязательные права покупателя по применимому закону сохраняются.</p>
<p>Продавец — Маевская Ангелина Василиевна, г. Могилёв, Республика Беларусь. <a href="tel:+375297229830">+375 29 722-98-30</a> · <a href="https://t.me/majewska_art">Telegram</a></p>
<?php endif; ?>
</main>
<footer><a href="/#contact">Связаться с Ангелиной</a>
<?php if ($privacy): ?><a href="/?info=terms">Заказ и возврат</a><?php else: ?><a href="/?info=privacy">Политика конфиденциальности</a><?php endif; ?></footer>
</body></html>
<?php
}

$html = file_get_contents(__DIR__ . '/index.html');
$currency = visitorCurrency($_SERVER);
$info = $_GET['info'] ?? '';
if ($info === 'terms' || $info === 'privacy') {
    infoPage($html, $info, $currency);
    exit;
}
if (isset($_GET['journal']) && !isset($_GET['article']) && !isset($_GET['art']) && !isset($_GET['gallery']) && !isset($_GET['collection'])) {
    articlePage($html, null);
    exit;
}
if (isset($_GET['article']) && !isset($_GET['art']) && !isset($_GET['gallery']) && !isset($_GET['collection'])) {
    $key = $_GET['article'];
    if (is_string($key) && preg_match('/^[a-z0-9-]+$/D', $key) && articlePage($html, $key)) exit;
    http_response_code(404);
    echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>Статья не найдена</title><p>Статья не найдена. <a href="/">Открыть каталог</a></p></html>';
    exit;
}
if ($currency !== 'BYN') $html = regionalPage($html, $currency);
// Give the portrait link a separate social preview without changing the SEO canonical.
if (!isset($_GET['art']) && ($_GET['share'] ?? '') === 'angelina') {
    $html = str_replace(
        '<meta property="og:url" content="https://majewska-art.by/">',
        '<meta property="og:url" content="https://majewska-art.by/?share=angelina">',
        $html
    );
}
echo sitePage($html, $_GET['art'] ?? '', $_GET['collection'] ?? '', $_GET['gallery'] ?? '', $currency);
