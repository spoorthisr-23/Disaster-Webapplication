import React, { useEffect, useState } from 'react';
import { AlertCircle, FileText, Send } from 'lucide-react';
import { api } from '../api';

const today = new Date().toISOString().slice(0, 10);
const fieldClass = 'w-full rounded-lg border border-[#D8DEE8] bg-white px-3 py-2 text-sm';

export function CampDailyReportView() {
  const [reports, setReports] = useState([]);
  const [form, setForm] = useState({
    report_date: today,
    headcount: '',
    supplies_received: '',
    supplies_distributed: '',
    incident_remarks: '',
  });
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const loadReports = async () => {
    setLoading(true);
    setError('');
    try {
      const data = await api.getCampReports();
      setReports(Array.isArray(data) ? data : []);
    } catch (loadError) {
      setError(loadError.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { loadReports(); }, []);

  const submitReport = async (event) => {
    event.preventDefault();
    setSaving(true);
    setError('');
    setNotice('');
    try {
      await api.createCampReport({ ...form, headcount: Number(form.headcount) });
      setNotice('Daily report saved to the camp record.');
      await loadReports();
    } catch (saveError) {
      setError(saveError.message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <header><p className="text-xs font-bold uppercase tracking-wider text-blue-700">Camp Head Portal</p><h2 className="mt-1 text-2xl font-bold text-[#172033]">Daily camp report</h2><p className="text-sm text-[#5B6475]">Record headcount, relief movements, and field incidents.</p></header>
      {error && <div role="alert" className="flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />{error}</div>}
      {notice && <div role="status" className="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{notice}</div>}

      <section className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
        <div className="mb-5 flex items-center gap-2"><FileText className="h-4 w-4 text-blue-700" /><h3 className="font-bold text-[#172033]">Submit or update a report</h3></div>
        <form onSubmit={submitReport} className="grid gap-4 md:grid-cols-2">
          <label className="space-y-1 text-xs font-semibold">Report date<input required type="date" max={today} value={form.report_date} onChange={(e) => setForm({ ...form, report_date: e.target.value })} className={fieldClass} /></label>
          <label className="space-y-1 text-xs font-semibold">Current beneficiary headcount<input required type="number" min="0" value={form.headcount} onChange={(e) => setForm({ ...form, headcount: e.target.value })} className={fieldClass} /></label>
          <label className="space-y-1 text-xs font-semibold">Supplies received<textarea rows={3} maxLength={2000} value={form.supplies_received} onChange={(e) => setForm({ ...form, supplies_received: e.target.value })} placeholder="Item and quantity received" className={fieldClass} /></label>
          <label className="space-y-1 text-xs font-semibold">Supplies distributed<textarea rows={3} maxLength={2000} value={form.supplies_distributed} onChange={(e) => setForm({ ...form, supplies_distributed: e.target.value })} placeholder="Item and quantity distributed" className={fieldClass} /></label>
          <label className="space-y-1 text-xs font-semibold md:col-span-2">Incident remarks<textarea rows={4} maxLength={4000} value={form.incident_remarks} onChange={(e) => setForm({ ...form, incident_remarks: e.target.value })} placeholder="Safety concerns, urgent needs, incidents, or handover notes" className={fieldClass} /></label>
          <div className="md:col-span-2"><button disabled={saving} className="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"><Send className="h-4 w-4" />{saving ? 'Saving…' : 'Save daily report'}</button></div>
        </form>
      </section>

      <section className="overflow-hidden rounded-xl border border-[#D8DEE8] bg-white shadow-xs">
        <div className="border-b border-[#D8DEE8] px-5 py-4"><h3 className="font-bold text-[#172033]">Report history</h3></div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-[#F7F9FC] text-xs uppercase text-[#5B6475]"><tr><th className="px-5 py-3">Date</th><th className="px-5 py-3">Headcount</th><th className="px-5 py-3">Received</th><th className="px-5 py-3">Distributed</th><th className="px-5 py-3">Incident remarks</th></tr></thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? <tr><td colSpan="5" className="px-5 py-8 text-center text-[#5B6475]">Loading reports…</td></tr> : reports.length === 0 ? <tr><td colSpan="5" className="px-5 py-8 text-center text-[#5B6475]">No reports have been submitted.</td></tr> : reports.map((report) => <tr key={report.id} className="align-top"><td className="px-5 py-4 font-semibold">{String(report.report_date).slice(0, 10)}</td><td className="px-5 py-4">{Number(report.headcount).toLocaleString()}</td><td className="max-w-xs whitespace-pre-wrap px-5 py-4 text-xs text-[#5B6475]">{report.supplies_received || '—'}</td><td className="max-w-xs whitespace-pre-wrap px-5 py-4 text-xs text-[#5B6475]">{report.supplies_distributed || '—'}</td><td className="max-w-sm whitespace-pre-wrap px-5 py-4 text-xs text-[#5B6475]">{report.incident_remarks || '—'}</td></tr>)}
            </tbody>
          </table>
        </div>
      </section>
    </div>
  );
}

export default CampDailyReportView;
