import React from 'react';
import { RefreshCw, AlertCircle, CheckCircle2, Inbox } from 'lucide-react';

export function AdminLoadingState({ label = 'Loading live system data...' }) {
  return (
    <div className="bg-white rounded-2xl border border-[#D8DEE8] p-10 flex flex-col items-center justify-center text-center">
      <RefreshCw className="w-6 h-6 text-blue-600 animate-spin mb-3" />
      <p className="text-xs font-semibold text-[#5B6475]">{label}</p>
    </div>
  );
}

export function AdminEmptyState({ title = 'No records found', subtitle = 'Live database returned no matching items.' }) {
  return (
    <div className="bg-white rounded-2xl border border-dashed border-[#D8DEE8] p-10 flex flex-col items-center justify-center text-center">
      <Inbox className="w-8 h-8 text-slate-300 mb-2" />
      <p className="text-sm font-bold text-[#172033]">{title}</p>
      <p className="text-xs text-[#5B6475] mt-1">{subtitle}</p>
    </div>
  );
}

export function AdminBanner({ error, success, onDismiss }) {
  if (!error && !success) return null;

  return (
    <div className="space-y-2">
      {error && (
        <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
            <span>{error}</span>
          </div>
          {onDismiss && (
            <button type="button" onClick={onDismiss} className="text-rose-700 font-bold hover:underline cursor-pointer">
              Dismiss
            </button>
          )}
        </div>
      )}
      {success && (
        <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs flex items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            <span className="font-medium">{success}</span>
          </div>
          {onDismiss && (
            <button type="button" onClick={onDismiss} className="text-emerald-700 font-bold hover:underline cursor-pointer">
              Close
            </button>
          )}
        </div>
      )}
    </div>
  );
}

export function AdminBarChart({ title, subtitle, items = [], barColorClass = 'bg-blue-600' }) {
  const max = Math.max(1, ...items.map((i) => Number(i.count ?? i.value ?? 0)));

  return (
    <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 shadow-2xs">
      <div className="mb-4">
        <h3 className="text-sm font-bold text-[#172033]">{title}</h3>
        {subtitle && <p className="text-xs text-[#5B6475] mt-0.5">{subtitle}</p>}
      </div>
      {items.length === 0 ? (
        <p className="text-xs text-[#5B6475] py-6 text-center">No data available yet.</p>
      ) : (
        <div className="space-y-3">
          {items.map((item, idx) => {
            const val = Number(item.count ?? item.value ?? 0);
            const pct = Math.max(4, Math.round((val / max) * 100));
            return (
              <div key={idx} className="space-y-1">
                <div className="flex items-center justify-between text-xs">
                  <span className="font-semibold text-[#172033] capitalize">{item.label}</span>
                  <span className="font-bold text-[#172033]">{val}</span>
                </div>
                <div className="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                  <div
                    className={`h-full rounded-full transition-all duration-500 ${item.colorClass || barColorClass}`}
                    style={{ width: `${val === 0 ? 0 : pct}%` }}
                  />
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
