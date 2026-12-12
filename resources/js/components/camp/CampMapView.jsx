import React, { useEffect, useMemo, useState } from 'react';
import { CircleMarker, MapContainer, Popup, TileLayer, useMap } from 'react-leaflet';
import { MapPin, RefreshCw, Tent, AlertTriangle, Home, HeartHandshake, Send, CheckCircle2 } from 'lucide-react';
import { api } from '../../api';
import { StatusBadge } from '../StatusBadge';
import { AdminLoadingState, AdminBanner } from '../admin/AdminUi';

function isValidCoord(lat, lng) {
  const a = Number(lat);
  const b = Number(lng);
  return lat !== null && lng !== null && Number.isFinite(a) && Number.isFinite(b) && a >= -90 && a <= 90 && b >= -180 && b <= 180;
}

function FitCampBounds({ points, focusedCoords }) {
  const map = useMap();
  useEffect(() => {
    if (focusedCoords) {
      map.setView(focusedCoords, 14, { animate: true });
      return;
    }
    if (!points || points.length === 0) return;
    if (points.length === 1) {
      map.setView(points[0], 12, { animate: true });
      return;
    }
    map.fitBounds(points, { padding: [36, 36], maxZoom: 13 });
  }, [map, points, focusedCoords]);
  return null;
}

