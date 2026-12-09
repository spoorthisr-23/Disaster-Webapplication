import React from 'react';
import { Clock, MapPin, CheckCircle2, AlertTriangle, Sparkles, Package, Timer } from 'lucide-react';

function formatRoadEta(minutes) {
  if (minutes === null || minutes === undefined || Number.isNaN(Number(minutes))) {
    return 'Road Travel Unavailable';
  }
  const mins = Number(minutes);
  if (mins < 60) {
    return `Road Travel: ${mins} min`;
  }
  const hrs = Math.floor(mins / 60);
  const rem = Math.round(mins % 60);
  return `Road Travel: ${hrs}h ${rem}m (${mins} min)`;
}

export function NearbyVolunteerBadges({ volunteer, highlightRecommended = true }) {
  const isRoutable = volunteer.route_status === 'route_available';
  const locSource = volunteer.location_source === 'live_gps' ? 'Live GPS' : 'Camp Fallback';
  const matchedSkills = Array.isArray(volunteer.matched_skills) ? volunteer.matched_skills : [];
  const resStatus = volunteer.resource_availability_status;
  const roadMin = volunteer.road_travel_time_minutes ?? volunteer.estimated_travel_time_minutes;
  const collectionMin = volunteer.resource_collection_time_minutes ?? volunteer.estimated_collection_time_minutes;
  const totalDeliveryMin = volunteer.total_estimated_delivery_time_minutes;
  const hasCompleteDelivery = volunteer.delivery_estimate_status === 'estimate_available'
    && totalDeliveryMin !== null
    && totalDeliveryMin !== undefined;

  return (
    <div className="flex flex-wrap items-center gap-1.5">
      {highlightRecommended && volunteer.is_recommended && (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-bold">
          <Sparkles className="w-3 h-3" /> Recommended #{volunteer.recommendation_rank ?? 1}
        </span>
      )}
      {!volunteer.is_recommended && volunteer.recommendation_rank !== null && volunteer.recommendation_rank !== undefined && (
        <span className="px-2 py-0.5 rounded-full bg-slate-100 text-[#172033] text-[10px] font-bold">
          Rank #{volunteer.recommendation_rank}
        </span>
      )}

      <span className="font-bold text-[#172033]">{volunteer.volunteer_name || volunteer.name}</span>
      {volunteer.volunteer_code && (
        <span className="text-[10px] font-semibold text-[#5B6475]">({volunteer.volunteer_code})</span>
      )}

      {volunteer.skill_match ? (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-semibold">
          <CheckCircle2 className="w-3 h-3" />
          Skill Match{matchedSkills.length > 0 ? `: ${matchedSkills.join(', ')}` : ''}
        </span>
      ) : (
        <span className="px-2 py-0.5 rounded-full bg-slate-100 text-[#5B6475] text-[10px] font-medium">
          General Skills
        </span>
      )}

      <span
        className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold ${
          volunteer.location_source === 'live_gps'
            ? 'bg-emerald-50 text-emerald-700'
            : 'bg-amber-50 text-amber-800'
        }`}
      >
        <MapPin className="w-3 h-3" />
        {locSource}
      </span>

      {/* Road Travel Time (displayed separately) */}
      {isRoutable ? (
        <>
          <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-600 text-white font-bold text-[10px]">
            <Clock className="w-3 h-3" />
            {formatRoadEta(roadMin)}
          </span>
          <span className="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold text-[10px]">
            {volunteer.road_distance_km} km road
          </span>
        </>
      ) : (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-[10px]">
          <AlertTriangle className="w-3 h-3" />
          Route Unavailable
        </span>
      )}

      {/* Resource Collection Time (displayed separately) */}
      {resStatus === 'not_required' ? (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-[#5B6475] text-[10px] font-medium">
          <Package className="w-3 h-3" />
          Collection: 0 min (No Supplies)
        </span>
      ) : resStatus === 'unavailable' ? (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-semibold">
          <Package className="w-3 h-3" />
          Collection: Resources Unavailable
        </span>
      ) : volunteer.collection_route_status === 'route_unavailable' || collectionMin === null || collectionMin === undefined ? (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-semibold">
          <Package className="w-3 h-3" />
          Collection: Route Unavailable
        </span>
      ) : (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-semibold">
          <Package className="w-3 h-3" />
          Collection: {collectionMin} min
          {volunteer.collection_route_status === 'at_camp'
            ? ' (at camp)'
            : volunteer.volunteer_to_collection_camp_minutes !== null
              ? ` (+${volunteer.volunteer_to_collection_camp_minutes}m to camp)`
              : ''}
        </span>
      )}

      {/* Total Estimated Delivery Time (Road + Collection) */}
      {hasCompleteDelivery ? (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#172033] text-white text-[10px] font-bold">
          <Timer className="w-3 h-3" />
          Total Delivery: {totalDeliveryMin} min
        </span>
      ) : (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-200 text-[10px] font-semibold">
          <Timer className="w-3 h-3" />
          Total Delivery: Unavailable
        </span>
      )}
    </div>
  );
}

export default NearbyVolunteerBadges;
