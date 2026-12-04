import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { api, tokenStore } from '@/lib/api';
import type { User } from '@/lib/types';

interface AuthValue {
  user: User | null;
  ready: boolean;
  login: (email: string, password: string) => Promise<User>;
  register: (data: { fullName: string; email: string; password: string; phone?: string; company?: string }) => Promise<User>;
  logout: () => void;
  setUser: (u: User) => void;
  /** Stores a session returned by the API (used after a password reset). */
  signIn: (session: { token: string; user: User }) => User;
}

const AuthContext = createContext<AuthValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [ready, setReady] = useState(false);
  const qc = useQueryClient();

  useEffect(() => {
    if (!tokenStore.get()) {
      setReady(true);
      return;
    }
    api<User>('/auth/me')
      .then(setUser)
      .catch(() => tokenStore.set(null))
      .finally(() => setReady(true));
  }, []);

  const finish = useCallback(
    (res: { token: string; user: User }) => {
      tokenStore.set(res.token);
      setUser(res.user);
      qc.invalidateQueries();
      return res.user;
    },
    [qc],
  );

  const value = useMemo<AuthValue>(
    () => ({
      user,
      ready,
      setUser,
      signIn: finish,
      login: (email, password) => api<{ token: string; user: User }>('/auth/login', { method: 'POST', json: { email, password } }).then(finish),
      register: (data) => api<{ token: string; user: User }>('/auth/register', { method: 'POST', json: data }).then(finish),
      logout: () => {
        tokenStore.set(null);
        setUser(null);
        qc.clear();
      },
    }),
    [user, ready, finish, qc],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
