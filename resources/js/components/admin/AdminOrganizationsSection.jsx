import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Building2, Search, Eye, CheckCircle2, Ban, X } from 'lucide-react';

export function AdminOrganizationsSection() {
  const [orgs, setOrgs] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [detail, setDetail] = useState(null);
  const requestSeqRef = useRef(0);

  const load = useCallback(async (silent = false) => {
    const seq = ++requestSeqRef.current;
    if (!silent) {
      setLoading(true);
    }
    setError(null);
    try {
      const res = await api.adminOrganizations();
      if (seq !== requestSeqRef.current) return;
      if (!Array.isArray(res?.organizations)) {
        throw new Error('Unexpected response while loading organizations.');
      }
      setOrgs(res.organizations);
    } catch (err) {
      if (seq !== requestSeqRef.current) return;
      setError(err.message || 'Failed to load organizations.');
    } finally {
      if (seq === requestSeqRef.current) {
        setLoading(false);
      }
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const filteredOrgs = useMemo(() => {
    const q = search.trim().toLowerCase();
    return orgs.filter((org) => {
      if (statusFilter && String(org.status || '').toLowerCase() !== statusFilter) {
        return false;
      }
      if (q) {
        const hay = `${org.name || ''} ${org.area || ''} ${org.email || ''} ${org.registration_number || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }, [orgs, search, statusFilter]);

  const handleToggleStatus = async (org, nextStatus) => {
    setError(null);
    setSuccess(null);
    try {
      const res = await api.adminUpdateOrganizationStatus(org.id, nextStatus);
      setSuccess(res.message || 'Organization status updated.');
      await load(true);
      if (detail?.organization?.id === org.id) {
        const refreshed = await api.adminOrganizationDetail(org.id);
        setDetail(refreshed);
      }
    } catch (err) {
      setError(err.message || 'Failed to update organization status.');
    }
  };

  const openDetails = async (id) => {
    setError(null);
    try {
      const res = await api.adminOrganizationDetail(id);
      setDetail(res);
    } catch (err) {
      setError(err.message || 'Failed to load organization details.');
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Organization Management</h2>
          <p className="text-xs text-[#5B6475]">Monitor registered relief agencies, inspect activity summaries, and activate or suspend organizations.</p>
        </div>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      {/* Filter Bar */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex flex-wrap gap-3 items-center">
        <div className="relative flex-1 min-w-[200px]">
          <Search className="w-4 h-4 text-gray-400 absolute left-3 top-2.5" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search by organization name, area, or email..."
            className="w-full h-9 pl-9 pr-3 rounded-xl border border-[#D8DEE8] text-xs focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>
        <select
          value={statusFilter}
          onChange={(e) => setStatusFilter(e.target.value)}
          className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white"
        >
          <option value="">All Statuses</option>
          <option value="active">Active</option>
          <option value="pending_verification">Pending Verification</option>
          <option value="suspended">Suspended</option>
        </select>
      </div>

      {loading ? (
        <AdminLoadingState />
      ) : filteredOrgs.length === 0 ? (
        <AdminEmptyState title="No organizations matched" subtitle="Adjust filters or await new organization registrations." />
      ) : (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] uppercase text-[10px]">
                <tr>
                  <th className="px-4 py-3">Organization</th>
                  <th className="px-4 py-3">Type</th>
                  <th className="px-4 py-3">Contact &amp; Location</th>
                  <th className="px-4 py-3">Operations Summary</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredOrgs.map((org) => (
                  <tr key={org.id} className="hover:bg-slate-50/70">
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-2.5">
                        <div className="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                          <Building2 className="w-4 h-4" />
                        </div>
                        <div>
                          <p className="font-bold text-[#172033]">{org.name}</p>
                          <p className="text-[11px] text-[#5B6475]">Reg: {org.registration_number}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3 capitalize font-medium text-[#172033]">{org.type?.replace('_', ' ')}</td>
                    <td className="px-4 py-3">
                      <p className="font-medium text-[#172033]">{org.area}</p>
                      <p className="text-[11px] text-[#5B6475]">{org.email} · {org.phone}</p>
                    </td>
                    <td className="px-4 py-3 text-[11px] text-[#5B6475]">
                      {org.shelters_count} camps · {org.volunteers_count} volunteers · {org.distributions_count} dispatches
                    </td>
                    <td className="px-4 py-3">
                      <StatusBadge
                        status={org.status === 'active' ? 'completed' : org.status === 'suspended' ? 'rejected' : 'pending'}
                        label={org.status?.replace('_', ' ')}
                      />
                    </td>
                    <td className="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                      <button
                        type="button"
                        onClick={() => openDetails(org.id)}
                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#D8DEE8] text-[#172033] hover:bg-slate-100 font-semibold cursor-pointer"
                      >
                        <Eye className="w-3.5 h-3.5" />
                        Details
                      </button>
                      {org.status !== 'active' ? (
                        <button
                          type="button"
                          onClick={() => handleToggleStatus(org, 'active')}
                          className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 font-semibold cursor-pointer"
                        >
                          <CheckCircle2 className="w-3.5 h-3.5" />
                          Activate
                        </button>
                      ) : (
                        <button
                          type="button"
                          onClick={() => handleToggleStatus(org, 'suspended')}
                          className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-600 text-white hover:bg-rose-700 font-semibold cursor-pointer"
                        >
                          <Ban className="w-3.5 h-3.5" />
                          Deactivate
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Organization Detail Modal */}
      {detail && (
        <div className="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-[#D8DEE8] max-w-2xl w-full max-h-[85vh] overflow-y-auto p-6 space-y-4 shadow-xl">
            <div className="flex items-start justify-between">
              <div>
                <h3 className="text-base font-bold text-[#172033]">{detail.organization.name}</h3>
                <p className="text-xs text-[#5B6475]">
                  {detail.organization.type} · {detail.organization.area} · {detail.organization.email}
                </p>
              </div>
              <button type="button" onClick={() => setDetail(null)} className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>

            {detail.organization.description && (
              <p className="text-xs text-[#5B6475] bg-slate-50 p-3 rounded-xl">{detail.organization.description}</p>
            )}

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
              <div className="p-3 rounded-xl border border-[#D8DEE8]">
                <p className="text-lg font-bold text-[#172033]">{detail.stats.shelters_count}</p>
                <p className="text-[11px] text-[#5B6475]">Camps</p>
              </div>
              <div className="p-3 rounded-xl border border-[#D8DEE8]">
                <p className="text-lg font-bold text-[#172033]">{detail.stats.volunteers_count}</p>
                <p className="text-[11px] text-[#5B6475]">Volunteers</p>
              </div>
              <div className="p-3 rounded-xl border border-[#D8DEE8]">
                <p className="text-lg font-bold text-[#172033]">{detail.stats.total_resource_units}</p>
                <p className="text-[11px] text-[#5B6475]">Resource Units</p>
              </div>
              <div className="p-3 rounded-xl border border-[#D8DEE8]">
                <p className="text-lg font-bold text-[#172033]">{detail.stats.distributions_count}</p>
                <p className="text-[11px] text-[#5B6475]">Distributions</p>
              </div>
            </div>

            <div>
              <h4 className="text-xs font-bold text-[#172033] mb-2">Recent Relief Activities</h4>
              {detail.recent_distributions?.length === 0 && detail.recent_requests?.length === 0 ? (
                <p className="text-xs text-[#5B6475]">No recent distribution or rescue records linked.</p>
              ) : (
                <ul className="space-y-1.5 text-xs">
                  {(detail.recent_distributions || []).slice(0, 5).map((d) => (
                    <li key={`d-${d.distribution_id}`} className="p-2 rounded-lg bg-slate-50 flex justify-between">
                      <span>Dispatched {d.quantity_distributed}x {d.resource?.item_name || `Resource #${d.resource_id}`}</span>
                      <StatusBadge status={d.delivery_status || 'completed'} />
                    </li>
                  ))}
                  {(detail.recent_requests || []).slice(0, 5).map((r) => (
                    <li key={`r-${r.id}`} className="p-2 rounded-lg bg-slate-50 flex justify-between">
                      <span>{r.request_number}: {r.request_type} ({r.location_name || 'GPS'})</span>
                      <StatusBadge status={r.status} />
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
