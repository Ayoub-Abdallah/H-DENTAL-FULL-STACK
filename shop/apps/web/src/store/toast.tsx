import { createContext, useCallback, useContext, useState, type ReactNode } from 'react';
import { CheckCircle2, AlertCircle, X } from 'lucide-react';

type Toast = { id: number; kind: 'success' | 'error'; message: string; action?: { label: string; onClick: () => void } };
const ToastContext = createContext<(t: Omit<Toast, 'id'>) => void>(() => {});

export function ToastProvider({ children }: { children: ReactNode }) {
  const [toasts, setToasts] = useState<Toast[]>([]);
  const push = useCallback((t: Omit<Toast, 'id'>) => {
    const id = Date.now() + Math.random();
    setToasts((all) => [...all.slice(-2), { ...t, id }]);
    setTimeout(() => setToasts((all) => all.filter((x) => x.id !== id)), 3800);
  }, []);
  return (
    <ToastContext.Provider value={push}>
      {children}
      <div className="pointer-events-none fixed inset-x-0 bottom-5 z-[100] flex flex-col items-center gap-2 px-4" aria-live="polite">
        {toasts.map((t) => (
          <div
            key={t.id}
            className="animate-toast-in pointer-events-auto flex w-full max-w-md items-center gap-3 rounded-2xl border border-line bg-white px-4 py-3 text-sm text-navy-800 shadow-[0_18px_40px_-12px_rgba(16,56,140,0.35)]"
          >
            {t.kind === 'success' ? (
              <CheckCircle2 className="size-5 shrink-0 text-emerald-500" />
            ) : (
              <AlertCircle className="size-5 shrink-0 text-red-500" />
            )}
            <span className="flex-1 font-medium">{t.message}</span>
            {t.action && (
              <button onClick={t.action.onClick} className="shrink-0 font-semibold text-primary-600 hover:underline">
                {t.action.label}
              </button>
            )}
            <button
              onClick={() => setToasts((all) => all.filter((x) => x.id !== t.id))}
              className="shrink-0 text-muted hover:text-navy-800"
              aria-label="Close"
            >
              <X className="size-4" />
            </button>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  );
}

export const useToast = () => useContext(ToastContext);
