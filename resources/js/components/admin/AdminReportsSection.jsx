import React, { useState, useEffect, useCallback } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminBanner, AdminBarChart } from './AdminUi';
import { RefreshCw } from 'lucide-react';

export function AdminReportsSection() {
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.adminReports();
      setReport(res);
    } catch (err) {
      setError(err.message || 'Failed to generate analytics report.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  if (loading) return <AdminLoadingState label="Compiling live reports from TiDB Cloud..." />;

  const rescue = report?.rescue_summary || {};
  const disasters = report?.disaster_wise_rescues || [];
  const orgs = report?.organization_wise_activities || [];
  const assignments = report?.volunteer_assignments || {};
  const camps = report?.camp_occupancy || [];
  const resSummary = report?.resource_summary || {};

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Reports &amp; Analytics</h2>
          <p className="text-xs text-[#5B6475]">Live operational metrics across rescue requests, disasters, organizations, volunteers, camps, and resources.</p>
        </div>
        <button
          type="button"
          onClick={load}
          className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-[#D8DEE8] hover:bg-slate-50 cursor-pointer"
        >
          <RefreshCw className="w-3.5 h-3.5" />
          Recompute Reports
        </button>
      </div>

      <AdminBanner error={error} onDismiss={() => setError(null)} />

      {/* Top Rescue Summary */}
      <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
          <p className="text-xs text-[#5B6475]">Total Rescue Requests</p>
          <p className="text-2xl font-extrabold text-[#172033] mt-1">{rescue.total ?? 0}</p>
        </div>
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
          <p className="text-xs text-[#5B6475]">Pending Requests</p>
          <p className="text-2xl font-extrabold text-amber-600 mt-1">{rescue.pending ?? 0}</p>
        </div>
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
          <p className="text-xs text-[#5B6475]">Active Rescues</p>
          <p className="text-2xl font-extrabold text-blue-600 mt-1">{rescue.active ?? 0}</p>
        </div>
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
          <p className="text-xs text-[#5B6475]">Completed / Resolved</p>
          <p className="text-2xl font-extrabold text-emerald-600 mt-1">{rescue.completed ?? 0}</p>
        </div>
      </div>

      {/* Charts */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <AdminBarChart
          title="Disaster-Wise Rescue Requests"
          subtitle="Total requests linked per disaster event"
          items={disasters.map((d) => ({ label: d.title, count: d.requests_count }))}
          barColorClass="bg-blue-600"
        />
        <AdminBarChart
          title="Volunteer Assignment Statistics"
          subtitle={`${assignments.total_assignments ?? 0} total · ${assignments.activity_reports_count ?? 0} reports`}
          items={(assignments.by_status || []).map((s) => ({ label: s.status, count: s.count }))}
          barColorClass="bg-emerald-600"
        />
        <AdminBarChart
          title="Resource Stock by Category"
          subtitle={`${resSummary.total_distributions ?? 0} dispatches (${resSummary.total_units_distributed ?? 0} units)`}
          items={(resSummary.by_category || []).map((c) => ({ label: c.category, count: Number(c.available_units || 0) }))}
          barColorClass="bg-indigo-600"
        />
      </div>

      {/* Organization-wise Activities & Camp Occupancy */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
          <h3 className="text-sm font-bold text-[#172033]">Organization-Wise Relief Activities</h3>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="text-[#5B6475] border-b border-[#D8DEE8] text-[10px] uppercase">
                <tr>
                  <th className="py-2">Organization</th>
                  <th className="py-2">Camps</th>
                  <th className="py-2">Vols</th>
                  <th className="py-2">Stock</th>
                  <th className="py-2">Dispatches</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {orgs.map((o) => (
                  <tr key={o.id}>
                    <td className="py-2 font-semibold text-[#172033]">{o.name}</td>
                    <td className="py-2">{o.shelters_count}</td>
                    <td className="py-2">{o.volunteers_count}</td>
                    <td className="py-2">{o.resources_units}</td>
                    <td className="py-2">{o.distributions_count}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
          <h3 className="text-sm font-bold text-[#172033]">Relief Camp Occupancy Statistics</h3>
          <div className="space-y-3">
            {camps.map((c) => (
              <div key={c.shelter_id} className="text-xs space-y-1">
                <div className="flex justify-between items-center">
                  <span className="font-semibold text-[#172033]">{c.shelter_name} ({c.area})</span>
                  <div className="flex items-center gap-2">
                    <span className="text-[#5B6475]">{c.current_occupancy}/{c.capacity} ({c.occupancy_percent}%)</span>
                    <StatusBadge status={c.status === 'OPEN' ? 'available' : c.status === 'FULL' ? 'high' : 'rejected'} label={c.status} />
                  </div>
                </div>
                <div className="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                  <div className="h-full bg-blue-600 rounded-full" style={{ width: `${c.occupancy_percent}%` }} />
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
