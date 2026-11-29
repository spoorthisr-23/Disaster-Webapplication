import React, { useEffect, useState } from 'react';
import { AlertCircle, CheckCircle2, Clock3, Flag, RefreshCw } from 'lucide-react';
import { api } from '../api';

const statusClass = {
  PENDING: 'bg-amber-50 text-amber-800 border-amber-200',
  IN_PROGRESS: 'bg-blue-50 text-blue-800 border-blue-200',
  BLOCKED: 'bg-rose-50 text-rose-800 border-rose-200',
  COMPLETED: 'bg-emerald-50 text-emerald-800 border-emerald-200',
};

export function VolunteerTasksView() {
  const [tasks, setTasks] = useState([]);
  const [loading, setLoading] = useState(true);
  const [savingId, setSavingId] = useState(null);
  const [error, setError] = useState('');
  const [blockerTask, setBlockerTask] = useState(null);
  const [blocker, setBlocker] = useState('');

  const loadTasks = async () => {
    setLoading(true);
    setError('');
    try {
      const data = await api.getCampTasks();
      setTasks(Array.isArray(data) ? data : []);
    } catch (loadError) {
      setError(loadError.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { loadTasks(); }, []);

  const updateTask = async (task, status, blockerText = undefined) => {
    setSavingId(task.id);
    setError('');
    try {
      await api.updateCampTask(task.id, { status, ...(blockerText ? { blocker: blockerText } : {}) });
      setBlockerTask(null);
      setBlocker('');
      await loadTasks();
    } catch (updateError) {
      setError(updateError.message);
    } finally {
      setSavingId(null);
    }
  };

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center justify-between gap-3"><div><p className="text-xs font-bold uppercase tracking-wider text-blue-700">Volunteer Portal</p><h2 className="mt-1 text-2xl font-bold text-[#172033]">My task checklist</h2><p className="text-sm text-[#5B6475]">Update your assigned tasks as you work in the field.</p></div><button type="button" onClick={loadTasks} className="rounded-lg border border-[#D8DEE8] bg-white p-2 text-[#5B6475]" title="Refresh"><RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} /></button></header>
      {error && <div role="alert" className="flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />{error}</div>}
      {loading ? <div className="rounded-xl border border-[#D8DEE8] bg-white p-8 text-center text-sm text-[#5B6475]">Loading your assignments…</div> : tasks.length === 0 ? <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-[#5B6475]">No tasks assigned to you yet.</div> : (
        <div className="grid gap-4 md:grid-cols-2">
          {tasks.map((task) => (
            <article key={task.id} className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
              <div className="flex items-start justify-between gap-3">
                <div><p className="text-xs font-semibold uppercase tracking-wide text-blue-700">{task.category} · {task.priority}</p><h3 className="mt-1 text-lg font-bold text-[#172033]">{task.title}</h3></div>
                <span className={`shrink-0 rounded-full border px-2.5 py-1 text-[10px] font-bold ${statusClass[task.status] || 'bg-slate-50 text-slate-700'}`}>{task.status.replace('_', ' ')}</span>
              </div>
              <p className="mt-3 whitespace-pre-wrap text-sm text-[#5B6475]">{task.description || 'No additional instructions.'}</p>
              <div className="mt-4 flex flex-wrap gap-4 text-xs text-[#5B6475]"><span>{task.shelter?.shelter_name}</span>{task.due_at && <span className="inline-flex items-center gap-1"><Clock3 className="h-3.5 w-3.5" />Due {new Date(task.due_at).toLocaleString()}</span>}</div>
              {task.blocker && <div className="mt-3 rounded-lg border border-rose-100 bg-rose-50 p-3 text-xs text-rose-800"><strong>Blocker reported:</strong> {task.blocker}</div>}
              <div className="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
                {task.status === 'PENDING' && <button type="button" disabled={savingId === task.id} onClick={() => updateTask(task, 'IN_PROGRESS')} className="rounded-lg bg-blue-700 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50">Start task</button>}
                {task.status === 'IN_PROGRESS' && <button type="button" disabled={savingId === task.id} onClick={() => updateTask(task, 'COMPLETED')} className="inline-flex items-center gap-1 rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50"><CheckCircle2 className="h-3.5 w-3.5" />Mark completed</button>}
                {['PENDING', 'IN_PROGRESS'].includes(task.status) && <button type="button" onClick={() => setBlockerTask(task)} className="inline-flex items-center gap-1 rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-800"><Flag className="h-3.5 w-3.5" />Report blocker</button>}
                {savingId === task.id && <span className="self-center text-xs text-[#5B6475]">Saving…</span>}
              </div>
            </article>
          ))}
        </div>
      )}
      {blockerTask && <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"><form onSubmit={(event) => { event.preventDefault(); updateTask(blockerTask, 'BLOCKED', blocker); }} className="w-full max-w-md space-y-4 rounded-2xl bg-white p-6 shadow-xl"><h3 className="text-lg font-bold">Report a blocker</h3><p className="text-sm text-[#5B6475]">{blockerTask.title}</p><label className="block space-y-1 text-xs font-semibold">What is preventing completion?<textarea required maxLength={1000} rows={4} value={blocker} onChange={(e) => setBlocker(e.target.value)} className="w-full rounded-lg border border-[#D8DEE8] p-3 text-sm" /></label><div className="flex justify-end gap-2"><button type="button" onClick={() => setBlockerTask(null)} className="rounded-lg border border-slate-200 px-4 py-2 text-sm">Cancel</button><button disabled={savingId === blockerTask.id} className="rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Submit blocker</button></div></form></div>}
    </div>
  );
}

export default VolunteerTasksView;
