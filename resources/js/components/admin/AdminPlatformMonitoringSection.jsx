import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminDisastersSection } from './AdminDisastersSection';
import { AdminBanner, AdminEmptyState, AdminLoadingState } from './AdminUi';
import { Eye, MapPin, RefreshCw, Search, ShieldAlert, X } from 'lucide-react';

export function AdminPlatformMonitoringSection() {
  const [subTab, setSubTab] = useState('disasters'); // disasters | sos_oversight | ops_activity
  const [sosRequests, setSosRequests] = useState([]);
  const [activities, setActivities] = useState([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [detail, setDetail] = useState(null);

  const loadOversight = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const [sosRes, ovRes] = await Promise.all([
        api.adminSosRequests(),
        api.adminOverview(),
      ]);
      setSosRequests(Array.isArray(sosRes?.requests) ? sosRes.requests : []);
      setActivities(Array.isArray(ovRes?.recent_activities) ? ovRes.recent_activities : []);
    } catch (err) {
      setError(err?.message || 'Unable to load platform monitoring telemetry.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (subTab === 'sos_oversight' || subTab === 'ops_activity') {
      void loadOversight();
    }
  }, [subTab, loadOversight]);

  const filteredSos = useMemo(() => {
    const q = search.trim().toLowerCase();
    return sosRequests.filter((r) => {
      if (statusFilter && String(r.status || '').toLowerCase() !== statusFilter) return false;
      if (!q) return true;
      const hay = `${r.request_number || ''} ${r.emergency_type || ''} ${r.location_name || ''} ${r.organization_name || ''}`.toLowerCase();
      return hay.includes(q);
    });
  }, [sosRequests, search, statusFilter]);

  const openSosDetail = async (id) => {
    setError(null);
    try {
      const res = await api.adminSosDetail(id);
      setDetail(res.request);
    } catch (err) {
      setError(err?.message || 'Unable to inspect SOS record.');
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033] flex items-center gap-2">
            <ShieldAlert className="w-5 h-5 text-blue-600" />
            <span>Platform Monitoring</span>
          </h2>
          <p className="text-xs text-[#5B6475]">
            Platform-level oversight of disaster events, incoming SOS requests, and operational activity. Daily rescue dispatch is managed by each Organization Admin.
          </p>
        </div>
        {(subTab === 'sos_oversight' || subTab === 'ops_activity') && (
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
          { id: 'sos_oversight', label: `SOS Requests Oversight (${sosRequests.length || 'Live'})` },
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

      {subTab === 'sos_oversight' && (
        <div className="space-y-4">
          <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex flex-wrap gap-3">
            <div className="relative flex-1 min-w-[200px]">
              <Search className="w-4 h-4 text-gray-400 absolute left-3 top-2.5" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search SOS tracking code, location, or organization..."
                className="w-full h-9 pl-9 pr-3 rounded-xl border border-[#D8DEE8] text-xs"
              />
            </div>
            <select value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white">
              <option value="">All Statuses</option>
              <option value="pending">Pending</option>
              <option value="assigned">Assigned</option>
              <option value="in_progress">In Progress</option>
              <option value="resolved">Resolved</option>
            </select>
          </div>

          {loading ? (
            <AdminLoadingState label="Loading platform SOS telemetry..." />
          ) : filteredSos.length === 0 ? (
            <AdminEmptyState title="No SOS requests matched" subtitle="Adjust filters to inspect other SOS requests." />
          ) : (
            <div className="bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] uppercase text-[10px]">
                    <tr>
                      <th className="px-4 py-3">Tracking Code</th>
                      <th className="px-4 py-3">Emergency &amp; Location</th>
                      <th className="px-4 py-3">Organization / Camp</th>
                      <th className="px-4 py-3">Priority</th>
                      <th className="px-4 py-3">Status</th>
                      <th className="px-4 py-3 text-right">Inspect</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {filteredSos.map((r) => (
                      <tr key={r.id} className="hover:bg-slate-50/70">
                        <td className="px-4 py-3 font-mono font-bold text-[#172033]">{r.request_number}</td>
                        <td className="px-4 py-3">
                          <p className="font-semibold text-[#172033]">{r.emergency_type || r.request_type}</p>
                          <p className="text-[11px] text-[#5B6475] inline-flex items-center gap-1">
                            <MapPin className="w-3 h-3 text-rose-500" />
                            {r.location_name || 'GPS pending'} · {r.people_affected} affected
                          </p>
                        </td>
                        <td className="px-4 py-3 text-[11px]">
                          <p className="font-semibold text-[#172033]">{r.organization_name || 'Unassigned'}</p>
                          <p className="text-[#5B6475]">{r.shelter_name || 'No camp'}</p>
                        </td>
                        <td className="px-4 py-3"><StatusBadge status={r.priority} /></td>
                        <td className="px-4 py-3"><StatusBadge status={r.status} /></td>
                        <td className="px-4 py-3 text-right">
                          <button
                            type="button"
                            onClick={() => openSosDetail(r.id)}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-100 font-semibold text-[#172033] cursor-pointer"
                          >
                            <Eye className="w-3.5 h-3.5" /> View
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          )}
        </div>
      )}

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

      {/* Read-only SOS Oversight Modal */}
      {detail && (
        <div className="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-[#D8DEE8] max-w-lg w-full max-h-[85vh] overflow-y-auto p-6 space-y-4 text-xs shadow-xl">
            <div className="flex items-start justify-between gap-4 pb-3 border-b border-slate-100">
              <div>
                <h3 className="text-base font-bold text-[#172033]">{detail.request_number}</h3>
                <p className="text-[11px] text-[#5B6475]">{detail.emergency_type || detail.request_type} · {detail.location_name || 'GPS pending'}</p>
              </div>
              <button type="button" onClick={() => setDetail(null)} className="p-1 rounded-lg hover:bg-slate-100 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="grid grid-cols-2 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-100">
              <div><strong className="block text-[#5B6475]">Organization</strong>{detail.organization_name || 'Unassigned'}</div>
              <div><strong className="block text-[#5B6475]">Relief Camp</strong>{detail.shelter_name || 'Unassigned'}</div>
              <div><strong className="block text-[#5B6475]">Status</strong>{detail.status}</div>
              <div><strong className="block text-[#5B6475]">Priority</strong>{detail.priority}</div>
            </div>
            {detail.description && (
              <p className="text-[#5B6475] bg-slate-50 p-3 rounded-xl">{detail.description}</p>
            )}
            <p className="text-[11px] text-[#5B6475]">
              Operational volunteer dispatch for this SOS is handled in the assigned Organization Admin Command Hub.
            </p>
          </div>
        </div>
      )}
    </div>
  );
}
