import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../../api';
import { AdminDisastersSection } from './AdminDisastersSection';
import { AdminBanner, AdminLoadingState } from './AdminUi';
import { RefreshCw, ShieldAlert } from 'lucide-react';

export function AdminPlatformMonitoringSection() {
  const [subTab, setSubTab] = useState('disasters'); // disasters | ops_activity
  const [activities, setActivities] = useState([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);

  const loadOversight = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const ovRes = await api.adminOverview();
      setActivities(Array.isArray(ovRes?.recent_activities) ? ovRes.recent_activities : []);
    } catch (err) {
      setError(err?.message || 'Unable to load platform monitoring telemetry.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (subTab === 'ops_activity') {
      void loadOversight();
    }
  }, [subTab, loadOversight]);

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033] flex items-center gap-2">
            <ShieldAlert className="w-5 h-5 text-blue-600" />
            <span>Platform Monitoring</span>
          </h2>
          <p className="text-xs text-[#5B6475]">
            Platform-level oversight of disaster events and operational activity. SOS triage and rescue dispatch are managed by Organization Admins and Camp Admins.
          </p>
        </div>
        {subTab === 'ops_activity' && (
          <button
            type="button"
            onClick={loadOversight}
            disabled={loading}
            className="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white hover:bg-slate-50 text-xs font-semibold text-[#172033] cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            Refresh Telemetry
          </button>
        )}
      </div>

      {/* Sub-navigation Tabs */}
      <div className="flex flex-wrap gap-2">
        {[
          { id: 'disasters', label: 'Disaster Events' },
          { id: 'ops_activity', label: 'Operational Activity' },
        ].map((tab) => (
          <button
            key={tab.id}
            type="button"
            onClick={() => setSubTab(tab.id)}
            className={`px-3.5 py-2 rounded-xl text-xs font-semibold cursor-pointer ${
              subTab === tab.id
                ? 'bg-blue-600 text-white'
                : 'bg-white border border-[#D8DEE8] text-[#5B6475] hover:text-[#172033]'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      <AdminBanner error={error} onDismiss={() => setError(null)} />

      {subTab === 'disasters' && <AdminDisastersSection />}

      {subTab === 'ops_activity' && (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
          <h3 className="text-sm font-bold text-[#172033]">Recent Platform Operational Feed</h3>
          {loading ? (
            <AdminLoadingState label="Loading recent operational events..." />
          ) : activities.length === 0 ? (
            <p className="text-xs text-[#5B6475] py-4">No operational activities recorded yet.</p>
          ) : (
            <div className="divide-y divide-slate-100">
              {activities.map((item) => (
                <div key={item.id} className="py-2.5 flex items-start justify-between gap-4 text-xs">
                  <div>
                    <span className="inline-block px-2 py-0.5 rounded bg-slate-100 text-[#172033] font-semibold uppercase text-[10px] mr-2">
                      {item.category}
                    </span>
                    <span className="text-[#172033] font-medium">{item.summary}</span>
                    <p className="text-[11px] text-[#5B6475] mt-0.5">By {item.actor}</p>
                  </div>
                  <span className="text-[11px] text-[#8896AB] shrink-0">
                    {item.timestamp ? new Date(item.timestamp).toLocaleString() : '—'}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  );
}
