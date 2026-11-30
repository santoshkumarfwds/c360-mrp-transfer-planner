<?php
/** @var array $result  from SuggestionService::run()/show(); @var bool $fresh */
$engineLabel = ['demo' => 'Demo proposals', 'rules' => 'Rule-based planner', 'llm' => 'Claude planner (' . \App\Services\LlmPlanner::model() . ')'][$result['engine']] ?? $result['engine'];
$totalMs     = array_sum(array_column($result['trace'], 'ms'));
$canRaise    = in_array($user['role'] ?? '', ['planner', 'admin'], true);
?>
<?php if ($fresh): ?>
  <div class="card" style="margin-bottom:20px">
    <div class="card-h"><h2>Planning assistant</h2><span class="badge gold"><?= esc($engineLabel) ?></span></div>
    <div class="card-b">
      <?php if (! empty($result['fallback'])): ?>
        <div class="small" style="margin-bottom:8px;color:hsl(var(--warn))"><?= icon('alert', 14) ?> Fallback used: <?= esc($result['fallback']) ?></div>
      <?php endif ?>
      <?php foreach ($result['trace'] as $s): ?>
        <div class="row small trace-row">
          <span class="badge ok ms"><?= icon('check', 12) ?> <?= (int) $s['ms'] ?> ms</span>
          <code><?= esc($s['tool']) ?></code>
          <span class="muted"><?= esc(json_encode($s['args'] ?? [])) ?></span>
        </div>
      <?php endforeach ?>
    </div>
  </div>
<?php endif ?>

<div class="row" style="justify-content:space-between;margin-bottom:12px">
  <div>
    <h2 style="font-size:20px">Suggested transfers</h2>
    <p class="muted" style="margin:4px 0 0">The planner proposes. The validator decides what can be raised, using live headcount, leave and open allocations.</p>
  </div>
  <span class="small muted"><?= count($result['proposals']) ?> open proposal<?= count($result['proposals']) === 1 ? '' : 's' ?> · <?= count($result['trace']) ?> steps · <?= $totalMs ?> ms</span>
</div>

<?php if ($result['proposals'] === []): ?>
  <div class="card empty">No open proposals. Either every proposal has been raised or no site has spare manpower for a shortfall. Check <a href="<?= url_to('transfers') ?>">transfer requests</a>.</div>
<?php endif ?>

<?php foreach ($result['proposals'] as $p): ?>
  <?= view('planner/_proposal_card', ['p' => $p, 'canRaise' => $canRaise]) ?>
<?php endforeach ?>
