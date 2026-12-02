<?php
if (!isset($user)) { http_response_code(403); exit('Direct access forbidden'); }
?>
<div class="fms-head">
  <div>
    <h1 class="fms-title">Working Calendar</h1>
    <p class="fms-sub">Planned time of every step = previous step done + TAT, counted only in office hours on working days.</p>
  </div>
</div>

<div class="cal-grid">
  <section class="card cal-card">
    <h3 class="cal-h">Working days &amp; office hours</h3>
    <div class="field">
      <label>Working days (tap to switch a day off)</label>
      <div id="calDays" class="cal-days"></div>
    </div>
    <div class="cal-two">
      <div class="field"><label for="calStart">Office opens</label><input class="input" type="time" id="calStart" value="10:00"></div>
      <div class="field"><label for="calEnd">Office closes</label><input class="input" type="time" id="calEnd" value="19:00"></div>
    </div>
    <div id="calDayHours" class="cal-note"></div>
    <?php if ($isManager): ?>
      <button type="button" class="btn btn-primary" id="calSave"><?= fms_icon('save', 14) ?> Save calendar</button>
    <?php else: ?>
      <div class="cal-note">Only an admin or manager can change the calendar.</div>
    <?php endif; ?>
  </section>

  <section class="card cal-card">
    <h3 class="cal-h">Holidays</h3>
    <?php if ($isManager): ?>
      <div class="cal-two">
        <div class="field"><label for="holDate">Date</label><input class="input" type="date" id="holDate"></div>
        <div class="field"><label for="holTitle">Name</label><input class="input" id="holTitle" placeholder="e.g. Diwali" maxlength="120"></div>
      </div>
      <button type="button" class="btn btn-soft btn-sm" id="holAdd"><?= fms_icon('plus', 13) ?> Add holiday</button>
    <?php endif; ?>
    <ul id="holList" class="cal-hol"></ul>
  </section>

  <section class="card cal-card">
    <h3 class="cal-h">Try it: when is a step planned?</h3>
    <div class="cal-two">
      <div class="field"><label for="pvTat">TAT</label><input class="input num" type="number" min="1" id="pvTat" value="4"></div>
      <div class="field"><label for="pvUnit">Unit</label>
        <select class="select" id="pvUnit"><option value="hours">Working hours</option><option value="days">Working days</option></select>
      </div>
    </div>
    <div id="pvOut" class="cal-preview">-</div>
  </section>
</div>

<script>
(() => {
  const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const canEdit = window.FMS_CTX.isManager;
  let offs = [0];
  const fmt = s => { const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? s : d.toLocaleString('en-IN', { weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }); };

  function renderDays() {
    const wrap = document.getElementById('calDays');
    wrap.innerHTML = DAYS.map((d, i) => `<button type="button" class="cal-day ${offs.includes(i) ? 'off' : 'on'}" data-d="${i}" ${canEdit ? '' : 'disabled'}>${d}<small>${offs.includes(i) ? 'Off' : 'Work'}</small></button>`).join('');
    wrap.querySelectorAll('.cal-day').forEach(b => b.addEventListener('click', () => {
      const d = Number(b.dataset.d);
      offs = offs.includes(d) ? offs.filter(x => x !== d) : [...offs, d];
      renderDays();
    }));
    const [sh, sm] = document.getElementById('calStart').value.split(':').map(Number);
    const [eh, em] = document.getElementById('calEnd').value.split(':').map(Number);
    const hrs = ((eh * 60 + em) - (sh * 60 + sm)) / 60;
    document.getElementById('calDayHours').textContent = hrs > 0 ? `1 working day = ${hrs} hours · ${7 - offs.length} working days a week` : 'Closing must be after opening.';
  }

  async function load() {
    const r = (await fmsApi('api/calendar.php?action=get')).data;
    offs = r.week_offs.map(Number);
    document.getElementById('calStart').value = r.work_start;
    document.getElementById('calEnd').value = r.work_end;
    renderDays();
    document.getElementById('holList').innerHTML = r.holidays.length
      ? r.holidays.map(h => `<li><span><strong class="num">${fmsEsc(h.holiday_date)}</strong> · ${fmsEsc(h.title)}</span>${canEdit ? `<button type="button" class="btn btn-soft btn-sm js-hol-del" data-id="${Number(h.id)}" aria-label="Remove">&times;</button>` : ''}</li>`).join('')
      : '<li class="cal-note">No holidays added yet.</li>';
    document.querySelectorAll('.js-hol-del').forEach(b => b.addEventListener('click', async () => {
      try { await fmsApi('api/calendar.php?action=holiday_delete', { method: 'POST', body: JSON.stringify({ id: Number(b.dataset.id) }) }); load(); preview(); } catch (e) { fmsToast(e.message); }
    }));
  }

  async function preview() {
    try {
      const r = (await fmsApi(`api/calendar.php?action=preview&tat=${encodeURIComponent(document.getElementById('pvTat').value || 1)}&unit=${encodeURIComponent(document.getElementById('pvUnit').value)}`)).data;
      document.getElementById('pvOut').innerHTML = `If a step starts now (<strong>${fmsEsc(fmt(r.now))}</strong>),<br>it is planned for <strong style="color:var(--blue);">${fmsEsc(fmt(r.planned))}</strong>`;
    } catch (e) { document.getElementById('pvOut').textContent = e.message; }
  }

  document.getElementById('calStart').addEventListener('input', renderDays);
  document.getElementById('calEnd').addEventListener('input', renderDays);
  document.getElementById('pvTat').addEventListener('input', preview);
  document.getElementById('pvUnit').addEventListener('change', preview);
  const save = document.getElementById('calSave');
  if (save) save.addEventListener('click', async () => {
    try {
      const r = await fmsApi('api/calendar.php?action=save', { method: 'POST', body: JSON.stringify({ week_offs: offs, work_start: document.getElementById('calStart').value, work_end: document.getElementById('calEnd').value }) });
      fmsToast(r.message); preview();
    } catch (e) { fmsToast(e.message); }
  });
  const add = document.getElementById('holAdd');
  if (add) add.addEventListener('click', async () => {
    try {
      await fmsApi('api/calendar.php?action=holiday_add', { method: 'POST', body: JSON.stringify({ date: document.getElementById('holDate').value, title: document.getElementById('holTitle').value }) });
      document.getElementById('holTitle').value = ''; load(); preview();
    } catch (e) { fmsToast(e.message); }
  });
  load().then(preview);
})();
</script>
