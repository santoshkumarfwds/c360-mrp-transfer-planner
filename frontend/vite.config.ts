import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

// Served by Apache from public/app (same origin as the API, so no CORS).
// `npm run dev` proxies API calls to the XAMPP site.
const BASE = "/c360-mrp/";

export default defineConfig({
  base: `${BASE}app/`,
  plugins: [react()],
  build: { outDir: "../public/app", emptyOutDir: true },
  server: {
    port: 5173,
    fs: { allow: [".."] }, // shared stylesheet lives in ../public/assets/css
    proxy: { [`${BASE}api`]: { target: "http://localhost", changeOrigin: true } },
  },
});
