/* SolveAll360 FMS — Interactive Apple-Style Visual Flow & Sub-Flow Canvas */
window.CanvasApp = (() => {
  let flows = [];
  let users = [];
  let currentFlow = null;
  let nodes = [];
  let edges = [];
  let selectedUid = null;
  let pendingEdge = null; // { srcUid, port }
  let dragState = null;
  // Canvas view: pan offset (px on screen) and zoom. Saved with the blueprint as canvas.zoom / panX / panY.
  const view = { zoom: 1, x: 0, y: 0 };
  const ZMIN = 0.2, ZMAX = 2.5, NODE_W = 236, NODE_H = 112;
  let panState = null;              // dragging empty space
  const touches = new Map();        // active pointers, for two-finger pinch zoom
  let pinch = null;

  async function init() {
    const [fRes, uRes] = await Promise.all([
      fmsApi('api/flows.php?action=list'),
      fmsApi('api/users.php?action=list')
    ]);
    flows = fRes.data.flows || [];
    users = uRes.data.users || [];
    renderFlowList();
    renderSubflowDropdown();
    if (flows.length) {
      await loadFlow(flows[0].id);
    } else {
      newFlow(0);
    }
    bindStageEvents();
  }

  function renderFlowList() {
    const wrap = document.getElementById('flowListWrap');
    wrap.innerHTML = flows.map(f => {
      const active = currentFlow && Number(currentFlow.id) === Number(f.id);
      const badge = f.is_subflow == 1 ? '<span class="pill pill-purple" style="padding:2px 7px;font-size:0.68rem;">SUB</span>' : '';
      return `<button type="button" class="btn ${active ? 'btn-primary' : 'btn-soft'} btn-sm" style="justify-content:space-between;width:100%;" onclick="CanvasApp.loadFlow(${f.id})">
        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${fmsEsc(f.flow_code)} · ${fmsEsc(f.name)}</span>
        ${badge}
      </button>`;
    }).join('');
  }

  function renderSubflowDropdown() {
    const sel = document.getElementById('nSubCode');
    const subs = flows.filter(f => f.is_subflow == 1);
    sel.innerHTML = '<option value="">-- Choose Sub-Flow ID --</option>' +
      subs.map(s => `<option value="${fmsEsc(s.flow_code)}">${fmsEsc(s.flow_code)} — ${fmsEsc(s.name)}</option>`).join('');
  }

  async function loadFlow(id) {
    const res = await fmsApi(`api/flows.php?action=get&id=${id}`);
    currentFlow = res.data.flow;
    nodes = (currentFlow.canvas && currentFlow.canvas.nodes) ? currentFlow.canvas.nodes : [];
    edges = (currentFlow.canvas && currentFlow.canvas.edges) ? currentFlow.canvas.edges : [];
    selectedUid = null;
    pendingEdge = null;
    syncFlowForm();
    renderFlowList();
    renderCanvas();
    renderInspector();
    // restore the saved view, or fit everything on screen the first time
    const cv = currentFlow.canvas || {};
    const smallScreen = window.matchMedia('(max-width: 680px)').matches;   // a desktop-saved view doesn't fit a phone
    if (!smallScreen && Number(cv.zoom) > 0 && (cv.panX !== undefined || cv.panY !== undefined)) {
      setView(Number(cv.zoom), Number(cv.panX) || 0, Number(cv.panY) || 0);
    } else {
      fitView();
    }
  }

  // ---------------------------------------------------------------- pan & zoom
  function applyView() {
    const stage = document.getElementById('canvasStage');
    if (stage) stage.style.transform = `translate(${view.x}px, ${view.y}px) scale(${view.zoom})`;
    const zv = document.getElementById('cvZoomVal');
    if (zv) zv.textContent = Math.round(view.zoom * 100) + '%';
  }
  function setView(zoom, x, y) {
    view.zoom = Math.min(ZMAX, Math.max(ZMIN, zoom || 1));
    view.x = Number.isFinite(x) ? x : 0;
    view.y = Number.isFinite(y) ? y : 0;
    applyView();
  }
  /** Zoom by `factor`, keeping the canvas point under screen position (cx, cy) in place. */
  function zoomAt(factor, cx, cy) {
    const vp = document.getElementById('canvasViewport').getBoundingClientRect();
    const px = (cx ?? vp.left + vp.width / 2) - vp.left, py = (cy ?? vp.top + vp.height / 2) - vp.top;
    const nz = Math.min(ZMAX, Math.max(ZMIN, view.zoom * factor));
    const k = nz / view.zoom;
    setView(nz, px - (px - view.x) * k, py - (py - view.y) * k);
  }
  /** Show every step, centred, never larger than 100%. */
  function fitView() {
    const vp = document.getElementById('canvasViewport');
    if (!vp) return;
    if (!nodes.length) { setView(1, 40, 40); return; }
    const xs = nodes.map(n => Number(n.x) || 0), ys = nodes.map(n => Number(n.y) || 0);
    const minX = Math.min(...xs), minY = Math.min(...ys);
    const maxX = Math.max(...xs) + NODE_W, maxY = Math.max(...ys) + NODE_H;
    const pad = 60, w = vp.clientWidth || 800, h = vp.clientHeight || 600;
    const z = Math.min(1, Math.max(ZMIN, Math.min((w - pad * 2) / (maxX - minX), (h - pad * 2) / (maxY - minY))));
    setView(z, (w - (maxX - minX) * z) / 2 - minX * z, (h - (maxY - minY) * z) / 2 - minY * z);
  }

  function newFlow(isSub) {
    currentFlow = { id: 0, is_subflow: isSub, execution_rule: { condition: isSub ? 'on_parent_trigger' : 'manual' } };
    const code = (isSub ? 'FMS-SUB-' : 'FMS-MAIN-') + Math.floor(100 + Math.random() * 899);
    document.getElementById('fCode').value = code;
    document.getElementById('fName').value = isSub ? 'New Sub-Flow' : 'New Process FMS';
    document.getElementById('fCat').value = 'Operations';
    document.getElementById('fIsSub').value = String(isSub);
    document.getElementById('fRule').value = isSub ? 'on_parent_branch' : 'manual';
    nodes = [
      { uid: 'n_' + Date.now(), type: 'input', title: 'Main Input', order: 1, dept: 'Operations', users: users[0] ? [users[0].id] : [], sub: '', sla: 2, x: 80, y: 160, fields: [{ name: 'reference', label: 'Reference / Request', type: 'text' }] }
    ];
    edges = [];
    selectedUid = nodes[0].uid;
    renderFlowList();
    renderCanvas();
    renderInspector();
    setView(1, 40, 40);
  }

  function syncFlowForm() {
    document.getElementById('fCode').value = currentFlow.flow_code || '';
    document.getElementById('fName').value = currentFlow.name || '';
    document.getElementById('fCat').value = currentFlow.category || 'Operations';
    document.getElementById('fIsSub').value = String(currentFlow.is_subflow || 0);
    document.getElementById('fRule').value = (currentFlow.execution_rule && currentFlow.execution_rule.condition) || 'manual';
  }

  function addNode(type) {
    const uid = 'n_' + Date.now().toString(36) + Math.floor(Math.random() * 99);
    const titles = {
      input: 'Main Input Trigger',
      step: 'New Department Step',
      decision: 'Quality / Approval Gate',
      subflow: 'Trigger Sub-Flow',
      output: 'Final Output Outcome'
    };
    const node = {
      uid, type,
      title: titles[type] || 'Step',
      order: nodes.length + 1,
      dept: type === 'subflow' ? 'Rejection' : 'Operations',
      users: users[0] ? [users[0].id] : [],
      sub: '',
      sla: 12,
      x: 120 + (nodes.length % 4) * 260,
      y: 90 + Math.floor(nodes.length / 4) * 160,
      fields: [],
      branches: type === 'decision' ? { approved: 'Goods Received Correctly', rejected: 'Defective / Reject' } : null
    };
    nodes.push(node);
    selectedUid = uid;
    renderCanvas();
    renderInspector();
  }

  function renderCanvas() {
    const wrap = document.getElementById('canvasNodes');
    const pillByType = {
      input: ['pill-blue', 'INPUT'],
      step: ['pill-gray', 'STEP'],
      decision: ['pill-orange', 'DECISION'],
      subflow: ['pill-purple', 'SUB-FLOW'],
      output: ['pill-green', 'OUTPUT']
    };

    wrap.innerHTML = nodes.map(n => {
      const [cls, tag] = pillByType[n.type] || ['pill-gray', 'STEP'];
      const avatars = (n.users || []).map(uid => {
        const u = users.find(x => Number(x.id) === Number(uid));
        return u ? `<img class="fms-avatar" src="${fmsEsc(u.avatar_url)}" title="${fmsEsc(u.name)}" alt="${fmsEsc(u.name)}">` : '';
      }).join('');

      let ports = `<span class="c-port" data-src="${fmsEsc(n.uid)}" data-port="default" title="Connect next step"></span>`;
      if (n.type === 'decision') {
        ports = `<span class="c-port approve" data-src="${fmsEsc(n.uid)}" data-port="approved" title="Approved branch"></span>`
              + `<span class="c-port reject" data-src="${fmsEsc(n.uid)}" data-port="rejected" title="Rejected / Sub-Flow branch" style="margin-left:6px;"></span>`;
      } else if (n.type === 'output') {
        ports = '';
      }

      const subInfo = (n.type === 'subflow' && n.sub) ? `<div style="font-size:0.74rem;color:var(--purple);font-weight:600;margin-top:4px;">ID: ${fmsEsc(n.sub)}</div>` : '';
      // numbers only: x/y/sla come from saved canvas JSON and were inserted unescaped (script injection by a manager)
      return `<div class="c-node ${selectedUid === n.uid ? 'selected' : ''}" data-uid="${fmsEsc(n.uid)}" style="left:${Number(n.x) || 0}px;top:${Number(n.y) || 0}px;">
        <div class="c-node-head">
          <span class="pill ${cls}" style="font-size:0.68rem;padding:2px 8px;">${tag}</span>
          <div>${ports}</div>
        </div>
        <div class="c-node-title">${fmsEsc(n.title)}</div>
        ${subInfo}
        <div class="c-node-meta">
          <span>${fmsEsc(n.dept || 'Operations')} · TAT ${Number(n.sla) || 12}${n.tatUnit === 'days' ? 'd' : 'h'}</span>
          <div class="fms-avatar-stack">${avatars}</div>
        </div>
      </div>`;
    }).join('');

    renderEdges();
  }

  function renderEdges() {
    const svg = document.getElementById('canvasSvg');
    svg.innerHTML = edges.map((ed, idx) => {
      const src = nodes.find(n => n.uid === ed.src);
      const tgt = nodes.find(n => n.uid === ed.tgt);
      if (!src || !tgt) return '';
      const x1 = (Number(src.x) || 0) + 236, y1 = (Number(src.y) || 0) + 42 + (ed.port === 'rejected' ? 14 : 0);
      const x2 = Number(tgt.x) || 0, y2 = (Number(tgt.y) || 0) + 42;
      const dx = Math.max(50, Math.abs(x2 - x1) * 0.45);
      const stroke = ed.port === 'rejected' ? '#FF3B30' : (ed.port === 'approved' ? '#34C759' : '#007AFF');
      const midX = (x1 + x2) / 2, midY = (y1 + y2) / 2 - 8;
      return `<g>
        <path d="M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}" fill="none" stroke="${stroke}" stroke-width="2.4" stroke-linecap="round"/>
        ${ed.label ? `<text x="${midX}" y="${midY}" text-anchor="middle" fill="${stroke}" font-size="11" font-weight="600">${fmsEsc(ed.label)}</text>` : ''}
      </g>`;
    }).join('');
  }

  function renderInspector() {
    const empty = document.getElementById('nodeInspectorEmpty');
    const panel = document.getElementById('nodeInspector');
    const n = nodes.find(x => x.uid === selectedUid);
    if (!n) {
      empty.style.display = 'block';
      panel.style.display = 'none';
      return;
    }
    empty.style.display = 'none';
    panel.style.display = 'block';
    document.getElementById('nTitle').value = n.title || '';
    document.getElementById('nDept').value = n.dept || '';
    document.getElementById('nSla').value = n.sla || 12;
    document.getElementById('nTatUnit').value = n.tatUnit === 'days' ? 'days' : 'hours';
    document.getElementById('nHow').value = n.how || '';

    const subWrap = document.getElementById('nSubWrap');
    subWrap.style.display = n.type === 'subflow' ? 'flex' : 'none';
    if (n.type === 'subflow') {
      renderSubflowDropdown();
      document.getElementById('nSubCode').value = n.sub || '';
    }

    const picker = document.getElementById('nUserPicker');
    picker.innerHTML = users.map(u => {
      const checked = (n.users || []).map(Number).includes(Number(u.id));
      return `<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:0.84rem;">
        <input type="checkbox" class="js-user-toggle" ${checked ? 'checked' : ''} data-uid="${fmsEsc(n.uid)}" data-user="${Number(u.id) || 0}">
        <img class="fms-avatar" style="width:24px;height:24px;" src="${fmsEsc(u.avatar_url)}" alt="">
        <span>${fmsEsc(u.name)} <small style="color:var(--muted);">(${fmsEsc(u.department)})</small></span>
      </label>`;
    }).join('');
    // event listener instead of an inline onchange="...('uid')": HTML-escaping does not protect a JS string in an attribute
    picker.querySelectorAll('.js-user-toggle').forEach(cb => cb.addEventListener('change', () => {
      CanvasApp.toggleUser(cb.dataset.uid, Number(cb.dataset.user), cb.checked);
    }));
  }

  function bindStageEvents() {
    const vp = document.getElementById('canvasViewport');
    const isUi = t => t.closest('.canvas-tools, .canvas-pane-toggles');

    // Pointer events = mouse, pen and touch with one code path
    vp.addEventListener('pointerdown', e => {
      if (isUi(e.target) || (e.pointerType === 'mouse' && e.button !== 0 && e.button !== 1)) return;
      touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (touches.size === 2) {                      // second finger: switch to pinch zoom
        const [a, b] = [...touches.values()];
        pinch = { dist: Math.hypot(a.x - b.x, a.y - b.y), zoom: view.zoom };
        dragState = null; panState = null;
        return;
      }
      const port = e.target.closest('.c-port');
      if (port) {
        pendingEdge = { src: port.dataset.src, port: port.dataset.port };
        fmsToast(`Click destination card to wire "${pendingEdge.port}" branch (Esc to cancel)`);
        return;
      }
      const card = e.target.closest('.c-node');
      if (card && e.button !== 1) {
        const uid = card.dataset.uid;
        if (pendingEdge && pendingEdge.src !== uid) {
          edges = edges.filter(x => !(x.src === pendingEdge.src && x.port === pendingEdge.port));
          const lbl = pendingEdge.port === 'approved' ? 'Goods OK' : (pendingEdge.port === 'rejected' ? 'Rejected' : 'Next');
          edges.push({ src: pendingEdge.src, port: pendingEdge.port, tgt: uid, label: lbl });
          pendingEdge = null;
          renderCanvas();
          return;
        }
        selectedUid = uid;
        const n = nodes.find(x => x.uid === uid);
        dragState = { uid, startX: e.clientX, startY: e.clientY, origX: Number(n.x) || 0, origY: Number(n.y) || 0 };
        renderCanvas();
        renderInspector();
      } else {
        // empty space (or middle mouse button anywhere): move the whole canvas
        panState = { startX: e.clientX, startY: e.clientY, origX: view.x, origY: view.y };
        vp.classList.add('panning');
      }
      try { vp.setPointerCapture(e.pointerId); } catch (_) {}
      e.preventDefault();
    });

    vp.addEventListener('pointermove', e => {
      if (touches.has(e.pointerId)) touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (pinch && touches.size >= 2) {
        const [a, b] = [...touches.values()];
        const d = Math.hypot(a.x - b.x, a.y - b.y);
        if (pinch.dist > 0) zoomAt((pinch.zoom * d / pinch.dist) / view.zoom, (a.x + b.x) / 2, (a.y + b.y) / 2);
        return;
      }
      if (dragState) {
        const n = nodes.find(x => x.uid === dragState.uid);
        if (!n) return;
        // screen movement / zoom = canvas movement
        n.x = Math.round(dragState.origX + (e.clientX - dragState.startX) / view.zoom);
        n.y = Math.round(dragState.origY + (e.clientY - dragState.startY) / view.zoom);
        const el = document.querySelector(`.c-node[data-uid="${CSS.escape(n.uid)}"]`);
        if (el) { el.style.left = n.x + 'px'; el.style.top = n.y + 'px'; }
        renderEdges();
      } else if (panState) {
        setView(view.zoom, panState.origX + (e.clientX - panState.startX), panState.origY + (e.clientY - panState.startY));
      }
    });

    const endPointer = e => {
      touches.delete(e.pointerId);
      if (touches.size < 2) pinch = null;
      if (touches.size === 0) { dragState = null; panState = null; vp.classList.remove('panning'); }
    };
    vp.addEventListener('pointerup', endPointer);
    vp.addEventListener('pointercancel', endPointer);

    // Wheel / touchpad pinch (ctrl+wheel) = zoom towards the cursor
    vp.addEventListener('wheel', e => {
      e.preventDefault();
      const step = e.deltaMode === 1 ? e.deltaY * 33 : e.deltaY;   // lines -> pixels
      zoomAt(Math.exp(-step * (e.ctrlKey ? 0.01 : 0.0015)), e.clientX, e.clientY);
    }, { passive: false });

    document.getElementById('cvZoomIn').addEventListener('click', () => zoomAt(1.2));
    document.getElementById('cvZoomOut').addEventListener('click', () => zoomAt(1 / 1.2));
    document.getElementById('cvFit').addEventListener('click', fitView);
    document.getElementById('cvReset').addEventListener('click', () => zoomAt(1 / view.zoom));
    document.getElementById('cvFull').addEventListener('click', () => {
      const shell = document.querySelector('.canvas-shell');
      if (document.fullscreenElement) document.exitFullscreen(); else if (shell.requestFullscreen) shell.requestFullscreen();
    });
    document.addEventListener('fullscreenchange', () => setTimeout(fitView, 120));

    // Side panels: hide for a bigger canvas; remembered per browser
    const shell = document.querySelector('.canvas-shell');
    const savedPanes = (() => { try { return JSON.parse(localStorage.getItem('fmsCanvasPanes') || '{}'); } catch (_) { return {}; } })();
    if (savedPanes.left) shell.classList.add('hide-left');
    if (savedPanes.right) shell.classList.add('hide-right');
    const togglePane = side => {
      shell.classList.toggle('hide-' + side);
      try { localStorage.setItem('fmsCanvasPanes', JSON.stringify({ left: shell.classList.contains('hide-left'), right: shell.classList.contains('hide-right') })); } catch (_) {}
    };
    document.getElementById('cvToggleLeft').addEventListener('click', () => togglePane('left'));
    document.getElementById('cvToggleRight').addEventListener('click', () => togglePane('right'));

    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && pendingEdge) { pendingEdge = null; fmsToast('Connection cancelled'); }
    });
  }

  function updateNodeField(key, val) {
    const n = nodes.find(x => x.uid === selectedUid);
    if (!n) return;
    n[key] = val;
    renderCanvas();
  }

  function toggleUser(uid, userId, checked) {
    const n = nodes.find(x => x.uid === uid);
    if (!n) return;
    n.users = n.users || [];
    if (checked && !n.users.includes(userId)) n.users.push(userId);
    if (!checked) n.users = n.users.filter(x => Number(x) !== Number(userId));
    renderCanvas();
  }

  function deleteSelectedNode() {
    if (!selectedUid) return;
    nodes = nodes.filter(n => n.uid !== selectedUid);
    edges = edges.filter(ed => ed.src !== selectedUid && ed.tgt !== selectedUid);
    selectedUid = null;
    renderCanvas();
    renderInspector();
  }

  async function saveFlow() {
    if (!window.FMS_CTX.isManager) {
      fmsToast('Only Admins or Managers can modify blueprints.');
      return;
    }
    const payload = {
      id: currentFlow ? (currentFlow.id || 0) : 0,
      flow_code: document.getElementById('fCode').value.trim(),
      name: document.getElementById('fName').value.trim(),
      category: document.getElementById('fCat').value.trim(),
      is_subflow: Number(document.getElementById('fIsSub').value) === 1,
      execution_condition: document.getElementById('fRule').value.trim(),
      canvas: { nodes, edges, zoom: view.zoom, panX: Math.round(view.x), panY: Math.round(view.y) }
    };
    try {
      const res = await fmsApi('api/flows.php?action=save', { method: 'POST', body: JSON.stringify(payload) });
      fmsToast(`Saved blueprint ${res.data.flow_code}`);
      const fRes = await fmsApi('api/flows.php?action=list');
      flows = fRes.data.flows || [];
      await loadFlow(res.data.id);
      renderSubflowDropdown();
    } catch (err) {
      fmsToast(err.message);
    }
  }

  document.addEventListener('DOMContentLoaded', init);
  return { loadFlow, newFlow, addNode, updateNodeField, toggleUser, deleteSelectedNode, saveFlow };
})();
