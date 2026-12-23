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

// Inline only the requested work. File hashes keep previews tied to the exact original.
function artPreview($src) {
    $previews = [
    // artwork-previews:start
        'media/wall-67aa24c4f97a6c519263.webp' => 'media/quick-830d6d6159e83709494d.webp',
        'media/wall-b2579b81092edae51a47.webp' => 'media/quick-763e9f3792a0d75924de.webp',
        'media/work-01b8e3a0726253cc6462.webp' => 'media/quick-5f94b81401f915cbac1f.webp',
        'media/work-0b4758ea4e45f5d66370.webp' => 'media/quick-a0d7e6cf2a25a2eb5cf8.webp',
        'media/work-11de44e2c63da673f4f5.webp' => 'media/quick-2d2a45522cf30979a1fa.webp',
        'media/work-296d0da3a97161751dbc.webp' => 'media/quick-7b156717b43949e49c64.webp',
        'media/work-5131c8da9e6d31e85d51.webp' => 'media/quick-832a47ab087582808001.webp',
        'media/work-518ee58620babee63894.webp' => 'media/quick-2104c9ec67e7c0ea1b99.webp',
        'media/work-5ffb4b9b255896cd7f27.webp' => 'media/quick-0f069a3427101acf874a.webp',
        'media/work-6886a7287606505e9efc.webp' => 'media/quick-45b3c11446d573910152.webp',
        'media/work-7dcbe1245ce92f2d3840.webp' => 'media/quick-2ce5443b5eb1250ad05d.webp',
        'media/work-88928dafaf1d44c3ea7c.webp' => 'media/quick-3649f66dbdb4decf8282.webp',
        'media/work-99ec09a1001b9ee0efd5.webp' => 'media/quick-7c84f1bbd2450936c7eb.webp',
        'media/work-a5ebcb46c702888b86da.webp' => 'media/quick-4b9bb7dcd9db884fb13a.webp',
        'media/work-a96967cd3f648fd61e13.webp' => 'media/quick-a67bbc9e1ba04289431d.webp',
        'media/work-b2667d0cfc7556e846f5.webp' => 'media/quick-82ec12fd7cd1a7a217d2.webp',
        'media/work-b6399ae9b8f63f74afa0.webp' => 'media/quick-d7dbc8c262482c9fea0e.webp',
        'media/work-bb78278807d6b0906589.webp' => 'media/quick-16930107490cceb8b3ab.webp',
        'media/work-bdecbe4710d5ab597554.webp' => 'media/quick-806d21980274cd9113fe.webp',
        'media/work-d39251e23581294672a5.webp' => 'media/quick-b43770f889746828f171.webp',
        'media/work-d5aac471b8930e94bdc9.webp' => 'media/quick-9520f0f56e7cb3370010.webp',
        'media/work-d9fcf388c5f47940c3c8.webp' => 'media/quick-2f5b03bf05f12b364106.webp',
        'media/work-e0446ebac2432c30857f.webp' => 'media/quick-eff9be27bcd02958f747.webp',
        'media/work-e897341169fc2b52c6df.jpg' => 'media/quick-9cae65d143fdeb8b4ebc.webp',
        'media/work-eaec08aefb0abd09b6a8.webp' => 'media/quick-f6c8bdf9944e5e2b5eb4.webp',
    // artwork-previews:end
    ];
    if (!isset($previews[$src])) return '';
    $path = __DIR__ . '/' . $previews[$src];
    if (!is_readable($path)) return '';
    $bytes = file_get_contents($path);
    if (!$bytes) return '';
    return '<meta name="art-preview" content="data:image/webp;base64,' . base64_encode($bytes) . '">';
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
    if (!$shared && !$curated) $head .= "\n" . artPreview($src);
    $start = strpos($html, '<!-- social:start -->');
    $end = strpos($html, '<!-- social:end -->');
    if ($start === false || $end === false || $end < $start) return $html;
    $html = substr($html, 0, $start) . $head . "\n" . substr($html, $end + strlen('<!-- social:end -->'));
    return catalogueView($html, $works, $gallery['title'] ?? ($shared ? $title : $name),
        $shared || $curated, $gallery['description'] ?? '');
}

