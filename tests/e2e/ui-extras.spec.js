// UI behaviour beyond the happy path: error toasts from the server, login errors,
// dark theme, phone-size layout, and "Clear demo data".
import { test, expect } from "@playwright/test";
import { PASSWORD, reactSignIn, reseed } from "./helpers.js";

test.beforeEach(reseed);

test("React: wrong password shows an error and stays on login", async ({ page }) => {
  await reactSignIn(page, "SC10482", "not-the-password");
  await expect(page.getByRole("alert")).toHaveText("Employee ID or password is incorrect.");
  await expect(page.getByRole("heading", { name: "Welcome back" })).toBeVisible();
});

test("React: second planner raising the same workers gets a 409 toast", async ({ browser }) => {
  const a = await (await browser.newContext()).newPage();
  const b = await (await browser.newContext()).newPage();

  for (const [page, id] of [[a, "SC10482"], [b, "SC10483"]]) {
    await reactSignIn(page, id);
    await page.getByRole("button", { name: "Suggest transfers" }).click();
    await expect(page.locator('[data-proposal="P1"]')).toContainText("Can be raised");
  }

  await a.locator('[data-proposal="P1"]').getByRole("button", { name: "Raise transfer" }).click();
  await expect(a.locator("#toasts")).toContainText("raised");

  // B still sees P1 (stale screen) and tries to raise it: the server refuses.
  await b.locator('[data-proposal="P1"]').getByRole("button", { name: "Raise transfer" }).click();
  await expect(b.locator("#toasts .toast.bad")).toContainText("409 WORKERS_LOCKED");
  await expect(b.locator("#toasts .toast.bad")).toContainText("W-10210");
});

test("React: a PM is not offered another project's approval step", async ({ browser }) => {
  const planner = await (await browser.newContext()).newPage();
  await reactSignIn(planner, "SC10482");
  await planner.getByRole("button", { name: "Suggest transfers" }).click();
  await planner.locator('[data-proposal="P1"]').getByRole("button", { name: "Raise transfer" }).click();
  await expect(planner.locator("#toasts")).toContainText("raised");

  // Elwood PM is the receiving PM: no button while it awaits the sending PM.
  const elwood = await (await browser.newContext()).newPage();
  await reactSignIn(elwood, "SC20005");
  await elwood.getByRole("link", { name: "Transfer requests" }).click();
  const row = elwood.locator("tbody tr", { hasText: "masons" });
  await expect(row).toContainText("Waiting for PM Hartland II");
  await expect(row.getByRole("button", { name: /Approve/ })).toHaveCount(0);
});

test("React: dark theme toggles and persists", async ({ page }) => {
  await reactSignIn(page, "SC10482");
  await expect(page.getByRole("heading", { name: "Deployment gaps" })).toBeVisible();
  const before = await page.evaluate(() => document.documentElement.dataset.theme ?? "");
  await page.getByRole("button", { name: "Switch light or dark theme" }).click();
  const after = await page.evaluate(() => document.documentElement.dataset.theme);
  expect(after).not.toBe(before);
  await page.reload();
  expect(await page.evaluate(() => document.documentElement.dataset.theme)).toBe(after);
});

test("React: usable at phone width", async ({ browser }) => {
  const page = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await reactSignIn(page, "SC20001");
  await expect(page.getByRole("heading", { name: "Deployment gaps" })).toBeVisible();
  await expect(page.getByRole("link", { name: "Transfer requests" })).toBeVisible();
  // The page itself must not scroll sideways; the wide matrix scrolls inside its card.
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow).toBeLessThanOrEqual(1);
  await page.getByRole("link", { name: "Transfer requests" }).click();
  await expect(page.getByRole("heading", { name: "Transfer requests" })).toBeVisible();
});

test("Server pages: Clear demo data resets everything and signs out", async ({ page }) => {
  await page.goto("logout");
  await page.getByLabel("Employee ID").fill("SC10482");
  await page.locator("#pw").fill(PASSWORD);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await page.getByRole("button", { name: "Suggest transfers" }).click();
  await page.locator(".card", { hasText: "12 masons from Sobha Hartland II" }).getByRole("button", { name: "Raise transfer" }).click();
  await expect(page.locator("#toasts")).toContainText("raised");

  await page.goto("transfers");
  await expect(page.locator("tbody tr")).toHaveCount(1);
  await page.getByRole("button", { name: "Clear demo data" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Clear demo data" }).click();
  await expect(page).toHaveURL(/login/, { timeout: 60_000 });

  await page.getByLabel("Employee ID").fill("SC10482");
  await page.locator("#pw").fill(PASSWORD);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await page.goto("transfers");
  await expect(page.getByText("No transfers yet")).toBeVisible();
});
