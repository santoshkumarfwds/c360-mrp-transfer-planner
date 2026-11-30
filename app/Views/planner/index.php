<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php $k = $gaps['kpis']; ?>
<div class="page-head">
  <div>
    <h1>Deployment gaps</h1>
    <p>Deployed against required headcount for <?= esc(strtolower($week['label'])) ?>. Red is a shortfall, amber is manpower above plan that could move.</p>
  </div>
  <div class="row">
    <form class="week-form" method="get" action="<?= url_to('planner') ?>">
      <select class="select" name="week" aria-label="Week" onchange="this.form.submit()">
        <?php foreach ($weeks as $w): ?>
          <option value="<?= esc($w['code']) ?>"<?= $w['id'] === $week['id'] ? ' selected' : '' ?>><?= esc($w['label']) ?></option>
        <?php endforeach ?>
      </select>
      <noscript><button class="btn btn-outline" type="submit">Show</button></noscript>
    </form>
    <?php if ($canSuggest): ?>
      <label class="small muted row" style="gap:6px" title="Skip the seeded demo proposals and run the Claude planner (rule-based fallback if unavailable)">
        <input type="checkbox" id="live"> Live planner
      </label>
      <button class="btn btn-primary" id="suggest" type="button"
              data-url="<?= site_url('api/mrp/suggestions') ?>" data-week="<?= esc($week['code']) ?>"><?= icon('spark') ?> Suggest transfers</button>
    <?php endif ?>
  </div>
</div>

<div class="strip">
  <div><b><?= $k['short'] ?></b><span>Workers short across sites</span></div>
  <div><b><?= $k['over'] ?></b><span>Workers above plan</span></div>
  <div><b><?= $k['awaiting'] ?></b><span>Transfers awaiting approval</span></div>
  <div><b><?= $k['held'] ?></b><span>Workers held by open transfers</span></div>
</div>

<div class="card tw">
  <table class="t">
    <thead>
      <tr>
        <th>Trade</th>
        <?php foreach ($gaps['projects'] as $p): ?>
          <th><?= esc($p['name']) ?><div class="small muted" style="font-weight:400"><?= esc($p['location']) ?></div></th>
        <?php endforeach ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($gaps['trades'] as $t): ?>
        <tr>
          <td><b style="font-weight:500"><?= esc($t['name']) ?></b></td>
          <?php foreach ($gaps['projects'] as $p): $c = $gaps['cells'][$p['id']][$t['id']]; ?>
            <td><div class="row" style="gap:8px;flex-wrap:nowrap">
              <span style="font-variant-numeric:tabular-nums"><?= $c['deployed'] ?> <span class="muted">/ <?= $c['required'] ?></span></span><?= gap_badge($c['delta']) ?>
            </div></td>
          <?php endforeach ?>
        </tr>
      <?php endforeach ?>
    </tbody>
  </table>
</div>

<div id="sugg" style="margin-top:24px" data-raise-url="<?= site_url('api/mrp/transfers') ?>">
  <?php if ($suggestions): ?>
    <?= view('planner/_suggestions', ['result' => $suggestions, 'fresh' => false, 'user' => $user]) ?>
  <?php endif ?>
</div>
<?= $this->endSection() ?>
