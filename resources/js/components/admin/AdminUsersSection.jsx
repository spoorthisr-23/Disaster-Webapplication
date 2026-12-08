import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Search, UserCheck, UserX, RefreshCw, Plus, X, AlertCircle } from 'lucide-react';

const emptyCreateForm = {
  name: '',
  email: '',
  password: '',
  role: 'camp_admin',
  organization_id: '',
  shelter_id: '',
  phone: '',
  skills: '',
  experience_years: '0',
  assigned_area: '',
  is_active: true,
};

export function AdminUsersSection({ currentUser }) {
  const [users, setUsers] = useState([]);
  const [orgs, setOrgs] = useState([]);
  const [shelters, setShelters] = useState([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [roleFilter, setRoleFilter] = useState('');
  const [search, setSearch] = useState('');
  const [createModalOpen, setCreateModalOpen] = useState(false);
  const [createForm, setCreateForm] = useState(emptyCreateForm);
  const [creating, setCreating] = useState(false);
  const [formError, setFormError] = useState(null);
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
      const res = await api.adminUsers();
      if (seq !== requestSeqRef.current) return;
      if (!Array.isArray(res?.users)) {
        throw new Error('Unexpected response while loading user accounts.');
      }
      setUsers(res.users);
      setOrgs(Array.isArray(res.organizations) ? res.organizations : []);
      setShelters(Array.isArray(res.shelters) ? res.shelters : []);
    } catch (err) {
      if (seq !== requestSeqRef.current) return;
      setError(err.message || 'Failed to load user accounts.');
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

  const filteredUsers = useMemo(() => {
    const q = search.trim().toLowerCase();
    return users.filter((u) => {
      if (roleFilter) {
        const role = String(u.role || '').toLowerCase();
        if (roleFilter === 'camp_admin') {
          if (role !== 'camp_head' && role !== 'camp_admin') return false;
        } else if (role !== roleFilter) {
          return false;
        }
      }
      if (q) {
        const hay = `${u.name || ''} ${u.email || ''} ${u.volunteer_code || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }, [users, roleFilter, search]);

  const handleToggleActive = async (u) => {
    setError(null);
    setSuccess(null);
    try {
      const res = await api.adminUpdateUserStatus(u.id, !u.is_active);
      setSuccess(res.message);
      await load(true);
    } catch (err) {
      setError(err.message || 'Unable to update user status.');
    }
  };

  const handleRoleChange = async (u, nextRole) => {
    setError(null);
    setSuccess(null);
    try {
      const res = await api.adminUpdateUserRole(u.id, { role: nextRole });
      setSuccess(res.message);
      await load(true);
    } catch (err) {
      setError(err.message || 'Unable to update user role.');
    }
  };

  const handleOrgOrShelterBind = async (u, patch) => {
    setError(null);
    setSuccess(null);
    try {
      const res = await api.adminUpdateUserRole(u.id, { role: u.role, ...patch });
      setSuccess(res.message);
      await load(true);
    } catch (err) {
      setError(err.message || 'Unable to update user assignment.');
    }
  };

  const openCreateModal = () => {
    setCreateForm(emptyCreateForm);
    setFormError(null);
    setCreateModalOpen(true);
  };

  const handleCreateUser = async (e) => {
    e.preventDefault();
    setFormError(null);
    setError(null);
    setSuccess(null);
    setCreating(true);
    try {
      const payload = {
        name: createForm.name.trim(),
        email: createForm.email.trim(),
        password: createForm.password,
        role: createForm.role,
        is_active: Boolean(createForm.is_active),
        organization_id: createForm.organization_id ? Number(createForm.organization_id) : null,
        shelter_id: createForm.shelter_id ? Number(createForm.shelter_id) : null,
      };
      if (createForm.role === 'volunteer') {
        payload.phone = createForm.phone.trim();
        payload.skills = createForm.skills.trim() || null;
        payload.experience_years = createForm.experience_years === '' ? 0 : Number(createForm.experience_years);
        payload.assigned_area = createForm.assigned_area.trim() || null;
      }
      const res = await api.adminCreateUser(payload);
      setCreateModalOpen(false);
      setSuccess(res.message || 'User account created successfully.');
      await load(true);
    } catch (err) {
      setFormError(err.message || 'Unable to create user account.');
    } finally {
      setCreating(false);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">User &amp; Role Management</h2>
          <p className="text-xs text-[#5B6475]">Inspect Admins, Organizations, Camp Admins, and Volunteers; manage roles and account activation cleanly.</p>
        </div>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => load(true)}
            disabled={loading || refreshing}
            className="h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white text-xs font-semibold text-[#172033] hover:bg-slate-50 inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${refreshing ? 'animate-spin' : ''}`} />
            Refresh
          </button>
          <button
            type="button"
            onClick={openCreateModal}
            className="h-9 px-3.5 rounded-xl bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700 inline-flex items-center gap-1.5 cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            Add User
          </button>
        </div>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 flex flex-wrap gap-3 items-center">
        <div className="relative flex-1 min-w-[200px]">
          <Search className="w-4 h-4 text-gray-400 absolute left-3 top-2.5" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search users by name or email..."
            className="w-full h-9 pl-9 pr-3 rounded-xl border border-[#D8DEE8] text-xs"
          />
        </div>
        <select
          value={roleFilter}
          onChange={(e) => setRoleFilter(e.target.value)}
          className="h-9 px-3 rounded-xl border border-[#D8DEE8] text-xs bg-white"
        >
          <option value="">All Roles</option>
          <option value="admin">Admin</option>
          <option value="organization">Organization</option>
          <option value="camp_admin">Camp Admin</option>
          <option value="volunteer">Volunteer</option>
        </select>
        {!loading && (
          <span className="text-[11px] font-medium text-[#5B6475]">
            {filteredUsers.length} of {users.length} users
          </span>
        )}
      </div>

      {loading ? (
        <AdminLoadingState />
      ) : filteredUsers.length === 0 ? (
        <AdminEmptyState
          title={users.length === 0 ? 'No user accounts loaded' : 'No users found'}
          subtitle={users.length === 0 ? 'No user records were returned by the server. Click Refresh to retry.' : 'Try adjusting the role or search filter.'}
        />
      ) : (
        <div className="bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[#5B6475] uppercase text-[10px]">
                <tr>
                  <th className="px-4 py-3">User</th>
                  <th className="px-4 py-3">Assigned Role</th>
                  <th className="px-4 py-3">Linked Org / Camp</th>
                  <th className="px-4 py-3">Account Status</th>
                  <th className="px-4 py-3 text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredUsers.map((u) => {
                  const isSelf = Number(currentUser?.id) === Number(u.id);
                  return (
                    <tr key={u.id} className="hover:bg-slate-50/70">
                      <td className="px-4 py-3">
                        <p className="font-bold text-[#172033]">{u.name} {isSelf && <span className="text-[10px] text-blue-600">(You)</span>}</p>
                        <p className="text-[11px] text-[#5B6475]">{u.email}</p>
                        {u.volunteer_code && <p className="text-[10px] text-emerald-700 font-semibold">ID: {u.volunteer_code}</p>}
                      </td>
                      <td className="px-4 py-3">
                        <select
                          disabled={isSelf}
                          value={u.role}
                          onChange={(e) => handleRoleChange(u, e.target.value)}
                          className="h-8 px-2 rounded-lg border border-[#D8DEE8] text-xs bg-white disabled:opacity-60"
                        >
                          <option value="admin">admin</option>
                          <option value="organization">organization</option>
                          <option value="camp_head">camp_head</option>
                          <option value="camp_admin">camp_admin</option>
                          <option value="volunteer">volunteer</option>
                        </select>
                      </td>
                      <td className="px-4 py-3 space-y-1">
                        {u.role === 'organization' && (
                          <select
                            value={u.organization_id || ''}
                            onChange={(e) => handleOrgOrShelterBind(u, { organization_id: e.target.value ? Number(e.target.value) : null })}
                            className="h-8 px-2 rounded-lg border border-[#D8DEE8] text-xs bg-white max-w-[180px]"
                          >
                            <option value="">No Organization</option>
                            {orgs.map((o) => (
                              <option key={o.id} value={o.id}>{o.name}</option>
                            ))}
                          </select>
                        )}
                        {(u.role === 'camp_head' || u.role === 'camp_admin') && (
                          <select
                            value={u.shelter_id || ''}
                            onChange={(e) => handleOrgOrShelterBind(u, { shelter_id: e.target.value ? Number(e.target.value) : null })}
                            className="h-8 px-2 rounded-lg border border-[#D8DEE8] text-xs bg-white max-w-[180px]"
                          >
                            <option value="">No Camp Assigned</option>
                            {shelters.map((s) => (
                              <option key={s.shelter_id} value={s.shelter_id}>{s.shelter_name}</option>
                            ))}
                          </select>
                        )}
                        {u.role !== 'organization' && u.role !== 'camp_head' && u.role !== 'camp_admin' && (
                          <span className="text-[11px] text-[#5B6475]">
                            {u.organization_name || u.shelter_name || 'Platform-wide'}
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-3">
                        <StatusBadge status={u.is_active ? 'completed' : 'rejected'} label={u.is_active ? 'Active' : 'Deactivated'} />
                      </td>
                      <td className="px-4 py-3 text-right">
                        <button
                          type="button"
                          disabled={isSelf}
                          onClick={() => handleToggleActive(u)}
                          className={`inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold cursor-pointer disabled:opacity-40 ${
                            u.is_active
                              ? 'bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100'
                              : 'bg-emerald-600 text-white hover:bg-emerald-700'
                          }`}
                        >
                          {u.is_active ? <UserX className="w-3.5 h-3.5" /> : <UserCheck className="w-3.5 h-3.5" />}
                          {u.is_active ? 'Deactivate' : 'Activate'}
                        </button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {createModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <form
            onSubmit={handleCreateUser}
            className="bg-white rounded-2xl border border-[#D8DEE8] max-w-lg w-full p-5 space-y-4 max-h-[90vh] overflow-y-auto"
          >
            <div className="flex items-center justify-between">
              <div>
                <h3 className="text-base font-bold text-[#172033]">Add New User</h3>
                <p className="text-[11px] text-[#5B6475]">Create an Admin, Organization Coordinator, Camp Admin, or Volunteer account.</p>
              </div>
              <button
                type="button"
                onClick={() => setCreateModalOpen(false)}
                className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            {formError && (
              <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-center gap-2">
                <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
                <span>{formError}</span>
              </div>
            )}

            <div className="space-y-3 text-xs">
              <div>
                <label className="font-semibold text-[#172033] block mb-1">Full Name</label>
                <input
                  required
                  minLength={2}
                  maxLength={120}
                  value={createForm.name}
                  onChange={(e) => setCreateForm({ ...createForm, name: e.target.value })}
                  placeholder="e.g., Highland Heights Camp Head"
                  className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Email Address</label>
                  <input
                    required
                    type="email"
                    value={createForm.email}
                    onChange={(e) => setCreateForm({ ...createForm, email: e.target.value })}
                    placeholder="user@disaster-relief.org"
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Password</label>
                  <input
                    required
                    type="password"
                    minLength={8}
                    maxLength={128}
                    value={createForm.password}
                    onChange={(e) => setCreateForm({ ...createForm, password: e.target.value })}
                    placeholder="Min. 8 characters"
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Assigned Role</label>
                  <select
                    value={createForm.role}
                    onChange={(e) =>
                      setCreateForm({
                        ...createForm,
                        role: e.target.value,
                        organization_id: '',
                        shelter_id: '',
                      })
                    }
                    className="w-full h-9 px-2.5 rounded-xl border border-[#D8DEE8] bg-white"
                  >
                    <option value="admin">Admin</option>
                    <option value="organization">Organization</option>
                    <option value="camp_admin">Camp Admin (camp_admin)</option>
                    <option value="camp_head">Camp Head (camp_head)</option>
                    <option value="volunteer">Volunteer</option>
                  </select>
                </div>

                <div className="flex items-end pb-1">
                  <label className="inline-flex items-center gap-2 cursor-pointer text-xs font-medium text-[#172033]">
                    <input
                      type="checkbox"
                      checked={createForm.is_active}
                      onChange={(e) => setCreateForm({ ...createForm, is_active: e.target.checked })}
                      className="rounded border-[#D8DEE8]"
                    />
                    Account Active immediately
                  </label>
                </div>
              </div>

              {(createForm.role === 'organization' || createForm.role === 'volunteer') && (
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Linked Organization</label>
                  <select
                    value={createForm.organization_id}
                    onChange={(e) => setCreateForm({ ...createForm, organization_id: e.target.value })}
                    className="w-full h-9 px-2.5 rounded-xl border border-[#D8DEE8] bg-white"
                  >
                    <option value="">No Organization</option>
                    {orgs.map((o) => (
                      <option key={o.id} value={o.id}>{o.name}</option>
                    ))}
                  </select>
                </div>
              )}

              {(createForm.role === 'camp_head' || createForm.role === 'camp_admin' || createForm.role === 'volunteer') && (
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Assigned Relief Camp</label>
                  <select
                    value={createForm.shelter_id}
                    onChange={(e) => setCreateForm({ ...createForm, shelter_id: e.target.value })}
                    className="w-full h-9 px-2.5 rounded-xl border border-[#D8DEE8] bg-white"
                  >
                    <option value="">No Camp Assigned</option>
                    {shelters.map((s) => (
                      <option key={s.shelter_id} value={s.shelter_id}>
                        {s.shelter_name} {s.area ? `(${s.area})` : ''}
                      </option>
                    ))}
                  </select>
                </div>
              )}

              {createForm.role === 'volunteer' && (
                <div className="p-3 rounded-xl bg-slate-50 border border-[#D8DEE8] space-y-3">
                  <p className="font-semibold text-[#172033]">Volunteer Profile Details</p>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <label className="font-semibold text-[#172033] block mb-1">Phone Number</label>
                      <input
                        required
                        minLength={7}
                        maxLength={30}
                        value={createForm.phone}
                        onChange={(e) => setCreateForm({ ...createForm, phone: e.target.value })}
                        placeholder="+91 9876543210"
                        className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white"
                      />
                    </div>
                    <div>
                      <label className="font-semibold text-[#172033] block mb-1">Experience (Years)</label>
                      <input
                        type="number"
                        min={0}
                        max={70}
                        value={createForm.experience_years}
                        onChange={(e) => setCreateForm({ ...createForm, experience_years: e.target.value })}
                        className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white"
                      />
                    </div>
                  </div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <label className="font-semibold text-[#172033] block mb-1">Skills</label>
                      <input
                        maxLength={255}
                        value={createForm.skills}
                        onChange={(e) => setCreateForm({ ...createForm, skills: e.target.value })}
                        placeholder="First Aid, Search & Rescue"
                        className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white"
                      />
                    </div>
                    <div>
                      <label className="font-semibold text-[#172033] block mb-1">Assigned Area</label>
                      <input
                        maxLength={100}
                        value={createForm.assigned_area}
                        onChange={(e) => setCreateForm({ ...createForm, assigned_area: e.target.value })}
                        placeholder="Highland Heights"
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
                disabled={creating}
                onClick={() => setCreateModalOpen(false)}
                className="px-4 py-2 rounded-xl text-xs font-semibold border border-[#D8DEE8] cursor-pointer disabled:opacity-60"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={creating}
                className="px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white hover:bg-blue-700 cursor-pointer disabled:opacity-60"
              >
                {creating ? 'Creating...' : 'Create User'}
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
