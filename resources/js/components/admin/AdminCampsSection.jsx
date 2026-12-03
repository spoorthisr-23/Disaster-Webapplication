import React, { useState, useEffect, useCallback } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Search, Home, UserCheck } from 'lucide-react';

export function AdminCampsSection() {
  const [camps, setCamps] = useState([]);
  const [orgs, setOrgs] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [orgFilter, setOrgFilter] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const qs = new URLSearchParams();
      if (search.trim()) qs.set('search', search.trim());
      if (statusFilter) qs.set('status', statusFilter);
      if (orgFilter) qs.set('organization_id', orgFilter);
      const res = await api.adminCamps(qs.toString() ? `?${qs.toString()}` : '');
      setCamps(res.camps || []);
      setOrgs(res.organizations || []);
    } catch (err) {
      setError(err.message || 'Failed to load relief camps.');
    } finally {
      setLoading(false);
    }
  }, [search, statusFilter, orgFilter]);

  useEffect(() => {
    load();
  }, [load]);

  return (
    <div className="space-y-5">
      <div>
        <h2 className="text-lg font-bold text-[#172033]">Relief Camp Monitoring</h2>
        <p className="text-xs text-[#5B6475]">System-wide read-only visibility across all shelters, capacity utilization, and assigned Camp Admins.</p>
      </div>

      <AdminBanner error={error} onDismiss={() => setError(null)} />

      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex flex-wrap gap-3">
        <div className="relative flex-1 min-w-[200px]">
          <Search className="w-4 h-4 text-gray-400 absolute left-3 top-2.5" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search camp name, area, or address..."
            className="w-full h-9 pl-9 pr-3 rounded-xl border border-[#D8DEE8] text-xs"
          />
        </div>
        <select value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white">
          <option value="">All Statuses</option>
          <option value="OPEN">OPEN</option>
          <option value="FULL">FULL</option>
          <option value="CLOSED">CLOSED</option>
        </select>
        <select value={orgFilter} onChange={(e) => setOrgFilter(e.target.value)} className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white">
          <option value="">All Organizations</option>
          {orgs.map((o) => (
            <option key={o.id} value={o.id}>{o.name}</option>
          ))}
        </select>
      </div>

      {loading ? (
        <AdminLoadingState />
      ) : camps.length === 0 ? (
        <AdminEmptyState title="No relief camps matched" subtitle="Adjust search or organization filters." />
      ) : (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] uppercase text-[10px]">
                <tr>
                  <th className="px-4 py-3">Camp Name &amp; Organization</th>
                  <th className="px-4 py-3">Location</th>
                  <th className="px-4 py-3">Capacity &amp; Occupancy</th>
                  <th className="px-4 py-3">Available Spots</th>
                  <th className="px-4 py-3">Assigned Camp Admin</th>
                  <th className="px-4 py-3">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {camps.map((c) => (
                  <tr key={c.shelter_id} className="hover:bg-slate-50/70">
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-2">
                        <Home className="w-4 h-4 text-blue-600 shrink-0" />
                        <div>
                          <p className="font-bold text-[#172033]">{c.shelter_name}</p>
                          <p className="text-[11px] text-[#5B6475]">{c.organization_name || 'Central Relief'}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3">
                      <p className="font-medium text-[#172033]">{c.area}</p>
                      {c.address && <p className="text-[11px] text-[#5B6475]">{c.address}</p>}
                    </td>
                    <td className="px-4 py-3 min-w-[170px]">
                      <div className="flex justify-between text-[11px] mb-1">
                        <span className="font-semibold text-[#172033]">{c.current_occupancy} / {c.capacity}</span>
                        <span className="text-[#5B6475]">{c.occupancy_percent}%</span>
                      </div>
                      <div className="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                        <div
                          className={`h-full rounded-full ${c.occupancy_percent >= 90 ? 'bg-rose-600' : c.occupancy_percent >= 65 ? 'bg-amber-500' : 'bg-emerald-600'}`}
                          style={{ width: `${c.occupancy_percent}%` }}
                        />
                      </div>
                    </td>
                    <td className="px-4 py-3 font-bold text-[#172033]">{c.available_capacity}</td>
                    <td className="px-4 py-3">
                      {c.camp_admins?.length > 0 ? (
                        c.camp_admins.map((ca) => (
                          <div key={ca.id} className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-blue-50 text-blue-800 text-[11px] font-semibold mr-1">
                            <UserCheck className="w-3 h-3" />
                            {ca.name}
                          </div>
                        ))
                      ) : (
                        <span className="text-[11px] text-[#8896AB]">Unassigned</span>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <StatusBadge
                        status={c.status === 'OPEN' ? 'available' : c.status === 'FULL' ? 'high' : 'rejected'}
                        label={c.status}
                      />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </div>
  );
}
