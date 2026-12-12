import React, { useEffect, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { Building2, Save, Settings, ShieldCheck } from 'lucide-react';

export function OrgProfileSettingsSection({ onUpdated }) {
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [meta, setMeta] = useState({ email: '', role: 'organization', regNo: '', type: '', status: 'active' });
  const [form, setForm] = useState({
    name: '',
    organization_name: '',
    phone: '',
    area: '',
    description: '',
    current_password: '',
    new_password: '',
    new_password_confirmation: '',
  });

  useEffect(() => {
    let active = true;
    api.getOrganizationProfile()
      .then((res) => {
        if (!active) return;
        const u = res?.user || {};
        const o = res?.organization || {};
        setMeta({
          email: u.email || '',
          role: u.role || 'organization',
          regNo: o.registration_number || '',
          type: o.type || '',
          status: o.status || 'active',
        });
        setForm({
          name: u.name || '',
          organization_name: o.name || '',
          phone: o.phone || '',
          area: o.area || '',
          description: o.description || '',
          current_password: '',
          new_password: '',
          new_password_confirmation: '',
        });
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Unable to load profile settings.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const handleSave = async (e) => {
    e.preventDefault();
    setSaving(true);
    setError(null);
    setSuccess(null);
    try {
      const payload = {
        name: form.name.trim(),
        organization_name: form.organization_name.trim(),
        phone: form.phone.trim(),
        area: form.area.trim(),
        description: form.description.trim() || null,
      };
      if (form.new_password.trim() !== '') {
        payload.current_password = form.current_password;
        payload.new_password = form.new_password;
        payload.new_password_confirmation = form.new_password_confirmation;
      }

      const res = await api.updateOrganizationProfile(payload);
      setSuccess(res.message || 'Profile and organization settings updated.');
      setForm((prev) => ({
        ...prev,
        current_password: '',
        new_password: '',
        new_password_confirmation: '',
      }));
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to save settings.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <section className="space-y-5 text-xs max-w-4xl">
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-6 shadow-xs space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
              <Settings className="w-5 h-5 text-blue-600" />
              <span>Organization Profile &amp; Account Settings</span>
            </h2>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Update your coordinator account details, password, and organization contact profile.
            </p>
          </div>
          <div className="flex items-center gap-2">
            <span className="uppercase text-[10px] font-bold px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200">
              {meta.type || 'NGO'}
            </span>
            <StatusBadge status={meta.status} />
          </div>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800">{error}</div>
        )}
        {success && (
          <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800">{success}</div>
        )}

        {loading ? (
          <p className="py-8 text-center text-[#5B6475]">Loading organization profile...</p>
        ) : (
          <form onSubmit={handleSave} className="space-y-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="p-4 rounded-xl bg-slate-50 border border-[#D8DEE8] space-y-3">
                <h3 className="text-xs font-bold text-[#172033] uppercase tracking-wider flex items-center gap-1.5">
                  <ShieldCheck className="w-4 h-4 text-blue-600" /> Coordinator Account
                </h3>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Coordinator Name *</label>
                  <input
                    required
                    value={form.name}
                    onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Login Email</label>
                  <input
                    disabled
                    value={meta.email}
                    className="w-full h-9 px-3 rounded-lg border border-gray-200 bg-gray-100 text-[#5B6475]"
                  />
                </div>
                <div className="pt-2 border-t border-slate-200 space-y-2">
                  <p className="text-[11px] font-semibold text-[#5B6475]">Change Password (Optional)</p>
                  <input
                    type="password"
                    placeholder="Current password"
                    value={form.current_password}
                    onChange={(e) => setForm((p) => ({ ...p, current_password: e.target.value }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white"
                  />
                  <input
                    type="password"
                    minLength={8}
                    placeholder="New password (min 8 chars)"
                    value={form.new_password}
                    onChange={(e) => setForm((p) => ({ ...p, new_password: e.target.value }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white"
                  />
                  <input
                    type="password"
                    minLength={8}
                    placeholder="Confirm new password"
                    value={form.new_password_confirmation}
                    onChange={(e) => setForm((p) => ({ ...p, new_password_confirmation: e.target.value }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white"
                  />
                </div>
              </div>

              <div className="p-4 rounded-xl bg-slate-50 border border-[#D8DEE8] space-y-3">
                <h3 className="text-xs font-bold text-[#172033] uppercase tracking-wider flex items-center gap-1.5">
                  <Building2 className="w-4 h-4 text-emerald-600" /> Organization Details
                </h3>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Organization Name *</label>
                  <input
                    required
                    value={form.organization_name}
                    onChange={(e) => setForm((p) => ({ ...p, organization_name: e.target.value }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Registration Number</label>
                  <input
                    disabled
                    value={meta.regNo}
                    className="w-full h-9 px-3 rounded-lg border border-gray-200 bg-gray-100 font-mono text-[#5B6475]"
                  />
                </div>
                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label className="block font-semibold text-[#172033] mb-1">Phone *</label>
                    <input
                      required
                      value={form.phone}
                      onChange={(e) => setForm((p) => ({ ...p, phone: e.target.value }))}
                      className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white"
                    />
                  </div>
                  <div>
                    <label className="block font-semibold text-[#172033] mb-1">Operating Area *</label>
                    <input
                      required
                      value={form.area}
                      onChange={(e) => setForm((p) => ({ ...p, area: e.target.value }))}
                      className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white"
                    />
                  </div>
                </div>
                <div>
                  <label className="block font-semibold text-[#172033] mb-1">Description</label>
                  <textarea
                    rows={3}
                    value={form.description}
                    onChange={(e) => setForm((p) => ({ ...p, description: e.target.value }))}
                    className="w-full p-2.5 rounded-lg border border-gray-300 bg-white"
                  />
                </div>
              </div>
            </div>

            <div className="flex justify-end">
              <button
                type="submit"
                disabled={saving}
                className="inline-flex items-center gap-1.5 h-9 px-5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer disabled:opacity-60"
              >
                <Save className="w-3.5 h-3.5" />
                <span>{saving ? 'Saving...' : 'Save Changes'}</span>
              </button>
            </div>
          </form>
        )}
      </div>
    </section>
  );
}
