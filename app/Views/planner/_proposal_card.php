<?php
/** @var array $p one card from SuggestionService; @var bool $canRaise */
$n = count($p['workers']);
?>
<div class="card" style="margin-bottom:14px">
  <div class="card-h">
    <div>
      <h2><?= $n ?> <?= esc(plural_trade($p['trade'], $n)) ?> from <?= esc($p['from_name']) ?> to <?= esc($p['to_name']) ?></h2>
      <div class="small muted" style="margin-top:2px"><?= esc($p['code']) ?> · <?= esc($p['reason']) ?></div>
    </div>
    <?= $p['approvable']
        ? '<span class="badge ok"><span class="dot"></span>Can be raised</span>'
        : '<span class="badge bad"><span class="dot"></span>Blocked by validator</span>' ?>
  </div>
  <div class="card-b">
    <div class="grid2" style="gap:24px">
      <div>
        <?php foreach ($p['checks'] as $c): ?>
          <?php
            $ic = ! $c['passed']
                ? '<span style="color:hsl(var(--bad))">' . icon('x') . '</span>'
                : ($c['warn'] ? '<span style="color:hsl(var(--warn))">' . icon('alert') . '</span>' : '<span style="color:hsl(var(--ok))">' . icon('check') . '</span>');
          ?>
          <div class="row" style="gap:10px;flex-wrap:nowrap;align-items:flex-start;padding:3px 0" title="<?= esc($c['rule']) ?>">
            <span style="width:16px;height:16px;flex:none;margin-top:2px;display:grid"><?= $ic ?></span>
            <div><div style="font-weight:500;font-size:13px"><?= esc($c['label']) ?></div><div class="small muted"><?= esc($c['detail']) ?></div></div>
          </div>
        <?php endforeach ?>
      </div>
      <div>
        <div class="small muted" style="margin-bottom:6px">Workers</div>
        <?php foreach (array_slice($p['workers'], 0, 5) as $w): ?>
          <div class="row small" style="justify-content:space-between;padding:3px 0;border-bottom:1px solid hsl(var(--border))">
            <span><?= esc($w['code']) ?> <?= esc($w['name']) ?></span>
            <span class="muted"><?php
              if ($w['on_leave']) {
                  echo '<span class="badge bad">On leave</span>';
              } elseif ($w['trade'] !== $p['trade']) {
                  echo '<span class="badge bad">' . esc($w['trade']) . '</span>';
              } else {
                  echo esc($w['trade']);
              }
            ?></span>
          </div>
        <?php endforeach ?>
        <?php if ($n > 5): ?>
          <div class="small muted" style="padding-top:6px">and <?= $n - 5 ?> more</div>
        <?php endif ?>
        <?php if ($canRaise): ?>
          <div class="row" style="margin-top:14px">
            <button class="btn btn-primary btn-sm" type="button" data-raise="<?= (int) $p['id'] ?>"<?= $p['approvable'] ? '' : ' disabled' ?>>Raise transfer</button>
          </div>
        <?php endif ?>
      </div>
    </div>
  </div>
</div>
