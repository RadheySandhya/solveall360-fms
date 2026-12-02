<?php
/**
 * SolveAll360 FMS — Flows & Sub-Flows Canvas API
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

FMS_DB::ensureSchema();
$actor = FMS_Auth::requireAuth(true);
$companyId = (int)$actor['company_id'];
$action = (string)($_GET['action'] ?? ($_POST['action'] ?? 'list'));

if ($action === 'list') {
    $flows = FMS_DB::query(
        "SELECT f.id, f.flow_code, f.name, f.category, f.description, f.is_subflow, f.execution_rule_json, f.input_schema_json, f.status, f.updated_at,
                (SELECT COUNT(*) FROM fms_flow_nodes n WHERE n.flow_id = f.id) AS node_count,
                (SELECT COUNT(*) FROM fms_runs r WHERE r.flow_id = f.id) AS run_count
         FROM fms_flows f WHERE f.company_id = ? AND f.status != 'archived'
         ORDER BY f.is_subflow ASC, f.id DESC",
        [$companyId]
    );
    json_success(['flows' => $flows]);
}

if ($action === 'get') {
    $id = (int)($_GET['id'] ?? 0);
    $code = trim((string)($_GET['flow_code'] ?? ''));
    $flow = $id > 0
        ? FMS_DB::queryOne("SELECT * FROM fms_flows WHERE id = ? AND company_id = ? LIMIT 1", [$id, $companyId])
        : FMS_DB::queryOne("SELECT * FROM fms_flows WHERE flow_code = ? AND company_id = ? LIMIT 1", [$code, $companyId]);
    if (!$flow) {
        json_error('Flow not found.', 404);
    }
    $flow['canvas'] = json_decode((string)$flow['canvas_state_json'], true) ?: ['nodes' => [], 'edges' => []];
    $flow['execution_rule'] = json_decode((string)($flow['execution_rule_json'] ?? '{}'), true) ?: [];
    json_success(['flow' => $flow]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}
FMS_Auth::requireCsrf();
FMS_Auth::requireManager($actor);

if ($action === 'save') {
    $body = fms_json_body();
    if (empty($body) && !empty($_POST)) {
        $body = $_POST;
    }

    $id = (int)($body['id'] ?? 0);
    $name = trim((string)($body['name'] ?? 'Untitled FMS'));
    $flowCode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($body['flow_code'] ?? '')));
    $category = trim((string)($body['category'] ?? 'Operations')) ?: 'Operations';
    $description = trim((string)($body['description'] ?? ''));
    $isSubflow = !empty($body['is_subflow']) ? 1 : 0;
    $executionRule = is_array($body['execution_rule'] ?? null) ? $body['execution_rule'] : ['trigger' => 'manual', 'condition' => trim((string)($body['execution_condition'] ?? 'always'))];
    $canvas = is_array($body['canvas'] ?? null) ? $body['canvas'] : ['nodes' => [], 'edges' => []];
    $nodes = is_array($canvas['nodes'] ?? null) ? $canvas['nodes'] : [];
    $edges = is_array($canvas['edges'] ?? null) ? $canvas['edges'] : [];

    if ($flowCode === '') {
        $flowCode = ($isSubflow ? 'FMS-SUB-' : 'FMS-MAIN-') . strtoupper(bin2hex(random_bytes(2)));
    }
    if ($name === '') {
        json_error('Flow name is required.');
    }

    // Clean the canvas before it is stored: it is rendered for every user of the workspace, so ids must be plain,
    // numbers must be numbers and edges may only join existing steps with a known branch.
    $cleanNodes = [];
    foreach ($nodes as $n) {
        if (!is_array($n)) continue;
        $uid = (string)($n['uid'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $uid) || isset($cleanNodes[$uid])) continue;
        $type = (string)($n['type'] ?? 'step');
        if (!in_array($type, ['input', 'step', 'decision', 'subflow', 'output'], true)) continue;
        $sub = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($n['sub'] ?? '')));
        if ($type === 'subflow' && $sub !== '' && $sub === $flowCode) {
            json_error('A sub-flow step cannot call this same flow (' . $flowCode . '): that would loop forever.');
        }
        $branches = null;
        if ($type === 'decision' && is_array($n['branches'] ?? null)) {
            foreach ($n['branches'] as $bk => $bl) {
                $bk = (string)$bk;
                if (preg_match('/^[a-z0-9_-]{1,32}$/', $bk)) $branches[$bk] = mb_substr(trim((string)$bl), 0, 80);
            }
        }
        $cleanNodes[$uid] = [
            'uid' => $uid, 'type' => $type,
            'title' => mb_substr(trim((string)($n['title'] ?? 'Step')), 0, 180),
            'order' => (int)($n['order'] ?? 0) ?: null,
            'dept' => mb_substr(trim((string)($n['dept'] ?? 'Operations')), 0, 80),
            'users' => array_values(array_unique(array_filter(array_map('intval', (array)($n['users'] ?? []))))),
            'sub' => $sub, 'mode' => (($n['mode'] ?? '') === 'parallel' ? 'parallel' : 'sync_wait'),
            'fields' => is_array($n['fields'] ?? null) ? array_values($n['fields']) : [],
            'branches' => $branches,
            'sla' => max(1, min(8760, (int)($n['sla'] ?? 24))),
            'tatUnit' => (($n['tatUnit'] ?? '') === 'days' ? 'days' : 'hours'),
            'how' => mb_substr(trim((string)($n['how'] ?? '')), 0, 1000),
            'x' => max(-10000, min(100000, (int)($n['x'] ?? 100))),
            'y' => max(-10000, min(100000, (int)($n['y'] ?? 100))),
        ];
        if ($cleanNodes[$uid]['order'] === null) unset($cleanNodes[$uid]['order']);
    }
    $cleanEdges = [];
    foreach ($edges as $ed) {
        if (!is_array($ed)) continue;
        $src = (string)($ed['src'] ?? ''); $tgt = (string)($ed['tgt'] ?? '');
        $port = (string)($ed['port'] ?? 'default') ?: 'default';
        if (!isset($cleanNodes[$src], $cleanNodes[$tgt]) || $src === $tgt) continue;
        if (!preg_match('/^[a-z0-9_-]{1,32}$/', $port)) continue;
        $cleanEdges[] = ['src' => $src, 'port' => $port, 'tgt' => $tgt, 'label' => mb_substr(trim((string)($ed['label'] ?? '')), 0, 120)];
    }
    $nodes = array_values($cleanNodes);
    $edges = $cleanEdges;
    $canvas = ['nodes' => $nodes, 'edges' => $edges, 'zoom' => (float)($canvas['zoom'] ?? 1), 'panX' => (int)($canvas['panX'] ?? 0), 'panY' => (int)($canvas['panY'] ?? 0)];

    $inputSchema = [];
    foreach ($nodes as $n) {
        if (($n['type'] ?? '') === 'input') {
            $inputSchema = is_array($n['fields'] ?? null) ? $n['fields'] : [];
            break;
        }
    }

    $pdo = FMS_DB::connect();
    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $existing = FMS_DB::queryOne("SELECT id FROM fms_flows WHERE id = ? AND company_id = ? LIMIT 1", [$id, $companyId]);
            if (!$existing) {
                throw new RuntimeException('Flow not found.');
            }
            $dup = FMS_DB::queryOne("SELECT id FROM fms_flows WHERE company_id = ? AND flow_code = ? AND id != ? LIMIT 1", [$companyId, $flowCode, $id]);
            if ($dup) {
                throw new RuntimeException('Unique Flow ID "' . $flowCode . '" is already in use.');
            }
            FMS_DB::execute(
                "UPDATE fms_flows SET flow_code = ?, name = ?, category = ?, description = ?, is_subflow = ?, execution_rule_json = ?, input_schema_json = ?, canvas_state_json = ? WHERE id = ? AND company_id = ?",
                [$flowCode, $name, $category, $description, $isSubflow, json_encode($executionRule), json_encode($inputSchema), json_encode($canvas), $id, $companyId]
            );
            $flowId = $id;
            // Edges carry no IDs that tasks point to: rebuilt below. Nodes are NOT wiped: open tasks point to
            // fms_flow_nodes.id, so nodes are updated in place by node_uid (see the loop below).
            FMS_DB::execute("DELETE FROM fms_flow_edges WHERE flow_id = ?", [$flowId]);
        } else {
            $dup = FMS_DB::queryOne("SELECT id FROM fms_flows WHERE company_id = ? AND flow_code = ? LIMIT 1", [$companyId, $flowCode]);
            if ($dup) {
                throw new RuntimeException('Unique Flow ID "' . $flowCode . '" already exists.');
            }
            FMS_DB::execute(
                "INSERT INTO fms_flows (company_id, flow_code, name, category, description, is_subflow, execution_rule_json, input_schema_json, canvas_state_json, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)",
                [$companyId, $flowCode, $name, $category, $description, $isSubflow, json_encode($executionRule), json_encode($inputSchema), json_encode($canvas), (int)$actor['id']]
            );
            $flowId = FMS_DB::lastInsertId();
        }

        // Upsert nodes by node_uid so their ids stay stable: in-flight tasks (fms_task_runs.node_id) keep pointing
        // at the right step after the blueprint is edited. Previously every save deleted and re-inserted all nodes,
        // which made open tasks vanish from the dashboard.
        $existingNodes = [];
        foreach (FMS_DB::query("SELECT id, node_uid FROM fms_flow_nodes WHERE flow_id = ?", [$flowId]) as $en) {
            $existingNodes[(string)$en['node_uid']] = (int)$en['id'];
        }
        $keptUids = [];
        $order = 1;
        foreach ($nodes as $n) {
            $uid = trim((string)($n['uid'] ?? ''));
            $type = (string)($n['type'] ?? 'step');
            if ($uid === '' || !in_array($type, ['input', 'step', 'decision', 'subflow', 'output'], true) || isset($keptUids[$uid])) {
                continue;
            }
            $keptUids[$uid] = true;
            $vals = [
                $type,
                trim((string)($n['title'] ?? 'Step')) ?: 'Step',
                (int)($n['order'] ?? $order++),
                trim((string)($n['dept'] ?? 'Operations')) ?: 'Operations',
                json_encode(array_values(array_unique(array_map('intval', (array)($n['users'] ?? []))))),
                trim((string)($n['sub'] ?? '')) ?: null,
                (($n['mode'] ?? '') === 'parallel' ? 'parallel' : 'sync_wait'),
                json_encode($n['fields'] ?? []),
                !empty($n['branches']) ? json_encode($n['branches']) : null,
                max(1, (int)($n['sla'] ?? 24)),
                (int)($n['x'] ?? 100),
                (int)($n['y'] ?? 100),
                ($n['tatUnit'] ?? 'hours') === 'days' ? 'days' : 'hours',
                ($n['how'] ?? '') !== '' ? (string)$n['how'] : null,
            ];
            if (isset($existingNodes[$uid])) {
                FMS_DB::execute(
                    "UPDATE fms_flow_nodes SET node_type = ?, title = ?, step_order = ?, department = ?, assigned_user_ids_json = ?, target_subflow_code = ?, subflow_mode = ?,
                            form_schema_json = ?, condition_config_json = ?, sla_hours = ?, pos_x = ?, pos_y = ?, tat_unit = ?, how_text = ? WHERE id = ? AND flow_id = ?",
                    array_merge($vals, [$existingNodes[$uid], $flowId])
                );
            } else {
                FMS_DB::execute(
                    "INSERT INTO fms_flow_nodes (flow_id, node_uid, node_type, title, step_order, department, assigned_user_ids_json, target_subflow_code, subflow_mode, form_schema_json, condition_config_json, sla_hours, pos_x, pos_y, tat_unit, how_text)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    array_merge([$flowId, $uid], $vals)
                );
            }
        }
        // Steps removed from the canvas: delete them, except while open tasks still sit on them (those stay until done)
        $blockedRemovals = [];
        foreach ($existingNodes as $oldUid => $oldId) {
            if (isset($keptUids[$oldUid])) continue;
            $open = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_task_runs WHERE node_id = ? AND status IN ('pending','in_progress')", [$oldId])['c'] ?? 0);
            if ($open > 0) { $blockedRemovals[] = $oldUid; continue; }
            FMS_DB::execute("DELETE FROM fms_flow_nodes WHERE id = ? AND flow_id = ?", [$oldId, $flowId]);
        }

        foreach ($edges as $ed) {
            $src = trim((string)($ed['src'] ?? ''));
            $tgt = trim((string)($ed['tgt'] ?? ''));
            if ($src === '' || $tgt === '') continue;
            FMS_DB::execute(
                "INSERT INTO fms_flow_edges (flow_id, source_node_uid, source_port, target_node_uid, condition_label) VALUES (?, ?, ?, ?, ?)",
                [$flowId, $src, trim((string)($ed['port'] ?? 'default')) ?: 'default', $tgt, trim((string)($ed['label'] ?? '')) ?: null]
            );
        }

        $pdo->commit();
        fms_audit($companyId, (int)$actor['id'], 'FLOW_SAVED', 'fms_flows', $flowId, ['flow_code' => $flowCode]);
        json_success(['id' => $flowId, 'flow_code' => $flowCode, 'kept_steps_with_open_tasks' => $blockedRemovals ?? []],
            empty($blockedRemovals) ? 'Flow blueprint saved'
                : 'Flow saved. ' . count($blockedRemovals) . ' removed step(s) still have open tasks and stay until those tasks are finished.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_error($ex->getMessage(), 400);
    }
}

json_error('Unsupported flows action.');
