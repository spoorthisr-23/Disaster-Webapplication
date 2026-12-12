import React, { useCallback, useEffect, useMemo, useState } from 'react';
import L from 'leaflet';
import { MapContainer, Marker, Popup, TileLayer, useMap } from 'react-leaflet';
import {
  AlertTriangle,
  CheckCircle2,
  HeartHandshake,
  Info,
  MapPin,
  Navigation,
  RefreshCw,
  ShieldAlert,
  Tent,
  Users,
  XCircle,
} from 'lucide-react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminBanner, AdminEmptyState, AdminLoadingState } from '../admin/AdminUi';
import { NearbyVolunteerBadges } from './NearbyVolunteerBadges';

const CORRIDOR_CENTER = [12.976, 77.728];

function createSimIcon(kind, code) {
  const styles = {
    camp: { bg: '#047857', border: '#ecfdf5', symbol: '⛺' },
    sos: { bg: '#dc2626', border: '#fef2f2', symbol: '⚠' },
    volunteer: { bg: '#1d4ed8', border: '#eff6ff', symbol: '♥' },
  };
  const cfg = styles[kind] || styles.camp;
  return L.divIcon({
    className: 'sim-corridor-marker',
    html: `<div style="display:inline-flex;align-items:center;gap:4px;background:${cfg.bg};color:#fff;border:2px solid ${cfg.border};border-radius:9999px;padding:3px 8px;font-size:10px;font-weight:800;white-space:nowrap;box-shadow:0 2px 8px rgba(15,23,42,.28);"><span>${cfg.symbol}</span><span>${code}</span></div>`,
    iconSize: [86, 26],
    iconAnchor: [43, 13],
  });
}

function FocusCorridor({ points, focusTarget }) {
  const map = useMap();
  useEffect(() => {
    if (focusTarget && focusTarget[0] !== null && focusTarget[1] !== null) {
      map.setView(focusTarget, 14, { animate: true });
      return;
    }
    if (!points || points.length === 0) return;
    if (points.length === 1) {
      map.setView(points[0], 13, { animate: true });
      return;
    }
    map.fitBounds(points, { padding: [40, 40], maxZoom: 13 });
  }, [map, points, focusTarget]);
  return null;
}

