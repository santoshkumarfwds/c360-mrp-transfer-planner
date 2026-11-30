// Fires 10 approvals and 10 rejections at the same transfer at once (as admin, who may
// act on any step) and checks that the state machine stayed consistent:
//   - only legal outcomes: approve+approve (Completed), approve+reject or reject (Rejected)
//   - every other request gets 409 INVALID_STATE
//   - audit has exactly one entry per successful step
//   - headcount moved once (Completed) or not at all (Rejected); no holds left
//
// Usage: node tests/race/race-approve.mjs [rounds=5]   (reseeds the database first)

import { execFileSync } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";

const ROUNDS = Number(process.argv[2] ?? 5);
const BASE = (process.env.MRP_BASE_URL ?? "http://localhost/c360-mrp").replace(/\/$/, "");
const PHP = process.env.PHP_BIN ?? "C:\\xampp\\php\\php.exe";
const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const PASSWORD = process.env.MRP_PASSWORD ?? "demo123";

function reseed() {
  execFileSync(PHP, ["spark", "migrate:refresh", "-f"], { cwd: ROOT, stdio: "ignore" });
  execFileSync(PHP, ["spark", "db:seed", "DatabaseSeeder"], { cwd: ROOT, stdio: "ignore" });
}

async function call(token, method, p, body) {
  const r = await fetch(`${BASE}/api/${p}`, {
    method,
    headers: { Authorization: `Bearer ${token}`, ...(body ? { "Content-Type": "application/x-www-form-urlencoded" } : {}) },
    body: body ? new URLSearchParams(body) : undefined,
  });
  return { status: r.status, json: await r.json().catch(() => ({})) };
}

async function login(id) {
  const r = await fetch(`${BASE}/api/auth/login`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ employee_id: id, password: PASSWORD }),
  });
  if (!r.ok) throw new Error(`login ${id}: ${r.status}`);
  return (await r.json()).token;
}

const masons = async (token, project) =>
  (await call(token, "GET", "mrp/gaps?week=2026-W49")).json.cells.find((c) => c.project === project && c.trade === "Mason").deployed;

let failures = 0;

// Log in once (login is limited to 5 attempts a minute); user ids survive reseeding, so tokens stay valid.
reseed();
const planner = await login("SC10482");
const admin = await login("SC00001");

for (let round = 1; round <= ROUNDS; round++) {
  if (round > 1) reseed();

  const sugg = await call(planner, "POST", "mrp/suggestions", { week: "2026-W49" });
  const p1 = sugg.json.proposals.find((p) => p.code === "P1");
  const raised = await call(planner, "POST", "mrp/transfers", { proposal_id: p1.id });
  const id = Number(raised.json.transfer.id);

  const calls = [
    ...Array.from({ length: 10 }, () => call(admin, "POST", `mrp/transfers/${id}/approve`, {}).then((r) => ({ kind: "approve", ...r }))),
    ...Array.from({ length: 10 }, () => call(admin, "POST", `mrp/transfers/${id}/reject`, { reason: "Race test" }).then((r) => ({ kind: "reject", ...r }))),
  ].sort(() => Math.random() - 0.5);
  const results = await Promise.all(calls);

  const ok = results.filter((r) => r.status === 200);
  const approvals = ok.filter((r) => r.kind === "approve").length;
  const rejects = ok.filter((r) => r.kind === "reject").length;
  const others = results.filter((r) => r.status !== 200 && !(r.status === 409 && r.json.error === "INVALID_STATE"));

  const list = (await call(admin, "GET", "mrp/transfers")).json;
  const status = list.find((t) => t.id === id).status;
  const audit = (await call(admin, "GET", `mrp/transfers/${id}/audit`)).json;
  const htl2 = await masons(admin, "HTL2");
  const elw = await masons(admin, "ELW");
  const held = (await call(admin, "GET", "mrp/gaps?week=2026-W49")).json.kpis.held;

  const legal =
    (approvals === 2 && rejects === 0 && status === "Completed" && htl2 === 122 && elw === 83) ||
    (approvals === 1 && rejects === 1 && status === "Rejected" && htl2 === 134 && elw === 71) ||
    (approvals === 0 && rejects === 1 && status === "Rejected" && htl2 === 134 && elw === 71);
  const pass = legal && others.length === 0 && audit.length === 1 + approvals + rejects && held === 0;

  console.log(
    `Round ${round}: ${approvals} approve + ${rejects} reject succeeded, ${results.length - ok.length} got 409 -> ${status}; ` +
      `audit ${audit.length}, HTL2 masons ${htl2}, ELW ${elw}, held ${held} ${pass ? "PASS" : "FAIL"}`,
  );
  if (!pass) {
    failures++;
    if (others.length) console.error("  unexpected:", others.map((r) => `${r.kind} ${r.status} ${r.json.error}`));
  }
}

reseed();
if (failures) {
  console.error(`FAIL: ${failures} of ${ROUNDS} rounds inconsistent`);
  process.exit(1);
}
console.log(`PASS: ${ROUNDS} rounds, state machine consistent under concurrent approve/reject`);
