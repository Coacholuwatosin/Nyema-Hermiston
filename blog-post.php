<?php
require __DIR__ . '/blogData.php';

$requestedSlug = trim($_GET['slug'] ?? '');

// Earlier addresses of articles whose titles have since changed
$RENAMED = [
    'how-i-discovered-a-range-of-helpful-yet-unknown-therapies' => 'a-range-of-helpful-yet-unknown-therapies',
];
if (isset($RENAMED[$requestedSlug])) {
    header('Location: /blog/' . $RENAMED[$requestedSlug], true, 301);
    exit;
}

function notFound() {
    http_response_code(404);
    readfile(__DIR__ . '/404.html');
    exit;
}

if (!$requestedSlug || !preg_match('/^[a-z0-9-]+$/', $requestedSlug)) notFound();

$posts = fetchPosts();
if ($posts === null) {
    // The article list could not be loaded at all: ask visitors and search engines to retry shortly
    http_response_code(503);
    header('Retry-After: 600');
    readfile(__DIR__ . '/404.html');
    exit;
}
$post  = null;
if ($posts) {
    foreach ($posts as $p) {
        if ($p['slug'] === $requestedSlug) { $post = $p; break; }
    }
}

if (!$post) notFound();

function esc($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$BOOKS = blogBooks();
$relatedBooks = [];
foreach (articleBookSlugs($post) as $bookSlug) {
    if (isset($BOOKS[$bookSlug])) $relatedBooks[] = $BOOKS[$bookSlug] + ['slug' => $bookSlug];
}

// Up to three other articles on the same topic, newest first
$relatedPosts = [];
foreach ($posts as $p) {
    if ($p['slug'] !== $post['slug'] && $p['category'] === $post['category']) $relatedPosts[] = $p;
    if (count($relatedPosts) === 3) break;
}
// Top up with the most recent other articles so every page offers further reading
foreach ($posts as $p) {
    if (count($relatedPosts) >= 3) break;
    if ($p['slug'] !== $post['slug'] && !in_array($p, $relatedPosts, true)) $relatedPosts[] = $p;
}
$sameTopic = $relatedPosts && count(array_filter($relatedPosts, fn($p) => $p['category'] === $post['category'])) === count($relatedPosts);
$relatedHeading = $sameTopic ? 'More articles on ' . $post['category'] : 'More articles by Nyema';

$meta    = $post['meta'] ?? [];
$ogTitle = $post['title'] . ' | Nyema Hermiston';
// Google shows about 60 characters of a title: long article titles go without the name suffix
$pageTitle = trim((string)($meta['seoTitle'] ?? '')) ?: (mb_strlen($ogTitle) > 65 ? $post['title'] : $ogTitle);
$ogDesc  = trim((string)($meta['seoDescription'] ?? '')) ?: $post['excerpt'] ?: 'An article by Nyema Hermiston, RN ND Adv Dip Hom BScHons.';
// Google shows about 155 characters of a description: shorten a long excerpt at a word boundary
$metaDesc = $ogDesc;
if (mb_strlen($metaDesc) > 158) {
    $cut = mb_substr($metaDesc, 0, 155);
    $metaDesc = rtrim(preg_replace('/\s+\S*$/u', '', $cut), " ,;:-.") . '…';
}
$ogImg   = $post['image'] ?: SITE_URL . '/assets/images/nyema-hermiston-share.jpg';
$ogUrl   = SITE_URL . '/blog/' . $post['slug'];
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= esc($pageTitle) ?></title>
  <meta name="description" content="<?= esc($metaDesc) ?>">

  <meta property="og:title"       content="<?= esc($ogTitle) ?>">
  <meta property="og:description" content="<?= esc($ogDesc) ?>">
  <meta property="og:image"       content="<?= esc($ogImg) ?>">
  <meta property="og:url"         content="<?= esc($ogUrl) ?>">
  <meta property="og:type"        content="article">
  <meta property="og:site_name"   content="Nyema Hermiston">
  <meta property="og:locale"      content="en_AU">
  <meta property="og:image:alt"   content="<?= esc($post['title']) ?>">
  <?php if ($post['date']): ?>
  <meta property="article:published_time" content="<?= esc(date('c', $post['date'])) ?>">
  <?php endif; ?>
  <?php if (!empty($post['updated'])): ?>
  <meta property="article:modified_time" content="<?= esc(date('c', $post['updated'])) ?>">
  <?php endif; ?>

  <meta name="twitter:card"        content="summary_large_image">
  <meta name="twitter:title"       content="<?= esc($ogTitle) ?>">
  <meta name="twitter:description" content="<?= esc($ogDesc) ?>">
  <meta name="twitter:image"       content="<?= esc($ogImg) ?>">

  <link rel="canonical" href="<?= esc($ogUrl) ?>">
  <!-- Structured Data -->
  <?php
  $articleSchema = [
      '@context' => 'https://schema.org',
      '@graph' => [
          array_filter([
              '@type' => 'BlogPosting',
              '@id' => $ogUrl . '#article',
              'headline' => $post['title'],
              'description' => $post['excerpt'] ?: null,
              'image' => $ogImg,
              'datePublished' => $post['date'] ? date('c', $post['date']) : null,
              'dateModified' => !empty($post['updated']) ? date('c', $post['updated']) : null,
              'author' => [
                  '@type' => 'Person',
                  '@id' => SITE_URL . '/#person',
                  'name' => 'Nyema Hermiston',
                  'honorificSuffix' => 'RN ND Adv Dip Hom BScHons',
                  'url' => SITE_URL . '/about',
              ],
              'publisher' => ['@id' => SITE_URL . '/#person'],
              'mainEntityOfPage' => $ogUrl,
              'isPartOf' => ['@id' => SITE_URL . '/blog#blog'],
              'articleSection' => $post['category'] ?: null,
              'inLanguage' => 'en-AU',
          ]),
          [
              '@type' => 'BreadcrumbList',
              'itemListElement' => [
                  ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => SITE_URL . '/'],
                  ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => SITE_URL . '/blog'],
                  ['@type' => 'ListItem', 'position' => 3, 'name' => $post['title'], 'item' => $ogUrl],
              ],
          ],
      ],
  ];
  ?>
  <script type="application/ld+json"><?= json_encode($articleSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' fill='%230D0B2B'/><text x='16' y='23' text-anchor='middle' font-family='serif' font-weight='700' font-size='16' fill='%23C9952A'>NH</text></svg>">
  <link rel="apple-touch-icon" sizes="180x180" href="/assets/images/apple-touch-icon.png">
  <meta name="theme-color" content="#5862a3">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;0,700;1,400;1,600&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/remixicon@4.5.0/fonts/remixicon.css" rel="stylesheet">

  <link rel="stylesheet" href="/assets/css/main.css">
  <link rel="stylesheet" href="/assets/css/nav.css">
  <link rel="stylesheet" href="/assets/css/newsletter.css">
  <link rel="stylesheet" href="/assets/css/footer.css">
  <link rel="stylesheet" href="/assets/css/responsive.css">
  <link rel="stylesheet" href="/assets/css/features.css">

  <style>
    .postHero {
      background: linear-gradient(148deg, #5460ac 0%, #3e4a9c 40%, #2d3888 70%, #1e2870 100%);
      padding: calc(88px + var(--spaceXl)) 0 var(--spaceLg);
      position: relative;
      overflow: hidden;
    }
    .postHero::before {
      content: '';
      position: absolute;
      inset: 0;
      background-image: radial-gradient(circle, rgba(255,255,255,0.03) 1px, transparent 1px);
      background-size: 28px 28px;
      pointer-events: none;
    }
    .postHeroContent { position: relative; z-index: 1; }
    .postBackLink {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 0.82rem;
      font-weight: 500;
      color: rgba(255,255,255,0.65);
      text-decoration: none;
      margin-bottom: var(--spaceMd);
      transition: color 0.2s;
    }
    .postBackLink:hover { color: #fff; }
    .postHeroMeta {
      display: flex;
      align-items: center;
      gap: var(--spaceXs);
      margin-bottom: var(--spaceMd);
      flex-wrap: wrap;
    }
    .postHeroCategory {
      font-family: var(--fontBody);
      font-size: 0.68rem;
      font-weight: 600;
      letter-spacing: 0.14em;
      text-transform: uppercase;
      color: var(--colorSecondary);
      background: rgba(201,149,42,0.18);
      border-radius: 100px;
      padding: 3px 12px;
    }
    .postHeroDate {
      font-size: 0.82rem;
      color: rgba(255,255,255,0.55);
    }
    .postHeroTitle {
      font-family: var(--fontDisplay);
      font-size: clamp(2rem, 5vw, 3.5rem);
      font-weight: 700;
      color: #fff;
      line-height: 1.1;
      letter-spacing: -0.02em;
      margin-bottom: 0;
      max-width: 820px;
    }
    .postHeroRule {
      display: block;
      width: 44px;
      height: 3px;
      background: var(--colorSecondary);
      border-radius: 2px;
      margin-top: var(--spaceMd);
    }

    .postSection {
      background: var(--colorBackground);
      padding: var(--spaceSection) 0;
    }
    .postArticle {
      max-width: 740px;
      margin: 0 auto;
    }
    .postCoverImg {
      width: 100%;
      max-height: 480px;
      object-fit: contain;
      background: #f1f3f8;
      border-radius: 16px;
      display: block;
      margin-bottom: var(--spaceLg);
    }
    .postCoverPlaceholder {
      width: 100%;
      height: 260px;
      background: linear-gradient(145deg, #5460ac 0%, #3e4a9c 60%, #2d3888 100%);
      border-radius: 16px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-bottom: var(--spaceLg);
    }
    .postCoverPlaceholder i { font-size: 3rem; color: rgba(255,255,255,0.2); }

    .postByline { margin-top: var(--spaceSm); font-size: var(--fontSizeSmall); color: rgba(255,255,255,0.75); letter-spacing: 0.02em; }
    .postBylineName { color: var(--colorSecondary); text-decoration: none; font-weight: 600; }
    .postBylineName:hover { text-decoration: underline; }
    .postBook { display: grid; grid-template-columns: 120px 1fr; gap: var(--spaceMd); align-items: center; margin-top: var(--spaceLg); padding: var(--spaceMd); border-radius: 16px; background: rgba(88,98,163,0.06); border: 1px solid rgba(88,98,163,0.15); }
    .postBook + .postBook { margin-top: var(--spaceSm); }
    .postBookCover { width: 100%; height: auto; border-radius: 6px; box-shadow: 0 12px 28px rgba(88,98,163,0.18); }
    .postBookLabel { display: block; font-size: var(--fontSizeCredential); font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--colorPrimary); }
    .postBookTitle { font-family: var(--fontDisplay); font-size: var(--fontSizeSubTitle); font-weight: 700; color: var(--colorTextOnLight); margin: var(--spaceXs) 0; }
    .postBookBlurb { font-size: var(--fontSizeSmall); line-height: var(--lineHeightBody); color: var(--colorTextOnLight); margin-bottom: var(--spaceSm); }
    .postAuthor { margin-top: var(--spaceMd); padding: var(--spaceMd); border-top: 1px solid rgba(88,98,163,0.15); border-bottom: 1px solid rgba(88,98,163,0.15); }
    .postAuthorName { font-family: var(--fontDisplay); font-size: var(--fontSizeSubTitle); font-weight: 700; color: var(--colorTextOnLight); margin-top: var(--spaceXs); }
    .postAuthorCredentials { font-size: var(--fontSizeCredential); color: var(--colorPrimary); letter-spacing: 0.04em; }
    .postAuthorBio { font-size: var(--fontSizeSmall); line-height: var(--lineHeightBody); color: var(--colorTextOnLight); margin: var(--spaceXs) 0; }
    .postAuthorLink { font-size: var(--fontSizeSmall); font-weight: 600; color: var(--colorPrimary); }
    .postRelated { margin-top: var(--spaceMd); }
    .postRelatedHeading { font-family: var(--fontDisplay); font-size: var(--fontSizeSubTitle); font-weight: 700; color: var(--colorTextOnLight); margin-bottom: var(--spaceXs); }
    .postRelatedList { list-style: none; padding: 0; margin: 0; }
    .postRelatedList li { padding: var(--spaceXs) 0; border-bottom: 1px solid rgba(88,98,163,0.10); }
    .postRelatedLink { font-size: var(--fontSizeBody); font-weight: 600; color: var(--colorPrimary); text-decoration: none; }
    .postRelatedLink:hover { text-decoration: underline; }
    @media (max-width: 576px) { .postBook { grid-template-columns: 1fr; text-align: center; } .postBookCover { max-width: 140px; margin: 0 auto; } }

    .postContent {
      font-size: var(--fontSizeBody);
      color: var(--colorTextOnLight);
      line-height: 1.88;
      opacity: 0.88;
    }
    .postContent p { margin-bottom: 1.1em; }
    .postContent h2, .postContent h3 {
      font-family: var(--fontDisplay);
      font-weight: 600;
      color: #5862a3;
      margin-top: 1.6em;
      margin-bottom: 0.5em;
      opacity: 1;
    }
    .postContent img {
      max-width: 100%;
      height: auto;
      display: block;
      border-radius: 10px;
      margin: 1.5em 0;
    }
    .postContent a {
      color: #5862a3;
      text-decoration: none;
      border-bottom: 1px solid rgba(88,98,163,0.30);
      transition: color 0.2s, border-color 0.2s;
    }
    .postContent a:hover { color: #3a4395; border-bottom-color: #5862a3; }

    .postNotice {
      margin-top: var(--spaceLg);
      padding: var(--spaceSm) var(--spaceMd);
      border-left: 3px solid rgba(88,98,163,0.35);
      background: rgba(88,98,163,0.05);
      border-radius: 0 8px 8px 0;
      font-size: 0.88rem;
      line-height: 1.7;
      color: var(--colorTextOnLight);
    }
    .postNotice strong { color: #5862a3; font-weight: 600; }

    .postShare {
      margin-top: var(--spaceLg);
      padding-top: var(--spaceMd);
      border-top: 1px solid rgba(88,98,163,0.12);
      display: flex;
      align-items: center;
      gap: var(--spaceSm);
      flex-wrap: wrap;
    }
    .postShareLabel {
      font-size: 0.78rem;
      font-weight: 600;
      letter-spacing: 0.1em;
      text-transform: uppercase;
      color: var(--colorTextOnLight);
      opacity: 0.45;
      flex-shrink: 0;
    }
    .postShareBtn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 0.82rem;
      font-weight: 600;
      padding: 0.42rem 1rem;
      border-radius: 100px;
      border: 1px solid rgba(88,98,163,0.22);
      background: transparent;
      color: var(--colorPrimary);
      cursor: pointer;
      text-decoration: none;
      transition: background 0.22s, color 0.22s, border-color 0.22s;
    }
    .postShareBtn:hover {
      background: var(--colorPrimary);
      color: #fff;
      border-color: var(--colorPrimary);
    }
    .postBackFooter {
      margin-top: var(--spaceLg);
      text-align: center;
    }
    .postHeroShare {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
      margin-top: var(--spaceMd);
    }
    .postHeroShareBtn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-family: var(--fontBody);
      font-size: 0.82rem;
      font-weight: 600;
      padding: 0.4rem 1rem;
      border-radius: 100px;
      border: 1px solid rgba(255,255,255,0.28);
      background: rgba(255,255,255,0.10);
      color: rgba(255,255,255,0.85);
      cursor: pointer;
      text-decoration: none;
      backdrop-filter: blur(8px);
      -webkit-backdrop-filter: blur(8px);
      transition: background 0.2s, color 0.2s, border-color 0.2s;
    }
    .postHeroShareBtn:hover {
      background: rgba(255,255,255,0.22);
      color: #fff;
      border-color: rgba(255,255,255,0.5);
    }
  </style>

</head>
<body>

  <a href="#main-content" class="skipToContent">Skip to main content</a>

  <div class="pageLoader" id="pageLoader">
    <div class="pageLoaderInner">
      <span class="pageLoaderText">Nyema Hermiston</span>
      <div class="pageLoaderBar" aria-hidden="true"><div class="pageLoaderBarFill"></div></div>
    </div>
  </div>

  <div class="scrollProgressBar" id="scrollProgressBar"></div>
  <div class="customCursor" id="customCursor"></div>

  <nav class="siteNav scrolled" id="siteNav" role="navigation" aria-label="Main navigation">
    <div class="container">
      <div class="navInner">
        <a href="/" class="navLogo" aria-label="Nyema Hermiston Home">
          <span class="navLogoText">
            <span class="navLogoName">Nyema Hermiston</span>
            <span class="navLogoTagline">RN ND Adv Dip Hom BScHons</span>
          </span>
        </a>
        <ul class="navLinks" role="list">
          <li><a href="/"           class="navLink">Home</a></li>
          <li><a href="/about"      class="navLink">About</a></li>
          <li><a href="/books"      class="navLink">Books</a></li>
          <li><a href="/mediaPress" class="navLink">Media</a></li>
          <li><a href="/speaking"   class="navLink">Speaking</a></li>
          <li><a href="/blog"       class="navLink active">Blog</a></li>
          <li><a href="/videos"     class="navLink">Videos</a></li>
          <li><a href="/events"     class="navLink">Events</a></li>
          <li><a href="/contact"    class="navLink navCta btnPrimary">Contact</a></li>
        </ul>
        <button class="navHamburger" id="navHamburger" aria-label="Open menu" aria-expanded="false">
          <span class="navHamburgerLine"></span>
          <span class="navHamburgerLine"></span>
          <span class="navHamburgerLine"></span>
        </button>
      </div>
    </div>
  </nav>

  <div class="navOverlay" id="navOverlay" role="navigation" aria-label="Mobile navigation">
    <div class="navOverlayInner">
      <nav class="navOverlayLinks">
        <a href="/"           class="navOverlayLink">Home</a>
        <a href="/about"      class="navOverlayLink">About</a>
        <a href="/books"      class="navOverlayLink">Books</a>
        <a href="/mediaPress" class="navOverlayLink">Media</a>
        <a href="/speaking"   class="navOverlayLink">Speaking</a>
        <a href="/blog"       class="navOverlayLink">Blog</a>
        <a href="/videos"     class="navOverlayLink">Videos</a>
        <a href="/events"     class="navOverlayLink">Events</a>
        <a href="/contact"    class="navOverlayLink navOverlayLinkCta">Contact</a>
      </nav>
    </div>
  </div>

  <main id="main-content">

    <section class="postHero" aria-label="Post header">
      <div class="container postHeroContent" data-aos="fade-up">
        <a href="/blog" class="postBackLink">
          <i class="ri-arrow-left-line" aria-hidden="true"></i> Back to Blog
        </a>
        <div class="postHeroMeta">
          <?php if ($post['category']): ?>
          <span class="postHeroCategory"><?= esc($post['category']) ?></span>
          <?php endif; ?>
          <?php if ($post['dateStr']): ?>
          <span class="postHeroDate"><?= esc($post['dateStr']) ?></span>
          <?php endif; ?>
          <?php if (!empty($post['updatedStr'])): ?>
          <span class="postHeroDate">Updated <?= esc($post['updatedStr']) ?></span>
          <?php endif; ?>
        </div>
        <h1 class="postHeroTitle"><?= esc($post['title']) ?></h1>
        <p class="postByline">By <a href="/about" class="postBylineName">Nyema Hermiston</a>, RN ND Adv Dip Hom BScHons</p>
        <span class="postHeroRule" aria-hidden="true"></span>
        <div class="postHeroShare">
          <button class="postHeroShareBtn" id="copyLinkBtnTop" aria-label="Copy link">
            <i class="ri-links-line" aria-hidden="true"></i> Copy Link
          </button>
          <button class="postHeroShareBtn" id="nativeShareBtn" aria-label="Share">
            <i class="ri-share-forward-line" aria-hidden="true"></i> Share
          </button>
        </div>
      </div>
    </section>

    <section class="postSection">
      <div class="container">
        <article class="postArticle" data-aos="fade-up">

          <?php if ($post['image']): ?>
          <img src="<?= esc(articleImage($post['image'], 1200)) ?>" alt="<?= esc($post['title']) ?>" class="postCoverImg" loading="eager" fetchpriority="high" onerror="this.onerror=null;this.src=<?= esc(json_encode($post['image'], JSON_UNESCAPED_SLASHES)) ?>">
          <?php else: ?>
          <div class="postCoverPlaceholder" aria-hidden="true">
            <i class="ri-article-line"></i>
          </div>
          <?php endif; ?>

          <div class="postContent" id="postContent"><?= articleHtml($post['content']) ?></div>

          <p class="postNotice"><strong>General information.</strong> This article shares research and Nyema's professional experience for general information. It is not a substitute for personal advice from a qualified health practitioner who knows you or your child.</p>

          <div class="postShare">
            <span class="postShareLabel">Share</span>
            <button class="postShareBtn" id="copyLinkBtn">
              <i class="ri-links-line" aria-hidden="true"></i> Copy Link
            </button>
            <a class="postShareBtn"
               href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($ogUrl) ?>"
               target="_blank" rel="noopener noreferrer">
              <i class="ri-facebook-fill" aria-hidden="true"></i> Facebook
            </a>
            <a class="postShareBtn"
               href="https://www.linkedin.com/sharing/share-offsite/?url=<?= urlencode($ogUrl) ?>"
               target="_blank" rel="noopener noreferrer">
              <i class="ri-linkedin-fill" aria-hidden="true"></i> LinkedIn
            </a>
          </div>

          <?php foreach ($relatedBooks as $i => $book): ?>
          <aside class="postBook" aria-labelledby="postBookHeading<?= $i ?>">
            <img src="<?= esc($book['cover']) ?>" width="<?= $book['width'] ?>" height="<?= $book['height'] ?>" alt="<?= esc($book['title']) ?> book cover" class="postBookCover" loading="lazy">
            <div class="postBookBody">
              <span class="postBookLabel">Read more in Nyema's book</span>
              <h2 class="postBookTitle" id="postBookHeading<?= $i ?>"><?= esc($book['title']) ?></h2>
              <p class="postBookBlurb"><?= esc($book['blurb']) ?></p>
              <a href="/book/<?= esc($book['slug']) ?>" class="btnPrimary">About the book</a>
            </div>
          </aside>
          <?php endforeach; ?>

          <aside class="postAuthor" aria-labelledby="postAuthorHeading">
            <span class="postBookLabel">About the author</span>
            <h2 class="postAuthorName" id="postAuthorHeading">Nyema Hermiston</h2>
            <p class="postAuthorCredentials">RN ND Adv Dip Hom BScHons</p>
            <p class="postAuthorBio">Registered Nurse, Naturopath and Homeopath with over 30 years of clinical experience, author of four books and President of The Aurum Project.</p>
            <a href="/about" class="postAuthorLink">More about Nyema</a> &middot; <a href="/books" class="postAuthorLink">Nyema's books</a>
          </aside>

          <?php if ($relatedPosts): ?>
          <nav class="postRelated" aria-labelledby="postRelatedHeading">
            <h2 class="postRelatedHeading" id="postRelatedHeading"><?= esc($relatedHeading) ?></h2>
            <ul class="postRelatedList">
              <?php foreach ($relatedPosts as $rp): ?>
              <li><a href="/blog/<?= esc($rp['slug']) ?>" class="postRelatedLink"><?= esc($rp['title']) ?></a></li>
              <?php endforeach; ?>
            </ul>
          </nav>
          <?php endif; ?>

          <div class="postBackFooter">
            <a href="/blog" class="btnPrimary">
              <i class="ri-arrow-left-line" aria-hidden="true"></i> Back to All Articles
            </a>
          </div>

        </article>
      </div>
    </section>

  </main>

  <footer class="siteFooter" role="contentinfo">
    <div class="container">
      <div class="footerMission" aria-hidden="true">
        <span class="footerMissionQuote">Empowering parents through evidence, not fear.</span>
      </div>
      <div class="footerGrid">
        <div class="footerBrand">
          <a href="/" aria-label="Nyema Hermiston Home"><span class="footerLogoName">Nyema Hermiston</span></a>
          <span class="footerLogoTagline">RN ND Adv Dip Hom BScHons</span>
          <p class="footerTagline">Evidence-based natural health writing for parents and practitioners who want the full picture.</p>
        </div>
        <nav aria-label="Footer navigation">
          <span class="footerColHeading">Explore</span>
          <ul class="footerLinks" role="list">
            <li><a href="/"           class="footerLink">Home</a></li>
            <li><a href="/about"      class="footerLink">About</a></li>
            <li><a href="/books"      class="footerLink">Books</a></li>
            <li><a href="/mediaPress" class="footerLink">Media &amp; Press</a></li>
            <li><a href="/speaking"   class="footerLink">Speaking</a></li>
            <li><a href="/blog"       class="footerLink">Blog</a></li>
            <li><a href="/events"     class="footerLink">Events</a></li>
            <li><a href="/contact"    class="footerLink">Contact</a></li>
          </ul>
        </nav>
        <div>
          <span class="footerColHeading">Affiliations</span>
          <ul class="footerLinks" role="list">
            <li><a href="https://karunahealthcare.com.au" class="footerLink" target="_blank" rel="noopener noreferrer">Karuna Health Care</a></li>
          </ul>
        </div>
        <div>
          <span class="footerColHeading">Connect</span>
          <div class="footerSocial">
            <a class="footerSocialLink" href="https://www.instagram.com/autism_research_for_parents/" target="_blank" rel="noopener noreferrer" aria-label="Instagram"><i class="ri-instagram-fill" aria-hidden="true"></i></a>
            <a class="footerSocialLink" href="https://web.facebook.com/people/Nyema-Hermiston-Author/61579045115978/" target="_blank" rel="noopener noreferrer" aria-label="Facebook"><i class="ri-facebook-fill" aria-hidden="true"></i></a>
            <a class="footerSocialLink" href="https://www.goodreads.com/author/show/7400285.Nyema_Hermiston" target="_blank" rel="noopener noreferrer" aria-label="Goodreads"><i class="ri-book-open-fill" aria-hidden="true"></i></a>
            <a class="footerSocialLink" href="https://www.amazon.com/author/nyemahermiston" target="_blank" rel="noopener noreferrer" aria-label="Amazon"><i class="ri-amazon-fill" aria-hidden="true"></i></a>
          </div>
        </div>
      </div>
      <div class="footerBottom">
        <span class="footerCopyright">© 2026 Nyema Hermiston. All rights reserved.</span>
        <div class="footerLegal">
          <a href="/privacy" class="footerLegalLink">Privacy Policy</a>
          <span class="footerLegalSep" aria-hidden="true"></span>
          <a href="https://tubedra.com" class="footerLegalLink" target="_blank" rel="noopener noreferrer">Site by Tubedra</a>
        </div>
      </div>
    </div>
  </footer>

  <button class="backToTop" id="backToTop" aria-label="Back to top">↑</button>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
  <script src="/assets/js/main.js"></script>
  <script src="/assets/js/navScroll.js"></script>
  <script src="/assets/js/features.js"></script>

  <script>
    var postUrl   = <?= json_encode($ogUrl) ?>;
    var postTitle = <?= json_encode($ogTitle) ?>;

    function copyToClipboard(btn) {
      if (navigator.clipboard) {
        navigator.clipboard.writeText(postUrl).then(function() {
          btn.innerHTML = '<i class="ri-check-line" aria-hidden="true"></i> Copied!';
          setTimeout(function() { btn.innerHTML = '<i class="ri-links-line" aria-hidden="true"></i> Copy Link'; }, 2000);
        });
      } else {
        var inp = document.createElement('input');
        inp.value = postUrl;
        document.body.appendChild(inp);
        inp.select();
        document.execCommand('copy');
        document.body.removeChild(inp);
        btn.innerHTML = '<i class="ri-check-line" aria-hidden="true"></i> Copied!';
        setTimeout(function() { btn.innerHTML = '<i class="ri-links-line" aria-hidden="true"></i> Copy Link'; }, 2000);
      }
    }

    document.getElementById('copyLinkBtn').addEventListener('click', function() { copyToClipboard(this); });
    document.getElementById('copyLinkBtnTop').addEventListener('click', function() { copyToClipboard(this); });

    document.getElementById('nativeShareBtn').addEventListener('click', function() {
      if (navigator.share) {
        navigator.share({ title: postTitle, url: postUrl });
      } else {
        copyToClipboard(document.getElementById('copyLinkBtnTop'));
      }
    });
  </script>

  <div class="cookieBanner" id="cookieBanner" role="region" aria-label="Cookie consent">
    <p class="cookieBannerHeading">We use cookies</p>
    <p class="cookieBannerText">
      This site uses cookies to improve your experience and analyse anonymous traffic.
      <a href="/privacy">Privacy Policy</a>
    </p>
    <div class="cookieBannerActions">
      <button class="cookieBannerAccept">Accept All</button>
      <button class="cookieBannerDecline">Decline</button>
    </div>
  </div>

  <div class="newsletterPopup" id="newsletterPopup" role="dialog" aria-modal="true" aria-labelledby="popupHeadline">
    <div class="newsletterPopupOverlay" id="newsletterPopupOverlay"></div>
    <div class="newsletterPopupCard">
      <button class="newsletterPopupClose" id="newsletterPopupClose" aria-label="Close newsletter popup">
        <i class="ri-close-line" aria-hidden="true"></i>
      </button>
      <div class="newsletterPopupIcon" aria-hidden="true"><i class="ri-mail-open-line"></i></div>
      <span class="newsletterPopupLabel">Stay Connected</span>
      <p class="newsletterPopupHeadline" id="popupHeadline">Discover Nyema's Latest Research</p>
      <p class="newsletterPopupSubtext">Join the community to receive evidence-based natural health insights directly in their inbox.</p>
      <div class="newsletterPopupBenefits" aria-label="What you receive">
        <span><i class="ri-check-line" aria-hidden="true"></i> Research Insights</span>
        <span><i class="ri-check-line" aria-hidden="true"></i> Clinical Guidance</span>
        <span><i class="ri-check-line" aria-hidden="true"></i> Book Updates</span>
      </div>
      <form class="newsletterPopupForm" id="newsletterPopupForm" novalidate>
        <label for="newsletterPopupEmail" class="srOnly">Email Address</label>
        <input type="email" id="newsletterPopupEmail" name="email" class="newsletterPopupInput" placeholder="Your email address" required autocomplete="email">
        <button type="submit" class="newsletterPopupSubmit">Subscribe Now</button>
      </form>
      <div class="newsletterPopupSuccess" id="newsletterPopupSuccess" role="status">
        Thank you for subscribing. You will hear from Nyema soon.
      </div>
      <p class="newsletterPopupPrivacy"><i class="ri-lock-line" aria-hidden="true"></i> No spam. Unsubscribe anytime.</p>
      <span class="newsletterPopupSkip" id="newsletterPopupSkip">No thanks</span>
    </div>
  </div>

</body>
</html>
