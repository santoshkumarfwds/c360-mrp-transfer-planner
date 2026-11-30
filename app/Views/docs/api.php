<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$rows = [
    ['POST', '/api/auth/login', 'Employee ID and password. Returns a JWT with roles <code>planner</code>, <code>project_manager</code> (or <code>admin</code>).'],
    ['GET', '/api/mrp/gaps?week=2026-W49', 'Matrix of required, deployed and delta per project and trade, plus KPIs.'],
    ['POST', '/api/mrp/suggestions', 'Runs the planner for a week (<code>live=1</code> skips the week-49 demo batch). Returns proposals, validator checks, the engine used and a tool-call trace.'],
    ['POST', '/api/mrp/transfers', 'Raises a transfer from <code>proposal_id</code> or an explicit worker list (<code>week, from, to, trade, worker_ids[]</code>).'],
    ['GET', '/api/mrp/transfers?status=open', 'Lists transfers with status and current approver.'],
    ['POST', '/api/mrp/transfers/{id}/approve', 'Approves as the caller’s role. Moves headcount on the final step.'],
    ['POST', '/api/mrp/transfers/{id}/reject', 'Rejects with a required reason and releases holds.'],
    ['GET', '/api/mrp/transfers/{id}/audit', 'Ordered audit entries.'],
];
?>
<article class="doc">
  <h1>API contract</h1>
  <p class="lede">Authenticate with <code>Authorization: Bearer &lt;jwt&gt;</code> from <code>/api/auth/login</code>, or with the browser session cookie plus the CSRF header. <code>{id}</code> is the numeric transfer id.</p>
  <div class="card tw"><table class="t"><thead><tr><th>Method</th><th>Path</th><th>Purpose</th></tr></thead><tbody>
    <?php foreach ($rows as [$m, $p, $d]): ?>
      <tr><td><span class="method m-<?= strtolower($m) ?>"><?= $m ?></span></td><td><code><?= esc($p) ?></code></td><td><?= $d ?></td></tr>
    <?php endforeach ?>
  </tbody></table></div>

  <h2>Suggestion response</h2>
<pre>{
  "week": "2026-W49",
  "engine": "llm",               // "llm", "rules" (fallback) or "demo"
  "fallback": null,              // why rules ran, e.g. "ANTHROPIC_API_KEY is not set"
  "batchId": 7,
  "proposals": [{
    "id": 3, "code": "P3",
    "from": "ONE", "to": "SEA", "trade": "Steel fixer",
    "workerIds": ["W-11760", "..."],
    "reason": "string",
    "approvable": false,
    "checks": [
      { "rule": "SOURCE_KEEPS_PLAN", "label": "Source stays at or above plan",
        "passed": false, "warn": false,
        "detail": "Sobha One would drop to 49 against 55 required (6 short)" }
    ]
  }],
  "trace": [{ "tool": "get_deployment_gaps", "args": {}, "ms": 184 }]
}</pre>

  <h2>Validator rules</h2>
  <p><code>SOURCE_KEEPS_PLAN</code>, <code>TARGET_NOT_OVERFILLED</code>, <code>TRADE_MATCH</code>, <code>WORKER_AVAILABLE</code>, <code>NOT_IN_OPEN_TRANSFER</code>, <code>DISTANCE_GUIDELINE</code> (warning only; threshold in <code>settings.distance_threshold_km</code>).</p>

  <h2>Errors</h2>
  <div class="card tw"><table class="t"><thead><tr><th>Status</th><th>Code</th><th>When</th></tr></thead><tbody>
    <tr><td>401</td><td><code>UNAUTHENTICATED</code></td><td>Missing or expired token or session</td></tr>
    <tr><td>403</td><td><code>WRONG_APPROVER</code></td><td>Caller is not the PM for the step’s project</td></tr>
    <tr><td>403</td><td><code>FORBIDDEN</code></td><td>Role cannot do this (e.g. a PM raising a transfer)</td></tr>
    <tr><td>409</td><td><code>WORKERS_LOCKED</code></td><td>Workers held by another request or open transfer; body lists the worker ids</td></tr>
    <tr><td>409</td><td><code>INVALID_STATE</code></td><td>Approve or reject called out of order</td></tr>
    <tr><td>422</td><td><code>VALIDATION_FAILED</code></td><td>Fails a rule at raise time (always re-validated); body has the checks</td></tr>
    <tr><td>422</td><td><code>INVALID_INPUT</code></td><td>Malformed request</td></tr>
    <tr><td>503</td><td><code>PLANNER_UNAVAILABLE</code></td><td>Never returned: suggestions fall back to the rules engine</td></tr>
  </tbody></table></div>
</article>
<?= $this->endSection() ?>
