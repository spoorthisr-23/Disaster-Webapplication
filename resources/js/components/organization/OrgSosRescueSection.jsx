import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { NearbyVolunteerBadges } from '../shared/NearbyVolunteerBadges';
import { SimulationMapPanel } from '../shared/SimulationMapPanel';
import {
  AlertTriangle,
  LifeBuoy,
  MapPin,
  Navigation,
  RefreshCw,
  Users,
} from 'lucide-react';

export function OrgSosRescueSection({ onUpdated }) {
  const [subTab, setSubTab] = useState('sos_list'); // sos_list | simulation
  const [sosRequests, setSosRequests] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [statusFilter, setStatusFilter] = useState('active'); // active | all
  const [nearbyBySos, setNearbyBySos] = useState({});
  const [categoryBySos, setCategoryBySos] = useState({});
  const [assigningKey, setAssigningKey] = useState(null);

  const loadSos = useCallback(async (showSpinner = true) => {
    if (showSpinner) setLoading(true);
    setError(null);
    try {
      const res = await api.getOrganizationSosRequests();
      setSosRequests(Array.isArray(res?.sos_requests) ? res.sos_requests : []);
    } catch (err) {
      setError(err?.message || 'Unable to load organization SOS requests.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    let active = true;
    api.getOrganizationSosRequests()
      .then((res) => {
        if (!active) return;
        setSosRequests(Array.isArray(res?.sos_requests) ? res.sos_requests : []);
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Unable to load organization SOS requests.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const visibleSos = sosRequests.filter((sos) => {
    if (statusFilter === 'all') return true;
    return !['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'].includes(String(sos.status || '').toLowerCase());
  });

  const handleFindNearby = async (sosId) => {
    setError(null);
    setNearbyBySos((prev) => ({ ...prev, [sosId]: { open: true, loading: true, error: null } }));
    try {
      const res = await api.getOrganizationNearbyVolunteers(sosId, '?radius_km=50&freshness_minutes=60');
      setNearbyBySos((prev) => ({ ...prev, [sosId]: { open: true, loading: false, error: null, data: res } }));
    } catch (err) {
      setNearbyBySos((prev) => ({
        ...prev,
        [sosId]: { open: true, loading: false, error: err?.message || 'Unable to identify nearby volunteers.' },
      }));
    }
  };

  const handleAssign = async (sos, volunteerId) => {
    const cat = categoryBySos[sos.id] ?? (sos.assistance_fulfillment?.remaining_to_assign?.[0] || '');
    setAssigningKey(`${sos.id}-${volunteerId}`);
    setError(null);
    setSuccess(null);
    try {
      const payload = {
        volunteer_id: volunteerId,
        notes: `Organization Rescue Coordination dispatch${cat ? ` (${cat})` : ''}`,
      };
      if (cat) payload.assistance_category = cat;
      const res = await api.assignOrganizationSosVolunteer(sos.id, payload);
      setSuccess(res.message || 'Volunteer dispatched to SOS request.');
      await loadSos(false);
      await handleFindNearby(sos.id);
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to dispatch volunteer.');
    } finally {
      setAssigningKey(null);
    }
  };

  return (
    <section className="space-y-5 text-xs">
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 shadow-xs space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-[#172033] flex items-center gap-2">
              <LifeBuoy className="w-5 h-5 text-rose-600" />
              <span>SOS &amp; Rescue Coordination</span>
            </h2>
            <p className="text-xs text-[#5B6475] mt-0.5">
              Coordinate active SOS requests, road distance &amp; travel time (OSRM), multi-volunteer assistance categories, and corridor simulation.
            </p>
          </div>
          {subTab === 'sos_list' && (
            <button
              type="button"
              onClick={() => loadSos(true)}
              disabled={loading}
              className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
              <span>Refresh SOS</span>
            </button>
          )}
        </div>

        {/* Sub-tabs */}
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setSubTab('sos_list')}
              className={`px-3 py-1.5 rounded-lg font-semibold border cursor-pointer ${
                subTab === 'sos_list'
                  ? 'bg-rose-600 text-white border-rose-600'
                  : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
              }`}
            >
              Active SOS Dispatch ({sosRequests.length})
            </button>
            <button
              type="button"
              onClick={() => setSubTab('simulation')}
              className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg font-semibold border cursor-pointer ${
                subTab === 'simulation'
                  ? 'bg-amber-600 text-white border-amber-600'
                  : 'bg-slate-50 text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
              }`}
            >
              <AlertTriangle className="w-3.5 h-3.5" />
              <span>Bengaluru Corridor Simulation</span>
            </button>
          </div>

          {subTab === 'sos_list' && (
            <div className="flex items-center gap-1.5">
              <button
                type="button"
                onClick={() => setStatusFilter('active')}
                className={`px-2.5 py-1 rounded-lg font-semibold border cursor-pointer ${
                  statusFilter === 'active'
                    ? 'bg-slate-900 text-white border-slate-900'
                    : 'bg-white text-[#5B6475] border-[#D8DEE8]'
                }`}
              >
                Active Only
              </button>
              <button
                type="button"
                onClick={() => setStatusFilter('all')}
                className={`px-2.5 py-1 rounded-lg font-semibold border cursor-pointer ${
                  statusFilter === 'all'
                    ? 'bg-slate-900 text-white border-slate-900'
                    : 'bg-white text-[#5B6475] border-[#D8DEE8]'
                }`}
              >
                All History
              </button>
            </div>
          )}
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 flex items-center justify-between gap-2">
            <span>{error}</span>
            <button type="button" onClick={() => setError(null)} className="font-bold cursor-pointer">Dismiss</button>
          </div>
        )}
        {success && (
          <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center justify-between gap-2">
            <span>{success}</span>
            <button type="button" onClick={() => setSuccess(null)} className="font-bold cursor-pointer">Dismiss</button>
          </div>
        )}

        {subTab === 'simulation' ? (
          <SimulationMapPanel role="organization" />
        ) : loading && sosRequests.length === 0 ? (
          <p className="py-8 text-center text-[#5B6475]">Loading SOS queue...</p>
        ) : visibleSos.length === 0 ? (
          <div className="p-8 rounded-xl bg-slate-50 border border-dashed border-gray-200 text-center text-[#5B6475]">
            No SOS emergency requests found for this filter.
          </div>
        ) : (
          <div className="space-y-3">
            {visibleSos.map((sos) => {
              const reqCats = sos.assistance_fulfillment?.required_categories || [];
              const remainingCats = sos.assistance_fulfillment?.remaining_to_assign || [];
              const activeTeam = sos.assigned_volunteers || [];
              const nearbyState = nearbyBySos[sos.id];

              return (
                <div key={sos.id} className="p-4 rounded-xl border border-[#D8DEE8] space-y-2.5">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="font-extrabold text-[#172033]">
                        {sos.tracking_code}
                        {sos.simulation_code ? ` (${sos.simulation_code})` : ''}
                      </span>
                      <StatusBadge status={sos.priority} />
                      <StatusBadge status={sos.status} />
                      {sos.camp_name && (
                        <span className="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold text-[10px]">
                          {sos.camp_name}
                        </span>
                      )}
                    </div>
                    <button
                      type="button"
                      onClick={() => handleFindNearby(sos.id)}
                      className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold cursor-pointer"
                    >
                      <Navigation className="w-3.5 h-3.5" /> Find Nearby Volunteers &amp; ETA
                    </button>
                  </div>

                  <div className="flex flex-wrap items-center gap-4 text-[11px] text-[#5B6475]">
                    <span><strong>Emergency:</strong> {sos.emergency_type}</span>
                    <span className="inline-flex items-center gap-1">
                      <MapPin className="w-3 h-3 text-rose-500" />
                      {sos.location_name || 'Location pending'}
                      {sos.latitude !== null && sos.longitude !== null
                        ? ` (${Number(sos.latitude).toFixed(4)}, ${Number(sos.longitude).toFixed(4)})`
                        : ''}
                    </span>
                    <span><strong>Affected:</strong> {sos.people_affected}</span>
                    <span><strong>Needs:</strong> {reqCats.join(', ') || 'General'}</span>
                  </div>

                  {activeTeam.length > 0 && (
                    <div className="flex flex-wrap gap-2 pt-1">
                      {activeTeam.map((tm) => (
                        <span key={tm.assignment_id} className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-blue-50 border border-blue-200 text-[11px] text-blue-900 font-semibold">
                          <Users className="w-3 h-3" />
                          {tm.volunteer_code} · {tm.name}
                          {tm.assistance_category ? ` [${tm.assistance_category}]` : ''}
                          <StatusBadge status={tm.status} />
                        </span>
                      ))}
                    </div>
                  )}

                  {nearbyState?.open && (
                    <div className="mt-2 p-3 rounded-xl bg-slate-50 border border-[#D8DEE8] space-y-2.5">
                      {reqCats.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2 text-[11px]">
                          <span className="font-bold text-[#172033]">Assign For Category:</span>
                          <select
                            value={categoryBySos[sos.id] ?? (remainingCats[0] || '')}
                            onChange={(e) => setCategoryBySos((prev) => ({ ...prev, [sos.id]: e.target.value }))}
                            className="h-7 px-2 rounded-lg border border-[#D8DEE8] bg-white font-semibold"
                          >
                            <option value="">General SOS</option>
                            {reqCats.map((cat) => (
                              <option key={cat} value={cat}>{cat}</option>
                            ))}
                          </select>
                        </div>
                      )}

                      {nearbyState.loading ? (
                        <p className="text-[#5B6475]">Calculating road distances (OSRM) and resource collection times...</p>
                      ) : nearbyState.error ? (
                        <p className="text-rose-700 font-semibold">{nearbyState.error}</p>
                      ) : (nearbyState.data?.volunteers || []).length === 0 ? (
                        <p className="text-[#5B6475]">No eligible volunteers available inside search radius.</p>
                      ) : (
                        <div className="space-y-1.5">
                          {nearbyState.data.volunteers.map((v) => (
                            <div key={v.volunteer_id} className="bg-white rounded-lg border border-[#D8DEE8] p-2.5 flex flex-wrap items-center justify-between gap-2">
                              <div className="space-y-1">
                                <NearbyVolunteerBadges volunteer={v} />
                                <p className="text-[11px] text-[#5B6475]">
                                  GPS: {v.location_source} · Provider: {v.routing_provider} · Skills: {v.skills}
                                </p>
                              </div>
                              <button
                                type="button"
                                disabled={assigningKey === `${sos.id}-${v.volunteer_id}`}
                                onClick={() => handleAssign(sos, v.volunteer_id)}
                                className="px-3 py-1.5 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                              >
                                {assigningKey === `${sos.id}-${v.volunteer_id}` ? 'Assigning...' : 'Assign to SOS'}
                              </button>
                            </div>
                          ))}
                        </div>
                      )}
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        )}
      </div>
    </section>
  );
}
