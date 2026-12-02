<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/turnstile.php';
require_once __DIR__ . '/includes/seo_head.php';
require_once __DIR__ . '/includes/icons.php';

FMS_DB::ensureSchema();
if (FMS_Auth::user()) {
    header('Location: ' . APP_URL . '/');
    exit;
}
$csrf = FMS_Auth::csrfToken();
?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
  <meta charset="utf-8">
  <?php fms_seo_head([
      'url'         => APP_URL . '/register',
      'title'       => 'Create Workspace — SolveAll360 FMS',
      'description' => 'Create your SolveAll360 Flow Management System workspace with pre-built Purchase FMS and Sub-Flow templates.',
      'robots'      => 'noindex, follow',
  ]); ?>
  <link rel="stylesheet" href="assets/css/fms.css?v=20261202">
  <?php if (sa_fms_turnstile_enabled()): ?>
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
  <?php endif; ?>
  <style>
    body { display: grid; place-items: center; min-height: 100vh; padding: 24px 16px; }
    .auth-card { width: 100%; max-width: 450px; padding: 34px 30px; border-radius: 24px; }
    .alert-err { background: var(--red-soft); color: #B42318; padding: 10px 14px; border-radius: 12px; font-size: 0.86rem; font-weight: 600; margin-bottom: 14px; display:none; }
  </style>
</head>
<body>
  <div class="card auth-card">
    <div style="display:flex;align-items:center;gap:10px;justify-content:center;margin-bottom:16px;">
      <span class="fms-brand-mark"><?= fms_icon('flow', 18) ?></span>
      <strong style="font-size:1.15rem;letter-spacing:-0.02em;">SolveAll360 FMS</strong>
    </div>
    <h1 style="margin:0 0 6px;font-size:1.45rem;text-align:center;letter-spacing:-0.02em;">Create your FMS workspace</h1>
    <p style="margin:0 0 20px;color:var(--muted);text-align:center;font-size:0.9rem;">Includes Purchase FMS + Sub-Flow demo ready to customize.</p>

    <div id="regError" class="alert-err"></div>

    <form id="regForm">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
      <div class="field">
        <label for="company_name">Company / Organization Name</label>
        <input class="input" id="company_name" name="company_name" placeholder="Acme Manufacturing Pvt Ltd" required>
      </div>
      <div class="field">
        <label for="name">Your Full Name</label>
        <input class="input" id="name" name="name" placeholder="Aarav Sharma" required>
      </div>
      <div class="field">
        <label for="email">Work Email</label>
        <input class="input" id="email" name="email" type="email" placeholder="you@company.com" required>
      </div>
      <div class="field">
        <label for="mobile">Mobile Number (Optional)</label>
        <input class="input" id="mobile" name="mobile" placeholder="+91 98765 43210">
      </div>
      <div class="field">
        <label for="password">Password (min 8 chars)</label>
        <input class="input" id="password" name="password" type="password" minlength="8" maxlength="128" required>
      </div>
      <?php if (sa_fms_turnstile_enabled()): ?>
      <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES, 'UTF-8') ?>" data-action="register" data-theme="light" style="margin:10px 0 14px;display:flex;justify-content:center;"></div>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary" style="width:100%;min-height:44px;font-size:0.95rem;">Create Workspace <?= fms_icon('arrow', 16) ?></button>
    </form>

    <p style="text-align:center;margin:18px 0 0;font-size:0.86rem;color:var(--muted);">
      Already have an account? <a href="login">Sign in</a>
    </p>
  </div>

  <script>
    document.getElementById('regForm').addEventListener('submit', async function(e) {
      e.preventDefault();
      const el = document.getElementById('regError');
      el.style.display = 'none';
      const fd = new FormData(this);
      try {
        const r = await fetch('api/auth.php?action=register', { method: 'POST', body: fd });
        const res = await r.json();
        if (res.success && res.data && res.data.redirect) {
          location.href = res.data.redirect;
        } else {
          el.textContent = res.error || 'Could not create workspace.';
          el.style.display = 'block';
          if (window.turnstile) turnstile.reset();
        }
      } catch (err) {
        el.textContent = 'Network error. Please try again.';
        el.style.display = 'block';
      }
    });
  </script>
</body>
</html>
