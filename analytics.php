<?php
// Website traffic figures for the blog editor's dashboard, read from Google Analytics.
// Needs two files in private/ (see the setup guide):
//   analytics-key.json       the service account key downloaded from Google Cloud
//   analytics-property.txt   the Analytics property ID (numbers only, e.g. 412345678)
// Signed-in users only. Figures are kept for 10 minutes so the dashboard stays quick
// and well inside Google's free limits.

require __DIR__ . '/private/config.php';
require __DIR__ . '/adminSession.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

if (empty($_SESSION['admin_authed']) || (time() - ($_SESSION['admin_last'] ?? 0) >= SESSION_TIMEOUT)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
// Reading the figures does not count as activity, so an idle editor still times out normally
session_write_close();

$KEY_FILE      = __DIR__ . '/private/analytics-key.json';
$PROPERTY_FILE = __DIR__ . '/private/analytics-property.txt';
$CACHE_FILE    = __DIR__ . '/private/analytics-cache.json';
$TOKEN_FILE    = __DIR__ . '/private/analytics-token.json';
$CACHE_SECONDS = 600;

$TOKEN_URL = 'https://oauth2.googleapis.com/token';
$API_BASE  = 'https://analyticsdata.googleapis.com/v1beta/properties/';

function reply($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

if (!is_file($KEY_FILE) || !is_file($PROPERTY_FILE)) {
    reply(['status' => 'not_connected']);
}

$property = preg_replace('/\D/', '', (string)file_get_contents($PROPERTY_FILE));
$key      = json_decode((string)file_get_contents($KEY_FILE), true);
if (!$property || !is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
    reply(['status' => 'setup_error', 'message' => 'The Analytics key file or property ID in the private folder is not valid.']);
}

$fresh = empty($_GET['refresh']) ? false : true;
if (!$fresh && is_file($CACHE_FILE)) {
    $cached = json_decode((string)file_get_contents($CACHE_FILE), true);
    if (is_array($cached) && ($cached['fetched'] ?? 0) > time() - $CACHE_SECONDS) reply($cached);
}

function postJson($url, $body, $headers = []) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => is_string($body) ? $body : json_encode($body),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $out  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string)$out, true)];
}

function b64url($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

// Access token from the service account key (signed request, valid for one hour)
function accessToken($key, $tokenFile, $tokenUrl) {
    if (is_file($tokenFile)) {
        $t = json_decode((string)file_get_contents($tokenFile), true);
        if (is_array($t) && ($t['expires'] ?? 0) > time() + 60) return $t['token'];
    }
    $now    = time();
    $header = b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = b64url(json_encode([
        'iss'   => $key['client_email'],
        'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
        'aud'   => $tokenUrl,
        'iat'   => $now,
        'exp'   => $now + 3600,
    ]));
    $signature = '';
    if (!openssl_sign("$header.$claims", $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) return null;
    $assertion = "$header.$claims." . b64url($signature);
    [$code, $data] = postJson($tokenUrl, http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion'  => $assertion,
    ]), ['Content-Type: application/x-www-form-urlencoded']);
    if ($code !== 200 || empty($data['access_token'])) return null;
    file_put_contents($tokenFile, json_encode(['token' => $data['access_token'], 'expires' => $now + (int)($data['expires_in'] ?? 3600)]), LOCK_EX);
    return $data['access_token'];
}

$token = accessToken($key, $TOKEN_FILE, $TOKEN_URL);
if (!$token) reply(['status' => 'setup_error', 'message' => 'Google did not accept the Analytics key. Check the key file is the one downloaded for this project.']);
$auth = ['Authorization: Bearer ' . $token, 'Content-Type: application/json'];

$last28 = [['startDate' => '27daysAgo', 'endDate' => 'today']];
$batch = ['requests' => [
    // 0: daily visitors and page views, last 28 days
    ['dateRanges' => $last28, 'dimensions' => [['name' => 'date']],
     'metrics' => [['name' => 'activeUsers'], ['name' => 'screenPageViews']],
     'orderBys' => [['dimension' => ['dimensionName' => 'date']]]],
    // 1: this week against the week before
    ['dateRanges' => [['startDate' => '6daysAgo', 'endDate' => 'today', 'name' => 'thisWeek'],
                      ['startDate' => '13daysAgo', 'endDate' => '7daysAgo', 'name' => 'lastWeek']],
     'metrics' => [['name' => 'activeUsers'], ['name' => 'screenPageViews'], ['name' => 'sessions']]],
    // 2: most viewed pages
    ['dateRanges' => $last28, 'dimensions' => [['name' => 'pagePath']],
     'metrics' => [['name' => 'screenPageViews']],
     'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]], 'limit' => 7],
    // 3: where visitors came from
    ['dateRanges' => $last28, 'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
     'metrics' => [['name' => 'sessions']],
     'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]], 'limit' => 6],
    // 4: Buy button clicks per book
    ['dateRanges' => $last28, 'dimensions' => [['name' => 'customEvent:book_title']],
     'metrics' => [['name' => 'eventCount']],
     'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'stringFilter' => ['value' => 'buy_click']]],
     'orderBys' => [['metric' => ['metricName' => 'eventCount'], 'desc' => true]], 'limit' => 6],
]];

[$code, $data] = postJson($API_BASE . $property . ':batchRunReports', $batch, $auth);
if ($code !== 200 || empty($data['reports'])) {
    $msg = $data['error']['message'] ?? '';
    $hint = $code === 403
        ? 'The service account has not been given access to this Analytics property yet.'
        : 'Google Analytics did not return the figures (code ' . $code . ').';
    reply(['status' => 'setup_error', 'message' => $hint, 'detail' => mb_substr($msg, 0, 200)]);
}
[$codeRt, $rt] = postJson($API_BASE . $property . ':runRealtimeReport', ['metrics' => [['name' => 'activeUsers']]], $auth);

$rows = fn($r) => $r['rows'] ?? [];
$dim  = fn($row, $i = 0) => $row['dimensionValues'][$i]['value'] ?? '';
$met  = fn($row, $i = 0) => (int)round((float)($row['metricValues'][$i]['value'] ?? 0));
$reports = $data['reports'];

$daily = [];
foreach ($rows($reports[0]) as $row) {
    $d = $dim($row);
    $daily[] = ['date' => substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2), 'visitors' => $met($row, 0), 'views' => $met($row, 1)];
}

$week = ['thisWeek' => ['visitors' => 0, 'views' => 0, 'sessions' => 0], 'lastWeek' => ['visitors' => 0, 'views' => 0, 'sessions' => 0]];
foreach ($rows($reports[1]) as $row) {
    $range = $dim($row);
    if (isset($week[$range])) $week[$range] = ['visitors' => $met($row, 0), 'views' => $met($row, 1), 'sessions' => $met($row, 2)];
}

$list = function ($report) use ($rows, $dim, $met) {
    $out = [];
    foreach ($rows($report) as $row) {
        $name = $dim($row);
        if ($name === '' || $name === '(not set)') continue;
        $out[] = ['name' => $name, 'count' => $met($row)];
    }
    return $out;
};

$result = [
    'status'    => 'ok',
    'fetched'   => time(),
    'activeNow' => $codeRt === 200 ? (int)($rt['rows'][0]['metricValues'][0]['value'] ?? 0) : null,
    'week'      => $week,
    'daily'     => $daily,
    'pages'     => $list($reports[2]),
    'sources'   => $list($reports[3]),
    'books'     => $list($reports[4]),
];
file_put_contents($CACHE_FILE, json_encode($result), LOCK_EX);
reply($result);
