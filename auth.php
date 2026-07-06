<?php
require __DIR__ . '/private/config.php';

session_start();
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

define('OWNER_EMAIL', 'nyema@karunahealthcare.com.au');
define('SITE_URL',    'https://nyemahermiston.com.au');

$USERS_FILE = __DIR__ . '/private/users.json';
$action     = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Users storage ─────────────────────────────────────────────────────────────
function loadUsers($file) {
    if (!file_exists($file)) return [];
    $d = json_decode(file_get_contents($file), true);
    return is_array($d) ? $d : [];
}

function saveUsers($file, $users) {
    file_put_contents($file, json_encode($users, JSON_PRETTY_PRINT), LOCK_EX);
}

// Auto-create users.json from existing ADMIN_HASH on first deploy
function initUsers($file) {
    if (file_exists($file)) return;
    $users = [
        'nyema' => [
            'username' => 'nyema',
            'name'     => 'Nyema Hermiston',
            'role'     => 'admin',
            'hash'     => ADMIN_HASH,
            'created'  => time(),
            'active'   => true,
        ]
    ];
    saveUsers($file, $users);
}
initUsers($USERS_FILE);

// ── IP status ─────────────────────────────────────────────────────────────────
function ipStatus($ip, $deviceToken = '') {
    $wl  = __DIR__ . '/private/whitelist.json';
    $tmp = __DIR__ . '/private/temp_access.json';
    $tok = __DIR__ . '/private/pending_tokens.json';
    $dtf = __DIR__ . '/private/device_tokens.json';

    $whitelist = file_exists($wl) ? json_decode(file_get_contents($wl), true) : [];
    if (in_array($ip, $whitelist)) return 'allowed';

    $tmpAccess = file_exists($tmp) ? json_decode(file_get_contents($tmp), true) : [];
    if (isset($tmpAccess[$ip]) && $tmpAccess[$ip] > time()) return 'allowed';

    if ($deviceToken) {
        $deviceTokens = file_exists($dtf) ? json_decode(file_get_contents($dtf), true) : [];
        if (isset($deviceTokens[$deviceToken])) {
            $dt = $deviceTokens[$deviceToken];
            if ($dt['expires'] === 0 || $dt['expires'] > time()) return 'allowed';
        }
    }

    $tokens = file_exists($tok) ? json_decode(file_get_contents($tok), true) : [];
    foreach ($tokens as $data) {
        if ($data['ip'] === $ip && $data['expires'] > time()) {
            if ($data['status'] === 'pending')  return 'pending';
            if ($data['status'] === 'denied')   return 'denied';
            if (in_array($data['status'], ['approved_once', 'approved_forever'])) return 'allowed';
        }
    }
    return 'unknown';
}

// ── Auth guards ───────────────────────────────────────────────────────────────
function requireAuth() {
    if (empty($_SESSION['admin_authed']) || (time() - ($_SESSION['admin_last'] ?? 0) >= SESSION_TIMEOUT)) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
        exit;
    }
    $_SESSION['admin_last'] = time();
}

function requireAdmin() {
    requireAuth();
    if (($_SESSION['admin_role'] ?? '') !== 'admin') {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Admin access required.']);
        exit;
    }
}

