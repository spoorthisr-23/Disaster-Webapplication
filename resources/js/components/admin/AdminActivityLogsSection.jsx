import React, { useState, useEffect, useCallback } from 'react';
import { api } from '../../api';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Activity, RefreshCw } from 'lucide-react';

export function AdminActivityLogsSection() {
  const [logs, setLogs] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [category, setCategory] = useState('all');

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.adminActivityLogs(`?category=${category}`);
      setLogs(res.logs || []);
    } catch (err) {
      setError(err.message || 'Failed to load activity logs.');
    } finally {
      setLoading(false);
    }
  }, [category]);

  useEffect(() => {
    load();
  }, [load]);

  const categories = [
    { id: 'all', label: 'All Activities' },
    { id: 'admin', label: 'Admin Actions' },
    { id: 'sos', label: 'SOS & Status Updates' },
    { id: 'assignment', label: 'Volunteer Assignments' },
    { id: 'disaster', label: 'Disasters' },
    { id: 'organization', label: 'Organizations' },
  ];

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">System Activity Logs</h2>
          <p className="text-xs text-[#5B6475]">Audit trail of SOS requests, rescue status changes, volunteer assignments, and administrative actions.</p>
        </div>
        <button
          type="button"
          onClick={load}
          className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-[#D8DEE8] hover:bg-slate-50 cursor-pointer"
        >
          <RefreshCw className="w-3.5 h-3.5" />
          Refresh
        </button>
      </div>

      <AdminBanner error={error} onDismiss={() => setError(null)} />

      <div className="flex flex-wrap gap-2">
        {categories.map((cat) => (
          <button
            key={cat.id}
            type="button"
            onClick={() => setCategory(cat.id)}
            className={`px-3 py-1.5 rounded-xl text-xs font-semibold cursor-pointer ${
              category === cat.id ? 'bg-blue-600 text-white' : 'bg-white border border-[#D8DEE8] text-[#5B6475] hover:text-[#172033]'
            }`}
          >
            {cat.label}
          </button>
        ))}
      </div>

      {loading ? (
        <AdminLoadingState />
      ) : logs.length === 0 ? (
        <AdminEmptyState title="No activity events logged" subtitle="Administrative and rescue updates will appear here automatically." />
      ) : (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] divide-y divide-slate-100">
          {logs.map((log) => (
            <div key={log.id} className="p-4 flex items-start justify-between gap-4 text-xs">
              <div className="flex items-start gap-3">
                <div className="w-8 h-8 rounded-lg bg-slate-100 text-[#172033] flex items-center justify-center shrink-0 mt-0.5">
                  <Activity className="w-4 h-4 text-blue-600" />
                </div>
                <div>
                  <div className="flex items-center gap-2 flex-wrap">
                    <span className="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-bold uppercase text-[10px]">
                      {log.category}
                    </span>
                    <span className="font-bold text-[#172033]">{log.summary}</span>
                  </div>
                  <p className="text-[11px] text-[#5B6475] mt-1">Actor: {log.actor}</p>
                </div>
              </div>
              <span className="text-[11px] text-[#5B6475] whitespace-nowrap">
                {log.timestamp ? new Date(log.timestamp).toLocaleString() : '—'}
              </span>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
