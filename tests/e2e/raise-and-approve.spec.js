// Raises P1 (12 masons, Hartland II -> Elwood) as the planner, approves it as the
// sending PM then the receiving PM, and checks the gaps moved.
import { test, expect } from "@playwright/test";
import { PASSWORD, reseed } from "./helpers.js";

test.beforeAll(reseed);

async function signIn(page, employeeId) {
  await page.goto("logout");
  await page.getByLabel("Employee ID").fill(employeeId);
  await page.locator("#pw").fill(PASSWORD);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page).toHaveURL(/planner/);
}

function cell(page, trade, column) {
  // column: 1-based project column after "Trade"
  return page.locator("table.t tbody tr", { hasText: trade }).locator("td").nth(column);
}

test("raise a transfer and approve it as both PMs", async ({ page }) => {
  // Planner: suggest and raise P1.
  await signIn(page, "SC10482");
  await expect(cell(page, "Mason", 1)).toContainText("134");
  await page.getByRole("button", { name: "Suggest transfers" }).click();

  const p1 = page.locator(".card", { hasText: "12 masons from Sobha Hartland II to Sobha Elwood" });
  await expect(p1).toContainText("Can be raised");
  await expect(page.locator(".card", { hasText: "12 steel fixers from Sobha One" })).toContainText("Blocked by validator");

  await p1.getByRole("button", { name: "Raise transfer" }).click();
  await expect(page.locator("#toasts")).toContainText(/TR-\d{4}-0042 raised/);
  await expect(page.locator(".strip")).toContainText("12Workers held by open transfers");

  // Sending PM (Hartland II).
  await signIn(page, "SC20001");
  await page.goto("transfers");
  await page.getByRole("button", { name: "Approve as sending PM" }).click();
  await expect(page.locator("#toasts")).toContainText("approved by sending PM");

  // Receiving PM (Elwood).
  await signIn(page, "SC20005");
  await page.goto("transfers");
  await page.getByRole("button", { name: "Approve as receiving PM" }).click();
  await expect(page.locator("#toasts")).toContainText("completed");
  await expect(page.locator("tbody tr").first()).toContainText("Completed");

  // Headcount moved: Hartland II masons 134 -> 122, Elwood 71 -> 83.
  await page.goto("planner");
  await expect(cell(page, "Mason", 1)).toContainText("122");
  await expect(cell(page, "Mason", 5)).toContainText("83");
  await expect(page.locator(".strip")).toContainText("0Workers held by open transfers");

  // History shows all three steps.
  await page.goto("transfers");
  await page.getByRole("button", { name: "History" }).first().click();
  const modal = page.getByRole("dialog");
  await expect(modal).toContainText("Raised from proposal P1");
  await expect(modal).toContainText("as sending PM");
  await expect(modal).toContainText("12 workers moved to Sobha Elwood");
});
