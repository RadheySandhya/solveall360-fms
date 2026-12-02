<?php
/**
 * SolveAll360 FMS — Authentication API (Credentials + Google OAuth 2.0 / GSI + Turnstile)
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/turnstile.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../database/seed.php';

FMS_DB::ensureSchema();
FMS_Auth::initSession();

$action = (string)($_GET['action'] ?? ($_POST['action'] ?? ''));

const FMS_LOGIN_WINDOW_MIN = 15;
const FMS_MAX_IP_ATTEMPTS = 25;
const FMS_MAX_ACCT_ATTEMPTS = 6;

function fms_acct_key(string $identifier): string {
    $norm = strtolower(preg_replace('/\s+/', '', $identifier));
    if (preg_match('/^[\d\+\-\(\)]{8,20}$/', $norm)) {
        $d = preg_replace('/\D/', '', $norm);
        if (strlen($d) >= 10) $norm = 'tel:' . substr($d, -10);
    }
    return hash('sha256', $norm);
}

function fms_login_blocked(string $identifier): bool {
    $since = date('Y-m-d H:i:s', time() - FMS_LOGIN_WINDOW_MIN * 60);
    $ip = sa_fms_client_ip();
    $acctCount = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_auth_attempts WHERE account_key = ? AND created_at > ?", [fms_acct_key($identifier), $since])['c'] ?? 0);
    $ipCount = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_auth_attempts WHERE ip = ? AND created_at > ?", [$ip, $since])['c'] ?? 0);
    return $acctCount >= FMS_MAX_ACCT_ATTEMPTS || $ipCount >= FMS_MAX_IP_ATTEMPTS;
}

function fms_record_fail(string $identifier): void {
    FMS_DB::execute("INSERT INTO fms_auth_attempts (account_key, ip, created_at) VALUES (?, ?, ?)", [fms_acct_key($identifier), sa_fms_client_ip(), date('Y-m-d H:i:s')]);
    if (random_int(1, 40) === 1) {
        FMS_DB::execute("DELETE FROM fms_auth_attempts WHERE created_at < ?", [date('Y-m-d H:i:s', time() - 86400)]);
    }
}

function fms_clear_fail(string $identifier): void {
    FMS_DB::execute("DELETE FROM fms_auth_attempts WHERE account_key = ?", [fms_acct_key($identifier)]);
}

function fms_find_or_provision_google_user(string $email, string $googleId, string $name): ?array {
    $user = null;
    if ($googleId !== '') {
        $user = FMS_DB::queryOne("SELECT * FROM fms_users WHERE google_id = ? AND is_active = 1 LIMIT 1", [$googleId]);
    }
    if (!$user && $email !== '') {
        $user = FMS_DB::queryOne("SELECT * FROM fms_users WHERE LOWER(email) = ? AND is_active = 1 LIMIT 1", [strtolower($email)]);
    }
    if ($user) {
        if (empty($user['google_id']) && $googleId !== '') {
            FMS_DB::execute("UPDATE fms_users SET google_id = ? WHERE id = ?", [$googleId, $user['id']]);
        }
        return $user;
    }

    // Create a workspace for new Google sign-ins (sample flows only; never the shared demo workspace)
    $compCode = 'WS-' . strtoupper(bin2hex(random_bytes(3)));
    $compName = trim($name) !== '' ? ($name . "'s Workspace") : 'FMS Workspace';
    FMS_DB::execute("INSERT INTO fms_companies (company_code, company_name, status) VALUES (?, ?, 'active')", [$compCode, $compName]);
    $newCompId = FMS_DB::lastInsertId();
    $userCode = 'FMS-U101';
    $randHash = password_hash(bin2hex(random_bytes(24)) . PASSWORD_PEPPER, PASSWORD_BCRYPT);
    FMS_DB::execute(
        "INSERT INTO fms_users (company_id, user_code, name, email, department, designation, role, password_hash, google_id, is_active) VALUES (?, ?, ?, ?, 'Operations', 'Workspace Owner', 'admin', ?, ?, 1)",
        [$newCompId, $userCode, $name ?: explode('@', $email)[0], strtolower($email), $randHash, $googleId]
    );
    $newUid = FMS_DB::lastInsertId();
    fms_seed_company($newCompId);
    return FMS_DB::queryOne("SELECT * FROM fms_users WHERE id = ?", [$newUid]);
}

// 1. Logout (POST + CSRF)
if ($action === 'logout') {
    FMS_Auth::requireCsrf();
    FMS_Auth::logout();
    json_success(['redirect' => APP_URL . '/login'], 'Logged out');
}

// 2. Credential Login
if ($action === 'login') {
    FMS_Auth::requireCsrf();
    $body = $_POST ?: fms_json_body();
    $identifier = trim((string)($body['identifier'] ?? ''));
    $password = (string)($body['password'] ?? '');
    $tsToken = (string)($body['cf-turnstile-response'] ?? $body['turnstile_token'] ?? '');

    $ts = sa_fms_verify_turnstile($tsToken, 'login');
    if (!$ts['ok']) {
        json_error($ts['error'], 400, 'TURNSTILE_FAILED');
    }
    if ($identifier === '' || $password === '') {
        json_error('Please enter your email, mobile, or user ID and password.');
    }
    if (fms_login_blocked($identifier)) {
        json_error('Too many login attempts. Please wait 15 minutes and try again.', 429, 'RATE_LIMITED');
    }

    // Demo workspace: only on a development machine (live seeds it never; use `php database/seed.php` on purpose)
    if (fms_demo_seed_allowed() && !FMS_DB::queryOne("SELECT id FROM fms_companies LIMIT 1")) {
        fms_seed_company(0);
    }

    // Email, mobile and user ID are unique only inside one workspace (every workspace's first admin is FMS-U101), so
    // look at every active account that matches and sign in the one whose password is right. Taking the first match
    // only (as before) locked the other workspaces' users out. Capped so a common ID can't be used for slow hashing.
    if (preg_match('/^[\d\+\s\-\(\)]{8,20}$/', $identifier)) {
        $digits = preg_replace('/\D/', '', $identifier);
        $last10 = substr($digits, -10);
        $cands = array_values(array_unique(['+91' . $last10, '91' . $last10, $last10, '0' . $last10, $digits]));
        $in = implode(',', array_fill(0, count($cands), '?'));
        $matches = FMS_DB::query("SELECT u.* FROM fms_users u JOIN fms_companies c ON c.id = u.company_id WHERE u.mobile IN ($in) AND u.is_active = 1 AND c.status = 'active' ORDER BY u.id ASC LIMIT 10", $cands);
    } elseif (strpos($identifier, '@') !== false) {
        $matches = FMS_DB::query("SELECT u.* FROM fms_users u JOIN fms_companies c ON c.id = u.company_id WHERE LOWER(u.email) = ? AND u.is_active = 1 AND c.status = 'active' ORDER BY u.id ASC LIMIT 10", [strtolower($identifier)]);
    } else {
        $matches = FMS_DB::query("SELECT u.* FROM fms_users u JOIN fms_companies c ON c.id = u.company_id WHERE UPPER(u.user_code) = ? AND u.is_active = 1 AND c.status = 'active' ORDER BY u.id ASC LIMIT 10", [strtoupper($identifier)]);
    }

    $user = null;
    foreach ($matches as $m) {
        if (password_verify($password . PASSWORD_PEPPER, (string)$m['password_hash'])) { $user = $m; break; }
    }
    $dummyHash = '$2y$10$e0MYzXyjpJS7Pd0RVvHwHe1z6m9jE0c7m1n5x0s.Q6WqZg.4.e3d2';
    if (!$matches) password_verify($password, $dummyHash);   // same timing whether or not the account exists
    $ok = $user !== null;

    if (!$user || !$ok) {
        fms_record_fail($identifier);
        json_error('Invalid credentials. Please check your details and try again.', 401);
    }

    fms_clear_fail($identifier);
    FMS_Auth::login($user);
    fms_audit((int)$user['company_id'], (int)$user['id'], 'USER_LOGIN', 'fms_users', (int)$user['id']);
    json_success(['redirect' => APP_URL . '/'], 'Signed in');
}

// 3. Self-Service Workspace Signup
if ($action === 'register') {
    FMS_Auth::requireCsrf();
    $body = $_POST ?: fms_json_body();
    $companyName = trim((string)($body['company_name'] ?? ''));
    $name = trim((string)($body['name'] ?? ''));
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $mobile = trim((string)($body['mobile'] ?? ''));
    $password = (string)($body['password'] ?? '');
    $tsToken = (string)($body['cf-turnstile-response'] ?? $body['turnstile_token'] ?? '');

    $ts = sa_fms_verify_turnstile($tsToken, 'register');
    if (!$ts['ok']) {
        json_error($ts['error'], 400, 'TURNSTILE_FAILED');
    }
    if ($companyName === '' || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($password) > 128) {
        json_error('Please fill all required fields cleanly (minimum 8-character password).');
    }
    if (FMS_DB::queryOne("SELECT id FROM fms_users WHERE LOWER(email) = ? LIMIT 1", [$email])) {
        json_error('An account with this email already exists.', 409);
    }

    $compCode = 'WS-' . strtoupper(bin2hex(random_bytes(3)));
    FMS_DB::execute("INSERT INTO fms_companies (company_code, company_name, status) VALUES (?, ?, 'active')", [$compCode, $companyName]);
    $companyId = FMS_DB::lastInsertId();

    $hash = password_hash($password . PASSWORD_PEPPER, PASSWORD_BCRYPT);
    FMS_DB::execute(
        "INSERT INTO fms_users (company_id, user_code, name, email, mobile, department, designation, role, password_hash, is_active) VALUES (?, 'FMS-U101', ?, ?, ?, 'Operations', 'Workspace Admin', 'admin', ?, 1)",
        [$companyId, $name, $email, $mobile ?: null, $hash]
    );
    $uid = FMS_DB::lastInsertId();
    fms_seed_company($companyId);
    $user = FMS_DB::queryOne("SELECT * FROM fms_users WHERE id = ?", [$uid]);
    FMS_Auth::login($user);
    fms_audit($companyId, $uid, 'WORKSPACE_REGISTERED', 'fms_companies', $companyId);
    json_success(['redirect' => APP_URL . '/'], 'Workspace created');
}

// 4. Google OAuth 2.0 Redirect (Authorization Code Flow)
if ($action === 'google_redirect') {
    if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
        http_response_code(503);
        exit('Google Sign-In is not configured on this instance yet.');
    }
    $state = bin2hex(random_bytes(24));
    $_SESSION['fms_google_state'] = $state;
    $params = http_build_query([
        'client_id'     => GOOGLE_CLIENT_ID,
        'redirect_uri'  => GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
    ]);
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
    exit;
}

// 5. Google OAuth Callback (Code Exchange OR GSI ID Token)
if ($action === 'google_callback') {
    if (GOOGLE_CLIENT_ID === '') {
        header('Location: ' . APP_URL . '/login?err=' . urlencode('Google Sign-In is not configured.'));
        exit;
    }

    // Branch A: Google Identity Services (GSI) One-Tap ID token POST
    $body = $_POST ?: fms_json_body();
    $credential = trim((string)($body['credential'] ?? ''));
    if ($credential !== '') {
        $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($credential));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $payload = json_decode((string)$raw, true);
        $verified = is_array($payload) && (($payload['email_verified'] ?? false) === true || ($payload['email_verified'] ?? '') === 'true');
        $audOk = is_array($payload) && !empty($payload['aud']) && hash_equals(GOOGLE_CLIENT_ID, (string)$payload['aud']);

        if ($code !== 200 || empty($payload['email']) || empty($payload['sub']) || !$verified || !$audOk) {
            json_error('Google credential verification failed.', 401);
        }

        $user = fms_find_or_provision_google_user((string)$payload['email'], (string)$payload['sub'], (string)($payload['name'] ?? ''));
        if (!$user) {
            json_error('Account disabled or unavailable.', 403);
        }
        FMS_Auth::login($user);
        fms_audit((int)$user['company_id'], (int)$user['id'], 'GOOGLE_LOGIN_GSI', 'fms_users', (int)$user['id']);
        json_success(['redirect' => APP_URL . '/'], 'Signed in with Google');
    }

    // Branch B: Standard Authorization Code Callback
    $state = (string)($_GET['state'] ?? '');
    $saved = (string)($_SESSION['fms_google_state'] ?? '');
    unset($_SESSION['fms_google_state']);
    if ($state === '' || $saved === '' || !hash_equals($saved, $state)) {
        header('Location: ' . APP_URL . '/login?err=' . urlencode('Invalid Google authentication state.'));
        exit;
    }

    $authCode = trim((string)($_GET['code'] ?? ''));
    if ($authCode === '') {
        header('Location: ' . APP_URL . '/login?err=' . urlencode('Google login cancelled.'));
        exit;
    }

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'code'          => $authCode,
            'client_id'     => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri'  => GOOGLE_REDIRECT_URI,
            'grant_type'    => 'authorization_code',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $tokenRaw = curl_exec($ch);
    curl_close($ch);
    $tokenData = json_decode((string)$tokenRaw, true);
    if (empty($tokenData['access_token'])) {
        header('Location: ' . APP_URL . '/login?err=' . urlencode('Failed to exchange Google OAuth token.'));
        exit;
    }

    $ch2 = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
    curl_setopt_array($ch2, [
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $profRaw = curl_exec($ch2);
    curl_close($ch2);
    $prof = json_decode((string)$profRaw, true);

    $emailOk = !empty($prof['email']) && !empty($prof['sub']) && (!empty($prof['email_verified']) || !empty($prof['verified_email']));
    if (!$emailOk) {
        header('Location: ' . APP_URL . '/login?err=' . urlencode('Verified Google email address is required.'));
        exit;
    }

    $user = fms_find_or_provision_google_user((string)$prof['email'], (string)$prof['sub'], (string)($prof['name'] ?? ''));
    FMS_Auth::login($user);
    fms_audit((int)$user['company_id'], (int)$user['id'], 'GOOGLE_LOGIN_OAUTH', 'fms_users', (int)$user['id']);
    header('Location: ' . APP_URL . '/');
    exit;
}

json_error('Unsupported auth action.', 400);
