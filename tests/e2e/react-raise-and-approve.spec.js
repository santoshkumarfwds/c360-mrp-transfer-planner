// Full flow against the React app (public/app), which talks to the API with a JWT:
// raise P2 and P4, approve P2 as both PMs, reject P4.
import { test, expect } from "@playwright/test";
import { reactSignIn, reseed } from "./helpers.js";

test.beforeAll(reseed);

async function signIn(page, employeeId) {
  await reactSignIn(page, employeeId);
  await expect(page.getByRole("heading", { name: "Deployment gaps" })).toBeVisible();
}

const cell = (page, trade, col) => page.locator("table.t tbody tr", { hasText: trade }).locator("td").nth(col);

test("React app: raise, approve as both PMs, and reject", async ({ page }) => {
  await signIn(page, "SC10482");
  // Sobha One carpenters 80/70, Seahaven 54/65.
  await expect(cell(page, "Shuttering carpenter", 2)).toContainText("80");

  await page.getByRole("button", { name: "Suggest transfers" }).click();
  await expect(page.locator(".badge.gold")).toHaveText(/Demo proposals/);
  await expect(page.locator('[data-proposal="P3"]')).toContainText("Blocked by validator");
  await expect(page.locator('[data-proposal="P5"]')).toContainText("Blocked by validator");
  await expect(page.locator('[data-proposal="P6"]')).toContainText("Blocked by validator");

  await page.locator('[data-proposal="P2"]').getByRole("button", { name: "Raise transfer" }).click();
  await expect(page.locator("#toasts")).toContainText(/raised/);
  await expect(page.locator('[data-proposal="P2"]')).toHaveCount(0);

  await page.locator('[data-proposal="P4"]').getByRole("button", { name: "Raise transfer" }).click();
  await expect(page.locator("#toasts")).toContainText(/raised/);

  // Sending PM (Sobha One) approves P2; Seahaven-bound P4 is not theirs.
  await signIn(page, "SC20002");
  await page.getByRole("link", { name: "Transfer requests" }).click();
  const p2 = page.locator("tbody tr", { hasText: "shuttering carpenters" });
  await p2.getByRole("button", { name: "Approve as sending PM" }).click();
  await expect(page.locator("#toasts")).toContainText("approved by sending PM");

  // Receiving PM (Seahaven) completes P2.
  await signIn(page, "SC20003");
  await page.getByRole("link", { name: "Transfer requests" }).click();
  await page.locator("tbody tr", { hasText: "shuttering carpenters" }).getByRole("button", { name: "Approve as receiving PM" }).click();
  await expect(page.locator("#toasts")).toContainText("completed");
  await expect(page.locator("tbody tr", { hasText: "shuttering carpenters" })).toContainText("Completed");

  // Siniya PM rejects P4 with a reason.
  await signIn(page, "SC20004");
  await page.getByRole("link", { name: "Transfer requests" }).click();
  await page.locator("tbody tr", { hasText: "steel fixers" }).getByRole("button", { name: "Reject" }).click();
  await page.getByRole("dialog").getByRole("textbox").fill("Crew needed for pour on Tuesday");
  await page.getByRole("dialog").getByRole("button", { name: "Reject transfer" }).click();
  await expect(page.locator("#toasts")).toContainText("rejected");
  await expect(page.locator("tbody tr", { hasText: "steel fixers" })).toContainText("Crew needed for pour on Tuesday");

  // Gaps moved: Sobha One carpenters 80 -> 70, Seahaven 54 -> 64; nothing held.
  await page.getByRole("link", { name: "Deployment gaps" }).click();
  await expect(cell(page, "Shuttering carpenter", 2)).toContainText("70");
  await expect(cell(page, "Shuttering carpenter", 3)).toContainText("64");
  await expect(page.locator(".strip")).toContainText("0Workers held by open transfers");

  // History of the completed transfer.
  await page.getByRole("link", { name: "Transfer requests" }).click();
  await page.locator("tbody tr", { hasText: "shuttering carpenters" }).getByRole("button", { name: "History" }).click();
  await expect(page.getByRole("dialog")).toContainText("10 workers moved to Sobha Seahaven");
});
