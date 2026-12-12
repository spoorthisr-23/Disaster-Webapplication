import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Search, Home, UserCheck, RefreshCw, Plus, Edit3, MapPin, X } from 'lucide-react';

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
  organization_id: '',
  has_food: true,
  has_water: true,
  has_medical: false,
  contact_person: '',
  contact_phone: '',
};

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
  const [campModal, setCampModal] = useState({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM });
  const [savingCamp, setSavingCamp] = useState(false);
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

  const openCreateModal = () => {
    setCampModal({ open: true, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM });
  };

  const openEditModal = (camp) => {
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
        organization_id: camp.organization_id ? String(camp.organization_id) : '',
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
    setSavingCamp(true);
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
        organization_id: f.organization_id ? Number(f.organization_id) : null,
        has_food: Boolean(f.has_food),
        has_water: Boolean(f.has_water),
        has_medical: Boolean(f.has_medical),
        contact_person: f.contact_person.trim() || null,
        contact_phone: f.contact_phone.trim() || null,
      };
      if (String(f.latitude).trim() !== '' && String(f.longitude).trim() !== '') {
        payload.latitude = Number(f.latitude);
        payload.longitude = Number(f.longitude);
      } else {
        payload.latitude = null;
        payload.longitude = null;
      }

      const res = campModal.mode === 'edit'
        ? await api.adminUpdateCamp(campModal.shelterId, payload)
        : await api.adminCreateCamp(payload);

      setSuccess(res.message || 'Relief camp saved.');
      setCampModal({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM });
      await load(true);
    } catch (err) {
      setError(err.message || 'Unable to save relief camp.');
    } finally {
      setSavingCamp(false);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Relief Camp Management</h2>
          <p className="text-xs text-[#5B6475]">Register relief camps, maintain GPS coordinates, district, capacity, and status, and assign camps to organizations.</p>
        </div>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => load(true)}
            disabled={loading || refreshing}
            className="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white hover:bg-slate-50 text-xs font-semibold text-[#172033] disabled:opacity-60 cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${refreshing ? 'animate-spin' : ''}`} />
            Refresh
          </button>
          <button
            type="button"
            onClick={openCreateModal}
            className="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            Register Camp
          </button>
        </div>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex flex-wrap gap-3">
        <div className="relative flex-1 min-w-[200px]">
          <Search className="w-4 h-4 text-gray-400 absolute left-3 top-2.5" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search camp name, district, or address..."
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
        <AdminEmptyState title="No relief camps matched" subtitle="Adjust filters or register a new relief camp." />
      ) : (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] uppercase text-[10px]">
                <tr>
                  <th className="px-4 py-3">Camp &amp; Organization</th>
                  <th className="px-4 py-3">District, Address &amp; GPS</th>
                  <th className="px-4 py-3">Capacity &amp; Occupancy</th>
                  <th className="px-4 py-3">Camp Admins</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Actions</th>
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
                      <p className="text-[10px] font-mono text-[#5B6475] inline-flex items-center gap-1 mt-0.5">
                        <MapPin className="w-3 h-3 text-rose-500" />
                        {c.latitude !== null && c.longitude !== null
                          ? `${Number(c.latitude).toFixed(4)}, ${Number(c.longitude).toFixed(4)}`
                          : 'GPS not set'}
                      </p>
                    </td>
                    <td className="px-4 py-3 min-w-[170px]">
                      <div className="flex justify-between text-[11px] mb-1">
                        <span className="font-semibold text-[#172033]">{c.current_occupancy} / {c.capacity}</span>
                        <span className="text-[#5B6475]">{c.available_capacity} free ({c.occupancy_percent}%)</span>
                      </div>
                      <div className="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                        <div
                          className={`h-full rounded-full ${c.occupancy_percent >= 90 ? 'bg-rose-600' : c.occupancy_percent >= 65 ? 'bg-amber-500' : 'bg-emerald-600'}`}
                          style={{ width: `${c.occupancy_percent}%` }}
                        />
                      </div>
                    </td>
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
                    <td className="px-4 py-3 text-right">
                      <button
                        type="button"
                        onClick={() => openEditModal(c)}
                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-100 text-[#172033] font-semibold cursor-pointer"
                      >
                        <Edit3 className="w-3.5 h-3.5" /> Edit
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {campModal.open && (
        <div className="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-[#D8DEE8] max-w-lg w-full max-h-[90vh] overflow-y-auto p-6 space-y-4 text-xs shadow-xl">
            <div className="flex items-start justify-between gap-4 pb-3 border-b border-slate-100">
              <div>
                <h3 className="text-base font-bold text-[#172033]">
                  {campModal.mode === 'edit' ? 'Edit Relief Camp' : 'Register New Relief Camp'}
                </h3>
                <p className="text-[11px] text-[#5B6475]">
                  Maintain GPS coordinates, district, capacity, operational status, and organization ownership.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setCampModal({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM })}
                className="p-1 rounded-lg hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSaveCamp} className="space-y-3">
              <div>
                <label className="block font-semibold text-[#172033] mb-1">Camp Name *</label>
                <input
                  required
                  value={campModal.form.shelter_name}
                  onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, shelter_name: e.target.value } }))}
                  className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">District / Area *</label>
                  <input
                    required
                    value={campModal.form.area}
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, area: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Assigned Organization</label>
                  <select
                    value={campModal.form.organization_id}
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, organization_id: e.target.value } }))}
                    className="w-full h-9 px-2.5 rounded-xl border border-[#D8DEE8] bg-white"
                  >
                    <option value="">Unassigned (Central)</option>
                    {orgs.map((o) => (
                      <option key={o.id} value={o.id}>{o.name}</option>
                    ))}
                  </select>
                </div>
              </div>

              <div>
                <label className="block font-semibold text-[#172033] mb-1">Address</label>
                <input
                  value={campModal.form.address}
                  onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, address: e.target.value } }))}
                  className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Latitude (GPS)</label>
                  <input
                    type="number"
                    step="any"
                    value={campModal.form.latitude}
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, latitude: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Longitude (GPS)</label>
                  <input
                    type="number"
                    step="any"
                    value={campModal.form.longitude}
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, longitude: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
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
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, capacity: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Occupancy</label>
                  <input
                    type="number"
                    min={0}
                    value={campModal.form.current_occupancy}
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, current_occupancy: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Status</label>
                  <select
                    value={campModal.form.status}
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, status: e.target.value } }))}
                    className="w-full h-9 px-2.5 rounded-xl border border-[#D8DEE8] bg-white"
                  >
                    <option value="OPEN">OPEN</option>
                    <option value="FULL">FULL</option>
                    <option value="CLOSED">CLOSED</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Contact Person</label>
                  <input
                    value={campModal.form.contact_person}
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, contact_person: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Contact Phone</label>
                  <input
                    value={campModal.form.contact_phone}
                    onChange={(e) => setCampModal((p) => ({ ...p, form: { ...p.form, contact_phone: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setCampModal({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM })}
                  className="h-9 px-4 rounded-xl border border-[#D8DEE8] font-semibold text-[#172033] cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={savingCamp}
                  className="h-9 px-4 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 disabled:opacity-60 cursor-pointer"
                >
                  {savingCamp ? 'Saving...' : campModal.mode === 'edit' ? 'Save Changes' : 'Register Camp'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
