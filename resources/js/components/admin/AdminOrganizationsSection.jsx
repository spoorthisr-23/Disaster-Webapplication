import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Building2, Search, Eye, CheckCircle2, Ban, X, Plus, AlertCircle } from 'lucide-react';

const emptyOrgForm = {
  name: '',
  type: 'ngo',
  registration_number: '',
  email: '',
  phone: '',
  area: '',
  status: 'active',
  description: '',
  create_coordinator: false,
  coordinator_name: '',
  coordinator_email: '',
  coordinator_password: '',
};

export function AdminOrganizationsSection() {
  const [orgs, setOrgs] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [detail, setDetail] = useState(null);
  const [createModalOpen, setCreateModalOpen] = useState(false);
  const [createForm, setCreateForm] = useState(emptyOrgForm);
  const [creating, setCreating] = useState(false);
  const [formError, setFormError] = useState(null);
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

  const openCreateModal = () => {
    setCreateForm(emptyOrgForm);
    setFormError(null);
    setCreateModalOpen(true);
  };

  const handleCreateOrganization = async (e) => {
    e.preventDefault();
    setFormError(null);
    setError(null);
    setSuccess(null);
    setCreating(true);
    try {
      const payload = {
        name: createForm.name.trim(),
        type: createForm.type,
        registration_number: createForm.registration_number.trim(),
        email: createForm.email.trim(),
        phone: createForm.phone.trim(),
        area: createForm.area.trim(),
        status: createForm.status,
        description: createForm.description.trim() || null,
        create_coordinator: createForm.create_coordinator,
      };
      if (createForm.create_coordinator) {
        payload.coordinator_name = createForm.coordinator_name.trim();
        payload.coordinator_email = createForm.coordinator_email.trim();
        payload.coordinator_password = createForm.coordinator_password;
      }
      const res = await api.adminCreateOrganization(payload);
      setCreateModalOpen(false);
      setSuccess(res.message || 'Organization created successfully.');
      await load();
    } catch (err) {
      setFormError(err.message || 'Unable to create organization.');
    } finally {
      setCreating(false);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Organization Management</h2>
          <p className="text-xs text-[#5B6475]">Monitor registered relief agencies, register new organizations, and activate or suspend organizations.</p>
        </div>
        <button
          type="button"
          onClick={openCreateModal}
          className="h-9 px-3.5 rounded-xl bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700 inline-flex items-center gap-1.5 cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          Add Organization
        </button>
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
                      {org.status === 'pending_verification' ? (
                        <>
                          <button
                            type="button"
                            onClick={() => handleToggleStatus(org, 'active')}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 font-semibold cursor-pointer"
                          >
                            <CheckCircle2 className="w-3.5 h-3.5" />
                            Approve &amp; Verify
                          </button>
                          <button
                            type="button"
                            onClick={() => handleToggleStatus(org, 'suspended')}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-600 text-white hover:bg-rose-700 font-semibold cursor-pointer"
                          >
                            <Ban className="w-3.5 h-3.5" />
                            Suspend
                          </button>
                        </>
                      ) : org.status !== 'active' ? (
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
                          Suspend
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

      {createModalOpen && (
        <div className="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-[#D8DEE8] max-w-lg w-full max-h-[90vh] overflow-y-auto p-6 space-y-4">
            <div className="flex items-start justify-between gap-4">
              <div>
                <h3 className="text-base font-bold text-[#172033]">Add Relief Organization</h3>
                <p className="text-xs text-[#5B6475]">Register a new relief organization and optionally create its coordinator login account.</p>
              </div>
              <button
                type="button"
                onClick={() => setCreateModalOpen(false)}
                className="p-1 rounded-lg hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            {formError && (
              <div className="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                <span>{formError}</span>
              </div>
            )}

            <form onSubmit={handleCreateOrganization} className="space-y-3 text-xs">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Organization Name</label>
                  <input
                    required
                    type="text"
                    maxLength={200}
                    value={createForm.name}
                    onChange={(e) => setCreateForm({ ...createForm, name: e.target.value })}
                    placeholder="e.g. Doctors Without Borders"
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Organization Type</label>
                  <select
                    value={createForm.type}
                    onChange={(e) => setCreateForm({ ...createForm, type: e.target.value })}
                    className="w-full h-9 px-2.5 rounded-xl border border-[#D8DEE8] bg-white"
                  >
                    <option value="ngo">NGO</option>
                    <option value="hospital">Hospital</option>
                    <option value="government">Government Agency</option>
                    <option value="rescue_agency">Rescue Agency</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Registration Number</label>
                  <input
                    required
                    type="text"
                    maxLength={100}
                    value={createForm.registration_number}
                    onChange={(e) => setCreateForm({ ...createForm, registration_number: e.target.value })}
                    placeholder="e.g. NGO-2026-MSF-02"
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Official Email</label>
                  <input
                    required
                    type="email"
                    maxLength={150}
                    value={createForm.email}
                    onChange={(e) => setCreateForm({ ...createForm, email: e.target.value })}
                    placeholder="ops@organization.org"
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Phone</label>
                  <input
                    required
                    type="text"
                    maxLength={30}
                    value={createForm.phone}
                    onChange={(e) => setCreateForm({ ...createForm, phone: e.target.value })}
                    placeholder="+91-9800000000"
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Primary Area / District</label>
                  <input
                    required
                    type="text"
                    maxLength={100}
                    value={createForm.area}
                    onChange={(e) => setCreateForm({ ...createForm, area: e.target.value })}
                    placeholder="e.g. West Metro Zone"
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Initial Status</label>
                  <select
                    value={createForm.status}
                    onChange={(e) => setCreateForm({ ...createForm, status: e.target.value })}
                    className="w-full h-9 px-2.5 rounded-xl border border-[#D8DEE8] bg-white"
                  >
                    <option value="active">Active</option>
                    <option value="pending_verification">Pending Verification</option>
                    <option value="suspended">Suspended</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="font-semibold text-[#172033] block mb-1">Description (Optional)</label>
                <textarea
                  rows={2}
                  maxLength={1000}
                  value={createForm.description}
                  onChange={(e) => setCreateForm({ ...createForm, description: e.target.value })}
                  placeholder="Mission scope, relief specialization, or operational coverage..."
                  className="w-full px-3 py-2 rounded-xl border border-[#D8DEE8]"
                />
              </div>

              <div className="pt-2 border-t border-[#E6EBF3]">
                <label className="inline-flex items-center gap-2 cursor-pointer font-semibold text-[#172033]">
                  <input
                    type="checkbox"
                    checked={createForm.create_coordinator}
                    onChange={(e) => setCreateForm({ ...createForm, create_coordinator: e.target.checked })}
                    className="rounded border-[#D8DEE8]"
                  />
                  Create initial Organization Coordinator login account
                </label>

                {createForm.create_coordinator && (
                  <div className="mt-3 p-3 rounded-xl bg-[#F8FAFD] border border-[#E6EBF3] space-y-3">
                    <div>
                      <label className="font-semibold text-[#172033] block mb-1">Coordinator Name</label>
                      <input
                        required={createForm.create_coordinator}
                        type="text"
                        maxLength={255}
                        value={createForm.coordinator_name}
                        onChange={(e) => setCreateForm({ ...createForm, coordinator_name: e.target.value })}
                        placeholder="e.g. Dr. Meera Nair"
                        className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white"
                      />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                      <div>
                        <label className="font-semibold text-[#172033] block mb-1">Coordinator Login Email</label>
                        <input
                          required={createForm.create_coordinator}
                          type="email"
                          maxLength={255}
                          value={createForm.coordinator_email}
                          onChange={(e) => setCreateForm({ ...createForm, coordinator_email: e.target.value })}
                          placeholder="coordinator@org.org"
                          className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white"
                        />
                      </div>
                      <div>
                        <label className="font-semibold text-[#172033] block mb-1">Coordinator Password</label>
                        <input
                          required={createForm.create_coordinator}
                          type="password"
                          minLength={8}
                          value={createForm.coordinator_password}
                          onChange={(e) => setCreateForm({ ...createForm, coordinator_password: e.target.value })}
                          placeholder="Min. 8 characters"
                          className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white"
                        />
                      </div>
                    </div>
                  </div>
                )}
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setCreateModalOpen(false)}
                  className="h-9 px-4 rounded-xl border border-[#D8DEE8] text-xs font-semibold text-[#172033] hover:bg-slate-50 cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={creating}
                  className="h-9 px-4 rounded-xl bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700 disabled:opacity-60 cursor-pointer"
                >
                  {creating ? 'Creating...' : 'Create Organization'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
