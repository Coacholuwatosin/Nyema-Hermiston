<?php
// Serves article photos at a sensible size from this website.
// The first request makes a resized copy of the original (kept on the image host) and stores it;
// later requests are served from the stored copy. Only photos used in the articles are handled;
// anything else, or any failure, goes straight to the original address.
// Usage: /image.php?src=<photo address>&w=<480|800|1200>
require __DIR__ . '/blogData.php';
// Making a copy of a large photo from a slow image host can take a while
@set_time_limit(60);

$src   = trim((string)($_GET['src'] ?? ''));
$width = (int)($_GET['w'] ?? 1200);
if (!in_array($width, [480, 800, 1200], true)) $width = 1200;

function sendOriginal($src) {
    if (preg_match('#^https://#i', $src)) {
        header('Cache-Control: no-store');
        header('Location: ' . $src, true, 302);
    } else {
        http_response_code(404);
    }
    exit;
}

if (!preg_match('#^https://[^\s"\'<>]+$#i', $src)) sendOriginal($src);

$useWebp  = function_exists('imagewebp');
$dir      = __DIR__ . '/private/imageCache';
$file     = $dir . '/' . sha1($src . '|' . $width) . ($useWebp ? '.webp' : '.jpg');
$mime     = $useWebp ? 'image/webp' : 'image/jpeg';

function sendFile($file, $mime) {
    $etag = '"' . filemtime($file) . '-' . filesize($file) . '"';
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=2592000');
    header('ETag: ' . $etag);
    header('X-Content-Type-Options: nosniff');
    if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
}

if (is_file($file)) sendFile($file, $mime);

// Only photos that appear in the articles
$known = false;
foreach (fetchPosts() ?? [] as $p) {
    if (($p['image'] ?? '') === $src) { $known = true; break; }
    if (strpos($p['content'] ?? '', $src) !== false || strpos($p['content'] ?? '', htmlspecialchars($src)) !== false) { $known = true; break; }
}
if (!$known) sendOriginal($src);

// Fetch the original (up to 20 MB)
$ch = curl_init($src);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 3,
    CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
    CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => 25,
    CURLOPT_NOPROGRESS     => false,
    CURLOPT_PROGRESSFUNCTION => function ($ch, $total, $done) { return $done > 20 * 1024 * 1024 ? 1 : 0; },
]);
$data = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
if ($data === false || $code !== 200 || !@getimagesizefromstring($data)) sendOriginal($src);

@ini_set('memory_limit', '512M');
$img = @imagecreatefromstring($data);
unset($data);
if (!$img) sendOriginal($src);

$w = imagesx($img);
$h = imagesy($img);
$newW = min($width, $w);
$newH = max(1, (int)round($h * $newW / $w));
$out = imagecreatetruecolor($newW, $newH);
if ($useWebp) {
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
} else {
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
}
imagecopyresampled($out, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
imagedestroy($img);

if (!is_dir($dir)) @mkdir($dir, 0755, true);
$tmp = $file . '.' . getmypid() . '.tmp';
$saved = $useWebp ? @imagewebp($out, $tmp, 80) : @imagejpeg($out, $tmp, 82);
imagedestroy($out);
if (!$saved || !@rename($tmp, $file)) { @unlink($tmp); sendOriginal($src); }
sendFile($file, $mime);
