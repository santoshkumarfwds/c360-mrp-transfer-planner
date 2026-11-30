import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import path from "node:path";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const PHP = process.env.PHP_BIN ?? "C:\\xampp\\php\\php.exe";

export const PASSWORD = process.env.MRP_PASSWORD ?? "demo123";

/** Fresh schema and seed data, so each spec starts from the prototype numbers. */
export function reseed() {
  execFileSync(PHP, ["spark", "migrate:refresh", "-f"], { cwd: ROOT, stdio: "ignore" });
  execFileSync(PHP, ["spark", "db:seed", "DatabaseSeeder"], { cwd: ROOT, stdio: "ignore" });
}

/** Signs in to the React app (public/app). */
export async function reactSignIn(page, employeeId, password = PASSWORD) {
  await page.goto("app/");
  const out = page.getByRole("button", { name: "Sign out" });
  if (await out.isVisible().catch(() => false)) await out.click();
  await page.getByLabel("Employee ID").fill(employeeId);
  await page.locator("#pw").fill(password);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
}
