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
$errMsg = trim((string)($_GET['err'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
  <meta charset="utf-8">
  <?php fms_seo_head([
      'url'         => APP_URL . '/login',
      'title'       => 'Sign In — SolveAll360 FMS',
      'description' => 'Sign in to SolveAll360 Flow Management System with Google or your workspace credentials.',
      'robots'      => 'noindex, follow',
  ]); ?>
  <link rel="stylesheet" href="assets/css/fms.css?v=20261202">
  <?php if (sa_fms_turnstile_enabled()): ?>
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
  <?php endif; ?>
  <?php if (GOOGLE_CLIENT_ID !== ''): ?>
  <script src="https://accounts.google.com/gsi/client" async defer></script>
  <?php endif; ?>
  <style>
    body { display: grid; place-items: center; min-height: 100vh; padding: 24px 16px; }
    .auth-card { width: 100%; max-width: 420px; padding: 34px 30px; border-radius: 24px; }
    .auth-logo { display: flex; align-items: center; gap: 10px; justify-content: center; margin-bottom: 18px; }
    .divider { display: flex; align-items: center; gap: 12px; color: var(--muted); font-size: 0.78rem; margin: 18px 0; }
    .divider::before, .divider::after { content: ''; flex: 1; height: 1px; background: var(--line); }
    .alert-err { background: var(--red-soft); color: #B42318; padding: 10px 14px; border-radius: 12px; font-size: 0.86rem; font-weight: 600; margin-bottom: 14px; }
    .google-btn { width: 100%; min-height: 44px; border-radius: 999px; border: 1px solid var(--line-strong); background: #fff; color: var(--ink); font-weight: 600; font-size: 0.9rem; display: inline-flex; align-items: center; justify-content: center; gap: 10px; cursor: pointer; }
    .google-btn:hover { background: #F5F5F7; text-decoration: none; }
  </style>
</head>
<body>
  <div class="card auth-card">
    <div class="auth-logo">
      <span class="fms-brand-mark"><?= fms_icon('flow', 18) ?></span>
      <strong style="font-size:1.15rem;letter-spacing:-0.02em;">SolveAll360 FMS</strong>
    </div>
    <h1 style="margin:0 0 6px;font-size:1.45rem;text-align:center;letter-spacing:-0.02em;">Sign in to your workspace</h1>
    <p style="margin:0 0 20px;color:var(--muted);text-align:center;font-size:0.9rem;">Access your consistent task board and visual flow canvas.</p>

    <div id="authError" class="alert-err" style="<?= $errMsg !== '' ? '' : 'display:none;' ?>"><?= htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8') ?></div>

    <?php if (GOOGLE_CLIENT_ID !== ''): ?>
      <div id="g_id_onload"
           data-client_id="<?= htmlspecialchars(GOOGLE_CLIENT_ID, ENT_QUOTES, 'UTF-8') ?>"
           data-callback="handleGoogleCredential"
           data-auto_prompt="false"></div>
      <div style="display:flex;justify-content:center;margin-bottom:10px;">
        <div class="g_id_signin" data-type="standard" data-shape="pill" data-theme="outline" data-text="continue_with" data-size="large" data-width="356"></div>
      </div>
      <a class="google-btn" href="api/auth.php?action=google_redirect" style="font-size:0.84rem;min-height:38px;">
        Continue via Google OAuth Redirect
      </a>
      <div class="divider">or sign in with credentials</div>
    <?php endif; ?>

    <form id="loginForm">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
      <div class="field">
        <label for="identifier">Email, Mobile, or User ID</label>
        <input class="input" id="identifier" name="identifier" placeholder="Email, mobile or user ID" required autofocus>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input class="input" id="password" name="password" type="password" placeholder="Enter password" required>
      </div>
      <?php if (sa_fms_turnstile_enabled()): ?>
      <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES, 'UTF-8') ?>" data-action="login" data-theme="light" style="margin:10px 0 14px;display:flex;justify-content:center;"></div>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary" style="width:100%;min-height:44px;font-size:0.95rem;">Sign In <?= fms_icon('arrow', 16) ?></button>
    </form>

    <p style="text-align:center;margin:18px 0 0;font-size:0.86rem;color:var(--muted);">
      New team? <a href="register">Create a free workspace</a>
    </p>
  </div>

  <script>
    function showErr(msg) {
      const el = document.getElementById('authError');
      el.textContent = msg;
      el.style.display = 'block';
    }
    window.handleGoogleCredential = async function(resp) {
      try {
        const r = await fetch('api/auth.php?action=google_callback', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ credential: resp.credential })
        });
        const res = await r.json();
        if (res.success && res.data && res.data.redirect) {
          location.href = res.data.redirect;
        } else {
          showErr(res.error || 'Google authentication failed.');
        }
      } catch (e) {
        showErr('Network error while signing in with Google.');
      }
    };
    document.getElementById('loginForm').addEventListener('submit', async function(e) {
      e.preventDefault();
      const fd = new FormData(this);
      try {
        const r = await fetch('api/auth.php?action=login', { method: 'POST', body: fd });
        const res = await r.json();
        if (res.success && res.data && res.data.redirect) {
          location.href = res.data.redirect;
        } else {
          showErr(res.error || 'Sign-in failed.');
          if (window.turnstile) turnstile.reset();
        }
      } catch (err) {
        showErr('Network error. Please try again.');
      }
    });
  </script>
</body>
</html>
