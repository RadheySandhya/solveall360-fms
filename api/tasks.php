<?php
/**
 * SolveAll360 FMS — Consistent User-Wise Dashboard & Task Execution API
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/engine.php';

FMS_DB::ensureSchema();
$actor = FMS_Auth::requireAuth(true);
$companyId = (int)$actor['company_id'];
$actorId = (int)$actor['id'];
$isManager = in_array($actor['role'] ?? '', ['admin', 'manager'], true);
$action = (string)($_GET['action'] ?? ($_POST['action'] ?? 'dashboard'));

if ($action === 'dashboard') {
    $filterUserId = $isManager ? (int)($_GET['user_id'] ?? 0) : $actorId;
    $statusFilter = (string)($_GET['status'] ?? 'all');

    $where = ["t.company_id = ?"];
    $params = [$companyId];
    if ($filterUserId > 0) {
        $where[] = "t.assigned_user_id = ?";
        $params[] = $filterUserId;
    }
    if (in_array($statusFilter, ['pending', 'in_progress', 'completed', 'returned'], true)) {
        $where[] = "t.status = ?";
        $params[] = $statusFilter;
    }
    $wSql = implode(' AND ', $where);

    $tasks = FMS_DB::query(
        "SELECT t.*, r.run_code, r.flow_code, r.input_summary, r.output_summary, r.status AS run_status, r.parent_run_id, r.root_run_id,
                f.name AS flow_name, f.is_subflow,
                n.node_type, n.form_schema_json, n.condition_config_json, n.target_subflow_code,
                u.name AS assignee_name, u.user_code AS assignee_code, u.department AS assignee_dept
         FROM fms_task_runs t
         JOIN fms_runs r ON t.run_id = r.id
         JOIN fms_flows f ON t.flow_id = f.id
         LEFT JOIN fms_flow_nodes n ON t.node_id = n.id   -- LEFT: a task never disappears from the dashboard if its step was edited away
         JOIN fms_users u ON t.assigned_user_id = u.id
         WHERE {$wSql}
         ORDER BY FIELD(t.status,'pending','in_progress','completed','returned','skipped'), t.id DESC
         LIMIT 100",
        $params
    );

    foreach ($tasks as &$t) {
        $t['avatar_url'] = APP_URL . '/avatar.php?id=' . (int)$t['assigned_user_id'];
        $t['form_fields'] = json_decode((string)($t['form_schema_json'] ?? '[]'), true) ?: [];
        $t['branches'] = json_decode((string)($t['condition_config_json'] ?? 'null'), true);
        $t['step_input'] = json_decode((string)($t['step_input_json'] ?? '{}'), true) ?: [];
        $t['step_output'] = json_decode((string)($t['step_output_json'] ?? '{}'), true) ?: [];
    }

    // KPIs scoped consistently to filterUserId (or whole workspace for admin/manager when filterUserId=0)
    $kpiWhere = "company_id = ?" . ($filterUserId > 0 ? " AND assigned_user_id = ?" : "");
    $kpiParams = $filterUserId > 0 ? [$companyId, $filterUserId] : [$companyId];

    $pendingCount = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_task_runs WHERE {$kpiWhere} AND status IN ('pending','in_progress')", $kpiParams)['c'] ?? 0);
    $completedToday = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_task_runs WHERE {$kpiWhere} AND status = 'completed' AND DATE(completed_at) = CURDATE()", $kpiParams)['c'] ?? 0);
    $overdueCount = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_task_runs WHERE {$kpiWhere} AND status IN ('pending','in_progress') AND due_at IS NOT NULL AND due_at < NOW()", $kpiParams)['c'] ?? 0);
    $activeRuns = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_runs WHERE company_id = ? AND status IN ('in_progress','waiting_subflow')", [$companyId])['c'] ?? 0);

    json_success([
        'kpis' => [
            'active_runs'     => $activeRuns,
            'pending_tasks'   => $pendingCount,
            'completed_today' => $completedToday,
            'overdue_tasks'   => $overdueCount,
        ],
        'tasks' => $tasks,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'complete') {
    FMS_Auth::requireCsrf();
    $body = fms_json_body();
    if (empty($body) && !empty($_POST)) {
        $body = $_POST;
    }

    $taskId = (int)($body['task_id'] ?? 0);
    $branch = trim((string)($body['branch'] ?? 'default')) ?: 'default';
    $outputData = is_array($body['output'] ?? null) ? $body['output'] : [];

    $pdo = FMS_DB::connect();
    $pdo->beginTransaction();
    try {
        // Lock the task row: two clicks/requests at once used to both pass the status check and route the run twice
        $task = FMS_DB::queryOne("SELECT * FROM fms_task_runs WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE", [$taskId, $companyId]);
        if (!$task) {
            $pdo->rollBack();
            json_error('Task not found.', 404);
        }
        if (!$isManager && (int)$task['assigned_user_id'] !== $actorId) {
            $pdo->rollBack();
            json_error('You can only complete tasks assigned to you.', 403);
        }
        // Only open tasks: "returned"/"skipped" ones could be submitted again before
        if (!in_array($task['status'], ['pending', 'in_progress'], true)) {
            $pdo->rollBack();
            json_error('This step is already ' . $task['status'] . '.', 409, 'ALREADY_DONE');
        }
        $runRow = FMS_DB::queryOne("SELECT status FROM fms_runs WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE", [(int)$task['run_id'], $companyId]);
        if (!$runRow || !in_array($runRow['status'], ['in_progress', 'waiting_subflow'], true)) {
            $pdo->rollBack();
            json_error('This run is no longer active.', 409, 'RUN_CLOSED');
        }
        // The branch must be one this step offers: a decision step its configured branches, any other step "default"
        $nodeRow = FMS_DB::queryOne("SELECT node_type, condition_config_json FROM fms_flow_nodes WHERE id = ? LIMIT 1", [(int)$task['node_id']]);
        $allowed = ['default'];
        if ($nodeRow && $nodeRow['node_type'] === 'decision') {
            $cfg = json_decode((string)($nodeRow['condition_config_json'] ?? ''), true);
            $allowed = is_array($cfg) && $cfg ? array_map('strval', array_keys($cfg)) : ['approved', 'rejected'];
        }
        if (!in_array($branch, $allowed, true)) {
            $pdo->rollBack();
            json_error('Choose one of: ' . implode(', ', $allowed) . '.', 422, 'BAD_BRANCH');
        }

        $outStatus = ($branch === 'rejected') ? 'returned' : 'completed';
        FMS_DB::execute(
            // Actual = now; Delay = minutes after the planned time (0 = on time)
            "UPDATE fms_task_runs SET status = ?, decision_taken = ?, step_output_json = ?, completed_by = ?, completed_at = NOW(),
                    delay_minutes = IF(due_at IS NULL, NULL, GREATEST(0, TIMESTAMPDIFF(MINUTE, due_at, NOW()))) WHERE id = ?",
            [$outStatus, $branch, json_encode($outputData, JSON_UNESCAPED_UNICODE), $actorId, $taskId]
        );

        // Close any sibling parallel assignments on the same node for first-action-wins completion
        FMS_DB::execute(
            "UPDATE fms_task_runs SET status = 'skipped' WHERE run_id = ? AND node_uid = ? AND id != ? AND status IN ('pending','in_progress')",
            [(int)$task['run_id'], $task['node_uid'], $taskId]
        );

        $run = FMS_DB::queryOne("SELECT * FROM fms_runs WHERE id = ?", [(int)$task['run_id']]);
        $flow = FMS_DB::queryOne("SELECT * FROM fms_flows WHERE id = ?", [(int)$task['flow_id']]);
        $prevInput = json_decode((string)($task['step_input_json'] ?? '{}'), true) ?: [];
        $mergedContext = array_merge($prevInput, $outputData, ['last_decision' => $branch]);

        FMS_Engine::advanceFromNode($companyId, $run, $flow, $task['node_uid'], $branch, $mergedContext, $actorId);
        $pdo->commit();

        fms_audit($companyId, $actorId, 'STEP_COMPLETED', 'fms_task_runs', $taskId, ['branch' => $branch]);
        json_success(['task_id' => $taskId, 'branch' => $branch], 'Step completed and routed');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // engine messages (RuntimeException) are written for users, e.g. a sub-flow loop; anything else stays in the log
        error_log('FMS task complete: ' . $ex->getMessage());
        json_error($ex instanceof RuntimeException ? $ex->getMessage() : 'Could not complete this step. Please try again.', $ex instanceof RuntimeException ? 409 : 500);
    }
}

json_error('Unsupported tasks action.');
