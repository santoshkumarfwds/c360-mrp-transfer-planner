# C360 MRP Transfer Planner – CodeIgniter 4 build

Finds manpower gaps across Sobha sites, proposes crew transfers (Claude with tool calling, or a
rule-based fallback), validates every proposal with six deterministic rules, and runs each transfer
through a two-step PM approval without ever double-allocating a worker.

Rebuilt from the HTML prototype `C360 MRP Transfer Planner.html`. Stack: **PHP 8.2, CodeIgniter 4.7,
MySQL/MariaDB (XAMPP), and a React 19 + TypeScript front end (Vite) in the Sobha Gold theme** that talks to
the JSON API with a JWT. The brief's Lumen/SQL Server/Docker/K8s stack was intentionally replaced; see
*Build notes* in the app and `docs/DESIGN.md`.

Two front ends share the same API and stylesheet:

| | URL | Auth |
|---|---|---|
| **React app** (main) | `/c360-mrp/` → `/c360-mrp/app/` | JWT from `POST /api/auth/login` |
| Server-rendered pages | `/c360-mrp/planner`, `/transfers`, `/docs/*` | Session + CSRF |

### React front end

```powershell
cd frontend
npm install
npm run build      # type-checks, then writes public/app (what Apache serves)
npm run dev        # http://localhost:5173/c360-mrp/app/ with the API proxied to XAMPP
```

Source: `frontend/src` – `api.ts` (JWT client), `auth.tsx`, `App.tsx` (shell, hash routes), `pages/Gaps.tsx`,
`pages/Transfers.tsx`, `pages/Login.tsx`, `components/`.

## Setup (Windows, XAMPP)

Requirements: XAMPP 8.2 (PHP 8.2 + MariaDB), Composer, Node 20+ (React build, e2e and race tests),
Google Chrome (for the Playwright test). In `C:\xampp\php\php.ini` enable `extension=intl` and `extension=zip`.

```powershell
cd C:\xampp\htdocs\c360-mrp
composer install
copy env .env          # then edit, see below
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE c360_mrp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE c360_mrp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php spark migrate
php spark db:seed DatabaseSeeder
```

Start Apache and MySQL from the XAMPP Control Panel and open **http://localhost/c360-mrp/**.
(Or, without Apache: `php spark serve` and use http://localhost:8080 after setting `app.baseURL`.)

**Reset to seed data:** `php spark migrate:refresh -f` then `php spark db:seed DatabaseSeeder`, or
*Clear demo data* on the Transfer requests page (development only).

### Seeded users (password `demo123`)

| Employee ID | Role |
|---|---|
| SC10482, SC10483 | Planner |
| SC20001 … SC20005 | PM of Hartland II, Sobha One, Seahaven, Siniya Island, Elwood |
| SC00001 | Admin |

## Environment variables (`.env`)

| Key | Purpose |
|---|---|
| `CI_ENVIRONMENT` | `development` locally (enables demo reset and the seed-users hint) |
| `app.baseURL`, `app.indexPage` | `http://localhost/c360-mrp/` and `''` |
| `database.default.*` | MySQL connection (`c360_mrp`) |
| `database.tests.*` | Test database (`c360_mrp_test`, wiped per test), `DBPrefix` empty |
| `jwt.secret`, `jwt.ttlSeconds` | HS256 secret (32+ chars) and lifetime for `POST /api/auth/login` |
| `ANTHROPIC_API_KEY` | Claude API key. Empty = rule-based planner with `fallback: "ANTHROPIC_API_KEY is not set"` |
| `anthropic.model`, `anthropic.deadlineSeconds` | Default `claude-opus-5-5`, `90` |
| `redis.host`, `redis.port`, `redis.lockTtlMs` | Optional Redis fast-path lock. Empty host = off; correctness does not depend on it |

## Tests

```powershell
php vendor\bin\phpunit tests                     # 49 tests (uses c360_mrp_test, wiped per test)
node tests\race\race-http.mjs 20                 # 20 parallel raises over HTTP with a JWT; needs a fresh seed
node tests\race\race-approve.mjs 5               # 10 approvals + 10 rejections at once, 5 rounds; reseeds itself
cd tests\e2e; npm install; npx playwright test   # 8 specs x Chrome and Edge; each spec reseeds
```

| Suite | Covers |
|---|---|
| `tests/unit/TransferValidatorTest` | The six rules, inbound workers, configurable distance threshold |
| `tests/feature/TransferWorkflowTest` | Raise, approve, reject, roles, state order, audit, headcount, 409/403/422 |
| `tests/feature/SuggestionEngineTest` | Demo / llm / rules engine choice; unsafe model proposal blocked |
| `tests/feature/LlmPlannerTest` | Real SDK + tool loop against a local fake Claude API (`tests/_support/fake_anthropic.php`): request shape, invented ids dropped, refusal / max_tokens / no submit / endless tools / HTTP 500 fall back |
| `tests/feature/ApiAuthTest` | JWT login, expired / tampered / foreign-secret tokens, roles, CSRF bypass for Bearer, failed-login limit |
| `tests/feature/DemoResetTest` | Clear demo data restores the seed, signs out, PMs refused |
| `tests/race/*` | No double allocation under parallel raises; consistent state under parallel approve/reject |
| `tests/e2e/*` | Both front ends end to end; 409 toast, login error, PM button rules, dark theme, phone width, demo reset |

Not covered: the live Claude API (needs a key), Redis (not installed), Firefox/Safari, and a code-coverage
percentage (needs Xdebug or PCOV).

`tests\race\race.ps1` is the raise race using parallel `php spark mrp:raise` processes.

CLI helpers: `php spark mrp:gaps 2026-W49`, `php spark mrp:validate 2026-W49`, `php spark mrp:raise …`.

## How it fits together

| Layer | Where |
|---|---|
| Routes, filters (`auth` session/JWT, `role`, `csrfweb`) | `app/Config/Routes.php`, `app/Filters` |
| Pages | `Planner`, `Transfers`, `Docs`, `Auth` controllers; views in `app/Views` |
| JSON API (`/api/auth/login`, `/api/mrp/*`) | `app/Controllers/Api` – contract on the *API contract* page |
| Gaps | `GapService` – required from `deployment_plans`, deployed counted from active `workers` |
| Validator (6 rules) | `TransferValidator` – pure `evaluate()` + data loader `validate()` |
| Planners | `SuggestionService` (demo / llm / rules) and `LlmPlanner` (Claude tools loop) |
| Workflow + locking | `TransferWorkflow`, `WorkerLock` (Redis), `UNIQUE(transfer_workers.active_worker_id)` |
| Schema and seed | `app/Database/Migrations`, `app/Database/Seeds` (`MrpSeedData` holds the prototype numbers) |

Week 49 has a seeded **demo batch** (P1–P6; P3, P5, P6 fail on purpose). Tick **Live planner** on the gaps
page (or send `live=1`) to run Claude / the rules planner instead.

## What I would do next

- Run the Claude planner against a real key and build a small eval of proposal quality (how many pass the
  validator, how much of the gap they close) before tuning the prompt or effort.
- Cache gaps per week and invalidate on transfer completion; move the transfer-number counter to its own table.
- Distances from site coordinates instead of the pair table.
- Notifications to the PM whose approval is pending.
- If the target stack is required: port services one-to-one to Lumen (they are framework-light), swap MySQL
  for SQL Server (`FOR UPDATE` → `UPDLOCK, ROWLOCK`; filtered unique index instead of the `active_worker_id`
  trick), add a Vue front end on the same JSON API, and a `docker-compose.yml` with SQL Server, Redis and PHP.

