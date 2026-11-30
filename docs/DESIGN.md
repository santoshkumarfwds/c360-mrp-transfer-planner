# Design note – C360 MRP Transfer Planner (CI4 build)

## 1. Locking: one open transfer per worker

A transfer holds its workers from the moment it is raised until it completes or is rejected.
Three layers protect that, and only the last two are needed for correctness.

| Layer | What | When it acts | If it is unavailable |
|---|---|---|---|
| 0. Redis | `SET mrp:lock:worker:{id} <token> NX PX 30000` for every worker, sorted by id; released with a compare-and-delete Lua script | Before any database work; a collision returns `409 WORKERS_LOCKED` at once | Skipped with a warning log. Nothing else changes |
| 1. MySQL row locks | In one transaction: `SELECT … FOR UPDATE` on the source and destination `deployment_plans` rows, then on the `workers` rows | Overlapping raises queue up; the second one re-runs the validator and sees the first one's holds | Not optional |
| 2. Unique constraint | `transfer_workers.active_worker_id` is `UNIQUE`. It holds the worker id while the transfer is open and becomes `NULL` on completion or rejection (MySQL has no partial index; `NULL`s don't collide) | Even a code path that skipped the locks cannot insert a second open hold; the duplicate key maps to `409 WORKERS_LOCKED` | Not optional |

**Lock order** is always plan rows → worker rows (and Redis before both), so concurrent raises cannot deadlock.
Locking the plan rows also closes a gap the prototype had: two raises with *different* workers going to
the same site and trade could each pass the "destination not overfilled" rule. The rule now counts workers
already inbound in open transfers, and the plan-row lock serialises those raises.

**Proof:** `tests/race/race-http.mjs` fires 20 parallel HTTP requests (JWT auth) that each ask for 3 of the
same 6 workers. At most two windows are disjoint, so exactly 2 succeed and 18 get `409`; the script then
checks the database for any worker with more than one open hold. It passes with Redis off, which is the
point: Redis is an optimisation, not the guarantee.

**Redis down:** `WorkerLock` catches the connection error, logs once, and returns "no conflict". Requests go
straight to layer 1. Latency under contention rises (the database queues the overlapping transactions)
but no invariant changes. Locks left by a crashed PHP process expire after the TTL.

## 2. Keeping the model from producing unsafe transfers

The model never writes. It proposes; deterministic PHP decides.

1. **Read-only tools.** Claude (`claude-opus-5-5`) gets `get_deployment_gaps`, `get_available_workers`
   and `get_site_distances`, all backed by the same models the UI uses. `get_available_workers` already
   excludes workers on leave or held, so the model starts from valid candidates.
2. **Structured hand-back.** Proposals come back through a `submit_proposals` tool with a JSON schema.
   The server resolves every project code, trade name and worker id against the database and **drops any
   proposal that references something that does not exist** (invented ids cannot get through).
   (`strict: true` is not used: the PHP SDK's schema model drops `additionalProperties`, which strict
   tools require, so the server-side check is the guarantee.)
3. **Validator on every proposal**, on display and again inside the raise transaction:
   `SOURCE_KEEPS_PLAN`, `TARGET_NOT_OVERFILLED` (with inbound), `TRADE_MATCH`, `WORKER_AVAILABLE`,
   `NOT_IN_OPEN_TRANSFER`, `DISTANCE_GUIDELINE` (warning only). P3/P5/P6 in the seed are blocked by data,
   whatever the model's reasoning says. A feature test injects a "model" that insists on an unsafe move
   and checks it is blocked.
4. **Fallback.** Missing key, API error, refusal (`stop_reason: refusal`, with server-side fallbacks
   enabled), `max_tokens`, more than 8 turns, the 90-second deadline, or no `submit_proposals` call → the
   rule-based planner runs and the response carries `engine: "rules"` and `fallback: "<reason>"`.
   Suggestions never return 503.
5. **Observability.** One log line per model call with stop reason, input/output/cache-read tokens and
   latency. The tool definitions and system prompt are byte-stable and the last tool carries
   `cache_control`, so repeated runs can hit the prompt cache.

## 3. Scaling to 40 projects

- **Data volume** stays small: 40 projects × ~10 trades × 52 weeks ≈ 21k plan rows; deployed counts are one
  grouped query on an indexed `(project_id, trade_id, status)`. The matrix becomes a scrollable table
  or a per-region filter in the UI.
- **Gap cache:** cache `GapService::forWeek()` per week in Redis/CI cache and invalidate on transfer
  completion (the only event that changes deployed counts) and on plan edits.
- **Planner input size:** with 40 sites the gaps tool returns ~400 cells, still small. Distances should
  come from coordinates (haversine or a routing service) rather than a hand-kept pair table, and the
  tool should return only pairs within a radius of short sites. `get_available_workers` already pages
  (`limit` ≤ 50).
- **Contention:** locks are per worker and per plan cell, so planners working on different trades or sites
  do not block each other. The single hot row is the transfer number counter in `settings`; move it to a
  dedicated sequence table (or Redis `INCR` with a DB fallback) if raise volume grows.
- **Approvals:** with more sites, a PM may cover several projects (already supported by
  `project_managers`), and notifications (email/Teams) on "awaiting you" become worth adding.
- **Runtime:** PHP-FPM behind Nginx, several app instances sharing MySQL and Redis; the app is stateless apart
  from sessions, which move to the database or Redis handler.
