<?php
/**
 * SolveAll360 FMS — Authenticated Candidate/User Photo Proxy
 * Serves verified photos inside the caller's company or renders a crisp Apple-style initials avatar.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$actor = FMS_Auth::requireAuth(false);
session_write_close();

$targetId = (int)($_GET['id'] ?? 0);
$companyId = (int)$actor['company_id'];

$target = $targetId > 0 ? FMS_DB::queryOne(
    "SELECT id, name, photo_path FROM fms_users WHERE id = ? AND company_id = ? LIMIT 1",
    [$targetId, $companyId]
) : null;

$photoFile = $target['photo_path'] ?? '';
if ($photoFile !== '') {
    $safeName = basename($photoFile);
    $fullPath = FMS_AVATARS_DIR . '/' . $safeName;
    if (is_file($fullPath) && is_readable($fullPath)) {
        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
        $mime = $finfo ? strtolower((string)finfo_file($finfo, $fullPath)) : 'image/png';
        if ($finfo) finfo_close($finfo);
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            header('Content-Type: ' . $mime);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=86400');
            header('Content-Length: ' . filesize($fullPath));
            readfile($fullPath);
            exit;
        }
    }
}

// Render crisp SVG initials avatar (deterministic Apple palette)
$name = trim((string)($target['name'] ?? 'User'));
$parts = preg_split('/\s+/', $name) ?: ['U'];
$initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
$palette = ['#007AFF', '#34C759', '#5856D6', '#FF9500', '#AF52DE', '#00C7BE', '#FF2D55'];
$bg = $palette[($targetId > 0 ? $targetId : 0) % count($palette)];

header('Content-Type: image/svg+xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
echo '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96">'
    . '<rect width="96" height="96" rx="48" fill="' . $bg . '"/>'
    . '<text x="48" y="55" text-anchor="middle" fill="#ffffff" font-family="-apple-system,BlinkMacSystemFont,Inter,sans-serif" font-size="34" font-weight="600">'
    . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</text></svg>';
