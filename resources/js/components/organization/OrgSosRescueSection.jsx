import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import L from 'leaflet';
import { Circle, MapContainer, Marker, Popup, TileLayer, useMap } from 'react-leaflet';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { NearbyVolunteerBadges } from '../shared/NearbyVolunteerBadges';
import {
  AlertTriangle,
  CheckCircle2,
  History,
  LifeBuoy,
  MapPin,
  Navigation,
  Radar,
  RefreshCw,
  Users,
} from 'lucide-react';

const DEFAULT_MAP_CENTER = [12.9716, 77.5946];

const SOS_ALLOWED_TRANSITIONS = {
  submitted: ['pending', 'processing', 'assigned', 'accepted', 'in_progress', 'rejected', 'cancelled'],
  pending: ['processing', 'assigned', 'accepted', 'in_progress', 'rejected', 'cancelled'],
  processing: ['assigned', 'accepted', 'in_progress', 'rejected', 'cancelled'],
  assigned: ['processing', 'accepted', 'in_progress', 'rejected', 'cancelled', 'pending'],
  accepted: ['in_progress', 'resolved', 'rejected', 'cancelled'],
  in_progress: ['resolved', 'cancelled'],
  resolved: [],
  rejected: [],
  cancelled: [],
};

const TERMINAL_STATUSES = ['resolved', 'fulfilled', 'completed', 'rejected', 'cancelled'];
const ACTIVE_RESCUE_STATUSES = ['assigned', 'accepted', 'in_progress'];

function hasValidCoords(lat, lng) {
  if (lat === null || lat === undefined || lng === null || lng === undefined) return false;
  const nLat = Number(lat);
  const nLng = Number(lng);
  return Number.isFinite(nLat) && Number.isFinite(nLng) && nLat >= -90 && nLat <= 90 && nLng >= -180 && nLng <= 180;
}

function createRescueIcon(kind, label) {
  const palette = {
    sosSelected: { bg: '#dc2626', border: '#fef2f2', icon: 'SOS' },
    sos: { bg: '#e11d48', border: '#fff1f2', icon: '!' },
    volunteerLive: { bg: '#047857', border: '#ecfdf5', icon: 'GPS' },
    volunteerCamp: { bg: '#1d4ed8', border: '#eff6ff', icon: 'CMP' },
  };
  const cfg = palette[kind] || palette.sos;

  return L.divIcon({
    className: 'org-rescue-marker',
    html: `<div style="display:inline-flex;align-items:center;gap:4px;background:${cfg.bg};color:#fff;border:2px solid ${cfg.border};border-radius:9999px;padding:2px 8px;font-size:10px;font-weight:800;white-space:nowrap;box-shadow:0 2px 8px rgba(15,23,42,.28);"><span>${cfg.icon}</span><span>${label}</span></div>`,
    iconSize: [92, 24],
    iconAnchor: [46, 12],
  });
}

function FocusRescueMap({ points, focusPoint }) {
  const map = useMap();
  const lastFocusKeyRef = useRef(null);

  useEffect(() => {
    if (focusPoint && hasValidCoords(focusPoint[0], focusPoint[1])) {
      const nextKey = `focus:${focusPoint[0]},${focusPoint[1]}`;
      if (lastFocusKeyRef.current === nextKey) return;
      lastFocusKeyRef.current = nextKey;
      map.setView(focusPoint, 12, { animate: true });
      return;
    }
    if (!points || points.length === 0) return;
    const nextKey = `bounds:${points.map((p) => `${p[0]},${p[1]}`).join('|')}`;
    if (lastFocusKeyRef.current === nextKey) return;
    lastFocusKeyRef.current = nextKey;
    if (points.length === 1) {
      map.setView(points[0], 12, { animate: true });
      return;
    }
    map.fitBounds(points, { padding: [36, 36], maxZoom: 13 });
  }, [map, points, focusPoint]);

  return null;
}

