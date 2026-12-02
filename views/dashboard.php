<?php
if (!isset($user)) { http_response_code(403); exit('Direct access forbidden'); }
$allFlows = FMS_DB::query("SELECT id, flow_code, name, is_subflow, input_schema_json FROM fms_flows WHERE company_id = ? AND status = 'active' ORDER BY is_subflow ASC, id ASC", [$companyId]);
$teamUsers = $isManager ? FMS_DB::query("SELECT id, user_code, name, department FROM fms_users WHERE company_id = ? AND is_active = 1 ORDER BY name ASC", [$companyId]) : [];
?>
<div class="fms-head">
  <div>
    <h1 class="fms-title">Operations Dashboard</h1>
    <p class="fms-sub">Consistent user task queue and live Input-to-Output flow execution across your workspace.</p>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
    <?php if ($isManager): ?>
      <select id="dashUserFilter" class="select" style="width:auto;min-width:190px;" onchange="loadDashboard()">
        <option value="0">All Team Members</option>
        <option value="<?= (int)$user['id'] ?>" selected>My Tasks Only</option>
        <?php foreach ($teamUsers as $tu): if ((int)$tu['id'] === (int)$user['id']) continue; ?>
          <option value="<?= (int)$tu['id'] ?>"><?= htmlspecialchars($tu['name'] . ' (' . $tu['department'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
    <select id="dashStatusFilter" class="select" style="width:auto;" onchange="loadDashboard()">
      <option value="all">All Statuses</option>
      <option value="pending">Pending</option>
      <option value="completed">Completed</option>
      <option value="returned">Returned / Rejected</option>
    </select>
    <button type="button" class="btn btn-primary" onclick="openLaunchModal()"><?= fms_icon('play', 14) ?> Start New Flow</button>
  </div>
</div>

<section class="kpi-grid">
  <div class="card kpi-card"><div class="kpi-label">Active Flows</div><div id="kActive" class="kpi-val num">-</div></div>
  <div class="card kpi-card"><div class="kpi-label">Pending Tasks</div><div id="kPending" class="kpi-val num" style="color:var(--blue);">-</div></div>
  <div class="card kpi-card"><div class="kpi-label">Completed Today</div><div id="kDone" class="kpi-val num" style="color:#1B873A;">-</div></div>
  <div class="card kpi-card"><div class="kpi-label">Past Planned Time</div><div id="kOver" class="kpi-val num" style="color:var(--red);">-</div></div>
</section>

<section class="card">
  <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:12px;">
    <div>
      <strong style="font-size:1rem;">User Tasks Queue</strong>
      <div style="font-size:0.82rem;color:var(--muted);">Uniform execution table showing Main Input, assigned user photos, Sub-Flow links, and next action.</div>
    </div>
    <a href="./?tab=canvas" class="btn btn-soft btn-sm"><?= fms_icon('flow', 14) ?> Open Canvas</a>
  </div>
  <div class="table-wrap">
    <table class="fms-table">
      <thead>
        <tr>
          <th>Run ID</th>
          <th>Flow / Sub-Flow</th>
          <th>Step &amp; Dept</th>
          <th>Main Input Summary</th>
          <th>Assigned User</th>
          <th>Status · Planned · Delay</th>
          <th style="text-align:right;">Action</th>
        </tr>
      </thead>
      <tbody id="taskTableBody">
        <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:32px;">Loading tasks...</td></tr>
      </tbody>
    </table>
  </div>
</section>

<!-- Start Flow (Main Input) Modal -->
<div id="launchModal" class="modal-backdrop">
  <div class="modal-panel">
    <div class="modal-head">
      <h3>Start Flow With Main Input</h3>
      <button type="button" class="btn btn-soft btn-sm" onclick="closeModal('launchModal')">Close</button>
    </div>
    <form id="launchForm">
      <div class="field">
        <label for="launchFlowSelect">Select FMS Blueprint (Unique Flow ID)</label>
        <select id="launchFlowSelect" class="select" onchange="renderLaunchFields()">
          <?php foreach ($allFlows as $fl): if ($fl['is_subflow']) continue; ?>
            <option value="<?= (int)$fl['id'] ?>" data-schema="<?= htmlspecialchars((string)($fl['input_schema_json'] ?? '[]'), ENT_QUOTES, 'UTF-8') ?>">
              <?= htmlspecialchars($fl['flow_code'] . ' — ' . $fl['name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div id="launchFields"></div>
      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:16px;">
        <button type="button" class="btn btn-soft" onclick="closeModal('launchModal')">Cancel</button>
        <button type="submit" class="btn btn-primary"><?= fms_icon('play', 14) ?> Launch &amp; Track</button>
      </div>
    </form>
  </div>
</div>

<!-- Complete Step / Decision Modal -->
<div id="stepModal" class="modal-backdrop">
  <div class="modal-panel">
    <div class="modal-head">
      <h3 id="stepModalTitle">Mark Step as Done</h3>
      <button type="button" class="btn btn-soft btn-sm" onclick="closeModal('stepModal')">Close</button>
    </div>
    <div id="stepInputPreview" style="background:var(--surface-alt);border:1px solid var(--line);border-radius:12px;padding:12px 14px;font-size:0.84rem;margin-bottom:14px;"></div>
    <form id="stepForm">
      <input type="hidden" id="stepTaskId">
      <div id="stepFields"></div>
      <div id="stepBranchWrap" class="field" style="display:none;">
        <label for="stepBranchSelect">Decision Branch Outcome</label>
        <select id="stepBranchSelect" class="select"></select>
      </div>
      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:16px;">
        <button type="button" class="btn btn-soft" onclick="closeModal('stepModal')">Cancel</button>
        <button type="submit" class="btn btn-primary"><?= fms_icon('check', 15) ?> Mark as Done</button>
      </div>
    </form>
  </div>
</div>

<!-- Input -> Output Lineage Trace Modal -->
<div id="traceModal" class="modal-backdrop">
  <div class="modal-panel" style="max-width:740px;">
    <div class="modal-head">
      <h3 id="traceTitle">Input to Output Trace</h3>
      <button type="button" class="btn btn-soft btn-sm" onclick="closeModal('traceModal')">Close</button>
    </div>
    <div id="traceBody"></div>
  </div>
</div>

<script>
let DASH_TASKS = [];

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function statusPill(st) {
  const map = {
    pending: ['pill-blue', 'Pending'],
    in_progress: ['pill-blue', 'In Progress'],
    completed: ['pill-green', 'Completed'],
    returned: ['pill-red', 'Returned / Rejected'],
    skipped: ['pill-gray', 'Skipped'],
    waiting_subflow: ['pill-purple', 'Sub-Flow Running']
  };
  const [cls, label] = map[st] || ['pill-gray', st];
  return `<span class="pill ${cls}">${fmsEsc(label)}</span>`;
}

// Planned time + delay (coaching FMS: planned = previous step done + TAT in office hours)
function fmtDT(s) { if (!s) return ''; const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? s : d.toLocaleString('en-IN', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }); }
function fmtDelay(m) { m = Number(m) || 0; const d = Math.floor(m / 1440), h = Math.floor((m % 1440) / 60); return (d ? d + 'd ' : '') + (h ? h + 'h ' : '') + (!d && !h ? (m % 60) + 'm ' : '') + 'late'; }
function planCell(t) {
  if (!t.due_at) return '';
  const open = t.status === 'pending' || t.status === 'in_progress';
  const due = new Date(String(t.due_at).replace(' ', 'T')).getTime();
  const delay = open ? (Date.now() > due ? Math.round((Date.now() - due) / 60000) : 0) : Number(t.delay_minutes || 0);
  return `<div style="font-size:0.74rem;color:var(--muted);margin-top:4px;" class="num">Planned ${fmsEsc(fmtDT(t.due_at))}</div>`
    + (t.completed_at ? `<div style="font-size:0.74rem;color:var(--muted);" class="num">Actual ${fmsEsc(fmtDT(t.completed_at))}</div>` : '')
    + (delay > 0 ? `<div style="font-size:0.74rem;color:var(--red);font-weight:600;">${fmsEsc(fmtDelay(delay))}</div>` : '');
}

async function loadDashboard() {
  const uEl = document.getElementById('dashUserFilter');
  const userId = uEl ? uEl.value : window.FMS_CTX.userId;
  const status = document.getElementById('dashStatusFilter').value;
  try {
    const res = await fmsApi(`api/tasks.php?action=dashboard&user_id=${encodeURIComponent(userId)}&status=${encodeURIComponent(status)}`);
    const { kpis, tasks } = res.data;
    DASH_TASKS = tasks || [];
    document.getElementById('kActive').textContent = kpis.active_runs;
    document.getElementById('kPending').textContent = kpis.pending_tasks;
    document.getElementById('kDone').textContent = kpis.completed_today;
    document.getElementById('kOver').textContent = kpis.overdue_tasks;

    const tb = document.getElementById('taskTableBody');
    if (!DASH_TASKS.length) {
      tb.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:34px;">No tasks match the current filter. Start a new flow to begin tracking.</td></tr>';
      return;
    }
    tb.innerHTML = DASH_TASKS.map(t => {
      const subBadge = t.is_subflow == 1
        ? `<span class="pill pill-purple" style="margin-top:4px;">Sub-Flow · ${fmsEsc(t.flow_code)}</span>`
        : `<span class="pill pill-gray" style="margin-top:4px;">${fmsEsc(t.flow_code)}</span>`;
      // Doer marks the step "Done" (coaching FMS term); finished rows only need Trace (it was shown twice)
      const actionBtn = (t.status === 'pending' || t.status === 'in_progress')
        ? `<button class="btn btn-primary btn-sm" onclick="openStepModal(${Number(t.id)})"><?= fms_icon('check', 13) ?> Done</button>`
        : '';
      return `<tr>
        <td class="num"><strong>${fmsEsc(t.run_code)}</strong><div style="font-size:0.74rem;color:var(--muted);">${fmsEsc(t.run_status)}</div></td>
        <td><div style="font-weight:600;">${fmsEsc(t.flow_name)}</div>${subBadge}</td>
        <td><div style="font-weight:600;">${fmsEsc(t.task_title)}</div><div style="font-size:0.78rem;color:var(--muted);">${fmsEsc(t.department)}</div></td>
        <td style="max-width:240px;">${fmsEsc(t.input_summary)}</td>
        <td>
          <div style="display:flex;align-items:center;gap:9px;">
            <img class="fms-avatar" src="${fmsEsc(t.avatar_url)}" alt="${fmsEsc(t.assignee_name)}">
            <div><div style="font-weight:600;font-size:0.86rem;">${fmsEsc(t.assignee_name)}</div><div style="font-size:0.74rem;color:var(--muted);">${fmsEsc(t.assignee_code)}</div></div>
          </div>
        </td>
        <td>${statusPill(t.status)}${planCell(t)}</td>
        <td style="text-align:right;white-space:nowrap;">
          <button class="btn btn-soft btn-sm" onclick="openTraceModal(${t.run_id})" style="margin-right:4px;">Trace</button>
          ${actionBtn}
        </td>
      </tr>`;
    }).join('');
  } catch (e) {
    fmsToast(e.message);
  }
}

function renderLaunchFields() {
  const sel = document.getElementById('launchFlowSelect');
  const opt = sel.options[sel.selectedIndex];
  const schema = JSON.parse((opt && opt.dataset.schema) || '[]');
  const wrap = document.getElementById('launchFields');
  if (!schema.length) {
    wrap.innerHTML = `<div class="field"><label>Main Input Summary</label><input class="input" name="summary" placeholder="e.g. Purchase Order for 200 units" required></div>`;
    return;
  }
  wrap.innerHTML = schema.map(f => `<div class="field"><label>${fmsEsc(f.label || f.name)}</label><input class="input" type="${f.type === 'number' ? 'number' : 'text'}" name="field_${fmsEsc(f.name)}" required></div>`).join('');
}

function openLaunchModal() {
  renderLaunchFields();
  openModal('launchModal');
}

document.getElementById('launchForm').addEventListener('submit', async function(e) {
  e.preventDefault();
  const flowId = Number(document.getElementById('launchFlowSelect').value);
  const input = {};
  this.querySelectorAll('input').forEach(inp => {
    input[inp.name.replace(/^field_/, '')] = inp.value;
  });
  try {
    await fmsApi('api/runs.php?action=start', { method: 'POST', body: JSON.stringify({ flow_id: flowId, input }) });
    closeModal('launchModal');
    fmsToast('Flow run started and first task assigned');
    loadDashboard();
  } catch (err) {
    fmsToast(err.message);
  }
});

function openStepModal(taskId) {
  const t = DASH_TASKS.find(x => Number(x.id) === Number(taskId));
  if (!t) return;
  document.getElementById('stepTaskId').value = t.id;
  document.getElementById('stepModalTitle').textContent = `${t.task_title} (${t.run_code})`;
  const preview = Object.entries(t.step_input || {}).map(([k,v]) => `<strong>${fmsEsc(k)}:</strong> ${fmsEsc(v)}`).join(' &middot; ') || fmsEsc(t.input_summary);
  document.getElementById('stepInputPreview').innerHTML = `<div style="font-size:0.75rem;color:var(--muted);margin-bottom:4px;font-weight:600;text-transform:uppercase;">Incoming Payload</div><div>${preview}</div>`
    + (t.how_text ? `<div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--line);"><div style="font-size:0.75rem;color:var(--muted);font-weight:600;text-transform:uppercase;">How to do this step</div><div style="white-space:pre-line;">${fmsEsc(t.how_text)}</div></div>` : '')
    + (t.due_at ? `<div style="margin-top:8px;font-size:0.8rem;color:var(--muted);">Planned: <strong>${fmsEsc(fmtDT(t.due_at))}</strong></div>` : '');

  const fields = (t.form_fields && t.form_fields.length) ? t.form_fields : [{ name: 'remarks', label: 'Completion Notes', type: 'text' }];
  document.getElementById('stepFields').innerHTML = fields.map(f => {
    if (f.type === 'select' && Array.isArray(f.options)) {
      return `<div class="field"><label>${fmsEsc(f.label || f.name)}</label><select class="select" name="out_${fmsEsc(f.name)}">${f.options.map(o => `<option value="${fmsEsc(o)}">${fmsEsc(o)}</option>`).join('')}</select></div>`;
    }
    return `<div class="field"><label>${fmsEsc(f.label || f.name)}</label><input class="input" type="${f.type === 'number' ? 'number' : 'text'}" name="out_${fmsEsc(f.name)}" required></div>`;
  }).join('');

  const bWrap = document.getElementById('stepBranchWrap');
  const bSel = document.getElementById('stepBranchSelect');
  if (t.branches && typeof t.branches === 'object') {
    bWrap.style.display = 'flex';
    bSel.innerHTML = Object.entries(t.branches).map(([k, lbl]) => `<option value="${fmsEsc(k)}">${fmsEsc(lbl)} (${fmsEsc(k)})</option>`).join('');
  } else {
    bWrap.style.display = 'none';
    bSel.innerHTML = '<option value="default">default</option>';
  }
  openModal('stepModal');
}

document.getElementById('stepForm').addEventListener('submit', async function(e) {
  e.preventDefault();
  const taskId = Number(document.getElementById('stepTaskId').value);
  const branch = document.getElementById('stepBranchSelect').value || 'default';
  const output = {};
  this.querySelectorAll('[name^="out_"]').forEach(el => {
    output[el.name.replace(/^out_/, '')] = el.value;
  });
  try {
    await fmsApi('api/tasks.php?action=complete', { method: 'POST', body: JSON.stringify({ task_id: taskId, branch, output }) });
    closeModal('stepModal');
    fmsToast('Marked as done. The next step has been assigned.');
    loadDashboard();
  } catch (err) {
    fmsToast(err.message);
  }
});

async function openTraceModal(runId) {
  try {
    const res = await fmsApi(`api/runs.php?action=trace&id=${runId}`);
    const { run, family_runs, timeline } = res.data;
    document.getElementById('traceTitle').textContent = `Input to Output Trace — ${run.run_code} (${run.flow_code})`;
    const runsHtml = family_runs.map(r => `
      <div style="padding:12px 14px;border:1px solid var(--line);border-radius:14px;margin-bottom:10px;background:${r.is_subflow == 1 ? 'var(--purple-soft)' : 'var(--surface-alt)'};">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
          <strong>${fmsEsc(r.run_code)} · ${fmsEsc(r.flow_code)} (${fmsEsc(r.flow_name)})</strong>
          ${statusPill(r.status)}
        </div>
        <div style="font-size:0.84rem;color:var(--ink-2);margin-top:6px;"><strong>Input:</strong> ${fmsEsc(r.input_summary)}</div>
        ${r.output_summary ? `<div style="font-size:0.84rem;color:#1B873A;margin-top:3px;"><strong>Output:</strong> ${fmsEsc(r.output_summary)}</div>` : ''}
      </div>
    `).join('');

    const stepsHtml = timeline.map(s => `
      <div style="display:flex;gap:12px;padding:12px 0;border-bottom:1px solid var(--line);">
        <img class="fms-avatar" src="${fmsEsc(s.avatar_url)}" alt="${fmsEsc(s.assignee_name)}">
        <div style="flex:1;">
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <strong>${fmsEsc(s.task_title)}</strong>
            ${statusPill(s.status)}
          </div>
          <div style="font-size:0.8rem;color:var(--muted);">${fmsEsc(s.assignee_name)} · ${fmsEsc(s.department)} · ${fmsEsc(s.flow_code)}</div>
          ${Object.keys(s.step_output || {}).length ? `<div style="font-size:0.82rem;margin-top:4px;color:var(--ink-2);">Output: ${Object.entries(s.step_output).map(([k,v]) => `${fmsEsc(k)}=${fmsEsc(v)}`).join(', ')}</div>` : ''}
        </div>
      </div>
    `).join('');

    document.getElementById('traceBody').innerHTML = `${runsHtml}<h4 style="margin:16px 0 8px;">Step Execution Lineage</h4>${stepsHtml || '<p style="color:var(--muted);">No step records yet.</p>'}`;
    openModal('traceModal');
  } catch (err) {
    fmsToast(err.message);
  }
}

loadDashboard();
</script>
