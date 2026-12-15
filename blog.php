<?php
// The Blog page with its article cards already in the page.
// If the articles cannot be loaded, the page is sent as it is and its script loads them in the browser.
require __DIR__ . '/blogData.php';

$page  = file_get_contents(__DIR__ . '/blog.html');
$posts = fetchPosts();
if (!$posts) { echo $page; exit; }

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$cards = '';
$categories = [];
$items = [];
foreach ($posts as $i => $p) {
    if ($p['category'] && !in_array($p['category'], $categories, true)) $categories[] = $p['category'];
    $card = articleImage($p['image'], 800);
    $img = $p['image']
        ? '<div class="blogCardImgHero"><div class="blogCardImgBg" style="background-image:url(\'' . e($card) . '\')"></div>'
          . '<img src="' . e($card) . '" data-original="' . e($p['image']) . '" alt="' . e($p['title']) . '" class="blogCardImg" loading="lazy" onerror="window.blogCardImgFallback &amp;&amp; blogCardImgFallback(this)"></div>'
        : '<div class="blogCardImgPlaceholder" aria-hidden="true"><i class="ri-article-line"></i></div>';
    $cards .= '<div class="blogCard" data-aos="fade-up" data-aos-delay="' . min($i * 50, 300) . '" role="article" tabindex="0">'
        . $img
        . '<div class="blogCardBody"><div class="blogCardMeta">'
        . ($p['category'] ? '<span class="blogCardCategory">' . e($p['category']) . '</span>' : '')
        . ($p['dateStr'] ? '<span class="blogCardDate">' . e($p['dateStr']) . '</span>' : '')
        . '</div><h3 class="blogCardTitle">' . e($p['title']) . '</h3>'
        . ($p['excerpt'] ? '<p class="blogCardExcerpt">' . e($p['excerpt']) . '</p>' : '')
        . '<a href="/blog/' . e($p['slug']) . '" class="blogCardReadMore" aria-label="Read full article: ' . e($p['title']) . '">'
        . 'Read More <i class="ri-arrow-right-line" aria-hidden="true"></i></a></div></div>' . "\n";
    $items[] = array_filter([
        '@type' => 'BlogPosting',
        'headline' => $p['title'],
        'url' => SITE_URL . '/blog/' . $p['slug'],
        'datePublished' => $p['date'] ? date('c', $p['date']) : null,
        'author' => ['@id' => SITE_URL . '/#person'],
    ]);
}
$buttons = '';
foreach ($categories as $c) $buttons .= "\n          " . '<button class="blogCategoryBtn" data-cat="' . e($c) . '">' . e($c) . '</button>';

$data = array_map(fn($p) => [
    'title' => $p['title'], 'date' => $p['date'] ? date('Y-m-d', $p['date']) : '', 'category' => $p['category'],
    'excerpt' => $p['excerpt'], 'content' => $p['content'], 'image' => $p['image'],
], $posts);
$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

$replacements = [
    '<button class="blogCategoryBtn active" data-cat="all">All Posts</button>'
        => '<button class="blogCategoryBtn active" data-cat="all">All Posts</button>' . $buttons,
    '<div class="blogLoading" id="blogLoading" role="status" aria-live="polite">'
        => '<div class="blogLoading" id="blogLoading" role="status" aria-live="polite" hidden>',
    '<div class="blogGrid" id="blogGrid" aria-live="polite" aria-label="Blog posts"></div>'
        => '<div class="blogGrid" id="blogGrid" aria-live="polite" aria-label="Blog posts">' . "\n" . $cards . '</div>'
           . "\n" . '<script type="application/json" id="blogPostsData">' . $json . '</script>',
];
foreach ($replacements as $old => $new) {
    if (substr_count($page, $old) !== 1) { echo file_get_contents(__DIR__ . '/blog.html'); exit; }
    $page = str_replace($old, $new, $page);
}

// Structured data: list the articles on the Blog entry
$page = preg_replace_callback('#<script type="application/ld\+json">(.*?)</script>#s', function ($m) use ($items) {
    $ld = json_decode($m[1], true);
    if (!$ld || empty($ld['@graph'])) return $m[0];
    foreach ($ld['@graph'] as &$node) if (($node['@type'] ?? '') === 'Blog') $node['blogPost'] = $items;
    return "<script type=\"application/ld+json\">\n"
        . json_encode($ld, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
        . "\n  </script>";
}, $page, 1);

echo $page;