// The legal pages work without JavaScript or analytics, including from the cookie notice.
function infoPage($html, $page) {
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
small,nav,footer { color:var(--muted) }
nav { margin:18px 0 26px }
footer { margin-top:40px; border-top:1px solid var(--line); border-bottom:0 }
@media print { :root[data-theme] { --text:black; --paper:white; --muted:#333 } body { font-size:11pt } header,footer,nav {display:none} h2 {break-after:avoid} p {orphans:3; widows:3} }
</style>
</head><body>
<header><a href="/">Ангелина Маевская</a><a href="/#works">К картинам</a></header>
<main>
<h1><?= esc($title) ?></h1>
<small>Обновлено 23 декабря 2026 года</small>
<?php if ($privacy): ?>
<nav aria-label="Содержание"><a href="#orders">Переписка</a><a href="#analytics">Cookie и статистика</a><a href="#rights">Ваши права</a></nav>
<p>За обработку данных на majewska-art.by отвечает Маевская Ангелина Василиевна, г. Могилёв, Республика Беларусь. Связаться со мной можно по телефону <a href="tel:+375297229830">+375 29 722-98-30</a> или в <a href="https://t.me/majewska_art">Telegram</a>.</p>
<h2 id="orders">Обсуждение картины и доставка</h2>
<p>Кнопки «Купить» и «Заказать» открывают Telegram с текстом о выбранной картине. Вы можете изменить его или закрыть окно. Сообщение отправляете вы. Формы для ввода адреса, паспорта и банковских данных на сайте нет.</p>
<p>Для первого обращения достаточно названия работы и города. Когда вы пишете мне, я вижу доступные в мессенджере сведения профиля и то, что вы присылаете. Использую их для ответа и согласования заказа. Для доставки могут понадобиться имя получателя, телефон и пункт выдачи или адрес. Перевозчику нужны только данные для передачи картины.</p>
<p>Если вы решите заказать картину, использую эти сведения для заключения и исполнения договора. Сохраняю их на время исполнения заказа и рассмотрения связанных с ним требований, а при обязанности по закону — в течение установленного срока. Я не использую эти сведения для рекламных рассылок. Публикацию фото или отзыва согласую с вами отдельно.</p>
<h2 id="russia">Если вы обращаетесь из России</h2>
<p>В переписке пока обсуждаем картину, город, стоимость и сроки. Не отправляйте полный адрес, данные получателя и документы в первом сообщении. До оформления доставки нужно согласовать способ передачи данных и сообщить, кому и для чего они понадобятся. На сайте нет отдельной формы сбора данных получателей из России.</p>
<h2>Примерка и фото комнаты</h2>
<p>При примерке браузер обрабатывает выбранное фото и изображение с камеры на вашем устройстве. Сайт не загружает их на сервер и не передаёт в статистику. Доступ к камере можно отозвать в настройках браузера.</p>
<p>Перед отправкой снимка для подбора картины уберите из кадра людей, личные вещи и документы. Снимок нужен только для подбора и согласования эскиза. Когда подбор завершён, его можно удалить из переписки. Вы можете попросить меня удалить мою копию.</p>
<h2>Что нужно для работы сайта</h2>
<p>Браузер передаёт серверу IP-адрес и технические сведения запроса, в том числе адрес страницы, время и тип браузера. Они нужны для выдачи страниц и защиты сайта. У хостинга могут оставаться технические журналы. Регион для порядка цен определяется на сервере без запроса к внешнему сервису геолокации.</p>
<p>Тема, настройка анимации, избранные картины и последняя котировка сохраняются в локальном хранилище браузера до изменения или очистки данных сайта. Эти функции доступны и при отказе от статистики. Для обновления курса браузер запрашивает у api.nbrb.by котировку на вторник. Сервер Нацбанка Беларуси при этом видит IP-адрес и технические сведения запроса. Сайт не передаёт ему cookie, адрес просмотренной страницы, сведения о картине или заказе.</p>
<h2 id="analytics">Cookie и Яндекс Метрика</h2>
<p>Разрешение на статистику добровольное. Оно действует 180 дней с момента выбора или до отзыва. При отказе каталог, примерка и связь со мной остаются доступны. Сайт запоминает решение, его дату и версию уведомления в этом браузере на 180 дней. После истечения срока предлагается выбрать заново.</p>
<p>Только после разрешения загружается счётчик Яндекс Метрики № 115357610. Он помогает понять, какие картины чаще открывают, примеряют и по каким нажимают «Купить» или «Заказать». Нажатие не подтверждает покупку. Вебвизор, карта кликов и отслеживание внешних ссылок в коде сайта отключены.</p>
<p>При включении статистики браузер передаёт ООО «Яндекс» (Россия) технические сведения, в том числе IP-адрес, идентификаторы браузера, сведения об устройстве, странице, источнике перехода и времени визита. Для событий передаются действие, раздел, название, размер и код работы. Доступа к переписке и адресу доставки у счётчика нет.</p>
<p>Метрика записывает и считывает cookie и данные локального хранилища, связывает события визита и формирует отчёты. Например, файл _ym_uid различает посетителей и может храниться до года, _ym_isad — до 20 часов. Сроки отдельных файлов отличаются от срока вашего разрешения. Подробности приведены в <a href="https://yandex.ru/support/metrica/ru/general/cookie-usage">перечне cookie</a> и <a href="https://yandex.ru/legal/confidential/">политике Яндекса</a>.</p>
<h2 id="rights">Как изменить выбор и защитить свои права</h2>
<p>Откройте <a href="/#stats-settings">«Настройки статистики»</a> внизу сайта и нажмите «Отказаться». Сайт остановит сбор статистики в этом браузере и удалит доступные ему файлы Метрики и её записи в хранилище браузера. Отзыв не удаляет уже сформированные отчёты. Для очистки оставшихся файлов используйте настройки браузера. Если вы очистите все данные сайта, он снова спросит о вашем выборе.</p>
<p>Вы можете узнать, какие ваши данные обрабатываются, кому они переданы, попросить об их исправлении, прекращении обработки или удалении, отозвать согласие и обжаловать действия в уполномоченный орган или суд. Если информация нужна для исполнения договора или её хранения требует закон, удаление может быть ограничено.</p>
<p>Чтобы уточнить порядок подачи заявления, позвоните по номеру <a href="tel:+375297229830">+375 29 722-98-30</a> или напишите в <a href="https://t.me/majewska_art">Telegram</a>. Скан паспорта в чат не присылайте.</p>
<h2>Сторонние сервисы</h2>
<p>При переходе в <a href="https://telegram.org/privacy">Telegram</a> или <a href="https://privacycenter.instagram.com/policy/">Instagram</a> сервисы обрабатывают данные по своим правилам. Использование внешних сервисов и доставка в другую страну могут включать передачу сведений за границу. Сроки хранения копий у самих сервисов определяются их правилами.</p>
<?php else: ?>
<nav aria-label="Содержание"><a href="#order">Оформление</a><a href="#delivery">Доставка</a><a href="#returns">Отмена и возврат</a><a href="#damage">Повреждения</a></nav>
<p>Я Ангелина Маевская, художница из Могилёва. Продаю свои работы и пишу картины на заказ. По любому вопросу можно написать в <a href="https://t.me/majewska_art">Telegram</a> или позвонить по номеру <a href="tel:+375297229830">+375 29 722-98-30</a>.</p>
<h2 id="order">Как оформить заказ</h2>
<p>Выберите картину и нажмите «Купить» или «Заказать». Откроется черновик сообщения в Telegram. Для начала достаточно названия картины и города. Нажатие кнопки ничего не списывает и не отправляет сообщение автоматически.</p>
<p>Для готовой работы я подтвержу наличие, материал, размер и цену. Для повтора или нового сюжета мы согласуем эскиз, размер, оттенки, сроки и стоимость. Каждую картину пишу вручную, поэтому повтор может отличаться деталями. Примерка помогает оценить размер и сочетание цветов, которые зависят от освещения и экрана.</p>
<p>До оформления заказа я укажу в переписке итоговую сумму и валюту оплаты, стоимость доставки, порядок расчёта, дату готовности и срок передачи картины. Проверьте эти условия и подтвердите их в ответном сообщении. Сохраните переписку.</p>
<h2>Оплата и срок работы</h2>
<p>Для картины на заказ предоплата составляет 10% от согласованной цены картины, остаток — при получении. Обычно на работу уходит 2–3 недели. Время в пути учитываем отдельно. Если картина нужна к определённой дате, сообщите об этом до согласования заказа.</p>
<p>Оплату через ЕРИП или переводом на карту согласуем заранее. В Могилёве возможна оплата наличными при получении. Не сообщайте коды из СМС и данные карты.</p>
<h2 id="delivery">Сколько стоит доставка</h2>
<p>Подарочная упаковка и деревянный кейс входят в цену картины. В Могилёве передам её лично и бесплатно. По Беларуси возможна отправка Европочтой или курьерской службой. Для России подберём подходящего перевозчика в переписке.</p>
<p>За пределами Могилёва доставка оплачивается отдельно. При расчёте учитываем тариф перевозчика, город, размеры и вес упакованной картины и способ получения. Стоимость и срок доставки согласуем для каждого заказа отдельно. До подтверждения заказа уточним, кому и когда платить и к какой дате вы получите картину. Если возникнет задержка, сообщу об этом и согласуем решение.</p>
<h2 id="returns">Как отменить заказ или вернуть картину</h2>
<p>Напишите в <a href="https://t.me/majewska_art">Telegram</a> или позвоните по номеру <a href="tel:+375297229830">+375 29 722-98-30</a>. Назовите работу, дату заказа или получения и сообщите, чего вы хотите — отменить заказ, обменять или вернуть картину. Я сообщу адрес и способ передачи. Сохраните подтверждение покупки и отправки.</p>
<p><strong>Готовая работа в Беларуси.</strong> До передачи картины, выбранной по описанию, можно отказаться от заказа. Закон может предусматривать возмещение необходимых расходов на его исполнение. Для качественной картины, которой не пользовались и которая сохранила свои свойства, общий срок обращения за обменом — 14 дней с момента передачи. Если подходящей замены нет, можно потребовать возврата денег. Право на прямой возврат в предусмотренных законом случаях сохраняется.</p>
<p><strong>Дистанционная покупка в России.</strong> Если применяется российское законодательство о дистанционной продаже, от качественного товара можно отказаться до передачи и в течение 7 дней после. Если при доставке письменно не предоставили информацию о порядке и сроках возврата, срок составляет 3 месяца. Важно сохранить товарный вид и потребительские свойства. При отсутствии документа о покупке можно использовать другие доказательства.</p>
<p>Вернуть картину можно в том числе через службу доставки. При таком отказе от качественного товара по российским правилам покупатель несёт расходы и риск обратной перевозки. Возврат уплаченной суммы производится в течение 10 дней с даты требования за вычетом расходов продавца на доставку возвращённого товара от покупателя, если они возникли.</p>
<p><strong>Работа на заказ.</strong> Если решите отменить заказ, свяжитесь со мной как можно раньше. При отказе от договора на выполнение работы учитываются фактически понесённые расходы, которые можно подтвердить. По применимым белорусским правилам сумма предоплаты сверх этих расходов возвращается в течение 14 дней с даты требования, если мы не договорились о более коротком сроке.</p>
<p>Для качественного товара по российским правилам исключение из права отказа при дистанционной продаже возможно, если вещь имеет индивидуально определённые свойства и может использоваться исключительно этим покупателем. Одного факта ручной работы для этого недостаточно.</p>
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
$info = $_GET['info'] ?? '';
if ($info === 'terms' || $info === 'privacy') {
    infoPage($html, $info);
    exit;
}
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
