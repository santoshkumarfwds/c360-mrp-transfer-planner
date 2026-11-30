import { useCallback, useEffect, useState } from "react";
import { api, ApiError } from "../api";
import { useAuth } from "../auth";
import { Modal, Spinner, StatusBadge, useToast } from "../components/ui";
import type { AuditEntry, Transfer } from "../types";

const FILTERS = [
  ["", "All"],
  ["open", "Open"],
  ["Completed", "Completed"],
  ["Rejected", "Rejected"],
] as const;

const plural = (trade: string, n: number) => trade.toLowerCase() + (n === 1 ? "" : "s");
const fmt = (s: string) => new Date(s.replace(" ", "T")).toLocaleString("en-GB", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" });

export default function TransfersPage() {
  const { user, role } = useAuth();
  const toast = useToast();
  const [status, setStatus] = useState("");
  const [rows, setRows] = useState<Transfer[] | null>(null);
  const [busy, setBusy] = useState<number | null>(null);
  const [rejecting, setRejecting] = useState<Transfer | null>(null);
  const [history, setHistory] = useState<{ t: Transfer; entries: AuditEntry[] } | null>(null);

  const load = useCallback(() => {
    api<Transfer[]>(`mrp/transfers${status ? `?status=${encodeURIComponent(status)}` : ""}`)
      .then(setRows)
      .catch((e) => toast(String(e), "bad"));
  }, [status, toast]);

  useEffect(load, [load]);

  // Mirrors the server rule; the server still decides.
  const isApprover = (t: Transfer) => role === "admin" || (t.currentApprover?.users.some((u) => u.employeeId === user?.employeeId) ?? false);
  const canReject = (t: Transfer) => t.currentApprover !== null && (isApprover(t) || t.createdBy === user?.employeeId);

  async function approve(t: Transfer) {
    setBusy(t.id);
    try {
      const r = await api<{ message: string }>(`mrp/transfers/${t.id}/approve`, { method: "POST", body: {} });
      toast(r.message);
      load();
    } catch (e) {
      toast(e instanceof ApiError ? e.toString() : String(e), "bad");
    } finally {
      setBusy(null);
    }
  }

  async function openHistory(t: Transfer) {
    try {
      setHistory({ t, entries: await api<AuditEntry[]>(`mrp/transfers/${t.id}/audit`) });
    } catch (e) {
      toast(String(e), "bad");
    }
  }

  return (
    <>
      <div className="page-head">
        <div>
          <h1>Transfer requests</h1>
          <p>Each transfer needs the sending project manager, then the receiving project manager. Headcount moves only when both approve.</p>
        </div>
        <select className="select" aria-label="Status" value={status} onChange={(e) => setStatus(e.target.value)}>
          {FILTERS.map(([v, l]) => (
            <option key={v} value={v}>
              {l}
            </option>
          ))}
        </select>
      </div>

      {rows === null ? (
        <div className="card empty"><Spinner /></div>
      ) : rows.length === 0 ? (
        <div className="card empty">
          No transfers{status ? " with this status" : " yet"}. Open <a href="#/gaps">deployment gaps</a> and ask for suggestions.
        </div>
      ) : (
        <div className="card tw">
          <table className="t">
            <thead>
              <tr><th>Request</th><th>Workers</th><th>From</th><th>To</th><th>Status</th><th /></tr>
            </thead>
            <tbody>
              {rows.map((t) => (
                <tr key={t.id}>
                  <td>
                    <b style={{ fontWeight: 600 }}>{t.code}</b>
                    <div className="small muted">{fmt(t.createdAt)}</div>
                  </td>
                  <td>{t.workerCount} {plural(t.trade, t.workerCount)}</td>
                  <td>{t.from}</td>
                  <td>{t.to}</td>
                  <td>
                    <StatusBadge status={t.status} />
                    {t.rejectReason && <div className="small muted">{t.rejectReason}</div>}
                    {t.currentApprover && !isApprover(t) && (
                      <div className="small muted">Waiting for {t.currentApprover.users.map((u) => u.name).join(", ") || t.currentApprover.role}</div>
                    )}
                  </td>
                  <td>
                    <div className="row" style={{ flexWrap: "nowrap" }}>
                      {t.currentApprover && isApprover(t) && (
                        <button className="btn btn-primary btn-sm" type="button" disabled={busy === t.id} onClick={() => approve(t)}>
                          {busy === t.id ? <><Spinner /> Approving</> : `Approve as ${t.currentApprover.role}`}
                        </button>
                      )}
                      {canReject(t) && (
                        <button className="btn btn-danger btn-sm" type="button" onClick={() => setRejecting(t)}>Reject</button>
                      )}
                      <button className="btn btn-ghost btn-sm" type="button" onClick={() => openHistory(t)}>History</button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {rejecting && (
        <RejectModal
          t={rejecting}
          onClose={() => setRejecting(null)}
          onDone={(msg) => {
            setRejecting(null);
            toast(msg);
            load();
          }}
        />
      )}

      {history && (
        <Modal title={`${history.t.code} history`} onClose={() => setHistory(null)}>
          <div className="card tw">
            <table className="t">
              <thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead>
              <tbody>
                {history.entries.map((a, i) => (
                  <tr key={i}>
                    <td className="small" style={{ whiteSpace: "nowrap" }}>{new Date(a.at.replace(" ", "T")).toLocaleString("en-GB")}</td>
                    <td>{a.who}</td>
                    <td>{a.note}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Modal>
      )}
    </>
  );
}

function RejectModal({ t, onClose, onDone }: { t: Transfer; onClose: () => void; onDone: (msg: string) => void }) {
  const [reason, setReason] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit() {
    if (reason.trim().length < 3) return setError("Enter a reason of at least 3 characters.");
    setBusy(true);
    try {
      const r = await api<{ message: string }>(`mrp/transfers/${t.id}/reject`, { body: { reason: reason.trim() } });
      onDone(r.message);
    } catch (e) {
      setError(e instanceof ApiError ? e.toString() : String(e));
      setBusy(false);
    }
  }

  return (
    <Modal
      title={`Reject ${t.code}`}
      onClose={onClose}
      footer={
        <>
          <button className="btn btn-outline" type="button" onClick={onClose}>Cancel</button>
          <button className="btn btn-danger" type="button" onClick={submit} disabled={busy}>
            {busy ? <><Spinner /> Rejecting</> : "Reject transfer"}
          </button>
        </>
      }
    >
      <label className="field" style={{ marginTop: 0 }}>
        <span>Reason</span>
        <input
          className="input"
          autoFocus
          maxLength={255}
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          onKeyDown={(e) => e.key === "Enter" && submit()}
          placeholder="e.g. Crew needed for pour on Tuesday"
        />
      </label>
      {error && <div className="alert">{error}</div>}
    </Modal>
  );
}
