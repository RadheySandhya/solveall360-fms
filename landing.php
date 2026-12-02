<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo_head.php';
require_once __DIR__ . '/includes/icons.php';

$pageUrl = APP_URL . '/';
?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
  <meta charset="utf-8">
  <?php fms_seo_head([
      'url'         => $pageUrl,
      'title'       => 'Flow Management System (FMS) — Visual Workflow & Sub-Flow Hub | SolveAll360',
      'description' => 'Design multi-step workflows, connect modular Sub-Flows by Unique Flow ID, assign candidates with photos, and track every Input to Output on an Apple-inspired dashboard.',
      'keywords'    => 'flow management system, visual workflow canvas, sub-flow orchestration, purchase order workflow, QC rejection purchase return, candidate task dashboard, SolveAll360 FMS',
      'robots'      => 'index, follow, max-image-preview:large',
      'faq'         => [
          ['What is SolveAll360 FMS?', 'SolveAll360 FMS is a visual node-based Flow Management System where teams design workflows on a canvas, link modular Sub-Flows by unique Flow ID, assign staff with profile photos, and track every task from Main Input to Final Output.'],
          ['How do Main Flows and Sub-Flows connect?', 'Each Main Flow and Sub-Flow has a unique Flow ID. Decision nodes on the Main Flow (such as Quality Inspection Passed vs Rejected) can route directly to a Sub-Flow like Rejection & Purchase Return automatically.'],
          ['Does every user get the same consistent dashboard?', 'Yes. Every user sees the same clean Apple-style dashboard with KPI cards, a unified task table displaying assigned user photos, and an end-to-end Input to Output trace timeline.'],
      ],
  ]); ?>
  <link rel="stylesheet" href="assets/css/fms.css?v=20261202">
  <style>
    .hero { max-width: 1120px; margin: 0 auto; padding: 72px 24px 48px; text-align: center; }
    .hero-badge { display: inline-flex; align-items: center; gap: 7px; padding: 6px 14px; border-radius: 999px; background: var(--blue-soft); color: var(--blue); font-weight: 600; font-size: 0.82rem; margin-bottom: 18px; }
    .hero h1 { font-size: clamp(2.3rem, 5vw, 3.8rem); letter-spacing: -0.035em; line-height: 1.08; margin: 0 auto 18px; max-width: 820px; }
    .hero p { font-size: 1.15rem; color: var(--muted); max-width: 680px; margin: 0 auto 30px; }
    .hero-cta { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
    .feat-grid { max-width: 1120px; margin: 36px auto 0; padding: 0 24px; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; }
    .feat-card { padding: 24px; text-align: left; }
    .feat-icon { width: 42px; height: 42px; border-radius: 12px; background: var(--blue-soft); color: var(--blue); display: grid; place-items: center; margin-bottom: 14px; }
    .feat-card h3 { margin: 0 0 8px; font-size: 1.05rem; letter-spacing: -0.01em; }
    .feat-card p { margin: 0; color: var(--muted); font-size: 0.92rem; }
    @media (max-width: 860px) { .feat-grid { grid-template-columns: 1fr; } }
  </style>
</head>
<body>
  <header class="fms-nav">
    <div class="fms-nav-inner">
      <a class="fms-brand" href="./">
        <span class="fms-brand-mark"><?= fms_icon('flow', 18) ?></span>
        <span>SolveAll360 FMS</span>
      </a>
      <div class="fms-user-pill">
        <a href="login" class="btn btn-soft btn-sm">Sign In</a>
        <a href="register" class="btn btn-primary btn-sm">Create Workspace</a>
      </div>
    </div>
  </header>

  <main>
    <section class="hero">
      <div class="hero-badge"><?= fms_icon('layers', 15) ?> Visual Flow &amp; Sub-Flow Orchestration</div>
      <h1>Every business process, wired from Input to Output.</h1>
      <p>Build Purchase, Operations, and Approval flows on a visual canvas, link modular Sub-Flows by Unique Flow ID, assign team members with photos, and track every step on one consistent dashboard.</p>
      <div class="hero-cta">
        <a href="login" class="btn btn-primary" style="min-height:46px;padding:0 24px;font-size:0.96rem;">Launch FMS Workspace <?= fms_icon('arrow', 16) ?></a>
        <a href="register" class="btn btn-soft" style="min-height:46px;padding:0 24px;font-size:0.96rem;">Start Free Workspace</a>
      </div>
    </section>

    <section class="feat-grid" aria-label="Core capabilities">
      <article class="card feat-card">
        <div class="feat-icon"><?= fms_icon('flow', 20) ?></div>
        <h3>Visual Node &amp; Branch Canvas</h3>
        <p>Wire Main Inputs, department steps, QC decisions, and conditional branches like Packaging vs. Rejection Return on an interactive SVG canvas.</p>
      </article>
      <article class="card feat-card">
        <div class="feat-icon"><?= fms_icon('branch', 20) ?></div>
        <h3>Sub-Flows With Unique IDs</h3>
        <p>Connect reusable Sub-FMS modules via unique Flow IDs (`FMS-SUB-...`) with trigger rules and automatic lineage back to the Main Input.</p>
      </article>
      <article class="card feat-card">
        <div class="feat-icon"><?= fms_icon('users', 20) ?></div>
        <h3>User Photos &amp; Consistent Dashboard</h3>
        <p>Attach photos to candidates, display assignees right inside canvas steps, and manage tasks from one unified Apple-styled task table.</p>
      </article>
    </section>
  </main>

  <footer style="text-align:center; padding:48px 20px; color:var(--muted); font-size:0.86rem;">
    &copy; <?= date('Y') ?> SolveAll360 FMS &middot; Open-Source Flow Management System
  </footer>
</body>
</html>