// ── Login ─────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'login') {

    $ip          = $_SERVER['REMOTE_ADDR'];
    $deviceToken = trim($_POST['device_token'] ?? $_GET['device_token'] ?? '');
    if (!in_array(ipStatus($ip, $deviceToken), ['allowed'])) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Access not authorised.']);
        exit;
    }

    $attempts  = $_SESSION['login_attempts']  ?? 0;
    $lockUntil = $_SESSION['login_lock_until'] ?? 0;

    if ($lockUntil > time()) {
        $wait = ceil(($lockUntil - time()) / 60);
        http_response_code(429);
        echo json_encode(['status' => 'error', 'message' => "Too many failed attempts. Try again in {$wait} minute(s)."]);
        exit;
    }

    $username = strtolower(trim($_POST['username'] ?? ''));
    $pw       = $_POST['password'] ?? '';

    global $USERS_FILE;
    $users = loadUsers($USERS_FILE);
    $user  = $users[$username] ?? null;

    if ($user && ($user['active'] ?? true) && password_verify($pw, $user['hash'])) {
        unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
        session_regenerate_id(true);
        $_SESSION['admin_authed']   = true;
        $_SESSION['admin_last']     = time();
        $_SESSION['admin_username'] = $user['username'];
        $_SESSION['admin_name']     = $user['name'];
        $_SESSION['admin_role']     = $user['role'];
        echo json_encode([
            'status'   => 'success',
            'username' => $user['username'],
            'name'     => $user['name'],
            'role'     => $user['role'],
        ]);
    } else {
        $attempts++;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= MAX_ATTEMPTS) {
            $_SESSION['login_lock_until'] = time() + LOCKOUT_SECONDS;
            $_SESSION['login_attempts']   = 0;
            http_response_code(429);
            echo json_encode(['status' => 'error', 'message' => 'Too many failed attempts. Locked for 15 minutes.']);
        } else {
            $left = MAX_ATTEMPTS - $attempts;
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => "Incorrect username or password. {$left} attempt(s) remaining."]);
        }
    }

