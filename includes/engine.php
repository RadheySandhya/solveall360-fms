<?php
/**
 * SolveAll360 FMS — Workflow & Sub-Flow Execution Engine
 * Handles Input -> Step -> Decision Branch -> Sub-Flow (Unique Flow ID) -> Output lineage.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/calendar.php';

class FMS_Engine {
    /** Max nesting of sub-flows (a flow calling a sub-flow calling a sub-flow...). Stops endless loops A -> B -> A. */
    public const MAX_SUBFLOW_DEPTH = 5;

    /**
     * Run code from the run's own (unique) row id, e.g. RUN-2026-0042. The old MAX(id)+1 lookup gave two runs started
     * at the same moment the same code, and the second failed on the unique key.
     */
    public static function runCodeFor(int $runId, bool $isSubflow = false): string {
        return ($isSubflow ? 'SUB-' : 'RUN-') . date('Y') . '-' . str_pad((string)$runId, 4, '0', STR_PAD_LEFT);
    }

    public static function startRun(
        int $companyId,
        int $flowId,
        int $startedBy,
        array $inputPayload,
        string $inputSummary = '',
        ?int $rootRunId = null,
        ?int $parentRunId = null,
        ?string $parentNodeUid = null
    ): array {
        $flow = FMS_DB::queryOne("SELECT * FROM fms_flows WHERE id = ? AND company_id = ? AND status != 'archived' LIMIT 1", [$flowId, $companyId]);
        if (!$flow) {
            throw new RuntimeException('Flow blueprint not found.');
        }

        $nodes = FMS_DB::query("SELECT * FROM fms_flow_nodes WHERE flow_id = ? ORDER BY step_order ASC, id ASC", [$flowId]);
        if (empty($nodes)) {
            throw new RuntimeException('This flow has no nodes configured.');
        }

        $inputNode = null;
        foreach ($nodes as $n) {
            if ($n['node_type'] === 'input') {
                $inputNode = $n;
                break;
            }
        }
        if (!$inputNode) {
            $inputNode = $nodes[0];
        }

        if ($inputSummary === '') {
            $parts = [];
            foreach ($inputPayload as $k => $v) {
                if ($v !== '' && !is_array($v)) {
                    $parts[] = (string)$v;
                }
                if (count($parts) >= 2) break;
            }
            $inputSummary = $parts ? mb_substr(implode(' - ', $parts), 0, 240) : ($flow['name'] . ' Run');
        }

        // Sub-flow loop guard: refuse when nested too deep, or when this flow is already running higher up in the same chain
        if ($parentRunId !== null) {
            $depth = 0; $cursor = $parentRunId; $chainFlows = [];
            while ($cursor && $depth <= self::MAX_SUBFLOW_DEPTH + 1) {
                $p = FMS_DB::queryOne("SELECT parent_run_id, flow_id FROM fms_runs WHERE id = ? AND company_id = ? LIMIT 1", [$cursor, $companyId]);
                if (!$p) break;
                $chainFlows[] = (int)$p['flow_id'];
                $cursor = $p['parent_run_id'] ? (int)$p['parent_run_id'] : 0;
                $depth++;
            }
            if ($depth >= self::MAX_SUBFLOW_DEPTH) {
                throw new RuntimeException('Sub-flows are nested more than ' . self::MAX_SUBFLOW_DEPTH . ' levels deep. Check the sub-flow links of "' . $flow['flow_code'] . '".');
            }
            if (in_array($flowId, $chainFlows, true)) {
                throw new RuntimeException('Sub-flow loop: "' . $flow['flow_code'] . '" is already running higher up in this chain.');
            }
        }

        $runCode = 'TMP-' . bin2hex(random_bytes(8));   // replaced by the final code once the row id is known
        FMS_DB::execute(
            "INSERT INTO fms_runs (company_id, run_code, flow_id, flow_code, root_run_id, parent_run_id, parent_node_uid, input_summary, input_payload_json, current_node_uid, status, started_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'in_progress', ?)",
            [
                $companyId,
                $runCode,
                $flowId,
                $flow['flow_code'],
                $rootRunId,
                $parentRunId,
                $parentNodeUid,
                $inputSummary,
                json_encode($inputPayload, JSON_UNESCAPED_UNICODE),
                $inputNode['node_uid'],
                $startedBy,
            ]
        );
        $runId = FMS_DB::lastInsertId();
        FMS_DB::execute("UPDATE fms_runs SET run_code = ? WHERE id = ?", [self::runCodeFor($runId, (bool)$flow['is_subflow']), $runId]);
        if ($rootRunId === null) {
            FMS_DB::execute("UPDATE fms_runs SET root_run_id = ? WHERE id = ?", [$runId, $runId]);
            $rootRunId = $runId;
        }

        $run = FMS_DB::queryOne("SELECT * FROM fms_runs WHERE id = ?", [$runId]);
        self::advanceFromNode($companyId, $run, $flow, $inputNode['node_uid'], 'default', $inputPayload, $startedBy);

        return FMS_DB::queryOne("SELECT * FROM fms_runs WHERE id = ?", [$runId]);
    }

    public static function advanceFromNode(
        int $companyId,
        array $run,
        array $flow,
        string $fromNodeUid,
        string $branchPort,
        array $contextPayload,
        int $actorUserId
    ): void {
        $flowId = (int)$flow['id'];
        $runId = (int)$run['id'];

        $edge = FMS_DB::queryOne(
            "SELECT * FROM fms_flow_edges WHERE flow_id = ? AND source_node_uid = ? AND source_port = ? LIMIT 1",
            [$flowId, $fromNodeUid, $branchPort]
        );
        // No edge for this branch: fall back to the default path, EXCEPT for a rejection. A rejected step with no
        // "rejected" path ends the run as rejected (it used to continue down the approval path silently).
        if (!$edge && $branchPort !== 'default' && $branchPort !== 'rejected') {
            $edge = FMS_DB::queryOne(
                "SELECT * FROM fms_flow_edges WHERE flow_id = ? AND source_node_uid = ? AND source_port = 'default' LIMIT 1",
                [$flowId, $fromNodeUid]
            );
        }

        if (!$edge) {
            self::completeRun($companyId, $run, $branchPort, $contextPayload, $actorUserId);
            return;
        }

        $targetNode = FMS_DB::queryOne(
            "SELECT * FROM fms_flow_nodes WHERE flow_id = ? AND node_uid = ? LIMIT 1",
            [$flowId, $edge['target_node_uid']]
        );
        if (!$targetNode) {
            self::completeRun($companyId, $run, $branchPort, $contextPayload, $actorUserId);
            return;
        }

        if ($targetNode['node_type'] === 'output') {
            $mergedOut = array_merge($contextPayload, ['output_node' => $targetNode['title'], 'branch' => $branchPort]);
            self::completeRun($companyId, $run, $branchPort, $mergedOut, $actorUserId, $targetNode['node_uid'], $targetNode['title']);
            return;
        }

        if ($targetNode['node_type'] === 'subflow') {
            $subCode = trim((string)($targetNode['target_subflow_code'] ?? ''));
            $subFlow = $subCode !== ''
                ? FMS_DB::queryOne("SELECT * FROM fms_flows WHERE company_id = ? AND flow_code = ? AND status != 'archived' LIMIT 1", [$companyId, $subCode])
                : null;

            FMS_DB::execute(
                "UPDATE fms_runs SET current_node_uid = ?, status = 'waiting_subflow' WHERE id = ?",
                [$targetNode['node_uid'], $runId]
            );

            if ($subFlow) {
                $rootId = (int)($run['root_run_id'] ?: $runId);
                self::startRun(
                    $companyId,
                    (int)$subFlow['id'],
                    $actorUserId,
                    $contextPayload,
                    'Sub-Flow (' . $subCode . '): ' . ($run['input_summary'] ?? ''),
                    $rootId,
                    $runId,
                    $targetNode['node_uid']
                );
            } else {
                // Sub-flow code missing; create manual task so run does not stall silently
                $assignees = json_decode((string)($targetNode['assigned_user_ids_json'] ?? '[]'), true) ?: [$actorUserId];
                self::spawnTasksForNode($companyId, $runId, $flowId, $targetNode, $assignees, $contextPayload);
            }
            return;
        }

        // Standard step or decision node -> create pending task(s) for assigned user(s)
        FMS_DB::execute("UPDATE fms_runs SET current_node_uid = ?, status = 'in_progress' WHERE id = ?", [$targetNode['node_uid'], $runId]);
        $assignees = json_decode((string)($targetNode['assigned_user_ids_json'] ?? '[]'), true);
        if (empty($assignees)) {
            $assignees = [$actorUserId];
        }
        self::spawnTasksForNode($companyId, $runId, $flowId, $targetNode, $assignees, $contextPayload);
    }

    private static function spawnTasksForNode(int $companyId, int $runId, int $flowId, array $node, array $assignees, array $inputPayload): void {
        // Planned = now (the previous step's actual) + TAT, in working time (office hours, no weekly-offs/holidays)
        $dueAt = FMS_Calendar::plan($companyId, max(1, (int)($node['sla_hours'] ?? 24)), (string)($node['tat_unit'] ?? 'hours'));
        $howText = isset($node['how_text']) && $node['how_text'] !== '' ? (string)$node['how_text'] : null;
        $inJson = json_encode($inputPayload, JSON_UNESCAPED_UNICODE);

        // Validate assignees belong to this company
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $assignees))));
        if (empty($cleanIds)) {
            return;
        }
        $in = implode(',', array_fill(0, count($cleanIds), '?'));
        $validRows = FMS_DB::query("SELECT id FROM fms_users WHERE company_id = ? AND is_active = 1 AND id IN ($in)", array_merge([$companyId], $cleanIds));
        if (empty($validRows)) {
            // every assignee was deactivated/removed: give the step to an active admin instead of stalling the run forever
            $validRows = FMS_DB::query("SELECT id FROM fms_users WHERE company_id = ? AND is_active = 1 AND role = 'admin' ORDER BY id ASC LIMIT 1", [$companyId]);
        }
        foreach ($validRows as $vr) {
            FMS_DB::execute(
                "INSERT INTO fms_task_runs (company_id, run_id, flow_id, node_id, node_uid, assigned_user_id, task_title, how_text, department, step_input_json, status, due_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)",
                [$companyId, $runId, $flowId, (int)$node['id'], $node['node_uid'], (int)$vr['id'], $node['title'], $howText, $node['department'] ?? 'Operations', $inJson, $dueAt]
            );
        }
    }

    public static function completeRun(
        int $companyId,
        array $run,
        string $branchPort,
        array $outputPayload,
        int $actorUserId,
        ?string $endNodeUid = null,
        string $outLabel = ''
    ): void {
        $runId = (int)$run['id'];
        $finalStatus = ($branchPort === 'rejected' && empty($run['parent_run_id'])) ? 'rejected' : 'completed';
        $summaryParts = [];
        if ($outLabel !== '') $summaryParts[] = $outLabel;
        foreach ($outputPayload as $k => $v) {
            if ($k !== 'output_node' && $k !== 'branch' && $v !== '' && !is_array($v)) {
                $summaryParts[] = (string)$k . ': ' . (string)$v;
            }
            if (count($summaryParts) >= 3) break;
        }
        $outSummary = mb_substr(implode(' | ', $summaryParts) ?: 'Process Output Completed', 0, 250);

        FMS_DB::execute(
            "UPDATE fms_runs SET current_node_uid = COALESCE(?, current_node_uid), output_summary = ?, output_payload_json = ?, status = ?, completed_at = NOW() WHERE id = ?",
            [$endNodeUid, $outSummary, json_encode($outputPayload, JSON_UNESCAPED_UNICODE), $finalStatus, $runId]
        );

        // If this was a Sub-Flow run, update/continue the parent Main Run
        if (!empty($run['parent_run_id'])) {
            $parentRun = FMS_DB::queryOne("SELECT * FROM fms_runs WHERE id = ? AND company_id = ? LIMIT 1", [(int)$run['parent_run_id'], $companyId]);
            if ($parentRun) {
                $parentFlow = FMS_DB::queryOne("SELECT * FROM fms_flows WHERE id = ?", [(int)$parentRun['flow_id']]);
                $parentEdge = FMS_DB::queryOne(
                    "SELECT * FROM fms_flow_edges WHERE flow_id = ? AND source_node_uid = ? LIMIT 1",
                    [(int)$parentRun['flow_id'], (string)$run['parent_node_uid']]
                );
                $rolledOutput = array_merge($outputPayload, ['subflow_run' => $run['run_code'], 'subflow_code' => $run['flow_code']]);
                if ($parentEdge && $parentFlow) {
                    self::advanceFromNode($companyId, $parentRun, $parentFlow, (string)$run['parent_node_uid'], $parentEdge['source_port'], $rolledOutput, $actorUserId);
                } else {
                    $parentEndStatus = (stripos((string)$run['flow_code'], 'RET') !== false || stripos($outSummary, 'return') !== false) ? 'rejected' : 'completed';
                    FMS_DB::execute(
                        "UPDATE fms_runs SET output_summary = ?, output_payload_json = ?, status = ?, completed_at = NOW() WHERE id = ?",
                        ['Sub-Flow Output: ' . $outSummary, json_encode($rolledOutput, JSON_UNESCAPED_UNICODE), $parentEndStatus, (int)$parentRun['id']]
                    );
                }
            }
        }
    }
}
