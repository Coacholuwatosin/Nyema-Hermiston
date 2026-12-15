<?php
// XML sitemap: main pages, book pages and every published article.
require __DIR__ . '/blogData.php';
header('Content-Type: application/xml; charset=UTF-8');

// The privacy page is marked noindex, so it is not listed here
$pages = ['', 'about', 'books', 'blog', 'speaking', 'mediaPress', 'videos', 'events', 'contact',
    'book/planning-parenthood-in-the-age-of-autism', 'book/treat-your-childs-ear-infections-yourself',
    'book/treat-your-child-yourself', 'book/good-news-for-people-with-bad-news'];

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
$posts  = fetchPosts() ?? [];
$newest = 0;
foreach ($posts as $post) $newest = max($newest, $post['updated'] ?: 0, $post['date'] ?: 0);
foreach ($pages as $p) {
    // Only the blog page gets a date (its newest article); file dates on the server are upload dates, not edits
    $changed = $p === 'blog' ? $newest : 0;
    echo '  <url><loc>' . SITE_URL . '/' . $p . '</loc>' . ($changed ? '<lastmod>' . date('Y-m-d', $changed) . '</lastmod>' : '') . '</url>' . "\n";
}
foreach ($posts as $post) {
    echo '  <url><loc>' . SITE_URL . '/blog/' . htmlspecialchars($post['slug'], ENT_XML1) . '</loc>';
    $changed = !empty($post['updated']) ? $post['updated'] : $post['date'];
    if ($changed) echo '<lastmod>' . date('Y-m-d', $changed) . '</lastmod>';
    echo '</url>' . "\n";
}
echo '</urlset>' . "\n";
