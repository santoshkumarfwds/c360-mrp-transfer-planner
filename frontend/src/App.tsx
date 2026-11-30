import { useEffect, useState } from "react";
import { useAuth } from "./auth";
import { Icon, Logo, toggleTheme } from "./components/ui";
import Login from "./pages/Login";
import GapsPage from "./pages/Gaps";
import TransfersPage from "./pages/Transfers";

const ROUTES = {
  gaps: { label: "Deployment gaps", icon: "grid", Page: GapsPage },
  transfers: { label: "Transfer requests", icon: "swap", Page: TransfersPage },
} as const;
type RouteId = keyof typeof ROUTES;

function useHashRoute(): RouteId {
  const read = (): RouteId => {
    const id = location.hash.replace(/^#\/?/, "");
    return id in ROUTES ? (id as RouteId) : "gaps";
  };
  const [route, setRoute] = useState<RouteId>(read);
  useEffect(() => {
    const on = () => setRoute(read());
    window.addEventListener("hashchange", on);
    return () => window.removeEventListener("hashchange", on);
  }, []);
  return route;
}

export default function App() {
  const { user, role, signOut } = useAuth();
  const route = useHashRoute();

  if (!user) return <Login />;

  const { label, Page } = ROUTES[route];

  return (
    <div className="shell">
      <aside className="side">
        <div className="brand">
          <Logo small />
          <span className="app-name">MRP Transfer Planner</span>
        </div>
        <nav className="nav" aria-label="Main">
          <div className="nav-label">Planner</div>
          {(Object.keys(ROUTES) as RouteId[]).map((id) => (
            <a key={id} href={`#/${id}`} aria-current={id === route ? "page" : undefined}>
              <Icon name={ROUTES[id].icon} />
              <span>{ROUTES[id].label}</span>
            </a>
          ))}
        </nav>
        <div className="who">
          <strong>{user.name}</strong>
          <span>
            {user.employeeId} · {role?.replace("_", " ")}
          </span>
          <br />
          <button type="button" onClick={signOut}>
            Sign out
          </button>
        </div>
      </aside>
      <main className="main">
        <header className="top">
          <div className="crumb">
            C360 MRP / <b>{label}</b>
          </div>
          <div className="row">
            <button className="btn btn-ghost btn-sm" type="button" onClick={toggleTheme} aria-label="Switch light or dark theme">
              <Icon name="moon" size={16} />
            </button>
          </div>
        </header>
        <div className="view">
          <Page />
        </div>
      </main>
    </div>
  );
}
