<?php
// Shared article data for the article pages and the sitemap.
define('SHEET_ID',  '1wj6hNhSy0Ip82YZnXBmHJp44xjzCVBQuafaXpPCB0OM');
define('CACHE_TTL', 300);
define('SITE_URL',  'https://nyemahermiston.com.au');

function slugify($s) {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = preg_replace('/[^a-z0-9\s-]/', '', $s);
    $s = preg_replace('/[\s-]+/', '-', $s);
    return trim($s, '-');
}

function parseGvizDate($raw) {
    if (!$raw) return null;
    if (preg_match('/Date\((\d+),(\d+),(\d+)\)/', $raw, $m))
        return mktime(0, 0, 0, (int)$m[2] + 1, (int)$m[3], (int)$m[1]);
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $raw, $m))
        return mktime(0, 0, 0, (int)$m[2], (int)$m[1], (int)$m[3]);
    $t = strtotime($raw);
    return $t ?: null;
}

function formatDate($ts) {
    return $ts ? date('j F Y', $ts) : '';
}

function fetchPosts() {
    $cacheFile = __DIR__ . '/private/blog_cache.json';
    $stale = null;
    if (file_exists($cacheFile)) {
        $c = json_decode(file_get_contents($cacheFile), true);
        if ($c && isset($c['posts'])) $stale = $c['posts'];
        if ($c && isset($c['ts']) && (time() - $c['ts']) < CACHE_TTL)
            return $c['posts'];
    }

    $url = 'https://docs.google.com/spreadsheets/d/' . SHEET_ID . '/gviz/tq?tqx=out:json';
    $ch  = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
    ]);
    $raw = curl_exec($ch);
    if (!$raw) return $stale;

    if (!preg_match('/google\.visualization\.Query\.setResponse\(([\s\S]+?)\);?\s*$/', $raw, $m))
        return $stale;
    $json = json_decode($m[1], true);
    if (!$json) return $stale;

    $rows = $json['table']['rows'] ?? [];
    $COL  = ['TITLE'=>0,'DATE'=>1,'CATEGORY'=>2,'EXCERPT'=>3,'CONTENT'=>4,'IMAGE'=>5,'PUBLISHED'=>6,'ID'=>7];

    $posts = [];
    foreach ($rows as $row) {
        if (empty($row['c'])) continue;
        $cell = function($i) use ($row) {
            return isset($row['c'][$i]['v']) ? trim((string)$row['c'][$i]['v']) : '';
        };
        if (strtolower($cell($COL['PUBLISHED'])) !== 'yes') continue;
        $title = $cell($COL['TITLE']);
        if (!$title) continue;
        $ts = parseGvizDate($cell($COL['DATE']));
        [$content, $meta] = splitPostMeta($cell($COL['CONTENT']));
        $updated = isset($meta['updated']) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$meta['updated'], $u)
            ? mktime(0, 0, 0, (int)$u[2], (int)$u[3], (int)$u[1]) : null;
        if ($updated && $ts && $updated <= $ts) $updated = null;
        $posts[] = [
            'title'    => $title,
            'slug'     => slugify($title),
            'date'     => $ts,
            'dateStr'  => formatDate($ts),
            'category' => $cell($COL['CATEGORY']),
            'excerpt'  => $cell($COL['EXCERPT']),
            'content'  => $content,
            'meta'     => $meta,
            'id'       => $cell($COL['ID']),
            'updated'  => $updated,
            'updatedStr' => formatDate($updated),
            'image'    => $cell($COL['IMAGE']),
        ];
    }

    usort($posts, fn($a, $b) => ($b['date'] ?? 0) - ($a['date'] ?? 0));
    file_put_contents($cacheFile, json_encode(['ts' => time(), 'posts' => $posts]), LOCK_EX);
    return $posts;
}

/**
 * Article text, cleaned on the server so it can be part of the page itself.
 * Keeps the formatting the editor produces (paragraphs, headings, lists, links, images, colours)
 * and removes anything that could run code. The rules match the cleaning the pages did in the browser:
 * links and images must start with http, https or mailto.
 */
