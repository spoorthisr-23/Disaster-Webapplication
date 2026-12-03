import React, { useState, useEffect, useCallback } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { HeartHandshake, UserPlus, CheckCircle2, Clock } from 'lucide-react';

export function AdminRescueSection() {
  const [data, setData] = useState({ unassigned_requests: [], assignments: [], volunteers: [] });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [selectedVolByReq, setSelectedVolByReq] = useState({});

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.adminRescueCoordination();
      setData(res);
    } catch (err) {
      setError(err.message || 'Failed to load rescue coordination data.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const handleAssign = async (requestId) => {
    const volunteerId = selectedVolByReq[requestId];
    if (!volunteerId) {
      setError('Select an available volunteer first.');
      return;
    }
    setError(null);
    setSuccess(null);
    try {
      const res = await api.adminAssignRescueVolunteer({
        emergency_request_id: requestId,
        volunteer_id: Number(volunteerId),
        notes: 'Dispatched via Admin Rescue Coordination',
      });
      setSuccess(res.message);
      await load();
    } catch (err) {
      setError(err.message || 'Failed to assign volunteer.');
    }
  };

  if (loading) return <AdminLoadingState label="Loading rescue operations and volunteer roster..." />;

  const availableVolunteers = (data.volunteers || []).filter((v) => v.is_available && !v.has_active_rescue);
  const activeAssignments = (data.assignments || []).filter((a) => ['assigned', 'accepted', 'in_progress'].includes(a.status));
  const completedAssignments = (data.assignments || []).filter((a) => ['completed', 'rejected', 'cancelled'].includes(a.status));

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-lg font-bold text-[#172033]">Rescue Coordination</h2>
        <p className="text-xs text-[#5B6475]">Dispatch available volunteers to unassigned SOS requests and track active vs. completed assignments.</p>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      {/* Unassigned Queue */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
        <div className="flex items-center justify-between">
          <h3 className="text-sm font-bold text-[#172033] flex items-center gap-2">
            <Clock className="w-4 h-4 text-amber-600" />
            Unassigned Rescue Requests ({data.unassigned_requests?.length || 0})
          </h3>
          <span className="text-xs font-semibold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full">
            {availableVolunteers.length} Volunteers Ready
          </span>
        </div>

        {data.unassigned_requests?.length === 0 ? (
          <p className="text-xs text-[#5B6475] py-3">All active rescue requests currently have assigned responders.</p>
        ) : (
          <div className="divide-y divide-slate-100">
            {data.unassigned_requests.map((req) => (
              <div key={req.id} className="py-3 flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs">
                <div>
                  <div className="flex items-center gap-2 flex-wrap">
                    <span className="font-bold text-[#172033]">{req.request_number}</span>
                    <StatusBadge status={req.priority} />
                    <StatusBadge status={req.status} />
                  </div>
                  <p className="text-[#5B6475] mt-1">
                    {req.location_name || 'GPS Distress'} · {req.people_affected} affected · {req.description || req.request_type}
                  </p>
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <select
                    value={selectedVolByReq[req.id] || ''}
                    onChange={(e) => setSelectedVolByReq({ ...selectedVolByReq, [req.id]: e.target.value })}
                    className="h-9 px-2.5 rounded-xl border border-[#D8DEE8] text-xs bg-white min-w-[210px]"
                  >
                    <option value="">Choose Volunteer...</option>
                    {availableVolunteers.map((v) => (
                      <option key={v.volunteer_id} value={v.volunteer_id}>
                        {v.name} ({v.skills})
                      </option>
                    ))}
                  </select>
                  <button
                    type="button"
                    onClick={() => handleAssign(req.id)}
                    className="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold cursor-pointer"
                  >
                    <UserPlus className="w-3.5 h-3.5" />
                    Assign
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* Active & Completed Rescue Assignments */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
          <h3 className="text-sm font-bold text-[#172033] flex items-center gap-2">
            <HeartHandshake className="w-4 h-4 text-blue-600" />
            Active Assignments ({activeAssignments.length})
          </h3>
          {activeAssignments.length === 0 ? (
            <AdminEmptyState title="No active assignments" subtitle="Assign a volunteer above to start tracking rescue progress." />
          ) : (
            <div className="space-y-2.5">
              {activeAssignments.map((a) => (
                <div key={a.id} className="p-3 rounded-xl border border-[#D8DEE8] text-xs space-y-1">
                  <div className="flex justify-between items-center">
                    <span className="font-bold text-[#172033]">{a.volunteer_name} ({a.volunteer_code || `#${a.volunteer_id}`})</span>
                    <StatusBadge status={a.status} />
                  </div>
                  <p className="text-[#5B6475]">
                    Target: {a.emergency_request?.request_number || a.shelter?.shelter_name || 'Task'} · {a.emergency_request?.location_name || a.shelter?.area || 'Field'}
                  </p>
                  <p className="text-[11px] text-[#8896AB]">Assigned: {a.assigned_at ? new Date(a.assigned_at).toLocaleString() : '—'}</p>
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
          <h3 className="text-sm font-bold text-[#172033] flex items-center gap-2">
            <CheckCircle2 className="w-4 h-4 text-emerald-600" />
            Completed / Closed Assignments ({completedAssignments.length})
          </h3>
          {completedAssignments.length === 0 ? (
            <p className="text-xs text-[#5B6475] py-4">No completed assignments logged yet.</p>
          ) : (
            <div className="space-y-2.5">
              {completedAssignments.map((a) => (
                <div key={a.id} className="p-3 rounded-xl bg-slate-50 text-xs space-y-1">
                  <div className="flex justify-between items-center">
                    <span className="font-bold text-[#172033]">{a.volunteer_name}</span>
                    <StatusBadge status={a.status} />
                  </div>
                  <p className="text-[#5B6475]">Target: {a.emergency_request?.request_number || a.shelter?.shelter_name}</p>
                  {a.rejection_reason && <p className="text-rose-700 text-[11px]">Reason: {a.rejection_reason}</p>}
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
