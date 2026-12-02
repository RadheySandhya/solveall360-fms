<?php
/**
 * SolveAll360 FMS — Central Configuration Loader
 */

if (!defined('FMS_INIT')) {
    define('FMS_INIT', true);
}

define('FMS_ROOT_DIR', dirname(__DIR__));
define('FMS_AVATARS_DIR', FMS_ROOT_DIR . '/uploads/avatars');

date_default_timezone_set('Asia/Kolkata');

// Load .env from project root (if present) without overwriting existing server env vars
(static function (): void {
    $envPath = FMS_ROOT_DIR . '/.env';
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if (strlen($v) >= 2 && (($v[0] === '"' && $v[strlen($v) - 1] === '"') || ($v[0] === "'" && $v[strlen($v) - 1] === "'"))) {
            $v = substr($v, 1, -1);
        }
        if ($k !== '' && getenv($k) === false) {
            putenv($k . '=' . $v);
            $_ENV[$k] = $v;
        }
    }
})();

$isLocalDisk = stripos(str_replace('\\', '/', __DIR__), '/xampp/') !== false && PHP_OS_FAMILY === 'Windows';
$appEnv = strtolower((string)(getenv('APP_ENV') ?: ($isLocalDisk ? 'development' : 'production')));
define('APP_ENV', $appEnv);
define('APP_NAME', (string)(getenv('APP_NAME') ?: 'SolveAll360 FMS'));

// Restore real Cloudflare client IP early (before HTTPS/rate-limit checks)
require_once FMS_ROOT_DIR . '/includes/client_ip.php';
sa_fms_restore_client_ip();

$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
    || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
    || (strpos((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"') !== false);

$rawHost = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', explode(',', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'))[0]);
$allowedHosts = ['fms.solveall360.com', 'solveall360.com', 'www.solveall360.com', 'localhost', '127.0.0.1', '[::1]'];
$safeHost = in_array(strtolower($rawHost), $allowedHosts, true) ? $rawHost : ($appEnv === 'development' ? 'localhost' : 'fms.solveall360.com');

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$basePath = rtrim((string)preg_replace('#/(api|views|database|config|includes).*$#', '', $scriptDir), '/');
$encodedPath = $basePath !== '' ? '/' . trim(implode('/', array_map('rawurlencode', explode('/', ltrim($basePath, '/')))), '/') : '';
$detectedUrl = ($isHttps ? 'https://' : 'http://') . $safeHost . $encodedPath;
$configuredUrl = trim((string)getenv('APP_URL'));

define('APP_IS_HTTPS', $isHttps);
define('APP_BASE_PATH', $encodedPath);
define('APP_URL', ($configuredUrl !== '' && ($appEnv === 'development' || strpos($configuredUrl, 'localhost') === false)) ? rtrim($configuredUrl, '/') : rtrim($detectedUrl, '/'));

define('DB_HOST', (string)(getenv('DB_HOST') ?: 'localhost'));
define('DB_PORT', (string)(getenv('DB_PORT') ?: '3306'));
define('DB_NAME', (string)(getenv('DB_DATABASE') ?: 'solve738_fms_hub'));
define('DB_USER', (string)(getenv('DB_USERNAME') ?: 'root'));
define('DB_PASS', (string)(getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : ''));
define('DB_CHARSET', (string)(getenv('DB_CHARSET') ?: 'utf8mb4'));

define('SESSION_NAME', 'fms_sess');
define('SESSION_LIFETIME', 86400 * 14);
define('PASSWORD_PEPPER', (string)(getenv('FMS_PEPPER') ?: 'fms_default_pepper_change_me'));
define('MAX_AVATAR_BYTES', 4 * 1024 * 1024);

define('GOOGLE_CLIENT_ID', (string)(getenv('GOOGLE_CLIENT_ID') ?: ''));
define('GOOGLE_CLIENT_SECRET', (string)(getenv('GOOGLE_CLIENT_SECRET') ?: ''));
define('GOOGLE_REDIRECT_URI', APP_URL . '/api/auth.php?action=google_callback');

define('TURNSTILE_SITE_KEY', (string)(getenv('TURNSTILE_SITE_KEY') ?: ''));
define('TURNSTILE_SECRET_KEY', (string)(getenv('TURNSTILE_SECRET_KEY') ?: ''));

error_reporting(APP_ENV === 'development' ? E_ALL : 0);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
