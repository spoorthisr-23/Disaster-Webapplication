import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminBanner, AdminEmptyState, AdminLoadingState } from './AdminUi';
import { HeartHandshake, RefreshCw, Search, UserCheck, UserX } from 'lucide-react';

export function AdminVolunteersSection() {
  const [volunteers, setVolunteers] = useState([]);
  const [orgs, setOrgs] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [search, setSearch] = useState('');
  const [orgFilter, setOrgFilter] = useState('');
  const [accountFilter, setAccountFilter] = useState('');
  const [busyUserId, setBusyUserId] = useState(null);

  const load = useCallback(async (showSpinner = true) => {
    if (showSpinner) setLoading(true);
    setError(null);
    try {
      const res = await api.adminVolunteers();
      setVolunteers(Array.isArray(res?.volunteers) ? res.volunteers : []);
      setOrgs(Array.isArray(res?.organizations) ? res.organizations : []);
    } catch (err) {
      setError(err?.message || 'Failed to load platform volunteer registrations.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    let active = true;
    api.adminVolunteers()
      .then((res) => {
        if (!active) return;
        setVolunteers(Array.isArray(res?.volunteers) ? res.volunteers : []);
        setOrgs(Array.isArray(res?.organizations) ? res.organizations : []);
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Failed to load platform volunteer registrations.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    return volunteers.filter((v) => {
      if (orgFilter && String(v.organization_id || '') !== String(orgFilter)) return false;
      if (accountFilter === 'active' && !v.user_is_active) return false;
      if (accountFilter === 'inactive' && v.user_is_active) return false;
      if (!q) return true;
      const hay = `${v.name || ''} ${v.volunteer_code || ''} ${v.email || ''} ${v.skills || ''} ${v.organization_name || ''}`.toLowerCase();
      return hay.includes(q);
    });
  }, [volunteers, search, orgFilter, accountFilter]);

  const handleToggleAccountStatus = async (v) => {
    if (!v.user_id) return;
    setBusyUserId(v.user_id);
    setError(null);
    setSuccess(null);
    try {
      const res = await api.adminUpdateUserStatus(v.user_id, !v.user_is_active);
      setSuccess(res.message || `Updated account status for ${v.name}.`);
      await load(false);
    } catch (err) {
      setError(err?.message || 'Unable to update volunteer account status.');
    } finally {
      setBusyUserId(null);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Volunteer Management</h2>
          <p className="text-xs text-[#5B6475]">Monitor volunteer registrations, organization/camp links, and account status across all organizations.</p>
        </div>
        <button
          type="button"
          onClick={() => load(true)}
          disabled={loading}
          className="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white hover:bg-slate-50 text-xs font-semibold text-[#172033] cursor-pointer"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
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
            placeholder="Search volunteer name, code, email, or skills..."
            className="w-full h-9 pl-9 pr-3 rounded-xl border border-[#D8DEE8] text-xs"
          />
        </div>
        <select value={orgFilter} onChange={(e) => setOrgFilter(e.target.value)} className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white">
          <option value="">All Organizations</option>
          {orgs.map((o) => (
            <option key={o.id} value={o.id}>{o.name}</option>
          ))}
        </select>
        <select value={accountFilter} onChange={(e) => setAccountFilter(e.target.value)} className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white">
          <option value="">All Account Statuses</option>
          <option value="active">Active Accounts</option>
          <option value="inactive">Suspended Accounts</option>
        </select>
      </div>

      {loading ? (
        <AdminLoadingState />
      ) : filtered.length === 0 ? (
        <AdminEmptyState title="No volunteers matched" subtitle="Adjust search or organization filters." />
      ) : (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] uppercase text-[10px]">
                <tr>
                  <th className="px-4 py-3">Volunteer</th>
                  <th className="px-4 py-3">Organization &amp; Camp</th>
                  <th className="px-4 py-3">Skills</th>
                  <th className="px-4 py-3">Availability</th>
                  <th className="px-4 py-3">Account Status</th>
                  <th className="px-4 py-3 text-right">Governance</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filtered.map((v) => (
                  <tr key={v.volunteer_id} className="hover:bg-slate-50/70">
                    <td className="px-4 py-3">
                      <div className="flex items-start gap-2">
                        <HeartHandshake className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
                        <div>
                          <p className="font-bold text-[#172033]">
                            {v.name} <span className="font-mono text-[10px] text-[#5B6475]">({v.volunteer_code})</span>
                          </p>
                          <p className="text-[11px] text-[#5B6475]">{v.email || 'No login linked'} · {v.phone || '—'}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3">
                      <p className="font-semibold text-[#172033]">{v.organization_name || 'Unassigned Organization'}</p>
                      <p className="text-[11px] text-[#5B6475]">{v.shelter_name || 'No approved camp'}</p>
                    </td>
                    <td className="px-4 py-3 text-[11px] text-[#5B6475] max-w-[190px]">{v.skills || 'General relief'}</td>
                    <td className="px-4 py-3">
                      <StatusBadge
                        status={v.is_available ? 'available' : v.assignment_status || 'assigned'}
                        label={v.is_available ? 'Available' : (v.assignment_status || 'Assigned')}
                      />
                    </td>
                    <td className="px-4 py-3">
                      <StatusBadge
                        status={v.user_is_active ? 'completed' : 'rejected'}
                        label={v.user_is_active ? 'Active' : 'Suspended'}
                      />
                    </td>
                    <td className="px-4 py-3 text-right">
                      {v.user_id ? (
                        <button
                          type="button"
                          disabled={busyUserId === v.user_id}
                          onClick={() => handleToggleAccountStatus(v)}
                          className={`inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg font-semibold cursor-pointer ${
                            v.user_is_active
                              ? 'bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200'
                              : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200'
                          }`}
                        >
                          {v.user_is_active ? <UserX className="w-3.5 h-3.5" /> : <UserCheck className="w-3.5 h-3.5" />}
                          <span>{v.user_is_active ? 'Deactivate' : 'Activate'}</span>
                        </button>
                      ) : (
                        <span className="text-[11px] text-[#8896AB]">Profile only</span>
                      )}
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