/**
 * Address of an article photo at a sensible size, served from this website (see image.php).
 * Photos already on this website are returned unchanged.
 */
function articleImage($src, $width = 1200) {
    $src = trim((string)$src);
    if (!preg_match('#^https://#i', $src)) return $src;
    return '/image.php?src=' . rawurlencode($src) . '&w=' . (int)$width;
}

function articleHtml($content) {
    $content = trim((string)$content);
    if ($content === '') return '';

    // Plain text: blank lines start a new paragraph, single line breaks are kept
    if (!preg_match('/<[a-z][\s\S]*>/i', $content)) {
        $text = htmlspecialchars($content, ENT_QUOTES, 'UTF-8');
        return '<p>' . str_replace("\n", '<br>', preg_replace('/\n\n+/', '</p><p>', $text)) . '</p>';
    }

    // A "Heading 1" inside an article is shown as a section heading (the article title is the page's main heading)
    $content = preg_replace('/<(\/?)h1(\b[^>]*)>/i', '<$1h2$2>', $content);

    static $allowed = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'del', 'ins', 'sub', 'sup', 'small', 'mark', 'span', 'div',
        'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'hr', 'img', 'figure', 'figcaption',
        'iframe', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption',
    ];
    static $removeWithContent = [
        'script', 'style', 'noscript', 'template', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea',
        'select', 'option', 'svg', 'math', 'head', 'title', 'meta', 'link', 'base', 'frame', 'frameset',
    ];
    static $attrs = [
        '*' => ['class', 'style', 'title', 'dir', 'lang', 'align'],
        'a' => ['href', 'name'],  // links open in the same tab, as they always have on the site
        'img' => ['src', 'alt', 'width', 'height'],
        'iframe' => ['src', 'width', 'height', 'allowfullscreen', 'frameborder', 'allow'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan', 'scope'],
    ];

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="articleRoot">' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $root = $doc->getElementById('articleRoot');
    if (!$root) return '';

    $clean = function (DOMNode $node) use (&$clean, $allowed, $removeWithContent, $attrs) {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) continue;
            $tag = strtolower($child->nodeName);

            if (in_array($tag, $removeWithContent, true)) {
                $node->removeChild($child);
                continue;
            }
            $clean($child);
            if (!in_array($tag, $allowed, true)) {
                // Unknown element: keep its text and formatting, drop the element itself
                while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                $node->removeChild($child);
                continue;
            }

            $keep = array_merge($attrs['*'], $attrs[$tag] ?? []);
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                $value = $attr->value;
                $ok = in_array($name, $keep, true);
                if ($ok && in_array($name, ['href', 'src'], true)) {
                    // Browsers ignore spaces around an address; trim them so they are not encoded into it
                    $value = trim($value, " \t\n\r\0\x0B\xC2\xA0");
                    $child->setAttribute($attr->name, $value);
                    $ok = (bool)preg_match('/^(?:https?|mailto):/i', preg_replace('/[\x00-\x20\xA0\x{1680}\x{180E}\x{2000}-\x{2029}\x{205F}\x{3000}]/u', '', $value));
                }
                if ($ok && $name === 'style') {
                    $ok = !preg_match('/url\s*\(|expression|javascript:|@import|behavior|-moz-binding/i', $value);
                }
                if ($ok && $tag === 'iframe' && $name === 'src') {
                    $ok = stripos(trim($value), 'https://') === 0;
                }
                if (!$ok) $child->removeAttribute($attr->name);
            }
            if ($tag === 'img' && $child->hasAttribute('src')) {
                $child->setAttribute('src', articleImage($child->getAttribute('src'), 1200));
                $child->setAttribute('loading', 'lazy');
                $child->setAttribute('decoding', 'async');
            }
        }
    };
    $clean($root);

    $html = '';
    foreach ($root->childNodes as $child) $html .= $doc->saveHTML($child);
    return $html;
}

