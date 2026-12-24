<?php
// Hostfly serves this entry point before index.html. The JSON catalogue and
// default homepage metadata stay in the static page, including for local use.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, max-age=0, must-revalidate');
header('X-LiteSpeed-Cache-Control: no-cache');

// Trust the web server's GeoIP environment when available. Never accept a country
// or client IP from user-controlled HTTP headers or URL parameters.
function isRussianVisit($server) {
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

// Insert the notice before sending the HTML, including the no-JS catalogue.
const IG_MARK = '<sup class="ig-mark" aria-hidden="true">*</sup>';
const IG_NOTE = '<p class="ig-note" id="ig-note"><span class="ig-mark" aria-hidden="true">*</span> Instagram принадлежит компании Meta, признанной экстремистской организацией и запрещённой в России</p>';
const IG_DESCRIPTION = 'aria-describedby="ig-note"';

function russianPage($html) {
    $html = str_replace(
        ['data-ig-link', '<!--ig-mark-->', '<!--ig-note-->'],
        [IG_DESCRIPTION, IG_MARK, IG_NOTE],
        $html
    );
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
    if (!$shared && !$curated) $head .= "\n" . artPreview($html, $src);
    $start = strpos($html, '<!-- social:start -->');
    $end = strpos($html, '<!-- social:end -->');
    if ($start === false || $end === false || $end < $start) return $html;
    $html = substr($html, 0, $start) . $head . "\n" . substr($html, $end + strlen('<!-- social:end -->'));
    return catalogueView($html, $works, $gallery['title'] ?? ($shared ? $title : $name),
        $shared || $curated, $gallery['description'] ?? '');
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

function articlePage($html, $key) {
    if (!preg_match('~<script type="application/json" id="site-data">(.*?)</script>~s', $html, $match)) return false;
    $catalogue = json_decode($match[1], true);
    if (!isset($catalogue['articles'][$key])) return false;
    $articles = $catalogue['articles'];
    $post = $articles[$key];
    $works = array_column($catalogue['works'], null, 'slug');
    $author = $catalogue['brand'];
    $gallery = $catalogue['galleries'][$post['gallery']];
    preg_match('~var INTERIORS = (.*);~', $html, $scenes);
    $sofa = array_column(json_decode($scenes[1], true), null, 'key')['sofa'];
    preg_match('~<style id="site-fonts">.*?</style>~s', $html, $fonts);
    preg_match('~<script id="initial-theme">.*?</script>~s', $html, $theme);
    $home = 'https://majewska-art.by/';
    $url = $home . '?article=' . $key;
    $title = $post['name'] . ' — ' . $author;
    $cover = $works[$post['options'][$post['default']][0]];
    $schema = [
        '@context' => 'https://schema.org', '@type' => 'Article',
        '@id' => $url . '#article', 'url' => $url, 'mainEntityOfPage' => $url,
        'headline' => $post['name'], 'inLanguage' => 'ru', 'description' => $post['description'],
        'datePublished' => $post['date'], 'image' => $home . $cover['shareImage'],
        'author' => ['@type' => 'Person', '@id' => $home . '#artist', 'name' => $author, 'url' => $home],
    ];
    $choices = $post['options'];
    $number = array_search($key, array_keys($articles), true) + 1;
    $heading = str_replace(esc($post['em']), '<i>' . esc($post['em']) . '</i>', esc($post['name']));
    ?>
<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($title) ?></title>
<link rel="canonical" href="<?= esc($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="description" content="<?= esc($post['description']) ?>">
<meta property="og:type" content="article">
<meta property="og:url" content="<?= esc($url) ?>">
<meta property="og:title" content="<?= esc($title) ?>">
<meta property="og:description" content="<?= esc($post['description']) ?>">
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
.choice { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:6px }
.choice label { display:flex; align-items:center; justify-content:center; border:1px solid var(--line); border-radius:32px; font-size:14px; min-height:44px; cursor:pointer; line-height:1.25 }
.choice label:hover { border-color:var(--accent) }
input[type=radio] { position:absolute; opacity:0; width:1px; height:1px }
.scene { position:relative; aspect-ratio:1264/848; overflow:hidden; border-radius:9px; background:var(--line); margin:0 0 12px }
.view,.bg { width:100%; height:100%; position:absolute; inset:0 }
.view { opacity:0; visibility:hidden }
.painting { position:absolute; display:block; box-shadow:3px 6px 9px #291a0950,0 1px 2px #26170450 }
.note { display:none; font-size:14px; line-height:1.45; padding-top:11px; align-items:center; gap:8px; flex-wrap:wrap }
.note small { color:var(--quiet); font-size:12px }
.note a { font-weight:500 }
<?php foreach ($choices as $i => $_): ?>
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
  .choice.shapes { grid-template-columns:.85fr .85fr 1.3fr }
  .note { gap:5px 10px; font-size:13px }
  legend { font-size:12px }
  .read { font-size:12px }
  blockquote { padding-left:15px; margin:26px 0 }
  footer { font-size:10px }
  .scene { margin:0 -1.5vw 11px }
}
</style></head>
<body>
<?php ob_start(); ?>
<nav aria-label="Статьи">
<?php foreach ($articles as $slug => $item): ?>
  <a href="/?article=<?= esc($slug) ?>" <?= $key === $slug ? 'aria-current="page"' : '' ?> title="<?= esc($item['name']) ?>"><?= esc($item['nav']) ?></a>
<?php endforeach; ?>
</nav>
<?php $nav = ob_get_clean(); ?>
<header><a class="brand" href="/"><?= esc($author) ?></a><?= $nav ?><small>Об искусстве дома</small></header>
<main>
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
      $width = $w['w'] * $scale;
      $height = $w['h'] * $scale;
      $left = ($v['l'] + $v['r'] - $width) / 2;
      $top = $v['top'] - $sofa['gap'] * $scale - $height;
      $style = sprintf('left:%.4F%%;top:%.4F%%;width:%.4F%%;height:%.4F%%;',
          100*$left/1264, 100*$top/848, 100*$width/1264, 100*$height/848);
      if ($w['shape'] === 'round') $style .= 'border-radius:50%';
      if ($w['shape'] === 'arch') {
          $curve = 50 * $width / $height;
          $style .= "border-radius:50% 50% 0 0 / $curve% $curve% 0 0";
      }
      $priority = $i === $post['default'] ? 'high' : 'low';
  ?>
    <div class="view v<?= $i ?>">
      <img class="bg" src="<?= esc($v['img']) ?>" alt="" fetchpriority="<?= $priority ?>">
      <img class="painting" src="<?= esc($w['wallImg'] ?? $w['img']) ?>" alt="<?= esc($w['story']) ?>" style="<?= esc($style) ?>" fetchpriority="<?= $priority ?>">
    </div>
  <?php endforeach; ?>
  </div>
  <div class="choice<?= $post['gallery'] === 'kartiny-s-ptitsami' ? ' shapes' : '' ?>">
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
    if (!in_array($tag, ['p', 'h2', 'blockquote'], true)) continue; ?>
  <<?= $tag ?>><?= articleText($text, $works) ?></<?= $tag ?>>
<?php endforeach; ?>
<a class="read" href="/?gallery=<?= esc($post['gallery']) ?>"><?= esc($gallery['title']) ?> ↗</a>
</section></div>
</article>
<?= $nav ?>
</main>
<footer><a href="/#contact">Связаться с Ангелиной</a><a href="/">Каталог картин ↗</a></footer>
</body></html>
<?php
    return true;
}

// The legal pages work without JavaScript or analytics, including from the cookie notice.
function infoPage($html, $page, $russian) {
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
<small>Обновлено <?= $privacy ? 24 : 23 ?> декабря 2026 года</small>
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
<p>Откройте <a href="/#stats-settings">«Настройки статистики»</a> и нажмите «Отказаться». Сайт остановит сбор статистики в этом браузере и удалит доступные ему файлы Метрики и её записи в хранилище браузера. Отзыв не удаляет уже сформированные отчёты. Для очистки оставшихся файлов используйте настройки браузера. Если вы очистите все данные сайта, он снова спросит о вашем выборе.</p>
<p>Вы можете узнать, какие ваши данные обрабатываются, кому они переданы, попросить об их исправлении, прекращении обработки или удалении, отозвать согласие и обжаловать действия в уполномоченный орган или суд. Если информация нужна для исполнения договора или её хранения требует закон, удаление может быть ограничено.</p>
<p>Чтобы уточнить порядок подачи заявления, позвоните по номеру <a href="tel:+375297229830">+375 29 722-98-30</a> или напишите в <a href="https://t.me/majewska_art">Telegram</a>. Скан паспорта в чат не присылайте.</p>
<h2>Сторонние сервисы</h2>
<p>При переходе в <a href="https://telegram.org/privacy">Telegram</a> или <a href="https://privacycenter.instagram.com/policy/"<?= $russian ? ' ' . IG_DESCRIPTION : '' ?>>Instagram<?= $russian ? IG_MARK : '' ?></a> сервисы обрабатывают данные по своим правилам. Использование внешних сервисов и доставка в другую страну могут включать передачу сведений за границу. Сроки хранения копий у самих сервисов определяются их правилами.</p>
<?= $russian ? IG_NOTE : '' ?>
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
$russian = isRussianVisit($_SERVER);
$info = $_GET['info'] ?? '';
if ($info === 'terms' || $info === 'privacy') {
    infoPage($html, $info, $russian);
    exit;
}
if (isset($_GET['article']) && !isset($_GET['art']) && !isset($_GET['gallery']) && !isset($_GET['collection'])) {
    $key = $_GET['article'];
    if (is_string($key) && preg_match('/^[a-z0-9-]+$/D', $key) && articlePage($html, $key)) exit;
    http_response_code(404);
    echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>Статья не найдена</title><p>Статья не найдена. <a href="/">Открыть каталог</a></p></html>';
    exit;
}
if ($russian) $html = russianPage($html);
// Give the portrait link a separate social preview without changing the SEO canonical.
if (!isset($_GET['art']) && ($_GET['share'] ?? '') === 'angelina') {
    $html = str_replace(
        '<meta property="og:url" content="https://majewska-art.by/">',
        '<meta property="og:url" content="https://majewska-art.by/?share=angelina">',
        $html
    );
}
echo sitePage($html, $_GET['art'] ?? '', $_GET['collection'] ?? '', $_GET['gallery'] ?? '');
