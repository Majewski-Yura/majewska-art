<?php
// Hostfly serves this entry point before index.html. The JSON catalogue and
// default homepage metadata stay in the static page, including for local use.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=0, must-revalidate');

function sitePage($html, $slug) {
    if (!is_string($slug) || !preg_match('/^[a-z0-9-]+$/D', $slug)) return $html;
    if (!preg_match('~<script type="application/json" id="site-data">(.*?)</script>~s', $html, $match)) return $html;
    $catalogue = json_decode($match[1], true);
    foreach ($catalogue['works'] ?? [] as $work) {
        if (($work['slug'] ?? '') !== $slug) continue;
        $path = $work['shareImage'] ?? '';
        if (!preg_match('~^media/share-[a-f0-9]{20}\.jpg$~D', $path)) return $html;

        $home = 'https://majewska-art.by/';
        $url = $home . '?art=' . $slug;
        $image = $home . $path;
        $artist = $catalogue['brand'];
        $name = $work['title'];
        $title = $name . ' — ' . $artist;
        $size = ($work['shape'] ?? '') === 'round' ? 'Ø ' . $work['w'] : $work['w'] . ' × ' . $work['h'];
        $description = $artist . ' · ' . $size . ' см · ' . ($work['material'] ?? 'холст');
        $escape = function ($s) { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
        $meta = [
            'description' => $description,
            'og:title' => $name,
            'og:site_name' => $artist,
            'og:description' => $description,
            'og:type' => 'website',
            'og:url' => $url,
            'og:image' => $image,
            'og:image:secure_url' => $image,
            'og:image:type' => 'image/jpeg',
            'og:image:width' => '1200',
            'og:image:height' => '630',
            'og:image:alt' => $title,
            'twitter:card' => 'summary_large_image',
            'twitter:title' => $name,
            'twitter:description' => $description,
            'twitter:image' => $image,
            'twitter:image:alt' => $title,
        ];
        $head = '<title>' . $escape($title) . "</title>\n";
        $head .= '<link rel="canonical" href="' . $url . '">' . "\n";
        foreach ($meta as $key => $value) {
            $attribute = strpos($key, 'og:') === 0 ? 'property' : 'name';
            $head .= '<meta ' . $attribute . '="' . $key . '" content="' . $escape($value) . '">' . "\n";
        }
        $art = [
            '@context' => 'https://schema.org', '@type' => 'VisualArtwork',
            'name' => $name, 'url' => $url, 'image' => $image, 'description' => $description,
            'creator' => ['@type' => 'Person', 'name' => $artist, 'url' => $home]
        ];
        $head .= '<script type="application/ld+json">' . json_encode($art,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
        $start = strpos($html, '<!-- social:start -->');
        $end = strpos($html, '<!-- social:end -->');
        if ($start === false || $end === false || $end < $start) return $html;
        return substr($html, 0, $start) . $head . "\n" . substr($html, $end + strlen('<!-- social:end -->'));
    }
    return $html;
}

$html = file_get_contents(__DIR__ . '/index.html');
// Give the portrait link a separate social preview without changing the SEO canonical.
if (!isset($_GET['art']) && ($_GET['share'] ?? '') === 'angelina') {
    $html = str_replace(
        '<meta property="og:url" content="https://majewska-art.by/">',
        '<meta property="og:url" content="https://majewska-art.by/?share=angelina">',
        $html
    );
}
echo sitePage($html, $_GET['art'] ?? '');
