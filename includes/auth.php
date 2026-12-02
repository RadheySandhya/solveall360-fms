<?php
/**
 * SolveAll360 FMS — Session Auth, CSRF & Role Guards
 */

require_once __DIR__ . '/../config/db.php';

class FMS_Auth {
    public static function initSession(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => (APP_BASE_PATH !== '' ? APP_BASE_PATH . '/' : '/'),
            'secure'   => APP_IS_HTTPS,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function user(): ?array {
        self::initSession();
        $uid = (int)($_SESSION['fms_user_id'] ?? 0);
        if ($uid <= 0) {
            return null;
        }
        $u = FMS_DB::queryOne(
            "SELECT u.*, c.company_name, c.company_code FROM fms_users u JOIN fms_companies c ON u.company_id = c.id WHERE u.id = ? AND u.is_active = 1 AND c.status = 'active' LIMIT 1",
            [$uid]
        );
        if (!$u) {
            self::logout();
            return null;
        }
        if (!empty($u['password_changed_at']) && !empty($_SESSION['fms_auth_at'])) {
            if (strtotime($u['password_changed_at']) > (int)$_SESSION['fms_auth_at']) {
                self::logout();
                return null;
            }
        }
        unset($u['password_hash']);
        return $u;
    }

    public static function login(array $user): void {
        self::initSession();
        session_regenerate_id(true);
        $_SESSION['fms_user_id'] = (int)$user['id'];
        $_SESSION['fms_company_id'] = (int)$user['company_id'];
        $_SESSION['fms_role'] = (string)$user['role'];
        $_SESSION['fms_auth_at'] = time();
        if (empty($_SESSION['fms_csrf'])) {
            $_SESSION['fms_csrf'] = bin2hex(random_bytes(32));
        }
    }

    public static function logout(): void {
        self::initSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => $p['path'] ?? '/',
                'secure'   => (bool)($p['secure'] ?? false),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
    }

    public static function csrfToken(): string {
        self::initSession();
        if (empty($_SESSION['fms_csrf'])) {
            $_SESSION['fms_csrf'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['fms_csrf'];
    }

    public static function requireCsrf(): void {
        self::initSession();
        $expected = (string)($_SESSION['fms_csrf'] ?? '');
        $provided = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($provided === '' && strpos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $json = json_decode((string)$raw, true);
            if (is_array($json) && !empty($json['csrf_token'])) {
                $provided = (string)$json['csrf_token'];
            }
            $GLOBALS['FMS_RAW_BODY'] = $raw;
        }
        if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
            if (strpos((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/') !== false) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Invalid or expired security token.']);
                exit;
            }
            http_response_code(403);
            exit('Invalid security token. Please refresh the page.');
        }
    }

    public static function requireAuth(bool $jsonOnFail = false): array {
        $u = self::user();
        if ($u) {
            return $u;
        }
        if ($jsonOnFail || strpos((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/') !== false) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Authentication required.']);
            exit;
        }
        header('Location: ' . APP_URL . '/login');
        exit;
    }

    public static function requireManager(array $user): void {
        if (!in_array($user['role'] ?? '', ['admin', 'manager'], true)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Manager or Admin access required.']);
            exit;
        }
    }
}
