// Thin client for the CI4 JSON API. Every call sends the JWT from /api/auth/login.

/** "/c360-mrp/" – the app is served from "<base>app/". */
export const SITE_BASE = import.meta.env.BASE_URL.replace(/app\/$/, "");

export class ApiError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
    public details: Record<string, unknown> = {},
  ) {
    super(message);
  }

  /** "409 WORKERS_LOCKED: One or more workers… W-10210, W-10211" */
  toString(): string {
    const ids = Array.isArray(this.details.workerIds) ? ` ${(this.details.workerIds as string[]).slice(0, 6).join(", ")}` : "";
    return `${this.status} ${this.code}: ${this.message}${ids}`;
  }
}

let token: string | null = null;
let onUnauthorized: () => void = () => {};

export function setToken(t: string | null) {
  token = t;
}

export function setUnauthorizedHandler(fn: () => void) {
  onUnauthorized = fn;
}

type Body = Record<string, string | number | string[] | undefined>;

function form(body: Body): URLSearchParams {
  const p = new URLSearchParams();
  for (const [k, v] of Object.entries(body)) {
    if (v === undefined) continue;
    if (Array.isArray(v)) v.forEach((x) => p.append(`${k}[]`, x));
    else p.append(k, String(v));
  }
  return p;
}

export async function api<T>(path: string, opts: { method?: "GET" | "POST"; body?: Body; json?: unknown } = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (token) headers.Authorization = `Bearer ${token}`;

  let body: BodyInit | undefined;
  if (opts.json !== undefined) {
    headers["Content-Type"] = "application/json";
    body = JSON.stringify(opts.json);
  } else if (opts.body) {
    body = form(opts.body);
  }

  let res: Response;
  try {
    res = await fetch(`${SITE_BASE}api/${path}`, { method: opts.method ?? (body ? "POST" : "GET"), headers, body });
  } catch {
    throw new ApiError(0, "NETWORK", "Cannot reach the server. Is Apache running?");
  }

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (res.status === 401 && token) onUnauthorized();
    const { error, message, ...details } = data as { error?: string; message?: string };
    throw new ApiError(res.status, error ?? "ERROR", message ?? `Request failed (${res.status})`, details);
  }
  return data as T;
}
