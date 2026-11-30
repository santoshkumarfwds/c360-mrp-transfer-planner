import { useCallback, useEffect, useState } from "react";
import { api, ApiError } from "../api";
import { useAuth } from "../auth";
import { GapBadge, Icon, Spinner, useToast } from "../components/ui";
import ProposalCard from "../components/ProposalCard";
import type { Gaps, Suggestions, Transfer, Week } from "../types";

const ENGINE: Record<Suggestions["engine"], string> = {
  demo: "Demo proposals",
  rules: "Rule-based planner",
  llm: "Claude planner",
};

export default function GapsPage() {
  const { can } = useAuth();
  const toast = useToast();
  const [weeks, setWeeks] = useState<Week[]>([]);
  const [week, setWeek] = useState<string>("");
  const [gaps, setGaps] = useState<Gaps | null>(null);
  const [sugg, setSugg] = useState<Suggestions | null>(null);
  const [live, setLive] = useState(false);
  const [planning, setPlanning] = useState(false);
  const [raising, setRaising] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const canPlan = can("planner", "admin");

  useEffect(() => {
    api<{ current: string | null; weeks: Week[] }>("mrp/weeks")
      .then((r) => {
        setWeeks(r.weeks);
        setWeek(r.current ?? r.weeks[0]?.code ?? "");
      })
      .catch((e) => setError(String(e)));
  }, []);

  const loadGaps = useCallback(() => {
    if (!week) return;
    api<Gaps>(`mrp/gaps?week=${encodeURIComponent(week)}`).then(setGaps).catch((e) => setError(String(e)));
  }, [week]);

  useEffect(() => {
    setSugg(null);
    loadGaps();
  }, [loadGaps]);

  async function suggest() {
    setPlanning(true);
    try {
      setSugg(await api<Suggestions>("mrp/suggestions", { body: { week, live: live ? 1 : 0 } }));
    } catch (e) {
      toast(String(e), "bad");
    } finally {
      setPlanning(false);
    }
  }

  async function raise(proposalId: number) {
    setRaising(proposalId);
    try {
      const r = await api<{ message: string; transfer: Transfer }>("mrp/transfers", { body: { proposal_id: proposalId } });
      toast(r.message);
      setSugg((s) => (s ? { ...s, proposals: s.proposals.filter((p) => p.id !== proposalId) } : s));
      loadGaps();
    } catch (e) {
      toast(e instanceof ApiError ? e.toString() : String(e), "bad");
    } finally {
      setRaising(null);
    }
  }

  const current = weeks.find((w) => w.code === week);
  const cell = (project: string, trade: string) => gaps?.cells.find((c) => c.project === project && c.trade === trade);

  return (
    <>
      <div className="page-head">
        <div>
          <h1>Deployment gaps</h1>
          <p>
            Deployed against required headcount for {current?.label.toLowerCase() ?? "the week"}. Red is a shortfall, amber is manpower above plan that could move.
          </p>
        </div>
        <div className="row">
          <select className="select" aria-label="Week" value={week} onChange={(e) => setWeek(e.target.value)}>
            {weeks.map((w) => (
              <option key={w.code} value={w.code}>
                {w.label}
              </option>
            ))}
          </select>
          {canPlan && (
            <>
              <label className="small muted row" style={{ gap: 6 }} title="Skip the seeded demo proposals and run the Claude planner (rule-based fallback if unavailable)">
                <input type="checkbox" checked={live} onChange={(e) => setLive(e.target.checked)} /> Live planner
              </label>
              <button className="btn btn-primary" type="button" onClick={suggest} disabled={planning || !week}>
                {planning ? <><Spinner /> Planning</> : <><Icon name="spark" /> Suggest transfers</>}
              </button>
            </>
          )}
        </div>
      </div>

      {error && <div className="alert">{error}</div>}

      {gaps && (
        <>
          <div className="strip">
            <div><b>{gaps.kpis.short}</b><span>Workers short across sites</span></div>
            <div><b>{gaps.kpis.over}</b><span>Workers above plan</span></div>
            <div><b>{gaps.kpis.awaiting}</b><span>Transfers awaiting approval</span></div>
            <div><b>{gaps.kpis.held}</b><span>Workers held by open transfers</span></div>
          </div>

          <div className="card tw">
            <table className="t">
              <thead>
                <tr>
                  <th>Trade</th>
                  {gaps.projects.map((p) => (
                    <th key={p.code}>
                      {p.name}
                      <div className="small muted" style={{ fontWeight: 400 }}>{p.location}</div>
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {gaps.trades.map((t) => (
                  <tr key={t}>
                    <td><b style={{ fontWeight: 500 }}>{t}</b></td>
                    {gaps.projects.map((p) => {
                      const c = cell(p.code, t)!;
                      return (
                        <td key={p.code}>
                          <div className="row" style={{ gap: 8, flexWrap: "nowrap" }}>
                            <span style={{ fontVariantNumeric: "tabular-nums" }}>
                              {c.deployed} <span className="muted">/ {c.required}</span>
                            </span>
                            <GapBadge delta={c.delta} />
                          </div>
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}

      {sugg && (
        <div style={{ marginTop: 24 }}>
          <div className="card" style={{ marginBottom: 20 }}>
            <div className="card-h">
              <h2>Planning assistant</h2>
              <span className="badge gold">{ENGINE[sugg.engine]}</span>
            </div>
            <div className="card-b">
              {sugg.fallback && (
                <div className="small" style={{ marginBottom: 8, color: "hsl(var(--warn))" }}>
                  <Icon name="alert" size={14} /> Fallback used: {sugg.fallback}
                </div>
              )}
              {sugg.trace.map((s, i) => (
                <div key={i} className="row small trace-row">
                  <span className="badge ok ms"><Icon name="check" size={12} /> {s.ms} ms</span>
                  <code>{s.tool}</code>
                  <span className="muted">{JSON.stringify(s.args ?? {})}</span>
                </div>
              ))}
            </div>
          </div>

          <div className="row" style={{ justifyContent: "space-between", marginBottom: 12 }}>
            <div>
              <h2 style={{ fontSize: 20 }}>Suggested transfers</h2>
              <p className="muted" style={{ margin: "4px 0 0" }}>
                The planner proposes. The validator decides what can be raised, using live headcount, leave and open allocations.
              </p>
            </div>
            <span className="small muted">
              {sugg.proposals.length} open proposal{sugg.proposals.length === 1 ? "" : "s"} · {sugg.trace.reduce((a, s) => a + s.ms, 0)} ms
            </span>
          </div>

          {sugg.proposals.length === 0 && (
            <div className="card empty">
              No open proposals. Either every proposal has been raised or no site has spare manpower for a shortfall. Check <a href="#/transfers">transfer requests</a>.
            </div>
          )}
          {sugg.proposals.map((p) => (
            <ProposalCard key={p.id} p={p} canRaise={canPlan} raising={raising === p.id} onRaise={() => raise(p.id)} />
          ))}
        </div>
      )}
    </>
  );
}
