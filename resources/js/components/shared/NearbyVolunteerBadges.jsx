import React from 'react';
import { Clock, MapPin, CheckCircle2, AlertTriangle, Sparkles } from 'lucide-react';

function formatRoadEta(minutes) {
  if (minutes === null || minutes === undefined || Number.isNaN(Number(minutes))) {
    return 'Route Unavailable';
  }
  const mins = Number(minutes);
  if (mins < 60) {
    return `${mins} min ETA`;
  }
  const hrs = Math.floor(mins / 60);
  const rem = Math.round(mins % 60);
  return `${hrs}h ${rem}m ETA (${mins} min)`;
}

export function NearbyVolunteerBadges({ volunteer, highlightRecommended = true }) {
  const isRoutable = volunteer.route_status === 'route_available';
  const locSource = volunteer.location_source === 'live_gps' ? 'Live GPS' : 'Camp Fallback';
  const matchedSkills = Array.isArray(volunteer.matched_skills) ? volunteer.matched_skills : [];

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

      {isRoutable ? (
        <>
          <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-600 text-white font-bold text-[10px]">
            <Clock className="w-3 h-3" />
            {formatRoadEta(volunteer.estimated_travel_time_minutes)}
          </span>
          <span className="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold text-[10px]">
            {volunteer.road_distance_km} km road
          </span>
          <span className="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold text-[10px]">
            Route Available ({String(volunteer.routing_provider || 'osrm').toUpperCase()})
          </span>
        </>
      ) : (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-[10px]">
          <AlertTriangle className="w-3 h-3" />
          Route Unavailable
        </span>
      )}
    </div>
  );
}

export default NearbyVolunteerBadges;