export function OrgSosRescueSection({ onUpdated }) {
  const [sosRequests, setSosRequests] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [statusFilter, setStatusFilter] = useState('active'); // active | all
  const [selectedSosId, setSelectedSosId] = useState(null);
  const [nearbyBySos, setNearbyBySos] = useState({});
  const [categoryBySos, setCategoryBySos] = useState({});
  const [statusDraftBySos, setStatusDraftBySos] = useState({});
  const [noteDraftBySos, setNoteDraftBySos] = useState({});
  const [assigningKey, setAssigningKey] = useState(null);
  const [updatingStatusId, setUpdatingStatusId] = useState(null);
  const [lastSyncedAt, setLastSyncedAt] = useState(null);

  const loadSos = useCallback(async (showSpinner = true) => {
    if (showSpinner) setLoading(true);
    setError(null);
    try {
      const res = await api.getOrganizationSosRequests();
      const rows = Array.isArray(res?.sos_requests) ? res.sos_requests : [];
      setSosRequests(rows);
      setLastSyncedAt(new Date());
      setSelectedSosId((prev) => {
        if (prev && rows.some((r) => r.id === prev)) return prev;
        const firstActive = rows.find((r) => !TERMINAL_STATUSES.includes(String(r.status || '').toLowerCase()));
        return (firstActive || rows[0])?.id ?? null;
      });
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
        const rows = Array.isArray(res?.sos_requests) ? res.sos_requests : [];
        setSosRequests(rows);
        setLastSyncedAt(new Date());
        const firstActive = rows.find((r) => !TERMINAL_STATUSES.includes(String(r.status || '').toLowerCase()));
        setSelectedSosId((prev) => prev ?? (firstActive || rows[0])?.id ?? null);
      })
      .catch((err) => {
        if (active) setError(err?.message || 'Unable to load organization SOS requests.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    const interval = setInterval(() => {
      if (active) void loadSos(false);
    }, 30000);

    return () => {
      active = false;
      clearInterval(interval);
    };
  }, [loadSos]);

  const visibleSos = useMemo(
    () =>
      sosRequests.filter((sos) => {
        if (statusFilter === 'all') return true;
        return !TERMINAL_STATUSES.includes(String(sos.status || '').toLowerCase());
      }),
    [sosRequests, statusFilter]
  );

  const selectedSos = useMemo(() => {
    if (!selectedSosId) return visibleSos[0] || sosRequests[0] || null;
    return sosRequests.find((s) => s.id === selectedSosId) || visibleSos[0] || sosRequests[0] || null;
  }, [selectedSosId, sosRequests, visibleSos]);

  const isSelectedTerminal = selectedSos
    ? Boolean(
        selectedSos.is_terminal ||
          selectedSos.is_resolved ||
          TERMINAL_STATUSES.includes(String(selectedSos.status || '').toLowerCase())
      )
    : false;
  const activeNearby = selectedSos && !isSelectedTerminal ? nearbyBySos[selectedSos.id] : null;
  const activeSearchRadiusKm = activeNearby?.data?.criteria?.search_radius_km ?? null;

  const mapPoints = useMemo(() => {
    const pts = [];
    sosRequests.forEach((s) => {
      if (hasValidCoords(s.latitude, s.longitude)) {
        pts.push([Number(s.latitude), Number(s.longitude)]);
      }
    });
    (activeNearby?.data?.volunteers || []).forEach((v) => {
      const lat = v.current_location?.latitude;
      const lng = v.current_location?.longitude;
      if (hasValidCoords(lat, lng)) {
        pts.push([Number(lat), Number(lng)]);
      }
    });
    return pts;
  }, [sosRequests, activeNearby]);

  const focusPoint = useMemo(() => {
    if (selectedSos && hasValidCoords(selectedSos.latitude, selectedSos.longitude)) {
      return [Number(selectedSos.latitude), Number(selectedSos.longitude)];
    }
    return null;
  }, [selectedSos]);

  const handleFindNearby = async (sosId) => {
    setSelectedSosId(sosId);
    setError(null);
    setNearbyBySos((prev) => ({ ...prev, [sosId]: { open: true, loading: true, error: null } }));
    try {
      const res = await api.getOrganizationNearbyVolunteers(sosId, '?radius_km=100&expand_radius=1&freshness_minutes=60');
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

  const handleStatusUpdate = async (sos) => {
    const currentStatus = String(sos.status || 'pending').toLowerCase();
    const allowed = SOS_ALLOWED_TRANSITIONS[currentStatus] || [];
    const targetStatus = statusDraftBySos[sos.id] || allowed[0] || '';
    if (!targetStatus) return;

    setUpdatingStatusId(sos.id);
    setError(null);
    setSuccess(null);
    try {
      const res = await api.updateOrganizationSosStatus(sos.id, {
        status: targetStatus,
        note: noteDraftBySos[sos.id] || undefined,
      });
      setSuccess(res.message || `SOS ${sos.tracking_code} updated to ${targetStatus}.`);
      setNoteDraftBySos((prev) => ({ ...prev, [sos.id]: '' }));
      setStatusDraftBySos((prev) => ({ ...prev, [sos.id]: '' }));
      if (TERMINAL_STATUSES.includes(String(targetStatus).toLowerCase())) {
        setNearbyBySos((prev) => ({ ...prev, [sos.id]: { ...(prev[sos.id] || {}), open: false } }));
      }
      await loadSos(false);
      if (onUpdated) onUpdated();
    } catch (err) {
      setError(err?.message || 'Unable to update SOS status.');
    } finally {
      setUpdatingStatusId(null);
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
              Track active victim SOS coordinates, auto-expand search radius (100 → 150 → 200 km) with OSRM ETA ranking, dispatch teams, and manage SOS status.
              {lastSyncedAt ? ` · Synced ${lastSyncedAt.toLocaleTimeString()} (auto-refresh 30s)` : ''}
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <div className="flex items-center gap-1.5">
              <button
                type="button"
                onClick={() => setStatusFilter('active')}
                className={`px-2.5 py-1.5 rounded-lg font-semibold border cursor-pointer ${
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
                className={`px-2.5 py-1.5 rounded-lg font-semibold border cursor-pointer ${
                  statusFilter === 'all'
                    ? 'bg-slate-900 text-white border-slate-900'
                    : 'bg-white text-[#5B6475] border-[#D8DEE8]'
                }`}
              >
                All History ({sosRequests.length})
              </button>
            </div>
            <button
              type="button"
              onClick={() => loadSos(true)}
              disabled={loading}
              className="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-[#D8DEE8] bg-white hover:bg-slate-50 font-semibold text-[#172033] cursor-pointer"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
              <span>Refresh SOS</span>
            </button>
          </div>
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

        {/* Interactive Victim SOS & Candidate Volunteer Mini-Map */}
        <div className="rounded-xl border border-[#D8DEE8] overflow-hidden bg-slate-50">
          <div className="px-3.5 py-2.5 bg-white border-b border-[#D8DEE8] flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-2">
              <MapPin className="w-4 h-4 text-rose-600" />
              <span className="font-bold text-[#172033]">
                Live Victim SOS &amp; Rescue Map
              </span>
              {selectedSos && (
                <span className="px-2 py-0.5 rounded-full bg-slate-100 text-[#172033] text-[10px] font-bold">
                  Focused: {selectedSos.tracking_code}
                </span>
              )}
              {activeSearchRadiusKm && (
                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-semibold">
                  <Radar className="w-3 h-3" /> Search Ring: {activeSearchRadiusKm} km
                </span>
              )}
            </div>
            <div className="flex items-center gap-3 text-[11px] text-[#5B6475]">
              <span className="inline-flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-full bg-rose-600 inline-block" /> SOS Victim</span>
              <span className="inline-flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-full bg-emerald-700 inline-block" /> Volunteer (Live GPS)</span>
              <span className="inline-flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-full bg-blue-700 inline-block" /> Volunteer (Camp Fallback)</span>
            </div>
          </div>

          {selectedSos && !hasValidCoords(selectedSos.latitude, selectedSos.longitude) && (
            <div className="px-3.5 py-2 bg-amber-50 border-b border-amber-200 text-amber-900 flex items-center gap-2 text-[11px]">
              <AlertTriangle className="w-3.5 h-3.5 shrink-0" />
              <span>
                <strong>{selectedSos.tracking_code}</strong> was submitted without GPS coordinates; location marker and road-distance search are unavailable until coordinates are provided.
              </span>
            </div>
          )}

          <div className="h-64 w-full">
            <MapContainer center={DEFAULT_MAP_CENTER} zoom={11} className="h-full w-full z-0" scrollWheelZoom={true}>
              <TileLayer
                attribution="&copy; OpenStreetMap contributors"
                url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
              />
              <FocusRescueMap points={mapPoints} focusPoint={focusPoint} />

              {focusPoint && activeSearchRadiusKm && (
                <Circle
                  center={focusPoint}
                  radius={Number(activeSearchRadiusKm) * 1000}
                  pathOptions={{ color: '#4f46e5', fillColor: '#6366f1', fillOpacity: 0.08, weight: 1.5, dashArray: '4 4' }}
                />
              )}

              {visibleSos
                .filter((s) => hasValidCoords(s.latitude, s.longitude))
                .map((s) => {
                  const isSel = selectedSos?.id === s.id;
                  return (
                    <Marker
                      key={`sos-pin-${s.id}`}
                      position={[Number(s.latitude), Number(s.longitude)]}
                      icon={createRescueIcon(isSel ? 'sosSelected' : 'sos', s.simulation_code || s.tracking_code)}
                      eventHandlers={{ click: () => setSelectedSosId(s.id) }}
                    >
                      <Popup>
                        <div className="text-xs space-y-1">
                          <p className="font-bold text-[#172033]">{s.tracking_code}</p>
                          <p>{s.emergency_type} · Priority: {s.priority}</p>
                          <p>Status: {s.status} · Affected: {s.people_affected}</p>
                          <p className="text-[11px] text-slate-500">{s.location_name || 'GPS Reported'}</p>
                        </div>
                      </Popup>
                    </Marker>
                  );
                })}

              {(activeNearby?.data?.volunteers || [])
                .filter((v) => hasValidCoords(v.current_location?.latitude, v.current_location?.longitude))
                .map((v) => (
                  <Marker
                    key={`vol-pin-${v.volunteer_id}`}
                    position={[Number(v.current_location.latitude), Number(v.current_location.longitude)]}
                    icon={createRescueIcon(
                      v.location_source === 'live_gps' ? 'volunteerLive' : 'volunteerCamp',
                      v.volunteer_code || v.name
                    )}
                  >
                    <Popup>
                      <div className="text-xs space-y-1">
                        <p className="font-bold text-[#172033]">{v.volunteer_name || v.name} ({v.volunteer_code})</p>
                        <p>Source: {v.location_source === 'live_gps' ? 'Live GPS' : 'Camp Fallback'}</p>
                        <p>
                          Road: {v.road_distance_km ?? '—'} km · ETA: {v.estimated_travel_time_minutes ?? '—'} min
                        </p>
                        <p>Skills: {v.skills || 'General'}</p>
                      </div>
                    </Popup>
                  </Marker>
                ))}
            </MapContainer>
          </div>
        </div>

        {loading && sosRequests.length === 0 ? (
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
              const currentStatus = String(sos.status || 'pending').toLowerCase();
              const isTerminalSos = Boolean(
                sos.is_terminal || sos.is_resolved || TERMINAL_STATUSES.includes(currentStatus)
              );
              const activeTeam = isTerminalSos
                ? []
                : (Array.isArray(sos.assigned_volunteers)
                    ? sos.assigned_volunteers.filter((tm) =>
                        ACTIVE_RESCUE_STATUSES.includes(String(tm?.status || 'assigned').toLowerCase())
                      )
                    : []);
              const assignmentHistory = Array.isArray(sos.assignment_history) ? sos.assignment_history : [];
              const nearbyState = nearbyBySos[sos.id];
              const criteria = nearbyState?.data?.criteria;
              const allowedNext = SOS_ALLOWED_TRANSITIONS[currentStatus] || [];
              const selectedNext = statusDraftBySos[sos.id] || allowedNext[0] || '';
              const isSelectedCard = selectedSos?.id === sos.id;

              return (
                <div
                  key={sos.id}
                  onClick={() => setSelectedSosId(sos.id)}
                  className={`p-4 rounded-xl border space-y-3 transition ${
                    isSelectedCard ? 'border-rose-300 bg-rose-50/20' : 'border-[#D8DEE8]'
                  }`}
                >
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
                    {!isTerminalSos && (
                      <button
                        type="button"
                        onClick={(e) => {
                          e.stopPropagation();
                          void handleFindNearby(sos.id);
                        }}
                        disabled={!hasValidCoords(sos.latitude, sos.longitude)}
                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-45 text-white font-semibold cursor-pointer"
                      >
                        <Navigation className="w-3.5 h-3.5" /> Find Nearby Volunteers &amp; ETA
                      </button>
                    )}
                  </div>

                  <div className="flex flex-wrap items-center gap-4 text-[11px] text-[#5B6475]">
                    <span><strong>Emergency:</strong> {sos.emergency_type}</span>
                    <span className="inline-flex items-center gap-1">
                      <MapPin className="w-3 h-3 text-rose-500" />
                      {sos.location_name || 'Location pending'}
                      {hasValidCoords(sos.latitude, sos.longitude)
                        ? ` (${Number(sos.latitude).toFixed(4)}, ${Number(sos.longitude).toFixed(4)})`
                        : ' (GPS unavailable)'}
                    </span>
                    <span><strong>Affected:</strong> {sos.people_affected}</span>
                    <span><strong>Needs:</strong> {reqCats.join(', ') || 'General'}</span>
                  </div>

                  {activeTeam.length > 0 ? (
                    <div className="space-y-1">
                      <span className="text-[11px] font-bold text-[#172033]">
                        Assigned Responders ({activeTeam.length})
                      </span>
                      <div className="flex flex-wrap gap-2">
                        {activeTeam.map((tm) => (
                          <span key={tm.assignment_id} className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-blue-50 border border-blue-200 text-[11px] text-blue-900 font-semibold">
                            <Users className="w-3 h-3" />
                            {tm.volunteer_code} · {tm.name}
                            {tm.assistance_category ? ` [${tm.assistance_category}]` : ''}
                            <StatusBadge status={tm.status} />
                          </span>
                        ))}
                      </div>
                    </div>
                  ) : (
                    <div className="px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-[#5B6475] flex flex-wrap items-center justify-between gap-2">
                      <span className="font-semibold text-[#172033]">No active responders</span>
                      <span>
                        {isTerminalSos
                          ? 'Rescue operation closed — historical assignments preserved below.'
                          : 'No volunteer is currently assigned to this SOS.'}
                      </span>
                    </div>
                  )}

                  {assignmentHistory.length > 0 && (
                    <div className="p-2.5 rounded-lg bg-slate-50 border border-slate-200 space-y-1 text-[11px]">
                      <div className="flex items-center gap-1.5 font-bold text-[#172033]">
                        <History className="w-3.5 h-3.5 text-slate-600" />
                        <span>Assignment History ({assignmentHistory.length})</span>
                      </div>
                      <div className="space-y-1">
                        {assignmentHistory.map((hist) => (
                          <div key={hist.id} className="flex flex-wrap items-center justify-between gap-2 text-[#5B6475]">
                            <span>
                              <strong className="text-[#172033]">
                                {hist.volunteer_name || `#${hist.volunteer_id}`}
                                {hist.volunteer_code ? ` (${hist.volunteer_code})` : ''}
                              </strong>
                              {hist.assistance_category ? ` [${hist.assistance_category}]` : ''}
                              {hist.notes ? ` — ${hist.notes}` : ''}
                              {hist.rejection_reason ? ` (Rejected: ${hist.rejection_reason})` : ''}
                            </span>
                            <span className="flex items-center gap-1.5">
                              <StatusBadge status={hist.status} />
                              <span>{hist.completed_at ? new Date(hist.completed_at).toLocaleString() : (hist.assigned_at ? new Date(hist.assigned_at).toLocaleString() : '—')}</span>
                            </span>
                          </div>
                        ))}
                      </div>
                    </div>
                  )}

                  {/* SOS Status Lifecycle Triage Controls */}
                  {allowedNext.length > 0 && (
                    <div
                      onClick={(e) => e.stopPropagation()}
                      className="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100 text-[11px]"
                    >
                      <span className="font-bold text-[#172033]">Update SOS Status:</span>
                      <select
                        value={selectedNext}
                        onChange={(e) => setStatusDraftBySos((prev) => ({ ...prev, [sos.id]: e.target.value }))}
                        className="h-7 px-2 rounded-lg border border-[#D8DEE8] bg-white font-semibold"
                      >
                        {allowedNext.map((st) => (
                          <option key={st} value={st}>
                            {st.replace('_', ' ')}
                          </option>
                        ))}
                      </select>
                      <input
                        type="text"
                        placeholder="Optional triage note..."
                        value={noteDraftBySos[sos.id] || ''}
                        onChange={(e) => setNoteDraftBySos((prev) => ({ ...prev, [sos.id]: e.target.value }))}
                        className="h-7 px-2.5 rounded-lg border border-[#D8DEE8] bg-white min-w-[180px] flex-1 max-w-xs"
                      />
                      <button
                        type="button"
                        disabled={updatingStatusId === sos.id}
                        onClick={() => handleStatusUpdate(sos)}
                        className="inline-flex items-center gap-1 h-7 px-2.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-semibold disabled:opacity-50 cursor-pointer"
                      >
                        <CheckCircle2 className="w-3 h-3" />
                        <span>{updatingStatusId === sos.id ? 'Updating...' : 'Apply Status'}</span>
                      </button>
                    </div>
                  )}

                  {!isTerminalSos && nearbyState?.open && (
                    <div
                      onClick={(e) => e.stopPropagation()}
                      className="mt-2 p-3 rounded-xl bg-slate-50 border border-[#D8DEE8] space-y-2.5"
                    >
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        {criteria && (
                          <div className="flex flex-wrap items-center gap-2 text-[11px]">
                            <span
                              className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold ${
                                criteria.radius_expanded
                                  ? 'bg-amber-100 text-amber-900 border border-amber-200'
                                  : 'bg-blue-50 text-blue-800 border border-blue-200'
                              }`}
                            >
                              <Radar className="w-3 h-3" />
                              {criteria.radius_expanded
                                ? `Auto-Expanded Radius: ${criteria.search_radius_km} km (steps: ${(criteria.expansion_steps || []).join(' → ')} km)`
                                : `Search Radius: ${criteria.search_radius_km ?? criteria.radius_km} km`}
                            </span>
                            {nearbyState.data?.resource_collection?.status && (
                              <span className="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 font-semibold">
                                Resources: {nearbyState.data.resource_collection.status}
                              </span>
                            )}
                          </div>
                        )}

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
                      </div>

                      {nearbyState.loading ? (
                        <p className="text-[#5B6475]">Searching 100 → 150 → 200 km and calculating road distances (OSRM) + collection times...</p>
                      ) : nearbyState.error ? (
                        <p className="text-rose-700 font-semibold">{nearbyState.error}</p>
                      ) : (nearbyState.data?.volunteers || []).length === 0 ? (
                        <div className="p-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-[11px]">
                          <strong>No eligible available volunteers found within {criteria?.search_radius_km ?? 200} km.</strong>{' '}
                          Verify volunteer availability/GPS freshness or coordinate with another regional camp before re-checking.
                        </div>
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