// ── Session check ─────────────────────────────────────────────────────────────
} elseif ($action === 'check') {

    if (!empty($_SESSION['admin_authed'])) {
        if (time() - ($_SESSION['admin_last'] ?? 0) < SESSION_TIMEOUT) {
            $_SESSION['admin_last'] = time();
            echo json_encode([
                'status'   => 'ok',
                'username' => $_SESSION['admin_username'] ?? 'nyema',
                'name'     => $_SESSION['admin_name']     ?? 'Nyema Hermiston',
                'role'     => $_SESSION['admin_role']     ?? 'admin',
            ]);
        } else {
            session_destroy();
            echo json_encode(['status' => 'expired']);
        }
    } else {
        echo json_encode(['status' => 'unauthenticated']);
    }

// ── IP status check ───────────────────────────────────────────────────────────
} elseif ($action === 'check_ip') {

    $deviceToken = trim($_GET['device_token'] ?? '');
    echo json_encode(['status' => ipStatus($_SERVER['REMOTE_ADDR'], $deviceToken)]);

// ── Request access ────────────────────────────────────────────────────────────
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'request_access') {

    $ip          = $_SERVER['REMOTE_ADDR'];
    $name        = trim($_POST['name'] ?? '');
    $deviceToken = trim($_POST['device_token'] ?? '');
    $tokFile     = __DIR__ . '/private/pending_tokens.json';
    $tokens      = file_exists($tokFile) ? json_decode(file_get_contents($tokFile), true) : [];

    foreach ($tokens as $data) {
        if ($data['ip'] === $ip && $data['status'] === 'pending' && $data['expires'] > time()) {
            echo json_encode(['status' => 'already_pending']);
            exit;
        }
    }

    $token   = bin2hex(random_bytes(32));
    $expires = time() + 86400;
    $tokens[$token] = ['ip' => $ip, 'name' => $name, 'device_token' => $deviceToken, 'created' => time(), 'expires' => $expires, 'status' => 'pending'];
    file_put_contents($tokFile, json_encode($tokens), LOCK_EX);

    $time     = gmdate('d M Y, H:i') . ' UTC';
    $nameRow  = $name ? "<tr><td style='padding:4px 16px 4px 0;color:#888'>From</td><td><strong>" . htmlspecialchars($name) . "</strong></td></tr>" : '';
    $once     = SITE_URL . '/ip_access.php?token=' . $token . '&action=once';
    $forever  = SITE_URL . '/ip_access.php?token=' . $token . '&action=forever';
    $deny     = SITE_URL . '/ip_access.php?token=' . $token . '&action=deny';

    $subject  = 'Blog Admin Access Request' . ($name ? " from {$name}" : '') . ' – Nyema Hermiston';
    $body     = "<html><body style='font-family:sans-serif;max-width:520px;margin:0 auto;padding:2rem'>
<h2 style='color:#5862a3;margin-bottom:0.5rem'>Blog Admin Access Request</h2>
<p>Someone is requesting access to your blog admin panel.</p>
<table style='border-collapse:collapse;margin-bottom:1.5rem'>
  {$nameRow}
  <tr><td style='padding:4px 16px 4px 0;color:#888'>IP Address</td><td><strong>{$ip}</strong></td></tr>
  <tr><td style='padding:4px 16px 4px 0;color:#888'>Time</td><td>{$time}</td></tr>
</table>
<p style='margin-bottom:1rem'>Choose what to do:</p>
<a href='{$once}' style='display:inline-block;background:#2d9c6e;color:#fff;padding:0.65rem 1.25rem;border-radius:6px;text-decoration:none;font-weight:600;margin:0.25rem 0.4rem 0.25rem 0'>Approve for 7 days</a>
<a href='{$forever}' style='display:inline-block;background:#5862a3;color:#fff;padding:0.65rem 1.25rem;border-radius:6px;text-decoration:none;font-weight:600;margin:0.25rem 0.4rem 0.25rem 0'>Approve permanently</a>
<a href='{$deny}' style='display:inline-block;background:#c0392b;color:#fff;padding:0.65rem 1.25rem;border-radius:6px;text-decoration:none;font-weight:600;margin:0.25rem 0.4rem 0.25rem 0'>Deny</a>
<p style='color:#aaa;font-size:0.82rem;margin-top:2rem'>This link expires in 24 hours. If you did not expect this, click Deny.</p>
</body></html>";

    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: noreply@nyemahermiston.com.au\r\n";
    mail(OWNER_EMAIL, $subject, $body, $headers);
    echo json_encode(['status' => 'pending']);

// ── List approved IPs (admin only) ────────────────────────────────────────────
} elseif ($action === 'list_ips') {

    requireAdmin();
    $wlFile  = __DIR__ . '/private/whitelist.json';
    $tmpFile = __DIR__ . '/private/temp_access.json';

    $permanent = file_exists($wlFile) ? json_decode(file_get_contents($wlFile), true) : [];
    $tmpRaw    = file_exists($tmpFile) ? json_decode(file_get_contents($tmpFile), true) : [];

    $temporary = [];
    $clean     = [];
    foreach ($tmpRaw as $ip => $exp) {
        if ($exp > time()) {
            $temporary[] = ['ip' => $ip, 'expires' => $exp, 'expires_human' => gmdate('d M Y, H:i', $exp) . ' UTC'];
            $clean[$ip]  = $exp;
        }
    }
    if (count($clean) !== count($tmpRaw)) file_put_contents($tmpFile, json_encode($clean), LOCK_EX);

    echo json_encode(['permanent' => array_values($permanent), 'temporary' => $temporary]);

// ── Remove IP (admin only) ────────────────────────────────────────────────────
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'remove_ip') {

    requireAdmin();
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $ip   = $data['ip']   ?? '';
    $type = $data['type'] ?? '';

    if (!$ip || !in_array($type, ['permanent', 'temporary'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
        exit;
    }

    if ($type === 'permanent') {
        $wlFile    = __DIR__ . '/private/whitelist.json';
        $whitelist = file_exists($wlFile) ? json_decode(file_get_contents($wlFile), true) : [];
        $whitelist = array_values(array_filter($whitelist, fn($i) => $i !== $ip));
        file_put_contents($wlFile, json_encode($whitelist), LOCK_EX);
    } else {
        $tmpFile   = __DIR__ . '/private/temp_access.json';
        $tmpAccess = file_exists($tmpFile) ? json_decode(file_get_contents($tmpFile), true) : [];
        unset($tmpAccess[$ip]);
        file_put_contents($tmpFile, json_encode($tmpAccess), LOCK_EX);
    }

    $tokFile      = __DIR__ . '/private/pending_tokens.json';
    $dtFile       = __DIR__ . '/private/device_tokens.json';
    $pendingToks  = file_exists($tokFile) ? json_decode(file_get_contents($tokFile), true) : [];
    $deviceTokens = file_exists($dtFile)  ? json_decode(file_get_contents($dtFile),  true) : [];
    $changed = false;
    foreach ($pendingToks as $tok => $rec) {
        if (($rec['ip'] ?? '') === $ip && !empty($rec['device_token'])) {
            unset($deviceTokens[$rec['device_token']]);
            $changed = true;
        }
    }
    if ($changed) file_put_contents($dtFile, json_encode($deviceTokens), LOCK_EX);

    echo json_encode(['status' => 'success']);

// ── List users (admin only) ───────────────────────────────────────────────────
} elseif ($action === 'list_users') {

    requireAdmin();
    global $USERS_FILE;
    $users = loadUsers($USERS_FILE);
    $safe  = [];
    foreach ($users as $u) {
        $safe[] = [
            'username' => $u['username'],
            'name'     => $u['name'],
            'role'     => $u['role'],
            'active'   => $u['active'] ?? true,
            'created'  => $u['created'] ?? 0,
        ];
    }
    echo json_encode(['status' => 'success', 'users' => $safe]);

// ── Add user (admin only) ─────────────────────────────────────────────────────
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'add_user') {

    requireAdmin();
    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $username = strtolower(trim($body['username'] ?? ''));
    $name     = trim($body['name'] ?? '');
    $role     = in_array($body['role'] ?? '', ['admin','editor']) ? $body['role'] : 'editor';
    $password = $body['password'] ?? '';

    if (!$username || !$name || !$password) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Username, name and password are required.']);
        exit;
    }
    if (!preg_match('/^[a-z0-9_]{2,20}$/', $username)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Username: 2–20 lowercase letters, numbers or underscores only.']);
        exit;
    }

    global $USERS_FILE;
    $users = loadUsers($USERS_FILE);
    if (isset($users[$username])) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => 'That username is already taken.']);
        exit;
    }

    $users[$username] = [
        'username' => $username,
        'name'     => $name,
        'role'     => $role,
        'hash'     => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
        'created'  => time(),
        'active'   => true,
    ];
    saveUsers($USERS_FILE, $users);
    echo json_encode(['status' => 'success']);

