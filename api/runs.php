<?php
/**
 * SolveAll360 FMS — Live Runs & Input-to-Output Trace API
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/engine.php';

FMS_DB::ensureSchema();
$actor = FMS_Auth::requireAuth(true);
$companyId = (int)$actor['company_id'];
$action = (string)($_GET['action'] ?? ($_POST['action'] ?? 'list'));

if ($action === 'list') {
    $runs = FMS_DB::query(
        "SELECT r.*, f.name AS flow_name, f.is_subflow, u.name AS starter_name
         FROM fms_runs r
         JOIN fms_flows f ON r.flow_id = f.id
         LEFT JOIN fms_users u ON r.started_by = u.id
         WHERE r.company_id = ?
         ORDER BY r.id DESC LIMIT 60",
        [$companyId]
    );
    json_success(['runs' => $runs]);
}

if ($action === 'trace') {
    $runId = (int)($_GET['id'] ?? 0);
    $run = FMS_DB::queryOne("SELECT r.*, f.name AS flow_name FROM fms_runs r JOIN fms_flows f ON r.flow_id = f.id WHERE r.id = ? AND r.company_id = ? LIMIT 1", [$runId, $companyId]);
    if (!$run) {
        json_error('Run not found.', 404);
    }

    $rootId = (int)($run['root_run_id'] ?: $runId);
    $familyRuns = FMS_DB::query(
        "SELECT r.*, f.name AS flow_name, f.is_subflow
         FROM fms_runs r
         JOIN fms_flows f ON r.flow_id = f.id
         WHERE r.company_id = ? AND (r.root_run_id = ? OR r.id = ?)
         ORDER BY r.id ASC",
        [$companyId, $rootId, $rootId]
    );

    $runIds = array_map(static fn($x) => (int)$x['id'], $familyRuns);
    $in = implode(',', array_fill(0, count($runIds), '?'));
    $tasks = FMS_DB::query(
        "SELECT t.*, u.name AS assignee_name, u.user_code AS assignee_code, u.department AS assignee_dept, u.photo_path, r.run_code, r.flow_code
         FROM fms_task_runs t
         JOIN fms_users u ON t.assigned_user_id = u.id
         JOIN fms_runs r ON t.run_id = r.id
         WHERE t.company_id = ? AND t.run_id IN ($in)
         ORDER BY t.id ASC",
        array_merge([$companyId], $runIds)
    );
    foreach ($tasks as &$t) {
        $t['avatar_url'] = APP_URL . '/avatar.php?id=' . (int)$t['assigned_user_id'];
        $t['step_input'] = json_decode((string)($t['step_input_json'] ?? '{}'), true) ?: [];
        $t['step_output'] = json_decode((string)($t['step_output_json'] ?? '{}'), true) ?: [];
    }

    json_success(['run' => $run, 'family_runs' => $familyRuns, 'timeline' => $tasks]);
}

// FMS sheet (coaching method): one row per run, one column per step, each cell = doer / planned / actual / delay / status
if ($action === 'sheet') {
    $flows = FMS_DB::query("SELECT id, flow_code, name, is_subflow FROM fms_flows WHERE company_id = ? AND status != 'archived' ORDER BY is_subflow ASC, id ASC", [$companyId]);
    $flowId = (int)($_GET['flow_id'] ?? 0);
    if ($flowId <= 0 && $flows) $flowId = (int)$flows[0]['id'];
    $flow = $flowId > 0 ? FMS_DB::queryOne("SELECT id, flow_code, name FROM fms_flows WHERE id = ? AND company_id = ? LIMIT 1", [$flowId, $companyId]) : null;
    if (!$flow) {
        json_success(['flows' => $flows, 'flow' => null, 'steps' => [], 'rows' => []]);
    }
    $steps = FMS_DB::query(
        "SELECT node_uid, node_type, title, department, how_text, sla_hours, tat_unit FROM fms_flow_nodes
         WHERE flow_id = ? AND node_type IN ('step','decision','subflow') ORDER BY step_order ASC, id ASC",
        [$flowId]
    );
    $runs = FMS_DB::query(
        "SELECT id, run_code, input_summary, status, started_at, completed_at FROM fms_runs WHERE company_id = ? AND flow_id = ? ORDER BY id DESC LIMIT 100",
        [$companyId, $flowId]
    );
    $rows = [];
    if ($runs) {
        $ids = array_map(static fn($r) => (int)$r['id'], $runs);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $tasks = FMS_DB::query(
            "SELECT t.run_id, t.node_uid, t.status, t.due_at, t.completed_at, t.delay_minutes, u.name AS doer
             FROM fms_task_runs t JOIN fms_users u ON u.id = t.assigned_user_id
             WHERE t.company_id = ? AND t.run_id IN ($in) AND t.status != 'skipped' ORDER BY t.id ASC",
            array_merge([$companyId], $ids)
        );
        $now = time();
        $cells = [];
        foreach ($tasks as $t) {
            $done = in_array($t['status'], ['completed', 'returned'], true);
            $due = $t['due_at'] ? strtotime($t['due_at']) : null;
            if ($done) {
                $delay = $t['delay_minutes'] !== null ? (int)$t['delay_minutes'] : ($due && $t['completed_at'] ? max(0, (int)((strtotime($t['completed_at']) - $due) / 60)) : 0);
            } else {
                $delay = ($due && $now > $due) ? (int)(($now - $due) / 60) : 0;   // running delay of an open step
            }
            $cells[(int)$t['run_id']][$t['node_uid']] = [
                'doer' => $t['doer'], 'status' => $t['status'], 'planned' => $t['due_at'], 'actual' => $t['completed_at'],
                'delay_min' => $delay, 'late' => $delay > 0, 'open' => !$done,
            ];
        }
        foreach ($runs as $r) {
            $rows[] = $r + ['cells' => $cells[(int)$r['id']] ?? (object)[]];
        }
    }
    json_success(['flows' => $flows, 'flow' => $flow, 'steps' => $steps, 'rows' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'start') {
    FMS_Auth::requireCsrf();
    $body = fms_json_body();
    if (empty($body) && !empty($_POST)) {
        $body = $_POST;
    }

    $flowId = (int)($body['flow_id'] ?? 0);
    $inputPayload = is_array($body['input'] ?? null) ? $body['input'] : [];
    $inputSummary = trim((string)($body['input_summary'] ?? ''));

    try {
        $run = FMS_Engine::startRun($companyId, $flowId, (int)$actor['id'], $inputPayload, $inputSummary);
        fms_audit($companyId, (int)$actor['id'], 'RUN_STARTED', 'fms_runs', (int)$run['id'], ['run_code' => $run['run_code']]);
        json_success(['run' => $run], 'Flow started with Input tracked');
    } catch (Throwable $ex) {
        json_error($ex->getMessage(), 400);
    }
}

json_error('Unsupported runs action.');
