import React from 'react';
import { Package, AlertTriangle, CheckCircle2 } from 'lucide-react';

export function ResourceCollectionSummary({ collection }) {
  if (!collection || !collection.has_requested_resources) {
    return null;
  }

  const status = collection.status || 'unavailable';
  const camp = collection.collection_camp;
  const items = Array.isArray(collection.requested_resources) ? collection.requested_resources : [];

  const tone =
    status === 'available'
      ? 'bg-emerald-50/70 border-emerald-200 text-emerald-950'
      : status === 'insufficient'
        ? 'bg-amber-50/80 border-amber-200 text-amber-950'
        : 'bg-rose-50/80 border-rose-200 text-rose-950';

  const statusLabel =
    status === 'available'
      ? 'Inventory Ready'
      : status === 'insufficient'
        ? 'Partial Inventory (Shortage)'
        : 'Resources Unavailable';

  return (
    <div className={`p-3 rounded-xl border text-[11px] space-y-2 ${tone}`}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-1.5 font-bold">
          {status === 'available' ? (
            <CheckCircle2 className="w-3.5 h-3.5 text-emerald-700" />
          ) : (
            <AlertTriangle className="w-3.5 h-3.5 text-amber-700" />
          )}
          <span>Resource Collection Plan · {statusLabel}</span>
        </div>
        {camp ? (
          <span className="font-semibold">
            Collection Camp: {camp.shelter_name}
            {camp.is_sos_assigned_camp === false ? ' (Org Fallback Camp)' : ''}
            {collection.collection_handling_minutes !== null && collection.collection_handling_minutes !== undefined
              ? ` · Prep & Load: ${collection.collection_handling_minutes} min`
              : ''}
            {collection.camp_to_sos_travel_minutes !== null && collection.camp_to_sos_travel_minutes !== undefined
              ? ` · Camp→SOS: ${collection.camp_to_sos_travel_minutes} min`
              : ''}
          </span>
        ) : (
          <span className="font-semibold text-rose-800">
            No authorized camp inventory holds matching stock
          </span>
        )}
      </div>

      {items.length > 0 && (
        <div className="flex flex-wrap gap-1.5">
          {items.map((item) => {
            const pillTone =
              item.status === 'available'
                ? 'bg-white border-emerald-200 text-emerald-900'
                : item.status === 'insufficient'
                  ? 'bg-white border-amber-300 text-amber-900'
                  : 'bg-white border-rose-200 text-rose-900';

            return (
              <span
                key={item.resource}
                className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border font-medium ${pillTone}`}
              >
                <Package className="w-3 h-3 opacity-70" />
                <span className="capitalize font-semibold">{item.resource}:</span>
                <span>
                  {item.available_quantity}/{item.requested_quantity}
                  {item.unit ? ` ${item.unit}` : ''}
                </span>
                {item.shortage_quantity > 0 && (
                  <span className="font-bold text-rose-700">
                    (-{item.shortage_quantity} short)
                  </span>
                )}
              </span>
            );
          })}
        </div>
      )}
    </div>
  );
}

export default ResourceCollectionSummary;
