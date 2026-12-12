import React, { useMemo, useState } from 'react';
import { StatusBadge } from '../StatusBadge';
import {
  Box,
  Edit3,
  Package,
  Plus,
  Share2,
  Truck,
} from 'lucide-react';

export function OrgResourceInventorySection({
  inventory,
  campInventories = [],
  distributions,
  shelters = [],
  onAddResource,
  onEditResource,
  onOpenDispatch,
}) {
  const [subTab, setSubTab] = useState('warehouse'); // warehouse | by_camp | movements
  const [selectedCampFilter, setSelectedCampFilter] = useState('all');

  const items = inventory?.all_items || [];
  const ledger = distributions?.recent_ledger || [];

  const filteredCampStock = useMemo(() => {
    if (selectedCampFilter === 'all') return campInventories;
    return campInventories.filter((row) => String(row.shelter_id) === String(selectedCampFilter));
  }, [campInventories, selectedCampFilter]);

  return (
    <section className="space-y-5 text-xs">
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 shadow-xs space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
              <Package className="w-5 h-5 text-indigo-600" />
              <span>Resource &amp; Inventory Management</span>
            </h2>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Unified view of warehouse supplies, stock allocated at each camp, and outbound resource movements.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {onOpenDispatch && (
              <button
                type="button"
                onClick={onOpenDispatch}
                className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 font-semibold text-blue-800 cursor-pointer"
              >
                <Truck className="w-3.5 h-3.5" />
                <span>Log Resource Dispatch</span>
              </button>
            )}
            {onAddResource && (
              <button
                type="button"
                onClick={onAddResource}
                className="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold cursor-pointer"
              >
                <Plus className="w-3.5 h-3.5" />
                <span>Add Resource</span>
              </button>
            )}
          </div>
        </div>

        {/* Consolidated Sub-tabs */}
        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={() => setSubTab('warehouse')}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg font-semibold border cursor-pointer ${
              subTab === 'warehouse'
                ? 'bg-indigo-600 text-white border-indigo-600'
                : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
            }`}
          >
            <Box className="w-3.5 h-3.5" />
            <span>Warehouse Inventory ({items.length})</span>
          </button>
          <button
            type="button"
            onClick={() => setSubTab('by_camp')}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg font-semibold border cursor-pointer ${
              subTab === 'by_camp'
                ? 'bg-teal-600 text-white border-teal-600'
                : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
            }`}
          >
            <Package className="w-3.5 h-3.5" />
            <span>Stock by Camp ({campInventories.length})</span>
          </button>
          <button
            type="button"
            onClick={() => setSubTab('movements')}
            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg font-semibold border cursor-pointer ${
              subTab === 'movements'
                ? 'bg-slate-900 text-white border-slate-900'
                : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
            }`}
          >
            <Share2 className="w-3.5 h-3.5" />
            <span>Movements &amp; Distributions ({distributions?.total_distributions ?? ledger.length})</span>
          </button>
        </div>

        {/* Tab 1: Warehouse Inventory */}
        {subTab === 'warehouse' && (
          items.length === 0 ? (
            <div className="p-8 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-[#5B6475]">
              No warehouse resource items registered yet.
            </div>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-[#D8DEE8]">
              <table className="w-full text-left">
                <thead className="bg-slate-50 text-[#5B6475] border-b border-[#D8DEE8] uppercase text-[10px]">
                  <tr>
                    <th className="px-4 py-3">Item Name</th>
                    <th className="px-4 py-3">Category</th>
                    <th className="px-4 py-3">Warehouse Location</th>
                    <th className="px-4 py-3">Available Stock</th>
                    <th className="px-4 py-3 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {items.map((item) => {
                    const qty = Number(item.quantity_available || 0);
                    const isLow = qty > 0 && qty < 100;
                    return (
                      <tr key={item.resource_id} className="hover:bg-slate-50/60">
                        <td className="px-4 py-3 font-bold text-[#172033]">{item.item_name}</td>
                        <td className="px-4 py-3 text-[#5B6475]">{item.category}</td>
                        <td className="px-4 py-3 text-[#5B6475]">{item.warehouse_location || 'Main Hub'}</td>
                        <td className="px-4 py-3">
                          <span className={`font-extrabold ${qty <= 0 ? 'text-rose-600' : isLow ? 'text-amber-600' : 'text-emerald-700'}`}>
                            {qty.toLocaleString()} {item.unit}
                          </span>
                          {qty <= 0 && <span className="ml-2 text-[10px] font-bold text-rose-600 uppercase">Out of stock</span>}
                          {isLow && <span className="ml-2 text-[10px] font-bold text-amber-600 uppercase">Low stock</span>}
                        </td>
                        <td className="px-4 py-3 text-right">
                          {onEditResource && (
                            <button
                              type="button"
                              onClick={() => onEditResource(item)}
                              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
                            >
                              <Edit3 className="w-3 h-3" /> Update Stock
                            </button>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )
        )}

        {/* Tab 2: Stock by Camp */}
        {subTab === 'by_camp' && (
          <div className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="text-[#5B6475]">Allocated stock stored inside organization camps (`camp_inventories`).</span>
              <select
                value={selectedCampFilter}
                onChange={(e) => setSelectedCampFilter(e.target.value)}
                className="h-8 px-2.5 rounded-lg border border-[#D8DEE8] bg-white font-semibold"
              >
                <option value="all">All Organization Camps</option>
                {shelters.map((s) => (
                  <option key={s.shelter_id} value={s.shelter_id}>{s.shelter_name}</option>
                ))}
              </select>
            </div>

            {filteredCampStock.length === 0 ? (
              <div className="p-8 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-[#5B6475]">
                No allocated camp stock recorded yet. Approve and fulfill a supply request to populate camp inventory.
              </div>
            ) : (
              <div className="overflow-x-auto rounded-xl border border-[#D8DEE8]">
                <table className="w-full text-left">
                  <thead className="bg-slate-50 text-[#5B6475] border-b border-[#D8DEE8] uppercase text-[10px]">
                    <tr>
                      <th className="px-4 py-3">Camp</th>
                      <th className="px-4 py-3">Item</th>
                      <th className="px-4 py-3">Category</th>
                      <th className="px-4 py-3">Camp Quantity</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-gray-100">
                    {filteredCampStock.map((row) => (
                      <tr key={row.id} className="hover:bg-slate-50/60">
                        <td className="px-4 py-3">
                          <p className="font-bold text-[#172033]">{row.shelter_name || `Camp #${row.shelter_id}`}</p>
                          <p className="text-[11px] text-[#5B6475]">{row.area}</p>
                        </td>
                        <td className="px-4 py-3 font-semibold text-[#172033]">{row.item_name}</td>
                        <td className="px-4 py-3 text-[#5B6475]">{row.category || 'General'}</td>
                        <td className="px-4 py-3 font-extrabold text-teal-700">
                          {Number(row.quantity || 0).toLocaleString()} {row.unit || 'units'}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        )}

        {/* Tab 3: Resource Movements & Distributions */}
        {subTab === 'movements' && (
          ledger.length === 0 ? (
            <div className="p-8 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-[#5B6475]">
              No resource movements or distributions logged yet.
            </div>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-[#D8DEE8]">
              <table className="w-full text-left">
                <thead className="bg-slate-50 text-[#5B6475] border-b border-[#D8DEE8] uppercase text-[10px]">
                  <tr>
                    <th className="px-4 py-3">Reference</th>
                    <th className="px-4 py-3">Resource</th>
                    <th className="px-4 py-3">Quantity</th>
                    <th className="px-4 py-3">Assigned Volunteer</th>
                    <th className="px-4 py-3">Delivery Status</th>
                    <th className="px-4 py-3">Notes</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {ledger.map((d) => (
                    <tr key={d.distribution_id} className="hover:bg-slate-50/60">
                      <td className="px-4 py-3 font-mono font-bold text-[#172033]">{d.request_id}</td>
                      <td className="px-4 py-3 font-semibold text-[#172033]">{d.resource?.item_name || `Resource #${d.resource_id}`}</td>
                      <td className="px-4 py-3 font-bold text-blue-700">{d.quantity_distributed} {d.resource?.unit || ''}</td>
                      <td className="px-4 py-3 text-[#5B6475]">{d.volunteer?.name || 'Organization Logistics'}</td>
                      <td className="px-4 py-3"><StatusBadge status={d.delivery_status} /></td>
                      <td className="px-4 py-3 text-[11px] text-[#5B6475] max-w-[220px]">{d.notes || '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )
        )}
      </div>
    </section>
  );
}