// ── Books, and the details the blog editor saves with each article ────────────

/** The books that can appear in the box at the end of an article. */
function blogBooks() {
    return [
        'planning-parenthood-in-the-age-of-autism' => [
            'title' => 'Planning Parenthood in the Age of Autism',
            'cover' => '/assets/images/planning-parenthood-in-the-age-of-autism-cover.webp',
            'width' => 758, 'height' => 1191,
            'blurb' => 'A research-based guide for parents who want to make informed choices about pregnancy and promoting healthy neurodevelopment.',
        ],
        'treat-your-childs-ear-infections-yourself' => [
            'title' => "Treat Your Child's Ear Infections Yourself",
            'cover' => '/assets/images/Treat_Your_Childs_Ear_Infections_Yourself_Front-Cover.webp',
            'width' => 403, 'height' => 469,
            'blurb' => 'A practical guide for parents on how to safely manage ear pain, infections, and fevers at home before turning to antibiotics.',
        ],
        'treat-your-child-yourself' => [
            'title' => 'Treat Your Child Yourself',
            'cover' => '/assets/images/Treat-Your-Child-Yourself-Front-Cover.webp',
            'width' => 311, 'height' => 480,
            'blurb' => 'Practical solutions for a wide range of children\'s ailments, in an easy-to-use A to Z format.',
        ],
        'good-news-for-people-with-bad-news' => [
            'title' => 'Good News for People with Bad News',
            'cover' => '/assets/images/good-news-for-people-with-bad-news-cover.jpg',
            'width' => 290, 'height' => 435,
            'blurb' => 'Recovery stories from 41 interviews with people across six countries.',
        ],
    ];
}

/** Book boxes agreed for articles written before the editor offered a book choice (by article address). */
function defaultArticleBooks() {
    return [
        'a-range-of-helpful-yet-unknown-therapies' => ['good-news-for-people-with-bad-news'],
        'the-dilemma-of-autism' => ['planning-parenthood-in-the-age-of-autism'],
        'protecting-unborn-babies-from-cytomegalovirus-cmv-a-global-problem' => ['planning-parenthood-in-the-age-of-autism'],
        'can-a-child-recover-from-autism-an-overview' => ['planning-parenthood-in-the-age-of-autism'],
        'how-does-a-child-become-autistic' => ['planning-parenthood-in-the-age-of-autism'],
        'taming-your-allergies' => ['treat-your-child-yourself'],
        'a-look-at-symptoms-of-attention-deficit-hyperactivity-disorder-adhd' => ['planning-parenthood-in-the-age-of-autism'],
        'fever-friend-or-foe' => ['treat-your-child-yourself', 'planning-parenthood-in-the-age-of-autism'],
        'anxious-and-depressed-some-health-giving-strategies-to-try-part-1' => ['planning-parenthood-in-the-age-of-autism'],
        'dealing-with-anxiety-the-drug-free-way-part-2' => ['planning-parenthood-in-the-age-of-autism'],
    ];
}

/**
 * The editor saves an article's extra details in a short note at the end of its text:
 * <!--nh-meta {"books":[...],"seoTitle":"...","seoDescription":"...","updated":"YYYY-MM-DD"}-->
 * Returns the article text without the note, and the details.
 */
function splitPostMeta($content) {
    if (preg_match('/<!--nh-meta (\{.*\})-->\s*$/s', $content, $m, PREG_OFFSET_CAPTURE)) {
        $meta = json_decode($m[1][0], true);
        if (is_array($meta)) return [rtrim(substr($content, 0, $m[0][1])), $meta];
    }
    return [$content, []];
}

/** The books shown at the end of an article: the editor's choice once made, otherwise the agreed default. */
function articleBookSlugs($post) {
    $meta = $post['meta'] ?? [];
    if (isset($meta['books']) && is_array($meta['books'])) {
        return array_values(array_filter($meta['books'], fn($b) => is_string($b) && isset(blogBooks()[$b])));
    }
    return defaultArticleBooks()[$post['slug']] ?? [];
}
