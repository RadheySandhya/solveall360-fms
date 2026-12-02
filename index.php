<?php
/**
 * SolveAll360 FMS — Front Router
 * Unauthenticated visitors on `/` receive landing.php (SEO canonical).
 * Authenticated users see the consistent Apple Design Language workspace.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo_head.php';
require_once __DIR__ . '/includes/icons.php';

FMS_DB::ensureSchema();
$user = FMS_Auth::user();

if (!$user) {
    require __DIR__ . '/landing.php';
    exit;
}

$tab = (string)($_GET['tab'] ?? 'dashboard');
$allowedTabs = ['dashboard', 'canvas', 'users', 'tracker', 'calendar'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'dashboard';
}

$csrf = FMS_Auth::csrfToken();
$companyId = (int)$user['company_id'];
$isManager = in_array($user['role'] ?? '', ['admin', 'manager'], true);

$titles = [
    'dashboard' => 'Dashboard — SolveAll360 FMS',
    'canvas'    => 'Visual Flow & Sub-Flow Canvas — SolveAll360 FMS',
    'users'     => 'Candidates & Team Photos — SolveAll360 FMS',
    'tracker'   => 'Input to Output Tracker — SolveAll360 FMS',
    'calendar'  => 'Working Calendar — SolveAll360 FMS',
];
?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
  <meta charset="utf-8">
  <?php fms_seo_head([
      'url'    => APP_URL . '/',
      'title'  => $titles[$tab],
      'robots' => 'noindex, nofollow',
  ]); ?>
  <link rel="stylesheet" href="assets/css/fms.css?v=20261202f">
  <script>
    window.FMS_CTX = {
      csrf: <?= json_encode($csrf) ?>,
      userId: <?= (int)$user['id'] ?>,
      role: <?= json_encode($user['role']) ?>,
      isManager: <?= $isManager ? 'true' : 'false' ?>,
      appUrl: <?= json_encode(APP_URL) ?>
    };
    // Shared helpers: defined in <head> so view scripts can call them immediately (they used to be defined after
    // the views, so the Dashboard task list failed with "fmsApi is not defined").
    function fmsToast(msg) {
      const el = document.getElementById('fmsToast');
      if (!el) { document.addEventListener('DOMContentLoaded', () => fmsToast(msg), { once: true }); return; }
      el.textContent = msg;
      el.classList.add('show');
      clearTimeout(window._fmsT);
      window._fmsT = setTimeout(() => el.classList.remove('show'), 2800);
    }
    async function fmsApi(url, opts = {}) {
      const headers = opts.headers || {};
      if (!(opts.body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
      }
      headers['X-CSRF-Token'] = window.FMS_CTX.csrf;
      const r = await fetch(url, { ...opts, headers });
      const res = await r.json();
      if (!res.success) throw new Error(res.error || 'Request failed');
      return res;
    }
    async function fmsLogout() {
      await fmsApi('api/auth.php?action=logout', { method: 'POST', body: JSON.stringify({}) });
      location.href = 'login';
    }
    function fmsEsc(s) {
      return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
  </script>
</head>
<body class="tab-<?= htmlspecialchars($tab, ENT_QUOTES, 'UTF-8') ?>">
  <header class="fms-nav">
    <div class="fms-nav-inner">
      <a class="fms-brand" href="./">
        <span class="fms-brand-mark"><?= fms_icon('flow', 18) ?></span>
        <span><?= htmlspecialchars($user['company_name'], ENT_QUOTES, 'UTF-8') ?></span>
      </a>

      <nav class="fms-seg" aria-label="Workspace navigation">
        <a href="./?tab=dashboard" class="<?= $tab === 'dashboard' ? 'active' : '' ?>"><?= fms_icon('grid', 15) ?> Dashboard</a>
        <a href="./?tab=canvas" class="<?= $tab === 'canvas' ? 'active' : '' ?>"><?= fms_icon('flow', 15) ?> Flow Canvas</a>
        <a href="./?tab=tracker" class="<?= $tab === 'tracker' ? 'active' : '' ?>"><?= fms_icon('activity', 15) ?> I/O Tracker</a>
        <a href="./?tab=users" class="<?= $tab === 'users' ? 'active' : '' ?>"><?= fms_icon('users', 15) ?> Candidates</a>
        <a href="./?tab=calendar" class="<?= $tab === 'calendar' ? 'active' : '' ?>"><?= fms_icon('clock', 15) ?> Calendar</a>
      </nav>

      <div class="fms-user-pill">
        <img class="fms-avatar" src="avatar.php?id=<?= (int)$user['id'] ?>" alt="<?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>">
        <div style="line-height:1.2;">
          <div style="font-size:0.84rem;font-weight:600;"><?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?></div>
          <div style="font-size:0.74rem;color:var(--muted);"><?= htmlspecialchars(ucfirst($user['role']) . ' · ' . $user['department'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <button type="button" class="btn btn-soft btn-sm" onclick="fmsLogout()" title="Sign out"><?= fms_icon('logout', 14) ?></button>
      </div>
    </div>
  </header>

  <main class="fms-main">
    <?php
      $viewMap = [
          'dashboard' => __DIR__ . '/views/dashboard.php',
          'canvas'    => __DIR__ . '/views/canvas.php',
          'users'     => __DIR__ . '/views/users.php',
          'tracker'   => __DIR__ . '/views/run_tracker.php',
          'calendar'  => __DIR__ . '/views/calendar.php',
      ];
      require $viewMap[$tab];
    ?>
  </main>

  <div id="fmsToast" class="fms-toast" role="status"></div>
</body>
</html>
