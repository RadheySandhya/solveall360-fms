<?php
/**
 * Cloudflare Turnstile server-side verification helper for SolveAll360 FMS.
 */

if (!function_exists('sa_fms_turnstile_enabled')) {
    function sa_fms_turnstile_enabled(): bool {
        return defined('TURNSTILE_SITE_KEY') && defined('TURNSTILE_SECRET_KEY')
            && TURNSTILE_SITE_KEY !== '' && TURNSTILE_SECRET_KEY !== '';
    }
}

if (!function_exists('sa_fms_verify_turnstile')) {
    function sa_fms_verify_turnstile(string $token, string $expectedAction = ''): array {
        if (!sa_fms_turnstile_enabled()) {
            return ['ok' => true, 'error' => ''];
        }
        $token = trim($token);
        if ($token === '' || strlen($token) > 2048) {
            return ['ok' => false, 'error' => 'Please complete the security check before continuing.'];
        }

        $payload = [
            'secret'   => TURNSTILE_SECRET_KEY,
            'response' => $token,
            'remoteip' => sa_fms_client_ip(),
        ];
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $code !== 200) {
            return ['ok' => false, 'error' => 'Security verification unavailable. Please try again.'];
        }
        $data = json_decode($resp, true);
        if (!is_array($data) || empty($data['success'])) {
            return ['ok' => false, 'error' => 'Security verification failed or expired.'];
        }
        $reqHost = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]);
        $respHost = strtolower((string)($data['hostname'] ?? ''));
        if ($reqHost !== '' && $respHost !== '' && $respHost !== $reqHost) {
            return ['ok' => false, 'error' => 'Security verification domain mismatch.'];
        }
        if ($expectedAction !== '' && !empty($data['action']) && $data['action'] !== $expectedAction) {
            return ['ok' => false, 'error' => 'Security verification action mismatch.'];
        }
        return ['ok' => true, 'error' => ''];
    }
}
