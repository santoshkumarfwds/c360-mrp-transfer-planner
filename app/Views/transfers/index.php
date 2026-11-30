<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php $filters = ['' => 'All', 'open' => 'Open', 'Completed' => 'Completed', 'Rejected' => 'Rejected']; ?>
<div class="page-head">
  <div>
    <h1>Transfer requests</h1>
    <p>Each transfer needs the sending project manager, then the receiving project manager. Headcount moves only when both approve.</p>
  </div>
  <div class="row">
  <?php if (ENVIRONMENT === 'development' && in_array($user['role'], ['planner', 'admin'], true)): ?>
    <button class="btn btn-outline" type="button" id="reset" data-url="<?= site_url('demo/reset') ?>">Clear demo data</button>
  <?php endif ?>
  <form class="week-form" method="get" action="<?= url_to('transfers') ?>">
    <select class="select" name="status" aria-label="Status" onchange="this.form.submit()">
      <?php foreach ($filters as $value => $label): ?>
        <option value="<?= esc($value) ?>"<?= (string) $status === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
      <?php endforeach ?>
    </select>
  </form>
  </div>
</div>

<?php if ($transfers === []): ?>
  <div class="card empty">No transfers<?= $status ? ' with this status' : ' yet' ?>. Open <a href="<?= url_to('planner') ?>">deployment gaps</a> and ask for suggestions.</div>
<?php else: ?>
  <div class="card tw" id="transfers" data-base="<?= site_url('api/mrp/transfers') ?>">
    <table class="t">
      <thead><tr><th>Request</th><th>Workers</th><th>From</th><th>To</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($transfers as $t): $label = approve_label($t, $user); ?>
          <tr>
            <td><b style="font-weight:600"><?= esc($t['code']) ?></b><div class="small muted"><?= esc(date('d M, H:i', strtotime($t['created_at']))) ?></div></td>
            <td><?= (int) $t['worker_count'] ?> <?= esc(plural_trade($t['trade_name'], (int) $t['worker_count'])) ?></td>
            <td><?= esc($t['from_name']) ?></td>
            <td><?= esc($t['to_name']) ?></td>
            <td><?= status_badge($t['status']) ?><?php if ($t['reject_reason']): ?><div class="small muted"><?= esc($t['reject_reason']) ?></div><?php endif ?></td>
            <td>
              <div class="row" style="flex-wrap:nowrap">
                <?php if ($label): ?>
                  <button class="btn btn-primary btn-sm" type="button" data-approve="<?= (int) $t['id'] ?>"><?= esc($label) ?></button>
                <?php endif ?>
                <?php if (can_reject($t, $user)): ?>
                  <button class="btn btn-danger btn-sm" type="button" data-reject="<?= (int) $t['id'] ?>" data-code="<?= esc($t['code']) ?>">Reject</button>
                <?php endif ?>
                <button class="btn btn-ghost btn-sm" type="button" data-history="<?= (int) $t['id'] ?>" data-code="<?= esc($t['code']) ?>">History</button>
              </div>
            </td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
<?php endif ?>
<?= $this->endSection() ?>
