import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";
import { api, setToken, setUnauthorizedHandler } from "./api";
import type { Role, User } from "./types";

interface Session {
  token: string;
  user: User;
  expiresAt: number;
}

interface AuthValue {
  user: User | null;
  role: Role | null;
  signIn: (employeeId: string, password: string) => Promise<void>;
  signOut: () => void;
  can: (...roles: Role[]) => boolean;
}

const KEY = "c360-react-session";
const AuthContext = createContext<AuthValue | null>(null);

function load(): Session | null {
  try {
    const s = JSON.parse(sessionStorage.getItem(KEY) ?? "null") as Session | null;
    return s && s.expiresAt > Date.now() ? s : null;
  } catch {
    return null;
  }
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<Session | null>(() => {
    const s = load();
    setToken(s?.token ?? null);
    return s;
  });

  const signOut = useCallback(() => {
    sessionStorage.removeItem(KEY);
    setToken(null);
    setSession(null);
  }, []);

  useEffect(() => setUnauthorizedHandler(signOut), [signOut]);

  const signIn = useCallback(async (employeeId: string, password: string) => {
    const r = await api<{ token: string; expiresIn: number; user: User }>("auth/login", {
      json: { employee_id: employeeId, password },
    });
    const s: Session = { token: r.token, user: r.user, expiresAt: Date.now() + r.expiresIn * 1000 };
    sessionStorage.setItem(KEY, JSON.stringify(s));
    setToken(s.token);
    setSession(s);
  }, []);

  const value = useMemo<AuthValue>(() => {
    const role = session?.user.roles[0] ?? null;
    return { user: session?.user ?? null, role, signIn, signOut, can: (...roles) => role !== null && roles.includes(role) };
  }, [session, signIn, signOut]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthValue {
  const v = useContext(AuthContext);
  if (!v) throw new Error("useAuth outside AuthProvider");
  return v;
}
