// Fires N parallel POST /api/mrp/transfers over HTTP for overlapping workers and
// checks in the database that no worker is held by more than one open transfer.
//
// Usage (fresh seed; Apache + MySQL running):
//   node tests/race/race-http.mjs [requests=20] [baseUrl=http://localhost/c360-mrp]
//
// Each request asks for 3 of the same 6 Hartland II masons in a rotating window,
// so at most 2 can succeed (two disjoint windows); every other request must get
// 409 WORKERS_LOCKED.

import { execFileSync } from "node:child_process";

const N = Number(process.argv[2] ?? 20);
const BASE = (process.argv[3] ?? "http://localhost/c360-mrp").replace(/\/$/, "");
const MYSQL = process.env.MYSQL_BIN ?? "C:\\xampp\\mysql\\bin\\mysql.exe";
const workers = [10210, 10211, 10212, 10213, 10214, 10215].map((n) => `W-${n}`);

const login = await fetch(`${BASE}/api/auth/login`, {
  method: "POST",
  headers: { "Content-Type": "application/json" },
  body: JSON.stringify({ employee_id: "SC10482", password: process.env.MRP_PASSWORD ?? "demo123" }),
});
if (!login.ok) throw new Error(`login failed: ${login.status} ${await login.text()}`);
const { token } = await login.json();

const started = Date.now();
const results = await Promise.all(
  Array.from({ length: N }, async (_, i) => {
    const body = new URLSearchParams({ week: "2026-W49", from: "HTL2", to: "ELW", trade: "Mason" });
    [0, 1, 2].forEach((k) => body.append("worker_ids[]", workers[(i + k) % 6]));
    const r = await fetch(`${BASE}/api/mrp/transfers`, {
      method: "POST",
      headers: { Authorization: `Bearer ${token}`, "Content-Type": "application/x-www-form-urlencoded" },
      body,
    });
    const j = await r.json().catch(() => ({}));
    return { status: r.status, error: j.error, code: j.transfer?.code };
  }),
);

const tally = {};
for (const r of results) {
  const k = r.status === 201 ? "201 created" : `${r.status} ${r.error}`;
  tally[k] = (tally[k] ?? 0) + 1;
}
console.log(`Requests: ${N} in ${Date.now() - started} ms`);
for (const [k, v] of Object.entries(tally)) console.log(`  ${k}: ${v}`);

const sql =
  "SELECT w.code, COUNT(*) FROM transfer_workers tw JOIN workers w ON w.id = tw.worker_id " +
  `WHERE tw.active_worker_id IS NOT NULL AND w.code IN ('${workers.join("','")}') GROUP BY w.code`;
const rows = execFileSync(MYSQL, ["-u", "root", "c360_mrp", "-N", "-e", sql], { encoding: "utf8" })
  .trim().split(/\r?\n/).filter(Boolean).map((l) => l.split(/\s+/));
console.log("Open holds per worker:");
rows.forEach(([code, n]) => console.log(`  ${code} ${n}`));

const created = results.filter((r) => r.status === 201).length;
const unexpected = results.filter((r) => r.status !== 201 && !(r.status === 409 && r.error === "WORKERS_LOCKED"));
const doubled = rows.filter(([, n]) => Number(n) > 1);

if (doubled.length || unexpected.length || created < 1 || created > 2) {
  console.error("FAIL", { created, unexpected, doubled });
  process.exit(1);
}
console.log(`PASS: ${created} created, ${N - created} refused with 409, no worker held twice`);
