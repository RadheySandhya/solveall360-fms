<?php
if (!isset($user)) { http_response_code(403); exit('Direct access forbidden'); }
?>
<div class="fms-head">
  <div>
    <h1 class="fms-title">FMS Tracker</h1>
    <p class="fms-sub">Every run of a flow, step by step: who did it, planned time, actual time and delay.</p>
  </div>
  <div class="trk-switch" role="tablist">
    <button type="button" class="btn btn-sm btn-primary" id="trkSheetBtn" role="tab">FMS Sheet</button>
    <button type="button" class="btn btn-sm btn-soft" id="trkRunsBtn" role="tab">All Runs</button>
  </div>
</div>

<section class="card" id="trkSheet">
  <div class="trk-bar">
    <label for="sheetFlow" class="trk-lbl">Flow</label>
    <select id="sheetFlow" class="select trk-flow"></select>
    <span class="trk-legend"><i class="lg lg-ok"></i>On time <i class="lg lg-late"></i>Late <i class="lg lg-open"></i>Open <i class="lg lg-over"></i>Open &amp; overdue</span>
  </div>
  <div class="table-wrap sheet-wrap">
    <table class="fms-table sheet-table" id="sheetTable"><tbody><tr><td style="padding:28px;color:var(--muted);">Loading…</td></tr></tbody></table>
  </div>
</section>

<section class="card" id="trkRuns" hidden>
  <div class="table-wrap">
    <table class="fms-table">
      <thead>
        <tr>
          <th>Run ID</th>
          <th>Flow / Sub-Flow ID</th>
          <th>Main Input Summary</th>
          <th>Tracked Output</th>
          <th>Status</th>
          <th>Started</th>
          <th style="text-align:right;">Lineage</th>
        </tr>
      </thead>
      <tbody id="runsTableBody">
        <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:32px;">Loading runs...</td></tr>
      </tbody>
    </table>
  </div>
</section>

<div id="trackerModal" class="modal-backdrop">
  <div class="modal-panel" style="max-width:820px;">
    <div class="modal-head">
      <h3 id="trackerTitle">Execution Lineage</h3>
      <button type="button" class="btn btn-soft btn-sm" onclick="document.getElementById('trackerModal').classList.remove('open')">Close</button>
    </div>
    <div id="trackerBody"></div>
  </div>
</div>

<script>
const fmtDT = s => { if (!s) return ''; const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? s : d.toLocaleString('en-IN', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }); };
const fmtDelay = m => { m = Number(m) || 0; if (m <= 0) return 'On time'; const d = Math.floor(m / 1440), h = Math.floor((m % 1440) / 60), mm = m % 60; return (d ? d + 'd ' : '') + (h ? h + 'h ' : '') + (!d && !h ? mm + 'm ' : '') + 'late'; };

async function loadSheet(flowId) {
  try {
    const res = await fmsApi('api/runs.php?action=sheet' + (flowId ? '&flow_id=' + encodeURIComponent(flowId) : ''));
    const { flows, flow, steps, rows } = res.data;
    const sel = document.getElementById('sheetFlow');
    sel.innerHTML = flows.map(f => `<option value="${Number(f.id)}" ${flow && Number(flow.id) === Number(f.id) ? 'selected' : ''}>${fmsEsc(f.flow_code)} · ${fmsEsc(f.name)}${f.is_subflow == 1 ? ' (sub-flow)' : ''}</option>`).join('');
    const tbl = document.getElementById('sheetTable');
    if (!flow) { tbl.innerHTML = '<tbody><tr><td style="padding:28px;color:var(--muted);">No flows yet. Build one on the Flow Canvas.</td></tr></tbody>'; return; }
    const head = `<thead><tr><th class="sheet-sticky">Run / Input</th>${steps.map(s => `<th><div class="sh-step">${fmsEsc(s.title)}</div>
      <div class="sh-sub">${fmsEsc(s.department)} · TAT ${Number(s.sla_hours) || 0}${s.tat_unit === 'days' ? 'd' : 'h'}</div>${s.how_text ? `<div class="sh-how" title="${fmsEsc(s.how_text)}">How: ${fmsEsc(s.how_text)}</div>` : ''}</th>`).join('')}</tr></thead>`;
    const body = rows.length ? rows.map(r => `<tr>
        <td class="sheet-sticky"><button type="button" class="sh-run" onclick="viewRunTrace(${Number(r.id)})">${fmsEsc(r.run_code)}</button>
          <div class="sh-sub">${fmsEsc(r.input_summary)}</div><span class="pill ${r.status === 'completed' ? 'pill-green' : (r.status === 'rejected' ? 'pill-red' : 'pill-blue')}">${fmsEsc(r.status)}</span></td>
        ${steps.map(s => { const c = (r.cells || {})[s.node_uid];
          if (!c) return '<td class="sh-cell sh-none">—</td>';
          const cls = c.open ? (c.late ? 'sh-over' : 'sh-open') : (c.late ? 'sh-late' : 'sh-ok');
          return `<td class="sh-cell ${cls}"><div class="sh-doer">${fmsEsc(c.doer)}</div>
            <div><span class="sh-k">Planned</span> ${fmsEsc(fmtDT(c.planned))}</div>
            <div><span class="sh-k">Actual</span> ${c.actual ? fmsEsc(fmtDT(c.actual)) : '<em>pending</em>'}</div>
            <div class="sh-delay">${c.late ? fmsEsc(fmtDelay(c.delay_min)) : (c.open ? 'On track' : 'On time')}</div></td>`; }).join('')}
      </tr>`).join('') : `<tr><td class="sheet-sticky" style="color:var(--muted);">No runs of this flow yet.</td>${steps.map(() => '<td></td>').join('')}</tr>`;
    tbl.innerHTML = head + '<tbody>' + body + '</tbody>';
  } catch (e) { fmsToast(e.message); }
}

