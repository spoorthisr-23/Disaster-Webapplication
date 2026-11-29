import React, { useEffect, useState } from 'react';
import { AlertCircle, ClipboardList, Home, Package, Plus, Users } from 'lucide-react';
import { api } from '../api';
import { ShelterMap } from './ShelterMap';

const fieldClass = 'w-full rounded-lg border border-[#D8DEE8] bg-white px-3 py-2 text-sm';

export function CampDashboardView({ onNavigate }) {
  const [overview, setOverview] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [assigning, setAssigning] = useState(false);
  const [saving, setSaving] = useState(false);
  const [form, setForm] = useState({
    volunteer_id: '',
    title: '',
    description: '',
    category: 'Operations',
    priority: 'medium',
    due_at: '',
  });

  const loadOverview = async () => {
    setLoading(true);
    setError('');
    setError('');
    try {
      setOverview(await api.getCampOverview());
    } catch (loadError) {
      setError(loadError.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadOverview();
  }, []);

  const assignTask = async (event) => {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      await api.createCampTask({
        ...form,
        due_at: form.due_at ? new Date(form.due_at).toISOString() : null,
      });
      setAssigning(false);
      setForm({ volunteer_id: '', title: '', description: '', category: 'Operations', priority: 'medium', due_at: '' });
      await loadOverview();
    } catch (saveError) {
      setError(saveError.message);
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return <div className="rounded-xl border border-[#D8DEE8] bg-white p-8 text-sm text-[#5B6475]">Loading your camp operations…</div>;
  }

  const shelter = overview?.shelter;
  const inventory = overview?.inventory || [];
  const volunteers = overview?.volunteers || [];
  const tasks = overview?.tasks || [];
  const activeTasks = tasks.filter((task) => task.status !== 'COMPLETED').length;
  const stockUnits = inventory.reduce((sum, item) => sum + Number(item.quantity || 0), 0);

  return (
    <div className="space-y-6">
      <header className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <p className="text-xs font-bold uppercase tracking-wider text-blue-700">Camp Head Portal</p>
          <h2 className="mt-1 text-2xl font-bold text-[#172033]">{shelter?.shelter_name || 'Camp dashboard'}</h2>
          <p className="text-sm text-[#5B6475]">{shelter?.area} · Your account is scoped to this camp.</p>
        </div>
        <button type="button" onClick={() => setAssigning(true)} className="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">
          <Plus className="h-4 w-4" /> Assign volunteer task
        </button>
      </header>

      {error && <div role="alert" className="flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />{error}</div>}

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {[
          { label: 'Beneficiaries', value: `${shelter?.current_occupancy || 0} / ${shelter?.capacity || 0}`, icon: Users },
          { label: 'Camp stock units', value: stockUnits.toLocaleString(), icon: Package },
          { label: 'Assigned volunteers', value: volunteers.length, icon: Users },
          { label: 'Active tasks', value: activeTasks, icon: ClipboardList },
        ].map(({ label, value, icon: Icon }) => (
          <div key={label} className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
            <div className="flex items-center justify-between text-sm text-[#5B6475]">
              <span>{label}</span><Icon className="h-4 w-4 text-blue-700" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[#172033]">{value}</p>
          </div>
        ))}
      </div>

      <div className="grid gap-6 xl:grid-cols-2">
        <section className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
          <div className="mb-4 flex items-center justify-between">
            <div><h3 className="font-bold text-[#172033]">Camp stock</h3><p className="mt-1 text-xs text-[#5B6475]">Current local balances</p></div>
            <button type="button" onClick={() => onNavigate('campInventory')} className="text-xs font-semibold text-blue-700 hover:underline">Manage inventory</button>
          </div>
          {inventory.length === 0 ? <p className="py-8 text-center text-sm text-[#5B6475]">No camp inventory recorded yet.</p> : (
            <div className="space-y-3">
              {inventory.slice(0, 5).map((item) => (
                <div key={item.id} className="flex items-center justify-between border-b border-slate-100 pb-3 last:border-0">
                  <div><p className="text-sm font-semibold text-[#172033]">{item.resource?.item_name || `Resource #${item.resource_id}`}</p><p className="text-xs text-[#5B6475]">{item.resource?.category}</p></div>
                  <span className="font-bold text-[#172033]">{Number(item.quantity).toLocaleString()} {item.resource?.unit || 'units'}</span>
                </div>
              ))}
            </div>
          )}
        </section>

        <section className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
          <div className="mb-4 flex items-center justify-between">
            <div><h3 className="font-bold text-[#172033]">Volunteer tasks</h3><p className="mt-1 text-xs text-[#5B6475]">Assignment status and deadlines</p></div>
            <button type="button" onClick={() => setAssigning(true)} className="text-xs font-semibold text-blue-700 hover:underline">Assign task</button>
          </div>
          {tasks.length === 0 ? <p className="py-8 text-center text-sm text-[#5B6475]">No tasks assigned yet.</p> : (
            <div className="space-y-3">
              {tasks.slice(0, 5).map((task) => (
                <div key={task.id} className="flex items-start justify-between gap-3 border-b border-slate-100 pb-3 last:border-0">
                  <div><p className="text-sm font-semibold text-[#172033]">{task.title}</p><p className="text-xs text-[#5B6475]">{task.volunteer?.name} · {task.due_at ? new Date(task.due_at).toLocaleString() : 'No deadline'}</p></div>
                  <span className="shrink-0 rounded-full bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-700">{task.status.replace('_', ' ')}</span>
                </div>
              ))}
            </div>
          )}
        </section>
      </div>

      <section className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
        <div className="mb-4 flex items-center gap-2"><Home className="h-4 w-4 text-blue-700" /><div><h3 className="font-bold text-[#172033]">Camp location</h3><p className="mt-1 text-xs text-[#5B6475]">OpenStreetMap</p></div></div>
        <ShelterMap shelters={shelter ? [shelter] : []} className="h-72" />
      </section>

      {assigning && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
          <form onSubmit={assignTask} className="max-h-[90vh] w-full max-w-xl space-y-4 overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-lg font-bold text-[#172033]">Assign a volunteer task</h3>
            <label className="block space-y-1 text-xs font-semibold text-[#172033]">Volunteer
              <select required value={form.volunteer_id} onChange={(e) => setForm({ ...form, volunteer_id: e.target.value })} className={fieldClass}>
                <option value="">Select an assigned volunteer</option>
                {volunteers.map((volunteer) => <option key={volunteer.volunteer_id} value={volunteer.volunteer_id}>{volunteer.name} · {volunteer.skills}</option>)}
              </select>
            </label>
            <label className="block space-y-1 text-xs font-semibold text-[#172033]">Task title
              <input required maxLength={160} value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} className={fieldClass} />
            </label>
            <label className="block space-y-1 text-xs font-semibold text-[#172033]">Details
              <textarea rows={3} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} className={fieldClass} />
            </label>
            <div className="grid gap-3 sm:grid-cols-3">
              <label className="space-y-1 text-xs font-semibold">Category<input required value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })} className={fieldClass} /></label>
              <label className="space-y-1 text-xs font-semibold">Priority<select value={form.priority} onChange={(e) => setForm({ ...form, priority: e.target.value })} className={fieldClass}><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select></label>
              <label className="space-y-1 text-xs font-semibold">Deadline<input type="datetime-local" value={form.due_at} onChange={(e) => setForm({ ...form, due_at: e.target.value })} className={fieldClass} /></label>
            </div>
            <div className="flex justify-end gap-2 border-t border-slate-100 pt-4">
              <button type="button" onClick={() => setAssigning(false)} className="rounded-lg border border-[#D8DEE8] px-4 py-2 text-sm">Cancel</button>
              <button disabled={saving} className="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60">{saving ? 'Assigning…' : 'Assign task'}</button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}

export default CampDashboardView;
