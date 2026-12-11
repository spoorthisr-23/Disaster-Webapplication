import React from 'react';
import { UserCheck, Phone, Mail, MapPin, Award, History, X } from 'lucide-react';
import { StatusBadge } from '../StatusBadge';

export function CampVolunteerDetailPanel({
  detailState,
  rankedVolunteer = null,
  onClose,
}) {
  if (!detailState?.open) {
    return null;
  }

  const v = detailState.data?.volunteer;
  const recentAssignments = Array.isArray(v?.recent_assignments) ? v.recent_assignments : [];

  return (
    <div className="p-3.5 rounded-xl bg-white border border-blue-200 shadow-sm space-y-3 text-xs">
      <div className="flex items-start justify-between gap-2">
        <div className="flex items-center gap-2">
          <UserCheck className="w-4 h-4 text-blue-600 shrink-0" />
          <div>
            <h4 className="font-bold text-[#172033]">
              {v?.name || rankedVolunteer?.volunteer_name || 'Volunteer Details'}
              {' '}
              <span className="text-[11px] font-semibold text-[#5B6475]">
                ({v?.volunteer_code || rankedVolunteer?.volunteer_code || '—'})
              </span>
            </h4>
            <p className="text-[11px] text-[#5B6475]">
              {v?.registered_camp?.shelter_name || rankedVolunteer?.camp_name || 'Assigned Relief Camp'}
              {v?.organization?.name ? ` · ${v.organization.name}` : ''}
            </p>
          </div>
        </div>
        <button
          type="button"
          onClick={onClose}
          className="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-[#D8DEE8] text-[11px] font-semibold text-[#5B6475] hover:bg-slate-50 cursor-pointer"
        >
          <X className="w-3 h-3" /> Close
        </button>
      </div>

      {detailState.loading ? (
        <p className="text-[11px] text-[#5B6475]">Loading volunteer profile and assignment history...</p>
      ) : detailState.error ? (
        <p className="text-[11px] text-rose-700 font-medium">{detailState.error}</p>
      ) : v ? (
        <div className="space-y-3">
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-[11px]">
            <div>
              <span className="font-semibold text-[#172033] block">Contact</span>
              <span className="inline-flex items-center gap-1 text-[#5B6475]"><Phone className="w-3 h-3" /> {v.phone || '—'}</span>
              {v.email && <span className="flex items-center gap-1 text-[#5B6475]"><Mail className="w-3 h-3" /> {v.email}</span>}
            </div>
            <div>
              <span className="font-semibold text-[#172033] block">Skills &amp; Experience</span>
              <span className="inline-flex items-center gap-1 text-[#5B6475]"><Award className="w-3 h-3" /> {v.skills || 'General Relief'}</span>
              <span className="block text-[#5B6475]">{v.experience_years || 0} yrs experience · {v.assigned_area || 'Camp Zone'}</span>
            </div>
            <div>
              <span className="font-semibold text-[#172033] block">Availability &amp; Shift</span>
              <div className="mt-0.5 flex flex-wrap gap-1">
                <StatusBadge status={v.is_available ? 'available' : 'assigned'} label={v.assignment_status || 'available'} />
                {v.active_attendance && <StatusBadge status="in_progress" label={v.active_attendance.status_label} />}
              </div>
            </div>
            <div>
              <span className="font-semibold text-[#172033] block">Latest GPS</span>
              <span className="inline-flex items-center gap-1 text-[#5B6475]">
                <MapPin className="w-3 h-3" />
                {v.current_latitude !== null && v.current_longitude !== null
                  ? `${Number(v.current_latitude).toFixed(4)}, ${Number(v.current_longitude).toFixed(4)}`
                  : 'No live GPS (uses camp fallback)'}
              </span>
              {v.location_shared_at && (
                <span className="block text-[10px] text-[#5B6475]">Shared {new Date(v.location_shared_at).toLocaleString()}</span>
              )}
            </div>
          </div>

          {rankedVolunteer && (
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 p-2.5 rounded-xl bg-blue-50/70 border border-blue-100 text-[11px]">
              <div>
                <span className="font-semibold text-[#172033] block">Road Travel Time</span>
                <span className="font-bold text-blue-800">
                  {rankedVolunteer.road_travel_time_minutes !== null && rankedVolunteer.road_travel_time_minutes !== undefined
                    ? `${rankedVolunteer.road_travel_time_minutes} min (${rankedVolunteer.road_distance_km} km)`
                    : 'Unavailable'}
                </span>
              </div>
              <div>
                <span className="font-semibold text-[#172033] block">Resource Collection Time</span>
                <span className="font-bold text-indigo-800">
                  {rankedVolunteer.resource_collection_time_minutes !== null && rankedVolunteer.resource_collection_time_minutes !== undefined
                    ? `${rankedVolunteer.resource_collection_time_minutes} min (${rankedVolunteer.collection_route_status})`
                    : 'Unavailable'}
                </span>
              </div>
              <div>
                <span className="font-semibold text-[#172033] block">Total Estimated Delivery Time</span>
                <span className="font-bold text-[#172033]">
                  {rankedVolunteer.total_estimated_delivery_time_minutes !== null && rankedVolunteer.total_estimated_delivery_time_minutes !== undefined
                    ? `${rankedVolunteer.total_estimated_delivery_time_minutes} min (Rank #${rankedVolunteer.recommendation_rank ?? '—'})`
                    : 'Estimate Unavailable'}
                </span>
              </div>
            </div>
          )}

          <div className="space-y-1.5">
            <div className="flex items-center gap-1.5 font-semibold text-[#172033] text-[11px]">
              <History className="w-3.5 h-3.5 text-slate-600" />
              <span>Recent Assignment History ({recentAssignments.length})</span>
            </div>
            {recentAssignments.length === 0 ? (
              <p className="text-[11px] text-[#5B6475]">No prior emergency or camp assignments recorded.</p>
            ) : (
              <div className="divide-y divide-slate-100 border border-slate-100 rounded-lg bg-slate-50/60">
                {recentAssignments.slice(0, 5).map((a) => (
                  <div key={a.id} className="px-2.5 py-1.5 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <div>
                      <span className="font-bold text-[#172033]">{a.tracking_code || `Camp Task #${a.id}`}</span>
                      {a.location_name && <span className="text-[#5B6475]"> · {a.location_name}</span>}
                      {a.notes && <span className="block text-[10px] text-[#5B6475]">{a.notes}</span>}
                    </div>
                    <div className="flex items-center gap-2">
                      <StatusBadge status={a.status} />
                      <span className="text-[10px] text-[#5B6475]">
                        {a.assigned_at ? new Date(a.assigned_at).toLocaleString() : '—'}
                      </span>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
      ) : null}
    </div>
  );
}

export default CampVolunteerDetailPanel;
