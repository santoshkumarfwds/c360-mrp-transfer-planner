export type Role = "planner" | "project_manager" | "admin";

export interface User {
  employeeId: string;
  name: string;
  roles: Role[];
  projects: number[];
}

export interface Week {
  code: string;
  label: string;
  start: string;
  end: string;
}

export interface GapCell {
  project: string;
  trade: string;
  required: number;
  deployed: number;
  delta: number;
}

export interface Gaps {
  week: string;
  projects: { code: string; name: string; location: string }[];
  trades: string[];
  cells: GapCell[];
  kpis: { short: number; over: number; awaiting: number; held: number };
}

export interface Check {
  rule: string;
  label: string;
  passed: boolean;
  warn: boolean;
  detail: string;
}

export interface Proposal {
  id: number;
  code: string;
  from: string;
  to: string;
  from_name: string;
  to_name: string;
  trade: string;
  reason: string;
  workerIds: string[];
  workers: { code: string; name: string; trade: string; on_leave: boolean }[];
  approvable: boolean;
  checks: Check[];
}

export interface TraceStep {
  tool: string;
  args?: unknown;
  ms: number;
}

export interface Suggestions {
  week: string;
  engine: "demo" | "rules" | "llm";
  fallback: string | null;
  batchId: number;
  trace: TraceStep[];
  proposals: Proposal[];
}

export type TransferStatus = "Awaiting sending PM" | "Awaiting receiving PM" | "Completed" | "Rejected";

export interface Transfer {
  id: number;
  code: string;
  from: string;
  to: string;
  fromCode: string;
  toCode: string;
  trade: string;
  workerCount: number;
  status: TransferStatus;
  rejectReason: string | null;
  currentApprover: { role: string; project: string; users: { employeeId: string; name: string }[] } | null;
  createdBy: string | null;
  createdAt: string;
}

export interface AuditEntry {
  at: string;
  who: string;
  action: string;
  from: string | null;
  to: string | null;
  note: string;
}
