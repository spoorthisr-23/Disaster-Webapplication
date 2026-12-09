import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import {
  CheckCircle2,
  ClipboardList,
  Eye,
  PackageCheck,
  RefreshCw,
  ShieldCheck,
  X,
  XCircle,
} from 'lucide-react';

export function OrgCampSupplyRequestsSection({ currentUser, onSupplyUpdated }) {
  const isOrgAdmin = currentUser?.role === 'organization';
  const [data, setData] = useState(null);
  const [statusFilter, setStatusFilter] = useState('');
  const [loading, setLoading] = useState(isOrgAdmin);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [busyId, setBusyId] = useState(null);

  const [detailModal, setDetailModal] = useState({ open: false, loading: false, error: null, request: null });
  const [approveModal, setApproveModal] = useState({ open: false, request: null, quantities: {} });
  const [rejectModal, setRejectModal] = useState({ open: false, request: null, reason: '' });

  const fetchSupplyRequests = useCallback(async (showSpinner = true) => {
    if (!isOrgAdmin) {
      return;
    }

    if (showSpinner) {
      setLoading(true);
    }
    setError(null);
    try {
      const qs = statusFilter ? `?status=${encodeURIComponent(statusFilter)}` : '';
      const res = await api.getOrganizationSupplyRequests(qs);
      setData(res);
    } catch (err) {
      setError(err?.message || 'Unable to load camp supply requests.');
    } finally {
      setLoading(false);
    }
  }, [isOrgAdmin, statusFilter]);

  const loadSupplyRequests = useCallback(
    () => fetchSupplyRequests(true),
    [fetchSupplyRequests]
  );

  useEffect(() => {
    if (!isOrgAdmin) return;
    let active = true;
    const qs = statusFilter ? `?status=${encodeURIComponent(statusFilter)}` : '';
    api.getOrganizationSupplyRequests(qs)
      .then((res) => {
        if (active) {
          setData(res);
          setError(null);
        }
      })
      .catch((err) => {
        if (active) {
          setError(err?.message || 'Unable to load camp supply requests.');
        }
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [isOrgAdmin, statusFilter]);

  const openDetailsModal = async (requestId) => {
    setDetailModal({ open: true, loading: true, error: null, request: null });
    try {
      const res = await api.getOrganizationSupplyRequest(requestId);
      setDetailModal({ open: true, loading: false, error: null, request: res.supply_request });
    } catch (err) {
      setDetailModal({
        open: true,
        loading: false,
        error: err?.message || 'Unable to load supply request details.',
        request: null,
      });
    }
  };

  const openApproveModal = (sr) => {
    const initialQuantities = {};
    (sr.items || []).forEach((item) => {
      initialQuantities[item.id] = String(item.approved_quantity ?? item.requested_quantity ?? 1);
    });
    setApproveModal({ open: true, request: sr, quantities: initialQuantities });
  };

  const handleConfirmApprove = async (e) => {
    e.preventDefault();
    const sr = approveModal.request;
    if (!sr) return;

    setBusyId(sr.id);
    setError(null);
    setSuccess(null);
    try {
      const items = (sr.items || []).map((item) => ({
        id: item.id,
        approved_quantity: Math.max(1, parseInt(approveModal.quantities[item.id] || item.requested_quantity, 10) || 1),
      }));
      const res = await api.approveOrganizationSupplyRequest(sr.id, { items });
      setSuccess(res.message || `Supply request #${sr.id} approved.`);
      setApproveModal({ open: false, request: null, quantities: {} });
      await loadSupplyRequests();
      if (onSupplyUpdated) onSupplyUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to approve supply request.');
    } finally {
      setBusyId(null);
    }
  };

  const handleConfirmReject = async (e) => {
    e.preventDefault();
    const sr = rejectModal.request;
    if (!sr || !rejectModal.reason.trim()) return;

    setBusyId(sr.id);
    setError(null);
    setSuccess(null);
    try {
      const res = await api.rejectOrganizationSupplyRequest(sr.id, rejectModal.reason.trim());
      setSuccess(res.message || `Supply request #${sr.id} rejected.`);
      setRejectModal({ open: false, request: null, reason: '' });
      await loadSupplyRequests();
      if (onSupplyUpdated) onSupplyUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to reject supply request.');
    } finally {
      setBusyId(null);
    }
  };

  const handleFulfill = async (sr) => {
    setBusyId(sr.id);
    setError(null);
    setSuccess(null);
    try {
      const res = await api.fulfillOrganizationSupplyRequest(sr.id);
      setSuccess(res.message || `Supply request #${sr.id} fulfilled and camp inventory updated.`);
      await loadSupplyRequests();
      if (onSupplyUpdated) onSupplyUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to fulfill supply request.');
    } finally {
      setBusyId(null);
    }
  };

  if (!isOrgAdmin) {
    return (
      <section className="bg-white rounded-2xl border border-[#D8DEE8] p-6 shadow-xs text-xs space-y-3">
        <div className="flex items-center gap-2 text-blue-700 font-bold text-sm">
          <ShieldCheck className="w-5 h-5" />
          <span>Camp Supply Requests (Organization Admin Operations)</span>
        </div>
        <p className="text-[#5B6475]">
          Operational approval and fulfillment of camp supply requests is reserved strictly for authenticated Organization Admin accounts. Main Admin retains read-only visibility inside Resource Monitoring.
        </p>
      </section>
    );
  }

  const summary = data?.summary || { total: 0, pending_review: 0, approved: 0, rejected: 0, fulfilled: 0 };
  const requests = data?.supply_requests || [];

  return (
    <section className="bg-white rounded-2xl border border-[#D8DEE8] p-6 shadow-xs space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-gray-100">
        <div>
          <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
            <ClipboardList className="w-5 h-5 text-blue-600" />
            Camp Supply Requests &amp; Fulfillment
          </h2>
          <p className="text-xs text-[#5B6475] mt-0.5">
            Review replenishment requests submitted by relief camps belonging to your organization, approve quantities, and dispatch stock directly into camp inventories.
          </p>
        </div>

        <div className="flex items-center gap-2 text-xs">
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            aria-label="Filter supply requests by status"
            className="h-9 px-3 rounded-lg border border-[#D8DEE8] bg-white text-xs font-medium text-[#172033]"
          >
            <option value="">All Statuses</option>
            <option value="PENDING_REVIEW">Pending Review</option>
            <option value="APPROVED">Approved (Ready to Fulfill)</option>
            <option value="FULFILLED">Fulfilled</option>
            <option value="REJECTED">Rejected</option>
          </select>

          <button
            type="button"
            onClick={loadSupplyRequests}
            disabled={loading}
            className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 text-[#172033] font-semibold transition cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            <span>Refresh</span>
          </button>
        </div>
      </div>

      {error && (
        <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 flex items-center justify-between gap-2">
          <span>{error}</span>
          <button type="button" onClick={() => setError(null)} className="font-bold hover:underline cursor-pointer">Dismiss</button>
        </div>
      )}

      {success && (
        <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 flex items-center justify-between gap-2">
          <span>{success}</span>
          <button type="button" onClick={() => setSuccess(null)} className="font-bold hover:underline cursor-pointer">Dismiss</button>
        </div>
      )}

      {/* Status Summary Cards */}
      <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
        <div className="p-3 rounded-xl bg-slate-50 border border-slate-200/70">
          <p className="text-[11px] text-[#5B6475] font-medium">Total Requests</p>
          <p className="text-lg font-bold text-[#172033] mt-1">{summary.total}</p>
        </div>
        <div className="p-3 rounded-xl bg-amber-50/70 border border-amber-200">
          <p className="text-[11px] text-amber-800 font-semibold">Pending Review</p>
          <p className="text-lg font-bold text-amber-900 mt-1">{summary.pending_review}</p>
        </div>
        <div className="p-3 rounded-xl bg-blue-50/70 border border-blue-200">
          <p className="text-[11px] text-blue-800 font-semibold">Approved</p>
          <p className="text-lg font-bold text-blue-900 mt-1">{summary.approved}</p>
        </div>
        <div className="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200">
          <p className="text-[11px] text-emerald-800 font-semibold">Fulfilled</p>
          <p className="text-lg font-bold text-emerald-900 mt-1">{summary.fulfilled}</p>
        </div>
        <div className="p-3 rounded-xl bg-rose-50/70 border border-rose-200">
          <p className="text-[11px] text-rose-800 font-semibold">Rejected</p>
          <p className="text-lg font-bold text-rose-900 mt-1">{summary.rejected}</p>
        </div>
      </div>

      {/* Supply Requests Table */}
      {loading && !data ? (
        <div className="py-8 text-center text-xs text-[#5B6475]">Loading camp supply requests...</div>
      ) : requests.length === 0 ? (
        <div className="text-center py-8 bg-slate-50 rounded-xl border border-dashed border-gray-200 text-xs">
          <ClipboardList className="w-8 h-8 text-blue-600 mx-auto mb-2 opacity-60" />
          <p className="font-bold text-[#172033]">No camp supply requests found</p>
          <p className="text-[#5B6475] mt-1">
            When Camp Admins under your organization submit resource replenishment requests, they will appear here for review and fulfillment.
          </p>
        </div>
      ) : (
        <div className="overflow-x-auto rounded-xl border border-[#D8DEE8]">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-[#5B6475] font-semibold border-b border-[#D8DEE8] uppercase text-[10px] tracking-wider">
              <tr>
                <th className="px-4 py-3">Request</th>
                <th className="px-4 py-3">Requesting Camp</th>
                <th className="px-4 py-3">Requested Items &amp; Quantities</th>
                <th className="px-4 py-3">Request Date</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {requests.map((sr) => {
                const isBusy = busyId === sr.id;
                const isPending = sr.status === 'PENDING_REVIEW';
                const isApproved = sr.status === 'APPROVED';

                return (
                  <tr key={sr.id} className="hover:bg-slate-50/60 align-top">
                    <td className="px-4 py-3 font-mono font-bold text-[#1D4ED8] whitespace-nowrap">
                      #{sr.id}
                    </td>
                    <td className="px-4 py-3">
                      <p className="font-bold text-[#172033]">{sr.shelter_name}</p>
                      <p className="text-[11px] text-[#5B6475]">
                        {sr.shelter_area || 'Assigned Camp'} · By {sr.requested_by}
                      </p>
                    </td>
                    <td className="px-4 py-3 space-y-1">
                      {(sr.items || []).map((item) => (
                        <div key={item.id} className="space-y-0.5">
                          <div className="font-semibold text-[#172033]">
                            {item.requested_quantity} {item.unit} × {item.item_name}
                            {item.approved_quantity !== null && (
                              <span className="ml-1.5 text-[11px] text-blue-700">
                                (Approved: {item.approved_quantity} {item.unit})
                              </span>
                            )}
                          </div>
                          <div className="text-[11px] text-[#5B6475]">
                            Urgency: <span className="uppercase font-semibold">{item.urgency}</span> · Camp stock: {item.camp_current_stock} {item.unit} · {item.reason}
                          </div>
                        </div>
                      ))}
                    </td>
                    <td className="px-4 py-3 text-[#5B6475] whitespace-nowrap">
                      {sr.created_at ? new Date(sr.created_at).toLocaleString() : '—'}
                    </td>
                    <td className="px-4 py-3 space-y-1">
                      <StatusBadge status={sr.status} label={sr.status} />
                      {sr.reviewed_by && (
                        <p className="text-[10px] text-[#5B6475]">Reviewer: {sr.reviewed_by}</p>
                      )}
                      {sr.rejection_reason && (
                        <p className="text-[10px] text-rose-700 max-w-xs">{sr.rejection_reason}</p>
                      )}
                    </td>
                    <td className="px-4 py-3 text-right whitespace-nowrap">
                      <div className="inline-flex flex-wrap items-center justify-end gap-1.5">
                        <button
                          type="button"
                          onClick={() => openDetailsModal(sr.id)}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 text-[#172033] font-semibold cursor-pointer"
                        >
                          <Eye className="w-3 h-3" />
                          <span>View</span>
                        </button>

                        {isPending && (
                          <>
                            <button
                              type="button"
                              disabled={isBusy}
                              onClick={() => openApproveModal(sr)}
                              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer disabled:opacity-60"
                            >
                              <CheckCircle2 className="w-3 h-3" />
                              <span>Approve</span>
                            </button>
                            <button
                              type="button"
                              disabled={isBusy}
                              onClick={() => setRejectModal({ open: true, request: sr, reason: '' })}
                              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-semibold cursor-pointer disabled:opacity-60"
                            >
                              <XCircle className="w-3 h-3" />
                              <span>Reject</span>
                            </button>
                          </>
                        )}

                        {isApproved && (
                          <button
                            type="button"
                            disabled={isBusy}
                            onClick={() => handleFulfill(sr)}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold cursor-pointer disabled:opacity-60"
                          >
                            <PackageCheck className="w-3 h-3" />
                            <span>{isBusy ? 'Fulfilling...' : 'Fulfill'}</span>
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

      {/* Details Modal */}
      {detailModal.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-xl w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 max-h-[90vh] overflow-y-auto text-xs">
            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
              <div>
                <h3 className="text-base font-bold text-[#172033]">
                  Supply Request #{detailModal.request?.id || '...'}
                </h3>
                <p className="text-[11px] text-[#5B6475]">Camp replenishment audit and inventory impact</p>
              </div>
              <button
                type="button"
                onClick={() => setDetailModal({ open: false, loading: false, error: null, request: null })}
                className="p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            {detailModal.loading ? (
              <p className="py-6 text-center text-[#5B6475]">Loading supply request...</p>
            ) : detailModal.error ? (
              <p className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700">{detailModal.error}</p>
            ) : detailModal.request && (
              <div className="space-y-4">
                <div className="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-100">
                  <div><strong className="block text-[#5B6475]">Requesting Camp</strong>{detailModal.request.shelter_name}</div>
                  <div><strong className="block text-[#5B6475]">Area</strong>{detailModal.request.shelter_area || '—'}</div>
                  <div><strong className="block text-[#5B6475]">Requested By</strong>{detailModal.request.requested_by}</div>
                  <div><strong className="block text-[#5B6475]">Status</strong><StatusBadge status={detailModal.request.status} label={detailModal.request.status} /></div>
                  <div><strong className="block text-[#5B6475]">Submitted</strong>{detailModal.request.created_at ? new Date(detailModal.request.created_at).toLocaleString() : '—'}</div>
                  <div><strong className="block text-[#5B6475]">Reviewed By</strong>{detailModal.request.reviewed_by || 'Pending'}</div>
                </div>

                {detailModal.request.rejection_reason && (
                  <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800">
                    <strong>Rejection Reason:</strong> {detailModal.request.rejection_reason}
                  </div>
                )}

                <div className="space-y-2">
                  <h4 className="font-bold text-[#172033]">Requested Supplies</h4>
                  {(detailModal.request.items || []).map((item) => (
                    <div key={item.id} className="p-3 rounded-xl border border-[#D8DEE8] space-y-1">
                      <div className="flex items-center justify-between font-bold text-[#172033]">
                        <span>{item.item_name}</span>
                        <span>{item.requested_quantity} {item.unit}</span>
                      </div>
                      <p className="text-[#5B6475]">{item.reason}</p>
                      <div className="flex flex-wrap gap-3 text-[11px] text-[#5B6475] pt-1">
                        <span>Urgency: <strong className="uppercase">{item.urgency}</strong></span>
                        <span>Camp Stock: <strong>{item.camp_current_stock} {item.unit}</strong></span>
                        {item.warehouse_available !== null && (
                          <span>Org Warehouse: <strong>{item.warehouse_available} {item.unit}</strong></span>
                        )}
                        {item.approved_quantity !== null && (
                          <span className="text-blue-700">Approved: <strong>{item.approved_quantity} {item.unit}</strong></span>
                        )}
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Approve Modal */}
      {approveModal.open && approveModal.request && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 text-xs">
            <h3 className="text-base font-bold text-[#172033]">
              Approve Supply Request #{approveModal.request.id}
            </h3>
            <p className="text-[#5B6475]">
              Confirm approved quantities for <strong>{approveModal.request.shelter_name}</strong> before proceeding to fulfillment.
            </p>
            <form onSubmit={handleConfirmApprove} className="space-y-3">
              {(approveModal.request.items || []).map((item) => (
                <div key={item.id} className="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                  <div className="flex justify-between font-semibold text-[#172033]">
                    <span>{item.item_name}</span>
                    <span>Requested: {item.requested_quantity} {item.unit}</span>
                  </div>
                  <label className="block text-[11px] text-[#5B6475]">Approved Quantity ({item.unit})</label>
                  <input
                    type="number"
                    min={1}
                    max={50000}
                    required
                    value={approveModal.quantities[item.id] ?? item.requested_quantity}
                    onChange={(e) => setApproveModal((prev) => ({
                      ...prev,
                      quantities: { ...prev.quantities, [item.id]: e.target.value },
                    }))}
                    className="w-full h-9 px-3 rounded-lg border border-gray-300 bg-white font-mono font-bold"
                  />
                </div>
              ))}
              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setApproveModal({ open: false, request: null, quantities: {} })}
                  className="px-3.5 py-1.5 rounded-lg border border-gray-300 text-gray-700 font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={busyId === approveModal.request.id}
                  className="px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer disabled:opacity-60"
                >
                  {busyId === approveModal.request.id ? 'Approving...' : 'Confirm Approval'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Reject Modal */}
      {rejectModal.open && rejectModal.request && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-[#D8DEE8] space-y-4 text-xs">
            <h3 className="text-base font-bold text-[#172033]">
              Reject Supply Request #{rejectModal.request.id}
            </h3>
            <p className="text-[#5B6475]">
              Provide a clear reason for <strong>{rejectModal.request.shelter_name}</strong>.
            </p>
            <form onSubmit={handleConfirmReject} className="space-y-3">
              <textarea
                required
                minLength={3}
                rows={3}
                value={rejectModal.reason}
                onChange={(e) => setRejectModal((prev) => ({ ...prev, reason: e.target.value }))}
                placeholder="Reason for rejecting this camp supply request..."
                className="w-full p-3 rounded-xl border border-gray-300 focus:outline-none focus:ring-2 focus:ring-rose-500"
              />
              <div className="flex justify-end gap-2 pt-1">
                <button
                  type="button"
                  onClick={() => setRejectModal({ open: false, request: null, reason: '' })}
                  className="px-3.5 py-1.5 rounded-lg border border-gray-300 text-gray-700 font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={busyId === rejectModal.request.id}
                  className="px-4 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold cursor-pointer disabled:opacity-60"
                >
                  {busyId === rejectModal.request.id ? 'Rejecting...' : 'Confirm Rejection'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </section>
  );
}
