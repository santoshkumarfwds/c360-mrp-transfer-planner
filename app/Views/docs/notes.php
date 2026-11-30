<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$rows = [
    ['Login with demo password', 'Seeded users table with bcrypt hashes; session login for pages, JWT from <code>/api/auth/login</code> for API clients. Microsoft button is a stub.'],
    ['Gap numbers fixed in the page', 'Required from <code>deployment_plans</code>; deployed counted live from active <code>workers</code> by project and trade.'],
    ['Planning assistant returns fixed proposals', 'Claude (<code>claude-opus-5-5</code>) with four tools: gaps, available workers, site distances, submit_proposals. Rule-based planner when the key is missing or the call fails. Week 49 keeps the demo batch unless “Live planner” is ticked.'],
    ['Validator runs in the browser', 'PHP <code>TransferValidator</code> on the server for every suggestion and again under lock at raise time. Unit tested.'],
    ['“Simulate a second planner” shows a timeline', 'Optional Redis SET NX per worker, then MySQL row locks, then <code>UNIQUE(active_worker_id)</code>. Proven by a 20-request parallel script over HTTP.'],
    ['Approvals are buttons for any user', 'Server checks the caller is the PM of the sending, then receiving, project. Order enforced.'],
    ['History kept in the browser', 'Append-only <code>transfer_audits</code> with user, role, from/to status and note.'],
    ['Distance table hard-coded', '<code>site_distances</code> table; threshold and default in <code>settings</code>.'],
];
$diffs = [
    ['Lumen/Laravel', 'CodeIgniter 4.7'],
    ['Azure SQL Managed Instance', 'MySQL / MariaDB 10.4 (XAMPP)'],
    ['React or Vue', 'React 19 + TypeScript (Vite) at /app on the JWT API; server-rendered CI4 views kept as a second front end'],
    ['docker compose up', 'Local XAMPP; setup is two spark commands (see README)'],
    ['Kubernetes manifests', 'Not included'],
];
?>
<article class="doc">
  <h1>Build notes</h1>
  <p class="lede">What the prototype simulated and what this build does instead.</p>
  <div class="card tw"><table class="t"><thead><tr><th>In the prototype</th><th>In this build</th></tr></thead><tbody>
    <?php foreach ($rows as [$a, $b]): ?><tr><td><?= esc($a) ?></td><td><?= $b ?></td></tr><?php endforeach ?>
  </tbody></table></div>

  <h2>Stack differences from the brief</h2>
  <div class="card tw"><table class="t"><thead><tr><th>Brief</th><th>This build</th></tr></thead><tbody>
    <?php foreach ($diffs as [$a, $b]): ?><tr><td><?= esc($a) ?></td><td><?= esc($b) ?></td></tr><?php endforeach ?>
  </tbody></table></div>

  <h2>Things reviewers look for</h2>
  <ul>
    <li>P3 is unsafe on purpose; the validator blocks it however it was proposed.</li>
    <li>P5 includes a worker on leave and P6 a worker with the wrong trade; both are caught by data.</li>
    <li>After a transfer completes, suggestions reflect the new headcount.</li>
    <li>Rejecting a transfer releases its workers immediately.</li>
  </ul>
</article>
<?= $this->endSection() ?>