// ── Remove user (admin only) ──────────────────────────────────────────────────
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'remove_user') {

    requireAdmin();
    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $username = strtolower(trim($body['username'] ?? ''));

    if ($username === ($_SESSION['admin_username'] ?? '')) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => "You can't remove your own account."]);
        exit;
    }

    global $USERS_FILE;
    $users = loadUsers($USERS_FILE);
    unset($users[$username]);
    saveUsers($USERS_FILE, $users);
    echo json_encode(['status' => 'success']);

// ── Suspend / re-activate user (admin only) ───────────────────────────────────
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'toggle_user') {

    requireAdmin();
    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $username = strtolower(trim($body['username'] ?? ''));

    if ($username === ($_SESSION['admin_username'] ?? '')) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => "You can't suspend your own account."]);
        exit;
    }

    global $USERS_FILE;
    $users = loadUsers($USERS_FILE);
    if (!isset($users[$username])) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'User not found.']);
        exit;
    }

    $users[$username]['active'] = !($users[$username]['active'] ?? true);
    saveUsers($USERS_FILE, $users);
    echo json_encode(['status' => 'success', 'active' => $users[$username]['active']]);

// ── Logout ────────────────────────────────────────────────────────────────────
} elseif ($action === 'logout') {

    session_destroy();
    echo json_encode(['status' => 'ok']);

} else {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
}
