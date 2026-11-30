import { useEffect, useState, type FormEvent } from "react";
import { useAuth } from "../auth";
import { ApiError } from "../api";
import { Icon, Logo, Spinner } from "../components/ui";

/** Drawn skyline stand-ins for the five login photos (from the prototype). */
function skyline(i: number): string {
  const p = (
    [
      ["#2b2440", "#c8875a", "#1a1622", "#f2c27a", 0],
      ["#5c8fb0", "#cfe3ea", "#2f4656", "#e9f2f5", 1],
      ["#05070d", "#1b2236", "#0b0e16", "#e8c271", 0],
      ["#9fc3dc", "#f4e6cf", "#5b6672", "#fff6e2", 0],
      ["#3c2a1c", "#e8a24e", "#2a1d13", "#ffd58a", 0],
    ] as const
  )[i];
  let seed = 7 + i * 31;
  const rnd = () => ((seed = (seed * 9301 + 49297) % 233280), seed / 233280);
  let s = `<svg viewBox="0 0 1200 800" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="g${i}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${p[0]}"/><stop offset="1" stop-color="${p[1]}"/></linearGradient></defs><rect width="1200" height="800" fill="url(#g${i})"/>`;
  let x = -20;
  const base = p[4] ? 640 : 700;
  while (x < 1220) {
    const w = 50 + rnd() * 90;
    let h = i === 0 ? 90 + rnd() * 130 : 160 + rnd() * 380;
    if (i === 4 && x > 480 && x < 640) h = 560;
    s += `<rect x="${x.toFixed(0)}" y="${(base - h).toFixed(0)}" width="${w.toFixed(0)}" height="${(h + 200).toFixed(0)}" fill="${p[2]}" opacity="${(0.82 + rnd() * 0.18).toFixed(2)}"/>`;
    for (let wy = base - h + 16; wy < base - 10; wy += 22)
      for (let wx = x + 10; wx < x + w - 12; wx += 16)
        if (rnd() > (i === 2 ? 0.55 : 0.82)) s += `<rect x="${wx.toFixed(0)}" y="${wy.toFixed(0)}" width="7" height="10" fill="${p[3]}" opacity="${i === 2 ? 0.85 : 0.5}"/>`;
    x += w + 6 + rnd() * 30;
  }
  if (p[4]) s += '<rect y="640" width="1200" height="160" fill="#2f5c74" opacity=".85"/><rect y="640" width="1200" height="4" fill="#e9f2f5" opacity=".5"/>';
  return s + "</svg>";
}
const SLIDES = [0, 1, 2, 3, 4].map(skyline);

export default function Login() {
  const { signIn } = useAuth();
  const [employeeId, setEmployeeId] = useState("");
  const [password, setPassword] = useState("");
  const [show, setShow] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [slide, setSlide] = useState(0);

  useEffect(() => {
    const t = setInterval(() => setSlide((s) => (s + 1) % 5), 6000);
    return () => clearInterval(t);
  }, []);

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!employeeId.trim()) return setError("Enter your Employee ID.");
    setBusy(true);
    setError(null);
    try {
      await signIn(employeeId.trim().toUpperCase(), password);
    } catch (err) {
      setError(err instanceof ApiError && err.status === 401 ? "Employee ID or password is incorrect." : String(err));
      setBusy(false);
    }
  }

  return (
    <div className="login">
      <section className="slides" aria-hidden="true">
        {SLIDES.map((svg, i) => (
          <div key={i} className={`slide${i === slide ? " on" : ""}`} dangerouslySetInnerHTML={{ __html: svg }} />
        ))}
        <div className="slide-copy">
          <Logo />
          <p>Move the right crews to the right sites, before the gap shows up on the programme.</p>
          <div className="bars">
            {SLIDES.map((_, i) => (
              <span key={`${i}-${i === slide ? slide : "x"}`} className={i === slide ? "on" : ""} />
            ))}
          </div>
        </div>
      </section>
      <section className="signin">
        <div className="signin-card">
          <Logo small />
          <div className="app-name">MRP Transfer Planner</div>
          <h1>Welcome back</h1>
          <p className="muted" style={{ margin: 0 }}>
            Sign in to continue.
          </p>
          <form onSubmit={submit} noValidate>
            <label className="field">
              <span>Employee ID</span>
              <input className="input" value={employeeId} onChange={(e) => setEmployeeId(e.target.value)} autoComplete="username" placeholder="e.g. SC10482" maxLength={20} autoFocus />
            </label>
            <label className="field">
              <span>Password</span>
              <div className="pw">
                <input className="input" id="pw" type={show ? "text" : "password"} value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" />
                <button type="button" onClick={() => setShow(!show)} aria-label={show ? "Hide password" : "Show password"}>
                  <Icon name={show ? "eyeOff" : "eye"} size={17} />
                </button>
              </div>
            </label>
            {error && (
              <div className="alert" role="alert">
                {error}
              </div>
            )}
            <button className="btn btn-primary btn-block" style={{ marginTop: 20 }} type="submit" disabled={busy}>
              {busy ? <><Spinner /> Signing in</> : "Sign in"}
            </button>
          </form>
          <div className="or">or</div>
          <button className="btn btn-outline btn-block" type="button" onClick={() => setError("Microsoft sign-in is not configured in this local build. Use your Employee ID.")}>
            <span className="ms-mark" aria-hidden="true">
              <i style={{ background: "#f25022" }} />
              <i style={{ background: "#7fba00" }} />
              <i style={{ background: "#00a4ef" }} />
              <i style={{ background: "#ffb900" }} />
            </span>{" "}
            Sign in with Microsoft
          </button>
          {import.meta.env.DEV || location.hostname === "localhost" ? (
            <p className="muted small" style={{ marginTop: 22 }}>
              Local seed users, password <code>demo123</code>: planner <code>SC10482</code>, PMs <code>SC20001</code> (Hartland II) to <code>SC20005</code> (Elwood), admin <code>SC00001</code>.
            </p>
          ) : null}
        </div>
      </section>
    </div>
  );
}
