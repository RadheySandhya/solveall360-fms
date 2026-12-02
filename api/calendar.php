<?php
/**
 * SolveAll360 FMS — Working Calendar API (weekly-offs, office hours, holidays)
 * GET  ?action=get              any signed-in user (planned times depend on it)
 * POST ?action=save             admin/manager: week_offs[], work_start, work_end
 * POST ?action=holiday_add      admin/manager: date, title
 * POST ?action=holiday_delete   admin/manager: id
 * GET  ?action=preview&tat=&unit=   planned time of a step starting now (for the canvas hint)
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/calendar.php';

FMS_DB::ensureSchema();
$actor = FMS_Auth::requireAuth(true);
$companyId = (int)$actor['company_id'];
$action = (string)($_GET['action'] ?? ($_POST['action'] ?? 'get'));

if ($action === 'get') {
    $c = FMS_Calendar::get($companyId);
    $hol = FMS_DB::query("SELECT id, holiday_date, title FROM fms_holidays WHERE company_id = ? AND holiday_date >= ? ORDER BY holiday_date", [$companyId, date('Y-m-d', strtotime('-30 days'))]);
    json_success([
        'week_offs'  => $c['offs'],
        'work_start' => sprintf('%02d:%02d', intdiv($c['start'], 60), $c['start'] % 60),
        'work_end'   => sprintf('%02d:%02d', intdiv($c['end'], 60), $c['end'] % 60),
        'day_hours'  => round(FMS_Calendar::dayHours($companyId), 2),
        'holidays'   => $hol,
    ]);
}

if ($action === 'preview') {
    $tat = max(1, (int)($_GET['tat'] ?? 1));
    $unit = ($_GET['unit'] ?? '') === 'days' ? 'days' : 'hours';
    json_success(['now' => date('Y-m-d H:i:s'), 'planned' => FMS_Calendar::plan($companyId, $tat, $unit)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}
FMS_Auth::requireCsrf();
FMS_Auth::requireManager($actor);
$body = fms_json_body();
if (empty($body) && !empty($_POST)) $body = $_POST;

if ($action === 'save') {
    $offs = array_values(array_unique(array_filter(array_map('intval', (array)($body['week_offs'] ?? [])), static fn($d) => $d >= 0 && $d <= 6)));
    if (count($offs) >= 7) json_error('At least one day of the week must be a working day.');
    $start = (string)($body['work_start'] ?? '10:00');
    $end = (string)($body['work_end'] ?? '19:00');
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end) || $end <= $start) {
        json_error('Office hours must be valid times, and closing must be after opening.');
    }
    FMS_DB::execute(
        "INSERT INTO fms_calendar (company_id, week_offs, work_start, work_end) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE week_offs = VALUES(week_offs), work_start = VALUES(work_start), work_end = VALUES(work_end)",
        [$companyId, implode(',', $offs), $start . ':00', $end . ':00']
    );
    FMS_Calendar::forget($companyId);
    fms_audit($companyId, (int)$actor['id'], 'CALENDAR_SAVED', 'fms_calendar', $companyId, ['offs' => $offs, 'start' => $start, 'end' => $end]);
    json_success(null, 'Working calendar saved. New steps are planned with it.');
}

if ($action === 'holiday_add') {
    $date = (string)($body['date'] ?? '');
    $title = mb_substr(trim((string)($body['title'] ?? 'Holiday')), 0, 120) ?: 'Holiday';
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) json_error('Choose a valid date.');
    FMS_DB::execute("INSERT INTO fms_holidays (company_id, holiday_date, title) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title)", [$companyId, $date, $title]);
    fms_audit($companyId, (int)$actor['id'], 'HOLIDAY_ADDED', 'fms_holidays', null, ['date' => $date, 'title' => $title]);
    json_success(null, 'Holiday added.');
}

if ($action === 'holiday_delete') {
    FMS_DB::execute("DELETE FROM fms_holidays WHERE id = ? AND company_id = ?", [(int)($body['id'] ?? 0), $companyId]);
    json_success(null, 'Holiday removed.');
}

json_error('Unsupported calendar action.');
