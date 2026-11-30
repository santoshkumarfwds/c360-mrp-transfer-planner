// Runs against the local XAMPP site with browsers already on Windows (no browser download):
// Google Chrome and Microsoft Edge. Each spec reseeds the database itself.
// Usage: cd tests/e2e && npm install && npx playwright test
//        npx playwright test --project=chrome     (one browser)
import { defineConfig } from "@playwright/test";

export default defineConfig({
  testDir: ".",
  timeout: 120_000,
  workers: 1,
  fullyParallel: false,
  use: {
    baseURL: process.env.MRP_BASE_URL ?? "http://localhost/c360-mrp/",
    headless: process.env.HEADED ? false : true,
    trace: "retain-on-failure",
  },
  projects: [
    { name: "chrome", use: { channel: "chrome" } },
    { name: "edge", use: { channel: "msedge" } },
  ],
  reporter: [["list"]],
});
