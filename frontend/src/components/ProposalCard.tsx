import { Icon, Spinner } from "./ui";
import type { Proposal } from "../types";

const plural = (trade: string, n: number) => trade.toLowerCase() + (n === 1 ? "" : "s");

export default function ProposalCard({ p, canRaise, raising, onRaise }: { p: Proposal; canRaise: boolean; raising: boolean; onRaise: () => void }) {
  const n = p.workers.length;

  return (
    <div className="card" style={{ marginBottom: 14 }} data-proposal={p.code}>
      <div className="card-h">
        <div>
          <h2>
            {n} {plural(p.trade, n)} from {p.from_name} to {p.to_name}
          </h2>
          <div className="small muted" style={{ marginTop: 2 }}>
            {p.code} · {p.reason}
          </div>
        </div>
        {p.approvable ? (
          <span className="badge ok">
            <span className="dot" />
            Can be raised
          </span>
        ) : (
          <span className="badge bad">
            <span className="dot" />
            Blocked by validator
          </span>
        )}
      </div>
      <div className="card-b">
        <div className="grid2" style={{ gap: 24 }}>
          <div>
            {p.checks.map((c) => (
              <div key={c.rule} className="row" title={c.rule} style={{ gap: 10, flexWrap: "nowrap", alignItems: "flex-start", padding: "3px 0" }}>
                <span style={{ width: 16, height: 16, flex: "none", marginTop: 2, display: "grid", color: `hsl(var(--${!c.passed ? "bad" : c.warn ? "warn" : "ok"}))` }}>
                  <Icon name={!c.passed ? "x" : c.warn ? "alert" : "check"} />
                </span>
                <div>
                  <div style={{ fontWeight: 500, fontSize: 13 }}>{c.label}</div>
                  <div className="small muted">{c.detail}</div>
                </div>
              </div>
            ))}
          </div>
          <div>
            <div className="small muted" style={{ marginBottom: 6 }}>
              Workers
            </div>
            {p.workers.slice(0, 5).map((w) => (
              <div key={w.code} className="row small" style={{ justifyContent: "space-between", padding: "3px 0", borderBottom: "1px solid hsl(var(--border))" }}>
                <span>
                  {w.code} {w.name}
                </span>
                <span className="muted">
                  {w.on_leave ? <span className="badge bad">On leave</span> : w.trade !== p.trade ? <span className="badge bad">{w.trade}</span> : w.trade}
                </span>
              </div>
            ))}
            {n > 5 && (
              <div className="small muted" style={{ paddingTop: 6 }}>
                and {n - 5} more
              </div>
            )}
            {canRaise && (
              <div className="row" style={{ marginTop: 14 }}>
                <button className="btn btn-primary btn-sm" type="button" disabled={!p.approvable || raising} onClick={onRaise}>
                  {raising ? <><Spinner /> Raising</> : "Raise transfer"}
                </button>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
