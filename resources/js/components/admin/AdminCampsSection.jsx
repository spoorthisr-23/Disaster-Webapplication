import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Search, Home, UserCheck, RefreshCw } from 'lucide-react';

export function AdminCampsSection() {
  const [camps, setCamps] = useState([]);
  const [orgs, setOrgs] = useState([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState(null);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [orgFilter, setOrgFilter] = useState('');
  const [success, setSuccess] = useState(null);
  const [assigningCampId, setAssigningCampId] = useState(null);
  const requestSeqRef = useRef(0);

  const load = useCallback(async (silent = false) => {
    const seq = ++requestSeqRef.current;
    if (silent) {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    setError(null);
    try {
      const res = await api.adminCamps();
      if (seq !== requestSeqRef.current) return;
      if (!Array.isArray(res?.camps)) {
        throw new Error('Unexpected response while loading relief camps.');
      }
      setCamps(res.camps);
      setOrgs(Array.isArray(res.organizations) ? res.organizations : []);
    } catch (err) {
      if (seq !== requestSeqRef.current) return;
      setError(err.message || 'Failed to load relief camps.');
    } finally {
      if (seq === requestSeqRef.current) {
        setLoading(false);
        setRefreshing(false);
      }
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const filteredCamps = useMemo(() => {
    const q = search.trim().toLowerCase();
    return camps.filter((c) => {
      if (statusFilter && String(c.status || '').toUpperCase() !== statusFilter) {
        return false;
      }
      if (orgFilter && String(c.organization_id || '') !== String(orgFilter)) {
        return false;
      }
      if (q) {
        const hay = `${c.shelter_name || ''} ${c.area || ''} ${c.address || ''} ${c.organization_name || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }, [camps, search, statusFilter, orgFilter]);

  const handleAssignOrganization = async (camp, nextOrgId) => {
    setError(null);
    setSuccess(null);
    setAssigningCampId(camp.shelter_id);
    try {
      const payloadOrgId = nextOrgId ? Number(nextOrgId) : null;
      const res = await api.adminAssignCampOrganization(camp.shelter_id, payloadOrgId);
      setSuccess(res.message || `Updated ownership for ${camp.shelter_name}.`);
      await load(true);
    } catch (err) {
      setError(err.message || 'Unable to assign relief camp organization.');
    } finally {
      setAssigningCampId(null);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Relief Camp Monitoring &amp; Ownership</h2>
          <p className="text-xs text-[#5B6475]">System-wide visibility across shelters, capacity utilization, organization ownership, and assigned Camp Admins.</p>
        </div>
        <button
          type="button"
          onClick={() => load(true)}
          disabled={loading || refreshing}
          className="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white hover:bg-slate-50 text-xs font-semibold text-[#172033] disabled:opacity-60 cursor-pointer"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${refreshing ? 'animate-spin' : ''}`} />
          Refresh
        </button>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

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
      ) : filteredCamps.length === 0 ? (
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
                {filteredCamps.map((c) => (
                  <tr key={c.shelter_id} className="hover:bg-slate-50/70">
                    <td className="px-4 py-3">
                      <div className="flex items-start gap-2">
                        <Home className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
                        <div className="space-y-1">
                          <p className="font-bold text-[#172033]">{c.shelter_name}</p>
                          <select
                            aria-label={`Organization owner for ${c.shelter_name}`}
                            disabled={assigningCampId === c.shelter_id}
                            value={c.organization_id ?? ''}
                            onChange={(e) => handleAssignOrganization(c, e.target.value)}
                            className="h-7 px-2 rounded-lg border border-[#D8DEE8] bg-white text-[11px] font-medium text-[#172033]"
                          >
                            <option value="">Unassigned (Central)</option>
                            {orgs.map((o) => (
                              <option key={o.id} value={o.id}>{o.name}</option>
                            ))}
                          </select>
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
