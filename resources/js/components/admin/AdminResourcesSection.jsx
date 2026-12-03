import React, { useState, useEffect, useCallback } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Package, AlertTriangle } from 'lucide-react';

export function AdminResourcesSection() {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [orgFilter, setOrgFilter] = useState('');
  const [shortagesOnly, setShortagesOnly] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const qs = new URLSearchParams();
      if (orgFilter) qs.set('organization_id', orgFilter);
      if (shortagesOnly) qs.set('shortages_only', '1');
      const res = await api.adminResources(qs.toString() ? `?${qs.toString()}` : '');
      setData(res);
    } catch (err) {
      setError(err.message || 'Failed to load resource monitoring data.');
    } finally {
      setLoading(false);
    }
  }, [orgFilter, shortagesOnly]);

  useEffect(() => {
    load();
  }, [load]);

  if (loading) return <AdminLoadingState label="Monitoring system-wide inventory and supply requests..." />;

  const summary = data?.summary || {};
  const resources = data?.resources || [];
  const reliefRequests = data?.relief_requests || [];
  const supplyRequests = data?.supply_requests || [];
  const orgs = data?.organizations || [];

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-lg font-bold text-[#172033]">System-Wide Resource Monitoring</h2>
        <p className="text-xs text-[#5B6475]">Monitor overall supply availability, organization warehouses, low-stock shortages, and camp/citizen supply requests.</p>
      </div>

      <AdminBanner error={error} onDismiss={() => setError(null)} />

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
          <p className="text-xs text-[#5B6475] font-semibold">Total Stock Units</p>
          <p className="text-2xl font-extrabold text-[#172033] mt-1">{(summary.total_units ?? 0).toLocaleString()}</p>
          <p className="text-[11px] text-[#5B6475] mt-0.5">Across {summary.total_items ?? 0} tracked items</p>
        </div>
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
          <p className="text-xs text-[#5B6475] font-semibold">Shortage Alerts (&le; 50 units)</p>
          <p className="text-2xl font-extrabold text-rose-600 mt-1">{summary.shortage_items_count ?? 0}</p>
          <p className="text-[11px] text-[#5B6475] mt-0.5">Requires replenishment</p>
        </div>
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
          <p className="text-xs text-[#5B6475] font-semibold">Pending Supply Requests</p>
          <p className="text-2xl font-extrabold text-amber-600 mt-1">{summary.pending_requests_count ?? 0}</p>
          <p className="text-[11px] text-[#5B6475] mt-0.5">From camps &amp; citizens</p>
        </div>
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4">
          <p className="text-xs text-[#5B6475] font-semibold">Fulfilled Requests</p>
          <p className="text-2xl font-extrabold text-emerald-600 mt-1">{summary.fulfilled_requests_count ?? 0}</p>
          <p className="text-[11px] text-[#5B6475] mt-0.5">Completed dispatches</p>
        </div>
      </div>

      {/* Filters */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex flex-wrap items-center gap-3">
        <select value={orgFilter} onChange={(e) => setOrgFilter(e.target.value)} className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white">
          <option value="">All Organizations</option>
          {orgs.map((o) => (
            <option key={o.id} value={o.id}>{o.name}</option>
          ))}
        </select>
        <label className="inline-flex items-center gap-2 text-xs font-semibold text-[#172033] cursor-pointer">
          <input type="checkbox" checked={shortagesOnly} onChange={(e) => setShortagesOnly(e.target.checked)} className="rounded" />
          Show Low-Stock Shortages Only
        </label>
      </div>

      {/* Resource Stock Table */}
      {resources.length === 0 ? (
        <AdminEmptyState title="No resources matched" subtitle="No warehouse items match the selected filter." />
      ) : (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] uppercase text-[10px]">
                <tr>
                  <th className="px-4 py-3">Item &amp; Category</th>
                  <th className="px-4 py-3">Managed By</th>
                  <th className="px-4 py-3">Warehouse</th>
                  <th className="px-4 py-3">Quantity Available</th>
                  <th className="px-4 py-3">Condition</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {resources.map((r) => (
                  <tr key={r.resource_id} className="hover:bg-slate-50/70">
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-2">
                        <Package className="w-4 h-4 text-blue-600 shrink-0" />
                        <div>
                          <p className="font-bold text-[#172033]">{r.item_name}</p>
                          <p className="text-[11px] text-[#5B6475] capitalize">{r.category}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3 font-medium text-[#172033]">{r.organization_name}</td>
                    <td className="px-4 py-3 text-[#5B6475]">{r.warehouse_location}</td>
                    <td className="px-4 py-3 font-bold text-[#172033]">{r.quantity_available} {r.unit}</td>
                    <td className="px-4 py-3">
                      {r.is_shortage ? (
                        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800 border border-rose-200">
                          <AlertTriangle className="w-3 h-3" /> Low Stock
                        </span>
                      ) : (
                        <StatusBadge status="available" label="Healthy Stock" />
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Pending & Fulfilled Resource / Supply Requests */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
          <h3 className="text-sm font-bold text-[#172033]">Relief Resource Requests ({reliefRequests.length})</h3>
          {reliefRequests.length === 0 ? (
            <p className="text-xs text-[#5B6475]">No relief resource requests submitted.</p>
          ) : (
            <div className="space-y-2 text-xs">
              {reliefRequests.slice(0, 8).map((req) => (
                <div key={req.request_id} className="p-3 rounded-xl bg-slate-50 flex items-center justify-between gap-2">
                  <div>
                    <p className="font-bold text-[#172033]">{req.resource_type_needed} ({req.quantity_needed})</p>
                    <p className="text-[11px] text-[#5B6475]">{req.area} · {req.citizen_name}</p>
                  </div>
                  <StatusBadge status={req.status} />
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
          <h3 className="text-sm font-bold text-[#172033]">Camp Supply Requests ({supplyRequests.length})</h3>
          {supplyRequests.length === 0 ? (
            <p className="text-xs text-[#5B6475]">No pending or fulfilled camp supply requests in queue.</p>
          ) : (
            <div className="space-y-2 text-xs">
              {supplyRequests.slice(0, 8).map((sr) => (
                <div key={sr.id} className="p-3 rounded-xl bg-slate-50 flex items-center justify-between gap-2">
                  <div>
                    <p className="font-bold text-[#172033]">{sr.shelter_name || 'Relief Camp'}</p>
                    <p className="text-[11px] text-[#5B6475]">Requested by {sr.requested_by_name || 'Camp Admin'}</p>
                  </div>
                  <StatusBadge status={sr.status} />
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
