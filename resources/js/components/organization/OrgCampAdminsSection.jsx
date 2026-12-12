import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import {
  Eye,
  RefreshCw,
  UserCheck,
  UserPlus,
  UserX,
  Users,
  X,
} from 'lucide-react';

const EMPTY_ADMIN_FORM = {
  name: '',
  email: '',
  password: '',
  role: 'camp_admin',
  shelter_id: '',
  is_active: true,
};

export function OrgCampAdminsSection({ onOpenCampDetail, onUpdated }) {
  const [campAdmins, setCampAdmins] = useState([]);
  const [camps, setCamps] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [busyKey, setBusyKey] = useState(null);
  const [adminModal, setAdminModal] = useState({ open: false, form: EMPTY_ADMIN_FORM });

  const loadData = useCallback(async (showSpinner = true) => {
    if (showSpinner) setLoading(true);
    setError(null);
    try {
      const res = await api.getOrganizationCampAdmins();
      setCampAdmins(Array.isArray(res?.camp_admins) ? res.camp_admins : []);
      setCamps(Array.isArray(res?.camps) ? res.camps : []);
    } catch (err) {
      setError(err?.message || 'Unable to load Camp Admin accounts.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    let active = true;
    api.getOrganizationCampAdmins()
      .then((res) => {
        if (!active) return;
        setCampAdmins(Array.isArray(res?.camp_admins) ? res.camp_admins : []);
        setCamps(Array.isArray(res?.camps) ? res.camps : []);
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Unable to load Camp Admin accounts.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const openCreateModal = () => {
    setAdminModal({
      open: true,
      form: {
        ...EMPTY_ADMIN_FORM,
        shelter_id: camps[0]?.shelter_id ? String(camps[0].shelter_id) : '',
      },
    });
  };

  const handleCreateCampAdmin = async (e) => {
    e.preventDefault();
    const f = adminModal.form;
    setBusyKey('create-admin');
    setError(null);
    setSuccess(null);
    try {
      const res = await api.createOrganizationCampAdmin({
        name: f.name.trim(),
        email: f.email.trim(),
        password: f.password,
        role: f.role,
        shelter_id: Number(f.shelter_id),
        is_active: Boolean(f.is_active),
      });
      setSuccess(res.message || 'Camp Admin created and assigned.');
      setAdminModal({ open: false, form: EMPTY_ADMIN_FORM });
      await loadData(false);
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to create Camp Admin account.');
    } finally {
      setBusyKey(null);
    }
  };

  const handleReassignCamp = async (adminUser, nextShelterId) => {
    if (!nextShelterId) return;
    setBusyKey(`assign-${adminUser.id}`);
    setError(null);
    setSuccess(null);
    try {
      const res = await api.assignOrganizationCampAdminCamp(adminUser.id, Number(nextShelterId));
      setSuccess(res.message || 'Camp assignment updated.');
      await loadData(false);
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to reassign Camp Admin.');
    } finally {
      setBusyKey(null);
    }
  };

  const handleToggleStatus = async (adminUser) => {
    setBusyKey(`status-${adminUser.id}`);
    setError(null);
    setSuccess(null);
    try {
      const res = await api.updateOrganizationCampAdminStatus(adminUser.id, !adminUser.is_active);
      setSuccess(res.message || 'Camp Admin status updated.');
      await loadData(false);
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to update Camp Admin status.');
    } finally {
      setBusyKey(null);
    }
  };

  return (
    <section className="space-y-5 text-xs">
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 shadow-xs space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
              <Users className="w-5 h-5 text-blue-600" />
              <span>Camp Admin Management</span>
            </h2>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Create Camp Admin accounts, assign or transfer them to organization camps, toggle active status, and inspect camp details.
            </p>
          </div>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => loadData(true)}
              disabled={loading}
              className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
              <span>Refresh</span>
            </button>
            <button
              type="button"
              disabled={camps.length === 0}
              onClick={openCreateModal}
              className="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer disabled:opacity-50"
            >
              <UserPlus className="w-3.5 h-3.5" />
              <span>Add Camp Admin</span>
            </button>
          </div>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 flex items-center justify-between gap-2">
            <span>{error}</span>
            <button type="button" onClick={() => setError(null)} className="font-bold cursor-pointer">Dismiss</button>
          </div>
        )}
        {success && (
          <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center justify-between gap-2">
            <span>{success}</span>
            <button type="button" onClick={() => setSuccess(null)} className="font-bold cursor-pointer">Dismiss</button>
          </div>
        )}

        {loading && campAdmins.length === 0 ? (
          <p className="py-8 text-center text-[#5B6475]">Loading Camp Admin accounts...</p>
        ) : campAdmins.length === 0 ? (
          <div className="p-8 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-[#5B6475]">
            No Camp Admin accounts assigned to your organization yet. Click <strong>Add Camp Admin</strong> to create one.
          </div>
        ) : (
          <div className="overflow-x-auto rounded-xl border border-[#D8DEE8]">
            <table className="w-full text-left">
              <thead className="bg-slate-50 text-[#5B6475] font-semibold border-b border-[#D8DEE8] uppercase text-[10px]">
                <tr>
                  <th className="px-4 py-3">Camp Admin</th>
                  <th className="px-4 py-3">Role</th>
                  <th className="px-4 py-3">Assigned Camp</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-100">
                {campAdmins.map((ca) => (
                  <tr key={ca.id} className="hover:bg-slate-50/60">
                    <td className="px-4 py-3">
                      <p className="font-bold text-[#172033]">{ca.name}</p>
                      <p className="text-[11px] text-[#5B6475] font-mono">{ca.email}</p>
                    </td>
                    <td className="px-4 py-3">
                      <span className="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold uppercase">
                        {ca.role}
                      </span>
                    </td>
                    <td className="px-4 py-3 space-y-1">
                      <select
                        aria-label={`Assign camp for ${ca.email}`}
                        disabled={busyKey === `assign-${ca.id}`}
                        value={ca.shelter_id ?? ''}
                        onChange={(e) => handleReassignCamp(ca, e.target.value)}
                        className="h-8 px-2.5 rounded-lg border border-[#D8DEE8] bg-white font-medium text-[#172033]"
                      >
                        <option value="">Select Camp...</option>
                        {camps.map((c) => (
                          <option key={c.shelter_id} value={c.shelter_id}>
                            #{c.shelter_id} — {c.shelter_name} ({c.area})
                          </option>
                        ))}
                      </select>
                      {ca.shelter_id && (
                        <p className="text-[10px] text-[#5B6475]">
                          {ca.shelter_name} · {ca.shelter_area}
                        </p>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <StatusBadge
                        status={ca.is_active ? 'available' : 'rejected'}
                        label={ca.is_active ? 'Active' : 'Inactive'}
                      />
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex items-center gap-2">
                        {ca.shelter_id && onOpenCampDetail && (
                          <button
                            type="button"
                            onClick={() => onOpenCampDetail(ca.shelter_id)}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
                          >
                            <Eye className="w-3 h-3" /> Camp
                          </button>
                        )}
                        <button
                          type="button"
                          disabled={busyKey === `status-${ca.id}`}
                          onClick={() => handleToggleStatus(ca)}
                          className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-semibold cursor-pointer border ${
                            ca.is_active
                              ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200'
                              : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200'
                          }`}
                        >
                          {ca.is_active ? <UserX className="w-3 h-3" /> : <UserCheck className="w-3 h-3" />}
                          <span>{ca.is_active ? 'Deactivate' : 'Activate'}</span>
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Modal: Create Independent Camp Admin */}
      {adminModal.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <div>
                <h3 className="text-base font-bold text-[#172033]">Create Camp Admin Account</h3>
                <p className="text-[11px] text-[#5B6475]">
                  All Camp Admins use the shared login page and access only their assigned camp.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setAdminModal({ open: false, form: EMPTY_ADMIN_FORM })}
                className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleCreateCampAdmin} className="space-y-3">
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Full Name *</label>
                <input
                  required
                  value={adminModal.form.name}
                  onChange={(e) => setAdminModal((prev) => ({ ...prev, form: { ...prev.form, name: e.target.value } }))}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>

              <div>
                <label className="block font-semibold text-[#172033] mb-1">Login Email *</label>
                <input
                  type="email"
                  required
                  value={adminModal.form.email}
                  onChange={(e) => setAdminModal((prev) => ({ ...prev, form: { ...prev.form, email: e.target.value } }))}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>

              <div>
                <label className="block font-semibold text-[#172033] mb-1">Password (min 8 chars) *</label>
                <input
                  type="password"
                  minLength={8}
                  required
                  value={adminModal.form.password}
                  onChange={(e) => setAdminModal((prev) => ({ ...prev, form: { ...prev.form, password: e.target.value } }))}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Role</label>
                  <select
                    value={adminModal.form.role}
                    onChange={(e) => setAdminModal((prev) => ({ ...prev, form: { ...prev.form, role: e.target.value } }))}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="camp_admin">camp_admin</option>
                    <option value="camp_head">camp_head</option>
                  </select>
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Assigned Camp *</label>
                  <select
                    required
                    value={adminModal.form.shelter_id}
                    onChange={(e) => setAdminModal((prev) => ({ ...prev, form: { ...prev.form, shelter_id: e.target.value } }))}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="">Select Camp...</option>
                    {camps.map((c) => (
                      <option key={c.shelter_id} value={c.shelter_id}>
                        #{c.shelter_id} — {c.shelter_name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button
                  type="button"
                  onClick={() => setAdminModal({ open: false, form: EMPTY_ADMIN_FORM })}
                  className="px-3.5 py-1.5 rounded-lg border border-gray-300 text-gray-700 font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={busyKey === 'create-admin'}
                  className="px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer disabled:opacity-60"
                >
                  {busyKey === 'create-admin' ? 'Creating...' : 'Create Camp Admin'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </section>
  );
}
