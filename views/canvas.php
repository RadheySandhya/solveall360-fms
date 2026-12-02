<?php
if (!isset($user)) { http_response_code(403); exit('Direct access forbidden'); }
?>
<div class="fms-head">
  <div>
    <h1 class="fms-title">Visual Flow &amp; Sub-Flow Canvas</h1>
    <p class="fms-sub">Wire Main Inputs, Steps, Decision Gates, Sub-Flows (by Unique Flow ID), and Candidate Photos.</p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;">
    <button type="button" class="btn btn-soft btn-sm" onclick="CanvasApp.newFlow(0)"><?= fms_icon('plus', 14) ?> New Main FMS</button>
    <button type="button" class="btn btn-soft btn-sm" onclick="CanvasApp.newFlow(1)"><?= fms_icon('branch', 14) ?> New Sub-Flow</button>
    <button type="button" class="btn btn-primary btn-sm" onclick="CanvasApp.saveFlow()"><?= fms_icon('save', 14) ?> Save Blueprint</button>
  </div>
</div>

<div class="canvas-shell">
  <!-- Left Palette & Saved Flows -->
  <aside class="canvas-pane">
    <div style="font-size:0.76rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.04em;margin-bottom:8px;">Flow Blueprints</div>
    <div id="flowListWrap" style="display:flex;flex-direction:column;gap:6px;margin-bottom:18px;"></div>

    <div style="font-size:0.76rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.04em;margin-bottom:8px;">Add Node To Canvas</div>
    <div style="display:flex;flex-direction:column;gap:8px;">
      <button type="button" class="btn btn-soft btn-sm" style="justify-content:flex-start;" onclick="CanvasApp.addNode('input')">+ Main Input Node</button>
      <button type="button" class="btn btn-soft btn-sm" style="justify-content:flex-start;" onclick="CanvasApp.addNode('step')">+ Process Step Node</button>
      <button type="button" class="btn btn-soft btn-sm" style="justify-content:flex-start;" onclick="CanvasApp.addNode('decision')">+ Decision Gate (If/Else)</button>
      <button type="button" class="btn btn-soft btn-sm" style="justify-content:flex-start;color:var(--purple);" onclick="CanvasApp.addNode('subflow')">+ Sub-Flow Connector</button>
      <button type="button" class="btn btn-soft btn-sm" style="justify-content:flex-start;color:#1B873A;" onclick="CanvasApp.addNode('output')">+ Output Tracker Node</button>
    </div>

    <div style="margin-top:16px;padding:12px;border-radius:12px;background:var(--surface-alt);border:1px solid var(--line);font-size:0.78rem;color:var(--muted);">
      <strong>Wiring Tip:</strong> Click a colored output port dot on any card, then click the target step card to draw a Bezier connection.
    </div>
  </aside>

  <!-- Center Pan/Zoom SVG Canvas -->
  <section class="canvas-viewport" id="canvasViewport">
    <div class="canvas-stage" id="canvasStage">
      <svg class="canvas-svg" id="canvasSvg"></svg>
      <div id="canvasNodes"></div>
    </div>
    <div class="canvas-pane-toggles">
      <button type="button" id="cvToggleLeft" title="Show / hide the blueprints panel">&#9664; Panel</button>
      <button type="button" id="cvToggleRight" title="Show / hide the settings panel">Settings &#9654;</button>
    </div>
    <div class="canvas-hint">Drag empty space to move · Wheel to zoom · Drag a card to place it</div>
    <div class="canvas-tools" role="toolbar" aria-label="Canvas zoom">
      <button type="button" id="cvZoomOut" title="Zoom out" aria-label="Zoom out">&minus;</button>
      <span class="zoom-val" id="cvZoomVal">100%</span>
      <button type="button" id="cvZoomIn" title="Zoom in" aria-label="Zoom in">+</button>
      <button type="button" id="cvFit" title="Fit all steps on screen">Fit</button>
      <button type="button" id="cvReset" title="Back to 100%">1:1</button>
      <button type="button" id="cvFull" title="Full screen">&#x26F6;</button>
    </div>
  </section>

  <!-- Right Inspector -->
  <aside class="canvas-pane">
    <div style="font-size:0.76rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.04em;margin-bottom:10px;">Flow Settings &amp; Unique ID</div>
    <div class="field">
      <label for="fCode">Unique Flow ID (Execution Key)</label>
      <input class="input num" id="fCode" placeholder="FMS-PUR-001">
    </div>
    <div class="field">
      <label for="fName">Flow Name</label>
      <input class="input" id="fName" placeholder="Purchase Order FMS">
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
      <div class="field">
        <label for="fCat">Department</label>
        <input class="input" id="fCat" value="Procurement">
      </div>
      <div class="field">
        <label for="fIsSub">Flow Kind</label>
        <select class="select" id="fIsSub">
          <option value="0">Main FMS</option>
          <option value="1">Sub-Flow</option>
        </select>
      </div>
    </div>
    <div class="field">
      <label for="fRule">Execution Condition</label>
      <input class="input" id="fRule" placeholder="manual_or_api / qc == rejected">
    </div>

    <hr style="border:none;border-top:1px solid var(--line);margin:16px 0;">

    <div id="nodeInspectorEmpty" style="color:var(--muted);font-size:0.86rem;">Select any node on the canvas to assign users with photos, edit SLA, or link a Sub-Flow.</div>
    <div id="nodeInspector" style="display:none;">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
        <strong style="font-size:0.86rem;">Selected Node</strong>
        <button type="button" class="btn btn-soft btn-sm" style="color:var(--red);" onclick="CanvasApp.deleteSelectedNode()"><?= fms_icon('trash', 13) ?></button>
      </div>
      <div class="field"><label>Step Title</label><input class="input" id="nTitle" oninput="CanvasApp.updateNodeField('title', this.value)"></div>
      <div class="field"><label>Department (Who)</label><input class="input" id="nDept" oninput="CanvasApp.updateNodeField('dept', this.value)"></div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div class="field"><label>TAT (When)</label><input class="input num" type="number" min="1" id="nSla" oninput="CanvasApp.updateNodeField('sla', Number(this.value)||12)"></div>
        <div class="field"><label>TAT unit</label>
          <select class="select" id="nTatUnit" onchange="CanvasApp.updateNodeField('tatUnit', this.value)">
            <option value="hours">Working hours</option>
            <option value="days">Working days</option>
          </select>
        </div>
      </div>
      <div class="field"><label>How (method / tool / checklist)</label>
        <textarea class="input" id="nHow" rows="3" placeholder="e.g. Raise PO in Tally, email vendor, attach quotation" oninput="CanvasApp.updateNodeField('how', this.value)"></textarea>
        <small style="color:var(--muted);font-size:0.74rem;">Planned time = previous step done + TAT, counted in office hours (see Calendar).</small>
      </div>

      <div id="nSubWrap" class="field" style="display:none;">
        <label>Target Sub-Flow (Unique ID)</label>
        <select class="select" id="nSubCode" onchange="CanvasApp.updateNodeField('sub', this.value)"></select>
      </div>

      <div class="field">
        <label>Assign Candidates / Users (Photos)</label>
        <div id="nUserPicker" style="display:flex;flex-direction:column;gap:6px;max-height:190px;overflow-y:auto;padding:8px;border:1px solid var(--line);border-radius:12px;background:var(--surface-alt);"></div>
      </div>
    </div>
  </aside>
</div>

<script src="assets/js/canvas.js?v=20261202f"></script>
