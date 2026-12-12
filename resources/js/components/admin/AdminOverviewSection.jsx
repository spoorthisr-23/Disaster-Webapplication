import React, { useState, useEffect, useCallback } from 'react';
import { api } from '../../api';
import { AdminLoadingState, AdminBanner, AdminBarChart } from './AdminUi';
import {
  Building2,
  HeartHandshake,
  Home,
  AlertOctagon,
  Clock,
  ShieldAlert,
  Activity,
  Package,
  RefreshCw,
  ArrowUpRight,
} from 'lucide-react';

export function AdminOverviewSection({ onSelectSection }) {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.adminOverview();
      setData(res);
    } catch (err) {
      setError(err.message || 'Failed to load Admin overview.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  if (loading) return <AdminLoadingState label="Loading system-wide metrics from live database..." />;

  const m = data?.metrics || {};
  const charts = data?.charts || {};
  const recent = data?.recent_activities || [];

  const cards = [
    { label: 'Registered Organizations', value: m.total_organizations ?? 0, sub: `${m.active_organizations ?? 0} active`, icon: Building2, color: 'text-blue-600 bg-blue-50', nav: 'organizations' },
    { label: 'Registered Volunteers', value: m.total_volunteers ?? 0, sub: `${m.available_volunteers ?? 0} available`, icon: HeartHandshake, color: 'text-emerald-600 bg-emerald-50', nav: 'volunteers' },
    { label: 'Relief Camps & Shelters', value: m.total_camps ?? 0, sub: `${m.open_camps ?? 0} open`, icon: Home, color: 'text-indigo-600 bg-indigo-50', nav: 'camps' },
    { label: 'Total Incoming SOS', value: m.total_sos_requests ?? 0, sub: 'All rescue & SOS requests', icon: AlertOctagon, color: 'text-rose-600 bg-rose-50', nav: 'monitoring' },
    { label: 'Pending SOS Requests', value: m.pending_sos_requests ?? 0, sub: 'Managed by organizations', icon: Clock, color: 'text-amber-600 bg-amber-50', nav: 'monitoring' },
    { label: 'Active Rescue Ops', value: m.active_rescue_operations ?? 0, sub: 'Assigned & in progress', icon: Activity, color: 'text-teal-600 bg-teal-50', nav: 'monitoring' },
    { label: 'Active Disaster Events', value: m.active_disaster_events ?? 0, sub: `${m.total_disaster_events ?? 0} total events`, icon: ShieldAlert, color: 'text-orange-600 bg-orange-50', nav: 'monitoring' },
    { label: 'Platform Users & Stock', value: m.total_users ?? (m.total_resource_units ?? 0), sub: `${(m.total_resource_units ?? 0).toLocaleString()} relief units platform-wide`, icon: Package, color: 'text-purple-600 bg-purple-50', nav: 'users' },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">System-Wide Command Overview</h2>
          <p className="text-xs text-[#5B6475]">Real-time supervisory metrics across all organizations, camps, SOS alerts, and rescue teams.</p>
        </div>
        <button
          type="button"
          onClick={load}
          className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-[#D8DEE8] text-[#172033] hover:bg-slate-50 cursor-pointer"
        >
          <RefreshCw className="w-3.5 h-3.5" />
          Refresh Live Data
        </button>
      </div>

      <AdminBanner error={error} onDismiss={() => setError(null)} />

      {/* 8 KPI Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {cards.map((card) => {
          const Icon = card.icon;
          return (
            <button
              key={card.label}
              type="button"
              onClick={() => onSelectSection?.(card.nav)}
              className="bg-white rounded-2xl border border-[#D8DEE8] p-4 text-left hover:border-blue-300 hover:shadow-sm transition cursor-pointer group"
            >
              <div className="flex items-start justify-between">
                <div className={`w-10 h-10 rounded-xl flex items-center justify-center ${card.color}`}>
                  <Icon className="w-5 h-5" />
                </div>
                <ArrowUpRight className="w-4 h-4 text-slate-300 group-hover:text-blue-600 transition" />
              </div>
              <div className="mt-3">
                <p className="text-2xl font-extrabold text-[#172033]">{card.value}</p>
                <p className="text-xs font-bold text-[#172033] mt-0.5">{card.label}</p>
                <p className="text-[11px] text-[#5B6475] mt-0.5">{card.sub}</p>
              </div>
            </button>
          );
        })}
      </div>

      {/* Charts */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <AdminBarChart
          title="SOS Requests by Status"
          subtitle="Live distribution across intake and completion"
          items={charts.sos_by_status || []}
          barColorClass="bg-blue-600"
        />
        <AdminBarChart
          title="SOS Requests by Priority"
          subtitle="Critical, high, medium, and low triage"
          items={(charts.sos_by_priority || []).map((i) => ({
            ...i,
            colorClass:
              i.priority === 'critical'
                ? 'bg-rose-600'
                : i.priority === 'high'
                ? 'bg-orange-500'
                : i.priority === 'medium'
                ? 'bg-amber-500'
                : 'bg-slate-400',
          }))}
        />
        <AdminBarChart
          title="Disasters by Type"
          subtitle="Registered disaster hazards on platform"
          items={charts.disasters_by_type || []}
          barColorClass="bg-indigo-600"
        />
      </div>

      {/* Recent System Activity */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5">
        <div className="flex items-center justify-between mb-4">
          <div>
            <h3 className="text-sm font-bold text-[#172033]">Recent System Activity</h3>
            <p className="text-xs text-[#5B6475]">Latest SOS alerts, assignments, and administrative updates</p>
          </div>
          <button
            type="button"
            onClick={() => onSelectSection?.('logs')}
            className="text-xs font-semibold text-blue-600 hover:underline cursor-pointer"
          >
            View All Logs
          </button>
        </div>

        {recent.length === 0 ? (
          <p className="text-xs text-[#5B6475] py-4">No recent activities recorded yet.</p>
        ) : (
          <div className="divide-y divide-slate-100">
            {recent.map((item) => (
              <div key={item.id} className="py-2.5 flex items-start justify-between gap-4 text-xs">
                <div>
                  <span className="inline-block px-2 py-0.5 rounded bg-slate-100 text-[#172033] font-semibold uppercase text-[10px] mr-2">
                    {item.category}
                  </span>
                  <span className="text-[#172033] font-medium">{item.summary}</span>
                  <p className="text-[11px] text-[#5B6475] mt-0.5">By {item.actor}</p>
                </div>
                <span className="text-[11px] text-[#5B6475] whitespace-nowrap">
                  {item.timestamp ? new Date(item.timestamp).toLocaleString() : '—'}
                </span>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
