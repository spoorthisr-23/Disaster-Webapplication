import React, { useEffect, useState } from 'react';
import { AlertCircle, ArrowRightLeft, Check, Clock3, PackageCheck, RefreshCw, Truck } from 'lucide-react';
import { api } from '../api';

const fieldClass = 'w-full rounded-lg border border-[#D8DEE8] bg-white px-3 py-2 text-sm';
const statusClass = 'rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold text-slate-700';

function WorkflowTimeline({ stages, current }) {
  const stageIndex = stages.indexOf(current);
  return <div className="mt-4 flex flex-wrap items-center gap-2">{stages.map((stage, index) => <React.Fragment key={stage}><span className={`inline-flex items-center gap-1 rounded-full px-2 py-1 text-[10px] font-semibold ${index <= stageIndex ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-500'}`}>{index <= stageIndex && <Check className="h-3 w-3" />}{stage.replace('_', ' ')}</span>{index < stages.length - 1 && <span className="text-slate-300">→</span>}</React.Fragment>)}</div>;
}

export function LogisticsView({ mode, user }) {
  const isRequests = mode === 'requests';
  const [records, setRecords] = useState([]);
  const [shelters, setShelters] = useState([]);
  const [resources, setResources] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [form, setForm] = useState({ source_shelter_id: '', destination_shelter_id: '', resource_id: '', quantity: 1 });
  const [reviewing, setReviewing] = useState(null);
  const [decision, setDecision] = useState('APPROVED');
  const [approved, setApproved] = useState({});
  const [rejectionReason, setRejectionReason] = useState('');

  const loadData = async () => {
    setLoading(true);
    setError('');
    try {
      if (isRequests) {
        const [requestData, shelterData, resourceData] = await Promise.all([
          api.getSupplyRequests(),
          api.getShelters(),
          api.getResources(),
        ]);
        setRecords(Array.isArray(requestData) ? requestData : []);
        setShelters(Array.isArray(shelterData) ? shelterData : []);
        setResources(Array.isArray(resourceData) ? resourceData : []);
      } else {
        const [transferData, shelterData, resourceData] = await Promise.all([
          api.getSupplyTransfers(),
          api.getShelters(),
          api.getResources(),
        ]);
        setRecords(Array.isArray(transferData) ? transferData : []);
        setShelters(Array.isArray(shelterData) ? shelterData : []);
        setResources(Array.isArray(resourceData) ? resourceData : []);
      }
    } catch (loadError) {
      setError(loadError.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { loadData(); }, [mode]);

  const createTransfer = async (event) => {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      await api.createSupplyTransfer({
        ...form,
        source_shelter_id: Number(form.source_shelter_id),
        destination_shelter_id: Number(form.destination_shelter_id),
        resource_id: Number(form.resource_id),
        quantity: Number(form.quantity),
      });
      setForm({ source_shelter_id: '', destination_shelter_id: '', resource_id: '', quantity: 1 });
      await loadData();
    } catch (saveError) {
      setError(saveError.message);
    } finally {
      setSaving(false);
    }
  };

  const openReview = (record, nextDecision) => {
    setReviewing(record);
    setDecision(nextDecision);
    setRejectionReason('');
    setApproved(Object.fromEntries(record.items.map((item) => [item.id, item.requested_quantity])));
  };

  const submitReview = async (event) => {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      await api.reviewSupplyRequest(reviewing.id, decision === 'REJECTED'
        ? { decision, rejection_reason: rejectionReason }
        : {
          decision,
          items: reviewing.items.map((item) => ({
            item_id: item.id,
            approved_quantity: Number(approved[item.id]),
          })),
        });
      setReviewing(null);
      await loadData();
    } catch (reviewError) {
      setError(reviewError.message);
    } finally {
      setSaving(false);
    }
  };

  const runAction = async (recordId, action) => {
    setError('');
    try {
      if (isRequests) {
        if (action === 'dispatch') await api.dispatchSupplyRequest(recordId);
        else await api.receiveSupplyRequest(recordId);
      } else if (action === 'dispatch') {
        await api.dispatchSupplyTransfer(recordId);
      } else {
        await api.receiveSupplyTransfer(recordId);
      }
      await loadData();
    } catch (actionError) {
      setError(actionError.message);
    }
  };

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div><p className="text-xs font-bold uppercase tracking-wider text-blue-700">{isRequests ? 'Warehouse workflow' : 'Field logistics'}</p><h2 className="mt-1 text-2xl font-bold text-[#172033]">{isRequests ? 'Camp supply requests' : 'Inter-camp transfers'}</h2><p className="text-sm text-[#5B6475]">{isRequests ? 'Review, dispatch, and confirm multi-item camp requests.' : 'Authorize, dispatch, and reconcile stock between relief camps.'}</p></div>
        <button type="button" onClick={loadData} className="rounded-lg border border-[#D8DEE8] bg-white p-2 text-[#5B6475]" title="Refresh"><RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} /></button>
      </header>
      {error && <div role="alert" className="flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />{error}</div>}

      {!isRequests && user?.role === 'admin' && (
        <section className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
          <div className="mb-4 flex items-center gap-2"><ArrowRightLeft className="h-4 w-4 text-blue-700" /><div><h3 className="font-bold text-[#172033]">Authorize a transfer</h3><p className="mt-1 text-xs text-[#5B6475]">Stock is deducted from the source camp only when dispatched.</p></div></div>
          <form onSubmit={createTransfer} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <label className="space-y-1 text-xs font-semibold">Source camp<select required value={form.source_shelter_id} onChange={(e) => setForm({ ...form, source_shelter_id: e.target.value })} className={fieldClass}><option value="">Select camp</option>{shelters.map((shelter) => <option key={shelter.shelter_id} value={shelter.shelter_id}>{shelter.shelter_name}</option>)}</select></label>
            <label className="space-y-1 text-xs font-semibold">Destination camp<select required value={form.destination_shelter_id} onChange={(e) => setForm({ ...form, destination_shelter_id: e.target.value })} className={fieldClass}><option value="">Select camp</option>{shelters.filter((shelter) => String(shelter.shelter_id) !== form.source_shelter_id).map((shelter) => <option key={shelter.shelter_id} value={shelter.shelter_id}>{shelter.shelter_name}</option>)}</select></label>
            <label className="space-y-1 text-xs font-semibold">Supply item<select required value={form.resource_id} onChange={(e) => setForm({ ...form, resource_id: e.target.value })} className={fieldClass}><option value="">Select item</option>{resources.map((resource) => <option key={resource.resource_id} value={resource.resource_id}>{resource.item_name}</option>)}</select></label>
            <label className="space-y-1 text-xs font-semibold">Quantity<input required type="number" min="1" value={form.quantity} onChange={(e) => setForm({ ...form, quantity: e.target.value })} className={fieldClass} /></label>
            <div className="flex items-end"><button disabled={saving || loading} className="w-full rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{saving ? 'Authorizing…' : 'Authorize transfer'}</button></div>
          </form>
        </section>
      )}

      <section className="space-y-4">
        {loading ? <div className="rounded-xl border border-[#D8DEE8] bg-white p-8 text-center text-sm text-[#5B6475]">Loading workflow records…</div> : records.length === 0 ? <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-[#5B6475]">No {isRequests ? 'supply requests' : 'transfers'} to show.</div> : records.map((record) => {
          const canReview = isRequests && user?.role === 'admin' && record.status === 'PENDING_REVIEW';
          const canDispatch = record.status === 'AUTHORIZED' && (!isRequests) && (user?.role === 'admin' || (user?.role === 'camp_head' && Number(record.source_shelter_id) === Number(user.shelter_id)));
          const canDispatchRequest = isRequests && user?.role === 'admin' && record.status === 'APPROVED';
          const canReceiveTransfer = !isRequests && record.status === 'DISPATCHED' && (user?.role === 'admin' || (user?.role === 'camp_head' && Number(record.destination_shelter_id) === Number(user.shelter_id)));
          const canReceiveRequest = isRequests && record.status === 'DISPATCHED' && user?.role === 'camp_head' && Number(record.shelter_id) === Number(user.shelter_id);
          return (
            <article key={record.id} className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <div className="flex flex-wrap items-center gap-2"><h3 className="font-bold text-[#172033]">{isRequests ? `Supply request #${record.id}` : `Transfer #${record.id}`}</h3><span className={statusClass}>{record.status.replace('_', ' ')}</span></div>
                  <p className="mt-1 text-xs text-[#5B6475]">{isRequests ? record.shelter?.shelter_name : `${record.source?.shelter_name} → ${record.destination?.shelter_name}`}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                  {canReview && <><button type="button" onClick={() => openReview(record, 'APPROVED')} className="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white">Review & approve</button><button type="button" onClick={() => openReview(record, 'REJECTED')} className="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-800">Reject</button></>}
                  {canDispatchRequest && <button type="button" onClick={() => runAction(record.id, 'dispatch')} className="inline-flex items-center gap-1 rounded-lg bg-blue-700 px-3 py-2 text-xs font-semibold text-white"><Truck className="h-3.5 w-3.5" />Dispatch supplies</button>}
                  {canReceiveRequest && <button type="button" onClick={() => runAction(record.id, 'receive')} className="inline-flex items-center gap-1 rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white"><PackageCheck className="h-3.5 w-3.5" />Confirm receipt</button>}
                  {canDispatch && <button type="button" onClick={() => runAction(record.id, 'dispatch')} className="inline-flex items-center gap-1 rounded-lg bg-blue-700 px-3 py-2 text-xs font-semibold text-white"><Truck className="h-3.5 w-3.5" />Dispatch</button>}
                  {canReceiveTransfer && <button type="button" onClick={() => runAction(record.id, 'receive')} className="inline-flex items-center gap-1 rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white"><PackageCheck className="h-3.5 w-3.5" />Confirm receipt</button>}
                </div>
              </div>
              {isRequests ? <div className="mt-4 overflow-x-auto"><table className="w-full text-left text-xs"><thead className="text-[#5B6475]"><tr><th className="py-2">Item</th><th className="py-2">Requested</th><th className="py-2">Urgency</th><th className="py-2">Reason</th>{record.status !== 'PENDING_REVIEW' && <th className="py-2">Approved</th>}</tr></thead><tbody className="divide-y divide-slate-100">{record.items.map((item) => <tr key={item.id}><td className="py-2 font-semibold">{item.resource?.item_name}</td><td className="py-2">{item.requested_quantity} {item.resource?.unit}</td><td className="py-2 capitalize">{item.urgency}</td><td className="py-2">{item.reason}</td>{record.status !== 'PENDING_REVIEW' && <td className="py-2">{item.approved_quantity ?? '—'}</td>}</tr>)}</tbody></table></div> : <div className="mt-4 rounded-lg bg-slate-50 p-3 text-sm"><span className="font-semibold">{record.resource?.item_name}</span><span className="ml-2 text-[#5B6475]">Quantity: {record.quantity} {record.resource?.unit}</span></div>}
              <WorkflowTimeline stages={isRequests ? ['PENDING_REVIEW', 'APPROVED', 'DISPATCHED', 'RECEIVED'] : ['AUTHORIZED', 'DISPATCHED', 'RECEIVED']} current={record.status} />
              {record.rejection_reason && <p className="mt-3 text-xs text-rose-700">Rejection reason: {record.rejection_reason}</p>}
              <p className="mt-3 inline-flex items-center gap-1 text-[10px] text-[#5B6475]"><Clock3 className="h-3 w-3" />Updated {new Date(record.updated_at).toLocaleString()}</p>
            </article>
          );
        })}
      </section>

      {reviewing && <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"><form onSubmit={submitReview} className="max-h-[90vh] w-full max-w-2xl space-y-4 overflow-y-auto rounded-2xl bg-white p-6 shadow-xl"><h3 className="text-lg font-bold">{decision === 'APPROVED' ? 'Approve supply request' : 'Reject supply request'} #{reviewing.id}</h3>{decision === 'APPROVED' ? <div className="space-y-3">{reviewing.items.map((item) => <label key={item.id} className="grid items-center gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-[1fr_auto_8rem]"><span className="text-sm font-semibold">{item.resource?.item_name}</span><span className="text-xs text-[#5B6475]">Requested {item.requested_quantity}</span><input required type="number" min="0" max={item.requested_quantity} value={approved[item.id]} onChange={(e) => setApproved({ ...approved, [item.id]: e.target.value })} className={fieldClass} aria-label={`Approved quantity for ${item.resource?.item_name}`} /></label>)}</div> : <label className="block space-y-1 text-xs font-semibold">Reason for rejection<textarea required maxLength={1000} rows={4} value={rejectionReason} onChange={(e) => setRejectionReason(e.target.value)} className={fieldClass} /></label>}<div className="flex justify-end gap-2 border-t border-slate-100 pt-4"><button type="button" onClick={() => setReviewing(null)} className="rounded-lg border border-slate-200 px-4 py-2 text-sm">Cancel</button><button disabled={saving} className="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{saving ? 'Saving…' : decision === 'APPROVED' ? 'Approve request' : 'Confirm rejection'}</button></div></form></div>}
    </div>
  );
}

export default LogisticsView;
