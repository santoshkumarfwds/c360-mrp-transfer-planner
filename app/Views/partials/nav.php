<?php
$groups = [
    'Planner' => [
        ['planner', 'Deployment gaps', 'grid', url_to('planner')],
        ['transfers', 'Transfer requests', 'swap', url_to('transfers')],
    ],
    'Assignment' => [
        ['brief', 'Assignment brief', 'doc', site_url('docs/brief')],
        ['api', 'API contract', 'plug', site_url('docs/api')],
        ['notes', 'Build notes', 'wrench', site_url('docs/notes')],
    ],
];
?>
<nav class="nav" aria-label="Main">
  <?php foreach ($groups as $label => $items): ?>
    <div class="nav-label"><?= esc($label) ?></div>
    <?php foreach ($items as [$id, $text, $ic, $href]): ?>
      <a href="<?= $href ?>"<?= $nav === $id ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= esc($text) ?></span></a>
    <?php endforeach ?>
  <?php endforeach ?>
</nav>
