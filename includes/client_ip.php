<?php
/**
 * Cloudflare-aware client IP helper for SolveAll360 FMS.
 * Trusts HTTP_CF_CONNECTING_IP only when REMOTE_ADDR belongs to official Cloudflare CIDRs.
 */

if (!function_exists('sa_fms_ip_in_cidrs')) {
    function sa_fms_ip_in_cidrs(string $ip, array $cidrs): bool {
        $ipBin = @inet_pton($ip);
        if ($ipBin === false) {
            return false;
        }
        $ipLen = strlen($ipBin);
        foreach ($cidrs as $cidr) {
            if (strpos($cidr, '/') === false) continue;
            [$sub, $bitsStr] = explode('/', $cidr, 2);
            $subBin = @inet_pton($sub);
            if ($subBin === false || strlen($subBin) !== $ipLen) continue;
            $bits = (int)$bitsStr;
            $full = intdiv($bits, 8);
            $rem = $bits % 8;
            if ($full > 0 && substr($ipBin, 0, $full) !== substr($subBin, 0, $full)) continue;
            if ($rem > 0) {
                $mask = (0xFF << (8 - $rem)) & 0xFF;
                if ((ord($ipBin[$full]) & $mask) !== (ord($subBin[$full]) & $mask)) continue;
            }
            return true;
        }
        return false;
    }
}

if (!function_exists('sa_fms_cloudflare_cidrs')) {
    function sa_fms_cloudflare_cidrs(): array {
        return [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ];
    }
}

if (!function_exists('sa_fms_client_ip')) {
    function sa_fms_client_ip(): string {
        $remote = $_SERVER['FMS_PROXY_REMOTE_ADDR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $cfIp = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) && sa_fms_ip_in_cidrs($remote, sa_fms_cloudflare_cidrs())) {
            return $cfIp;
        }
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }
}

if (!function_exists('sa_fms_restore_client_ip')) {
    function sa_fms_restore_client_ip(): string {
        static $restored = null;
        if ($restored !== null) {
            return $restored;
        }
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        if (sa_fms_ip_in_cidrs($remote, sa_fms_cloudflare_cidrs())) {
            $cfIp = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
            if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) && $cfIp !== $remote) {
                $_SERVER['FMS_PROXY_REMOTE_ADDR'] = $remote;
                $_SERVER['REMOTE_ADDR'] = $cfIp;
                $restored = $cfIp;
                return $restored;
            }
        }
        $restored = filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
        return $restored;
    }
}
