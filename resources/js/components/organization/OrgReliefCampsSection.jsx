import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { OrganizationMapView } from '../OrganizationMapView';
import {
  Clock,
  Edit3,
  Eye,
  Home,
  MapPin,
  Package,
  Plus,
  RefreshCw,
  UserCheck,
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

export function OrgReliefCampsSection({
  dashboardData,
  onOpenCampDetail,
  onOpenCapacityRequest,
  onUpdated,
}) {
  const [subTab, setSubTab] = useState('directory'); // directory | map | capacity_requests
  const [camps, setCamps] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [saving, setSaving] = useState(false);
  const [campModal, setCampModal] = useState({
    open: false,
    mode: 'create',
    shelterId: null,
    form: EMPTY_CAMP_FORM,
  });

  const loadCamps = useCallback(async (showSpinner = true) => {
    if (showSpinner) setLoading(true);
    setError(null);
    try {
      const res = await api.getOrganizationCamps();
      setCamps(Array.isArray(res?.camps) ? res.camps : []);
    } catch (err) {
      setError(err?.message || 'Unable to load organization relief camps.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    let active = true;
    api.getOrganizationCamps()
      .then((res) => {
        if (!active) return;
        setCamps(Array.isArray(res?.camps) ? res.camps : []);
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Unable to load organization relief camps.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const campStockByShelter = useMemo(() => {
    const map = {};
    (dashboardData?.camp_inventories || []).forEach((item) => {
      const sid = Number(item.shelter_id);
      if (!map[sid]) map[sid] = [];
      map[sid].push(item);
    });
    return map;
  }, [dashboardData]);

  const shelterRequests = dashboardData?.shelter_requests || [];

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
    setSaving(true);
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

      setSuccess(res.message || 'Relief camp saved successfully.');
      setCampModal({ open: false, mode: 'create', shelterId: null, form: EMPTY_CAMP_FORM });
      await loadCamps(false);
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to save relief camp.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <section className="space-y-5 text-xs">
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 shadow-xs space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
              <Home className="w-5 h-5 text-teal-600" />
              <span>Relief Camp Management</span>
            </h2>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Monitor organization-owned camps, capacity, assigned Camp Admins, live map locations, and available camp stock.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={() => loadCamps(true)}
              disabled={loading}
              className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
              <span>Refresh</span>
            </button>
            {onOpenCapacityRequest && (
              <button
                type="button"
                onClick={onOpenCapacityRequest}
                className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 font-semibold text-blue-800 cursor-pointer"
              >
                <Clock className="w-3.5 h-3.5" />
                <span>Request Capacity Expansion</span>
              </button>
            )}
            <button
              type="button"
              onClick={openCreateModal}
              className="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white font-semibold cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" />
              <span>Add Relief Camp</span>
            </button>
          </div>
        </div>

        {/* Sub-tabs: Directory | Map View | Capacity Requests */}
        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={() => setSubTab('directory')}
            className={`px-3 py-1.5 rounded-lg font-semibold cursor-pointer border ${
              subTab === 'directory'
                ? 'bg-slate-900 text-white border-slate-900'
                : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
            }`}
          >
            Camp Directory ({camps.length})
          </button>
          <button
            type="button"
            onClick={() => setSubTab('map')}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg font-semibold cursor-pointer border ${
              subTab === 'map'
                ? 'bg-blue-600 text-white border-blue-600'
                : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
            }`}
          >
            <MapPin className="w-3.5 h-3.5" />
            <span>Camp Locations Map</span>
          </button>
          <button
            type="button"
            onClick={() => setSubTab('capacity_requests')}
            className={`px-3 py-1.5 rounded-lg font-semibold cursor-pointer border ${
              subTab === 'capacity_requests'
                ? 'bg-teal-700 text-white border-teal-700'
                : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
            }`}
          >
            Capacity Expansion Requests ({shelterRequests.length})
          </button>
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

        {subTab === 'directory' && (
          loading && camps.length === 0 ? (
            <p className="py-8 text-center text-[#5B6475]">Loading relief camps...</p>
          ) : camps.length === 0 ? (
            <div className="p-8 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-[#5B6475]">
              No camps owned by your organization yet. Click <strong>Add Relief Camp</strong> to create one.
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {camps.map((c) => {
                const stock = campStockByShelter[c.shelter_id] || [];
                const totalUnits = stock.reduce((acc, s) => acc + Number(s.quantity || 0), 0);
                const percent = c.occupancy_percent ?? 0;
                return (
                  <div key={c.shelter_id} className="p-4 rounded-xl border border-[#D8DEE8] bg-slate-50/40 space-y-3">
                    <div className="flex items-start justify-between gap-2">
                      <div>
                        <div className="flex items-center gap-2">
                          <h3 className="text-sm font-bold text-[#172033]">{c.shelter_name}</h3>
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

                    <div>
                      <div className="flex items-center justify-between text-[11px] mb-1">
                        <span className="text-[#5B6475]">Capacity &amp; Occupancy</span>
                        <span className="font-bold text-[#172033]">
                          {c.current_occupancy} / {c.capacity} ({c.available_capacity} free · {percent}%)
                        </span>
                      </div>
                      <div className="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                        <div
                          className={`h-full ${percent >= 100 ? 'bg-rose-600' : percent >= 80 ? 'bg-amber-500' : 'bg-emerald-600'}`}
                          style={{ width: `${percent}%` }}
                        />
                      </div>
                    </div>

                    <div className="grid grid-cols-3 gap-2 text-[11px] bg-white p-2.5 rounded-lg border border-gray-100">
                      <div>
                        <span className="text-[#5B6475] block">Active SOS</span>
                        <strong>{c.active_sos_count ?? 0}</strong>
                      </div>
                      <div>
                        <span className="text-[#5B6475] block">Volunteers</span>
                        <strong>{c.volunteers_count ?? 0}</strong>
                      </div>
                      <div>
                        <span className="text-[#5B6475] block">Camp Stock</span>
                        <strong>{stock.length} items ({totalUnits})</strong>
                      </div>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                      <div className="flex flex-wrap gap-1.5">
                        {c.has_food && <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">Food</span>}
                        {c.has_water && <span className="px-2 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200">Water</span>}
                        {c.has_medical && <span className="px-2 py-0.5 rounded bg-rose-50 text-rose-800 border border-rose-200">Medical</span>}
                      </div>
                      {stock.length > 0 && (
                        <span className="inline-flex items-center gap-1 text-[#5B6475]">
                          <Package className="w-3 h-3 text-indigo-600" />
                          {stock.slice(0, 2).map((s) => `${s.item_name}: ${s.quantity}`).join(', ')}
                        </span>
                      )}
                    </div>

                    <div className="space-y-1">
                      <span className="text-[11px] font-semibold text-[#5B6475] block">Assigned Camp Admin:</span>
                      {(c.camp_admins || []).length === 0 ? (
                        <span className="text-[11px] text-amber-700 font-medium">No Camp Admin assigned</span>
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
                              {ca.name}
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
                          <Eye className="w-3 h-3" /> Details &amp; Stock
                        </button>
                      )}
                      <button
                        type="button"
                        onClick={() => openEditModal(c)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white font-semibold cursor-pointer"
                      >
                        <Edit3 className="w-3 h-3" /> Edit Camp
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>
          )
        )}

        {subTab === 'map' && (
          <OrganizationMapView
            mapData={dashboardData?.map_data}
            organization={dashboardData?.organization}
            onClose={() => setSubTab('directory')}
          />
        )}

        {subTab === 'capacity_requests' && (
          shelterRequests.length === 0 ? (
            <div className="p-8 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-[#5B6475]">
              No shelter capacity expansion requests submitted yet.
            </div>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-[#D8DEE8]">
              <table className="w-full text-left">
                <thead className="bg-slate-50 text-[#5B6475] border-b border-[#D8DEE8] uppercase text-[10px]">
                  <tr>
                    <th className="px-4 py-2.5">Request #</th>
                    <th className="px-4 py-2.5">Request Type &amp; Details</th>
                    <th className="px-4 py-2.5">Area</th>
                    <th className="px-4 py-2.5">Requested Spaces</th>
                    <th className="px-4 py-2.5">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {shelterRequests.map((req) => (
                    <tr key={req.id}>
                      <td className="px-4 py-2.5 font-mono font-bold text-[#172033]">{req.request_number}</td>
                      <td className="px-4 py-2.5">
                        <p className="font-semibold text-[#172033]">{req.request_type}</p>
                        <p className="text-[11px] text-[#5B6475]">{req.description}</p>
                      </td>
                      <td className="px-4 py-2.5 text-[#5B6475]">{req.location_name}</td>
                      <td className="px-4 py-2.5 font-bold text-teal-700">+{req.people_affected} spaces</td>
                      <td className="px-4 py-2.5"><StatusBadge status={req.status} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )
        )}
      </div>

      {/* Create / Edit Camp Modal */}
      {campModal.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 max-h-[90vh] overflow-y-auto text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <h3 className="text-base font-bold text-[#172033]">
                {campModal.mode === 'edit' ? 'Edit Relief Camp' : 'Register Organization Relief Camp'}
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
                  disabled={saving}
                  className="px-4 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white font-semibold cursor-pointer disabled:opacity-60"
                >
                  {saving ? 'Saving...' : campModal.mode === 'edit' ? 'Save Camp Changes' : 'Create Camp'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </section>
  );
}
