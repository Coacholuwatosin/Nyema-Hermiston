<?php
// Blog editor support: keeps each person's unsaved writing on the server while they write,
// so nothing is lost if the browser closes, the connection drops or the sign-in expires.
// Also tells the editor which books can be linked to an article.
require __DIR__ . '/private/config.php';

require __DIR__ . '/adminSession.php';
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

if (empty($_SESSION['admin_authed']) || (time() - ($_SESSION['admin_last'] ?? 0) >= SESSION_TIMEOUT)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Session expired. Please log in again.']);
    exit;
}
$_SESSION['admin_last'] = time();

$body   = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
$action = $_GET['action'] ?? ($body['action'] ?? '');
$key    = (string)($_GET['key'] ?? ($body['key'] ?? ''));

// One file per person, holding their unsaved writing per article ("new" for an article not yet saved)
$dir  = __DIR__ . '/private/drafts';
$file = $dir . '/' . sha1(strtolower($_SESSION['admin_username'] ?? 'admin')) . '.json';

function loadDrafts($file) {
    if (!is_file($file)) return [];
    $d = json_decode((string)file_get_contents($file), true);
    return is_array($d) ? $d : [];
}

function storeDrafts($dir, $file, $drafts) {
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    return file_put_contents($file, json_encode($drafts, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
}

function validKey($key) {
    return (bool)preg_match('/^[A-Za-z0-9_-]{1,64}$/', $key);
}

if ($action === 'draft_get') {
    if (!validKey($key)) { http_response_code(400); echo json_encode(['status' => 'error']); exit; }
    $drafts = loadDrafts($file);
    echo json_encode(['status' => 'success', 'draft' => $drafts[$key] ?? null]);

} elseif ($action === 'draft_list') {
    $list = [];
    foreach (loadDrafts($file) as $k => $d) {
        $list[] = ['key' => $k, 'title' => (string)($d['title'] ?? ''), 'savedAt' => (int)($d['savedAt'] ?? 0)];
    }
    usort($list, fn($a, $b) => $b['savedAt'] - $a['savedAt']);
    echo json_encode(['status' => 'success', 'drafts' => $list]);

} elseif ($action === 'draft_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $draft = $body['draft'] ?? null;
    if (!validKey($key) || !is_array($draft)) { http_response_code(400); echo json_encode(['status' => 'error']); exit; }
    $fields = ['title', 'date', 'category', 'excerpt', 'content', 'imageUrl', 'seoTitle', 'seoDescription', 'editingId'];
    $clean = [];
    foreach ($fields as $f) $clean[$f] = is_scalar($draft[$f] ?? null) ? (string)$draft[$f] : '';
    $clean['books'] = array_values(array_filter((array)($draft['books'] ?? []), 'is_string'));
    $clean['savedAt'] = time();
    if (strlen(json_encode($clean)) > 600000) { http_response_code(413); echo json_encode(['status' => 'error', 'message' => 'Too large']); exit; }

    $drafts = loadDrafts($file);
    $drafts[$key] = $clean;
    // Keep the 20 most recent pieces of unsaved writing
    uasort($drafts, fn($a, $b) => ($b['savedAt'] ?? 0) - ($a['savedAt'] ?? 0));
    $drafts = array_slice($drafts, 0, 20, true);
    echo json_encode(storeDrafts($dir, $file, $drafts)
        ? ['status' => 'success', 'savedAt' => $clean['savedAt']]
        : ['status' => 'error', 'message' => 'Could not store']);

} elseif ($action === 'draft_clear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validKey($key)) { http_response_code(400); echo json_encode(['status' => 'error']); exit; }
    $drafts = loadDrafts($file);
    unset($drafts[$key]);
    storeDrafts($dir, $file, $drafts);
    echo json_encode(['status' => 'success']);

} elseif ($action === 'books') {
    // The books an article can link to, and the book boxes already agreed for published articles
    require __DIR__ . '/blogData.php';
    $books = [];
    foreach (blogBooks() as $slug => $b) $books[] = ['slug' => $slug, 'title' => $b['title']];
    $defaults = [];
    foreach (fetchPosts() ?? [] as $p) {
        if ($p['id'] ?? '') $defaults[$p['id']] = articleBookSlugs($p);
    }
    echo json_encode(['status' => 'success', 'books' => $books, 'defaults' => $defaults]);

} else {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
}
