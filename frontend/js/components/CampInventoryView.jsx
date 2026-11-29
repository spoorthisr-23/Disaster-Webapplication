import React, { useEffect, useState } from 'react';
import { AlertCircle, Minus, Plus, RefreshCw, Send } from 'lucide-react';
import { api } from '../api';

const fieldClass = 'w-full rounded-lg border border-[#D8DEE8] bg-white px-3 py-2 text-sm';
const newRequestItem = () => ({ resource_id: '', requested_quantity: 1, urgency: 'medium', reason: '' });

export function CampInventoryView() {
  const [inventory, setInventory] = useState({ items: [], movements: [] });
  const [resources, setResources] = useState([]);
  const [requests, setRequests] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [consuming, setConsuming] = useState(null);
  const [consumeQuantity, setConsumeQuantity] = useState(1);
  const [consumeNotes, setConsumeNotes] = useState('');
  const [requestItems, setRequestItems] = useState([newRequestItem()]);
  const [saving, setSaving] = useState(false);

  const loadData = async () => {
    setLoading(true);
    setError('');
    try {
      const [inventoryData, resourceData, requestData] = await Promise.all([
        api.getCampInventory(),
        api.getResources(),
        api.getSupplyRequests(),
      ]);
      setInventory(inventoryData);
      setResources(Array.isArray(resourceData) ? resourceData : []);
      setRequests(Array.isArray(requestData) ? requestData : []);
    } catch (loadError) {
      setError(loadError.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { loadData(); }, []);

  const consume = async (event) => {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      await api.consumeCampResource(consuming.resource_id, { quantity: Number(consumeQuantity), notes: consumeNotes });
      setConsuming(null);
      setConsumeQuantity(1);
      setConsumeNotes('');
      await loadData();
    } catch (saveError) {
      setError(saveError.message);
    } finally {
      setSaving(false);
    }
  };

  const submitRequest = async (event) => {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      await api.createSupplyRequest({
        items: requestItems.map((item) => ({
          ...item,
          resource_id: Number(item.resource_id),
          requested_quantity: Number(item.requested_quantity),
        })),
      });
      setRequestItems([newRequestItem()]);
      await loadData();
    } catch (saveError) {
      setError(saveError.message);
    } finally {
      setSaving(false);
    }
  };

  const receiveRequest = async (id) => {
    setError('');
    try {
      await api.receiveSupplyRequest(id);
      await loadData();
    } catch (actionError) {
      setError(actionError.message);
    }
  };

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div><p className="text-xs font-bold uppercase tracking-wider text-blue-700">Camp Head Portal</p><h2 className="mt-1 text-2xl font-bold text-[#172033]">Camp inventory</h2><p className="text-sm text-[#5B6475]">Record consumption and request supplies from the central warehouse.</p></div>
        <button type="button" onClick={loadData} className="rounded-lg border border-[#D8DEE8] bg-white p-2 text-[#5B6475]" title="Refresh"><RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} /></button>
      </header>
      {error && <div role="alert" className="flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />{error}</div>}

      <section className="overflow-hidden rounded-xl border border-[#D8DEE8] bg-white shadow-xs">
        <div className="border-b border-[#D8DEE8] px-5 py-4"><h3 className="font-bold text-[#172033]">Local stock balances</h3></div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-[#F7F9FC] text-xs uppercase text-[#5B6475]"><tr><th className="px-5 py-3">Supply</th><th className="px-5 py-3">Camp stock</th><th className="px-5 py-3">Warehouse stock</th><th className="px-5 py-3">Action</th></tr></thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? <tr><td colSpan="4" className="px-5 py-8 text-center text-[#5B6475]">Loading camp inventory…</td></tr> : inventory.items.length === 0 ? <tr><td colSpan="4" className="px-5 py-8 text-center text-[#5B6475]">No inventory at this camp. Submit a supply request below.</td></tr> : inventory.items.map((item) => {
                const warehouse = resources.find((resource) => Number(resource.resource_id) === Number(item.resource_id));
                return <tr key={item.id}><td className="px-5 py-4"><p className="font-semibold">{item.resource?.item_name}</p><p className="text-xs text-[#5B6475]">{item.resource?.category}</p></td><td className="px-5 py-4 font-bold">{Number(item.quantity).toLocaleString()} {item.resource?.unit || 'units'}</td><td className="px-5 py-4 text-[#5B6475]">{warehouse ? `${Number(warehouse.quantity_available).toLocaleString()} ${warehouse.unit || 'units'}` : '—'}</td><td className="px-5 py-4"><button type="button" onClick={() => { setConsuming(item); setConsumeQuantity(1); }} className="inline-flex items-center gap-1 rounded-lg border border-amber-200 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-50"><Minus className="h-3.5 w-3.5" /> Record usage</button></td></tr>;
              })}
            </tbody>
          </table>
        </div>
      </section>

      <section className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
        <div className="mb-4 flex items-center gap-2"><Send className="h-4 w-4 text-blue-700" /><div><h3 className="font-bold text-[#172033]">Request supplies</h3><p className="mt-1 text-xs text-[#5B6475]">Add multiple items to one request.</p></div></div>
        <form onSubmit={submitRequest} className="space-y-4">
          {requestItems.map((item, index) => (
            <div key={index} className="grid gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 xl:grid-cols-5">
              <label className="space-y-1 text-xs font-semibold">Item<select required value={item.resource_id} onChange={(e) => setRequestItems(requestItems.map((row, i) => i === index ? { ...row, resource_id: e.target.value } : row))} className={fieldClass}><option value="">Select item</option>{resources.map((resource) => <option key={resource.resource_id} value={resource.resource_id}>{resource.item_name}</option>)}</select></label>
              <label className="space-y-1 text-xs font-semibold">Quantity<input required type="number" min="1" value={item.requested_quantity} onChange={(e) => setRequestItems(requestItems.map((row, i) => i === index ? { ...row, requested_quantity: e.target.value } : row))} className={fieldClass} /></label>
              <label className="space-y-1 text-xs font-semibold">Urgency<select value={item.urgency} onChange={(e) => setRequestItems(requestItems.map((row, i) => i === index ? { ...row, urgency: e.target.value } : row))} className={fieldClass}><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select></label>
              <label className="space-y-1 text-xs font-semibold xl:col-span-2">Reason<input required maxLength={500} value={item.reason} onChange={(e) => setRequestItems(requestItems.map((row, i) => i === index ? { ...row, reason: e.target.value } : row))} className={fieldClass} placeholder="Explain the shortage or need" /></label>
              <div className="flex justify-end gap-2 xl:col-span-5">
                {requestItems.length > 1 && <button type="button" onClick={() => setRequestItems(requestItems.filter((_, i) => i !== index))} className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs">Remove item</button>}
                {index === requestItems.length - 1 && <button type="button" onClick={() => setRequestItems([...requestItems, newRequestItem()])} className="inline-flex items-center gap-1 rounded-lg border border-blue-200 px-3 py-1.5 text-xs font-semibold text-blue-700"><Plus className="h-3.5 w-3.5" /> Add item</button>}
              </div>
            </div>
          ))}
          <button disabled={saving || loading || resources.length === 0} className="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{saving ? 'Submitting…' : 'Submit supply request'}</button>
        </form>
      </section>

      <section className="grid gap-6 xl:grid-cols-2">
        <div className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
          <h3 className="mb-4 font-bold text-[#172033]">Supply request status</h3>
          <div className="space-y-3">
            {requests.length === 0 ? <p className="text-sm text-[#5B6475]">No supply requests submitted.</p> : requests.map((request) => <div key={request.id} className="rounded-lg border border-slate-100 p-3"><div className="flex items-center justify-between gap-2"><p className="font-semibold">Request #{request.id}</p><span className="rounded-full bg-slate-100 px-2 py-1 text-[10px] font-bold">{request.status.replace('_', ' ')}</span></div><p className="mt-2 text-xs text-[#5B6475]">{request.items.map((item) => `${item.resource?.item_name}: ${item.requested_quantity}`).join(' · ')}</p>{request.rejection_reason && <p className="mt-2 text-xs text-rose-700">Reason: {request.rejection_reason}</p>}{request.status === 'DISPATCHED' && <button type="button" onClick={() => receiveRequest(request.id)} className="mt-3 rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white">Confirm receipt</button>}</div>)}
          </div>
        </div>
        <div className="rounded-xl border border-[#D8DEE8] bg-white p-5 shadow-xs">
          <h3 className="mb-4 font-bold text-[#172033]">Recent consumption and receipts</h3>
          <div className="space-y-3">
            {inventory.movements.length === 0 ? <p className="text-sm text-[#5B6475]">No inventory movements yet.</p> : inventory.movements.slice(0, 12).map((movement) => <div key={movement.id} className="flex items-start justify-between gap-3 border-b border-slate-100 pb-2 last:border-0"><div><p className="text-sm font-medium">{movement.resource?.item_name}</p><p className="text-xs text-[#5B6475]">{movement.notes || movement.movement_type} · {new Date(movement.created_at).toLocaleString()}</p></div><span className={`shrink-0 text-xs font-bold ${movement.movement_type === 'consumed' || movement.movement_type === 'transfer_out' ? 'text-rose-700' : 'text-emerald-700'}`}>{movement.movement_type === 'consumed' || movement.movement_type === 'transfer_out' ? '−' : '+'}{movement.quantity}</span></div>)}
          </div>
        </div>
      </section>

      {consuming && <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"><form onSubmit={consume} className="w-full max-w-md space-y-4 rounded-2xl bg-white p-6 shadow-xl"><h3 className="text-lg font-bold">Record supply usage</h3><p className="text-sm text-[#5B6475]">{consuming.resource?.item_name} · {consuming.quantity} available</p><label className="block space-y-1 text-xs font-semibold">Quantity used<input required type="number" min="1" max={consuming.quantity} value={consumeQuantity} onChange={(e) => setConsumeQuantity(e.target.value)} className={fieldClass} /></label><label className="block space-y-1 text-xs font-semibold">Notes<textarea maxLength={500} value={consumeNotes} onChange={(e) => setConsumeNotes(e.target.value)} className={fieldClass} rows={3} /></label><div className="flex justify-end gap-2"><button type="button" onClick={() => setConsuming(null)} className="rounded-lg border border-slate-200 px-4 py-2 text-sm">Cancel</button><button disabled={saving} className="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{saving ? 'Saving…' : 'Record use'}</button></div></form></div>}
    </div>
  );
}

export default CampInventoryView;
