<!DOCTYPE html>
<html lang="en">
<head>
<?= $this->include('layouts/head') ?>
</head>
<body>
<div class="shell">
  <aside class="side">
    <div class="brand"><?= view('partials/logo', ['sm' => true]) ?><span class="app-name">MRP Transfer Planner</span></div>
    <?= view('partials/nav', ['nav' => $nav ?? '']) ?>
    <div class="who">
      <strong><?= esc($user['name']) ?></strong>
      <span><?= esc($user['employee_id']) ?> · <?= esc(str_replace('_', ' ', $user['role'])) ?></span><br>
      <a class="signout" href="<?= url_to('logout') ?>">Sign out</a>
    </div>
  </aside>
  <main class="main">
    <header class="top">
      <div class="crumb">C360 MRP / <b><?= esc($title ?? '') ?></b></div>
      <div class="row">
        <button class="btn btn-ghost btn-sm" type="button" data-theme-toggle aria-label="Switch light or dark theme"><?= icon('moon', 16) ?></button>
      </div>
    </header>
    <div class="view">
      <?= $this->renderSection('content') ?>
    </div>
  </main>
</div>
<div class="toasts" id="toasts" aria-live="polite"></div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
