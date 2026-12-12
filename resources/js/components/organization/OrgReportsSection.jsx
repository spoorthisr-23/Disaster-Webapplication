import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminBarChart } from '../admin/AdminUi';
import { BarChart3, RefreshCw } from 'lucide-react';

export function OrgReportsSection() {
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  const loadReports = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.getOrganizationReports();
      setReport(res);
    } catch (err) {
      setError(err?.message || 'Unable to compile organization reports.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    let active = true;
    api.getOrganizationReports()
      .then((res) => {
        if (active) setReport(res);
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Unable to compile organization reports.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const camps = report?.camp_occupancy || [];
  const sos = report?.sos_response || {};
  const vol = report?.volunteer_activity || {};
  const resDist = report?.resource_distribution || {};
  const supply = report?.supply_requests_summary || {};
  const completedRescues = report?.completed_rescue_operations || {};

  return (
    <section className="space-y-5 text-xs">
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 shadow-xs space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
              <BarChart3 className="w-5 h-5 text-blue-600" />
              <span>Organization Reports &amp; Analytics</span>
            </h2>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Camp occupancy, SOS response metrics, volunteer activity, resource distributions, supply requests, and completed rescues.
            </p>
          </div>
          <button
            type="button"
            onClick={loadReports}
            disabled={loading}
            className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            <span>Refresh Reports</span>
          </button>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800">{error}</div>
        )}

        {loading && !report ? (
          <p className="py-8 text-center text-[#5B6475]">Generating organization analytics...</p>
        ) : (
          <>
            {/* Summary Row */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
              <div className="p-4 rounded-xl bg-slate-50 border border-[#D8DEE8]">
                <p className="text-[#5B6475]">SOS Response</p>
                <p className="text-xl font-extrabold text-[#172033] mt-1">{sos.total ?? 0}</p>
                <p className="text-[11px] text-[#5B6475]">{sos.active ?? 0} active · {sos.completed ?? 0} completed</p>
              </div>
              <div className="p-4 rounded-xl bg-slate-50 border border-[#D8DEE8]">
                <p className="text-[#5B6475]">Volunteer Activity</p>
                <p className="text-xl font-extrabold text-purple-700 mt-1">{vol.total_assignments ?? 0}</p>
                <p className="text-[11px] text-[#5B6475]">{vol.completed_assignments ?? 0} duties done · {vol.attendance_records ?? 0} check-ins</p>
              </div>
              <div className="p-4 rounded-xl bg-slate-50 border border-[#D8DEE8]">
                <p className="text-[#5B6475]">Resource Distribution</p>
                <p className="text-xl font-extrabold text-indigo-700 mt-1">{(resDist.total_units_distributed ?? 0).toLocaleString()}</p>
                <p className="text-[11px] text-[#5B6475]">{resDist.total_distributions ?? 0} dispatches logged</p>
              </div>
              <div className="p-4 rounded-xl bg-slate-50 border border-[#D8DEE8]">
                <p className="text-[#5B6475]">Supply Requests</p>
                <p className="text-xl font-extrabold text-teal-700 mt-1">{supply.total ?? 0}</p>
                <p className="text-[11px] text-[#5B6475]">{supply.pending_review ?? 0} pending · {supply.fulfilled ?? 0} fulfilled</p>
              </div>
            </div>

            {/* Charts */}
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
              <AdminBarChart
                title="SOS Requests by Priority"
                subtitle={`${sos.pending ?? 0} pending · ${sos.active ?? 0} active`}
                items={(sos.by_priority || []).map((p) => ({ label: p.priority, count: p.count }))}
                barColorClass="bg-rose-600"
              />
              <AdminBarChart
                title="Volunteer Assignments by Status"
                subtitle={`${vol.field_reports ?? 0} field reports submitted`}
                items={(vol.by_status || []).map((s) => ({ label: s.status, count: s.count }))}
                barColorClass="bg-purple-600"
              />
              <AdminBarChart
                title="Warehouse Stock by Category"
                subtitle={`${(resDist.total_stock_units ?? 0).toLocaleString()} units available`}
                items={(resDist.by_category || []).map((c) => ({ label: c.category, count: Number(c.available_units || 0) }))}
                barColorClass="bg-indigo-600"
              />
            </div>

            {/* Camp Occupancy & Completed Rescues */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
              <div className="p-4 rounded-xl border border-[#D8DEE8] space-y-3">
                <h3 className="text-sm font-bold text-[#172033]">Camp Occupancy Report ({camps.length})</h3>
                {camps.length === 0 ? (
                  <p className="text-[#5B6475]">No organization camps recorded.</p>
                ) : (
                  <div className="space-y-3">
                    {camps.map((c) => (
                      <div key={c.shelter_id} className="space-y-1">
                        <div className="flex items-center justify-between">
                          <span className="font-semibold text-[#172033]">{c.shelter_name} ({c.area})</span>
                          <div className="flex items-center gap-2">
                            <span className="text-[#5B6475]">{c.current_occupancy}/{c.capacity} ({c.occupancy_percent}%)</span>
                            <StatusBadge status={c.status === 'OPEN' ? 'available' : c.status === 'FULL' ? 'high' : 'rejected'} label={c.status} />
                          </div>
                        </div>
                        <div className="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                          <div className="h-full bg-teal-600 rounded-full" style={{ width: `${c.occupancy_percent}%` }} />
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="p-4 rounded-xl border border-[#D8DEE8] space-y-3">
                <h3 className="text-sm font-bold text-[#172033]">
                  Completed Rescue Operations ({completedRescues.total_completed ?? 0})
                </h3>
                {(completedRescues.records || []).length === 0 ? (
                  <p className="text-[#5B6475]">No completed SOS rescue operations recorded yet.</p>
                ) : (
                  <div className="overflow-x-auto">
                    <table className="w-full text-left">
                      <thead className="border-b border-[#D8DEE8] text-[10px] uppercase text-[#5B6475]">
                        <tr>
                          <th className="py-2">Tracking</th>
                          <th className="py-2">Emergency &amp; Location</th>
                          <th className="py-2">Camp</th>
                          <th className="py-2">Status</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-slate-100">
                        {completedRescues.records.map((rec) => (
                          <tr key={rec.id}>
                            <td className="py-2 font-mono font-bold text-[#172033]">{rec.request_number}</td>
                            <td className="py-2">
                              <p className="font-semibold text-[#172033]">{rec.emergency_type}</p>
                              <p className="text-[11px] text-[#5B6475]">{rec.location_name}</p>
                            </td>
                            <td className="py-2 text-[#5B6475]">{rec.camp_name || '—'}</td>
                            <td className="py-2"><StatusBadge status={rec.status} /></td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </div>
            </div>
          </>
        )}
      </div>
    </section>
  );
}
