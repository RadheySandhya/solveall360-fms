<?php
/**
 * SolveAll360 FMS — Shared API & Utility Helpers
 */

function json_success($data = null, string $message = 'OK', int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'success' => true,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $message, int $code = 400, string $errorCode = 'BAD_REQUEST'): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'success'    => false,
        'error'      => $message,
        'error_code' => $errorCode,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function fms_json_body(): array {
    $raw = $GLOBALS['FMS_RAW_BODY'] ?? file_get_contents('php://input');
    $decoded = json_decode((string)$raw, true);
    return is_array($decoded) ? $decoded : [];
}

function fms_audit(int $companyId, ?int $userId, string $action, ?string $targetType = null, ?int $targetId = null, array $meta = []): void {
    try {
        FMS_DB::execute(
            "INSERT INTO fms_audit_logs (company_id, user_id, action, target_type, target_id, ip_address, meta_json) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$companyId, $userId, $action, $targetType, $targetId, sa_fms_client_ip(), json_encode($meta, JSON_UNESCAPED_UNICODE)]
        );
    } catch (Throwable $ex) {
        error_log('FMS audit log error: ' . $ex->getMessage());
    }
}
