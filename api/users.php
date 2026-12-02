<?php
/**
 * SolveAll360 FMS — Candidates & Users API (With Secure Photo Upload)
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

FMS_DB::ensureSchema();
$actor = FMS_Auth::requireAuth(true);
$companyId = (int)$actor['company_id'];
$action = (string)($_GET['action'] ?? ($_POST['action'] ?? 'list'));

function fms_save_avatar(array $file): ?string {
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if ((int)($file['size'] ?? 0) > MAX_AVATAR_BYTES) {
        json_error('Profile photo must be 4 MB or smaller.');
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $f = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $f ? strtolower((string)finfo_file($f, $file['tmp_name'])) : '';
        if ($f) finfo_close($f);
    }
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extMap[$mime])) {
        json_error('Please upload a valid JPG, PNG, or WEBP photo.');
    }
    if (!is_dir(FMS_AVATARS_DIR)) {
        @mkdir(FMS_AVATARS_DIR, 0755, true);
    }
    $ht = FMS_AVATARS_DIR . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\n");
    }
    $filename = 'av_' . bin2hex(random_bytes(16)) . '.' . $extMap[$mime];
    if (!move_uploaded_file($file['tmp_name'], FMS_AVATARS_DIR . '/' . $filename)) {
        json_error('Could not save uploaded photo.', 500);
    }
    return $filename;
}

if ($action === 'list') {
    $users = FMS_DB::query(
        "SELECT id, user_code, name, email, mobile, department, designation, role, photo_path, is_active, created_at
         FROM fms_users WHERE company_id = ? AND is_active = 1 ORDER BY role ASC, name ASC",
        [$companyId]
    );
    foreach ($users as &$u) {
        $u['avatar_url'] = APP_URL . '/avatar.php?id=' . (int)$u['id'] . (!empty($u['photo_path']) ? '&v=' . substr(md5($u['photo_path']), 0, 8) : '');
    }
    json_success(['users' => $users]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}
FMS_Auth::requireCsrf();
FMS_Auth::requireManager($actor);

if ($action === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $mobile = trim((string)($_POST['mobile'] ?? ''));
    $department = trim((string)($_POST['department'] ?? 'Operations')) ?: 'Operations';
    $designation = trim((string)($_POST['designation'] ?? 'Executive')) ?: 'Executive';
    $role = strtolower(trim((string)($_POST['role'] ?? 'member')));
    $password = (string)($_POST['password'] ?? '');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_error('Valid name and email address are required.');
    }
    if (!in_array($role, ['admin', 'manager', 'member'], true)) {
        $role = 'member';
    }
    // Managers cannot create or promote users to Admin
    if (($actor['role'] ?? '') !== 'admin' && $role === 'admin') {
        $role = 'manager';
    }

    $photoName = null;
    if (!empty($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $photoName = fms_save_avatar($_FILES['photo']);
    }

    if ($id > 0) {
        $existing = FMS_DB::queryOne("SELECT * FROM fms_users WHERE id = ? AND company_id = ? LIMIT 1", [$id, $companyId]);
        if (!$existing) {
            json_error('Candidate not found.', 404);
        }
        // A manager may edit members and their own profile only: never an admin or another manager
        // (otherwise a manager could reset an admin's password and sign in as the admin).
        if (($actor['role'] ?? '') !== 'admin' && (int)$existing['id'] !== (int)$actor['id'] && in_array($existing['role'], ['admin', 'manager'], true)) {
            json_error('Only an admin can edit admins and managers.', 403, 'FORBIDDEN');
        }
        // Nobody below admin changes their own role; a manager editing a member can't make them a manager-plus either
        if (($actor['role'] ?? '') !== 'admin') {
            $role = ((int)$existing['id'] === (int)$actor['id']) ? (string)$existing['role'] : ($role === 'manager' ? 'manager' : 'member');
        }
        // The last active admin can't lose the admin role (workspace would have no admin)
        if ($existing['role'] === 'admin' && $role !== 'admin') {
            $admins = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_users WHERE company_id = ? AND role = 'admin' AND is_active = 1", [$companyId])['c'] ?? 0);
            if ($admins <= 1) {
                json_error('This is the only admin of the workspace. Make someone else admin first.', 409, 'LAST_ADMIN');
            }
        }
        $dup = FMS_DB::queryOne("SELECT id FROM fms_users WHERE company_id = ? AND LOWER(email) = ? AND id != ? LIMIT 1", [$companyId, $email, $id]);
        if ($dup) {
            json_error('Another candidate already uses this email.', 409);
        }
        $newPhoto = $photoName ?? $existing['photo_path'];
        $sql = "UPDATE fms_users SET name = ?, email = ?, mobile = ?, department = ?, designation = ?, role = ?, photo_path = ?";
        $params = [$name, $email, $mobile ?: null, $department, $designation, $role, $newPhoto];
        if ($password !== '') {
            if (strlen($password) < 8 || strlen($password) > 128) {
                json_error('Password must be 8 to 128 characters.');
            }
            $sql .= ", password_hash = ?, password_changed_at = NOW()";
            $params[] = password_hash($password . PASSWORD_PEPPER, PASSWORD_BCRYPT);
        }
        $sql .= " WHERE id = ? AND company_id = ?";
        $params[] = $id;
        $params[] = $companyId;
        FMS_DB::execute($sql, $params);
        fms_audit($companyId, (int)$actor['id'], 'USER_UPDATED', 'fms_users', $id);
        json_success(['id' => $id], 'Candidate updated');
    } else {
        $dup = FMS_DB::queryOne("SELECT id FROM fms_users WHERE company_id = ? AND LOWER(email) = ? LIMIT 1", [$companyId, $email]);
        if ($dup) {
            json_error('A candidate with this email already exists.', 409);
        }
        $maxRow = FMS_DB::queryOne("SELECT COALESCE(MAX(id), 100) m FROM fms_users WHERE company_id = ?", [$companyId]);
        $userCode = 'FMS-U' . (100 + ((int)($maxRow['m'] ?? 100) + 1));
        $rawPass = $password !== '' ? $password : bin2hex(random_bytes(8));
        $hash = password_hash($rawPass . PASSWORD_PEPPER, PASSWORD_BCRYPT);
        FMS_DB::execute(
            "INSERT INTO fms_users (company_id, user_code, name, email, mobile, department, designation, role, photo_path, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
            [$companyId, $userCode, $name, $email, $mobile ?: null, $department, $designation, $role, $photoName, $hash]
        );
        $newId = FMS_DB::lastInsertId();
        fms_audit($companyId, (int)$actor['id'], 'USER_CREATED', 'fms_users', $newId);
        json_success(['id' => $newId, 'user_code' => $userCode], 'Candidate added');
    }
}

if ($action === 'deactivate') {
    $id = (int)($_POST['id'] ?? fms_json_body()['id'] ?? 0);
    if ($id === (int)$actor['id']) {
        json_error('You cannot deactivate your own account.');
    }
    $target = FMS_DB::queryOne("SELECT id, role FROM fms_users WHERE id = ? AND company_id = ? LIMIT 1", [$id, $companyId]);
    if (!$target) {
        json_error('Candidate not found.', 404);
    }
    // Managers can remove members only; admins and managers can only be removed by an admin
    if (($actor['role'] ?? '') !== 'admin' && in_array($target['role'], ['admin', 'manager'], true)) {
        json_error('Only an admin can remove admins and managers.', 403, 'FORBIDDEN');
    }
    FMS_DB::execute("UPDATE fms_users SET is_active = 0 WHERE id = ? AND company_id = ?", [$id, $companyId]);
    fms_audit($companyId, (int)$actor['id'], 'USER_DEACTIVATED', 'fms_users', $id);
    json_success(null, 'Candidate removed');
}

json_error('Unsupported users action.');
