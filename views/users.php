<?php
if (!isset($user)) { http_response_code(403); exit('Direct access forbidden'); }
?>
<div class="fms-head">
  <div>
    <h1 class="fms-title">Candidates &amp; Team Roster</h1>
    <p class="fms-sub">Create candidates/users with profile photos so they appear directly inside your flow canvas nodes.</p>
  </div>
  <?php if ($isManager): ?>
    <button type="button" class="btn btn-primary" onclick="openUserModal(null)"><?= fms_icon('plus', 14) ?> Add Candidate</button>
  <?php endif; ?>
</div>

<section id="usersGrid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:16px;"></section>

<div id="userModal" class="modal-backdrop">
  <div class="modal-panel">
    <div class="modal-head">
      <h3 id="userModalTitle">Add Candidate</h3>
      <button type="button" class="btn btn-soft btn-sm" onclick="document.getElementById('userModal').classList.remove('open')">Close</button>
    </div>
    <form id="userForm" enctype="multipart/form-data">
      <input type="hidden" name="id" id="uId" value="0">
      <div style="display:flex;align-items:center;gap:14px;margin-bottom:14px;">
        <img id="uPreview" class="fms-avatar" style="width:56px;height:56px;" src="avatar.php?id=0" alt="">
        <div class="field" style="flex:1;margin:0;">
          <label for="uPhoto">Candidate Photo (JPG, PNG, WEBP, max 4 MB)</label>
          <input class="input" type="file" id="uPhoto" name="photo" accept="image/jpeg,image/png,image/webp">
        </div>
      </div>
      <div class="field"><label>Full Name</label><input class="input" name="name" id="uName" required></div>
      <div class="field"><label>Work Email</label><input class="input" type="email" name="email" id="uEmail" required></div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div class="field"><label>Department</label><input class="input" name="department" id="uDept" value="Operations"></div>
        <div class="field"><label>Designation</label><input class="input" name="designation" id="uDesig" value="Executive"></div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div class="field"><label>Mobile</label><input class="input" name="mobile" id="uMobile"></div>
        <div class="field"><label>Role</label><select class="select" name="role" id="uRole"><option value="member">Member</option><option value="manager">Manager</option><option value="admin">Admin</option></select></div>
      </div>
      <div class="field"><label>Password (leave blank when editing to keep current)</label><input class="input" type="password" name="password" id="uPass" placeholder="Min 8 characters"></div>
      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:14px;">
        <button type="button" class="btn btn-soft" onclick="document.getElementById('userModal').classList.remove('open')">Cancel</button>
        <button type="submit" class="btn btn-primary"><?= fms_icon('save', 14) ?> Save Candidate</button>
      </div>
    </form>
  </div>
</div>

<script>
let USERS_LIST = [];

async function loadUsers() {
  const res = await fmsApi('api/users.php?action=list');
  USERS_LIST = res.data.users || [];
  const grid = document.getElementById('usersGrid');
  grid.innerHTML = USERS_LIST.map(u => `
    <article class="card" style="padding:18px;display:flex;gap:14px;align-items:center;">
      <img class="fms-avatar" style="width:52px;height:52px;" src="${fmsEsc(u.avatar_url)}" alt="${fmsEsc(u.name)}">
      <div style="flex:1;min-width:0;">
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          <strong style="font-size:0.98rem;">${fmsEsc(u.name)}</strong>
          <span class="pill pill-blue">${fmsEsc(u.role)}</span>
        </div>
        <div style="font-size:0.82rem;color:var(--muted);margin-top:2px;">${fmsEsc(u.designation)} · ${fmsEsc(u.department)}</div>
        <div style="font-size:0.78rem;color:var(--ink-2);margin-top:4px;overflow:hidden;text-overflow:ellipsis;">${fmsEsc(u.user_code)} · ${fmsEsc(u.email)}</div>
      </div>
      ${window.FMS_CTX.isManager ? `<button type="button" class="btn btn-soft btn-sm" onclick="openUserModal(${u.id})">Edit</button>` : ''}
    </article>
  `).join('');
}

function openUserModal(id) {
  const u = id ? USERS_LIST.find(x => Number(x.id) === Number(id)) : null;
  document.getElementById('userModalTitle').textContent = u ? `Edit ${u.name}` : 'Add Candidate';
  document.getElementById('uId').value = u ? u.id : 0;
  document.getElementById('uName').value = u ? u.name : '';
  document.getElementById('uEmail').value = u ? u.email : '';
  document.getElementById('uDept').value = u ? u.department : 'Operations';
  document.getElementById('uDesig').value = u ? u.designation : 'Executive';
  document.getElementById('uMobile').value = u ? (u.mobile || '') : '';
  document.getElementById('uRole').value = u ? u.role : 'member';
  document.getElementById('uPass').value = '';
  document.getElementById('uPreview').src = u ? u.avatar_url : 'avatar.php?id=0';
  document.getElementById('userModal').classList.add('open');
}

document.getElementById('uPhoto').addEventListener('change', function() {
  if (this.files && this.files[0]) {
    document.getElementById('uPreview').src = URL.createObjectURL(this.files[0]);
  }
});

document.getElementById('userForm').addEventListener('submit', async function(e) {
  e.preventDefault();
  const fd = new FormData(this);
  try {
    await fmsApi('api/users.php?action=save', { method: 'POST', body: fd });
    document.getElementById('userModal').classList.remove('open');
    fmsToast('Candidate saved');
    loadUsers();
  } catch (err) {
    fmsToast(err.message);
  }
});

document.addEventListener('DOMContentLoaded', loadUsers);
</script>
