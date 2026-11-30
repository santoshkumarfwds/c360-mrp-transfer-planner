import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../public/assets/css/app.css"; // the Sobha Gold theme shared with the CI4 views
import { AuthProvider } from "./auth";
import { ToastProvider } from "./components/ui";
import App from "./App";

createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <AuthProvider>
      <ToastProvider>
        <App />
      </ToastProvider>
    </AuthProvider>
  </StrictMode>,
);