async function loadRuns() {
  const res = await fmsApi('api/runs.php?action=list');
  const runs = res.data.runs || [];
  const tb = document.getElementById('runsTableBody');
  if (!runs.length) {
    tb.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:32px;">No flow runs yet.</td></tr>';
    return;
  }
  tb.innerHTML = runs.map(r => `<tr>
    <td class="num"><strong>${fmsEsc(r.run_code)}</strong>${r.parent_run_id ? '<div style="font-size:0.74rem;color:var(--purple);">Child Sub-Flow</div>' : ''}</td>
    <td><div>${fmsEsc(r.flow_name)}</div><span class="pill ${r.is_subflow == 1 ? 'pill-purple' : 'pill-gray'}">${fmsEsc(r.flow_code)}</span></td>
    <td style="max-width:250px;">${fmsEsc(r.input_summary)}</td>
    <td style="max-width:250px;">${r.output_summary ? fmsEsc(r.output_summary) : '<span style="color:var(--muted);">Awaiting completion</span>'}</td>
    <td><span class="pill ${r.status === 'completed' ? 'pill-green' : (r.status === 'rejected' ? 'pill-red' : 'pill-blue')}">${fmsEsc(r.status)}</span></td>
    <td class="num" style="font-size:0.82rem;color:var(--muted);">${fmsEsc((r.started_at || '').slice(0,16))}</td>
    <td style="text-align:right;"><button class="btn btn-soft btn-sm" onclick="viewRunTrace(${Number(r.id)})">View Trace</button></td>
  </tr>`).join('');
}

async function viewRunTrace(id) {
  const res = await fmsApi(`api/runs.php?action=trace&id=${Number(id)}`);
  const { run, family_runs, timeline } = res.data;
  document.getElementById('trackerTitle').textContent = `Lineage — ${run.run_code} (${run.flow_code})`;
  const fHtml = family_runs.map(fr => `<div style="padding:10px 14px;border:1px solid var(--line);border-radius:12px;margin-bottom:8px;background:var(--surface-alt);">
    <strong>${fmsEsc(fr.run_code)}</strong> (${fmsEsc(fr.flow_code)}) &mdash; <span>${fmsEsc(fr.status)}</span>
    <div style="font-size:0.84rem;margin-top:4px;">Input: ${fmsEsc(fr.input_summary)}</div>
    ${fr.output_summary ? `<div style="font-size:0.84rem;color:#1B873A;">Output: ${fmsEsc(fr.output_summary)}</div>` : ''}
  </div>`).join('');
  const now = Date.now();
  const tHtml = timeline.filter(s => s.status !== 'skipped').map(s => {
    const due = s.due_at ? new Date(String(s.due_at).replace(' ', 'T')).getTime() : 0;
    const open = !['completed', 'returned'].includes(s.status);
    const delay = open ? (due && now > due ? Math.round((now - due) / 60000) : 0) : Number(s.delay_minutes || 0);
    return `<div class="trk-step">
      <img class="fms-avatar" src="${fmsEsc(s.avatar_url)}" alt="">
      <div style="flex:1;min-width:0;"><strong>${fmsEsc(s.task_title)}</strong>
        <div style="font-size:0.8rem;color:var(--muted);">${fmsEsc(s.assignee_name)} · ${fmsEsc(s.department)}</div>
        ${s.how_text ? `<div class="sh-how">How: ${fmsEsc(s.how_text)}</div>` : ''}
        <div class="trk-times"><span>Planned <b>${fmsEsc(fmtDT(s.due_at) || '—')}</b></span><span>Actual <b>${s.completed_at ? fmsEsc(fmtDT(s.completed_at)) : 'pending'}</b></span>
          <span class="${delay > 0 ? 'trk-late' : 'trk-ok'}">${delay > 0 ? fmsEsc(fmtDelay(delay)) : (open ? 'On track' : 'On time')}</span></div>
      </div>
      <span class="pill ${s.status === 'completed' ? 'pill-green' : (s.status === 'returned' ? 'pill-red' : 'pill-blue')}">${fmsEsc(s.status)}</span>
    </div>`; }).join('');
  document.getElementById('trackerBody').innerHTML = fHtml + '<h4 style="margin:14px 0 8px;">Steps: planned vs actual</h4>' + (tHtml || '<p style="color:var(--muted);">No steps yet.</p>');
  document.getElementById('trackerModal').classList.add('open');
}

function showTrk(which) {
  document.getElementById('trkSheet').hidden = which !== 'sheet';
  document.getElementById('trkRuns').hidden = which !== 'runs';
  document.getElementById('trkSheetBtn').className = 'btn btn-sm ' + (which === 'sheet' ? 'btn-primary' : 'btn-soft');
  document.getElementById('trkRunsBtn').className = 'btn btn-sm ' + (which === 'runs' ? 'btn-primary' : 'btn-soft');
  if (which === 'runs') loadRuns();
}
document.getElementById('trkSheetBtn').addEventListener('click', () => showTrk('sheet'));
document.getElementById('trkRunsBtn').addEventListener('click', () => showTrk('runs'));
document.getElementById('sheetFlow').addEventListener('change', e => loadSheet(e.target.value));
document.addEventListener('DOMContentLoaded', () => loadSheet(0));
</script>