export function SimulationMapPanel({ role = 'admin' }) {
  const [simData, setSimData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [selectedMarker, setSelectedMarker] = useState(null);
  const [activeDirectory, setActiveDirectory] = useState('all'); // all | camp | sos | volunteer | vol010
  const [focusTarget, setFocusTarget] = useState(null);
  const [nearbyBySos, setNearbyBySos] = useState({});
  const [categoryBySos, setCategoryBySos] = useState({});
  const [assigningKey, setAssigningKey] = useState(null);

  const fetchSimulation = useCallback(async () => {
    if (role === 'camp_admin') return api.campAdminBengaluruSimulation();
    if (role === 'organization') return api.getOrganizationSimulation();
    return api.adminBengaluruSimulation();
  }, [role]);

  const load = useCallback(async (silent = false) => {
    if (!silent) setLoading(true);
    setError(null);
    try {
      const res = await fetchSimulation();
      setSimData(res);
    } catch (err) {
      setError(err.message || 'Failed to load Bengaluru Eastern Corridor simulation.');
    } finally {
      setLoading(false);
    }
  }, [fetchSimulation]);

  useEffect(() => {
    void load(false);
  }, [load]);

  const boundsPoints = useMemo(() => {
    const pts = [];
    (simData?.camps || []).forEach((c) => {
      if (c.latitude !== null && c.longitude !== null) pts.push([c.latitude, c.longitude]);
    });
    (simData?.sos_requests || []).forEach((s) => {
      if (s.latitude !== null && s.longitude !== null) pts.push([s.latitude, s.longitude]);
    });
    (simData?.volunteers || []).forEach((v) => {
      if (v.latitude !== null && v.longitude !== null) pts.push([v.latitude, v.longitude]);
    });
    return pts;
  }, [simData]);

  const handleFindNearby = async (sosId) => {
    setError(null);
    setNearbyBySos((prev) => ({ ...prev, [sosId]: { open: true, loading: true, error: null } }));
    try {
      let res;
      if (role === 'camp_admin') {
        res = await api.campAdminNearbyVolunteers(sosId, '?radius_km=50&freshness_minutes=60');
      } else if (role === 'organization') {
        res = await api.getOrganizationNearbyVolunteers(sosId, '?radius_km=50&freshness_minutes=60');
      } else {
        res = await api.adminNearbyVolunteers(sosId, '?radius_km=50&freshness_minutes=60');
      }
      setNearbyBySos((prev) => ({ ...prev, [sosId]: { open: true, loading: false, error: null, data: res } }));
    } catch (err) {
      setNearbyBySos((prev) => ({
        ...prev,
        [sosId]: { open: true, loading: false, error: err.message || 'Unable to compute nearby volunteers.' },
      }));
    }
  };

  const selectItem = (kind, data) => {
    setSelectedMarker({ kind, data });
    if (data?.latitude !== null && data?.longitude !== null && data?.latitude !== undefined && data?.longitude !== undefined) {
      setFocusTarget([data.latitude, data.longitude]);
    }
  };

  const handleSelectSummaryCard = (tab) => {
    setActiveDirectory((prev) => (prev === tab ? 'all' : tab));
    setFocusTarget(null);
    if (tab === 'camp' && (simData?.camps || []).length > 0) {
      selectItem('camp', simData.camps[0]);
    } else if (tab === 'sos' && (simData?.sos_requests || []).length > 0) {
      selectItem('sos', simData.sos_requests[0]);
    } else if (tab === 'volunteer' && (simData?.volunteers || []).length > 0) {
      selectItem('volunteer', simData.volunteers[0]);
    } else if (tab === 'vol010') {
      setSelectedMarker(null);
    }
  };

  const handleDispatch = async (sos, volunteerId) => {
    const cat = categoryBySos[sos.id] ?? (sos.assistance_fulfillment?.remaining_to_assign?.[0] || '');
    setAssigningKey(`${sos.id}-${volunteerId}`);
    setError(null);
    setSuccess(null);
    try {
      const payload = {
        volunteer_id: volunteerId,
        notes: `Bengaluru Corridor Simulation dispatch${cat ? ` (${cat})` : ''}`,
      };
      if (cat) payload.assistance_category = cat;

      let res;
      if (role === 'camp_admin') {
        res = await api.campAdminAssignVolunteer(sos.id, payload);
      } else if (role === 'organization') {
        res = await api.assignOrganizationSosVolunteer(sos.id, payload);
      } else {
        res = await api.adminAssignRescueVolunteer({
          emergency_request_id: sos.id,
          volunteer_id: volunteerId,
          assistance_category: cat || undefined,
          notes: payload.notes,
        });
      }
      setSuccess(res.message || 'Volunteer dispatched cleanly.');
      await load(true);
      await handleFindNearby(sos.id);
    } catch (err) {
      setError(err.message || 'Unable to dispatch volunteer.');
    } finally {
      setAssigningKey(null);
    }
  };

  if (loading) return <AdminLoadingState label="Loading Eastern Bengaluru Corridor simulation..." />;

  const summary = simData?.summary || {};
  const camps = simData?.camps || [];
  const sosList = simData?.sos_requests || [];
  const volunteers = simData?.volunteers || [];
  const checks = simData?.scenario_checks || [];
  const vol010 = simData?.vol010_investigation;

  return (
    <div className="space-y-5 text-xs">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Bengaluru Eastern Corridor Disaster Relief Simulation</h2>
          <p className="text-xs text-[#5B6475]">
            Whitefield · Kadugodi · Hoodi · KR Puram · Brookefield · Marathahalli · Varthur · Mahadevapura
          </p>
        </div>
        <button
          type="button"
          onClick={() => load(false)}
          className="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
        >
          <RefreshCw className="w-3.5 h-3.5" /> Refresh Simulation
        </button>
      </div>

      {/* Explicit Demonstration Disclaimer Banner */}
      <div className="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 flex items-start gap-2.5 text-amber-950">
        <Info className="w-4 h-4 text-amber-700 shrink-0 mt-0.5" />
        <div>
          <p className="font-bold">Demonstration Data — Proposed Simulation Coordinates Only</p>
          <p className="text-[11px] text-amber-900">
            {simData?.notice || 'All CAMP-01..03, SOS-001..005, and VOL-001..009 records are simulation fixtures for testing dispatch, road routing, and multi-volunteer coordination—not verified real operational facilities.'}
          </p>
        </div>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      {/* Interactive Summary Counters */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <button
          type="button"
          onClick={() => handleSelectSummaryCard('camp')}
          className={`text-left bg-white rounded-2xl border p-4 transition cursor-pointer ${
            activeDirectory === 'camp' ? 'border-emerald-500 ring-2 ring-emerald-200' : 'border-[#D8DEE8] hover:border-emerald-300'
          }`}
        >
          <p className="text-[#5B6475]">Operational Sim Camps</p>
          <p className="text-xl font-extrabold text-emerald-700 mt-1">{summary.camps_count ?? 0}</p>
          <p className="text-[11px] text-[#5B6475]">{summary.total_available_capacity ?? 0} / {summary.total_capacity ?? 0} available capacity</p>
        </button>
        <button
          type="button"
          onClick={() => handleSelectSummaryCard('sos')}
          className={`text-left bg-white rounded-2xl border p-4 transition cursor-pointer ${
            activeDirectory === 'sos' ? 'border-rose-500 ring-2 ring-rose-200' : 'border-[#D8DEE8] hover:border-rose-300'
          }`}
        >
          <p className="text-[#5B6475]">Simulation SOS Requests</p>
          <p className="text-xl font-extrabold text-rose-600 mt-1">{summary.sos_count ?? 0}</p>
          <p className="text-[11px] text-[#5B6475]">Includes multi-need SOS-001</p>
        </button>
        <button
          type="button"
          onClick={() => handleSelectSummaryCard('volunteer')}
          className={`text-left bg-white rounded-2xl border p-4 transition cursor-pointer ${
            activeDirectory === 'volunteer' ? 'border-blue-500 ring-2 ring-blue-200' : 'border-[#D8DEE8] hover:border-blue-300'
          }`}
        >
          <p className="text-[#5B6475]">Simulation Volunteers</p>
          <p className="text-xl font-extrabold text-blue-700 mt-1">{summary.volunteers_count ?? 0}</p>
          <p className="text-[11px] text-[#5B6475]">VOL-001..VOL-009 (live corridor GPS)</p>
        </button>
        <button
          type="button"
          onClick={() => handleSelectSummaryCard('vol010')}
          className={`text-left bg-white rounded-2xl border p-4 transition cursor-pointer ${
            activeDirectory === 'vol010' ? 'border-amber-500 ring-2 ring-amber-200' : 'border-[#D8DEE8] hover:border-amber-300'
          }`}
        >
          <p className="text-[#5B6475]">VOL-010 Verification</p>
          <p className={`text-sm font-extrabold mt-1 ${vol010?.exists ? 'text-emerald-700' : 'text-amber-700'}`}>
            {vol010?.exists ? 'Exists' : 'Not Created (Verified Missing)'}
          </p>
          <p className="text-[11px] text-[#5B6475]">Click to inspect audit &amp; alternative</p>
        </button>
      </div>

      {/* Map + Selected Marker Card */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div className="lg:col-span-2 bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden min-h-[430px]">
          <div className="px-4 py-2.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50">
            <span className="font-bold text-[#172033]">Eastern Bengaluru Corridor Interactive Map</span>
            <div className="flex flex-wrap items-center gap-2 text-[11px]">
              <button
                type="button"
                onClick={() => { setActiveDirectory('all'); setFocusTarget(null); }}
                className={`px-2 py-0.5 rounded-full font-semibold cursor-pointer ${activeDirectory === 'all' ? 'bg-slate-800 text-white' : 'bg-white border border-slate-200 text-slate-700'}`}
              >
                All
              </button>
              <button
                type="button"
                onClick={() => handleSelectSummaryCard('camp')}
                className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold cursor-pointer ${activeDirectory === 'camp' ? 'bg-emerald-700 text-white' : 'text-emerald-700 hover:bg-emerald-50'}`}
              >
                <Tent className="w-3.5 h-3.5" /> Camps ({camps.length})
              </button>
              <button
                type="button"
                onClick={() => handleSelectSummaryCard('sos')}
                className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold cursor-pointer ${activeDirectory === 'sos' ? 'bg-rose-700 text-white' : 'text-rose-700 hover:bg-rose-50'}`}
              >
                <AlertTriangle className="w-3.5 h-3.5" /> SOS ({sosList.length})
              </button>
              <button
                type="button"
                onClick={() => handleSelectSummaryCard('volunteer')}
                className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold cursor-pointer ${activeDirectory === 'volunteer' ? 'bg-blue-700 text-white' : 'text-blue-700 hover:bg-blue-50'}`}
              >
                <HeartHandshake className="w-3.5 h-3.5" /> Volunteers ({volunteers.length})
              </button>
            </div>
          </div>
          <MapContainer center={CORRIDOR_CENTER} zoom={12} className="w-full h-[410px] z-0">
            <TileLayer
              attribution="&copy; OpenStreetMap contributors"
              url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
            />
            <FocusCorridor points={boundsPoints} focusTarget={focusTarget} />

            {(activeDirectory === 'all' || activeDirectory === 'camp') && camps.filter((c) => c.latitude !== null && c.longitude !== null).map((c) => (
              <Marker
                key={`sim-camp-${c.shelter_id}`}
                position={[c.latitude, c.longitude]}
                icon={createSimIcon('camp', c.simulation_code || `CAMP#${c.shelter_id}`)}
                eventHandlers={{ click: () => selectItem('camp', c) }}
              >
                <Popup>
                  <div className="text-xs space-y-1">
                    <p className="font-bold text-emerald-800">{c.simulation_code} — {c.area}</p>
                    <p>{c.shelter_name}</p>
                    <p>Capacity: {c.current_occupancy} / {c.capacity} ({c.available_capacity} available)</p>
                    <p>Status: <strong>{c.operational_label}</strong> (Simulation)</p>
                  </div>
                </Popup>
              </Marker>
            ))}

            {(activeDirectory === 'all' || activeDirectory === 'sos' || activeDirectory === 'vol010') && sosList.filter((s) => s.latitude !== null && s.longitude !== null).map((s) => (
              <Marker
                key={`sim-sos-${s.id}`}
                position={[s.latitude, s.longitude]}
                icon={createSimIcon('sos', s.simulation_code || s.tracking_code)}
                eventHandlers={{ click: () => selectItem('sos', s) }}
              >
                <Popup>
                  <div className="text-xs space-y-1">
                    <p className="font-bold text-rose-700">{s.simulation_code} — {s.locality}</p>
                    <p>Tracking: {s.tracking_code}</p>
                    <p>Needs: {(s.required_resources || []).join(', ') || s.emergency_type}</p>
                    <p>Status: <strong>{s.status}</strong> · Affected: {s.people_affected}</p>
                  </div>
                </Popup>
              </Marker>
            ))}

            {(activeDirectory === 'all' || activeDirectory === 'volunteer') && volunteers.filter((v) => v.latitude !== null && v.longitude !== null).map((v) => (
              <Marker
                key={`sim-vol-${v.volunteer_id}`}
                position={[v.latitude, v.longitude]}
                icon={createSimIcon('volunteer', v.volunteer_code)}
                eventHandlers={{ click: () => selectItem('volunteer', v) }}
              >
                <Popup>
                  <div className="text-xs space-y-1">
                    <p className="font-bold text-blue-800">{v.volunteer_code} — {v.name}</p>
                    <p>{v.assigned_area}</p>
                    <p>Skills: {v.skills}</p>
                    <p>GPS: {v.gps_source} · Available: {v.is_available ? 'Yes' : 'Assigned'}</p>
                  </div>
                </Popup>
              </Marker>
            ))}
          </MapContainer>
        </div>

        {/* Selected Marker Inspector + Directory Picker + VOL-010 Report */}
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 space-y-3 max-h-[470px] overflow-y-auto">
          <h3 className="text-sm font-bold text-[#172033] flex items-center gap-1.5">
            <MapPin className="w-4 h-4 text-blue-600" /> Selected Marker Inspector
          </h3>

          {activeDirectory === 'camp' && camps.length > 0 && (
            <div className="flex flex-wrap gap-1.5">
              {camps.map((c) => (
                <button
                  key={`pick-camp-${c.shelter_id}`}
                  type="button"
                  onClick={() => selectItem('camp', c)}
                  className={`px-2 py-1 rounded-lg text-[11px] font-bold border cursor-pointer ${
                    selectedMarker?.kind === 'camp' && selectedMarker.data.shelter_id === c.shelter_id
                      ? 'bg-emerald-600 text-white border-emerald-600'
                      : 'bg-emerald-50 text-emerald-800 border-emerald-200'
                  }`}
                >
                  {c.simulation_code} · {c.area}
                </button>
              ))}
            </div>
          )}

          {activeDirectory === 'sos' && sosList.length > 0 && (
            <div className="flex flex-wrap gap-1.5">
              {sosList.map((s) => (
                <button
                  key={`pick-sos-${s.id}`}
                  type="button"
                  onClick={() => selectItem('sos', s)}
                  className={`px-2 py-1 rounded-lg text-[11px] font-bold border cursor-pointer ${
                    selectedMarker?.kind === 'sos' && selectedMarker.data.id === s.id
                      ? 'bg-rose-600 text-white border-rose-600'
                      : 'bg-rose-50 text-rose-800 border-rose-200'
                  }`}
                >
                  {s.simulation_code} · {s.locality}
                </button>
              ))}
            </div>
          )}

          {activeDirectory === 'volunteer' && volunteers.length > 0 && (
            <div className="flex flex-wrap gap-1.5">
              {volunteers.map((v) => (
                <button
                  key={`pick-vol-${v.volunteer_id}`}
                  type="button"
                  onClick={() => selectItem('volunteer', v)}
                  className={`px-2 py-1 rounded-lg text-[11px] font-bold border cursor-pointer ${
                    selectedMarker?.kind === 'volunteer' && selectedMarker.data.volunteer_id === v.volunteer_id
                      ? 'bg-blue-600 text-white border-blue-600'
                      : 'bg-blue-50 text-blue-800 border-blue-200'
                  }`}
                >
                  {v.volunteer_code}
                </button>
              ))}
            </div>
          )}
          {!selectedMarker ? (
            <p className="text-[#5B6475]">Click any camp, SOS, or volunteer marker on the map to inspect its simulation ID, proposed coordinates, skills, and status.</p>
          ) : selectedMarker.kind === 'camp' ? (
            <div className="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 space-y-1">
              <p className="font-bold text-emerald-900">{selectedMarker.data.simulation_code} — {selectedMarker.data.area}</p>
              <p>{selectedMarker.data.shelter_name}</p>
              <p>Proposed Coords: <span className="font-mono">{selectedMarker.data.latitude}, {selectedMarker.data.longitude}</span></p>
              <p>Capacity: {selectedMarker.data.capacity} · Occupancy: {selectedMarker.data.current_occupancy} · Available: <strong>{selectedMarker.data.available_capacity}</strong></p>
              <p>Status: <strong>{selectedMarker.data.operational_label}</strong> (Simulation Data)</p>
            </div>
          ) : selectedMarker.kind === 'sos' ? (
            <div className="p-3 rounded-xl bg-rose-50/70 border border-rose-200 space-y-1">
              <p className="font-bold text-rose-900">{selectedMarker.data.simulation_code} — {selectedMarker.data.locality}</p>
              <p>Tracking Code: <strong>{selectedMarker.data.tracking_code}</strong></p>
              <p>Proposed Coords: <span className="font-mono">{selectedMarker.data.latitude}, {selectedMarker.data.longitude}</span></p>
              <p>Emergency: {selectedMarker.data.emergency_type} ({selectedMarker.data.priority})</p>
              <p>Required: {(selectedMarker.data.required_resources || []).join(', ') || 'General'}</p>
              <p>Status: <strong>{selectedMarker.data.status}</strong></p>
            </div>
          ) : (
            <div className="p-3 rounded-xl bg-blue-50/70 border border-blue-200 space-y-1">
              <p className="font-bold text-blue-900">{selectedMarker.data.volunteer_code} — {selectedMarker.data.name}</p>
              <p>Locality: {selectedMarker.data.assigned_area}</p>
              <p>Proposed Coords: <span className="font-mono">{selectedMarker.data.latitude}, {selectedMarker.data.longitude}</span></p>
              <p>GPS Source: <strong>{selectedMarker.data.gps_source}</strong></p>
              <p>Skills: {selectedMarker.data.skills}</p>
              <p>Availability: <strong>{selectedMarker.data.is_available ? 'Available' : selectedMarker.data.assignment_status}</strong></p>
            </div>
          )}

          {vol010 && (
            <div className={`p-3 rounded-xl border space-y-1.5 ${
              activeDirectory === 'vol010' ? 'bg-amber-50 border-amber-300 ring-1 ring-amber-300' : 'bg-slate-50 border-slate-200'
            }`}>
              <p className="font-bold text-[#172033] flex items-center gap-1.5">
                <ShieldAlert className="w-4 h-4 text-amber-600" /> VOL-010 Audit Finding
              </p>
              <p className="text-[11px] text-[#5B6475]">{vol010.report}</p>
              {!vol010.exists && sosList.find((s) => s.simulation_code === 'SOS-002') && (
                <button
                  type="button"
                  onClick={() => {
                    const sos002 = sosList.find((s) => s.simulation_code === 'SOS-002');
                    if (sos002) {
                      selectItem('sos', sos002);
                      void handleFindNearby(sos002.id);
                    }
                  }}
                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-600 text-white font-semibold text-[11px] hover:bg-amber-700 cursor-pointer"
                >
                  <Navigation className="w-3 h-3" /> Check Recommended Alternative for SOS-002
                </button>
              )}
            </div>
          )}
        </div>
      </div>

      {/* Corridor SOS Requests & Multi-Volunteer Dispatch */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
        <div className="flex items-center justify-between">
          <h3 className="text-sm font-bold text-[#172033]">Simulation SOS Requests &amp; Multi-Volunteer Team Dispatch ({sosList.length})</h3>
          <span className="text-[11px] text-[#5B6475]">Supports dispatching distinct volunteers per assistance category</span>
        </div>

        {sosList.length === 0 ? (
          <AdminEmptyState title="No simulation SOS requests in this scope" />
        ) : (
          <div className="space-y-3">
            {sosList.map((sos) => {
              const reqCats = sos.assistance_fulfillment?.required_categories || [];
              const remainingCats = sos.assistance_fulfillment?.remaining_to_assign || [];
              const activeTeam = sos.assigned_volunteers || [];
              const nearbyState = nearbyBySos[sos.id];

              return (
                <div key={sos.id} className="p-4 rounded-xl border border-[#D8DEE8] space-y-2.5">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="font-extrabold text-[#172033]">{sos.simulation_code} ({sos.locality})</span>
                      <span className="font-mono text-[11px] text-[#5B6475]">{sos.tracking_code}</span>
                      <StatusBadge status={sos.priority} />
                      <StatusBadge status={sos.status} />
                      {sos.camp_code && (
                        <span className="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold text-[10px]">
                          {sos.camp_code}
                        </span>
                      )}
                    </div>
                    <button
                      type="button"
                      onClick={() => handleFindNearby(sos.id)}
                      className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700 cursor-pointer"
                    >
                      <Navigation className="w-3.5 h-3.5" /> Find Nearby Volunteers &amp; ETA
                    </button>
                  </div>

                  <div className="flex flex-wrap items-center gap-3 text-[11px] text-[#5B6475]">
                    <span><strong>Emergency:</strong> {sos.emergency_type}</span>
                    <span><strong>Affected:</strong> {sos.people_affected}</span>
                    <span><strong>Needs:</strong> {reqCats.join(', ') || 'General'}</span>
                    <span><strong>Remaining to Assign:</strong> {remainingCats.length > 0 ? remainingCats.join(', ') : 'All covered'}</span>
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
                        <p className="text-[#5B6475]">Calculating OSRM road distances and collection times...</p>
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
                                onClick={() => handleDispatch(sos, v.volunteer_id)}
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

      {/* Phase 5 Pre-Assignment Scenario Verification Matrix */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-5 space-y-3">
        <h3 className="text-sm font-bold text-[#172033]">Phase 5 Pre-Assignment Scenario Checks (Dynamic Validation)</h3>
        {checks.length === 0 ? (
          <p className="text-[#5B6475]">No simulation scenario checks available in this camp scope.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left">
              <thead className="bg-slate-50 border-b border-[#D8DEE8] text-[10px] uppercase text-[#5B6475]">
                <tr>
                  <th className="px-3 py-2">Scenario</th>
                  <th className="px-3 py-2">Suggested</th>
                  <th className="px-3 py-2">Pre-Checks</th>
                  <th className="px-3 py-2">Routing &amp; GPS</th>
                  <th className="px-3 py-2">Outcome / Alternative</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {checks.map((chk) => (
                  <tr key={`${chk.sos_code}-${chk.suggested_volunteer_code}`}>
                    <td className="px-3 py-2.5 font-bold text-[#172033]">
                      {chk.sos_code}
                      <span className="block font-normal text-[11px] text-[#5B6475]">{chk.scenario_note}</span>
                    </td>
                    <td className="px-3 py-2.5 font-semibold">{chk.suggested_volunteer_code}</td>
                    <td className="px-3 py-2.5">
                      {chk.passed ? (
                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 font-semibold text-[10px]">
                          <CheckCircle2 className="w-3 h-3" /> All 6 Checks Passed
                        </span>
                      ) : (
                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-800 font-semibold text-[10px]">
                          <XCircle className="w-3 h-3" /> Blocked
                        </span>
                      )}
                    </td>
                    <td className="px-3 py-2.5 text-[11px] text-[#5B6475]">
                      {chk.route_status === 'route_available'
                        ? `${chk.road_distance_km} km · ${chk.estimated_travel_time_minutes} min (${chk.gps_source}, ${chk.routing_provider})`
                        : chk.route_status}
                    </td>
                    <td className="px-3 py-2.5 text-[11px]">
                      {chk.passed ? (
                        <span className="text-emerald-700 font-semibold">Ready for Admin Dispatch</span>
                      ) : (
                        <div className="space-y-0.5">
                          <p className="text-rose-700 font-semibold">{(chk.failure_reasons || []).join(' ')}</p>
                          {chk.recommended_alternative && (
                            <p className="text-blue-700">
                              Recommended Alternative: <strong>{chk.recommended_alternative.volunteer_code}</strong> ({chk.recommended_alternative.name})
                            </p>
                          )}
                        </div>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}

export default SimulationMapPanel;
