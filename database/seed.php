<?php
/**
 * SolveAll360 FMS — Idempotent Demo Seed (Purchase FMS + Rejection/Return Sub-Flow)
 */

require_once __DIR__ . '/../config/db.php';

/** The shared demo workspace (fixed demo logins) may only be created from the CLI or on a development machine. */
function fms_demo_seed_allowed(): bool {
    return PHP_SAPI === 'cli' || APP_ENV === 'development';
}

function fms_seed_company(int $companyId = 0): int {
    FMS_DB::ensureSchema();
    $pdo = FMS_DB::connect();
    $isDemo = $companyId <= 0;

    if ($isDemo) {
        // Never on a live web request: the demo users share one published password.
        if (!fms_demo_seed_allowed()) {
            throw new RuntimeException('The demo workspace can only be seeded from the command line or in development.');
        }
        $existingComp = FMS_DB::queryOne("SELECT id FROM fms_companies WHERE company_code = 'SA-DEMO' LIMIT 1");
        if ($existingComp) {
            $companyId = (int)$existingComp['id'];
        } else {
            FMS_DB::execute("INSERT INTO fms_companies (company_code, company_name, status) VALUES ('SA-DEMO', 'SolveAll360 Operations', 'active')");
            $companyId = FMS_DB::lastInsertId();
        }
    }

    // Create sample candidates / users if none exist for this workspace
    $userCount = (int)(FMS_DB::queryOne("SELECT COUNT(*) c FROM fms_users WHERE company_id = ?", [$companyId])['c'] ?? 0);
    // Demo users (shared password) only for the demo workspace; a real workspace always has its own admin already.
    if ($userCount === 0 && $isDemo) {
        // FMS_DEMO_PASSWORD from .env; on a development machine the familiar dev password; otherwise random
        $demoPass = (string)(getenv('FMS_DEMO_PASSWORD') ?: (APP_ENV === 'development' ? 'Fms@2026#' : ''));
        if ($demoPass === '') {
            $demoPass = bin2hex(random_bytes(6));   // random unless set: printed once by the CLI seeder
            $GLOBALS['FMS_DEMO_PASSWORD_GENERATED'] = $demoPass;
        }
        $defaultPass = password_hash($demoPass . PASSWORD_PEPPER, PASSWORD_BCRYPT);
        $demoUsers = [
            ['FMS-U101', 'Radhey Shyam',  'admin@solveall360.com',   '+919717487891', 'Operations',  'Operations Director', 'admin',   $defaultPass],
            ['FMS-U102', 'Aarav Sharma',  'purchase@solveall360.com','+919811200001', 'Procurement', 'Purchase Manager',    'manager', $defaultPass],
            ['FMS-U103', 'Priya Nair',    'store@solveall360.com',   '+919811200002', 'Warehouse',   'Store Executive',     'member',  $defaultPass],
            ['FMS-U104', 'Vikram Verma',  'qc@solveall360.com',      '+919811200003', 'Quality',     'QC Inspector',        'member',  $defaultPass],
            ['FMS-U105', 'Neha Kapoor',   'packaging@solveall360.com','+919811200004','Packaging',   'Packaging Lead',      'member',  $defaultPass],
            ['FMS-U106', 'Rohan Mehta',   'returns@solveall360.com', '+919811200005', 'Rejection',   'Returns Officer',     'member',  $defaultPass],
        ];
        foreach ($demoUsers as $u) {
            FMS_DB::execute(
                "INSERT INTO fms_users (company_id, user_code, name, email, mobile, department, designation, role, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
                [$companyId, $u[0], $u[1], $u[2], $u[3], $u[4], $u[5], $u[6], $u[7]]
            );
        }
    }

    $users = FMS_DB::query("SELECT id, user_code, name FROM fms_users WHERE company_id = ? ORDER BY id ASC", [$companyId]);
    $uByCode = [];
    foreach ($users as $u) {
        $uByCode[$u['user_code']] = (int)$u['id'];
    }
    $fallbackUid = (int)($users[0]['id'] ?? 1);
    $uidAdmin = $uByCode['FMS-U101'] ?? $fallbackUid;
    $uidPur   = $uByCode['FMS-U102'] ?? $fallbackUid;
    $uidStore = $uByCode['FMS-U103'] ?? $fallbackUid;
    $uidQc    = $uByCode['FMS-U104'] ?? $fallbackUid;
    $uidPack  = $uByCode['FMS-U105'] ?? $fallbackUid;
    $uidRet   = $uByCode['FMS-U106'] ?? $fallbackUid;

    $hasFlow = FMS_DB::queryOne("SELECT id FROM fms_flows WHERE company_id = ? AND flow_code = 'FMS-PUR-001' LIMIT 1", [$companyId]);
    if ($hasFlow) {
        return $companyId;
    }

    // 1. Seed Sub-Flow: Rejection & Purchase Return (FMS-SUB-RET-01)
    $subNodes = [
        ['uid' => 'n_sub_in',   'type' => 'input',  'title' => 'Defective Lot Trigger',          'order' => 1, 'dept' => 'Quality',   'users' => [$uidQc],  'sub' => '', 'mode' => 'sync_wait', 'sla' => 2,  'x' => 60,  'y' => 150, 'fields' => [['name' => 'defect_reason', 'label' => 'Defect Reason', 'type' => 'text'], ['name' => 'rejected_qty', 'label' => 'Rejected Qty', 'type' => 'number']]],
        ['uid' => 'n_sub_rej',  'type' => 'step',   'title' => 'Rejection Dept Verification',    'order' => 2, 'dept' => 'Rejection', 'users' => [$uidRet], 'sub' => '', 'mode' => 'sync_wait', 'sla' => 8,  'x' => 360, 'y' => 150, 'fields' => [['name' => 'debit_note_no', 'label' => 'Debit Note #', 'type' => 'text'], ['name' => 'vendor_ack', 'label' => 'Vendor Notified', 'type' => 'select', 'options' => ['Yes', 'Pending']]]],
        ['uid' => 'n_sub_out',  'type' => 'output', 'title' => 'Purchase Return Note Generated', 'order' => 3, 'dept' => 'Rejection', 'users' => [$uidPur], 'sub' => '', 'mode' => 'sync_wait', 'sla' => 4,  'x' => 680, 'y' => 150, 'fields' => [['name' => 'return_status', 'label' => 'Final Return Outcome', 'type' => 'text']]],
    ];
    $subEdges = [
        ['src' => 'n_sub_in',  'port' => 'default', 'tgt' => 'n_sub_rej', 'label' => 'Route to Rejection'],
        ['src' => 'n_sub_rej', 'port' => 'default', 'tgt' => 'n_sub_out', 'label' => 'Generate Return'],
    ];
    $subCanvas = ['nodes' => $subNodes, 'edges' => $subEdges, 'zoom' => 1, 'panX' => 0, 'panY' => 0];
    $subExecRule = ['trigger' => 'on_parent_branch', 'condition' => 'qc_result == rejected', 'unique_id' => 'FMS-SUB-RET-01'];

    FMS_DB::execute(
        "INSERT INTO fms_flows (company_id, flow_code, name, category, description, is_subflow, execution_rule_json, input_schema_json, canvas_state_json, status, created_by)
         VALUES (?, 'FMS-SUB-RET-01', 'Rejection & Purchase Return Sub-Flow', 'Procurement', 'Quarantines defective receipts, logs Debit Note, and generates Purchase Return output.', 1, ?, ?, ?, 'active', ?)",
        [$companyId, json_encode($subExecRule), json_encode($subNodes[0]['fields']), json_encode($subCanvas), $uidAdmin]
    );
    $subFlowId = FMS_DB::lastInsertId();
    foreach ($subNodes as $sn) {
        FMS_DB::execute(
            "INSERT INTO fms_flow_nodes (flow_id, node_uid, node_type, title, step_order, department, assigned_user_ids_json, target_subflow_code, subflow_mode, form_schema_json, sla_hours, pos_x, pos_y)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 'sync_wait', ?, ?, ?, ?)",
            [$subFlowId, $sn['uid'], $sn['type'], $sn['title'], $sn['order'], $sn['dept'], json_encode($sn['users']), json_encode($sn['fields']), $sn['sla'], $sn['x'], $sn['y']]
        );
    }
    foreach ($subEdges as $se) {
        FMS_DB::execute("INSERT INTO fms_flow_edges (flow_id, source_node_uid, source_port, target_node_uid, condition_label) VALUES (?, ?, ?, ?, ?)", [$subFlowId, $se['src'], $se['port'], $se['tgt'], $se['label']]);
    }

    // 2. Seed Main Flow: Purchase Order to Packaging / Rejection (FMS-PUR-001)
    $mainNodes = [
        ['uid' => 'n_in',   'type' => 'input',    'title' => 'Main Input: Purchase Request',   'order' => 1, 'dept' => 'Operations',  'users' => [$uidAdmin], 'sub' => '',              'mode' => 'sync_wait', 'sla' => 2,  'x' => 40,   'y' => 180, 'fields' => [['name' => 'vendor', 'label' => 'Vendor Name', 'type' => 'text'], ['name' => 'item', 'label' => 'Item & Qty', 'type' => 'text'], ['name' => 'amount', 'label' => 'Est. Amount (INR)', 'type' => 'number']]],
        ['uid' => 'n_po',   'type' => 'step',     'title' => 'Step 1: Place Purchase Order',     'order' => 2, 'dept' => 'Procurement', 'users' => [$uidPur],   'sub' => '',              'mode' => 'sync_wait', 'sla' => 12, 'x' => 310,  'y' => 180, 'fields' => [['name' => 'po_number', 'label' => 'PO Number', 'type' => 'text'], ['name' => 'expected_date', 'label' => 'Expected Delivery Date', 'type' => 'text']]],
        ['uid' => 'n_del',  'type' => 'step',     'title' => 'Step 2: Take Delivery',            'order' => 3, 'dept' => 'Warehouse',   'users' => [$uidStore], 'sub' => '',              'mode' => 'sync_wait', 'sla' => 24, 'x' => 580,  'y' => 180, 'fields' => [['name' => 'grn_no', 'label' => 'GRN / Challan #', 'type' => 'text'], ['name' => 'received_qty', 'label' => 'Received Qty', 'type' => 'number']]],
        ['uid' => 'n_qc',   'type' => 'decision', 'title' => 'Step 3: Check Order & QC Gate',    'order' => 4, 'dept' => 'Quality',     'users' => [$uidQc],    'sub' => '',              'mode' => 'sync_wait', 'sla' => 6,  'x' => 860,  'y' => 180, 'fields' => [['name' => 'qc_remarks', 'label' => 'Inspection Remarks', 'type' => 'text']], 'branches' => ['approved' => 'Goods Received Correctly', 'rejected' => 'Rejected / Defective']],
        ['uid' => 'n_pack', 'type' => 'step',     'title' => 'Step 4: Packaging Department',     'order' => 5, 'dept' => 'Packaging',   'users' => [$uidPack],  'sub' => '',              'mode' => 'sync_wait', 'sla' => 8,  'x' => 1160, 'y' => 70,  'fields' => [['name' => 'batch_tag', 'label' => 'Packaging Batch Tag', 'type' => 'text']]],
        ['uid' => 'n_out',  'type' => 'output',   'title' => 'Output: Ready for Dispatch',       'order' => 6, 'dept' => 'Packaging',   'users' => [$uidPack],  'sub' => '',              'mode' => 'sync_wait', 'sla' => 2,  'x' => 1450, 'y' => 70,  'fields' => []],
        ['uid' => 'n_sub',  'type' => 'subflow',  'title' => 'Sub-Flow: Rejection & Return',     'order' => 5, 'dept' => 'Rejection',   'users' => [$uidRet],   'sub' => 'FMS-SUB-RET-01','mode' => 'sync_wait', 'sla' => 12, 'x' => 1160, 'y' => 300, 'fields' => []],
    ];
    $mainEdges = [
        ['src' => 'n_in',   'port' => 'default',  'tgt' => 'n_po',   'label' => 'Start PO'],
        ['src' => 'n_po',   'port' => 'default',  'tgt' => 'n_del',  'label' => 'Await Delivery'],
        ['src' => 'n_del',  'port' => 'default',  'tgt' => 'n_qc',   'label' => 'Inspect Lot'],
        ['src' => 'n_qc',   'port' => 'approved', 'tgt' => 'n_pack', 'label' => 'Goods OK'],
        ['src' => 'n_pack', 'port' => 'default',  'tgt' => 'n_out',  'label' => 'Complete Output'],
        ['src' => 'n_qc',   'port' => 'rejected', 'tgt' => 'n_sub',  'label' => 'Trigger FMS-SUB-RET-01'],
    ];
    $mainCanvas = ['nodes' => $mainNodes, 'edges' => $mainEdges, 'zoom' => 0.92, 'panX' => 0, 'panY' => 0];
    $mainExecRule = ['trigger' => 'manual_or_api', 'unique_id' => 'FMS-PUR-001', 'subflow_links' => ['FMS-SUB-RET-01']];

    FMS_DB::execute(
        "INSERT INTO fms_flows (company_id, flow_code, name, category, description, is_subflow, execution_rule_json, input_schema_json, canvas_state_json, status, created_by)
         VALUES (?, 'FMS-PUR-001', 'Purchase Order to Packaging & Return FMS', 'Procurement', 'End-to-end Purchase FMS: PO placement -> Delivery -> QC Check -> Packaging or Rejection Purchase Return Sub-Flow.', 0, ?, ?, ?, 'active', ?)",
        [$companyId, json_encode($mainExecRule), json_encode($mainNodes[0]['fields']), json_encode($mainCanvas), $uidAdmin]
    );
    $mainFlowId = FMS_DB::lastInsertId();
    $nodeIdMap = [];
    foreach ($mainNodes as $mn) {
        FMS_DB::execute(
            "INSERT INTO fms_flow_nodes (flow_id, node_uid, node_type, title, step_order, department, assigned_user_ids_json, target_subflow_code, subflow_mode, form_schema_json, condition_config_json, sla_hours, pos_x, pos_y)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $mainFlowId, $mn['uid'], $mn['type'], $mn['title'], $mn['order'], $mn['dept'],
                json_encode($mn['users']), $mn['sub'] ?: null, $mn['mode'],
                json_encode($mn['fields']), !empty($mn['branches']) ? json_encode($mn['branches']) : null,
                $mn['sla'], $mn['x'], $mn['y']
            ]
        );
        $nodeIdMap[$mn['uid']] = FMS_DB::lastInsertId();
    }
    foreach ($mainEdges as $me) {
        FMS_DB::execute("INSERT INTO fms_flow_edges (flow_id, source_node_uid, source_port, target_node_uid, condition_label) VALUES (?, ?, ?, ?, ?)", [$mainFlowId, $me['src'], $me['port'], $me['tgt'], $me['label']]);
    }

    // 3. Seed 2 Live Runs for Immediate Dashboard Showcase
    // Run 1: Currently waiting at Step 3 (QC Check) for Vikram Verma
    $in1 = ['vendor' => 'Bharat Industrial Packaging', 'item' => 'Corrugated Cartons (500 pcs)', 'amount' => 42500];
    FMS_DB::execute(
        "INSERT INTO fms_runs (company_id, run_code, flow_id, flow_code, input_summary, input_payload_json, current_node_uid, status, started_by)
         VALUES (?, 'RUN-2026-0001', ?, 'FMS-PUR-001', ?, ?, 'n_qc', 'in_progress', ?)",
        [$companyId, $mainFlowId, 'Bharat Industrial Packaging - Corrugated Cartons (500 pcs)', json_encode($in1), $uidAdmin]
    );
    $run1Id = FMS_DB::lastInsertId();
    FMS_DB::execute("UPDATE fms_runs SET root_run_id = ? WHERE id = ?", [$run1Id, $run1Id]);

    $now = date('Y-m-d H:i:s');
    FMS_DB::execute(
        "INSERT INTO fms_task_runs (company_id, run_id, flow_id, node_id, node_uid, assigned_user_id, task_title, department, decision_taken, step_input_json, step_output_json, status, due_at, completed_by, completed_at)
         VALUES (?, ?, ?, ?, 'n_po', ?, 'Step 1: Place Purchase Order', 'Procurement', 'default', ?, ?, 'completed', ?, ?, ?)",
        [$companyId, $run1Id, $mainFlowId, $nodeIdMap['n_po'], $uidPur, json_encode($in1), json_encode(['po_number' => 'PO-2026-108', 'expected_date' => date('Y-m-d', strtotime('+2 days'))]), date('Y-m-d H:i:s', strtotime('+12 hours')), $uidPur, $now]
    );
    FMS_DB::execute(
        "INSERT INTO fms_task_runs (company_id, run_id, flow_id, node_id, node_uid, assigned_user_id, task_title, department, decision_taken, step_input_json, step_output_json, status, due_at, completed_by, completed_at)
         VALUES (?, ?, ?, ?, 'n_del', ?, 'Step 2: Take Delivery', 'Warehouse', 'default', ?, ?, 'completed', ?, ?, ?)",
        [$companyId, $run1Id, $mainFlowId, $nodeIdMap['n_del'], $uidStore, json_encode(['po_number' => 'PO-2026-108']), json_encode(['grn_no' => 'GRN-8841', 'received_qty' => 500]), date('Y-m-d H:i:s', strtotime('+24 hours')), $uidStore, $now]
    );
    FMS_DB::execute(
        "INSERT INTO fms_task_runs (company_id, run_id, flow_id, node_id, node_uid, assigned_user_id, task_title, department, step_input_json, status, due_at)
         VALUES (?, ?, ?, ?, 'n_qc', ?, 'Step 3: Check Order & QC Gate', 'Quality', ?, 'pending', ?)",
        [$companyId, $run1Id, $mainFlowId, $nodeIdMap['n_qc'], $uidQc, json_encode(['grn_no' => 'GRN-8841', 'received_qty' => 500]), date('Y-m-d H:i:s', strtotime('+6 hours'))]
    );

    // Run 2: Completed End-to-End through Packaging Output
    $in2 = ['vendor' => 'Apex Polyfilms Pvt Ltd', 'item' => 'BOPP Tape Rolls (200 box)', 'amount' => 28900];
    $out2 = ['batch_tag' => 'PKG-BATCH-44', 'final_stage' => 'Output: Ready for Dispatch'];
    FMS_DB::execute(
        "INSERT INTO fms_runs (company_id, run_code, flow_id, flow_code, input_summary, input_payload_json, output_summary, output_payload_json, current_node_uid, status, started_by, completed_at)
         VALUES (?, 'RUN-2026-0002', ?, 'FMS-PUR-001', ?, ?, 'Batch PKG-BATCH-44 Packed & Dispatched', ?, 'n_out', 'completed', ?, ?)",
        [$companyId, $mainFlowId, 'Apex Polyfilms Pvt Ltd - BOPP Tape Rolls (200 box)', json_encode($in2), json_encode($out2), $uidAdmin, $now]
    );
    $run2Id = FMS_DB::lastInsertId();
    FMS_DB::execute("UPDATE fms_runs SET root_run_id = ? WHERE id = ?", [$run2Id, $run2Id]);
    FMS_DB::execute(
        "INSERT INTO fms_task_runs (company_id, run_id, flow_id, node_id, node_uid, assigned_user_id, task_title, department, decision_taken, step_input_json, step_output_json, status, completed_by, completed_at)
         VALUES (?, ?, ?, ?, 'n_pack', ?, 'Step 4: Packaging Department', 'Packaging', 'default', ?, ?, 'completed', ?, ?)",
        [$companyId, $run2Id, $mainFlowId, $nodeIdMap['n_pack'], $uidPack, json_encode(['qc_remarks' => 'All 200 boxes verified OK']), json_encode($out2), $uidPack, $now]
    );

    return $companyId;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $cid = fms_seed_company(0);
    echo "FMS seeded cleanly for company_id={$cid}\n";
    if (!empty($GLOBALS['FMS_DEMO_PASSWORD_GENERATED'])) {
        echo "Demo users' password (shown once): {$GLOBALS['FMS_DEMO_PASSWORD_GENERATED']}\n";
    }
}
