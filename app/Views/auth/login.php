<!DOCTYPE html>
<html lang="en">
<head>
<?= view('layouts/head', ['title' => 'Sign in']) ?>
</head>
<body>
<div class="login">
  <section class="slides" id="slides" aria-hidden="true">
    <div class="slide-copy">
      <?= view('partials/logo') ?>
      <p>Move the right crews to the right sites, before the gap shows up on the programme.</p>
      <div class="bars" id="bars"></div>
    </div>
  </section>
  <section class="signin">
    <div class="signin-card">
      <?= view('partials/logo', ['sm' => true]) ?>
      <div class="app-name">MRP Transfer Planner</div>
      <h1>Welcome back</h1>
      <p class="muted" style="margin:0">Sign in to continue.</p>

      <?= form_open('login', ['novalidate' => true]) ?>
        <?= csrf_field() /* explicit: form_open() only adds it when the global filter is named 'csrf' */ ?>
        <label class="field"><span>Employee ID</span>
          <input class="input" name="employee_id" value="<?= esc(old('employee_id', '')) ?>" autocomplete="username" placeholder="e.g. SC10482" maxlength="20" required autofocus>
        </label>
        <label class="field"><span>Password</span>
          <div class="pw">
            <input class="input" name="password" id="pw" type="password" autocomplete="current-password" required>
            <button type="button" data-pw-toggle aria-label="Show password"><?= icon('eye', 17) ?></button>
          </div>
        </label>
        <?php if (session('error')): ?>
          <div class="alert" role="alert"><?= esc(session('error')) ?></div>
        <?php endif ?>
        <button class="btn btn-primary btn-block" style="margin-top:20px" type="submit">Sign in</button>
      <?= form_close() ?>

      <div class="or">or</div>
      <a class="btn btn-outline btn-block" href="<?= site_url('auth/microsoft') ?>"><span class="ms-mark" aria-hidden="true"><i style="background:#f25022"></i><i style="background:#7fba00"></i><i style="background:#00a4ef"></i><i style="background:#ffb900"></i></span> Sign in with Microsoft</a>
      <?php if (ENVIRONMENT === 'development'): ?>
        <p class="muted small" style="margin-top:22px">Local seed users, password <code>demo123</code>: planner <code>SC10482</code>, PMs <code>SC20001</code> (Hartland II) to <code>SC20005</code> (Elwood), admin <code>SC00001</code>.</p>
      <?php endif ?>
    </div>
  </section>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
</body>
</html>