export function CampMapView({ onNavigateSection, focusedSosId = null, cachedMapData = null, onMapDataChange }) {
  const [mapData, setMapData] = useState(cachedMapData);
  const [loading, setLoading] = useState(!cachedMapData);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);

  const [layers, setLayers] = useState({
    camp: true,
    sos: true,
    nearby: true,
    volunteers: true,
  });
  const [severityFilter, setSeverityFilter] = useState('');
  const [selectedSos, setSelectedSos] = useState(null);
  const [recNote, setRecNote] = useState('');

  const load = async (silent = false) => {
    if (silent) {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    setError(null);
    try {
      const res = await api.campAdminMap();
      setMapData(res);
      if (onMapDataChange) {
        onMapDataChange(res);
      }
    } catch (err) {
      setError(err.message || 'Failed to load camp coordination map.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  useEffect(() => {
    load(Boolean(cachedMapData));
  }, []);

  useEffect(() => {
    if (!focusedSosId || !mapData?.sos_requests?.length) return;
    const match = mapData.sos_requests.find((s) => Number(s.id) === Number(focusedSosId));
    if (match) {
      setSelectedSos(match);
    }
  }, [focusedSosId, mapData]);

  const filteredSos = useMemo(() => {
    const items = mapData?.sos_requests || [];
    if (!severityFilter) return items;
    return items.filter((s) => String(s.priority).toLowerCase() === severityFilter);
  }, [mapData, severityFilter]);

  const points = useMemo(() => {
    const pts = [];
    const camp = mapData?.assigned_camp;
    if (camp && isValidCoord(camp.latitude, camp.longitude)) {
      pts.push([Number(camp.latitude), Number(camp.longitude)]);
    }
    filteredSos.forEach((s) => {
      if (isValidCoord(s.latitude, s.longitude)) pts.push([Number(s.latitude), Number(s.longitude)]);
    });
    (mapData?.nearby_camps || []).forEach((c) => {
      if (isValidCoord(c.latitude, c.longitude)) pts.push([Number(c.latitude), Number(c.longitude)]);
    });
    (mapData?.volunteers || []).forEach((v) => {
      if (isValidCoord(v.latitude, v.longitude)) pts.push([Number(v.latitude), Number(v.longitude)]);
    });
    return pts;
  }, [mapData, filteredSos]);

  const handleRecommend = async (e) => {
    e.preventDefault();
    if (!selectedSos) return;
    setError(null);
    setSuccess(null);
    try {
      const res = await api.campAdminRecommendSos({
        emergency_request_id: selectedSos.id,
        recommendation_note: recNote.trim(),
      });
      setSuccess(res.message);
      setRecNote('');
      await load();
    } catch (err) {
      setError(err.message || 'Unable to submit camp recommendation.');
    }
  };

  if (loading) return <AdminLoadingState label="Loading camp coordinates and authorized SOS map..." />;

  const camp = mapData?.assigned_camp;
  const center = camp && isValidCoord(camp.latitude, camp.longitude) ? [Number(camp.latitude), Number(camp.longitude)] : [13.0827, 80.2707];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-[#172033]">Interactive Camp &amp; Request Coordination Map</h2>
          <p className="text-xs text-[#5B6475]">View your assigned camp, relevant SOS distress points, nearby open camps, and consented volunteer positions.</p>
        </div>
        <button
          type="button"
          onClick={() => load(Boolean(mapData))}
          disabled={refreshing}
          className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-[#D8DEE8] hover:bg-slate-50 cursor-pointer disabled:opacity-60"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${refreshing ? 'animate-spin' : ''}`} />
          {refreshing ? 'Refreshing...' : 'Refresh Map'}
        </button>
      </div>

      <AdminBanner error={error} success={success} onDismiss={() => { setError(null); setSuccess(null); }} />

      {/* Controls & Legend */}
      <div className="bg-white rounded-2xl border border-[#D8DEE8] p-3 flex flex-wrap items-center justify-between gap-3 text-xs">
        <div className="flex flex-wrap items-center gap-2">
          {[
            { key: 'camp', label: 'Assigned Camp', dot: 'bg-blue-600' },
            { key: 'sos', label: 'SOS Requests', dot: 'bg-rose-600' },
            { key: 'nearby', label: 'Nearby Open Camps', dot: 'bg-emerald-600' },
            { key: 'volunteers', label: 'Camp Volunteers', dot: 'bg-sky-500' },
          ].map((l) => (
            <button
              key={l.key}
              type="button"
              onClick={() => setLayers({ ...layers, [l.key]: !layers[l.key] })}
              className={`inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl border font-semibold cursor-pointer ${
                layers[l.key] ? 'bg-slate-50 border-slate-300 text-[#172033]' : 'bg-white border-[#D8DEE8] text-slate-400'
              }`}
            >
              <span className={`w-2.5 h-2.5 rounded-full ${layers[l.key] ? l.dot : 'bg-slate-300'}`} />
              {l.label}
            </button>
          ))}
        </div>

        <select
          value={severityFilter}
          onChange={(e) => setSeverityFilter(e.target.value)}
          className="h-8 px-2.5 rounded-xl border border-[#D8DEE8] text-xs bg-white"
        >
          <option value="">All SOS Severities</option>
          <option value="critical">Critical Only</option>
          <option value="high">High Priority</option>
          <option value="medium">Medium</option>
          <option value="low">Low</option>
        </select>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {/* Leaflet Map */}
        <div className="lg:col-span-2 bg-white rounded-2xl border border-[#D8DEE8] overflow-hidden shadow-2xs min-h-[430px]">
          <MapContainer center={center} zoom={11} className="w-full h-[460px] z-0">
            <TileLayer
              attribution="&copy; OpenStreetMap contributors"
              url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
            />
            <FitCampBounds
              points={points}
              focusedCoords={
                selectedSos && isValidCoord(selectedSos.latitude, selectedSos.longitude)
                  ? [Number(selectedSos.latitude), Number(selectedSos.longitude)]
                  : null
              }
            />

            {layers.camp && camp && isValidCoord(camp.latitude, camp.longitude) && (
              <CircleMarker
                center={[Number(camp.latitude), Number(camp.longitude)]}
                radius={12}
                pathOptions={{ color: '#1d4ed8', fillColor: '#2563eb', fillOpacity: 0.85, weight: 3 }}
              >
                <Popup>
                  <div className="text-xs space-y-1">
                    <p className="font-bold text-blue-700 flex items-center gap-1"><Tent className="w-3.5 h-3.5" /> {camp.simulation_code ? `[${camp.simulation_code}] ` : ''}{camp.shelter_name} (Assigned)</p>
                    <p>{camp.area}</p>
                    <p>Capacity: {camp.current_occupancy} / {camp.capacity} ({camp.available_capacity} free)</p>
                    <p>Status: <strong>{camp.status}</strong></p>
                  </div>
                </Popup>
              </CircleMarker>
            )}

            {layers.nearby &&
              (mapData?.nearby_camps || []).map((c) => (
                <CircleMarker
                  key={`near-${c.shelter_id}`}
                  center={[Number(c.latitude), Number(c.longitude)]}
                  radius={8}
                  pathOptions={{ color: '#047857', fillColor: '#10b981', fillOpacity: 0.75, weight: 2 }}
                >
                  <Popup>
                    <div className="text-xs space-y-1">
                      <p className="font-bold text-emerald-700 flex items-center gap-1"><Home className="w-3.5 h-3.5" /> {c.shelter_name}</p>
                      <p>{c.area}</p>
                      <p>Capacity: {c.current_occupancy} / {c.capacity} ({c.available_capacity} free)</p>
                      <p>Status: <strong>{c.status}</strong></p>
                    </div>
                  </Popup>
                </CircleMarker>
              ))}

            {layers.sos &&
              filteredSos.map((s) => {
                const isCritical = String(s.priority).toLowerCase() === 'critical';
                return (
                  <CircleMarker
                    key={`sos-${s.id}`}
                    center={[Number(s.latitude), Number(s.longitude)]}
                    radius={isCritical ? 11 : 8}
                    pathOptions={{
                      color: isCritical ? '#991b1b' : '#b45309',
                      fillColor: isCritical ? '#dc2626' : '#f59e0b',
                      fillOpacity: 0.85,
                      weight: isCritical ? 3 : 2,
                    }}
                    eventHandlers={{
                      click: () => setSelectedSos(s),
                    }}
                  >
                    <Popup>
                      <div className="text-xs space-y-1 max-w-[240px]">
                        <p className="font-bold text-rose-700 flex items-center gap-1">
                          <AlertTriangle className="w-3.5 h-3.5" /> {s.simulation_code ? `[${s.simulation_code}] ` : ''}{s.tracking_code || s.request_number}
                        </p>
                        <p><strong>Location:</strong> {s.location_name || 'GPS Distress'} ({Number(s.latitude).toFixed(4)}, {Number(s.longitude).toFixed(4)})</p>
                        <p><strong>Type:</strong> {s.emergency_type || s.disaster_type} · <strong>Severity:</strong> {s.priority}</p>
                        <p><strong>Affected:</strong> {s.people_affected} · <strong>Status:</strong> {s.status}</p>
                        {Array.isArray(s.required_resources) && s.required_resources.length > 0 && (
                          <p><strong>Needs:</strong> {s.required_resources.join(', ')}</p>
                        )}
                        {s.distance_km !== null && <p><strong>Distance:</strong> {s.distance_km} km from camp</p>}
                      </div>
                    </Popup>
                  </CircleMarker>
                );
              })}

            {layers.volunteers &&
              (mapData?.volunteers || []).map((v) => (
                <CircleMarker
                  key={`vol-${v.volunteer_id}`}
                  center={[Number(v.latitude), Number(v.longitude)]}
                  radius={7}
                  pathOptions={{ color: '#0369a1', fillColor: '#0ea5e9', fillOpacity: 0.85, weight: 2 }}
                >
                  <Popup>
                    <div className="text-xs space-y-1">
                      <p className="font-bold text-sky-700 flex items-center gap-1"><HeartHandshake className="w-3.5 h-3.5" /> {v.name}</p>
                      <p>ID: {v.volunteer_code}</p>
                      <p>Status: {v.assignment_status}</p>
                      <p>Shared: {v.location_shared_at ? new Date(v.location_shared_at).toLocaleString() : '—'}</p>
                    </div>
                  </Popup>
                </CircleMarker>
              ))}
          </MapContainer>
        </div>

        {/* Side Coordination Panel */}
        <div className="bg-white rounded-2xl border border-[#D8DEE8] p-4 space-y-4">
          <div className="border-b border-slate-100 pb-3">
            <h3 className="text-sm font-bold text-[#172033]">Map-Based Camp Coordination</h3>
            <p className="text-[11px] text-[#5B6475] mt-0.5">
              Select an SOS marker or choose below to check proximity &amp; camp capacity and send an assistance recommendation to Main Admin.
            </p>
          </div>

          {camp && (
            <div className="p-3 rounded-xl bg-blue-50/70 border border-blue-100 text-xs space-y-1">
              <p className="font-bold text-blue-900">{camp.shelter_name}</p>
              <p className="text-blue-800">Available Capacity: <strong>{camp.available_capacity}</strong> / {camp.capacity} beds</p>
              <p className="text-blue-700">
                Facilities: {camp.has_food ? 'Food' : ''} {camp.has_water ? '· Water' : ''} {camp.has_medical ? '· Medical' : ''}
              </p>
            </div>
          )}

          {selectedSos ? (
            <form onSubmit={handleRecommend} className="space-y-3 text-xs">
              <div className="p-3 rounded-xl bg-slate-50 border border-[#D8DEE8] space-y-1">
                <div className="flex justify-between items-center">
                  <span className="font-bold text-[#172033]">{selectedSos.request_number}</span>
                  <StatusBadge status={selectedSos.priority} />
                </div>
                <p className="text-[#5B6475]"><MapPin className="w-3 h-3 inline mr-1" />{selectedSos.location_name || 'GPS Point'}</p>
                {selectedSos.distance_km !== null && (
                  <p className="font-semibold text-blue-700">Distance to Camp: {selectedSos.distance_km} km</p>
                )}
                <p className="text-[#5B6475]">Affected: {selectedSos.people_affected} · {selectedSos.description || selectedSos.request_type}</p>
              </div>

              <div>
                <label className="font-semibold text-[#172033] block mb-1">Recommendation Note for Main Admin</label>
                <textarea
                  required
                  rows={3}
                  value={recNote}
                  onChange={(e) => setRecNote(e.target.value)}
                  placeholder="e.g., Assigned camp has 150 beds + medical supplies available within 3 km."
                  className="w-full p-2.5 rounded-xl border border-[#D8DEE8]"
                />
              </div>

              <button
                type="submit"
                className="w-full inline-flex items-center justify-center gap-1.5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold cursor-pointer"
              >
                <Send className="w-3.5 h-3.5" />
                Recommend Assigned Camp to Main Admin
              </button>

              <div className="grid grid-cols-2 gap-2 pt-1">
                <button
                  type="button"
                  onClick={() => onNavigateSection?.('occupancy')}
                  className="py-1.5 px-2 rounded-lg border border-[#D8DEE8] text-[11px] font-semibold hover:bg-slate-50 cursor-pointer"
                >
                  Request Capacity
                </button>
                <button
                  type="button"
                  onClick={() => onNavigateSection?.('requests')}
                  className="py-1.5 px-2 rounded-lg border border-[#D8DEE8] text-[11px] font-semibold hover:bg-slate-50 cursor-pointer"
                >
                  Request Supplies
                </button>
              </div>
            </form>
          ) : (
            <div className="space-y-2">
              <p className="text-xs font-semibold text-[#172033]">Relevant SOS Locations ({filteredSos.length})</p>
              {filteredSos.length === 0 ? (
                <p className="text-xs text-[#5B6475]">No SOS coordinates within your camp zone right now.</p>
              ) : (
                <div className="space-y-1.5 max-h-[240px] overflow-y-auto">
                  {filteredSos.map((s) => (
                    <button
                      key={s.id}
                      type="button"
                      onClick={() => setSelectedSos(s)}
                      className="w-full text-left p-2.5 rounded-xl border border-[#D8DEE8] hover:border-blue-300 hover:bg-blue-50/40 text-xs cursor-pointer"
                    >
                      <div className="flex justify-between">
                        <span className="font-bold text-[#172033]">{s.request_number}</span>
                        <StatusBadge status={s.priority} />
                      </div>
                      <p className="text-[11px] text-[#5B6475] mt-0.5">
                        {s.location_name || `${s.latitude}, ${s.longitude}`} {s.distance_km !== null ? `· ${s.distance_km} km` : ''}
                      </p>
                    </button>
                  ))}
                </div>
              )}
            </div>
          )}

          {mapData?.recommendations?.length > 0 && (
            <div className="border-t border-slate-100 pt-3">
              <p className="text-xs font-bold text-[#172033] mb-1.5 flex items-center gap-1">
                <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
                Sent Recommendations ({mapData.recommendations.length})
              </p>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
