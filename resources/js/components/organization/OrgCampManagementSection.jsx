import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import {
  Building2,
  Edit3,
  Eye,
  Home,
  MapPin,
  Plus,
  RefreshCw,
  ShieldCheck,
  UserCheck,
  UserPlus,
  UserX,
  Users,
  X,
} from 'lucide-react';

const EMPTY_CAMP_FORM = {
  shelter_name: '',
  camp_type: 'relief_camp',
  area: '',
  address: '',
  latitude: '',
  longitude: '',
  capacity: '200',
  current_occupancy: '0',
  status: 'OPEN',
  has_food: true,
  has_water: true,
  has_medical: false,
  contact_person: '',
  contact_phone: '',
};

const EMPTY_ADMIN_FORM = {
  name: '',
  email: '',
  password: '',
  role: 'camp_admin',
  shelter_id: '',
  is_active: true,
};

export function OrgCampManagementSection({ currentUser, onOpenCampDetail, onUpdated }) {
  const isOrgAdmin = currentUser?.role === 'organization';
  const [camps, setCamps] = useState([]);
  const [campAdmins, setCampAdmins] = useState([]);
  const [loading, setLoading] = useState(isOrgAdmin);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [busyKey, setBusyKey] = useState(null);

  const [campModal, setCampModal] = useState({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM });
  const [adminModal, setAdminModal] = useState({ open: false, form: EMPTY_ADMIN_FORM });

  const loadData = useCallback(async (showSpinner = true) => {
    if (!isOrgAdmin) return;
    if (showSpinner) setLoading(true);
    setError(null);
    try {
      const [campsRes, adminsRes] = await Promise.all([
        api.getOrganizationCamps(),
        api.getOrganizationCampAdmins(),
      ]);
      setCamps(Array.isArray(campsRes?.camps) ? campsRes.camps : []);
      setCampAdmins(Array.isArray(adminsRes?.camp_admins) ? adminsRes.camp_admins : []);
    } catch (err) {
      setError(err?.message || 'Unable to load camp and camp admin management data.');
    } finally {
      setLoading(false);
    }
  }, [isOrgAdmin]);

  useEffect(() => {
    if (!isOrgAdmin) return;
    let active = true;
    Promise.all([api.getOrganizationCamps(), api.getOrganizationCampAdmins()])
      .then(([campsRes, adminsRes]) => {
        if (!active) return;
        setCamps(Array.isArray(campsRes?.camps) ? campsRes.camps : []);
        setCampAdmins(Array.isArray(adminsRes?.camp_admins) ? adminsRes.camp_admins : []);
        setError(null);
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Unable to load camp and camp admin management data.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [isOrgAdmin]);

  const openCreateCampModal = () => {
    setCampModal({ open: true, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM });
  };

  const openEditCampModal = (camp) => {
    setCampModal({
      open: true,
      mode: 'edit',
      shelterId: camp.shelter_id,
      form: {
        shelter_name: camp.shelter_name || '',
        camp_type: camp.camp_type || 'relief_camp',
        area: camp.area || '',
        address: camp.address || '',
        latitude: camp.latitude ?? '',
        longitude: camp.longitude ?? '',
        capacity: String(camp.capacity ?? 100),
        current_occupancy: String(camp.current_occupancy ?? 0),
        status: camp.status || 'OPEN',
        has_food: Boolean(camp.has_food ?? true),
        has_water: Boolean(camp.has_water ?? true),
        has_medical: Boolean(camp.has_medical ?? false),
        contact_person: camp.contact_person || '',
        contact_phone: camp.contact_phone || '',
      },
    });
  };

  const handleSaveCamp = async (e) => {
    e.preventDefault();
    const f = campModal.form;
    setBusyKey('save-camp');
    setError(null);
    setSuccess(null);
    try {
      const payload = {
        shelter_name: f.shelter_name.trim(),
        camp_type: f.camp_type,
        area: f.area.trim(),
        address: f.address.trim() || null,
        capacity: Number(f.capacity),
        current_occupancy: Number(f.current_occupancy || 0),
        status: f.status,
        has_food: Boolean(f.has_food),
        has_water: Boolean(f.has_water),
        has_medical: Boolean(f.has_medical),
        contact_person: f.contact_person.trim() || null,
        contact_phone: f.contact_phone.trim() || null,
      };
      if (String(f.latitude).trim() !== '' && String(f.longitude).trim() !== '') {
        payload.latitude = Number(f.latitude);
        payload.longitude = Number(f.longitude);
      }

      const res = campModal.mode === 'edit'
        ? await api.updateOrganizationCamp(campModal.shelterId, payload)
        : await api.createOrganizationCamp(payload);

      setSuccess(res.message || 'Relief camp saved.');
      setCampModal({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM });
      await loadData(false);
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to save relief camp.');
    } finally {
      setBusyKey(null);
    }
  };

  const openCreateAdminModal = () => {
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
      setSuccess(res.message || 'Camp Admin created successfully.');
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

  const handleToggleCampAdminStatus = async (adminUser) => {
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

  if (!isOrgAdmin) {
    return (
      <section className="bg-white rounded-2xl border border-[#D8DEE8] p-6 shadow-xs text-xs space-y-2">
        <div className="flex items-center gap-2 font-bold text-[#172033] text-sm">
          <ShieldCheck className="w-5 h-5 text-blue-600" />
          <span>Camp &amp; Camp Admin Management</span>
        </div>
        <p className="text-[#5B6475]">
          Creating camps and assigning independent Camp Admin accounts is managed directly by each Organization Admin for their owned camps.
        </p>
      </section>
    );
  }

  return (
    <section className="space-y-6">
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-6 shadow-xs space-y-5">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
              <Building2 className="w-5 h-5 text-blue-600" />
              Camp Management &amp; Camp Admin Accounts
            </h2>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Manage your organization&apos;s relief camps and provision independent Camp Admin logins strictly scoped to each assigned camp.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2 text-xs">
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
              onClick={openCreateCampModal}
              className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-teal-200 bg-teal-50 hover:bg-teal-100 text-teal-800 font-semibold cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" />
              <span>Register Camp</span>
            </button>
            <button
              type="button"
              disabled={camps.length === 0}
              onClick={openCreateAdminModal}
              className="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer disabled:opacity-50"
            >
              <UserPlus className="w-3.5 h-3.5" />
              <span>Add Camp Admin</span>
            </button>
          </div>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 flex items-center justify-between gap-2">
            <span>{error}</span>
            <button type="button" onClick={() => setError(null)} className="font-bold cursor-pointer">Dismiss</button>
          </div>
        )}
        {success && (
          <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 flex items-center justify-between gap-2">
            <span>{success}</span>
            <button type="button" onClick={() => setSuccess(null)} className="font-bold cursor-pointer">Dismiss</button>
          </div>
        )}

        {/* Owned Relief Camps Table */}
        <div className="space-y-3">
          <h3 className="text-xs font-bold text-[#172033] uppercase tracking-wider flex items-center gap-1.5">
            <Home className="w-4 h-4 text-teal-600" />
            <span>Organization Relief Camps ({camps.length})</span>
          </h3>

          {loading && camps.length === 0 ? (
            <p className="py-6 text-center text-xs text-[#5B6475]">Loading organization camps...</p>
          ) : camps.length === 0 ? (
            <div className="p-6 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-xs text-[#5B6475]">
              No camps are owned by your organization yet. Use <strong>Register Camp</strong> or ask Main Admin to assign camp ownership.
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {camps.map((c) => (
                <div key={c.shelter_id} className="p-4 rounded-xl border border-[#D8DEE8] bg-slate-50/40 space-y-3 text-xs">
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <div className="flex items-center gap-2">
                        <h4 className="text-sm font-bold text-[#172033]">{c.shelter_name}</h4>
                        <span className="font-mono text-[10px] px-1.5 py-0.5 rounded bg-slate-200/70 text-[#5B6475]">
                          #{c.shelter_id}
                        </span>
                      </div>
                      <p className="text-[11px] text-[#5B6475] flex items-center gap-1 mt-0.5">
                        <MapPin className="w-3 h-3 text-rose-500" />
                        <span>{c.area}{c.address ? ` · ${c.address}` : ''}</span>
                      </p>
                    </div>
                    <StatusBadge
                      status={c.status === 'OPEN' ? 'available' : c.status === 'FULL' ? 'high' : 'rejected'}
                      label={c.status}
                    />
                  </div>

                  <div className="grid grid-cols-3 gap-2 text-[11px] bg-white p-2.5 rounded-lg border border-gray-100">
                    <div><span className="text-[#5B6475] block">Occupancy</span><strong>{c.current_occupancy} / {c.capacity}</strong></div>
                    <div><span className="text-[#5B6475] block">Active SOS</span><strong>{c.active_sos_count}</strong></div>
                    <div><span className="text-[#5B6475] block">Volunteers</span><strong>{c.volunteers_count}</strong></div>
                  </div>

                  <div className="space-y-1">
                    <span className="text-[11px] font-semibold text-[#5B6475] block">Assigned Camp Admins:</span>
                    {(c.camp_admins || []).length === 0 ? (
                      <span className="text-[11px] text-amber-700 font-medium">No Camp Admin assigned yet</span>
                    ) : (
                      <div className="flex flex-wrap gap-1.5">
                        {c.camp_admins.map((ca) => (
                          <span
                            key={ca.id}
                            className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold border ${
                              ca.is_active
                                ? 'bg-blue-50 text-blue-800 border-blue-200'
                                : 'bg-slate-100 text-slate-500 border-slate-200'
                            }`}
                          >
                            <UserCheck className="w-3 h-3" />
                            {ca.name} ({ca.email})
                          </span>
                        ))}
                      </div>
                    )}
                  </div>

                  <div className="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                    {onOpenCampDetail && (
                      <button
                        type="button"
                        onClick={() => onOpenCampDetail(c.shelter_id)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
                      >
                        <Eye className="w-3 h-3" /> Details
                      </button>
                    )}
                    <button
                      type="button"
                      onClick={() => openEditCampModal(c)}
                      className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white font-semibold cursor-pointer"
                    >
                      <Edit3 className="w-3 h-3" /> Edit Camp
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>

        {/* Camp Admin Accounts Table */}
        <div className="pt-4 border-t border-gray-100 space-y-3">
          <div className="flex items-center justify-between">
            <h3 className="text-xs font-bold text-[#172033] uppercase tracking-wider flex items-center gap-1.5">
              <Users className="w-4 h-4 text-blue-600" />
              <span>Independent Camp Admin Accounts ({campAdmins.length})</span>
            </h3>
            <span className="text-[11px] text-[#5B6475]">
              All Camp Admins share <code>/login</code> and automatically view only their assigned camp.
            </span>
          </div>

          {campAdmins.length === 0 ? (
            <div className="p-6 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-xs text-[#5B6475]">
              No Camp Admin accounts assigned to your organization yet. Click <strong>Add Camp Admin</strong> to create one.
            </div>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-[#D8DEE8]">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 text-[#5B6475] font-semibold border-b border-[#D8DEE8] uppercase text-[10px]">
                  <tr>
                    <th className="px-4 py-3">Camp Admin</th>
                    <th className="px-4 py-3">Role</th>
                    <th className="px-4 py-3">Assigned Camp (`shelter_id`)</th>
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
                      <td className="px-4 py-3">
                        <select
                          aria-label={`Assign camp for ${ca.email}`}
                          disabled={busyKey === `assign-${ca.id}`}
                          value={ca.shelter_id ?? ''}
                          onChange={(e) => handleReassignCamp(ca, e.target.value)}
                          className="h-8 px-2.5 rounded-lg border border-[#D8DEE8] bg-white text-xs font-medium text-[#172033]"
                        >
                          <option value="">Select Camp...</option>
                          {camps.map((c) => (
                            <option key={c.shelter_id} value={c.shelter_id}>
                              #{c.shelter_id} — {c.shelter_name}
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-4 py-3">
                        <StatusBadge
                          status={ca.is_active ? 'available' : 'rejected'}
                          label={ca.is_active ? 'Active' : 'Inactive'}
                        />
                      </td>
                      <td className="px-4 py-3 text-right">
                        <button
                          type="button"
                          disabled={busyKey === `status-${ca.id}`}
                          onClick={() => handleToggleCampAdminStatus(ca)}
                          className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-semibold cursor-pointer border ${
                            ca.is_active
                              ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200'
                              : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200'
                          }`}
                        >
                          {ca.is_active ? <UserX className="w-3 h-3" /> : <UserCheck className="w-3 h-3" />}
                          <span>{ca.is_active ? 'Deactivate' : 'Activate'}</span>
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </div>

      {/* Modal: Create / Edit Camp */}
      {campModal.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 max-h-[90vh] overflow-y-auto text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <h3 className="text-base font-bold text-[#172033]">
                {campModal.mode === 'edit' ? 'Update Relief Camp' : 'Register Organization Relief Camp'}
              </h3>
              <button
                type="button"
                onClick={() => setCampModal({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM })}
                className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSaveCamp} className="space-y-3">
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Camp / Shelter Name *</label>
                <input
                  required
                  value={campModal.form.shelter_name}
                  onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, shelter_name: e.target.value } }))}
                  placeholder="e.g., Highland Heights Recreation Center"
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Camp Type</label>
                  <select
                    value={campModal.form.camp_type}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, camp_type: e.target.value } }))}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="relief_camp">Relief Camp</option>
                    <option value="shelter">Emergency Shelter</option>
                    <option value="medical_camp">Medical Camp</option>
                  </select>
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">District / Area *</label>
                  <input
                    required
                    value={campModal.form.area}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, area: e.target.value } }))}
                    placeholder="e.g., Highland Heights"
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>

              <div>
                <label className="block font-semibold text-[#172033] mb-1">Street Address</label>
                <input
                  value={campModal.form.address}
                  onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, address: e.target.value } }))}
                  className="w-full h-9 px-3 rounded-lg border border-gray-300"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Latitude (GPS)</label>
                  <input
                    type="number"
                    step="any"
                    value={campModal.form.latitude}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, latitude: e.target.value } }))}
                    placeholder="12.9716"
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Longitude (GPS)</label>
                  <input
                    type="number"
                    step="any"
                    value={campModal.form.longitude}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, longitude: e.target.value } }))}
                    placeholder="77.5946"
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>

              <div className="grid grid-cols-3 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Capacity *</label>
                  <input
                    type="number"
                    min={1}
                    required
                    value={campModal.form.capacity}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, capacity: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Occupancy</label>
                  <input
                    type="number"
                    min={0}
                    value={campModal.form.current_occupancy}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, current_occupancy: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Status</label>
                  <select
                    value={campModal.form.status}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, status: e.target.value } }))}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="OPEN">OPEN</option>
                    <option value="FULL">FULL</option>
                    <option value="CLOSED">CLOSED</option>
                  </select>
                </div>
              </div>

              <div className="flex flex-wrap gap-4 pt-1">
                <label className="inline-flex items-center gap-1.5 font-medium cursor-pointer">
                  <input
                    type="checkbox"
                    checked={campModal.form.has_food}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, has_food: e.target.checked } }))}
                  /> Food
                </label>
                <label className="inline-flex items-center gap-1.5 font-medium cursor-pointer">
                  <input
                    type="checkbox"
                    checked={campModal.form.has_water}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, has_water: e.target.checked } }))}
                  /> Water
                </label>
                <label className="inline-flex items-center gap-1.5 font-medium cursor-pointer">
                  <input
                    type="checkbox"
                    checked={campModal.form.has_medical}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, has_medical: e.target.checked } }))}
                  /> Medical
                </label>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Contact Person</label>
                  <input
                    value={campModal.form.contact_person}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, contact_person: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Contact Phone</label>
                  <input
                    value={campModal.form.contact_phone}
                    onChange={(e) => setCampModal((prev) => ({ ...prev, form: { ...prev.form, contact_phone: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button
                  type="button"
                  onClick={() => setCampModal({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM })}
                  className="px-3.5 py-1.5 rounded-lg border border-gray-300 text-gray-700 font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={busyKey === 'save-camp'}
                  className="px-4 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white font-semibold cursor-pointer disabled:opacity-60"
                >
                  {busyKey === 'save-camp' ? 'Saving...' : campModal.mode === 'edit' ? 'Save Camp Changes' : 'Create Camp'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal: Create Independent Camp Admin */}
      {adminModal.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <div>
                <h3 className="text-base font-bold text-[#172033]">Add Independent Camp Admin</h3>
                <p className="text-[11px] text-[#5B6475]">
                  Creates a dedicated login account scoped exclusively to the selected relief camp.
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
                  placeholder="e.g., Highland Heights Camp Admin"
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
                  placeholder="camp.highland@disaster-relief.org"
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
                  placeholder="••••••••"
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
