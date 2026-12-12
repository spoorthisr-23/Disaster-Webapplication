import React, { useMemo, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import {
  Eye,
  HeartHandshake,
  MapPin,
  Search,
  UserPlus,
  X,
} from 'lucide-react';

const EMPTY_VOLUNTEER_FORM = {
  name: '',
  email: '',
  password: '',
  phone: '',
  skills: '',
  assigned_area: '',
  experience_years: '0',
  preferred_shelter_id: '',
  shelter_id: '',
  is_available: true,
};

export function OrgVolunteerManagementSection({
  volunteersSummary,
  camps = [],
  onOpenVolunteerDetail,
  onOpenActivityModal,
  onUpdated,
}) {
  const [search, setSearch] = useState('');
  const [availabilityFilter, setAvailabilityFilter] = useState('all'); // all | available | deployed
  const [registerModal, setRegisterModal] = useState({ open: false, form: EMPTY_VOLUNTEER_FORM });
  const [busyId, setBusyId] = useState(null);
  const [savingRegister, setSavingRegister] = useState(false);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);

  const roster = useMemo(() => volunteersSummary?.roster || [], [volunteersSummary]);

  const filteredRoster = useMemo(() => {
    const q = search.trim().toLowerCase();
    return roster.filter((v) => {
      if (availabilityFilter === 'available' && !v.is_available) return false;
      if (availabilityFilter === 'deployed' && v.is_available) return false;
      if (!q) return true;
      return (
        String(v.name || '').toLowerCase().includes(q)
        || String(v.volunteer_code || '').toLowerCase().includes(q)
        || String(v.skills || '').toLowerCase().includes(q)
        || String(v.assigned_area || '').toLowerCase().includes(q)
        || String(v.user?.email || '').toLowerCase().includes(q)
      );
    });
  }, [roster, search, availabilityFilter]);

  const handleAssignCamp = async (volunteer, shelterIdRaw) => {
    setBusyId(`camp-${volunteer.volunteer_id}`);
    setError(null);
    setSuccess(null);
    try {
      const payload = {
        shelter_id: shelterIdRaw ? Number(shelterIdRaw) : null,
      };
      const res = await api.assignOrganizationVolunteerCamp(volunteer.volunteer_id, payload);
      setSuccess(res.message || 'Volunteer camp assignment updated.');
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Failed to update volunteer camp assignment.');
    } finally {
      setBusyId(null);
    }
  };

  const handleRegisterVolunteer = async (e) => {
    e.preventDefault();
    const f = registerModal.form;
    setSavingRegister(true);
    setError(null);
    setSuccess(null);
    try {
      const payload = {
        name: f.name.trim(),
        email: f.email.trim(),
        password: f.password,
        phone: f.phone.trim(),
        skills: f.skills.trim() || null,
        assigned_area: f.assigned_area.trim() || null,
        experience_years: Number(f.experience_years || 0),
        preferred_shelter_id: f.preferred_shelter_id ? Number(f.preferred_shelter_id) : null,
        shelter_id: f.shelter_id ? Number(f.shelter_id) : null,
        is_available: Boolean(f.is_available),
      };
      const res = await api.createOrganizationVolunteer(payload);
      setSuccess(res.message || 'Volunteer registered successfully.');
      setRegisterModal({ open: false, form: EMPTY_VOLUNTEER_FORM });
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to register volunteer.');
    } finally {
      setSavingRegister(false);
    }
  };

  return (
    <section className="space-y-5 text-xs">
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 shadow-xs space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
              <HeartHandshake className="w-5 h-5 text-purple-600" />
              <span>Volunteer Management</span>
            </h2>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Register organization volunteers, review skills, GPS coordinates, preferred vs. approved camp placement, and duty history. Field volunteers operate via the Android app.
            </p>
          </div>
          <button
            type="button"
            onClick={() => setRegisterModal({ open: true, form: EMPTY_VOLUNTEER_FORM })}
            className="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-purple-600 hover:bg-purple-700 text-white font-semibold cursor-pointer"
          >
            <UserPlus className="w-3.5 h-3.5" />
            <span>Register Volunteer</span>
          </button>
        </div>

        {/* Search & Filter Toolbar */}
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="relative flex-1 min-w-[220px] max-w-md">
            <Search className="w-3.5 h-3.5 text-[#5B6475] absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search name, code, skills, or area..."
              className="w-full h-9 pl-8 pr-3 rounded-lg border border-[#D8DEE8] bg-white"
            />
          </div>
          <div className="flex items-center gap-1.5">
            {[
              { id: 'all', label: `All (${roster.length})` },
              { id: 'available', label: `Available (${roster.filter((v) => v.is_available).length})` },
              { id: 'deployed', label: `Deployed / Busy (${roster.filter((v) => !v.is_available).length})` },
            ].map((f) => (
              <button
                key={f.id}
                type="button"
                onClick={() => setAvailabilityFilter(f.id)}
                className={`px-3 py-1.5 rounded-lg font-semibold border cursor-pointer ${
                  availabilityFilter === f.id
                    ? 'bg-slate-900 text-white border-slate-900'
                    : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
                }`}
              >
                {f.label}
              </button>
            ))}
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

        {filteredRoster.length === 0 ? (
          <div className="p-8 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-[#5B6475]">
            No volunteers match the selected filter.
          </div>
        ) : (
          <div className="overflow-x-auto rounded-xl border border-[#D8DEE8]">
            <table className="w-full text-left">
              <thead className="bg-slate-50 text-[#5B6475] font-semibold border-b border-[#D8DEE8] uppercase text-[10px]">
                <tr>
                  <th className="px-3.5 py-3">Volunteer</th>
                  <th className="px-3.5 py-3">Skills</th>
                  <th className="px-3.5 py-3">Availability</th>
                  <th className="px-3.5 py-3">Latest GPS</th>
                  <th className="px-3.5 py-3">Preferred Camp</th>
                  <th className="px-3.5 py-3">Approved Camp</th>
                  <th className="px-3.5 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-100">
                {filteredRoster.map((vol) => {
                  const hasGps = vol.current_latitude !== null && vol.current_longitude !== null && vol.current_latitude !== undefined;
                  const preferredLabel = vol.preferred_shelter?.shelter_name || (vol.assigned_area ? `Area: ${vol.assigned_area}` : 'None specified');
                  return (
                    <tr key={vol.volunteer_id} className="hover:bg-slate-50/60">
                      <td className="px-3.5 py-3">
                        <p className="font-bold text-[#172033]">
                          {vol.name}{' '}
                          <span className="font-mono text-[10px] text-[#5B6475]">({vol.volunteer_code || `VOL-${vol.volunteer_id}`})</span>
                        </p>
                        <p className="text-[11px] text-[#5B6475]">
                          {vol.user?.email || 'No email'} · {vol.phone || 'No phone'}
                        </p>
                      </td>
                      <td className="px-3.5 py-3 max-w-[190px]">
                        <p className="text-[11px] text-[#172033]">{vol.skills || 'General relief'}</p>
                      </td>
                      <td className="px-3.5 py-3">
                        <StatusBadge
                          status={vol.is_available ? 'available' : vol.assignment_status || 'assigned'}
                          label={vol.is_available ? 'Available' : (vol.assignment_status || 'Assigned')}
                        />
                      </td>
                      <td className="px-3.5 py-3 text-[11px]">
                        {hasGps ? (
                          <span className="inline-flex items-center gap-1 font-mono text-emerald-700">
                            <MapPin className="w-3 h-3 shrink-0" />
                            {Number(vol.current_latitude).toFixed(4)}, {Number(vol.current_longitude).toFixed(4)}
                          </span>
                        ) : (
                          <span className="text-[#5B6475]">Not shared</span>
                        )}
                      </td>
                      <td className="px-3.5 py-3 text-[11px] text-[#5B6475]">
                        {preferredLabel}
                      </td>
                      <td className="px-3.5 py-3">
                        <select
                          aria-label={`Approved camp for ${vol.name}`}
                          disabled={busyId === `camp-${vol.volunteer_id}`}
                          value={vol.shelter_id ?? ''}
                          onChange={(e) => handleAssignCamp(vol, e.target.value)}
                          className="h-8 px-2 rounded-lg border border-[#D8DEE8] bg-white text-[11px] font-medium text-[#172033]"
                        >
                          <option value="">Unassigned</option>
                          {camps.map((c) => (
                            <option key={c.shelter_id} value={c.shelter_id}>
                              #{c.shelter_id} — {c.shelter_name}
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-3.5 py-3 text-right">
                        <div className="inline-flex items-center gap-1.5">
                          {onOpenVolunteerDetail && (
                            <button
                              type="button"
                              onClick={() => onOpenVolunteerDetail(vol.volunteer_id)}
                              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
                            >
                              <Eye className="w-3 h-3" /> Profile &amp; History
                            </button>
                          )}
                          {onOpenActivityModal && (
                            <button
                              type="button"
                              onClick={() => onOpenActivityModal(vol)}
                              className="px-2.5 py-1 rounded-lg bg-purple-600 hover:bg-purple-700 text-white font-semibold cursor-pointer"
                            >
                              Update Duty
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Register Volunteer Modal */}
      {registerModal.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 max-h-[90vh] overflow-y-auto text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <div>
                <h3 className="text-base font-bold text-[#172033]">Register Organization Volunteer</h3>
                <p className="text-[11px] text-[#5B6475]">
                  Creates an Android volunteer login account scoped to your organization and optional approved camp.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setRegisterModal({ open: false, form: EMPTY_VOLUNTEER_FORM })}
                className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleRegisterVolunteer} className="space-y-3">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Full Name *</label>
                  <input
                    required
                    value={registerModal.form.name}
                    onChange={(e) => setRegisterModal((prev) => ({ ...prev, form: { ...prev.form, name: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Phone *</label>
                  <input
                    required
                    value={registerModal.form.phone}
                    onChange={(e) => setRegisterModal((prev) => ({ ...prev, form: { ...prev.form, phone: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Login Email *</label>
                  <input
                    type="email"
                    required
                    value={registerModal.form.email}
                    onChange={(e) => setRegisterModal((prev) => ({ ...prev, form: { ...prev.form, email: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Password (min 8 chars) *</label>
                  <input
                    type="password"
                    minLength={8}
                    required
                    value={registerModal.form.password}
                    onChange={(e) => setRegisterModal((prev) => ({ ...prev, form: { ...prev.form, password: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Skills</label>
                  <input
                    value={registerModal.form.skills}
                    onChange={(e) => setRegisterModal((prev) => ({ ...prev, form: { ...prev.form, skills: e.target.value } }))}
                    placeholder="Medical, Rescue, Water Supply"
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Operating Area</label>
                  <input
                    value={registerModal.form.assigned_area}
                    onChange={(e) => setRegisterModal((prev) => ({ ...prev, form: { ...prev.form, assigned_area: e.target.value } }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Preferred Camp</label>
                  <select
                    value={registerModal.form.preferred_shelter_id}
                    onChange={(e) => setRegisterModal((prev) => ({ ...prev, form: { ...prev.form, preferred_shelter_id: e.target.value } }))}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="">No preference</option>
                    {camps.map((c) => (
                      <option key={c.shelter_id} value={c.shelter_id}>#{c.shelter_id} — {c.shelter_name}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Approved Camp Assignment</label>
                  <select
                    value={registerModal.form.shelter_id}
                    onChange={(e) => setRegisterModal((prev) => ({ ...prev, form: { ...prev.form, shelter_id: e.target.value } }))}
                    className="w-full h-9 px-2.5 rounded-lg border border-gray-300 bg-white"
                  >
                    <option value="">Unassigned</option>
                    {camps.map((c) => (
                      <option key={c.shelter_id} value={c.shelter_id}>#{c.shelter_id} — {c.shelter_name}</option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button
                  type="button"
                  onClick={() => setRegisterModal({ open: false, form: EMPTY_VOLUNTEER_FORM })}
                  className="px-3.5 py-1.5 rounded-lg border border-gray-300 text-gray-700 font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={savingRegister}
                  className="px-4 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-700 text-white font-semibold cursor-pointer disabled:opacity-60"
                >
                  {savingRegister ? 'Registering...' : 'Register Volunteer'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </section>
  );
}
