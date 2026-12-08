import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Search, Eye, X, Users, MapPin } from 'lucide-react';

export function AdminSosSection() {
  const [requests, setRequests] = useState([]);
  const [orgs, setOrgs] = useState([]);
  const [volunteers, setVolunteers] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const requestSeqRef = useRef(0);

  const [filters, setFilters] = useState({
    search: '',
    severity: '',
    status: '',
    location: '',
    disaster_type: '',
  });

  const [selectedDetail, setSelectedDetail] = useState(null);
  const [actionForm, setActionForm] = useState({
    priority: 'high',
    status: 'pending',
    organization_id: '',
    volunteer_id: '',
    note: '',
  });

  const load = useCallback(async (silent = false) => {
    const seq = ++requestSeqRef.current;
    if (!silent) {
      setLoading(true);
    }
    setError(null);
    try {
      const res = await api.adminSosRequests();
      if (seq !== requestSeqRef.current) return;
      if (!Array.isArray(res?.requests)) {
        throw new Error('Unexpected response while loading SOS requests.');
      }
      setRequests(res.requests);
      setOrgs(Array.isArray(res.organizations) ? res.organizations : []);
      setVolunteers(Array.isArray(res.volunteers) ? res.volunteers : []);
    } catch (err) {
      if (seq !== requestSeqRef.current) return;
      setError(err.message || 'Failed to load SOS requests.');
    } finally {
      if (seq === requestSeqRef.current) {
        setLoading(false);
      }
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const filteredRequests = useMemo(() => {
    const q = filters.search.trim().toLowerCase();
    const loc = filters.location.trim().toLowerCase();
    const dtype = filters.disaster_type.trim().toLowerCase();
    return requests.filter((r) => {
      if (filters.severity && String(r.priority || '').toLowerCase() !== filters.severity) {
        return false;
      }
      if (filters.status && String(r.status || '').toLowerCase() !== filters.status) {
        return false;
      }
      if (loc && !String(r.location_name || '').toLowerCase().includes(loc)) {
        return false;
      }
      if (dtype) {
        const dt = `${r.disaster_type || ''} ${r.request_type || ''}`.toLowerCase();
        if (!dt.includes(dtype)) return false;
      }
      if (q) {
        const hay = `${r.request_number || ''} ${r.description || ''} ${r.location_name || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }, [requests, filters]);

  const openManage = async (reqId) => {
    setError(null);
    try {
      const res = await api.adminSosDetail(reqId);
      const r = res.request;
      setSelectedDetail(r);
      setActionForm({
        priority: r.priority || 'high',
        status: r.status || 'pending',
        organization_id: r.organization_id ? String(r.organization_id) : '',
        volunteer_id: '',
        note: '',
      });
    } catch (err) {
      setError(err.message || 'Failed to load SOS request details.');
    }
  };

  const handleUpdate = async (e) => {
    e.preventDefault();
    if (!selectedDetail) return;
    setError(null);
    setSuccess(null);
    try {
      const payload = {
        priority: actionForm.priority,
        status: actionForm.status,
        organization_id: actionForm.organization_id ? Number(actionForm.organization_id) : null,
        volunteer_id: actionForm.volunteer_id ? Number(actionForm.volunteer_id) : null,
        note: actionForm.note || null,
      };
      const res = await api.adminUpdateSosRequest(selectedDetail.id, payload);
      setSuccess(res.message);
      setSelectedDetail(res.request);
      await load();
    } catch (err) {
      setError(err.message || 'Failed to update SOS request.');
    }
  };

  return (
    <div className="space-y-5">
      <div>
        <h2 className="text-lg font-bold text-[#172033]">SOS &amp; Rescue Request Management</h2>
        <p className="text-xs text-[#5B6475]">Filter incoming distress requests, prioritize critical rescues, assign agencies or volunteers, and monitor completion.</p>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      {/* Filters */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <div className="relative">
          <Search className="w-4 h-4 text-gray-400 absolute left-3 top-2.5" />
          <input
            type="text"
            value={filters.search}
            onChange={(e) => setFilters({ ...filters, search: e.target.value })}
            placeholder="Request ID or text..."
            className="w-full h-9 pl-9 pr-3 rounded-xl border border-[#D8DEE8] text-xs"
          />
        </div>
        <select
          value={filters.severity}
          onChange={(e) => setFilters({ ...filters, severity: e.target.value })}
          className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white"
        >
          <option value="">All Severities</option>
          <option value="critical">Critical</option>
          <option value="high">High</option>
          <option value="medium">Medium</option>
          <option value="low">Low</option>
        </select>
        <select
          value={filters.status}
          onChange={(e) => setFilters({ ...filters, status: e.target.value })}
          className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white"
        >
          <option value="">All Statuses</option>
          <option value="submitted">Submitted</option>
          <option value="pending">Pending</option>
          <option value="assigned">Assigned</option>
          <option value="accepted">Accepted</option>
          <option value="in_progress">In Progress</option>
          <option value="resolved">Resolved</option>
          <option value="fulfilled">Fulfilled</option>
          <option value="rejected">Rejected</option>
        </select>
        <input
          type="text"
          value={filters.location}
          onChange={(e) => setFilters({ ...filters, location: e.target.value })}
          placeholder="Filter by location..."
          className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs"
        />
        <input
          type="text"
          value={filters.disaster_type}
          onChange={(e) => setFilters({ ...filters, disaster_type: e.target.value })}
          placeholder="Disaster type (flood, SOS...)"
          className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs"
        />
      </div>

      {loading ? (
        <AdminLoadingState />
      ) : filteredRequests.length === 0 ? (
        <AdminEmptyState title="No rescue or SOS requests matched" subtitle="Clear filters to inspect all incoming distress calls." />
      ) : (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] uppercase text-[10px]">
                <tr>
                  <th className="px-4 py-3">Request ID &amp; Date</th>
                  <th className="px-4 py-3">Location &amp; Type</th>
                  <th className="px-4 py-3">Affected</th>
                  <th className="px-4 py-3">Severity</th>
                  <th className="px-4 py-3">Assigned To</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Manage</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredRequests.map((r) => (
                  <tr key={r.id} className="hover:bg-slate-50/70">
                    <td className="px-4 py-3">
                      <p className="font-bold text-[#172033]">{r.request_number}</p>
                      <p className="text-[11px] text-[#5B6475]">
                        {r.created_at ? new Date(r.created_at).toLocaleString() : '—'}
                      </p>
                    </td>
                    <td className="px-4 py-3">
                      <p className="font-semibold text-[#172033] flex items-center gap-1">
                        <MapPin className="w-3 h-3 text-blue-600 shrink-0" />
                        {r.location_name || (r.latitude ? `${r.latitude}, ${r.longitude}` : 'GPS Pending')}
                      </p>
                      <p className="text-[11px] text-[#5B6475] capitalize">{r.disaster_type} · {r.request_type}</p>
                    </td>
                    <td className="px-4 py-3 font-semibold text-[#172033]">
                      <span className="inline-flex items-center gap-1"><Users className="w-3.5 h-3.5 text-slate-400" /> {r.people_affected}</span>
                    </td>
                    <td className="px-4 py-3"><StatusBadge status={r.priority} /></td>
                    <td className="px-4 py-3 text-[11px] text-[#5B6475]">
                      <p className="font-medium text-[#172033]">{r.assigned_volunteer_name || 'Unassigned'}</p>
                      <p>{r.organization_name || 'No Org Linked'}</p>
                    </td>
                    <td className="px-4 py-3"><StatusBadge status={r.status} /></td>
                    <td className="px-4 py-3 text-right">
                      <button
                        type="button"
                        onClick={() => openManage(r.id)}
                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-blue-600 text-white hover:bg-blue-700 font-semibold cursor-pointer"
                      >
                        <Eye className="w-3.5 h-3.5" />
                        Coordinate
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Detail & Dispatch Modal */}
      {selectedDetail && (
        <div className="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-[#D8DEE8] max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-4 shadow-xl">
            <div className="flex items-start justify-between">
              <div>
                <h3 className="text-base font-bold text-[#172033]">{selectedDetail.request_number}</h3>
                <p className="text-xs text-[#5B6475]">
                  {selectedDetail.disaster_type} · Source: {selectedDetail.source} · {selectedDetail.people_affected} people affected
                </p>
              </div>
              <button type="button" onClick={() => setSelectedDetail(null)} className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="bg-slate-50 rounded-xl p-3 text-xs space-y-1">
              <p><strong className="text-[#172033]">Description:</strong> {selectedDetail.description || 'No description provided.'}</p>
              <p><strong className="text-[#172033]">Location:</strong> {selectedDetail.location_name || 'Not specified'} {selectedDetail.latitude ? `(${selectedDetail.latitude}, ${selectedDetail.longitude})` : ''}</p>
              <p><strong className="text-[#172033]">Requester:</strong> {selectedDetail.requester_name || 'Anonymous Citizen'} {selectedDetail.requester_phone ? `· ${selectedDetail.requester_phone}` : ''}</p>
            </div>

            <form onSubmit={handleUpdate} className="space-y-3 text-xs border-t border-slate-100 pt-3">
              <h4 className="font-bold text-[#172033]">Prioritize, Assign &amp; Update Status</h4>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Priority</label>
                  <select value={actionForm.priority} onChange={(e) => setActionForm({ ...actionForm, priority: e.target.value })} className="w-full h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="critical">Critical</option>
                    <option value="high">High</option>
                    <option value="medium">Medium</option>
                    <option value="low">Low</option>
                  </select>
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Status</label>
                  <select value={actionForm.status} onChange={(e) => setActionForm({ ...actionForm, status: e.target.value })} className="w-full h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="submitted">Submitted</option>
                    <option value="pending">Pending</option>
                    <option value="assigned">Assigned</option>
                    <option value="accepted">Accepted</option>
                    <option value="in_progress">In Progress</option>
                    <option value="approved">Approved</option>
                    <option value="resolved">Resolved</option>
                    <option value="fulfilled">Fulfilled</option>
                    <option value="rejected">Rejected</option>
                    <option value="cancelled">Cancelled</option>
                  </select>
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Assign Organization</label>
                  <select value={actionForm.organization_id} onChange={(e) => setActionForm({ ...actionForm, organization_id: e.target.value })} className="w-full h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="">None / Keep Unassigned</option>
                    {orgs.map((o) => (
                      <option key={o.id} value={o.id}>{o.name} ({o.area})</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Assign Rescue Volunteer (Optional)</label>
                  <select value={actionForm.volunteer_id} onChange={(e) => setActionForm({ ...actionForm, volunteer_id: e.target.value })} className="w-full h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="">Select Available Volunteer...</option>
                    {volunteers.filter((v) => v.is_available).map((v) => (
                      <option key={v.volunteer_id} value={v.volunteer_id}>
                        {v.name} ({v.volunteer_code || `#${v.volunteer_id}`}) — {v.skills}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div>
                <label className="font-semibold text-[#172033] block mb-1">Admin Coordination Note</label>
                <input
                  value={actionForm.note}
                  onChange={(e) => setActionForm({ ...actionForm, note: e.target.value })}
                  placeholder="Optional dispatch note or status update reason..."
                  className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                />
              </div>

              <div className="flex justify-end gap-2">
                <button type="button" onClick={() => setSelectedDetail(null)} className="px-4 py-2 rounded-xl border border-[#D8DEE8] font-semibold cursor-pointer">
                  Close
                </button>
                <button type="submit" className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold cursor-pointer">
                  Apply Updates
                </button>
              </div>
            </form>

            {selectedDetail.status_histories?.length > 0 && (
              <div className="border-t border-slate-100 pt-3">
                <h4 className="text-xs font-bold text-[#172033] mb-2">Status History</h4>
                <div className="space-y-1.5 text-xs">
                  {selectedDetail.status_histories.map((h, i) => (
                    <div key={i} className="flex justify-between p-2 rounded-lg bg-slate-50">
                      <span><strong>{h.to_status}</strong> {h.note ? `— ${h.note}` : ''}</span>
                      <span className="text-[#5B6475]">{h.changed_at ? new Date(h.changed_at).toLocaleString() : '—'}</span>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
