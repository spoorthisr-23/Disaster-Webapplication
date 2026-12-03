import React, { useState, useEffect, useCallback } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminEmptyState, AdminBanner } from './AdminUi';
import { Plus, Edit3, X } from 'lucide-react';

const emptyForm = {
  title: '',
  type: 'flood',
  severity: 'high',
  status: 'active',
  location_name: '',
  description: '',
  started_at: '',
};

export function AdminDisastersSection() {
  const [disasters, setDisasters] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [statusFilter, setStatusFilter] = useState('');
  const [modalOpen, setModalOpen] = useState(false);
  const [editingId, setEditingId] = useState(null);
  const [form, setForm] = useState(emptyForm);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const qs = statusFilter ? `?status=${statusFilter}` : '';
      const res = await api.adminDisasters(qs);
      setDisasters(res.disasters || []);
    } catch (err) {
      setError(err.message || 'Failed to load disaster events.');
    } finally {
      setLoading(false);
    }
  }, [statusFilter]);

  useEffect(() => {
    load();
  }, [load]);

  const openCreate = () => {
    setEditingId(null);
    setForm(emptyForm);
    setModalOpen(true);
  };

  const openEdit = (d) => {
    setEditingId(d.id);
    setForm({
      title: d.title || '',
      type: d.type || 'flood',
      severity: d.severity || 'high',
      status: d.status || 'active',
      location_name: d.location_name || '',
      description: d.description || '',
      started_at: d.started_at ? d.started_at.slice(0, 10) : '',
    });
    setModalOpen(true);
  };

  const handleSave = async (e) => {
    e.preventDefault();
    setError(null);
    setSuccess(null);
    try {
      const payload = { ...form, started_at: form.started_at || null };
      if (editingId) {
        const res = await api.adminUpdateDisaster(editingId, payload);
        setSuccess(res.message);
      } else {
        const res = await api.adminCreateDisaster(payload);
        setSuccess(res.message);
      }
      setModalOpen(false);
      await load();
    } catch (err) {
      setError(err.message || 'Failed to save disaster event.');
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Disaster Event Management</h2>
          <p className="text-xs text-[#5B6475]">Create and monitor floods, earthquakes, fires, landslides, cyclones, and ongoing emergencies.</p>
        </div>
        <button
          type="button"
          onClick={openCreate}
          className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white shadow-xs cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          New Disaster Event
        </button>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      <div className="flex flex-wrap gap-2">
        {[
          { id: '', label: 'All Events' },
          { id: 'active', label: 'Active' },
          { id: 'monitoring', label: 'Monitoring' },
          { id: 'completed', label: 'Completed / Resolved' },
        ].map((tab) => (
          <button
            key={tab.id}
            type="button"
            onClick={() => setStatusFilter(tab.id)}
            className={`px-3 py-1.5 rounded-xl text-xs font-semibold cursor-pointer ${
              statusFilter === tab.id ? 'bg-blue-600 text-white' : 'bg-white border border-[#D8DEE8] text-[#5B6475] hover:text-[#172033]'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {loading ? (
        <AdminLoadingState />
      ) : disasters.length === 0 ? (
        <AdminEmptyState title="No disaster events found" subtitle="Create a new disaster event or switch filters." />
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {disasters.map((d) => (
            <div key={d.id} className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <div className="flex items-center gap-2 flex-wrap">
                    <h3 className="text-sm font-bold text-[#172033]">{d.title}</h3>
                    <StatusBadge status={d.severity} />
                    <StatusBadge status={d.status === 'active' ? 'in_progress' : d.status} label={d.status} />
                  </div>
                  <p className="text-xs text-[#5B6475] mt-1 capitalize">
                    {d.type} · {d.location_name} · {d.emergency_requests_count ?? 0} linked SOS/requests
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => openEdit(d)}
                  className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#D8DEE8] text-xs font-semibold text-[#172033] hover:bg-slate-50 cursor-pointer"
                >
                  <Edit3 className="w-3.5 h-3.5" />
                  Edit
                </button>
              </div>
              {d.description && <p className="text-xs text-[#5B6475]">{d.description}</p>}
              <p className="text-[11px] text-[#8896AB]">
                Date: {d.started_at ? new Date(d.started_at).toLocaleDateString() : d.created_at ? new Date(d.created_at).toLocaleDateString() : '—'}
              </p>
            </div>
          ))}
        </div>
      )}

      {modalOpen && (
        <div className="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
          <form onSubmit={handleSave} className="bg-white rounded-2xl border border-[#D8DEE8] max-w-lg w-full p-6 space-y-4 shadow-xl">
            <div className="flex items-center justify-between">
              <h3 className="text-base font-bold text-[#172033]">
                {editingId ? 'Update Disaster Event' : 'Create Disaster Event'}
              </h3>
              <button type="button" onClick={() => setModalOpen(false)} className="p-1 rounded-lg hover:bg-slate-100 cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="space-y-3 text-xs">
              <div>
                <label className="font-semibold text-[#172033] block mb-1">Disaster Name</label>
                <input
                  required
                  value={form.title}
                  onChange={(e) => setForm({ ...form, title: e.target.value })}
                  placeholder="e.g., Coastal Cyclone Relief 2026"
                  className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                />
              </div>

              <div className="grid grid-cols-3 gap-2">
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Type</label>
                  <select value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })} className="w-full h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="flood">Flood</option>
                    <option value="earthquake">Earthquake</option>
                    <option value="fire">Fire</option>
                    <option value="landslide">Landslide</option>
                    <option value="cyclone">Cyclone</option>
                    <option value="other">Other</option>
                  </select>
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Severity</label>
                  <select value={form.severity} onChange={(e) => setForm({ ...form, severity: e.target.value })} className="w-full h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="low">Low</option>
                    <option value="medium">Medium</option>
                    <option value="high">High</option>
                    <option value="critical">Critical</option>
                  </select>
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Status</label>
                  <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} className="w-full h-9 px-2 rounded-xl border border-[#D8DEE8] bg-white">
                    <option value="active">Active</option>
                    <option value="monitoring">Monitoring</option>
                    <option value="completed">Completed</option>
                    <option value="resolved">Resolved</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-2">
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Affected Location</label>
                  <input
                    required
                    value={form.location_name}
                    onChange={(e) => setForm({ ...form, location_name: e.target.value })}
                    placeholder="District / Zone"
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
                <div>
                  <label className="font-semibold text-[#172033] block mb-1">Event Date</label>
                  <input
                    type="date"
                    value={form.started_at}
                    onChange={(e) => setForm({ ...form, started_at: e.target.value })}
                    className="w-full h-9 px-3 rounded-xl border border-[#D8DEE8]"
                  />
                </div>
              </div>

              <div>
                <label className="font-semibold text-[#172033] block mb-1">Description</label>
                <textarea
                  rows={3}
                  value={form.description}
                  onChange={(e) => setForm({ ...form, description: e.target.value })}
                  placeholder="Affected areas, hazards, and coordination notes..."
                  className="w-full p-3 rounded-xl border border-[#D8DEE8]"
                />
              </div>
            </div>

            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setModalOpen(false)} className="px-4 py-2 rounded-xl text-xs font-semibold border border-[#D8DEE8] cursor-pointer">
                Cancel
              </button>
              <button type="submit" className="px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white hover:bg-blue-700 cursor-pointer">
                {editingId ? 'Save Changes' : 'Create Disaster'}
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
