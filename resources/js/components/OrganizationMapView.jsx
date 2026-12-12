import React, { useEffect, useMemo, useState } from 'react';
import {
  Circle,
  CircleMarker,
  MapContainer,
  Popup,
  TileLayer,
  useMap,
} from 'react-leaflet';
import {
  AlertCircle,
  AlertTriangle,
  Eye,
  HeartHandshake,
  Home,
  Info,
  Layers,
  MapPin,
  Package,
  RefreshCw,
  ShieldAlert,
  Tent,
} from 'lucide-react';

const DEFAULT_CENTER = [12.9716, 77.5946];
const DEFAULT_ZOOM = 6;

const LAYER_CONFIG = [
  { key: 'camps', label: 'Relief Camps', color: '#6d28d9', icon: Tent },
  { key: 'shelters', label: 'Shelters', color: '#059669', icon: Home },
  { key: 'resources', label: 'Resources', color: '#d97706', icon: Package },
  { key: 'sos', label: 'SOS & Disasters', color: '#dc2626', icon: AlertTriangle },
  { key: 'volunteers', label: 'Volunteers', color: '#0284c7', icon: HeartHandshake },
];

function hasValidCoordinates(item) {
  const lat = Number(item?.latitude);
  const lng = Number(item?.longitude);
  return (
    item?.latitude !== null &&
    item?.latitude !== undefined &&
    item?.longitude !== undefined &&
    item?.longitude !== null &&
    Number.isFinite(lat) &&
    Number.isFinite(lng) &&
    lat >= -90 &&
    lat <= 90 &&
    lng >= -180 &&
    lng <= 180
  );
}

function FitMapBounds({ points }) {
  const map = useMap();

  useEffect(() => {
    if (!points || points.length === 0) {
      return;
    }
    if (points.length === 1) {
      map.setView(points[0], 12, { animate: true });
      return;
    }
    map.fitBounds(points, { padding: [36, 36], maxZoom: 13 });
  }, [map, points]);

  return null;
}

function formatMetric(value, suffix = '') {
  if (value === null || value === undefined || Number.isNaN(Number(value))) {
    return 'Not reported';
  }
  return `${Number(value).toLocaleString()}${suffix}`;
}

export function OrganizationMapView({
  mapData,
  organization,
  loading = false,
  error = null,
  onRetry,
}) {
  const [selectedLayer, setSelectedLayer] = useState('all');

  const filters = useMemo(
    () => ({
      camps: selectedLayer === 'all' || selectedLayer === 'camps',
      shelters: selectedLayer === 'all' || selectedLayer === 'shelters',
      resources: selectedLayer === 'all' || selectedLayer === 'resources',
      sos: selectedLayer === 'all' || selectedLayer === 'sos',
      volunteers: selectedLayer === 'all' || selectedLayer === 'volunteers',
    }),
    [selectedLayer]
  );

  const camps = useMemo(() => (Array.isArray(mapData?.camps) ? mapData.camps : []), [mapData]);
  const shelters = useMemo(() => (Array.isArray(mapData?.shelters) ? mapData.shelters : []), [mapData]);
  const resources = useMemo(() => (Array.isArray(mapData?.resources) ? mapData.resources : []), [mapData]);
  const disasterEvents = useMemo(
    () => (Array.isArray(mapData?.disaster_events) ? mapData.disaster_events : []),
    [mapData]
  );
  const sosRequests = useMemo(
    () => (Array.isArray(mapData?.sos_requests) ? mapData.sos_requests : []),
    [mapData]
  );
  const volunteers = useMemo(
    () => (Array.isArray(mapData?.volunteers) ? mapData.volunteers : []),
    [mapData]
  );

  const mappedCamps = useMemo(() => camps.filter(hasValidCoordinates), [camps]);
  const unmappedCamps = useMemo(() => camps.filter((c) => !hasValidCoordinates(c)), [camps]);

  const mappedShelters = useMemo(() => shelters.filter(hasValidCoordinates), [shelters]);
  const unmappedShelters = useMemo(() => shelters.filter((s) => !hasValidCoordinates(s)), [shelters]);

  const mappedResources = useMemo(() => resources.filter(hasValidCoordinates), [resources]);
  const unmappedResources = useMemo(() => resources.filter((r) => !hasValidCoordinates(r)), [resources]);

  const mappedEvents = useMemo(() => disasterEvents.filter(hasValidCoordinates), [disasterEvents]);
  const mappedSos = useMemo(() => sosRequests.filter(hasValidCoordinates), [sosRequests]);
  const unmappedSos = useMemo(() => sosRequests.filter((r) => !hasValidCoordinates(r)), [sosRequests]);

  const mappedVolunteers = useMemo(() => volunteers.filter(hasValidCoordinates), [volunteers]);
  const unmappedVolunteers = useMemo(() => volunteers.filter((v) => !hasValidCoordinates(v)), [volunteers]);

  const isCampsOnly = selectedLayer === 'camps';
  const isAllSelected = selectedLayer === 'all';

  const visiblePoints = useMemo(() => {
    const pts = [];
    if (filters.camps) {
      mappedCamps.forEach((c) => pts.push([Number(c.latitude), Number(c.longitude)]));
    }
    if (filters.shelters) {
      mappedShelters.forEach((s) => pts.push([Number(s.latitude), Number(s.longitude)]));
    }
    if (filters.sos) {
      mappedEvents.forEach((ev) => pts.push([Number(ev.latitude), Number(ev.longitude)]));
      mappedSos.forEach((req) => pts.push([Number(req.latitude), Number(req.longitude)]));
    }
    if (filters.volunteers) {
      mappedVolunteers.forEach((v) => pts.push([Number(v.latitude), Number(v.longitude)]));
    }
    return pts;
  }, [filters, mappedCamps, mappedShelters, mappedEvents, mappedSos, mappedVolunteers]);

  const layerCounts = {
    camps: { mapped: mappedCamps.length, total: camps.length },
    shelters: { mapped: mappedShelters.length, total: shelters.length },
    resources: { mapped: mappedResources.length, total: resources.length },
    sos: {
      mapped: mappedEvents.length + mappedSos.length,
      total: disasterEvents.length + sosRequests.length,
    },
    volunteers: { mapped: mappedVolunteers.length, total: volunteers.length },
  };

  const toggleFilter = (key) => {
    setSelectedLayer((prev) => (prev === key ? 'all' : key));
  };

  const selectCampsOnly = () => {
    setSelectedLayer('camps');
  };

  const selectAllLayers = () => {
    setSelectedLayer('all');
  };

  if (loading && !mapData) {
    return (
      <div className="bg-white border border-[#D8DEE8] rounded-2xl p-8 text-center space-y-3 shadow-xs">
        <RefreshCw className="w-6 h-6 text-blue-600 animate-spin mx-auto" />
        <p className="text-sm font-semibold text-[#172033]">Loading authorized map locations...</p>
        <p className="text-xs text-[#5B6475]">
          Fetching verified relief camps, shelters, and disaster coordinates for {organization?.name || 'your hub'}.
        </p>
      </div>
    );
  }

  if (error && !mapData) {
    return (
      <div className="bg-rose-50 border border-rose-200 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div className="flex items-start gap-3">
          <AlertCircle className="w-5 h-5 text-rose-600 shrink-0 mt-0.5" />
          <div>
            <h3 className="text-sm font-bold text-rose-900">Unable to load Organization Map View</h3>
            <p className="text-xs text-rose-700 mt-1">{error}</p>
          </div>
        </div>
        {onRetry && (
          <button
            type="button"
            onClick={onRetry}
            className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold transition cursor-pointer shrink-0"
          >
            Retry
          </button>
        )}
      </div>
    );
  }

  const anyFilterEnabled = Object.values(filters).some(Boolean);

  return (
    <div className="space-y-5 min-w-0">
      {/* Header & Read-only Scope Notice */}
      <div className="bg-white border border-[#D8DEE8] rounded-2xl p-5 shadow-xs space-y-4">
        <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
          <div>
            <div className="flex items-center gap-2">
              <MapPin className="w-4 h-4 text-blue-600 shrink-0" />
              <h2 className="text-base font-bold text-[#172033]">
                Organization Operations Map View
              </h2>
              <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                <Eye className="w-3 h-3" /> Read-Only View
              </span>
            </div>
            <p className="text-xs text-[#5B6475] mt-1">
              Visualizing authorized relief camps, shelters, disaster/SOS zones, and assigned personnel for{' '}
              <strong className="text-[#172033]">{organization?.name || 'your organization'}</strong>.
              Only records with verified coordinates are plotted.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={selectCampsOnly}
              className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer ${
                isCampsOnly
                  ? 'bg-violet-600 text-white border-violet-600 shadow-xs'
                  : 'bg-violet-50 text-violet-800 border-violet-200 hover:bg-violet-100'
              }`}
            >
              <Tent className="w-3.5 h-3.5" />
              <span>Camps Only ({mappedCamps.length})</span>
            </button>
            <button
              type="button"
              onClick={selectAllLayers}
              className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer ${
                isAllSelected
                  ? 'bg-blue-600 text-white border-blue-600 shadow-xs'
                  : 'bg-white text-[#5B6475] border-[#D8DEE8] hover:text-[#172033]'
              }`}
            >
              <Layers className="w-3.5 h-3.5" />
              <span>Show All Layers</span>
            </button>
          </div>
        </div>

        {/* Layer Filter Toggles (Unselected = Show All; Click one = Show Only That Layer) */}
        <div className="flex flex-wrap gap-2 pt-3 border-t border-[#F1F5F9]">
          {LAYER_CONFIG.map((layer) => {
            const Icon = layer.icon;
            const isSelected = selectedLayer === layer.key;
            const counts = layerCounts[layer.key];
            return (
              <button
                key={layer.key}
                type="button"
                onClick={() => toggleFilter(layer.key)}
                aria-pressed={isSelected}
                className={`inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer ${
                  isSelected
                    ? 'bg-slate-900 text-white border-slate-900 shadow-xs'
                    : 'bg-slate-50 text-[#172033] border-[#D8DEE8] hover:bg-slate-100'
                }`}
              >
                <span
                  className="w-2.5 h-2.5 rounded-full shrink-0"
                  style={{ backgroundColor: layer.color }}
                />
                <Icon className="w-3.5 h-3.5 shrink-0" />
                <span>{layer.label}</span>
                <span
                  className={`px-1.5 py-0.2 rounded-md text-[10px] font-bold ${
                    isSelected ? 'bg-white/20 text-white' : 'bg-white text-slate-600 border border-slate-200'
                  }`}
                >
                  {counts.mapped}/{counts.total}
                </span>
              </button>
            );
          })}
        </div>
      </div>

      {/* Main Responsive Map + Unmapped Location Summary */}
      <div className="grid grid-cols-1 xl:grid-cols-3 gap-5 min-w-0">
        {/* Interactive Map Card */}
        <div className="xl:col-span-2 bg-white border border-[#D8DEE8] rounded-2xl overflow-hidden shadow-xs flex flex-col min-w-0">
          <div className="relative h-[340px] sm:h-[440px] lg:h-[520px] w-full z-0">
            <MapContainer
              center={visiblePoints[0] || DEFAULT_CENTER}
              zoom={DEFAULT_ZOOM}
              scrollWheelZoom
              className="h-full w-full z-0"
            >
              <TileLayer
                attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
              />
              <FitMapBounds points={visiblePoints} />

              {/* 1. Relief Camps Layer */}
              {filters.camps &&
                mappedCamps.map((camp) => {
                  const isInactive = camp.activity_status === 'Inactive';
                  const isFull = String(camp.status || '').toUpperCase() === 'FULL';
                  return (
                    <CircleMarker
                      key={`camp-${camp.shelter_id}`}
                      center={[Number(camp.latitude), Number(camp.longitude)]}
                      radius={11}
                      pathOptions={{
                        color: isInactive ? '#475569' : isFull ? '#be123c' : '#5b21b6',
                        fillColor: isInactive ? '#94a3b8' : '#7c3aed',
                        fillOpacity: 0.9,
                        weight: 2.5,
                      }}
                    >
                      <Popup>
                        <div className="min-w-[210px] space-y-1.5 text-xs text-slate-800">
                          <div className="flex items-center justify-between gap-2">
                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-violet-100 text-violet-800">
                              Relief Camp
                            </span>
                            {camp.activity_status && (
                              <span
                                className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                  isInactive
                                    ? 'bg-slate-200 text-slate-700'
                                    : 'bg-emerald-100 text-emerald-800'
                                }`}
                              >
                                {camp.activity_status}
                                {camp.status ? ` · ${camp.status}` : ''}
                              </span>
                            )}
                          </div>
                          <p className="font-bold text-sm text-slate-900">{camp.simulation_code ? `[${camp.simulation_code}] ` : ''}{camp.camp_name}</p>
                          <p className="text-slate-600">
                            <strong>Location:</strong> {camp.location || 'Not reported'}
                          </p>
                          <div className="pt-1 border-t border-slate-100 space-y-0.5">
                            <p>
                              <strong>Current Occupancy:</strong> {formatMetric(camp.current_occupancy)}
                            </p>
                            <p>
                              <strong>Total Capacity:</strong> {formatMetric(camp.total_capacity)}
                            </p>
                            <p className="font-semibold text-violet-800">
                              <strong>Available Capacity:</strong> {formatMetric(camp.available_capacity)}
                            </p>
                          </div>
                        </div>
                      </Popup>
                    </CircleMarker>
                  );
                })}

              {/* 2. Shelters Layer */}
              {filters.shelters &&
                mappedShelters.map((shelter) => {
                  const statusUpper = String(shelter.status || '').toUpperCase();
                  const isFullOrClosed = statusUpper === 'FULL' || statusUpper === 'CLOSED';
                  return (
                    <CircleMarker
                      key={`shelter-${shelter.shelter_id}`}
                      center={[Number(shelter.latitude), Number(shelter.longitude)]}
                      radius={9}
                      pathOptions={{
                        color: isFullOrClosed ? '#be123c' : '#047857',
                        fillColor: isFullOrClosed ? '#f43f5e' : '#10b981',
                        fillOpacity: 0.85,
                        weight: 2,
                      }}
                    >
                      <Popup>
                        <div className="min-w-[200px] space-y-1.5 text-xs text-slate-800">
                          <div className="flex items-center justify-between gap-2">
                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                              Shelter
                            </span>
                            {shelter.status && (
                              <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                                {shelter.status}
                              </span>
                            )}
                          </div>
                          <p className="font-bold text-sm text-slate-900">{shelter.shelter_name}</p>
                          <p className="text-slate-600">
                            <strong>Area:</strong> {shelter.area || 'Not reported'}
                          </p>
                          <div className="pt-1 border-t border-slate-100 space-y-0.5">
                            <p>
                              <strong>Occupancy:</strong> {formatMetric(shelter.current_occupancy)} /{' '}
                              {formatMetric(shelter.capacity)}
                            </p>
                            <p className="font-semibold text-emerald-800">
                              <strong>Available Capacity:</strong> {formatMetric(shelter.available_capacity)}
                            </p>
                          </div>
                        </div>
                      </Popup>
                    </CircleMarker>
                  );
                })}

              {/* 3. SOS & Disaster Zones Layer (Strictly Read-Only, Zero PII) */}
              {filters.sos &&
                mappedEvents.map((ev) => (
                  <React.Fragment key={`event-${ev.id}`}>
                    {ev.radius_km && ev.radius_km > 0 && (
                      <Circle
                        center={[Number(ev.latitude), Number(ev.longitude)]}
                        radius={Number(ev.radius_km) * 1000}
                        pathOptions={{
                          color: '#dc2626',
                          fillColor: '#ef4444',
                          fillOpacity: 0.08,
                          weight: 1,
                          dashArray: '4 4',
                        }}
                      />
                    )}
                    <CircleMarker
                      center={[Number(ev.latitude), Number(ev.longitude)]}
                      radius={10}
                      pathOptions={{
                        color: '#991b1b',
                        fillColor: '#ef4444',
                        fillOpacity: 0.88,
                        weight: 2,
                      }}
                    >
                      <Popup>
                        <div className="min-w-[210px] space-y-1.5 text-xs text-slate-800">
                          <div className="flex items-center justify-between gap-2">
                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">
                              Disaster Zone
                            </span>
                            {ev.severity && (
                              <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                {ev.severity}
                              </span>
                            )}
                          </div>
                          <p className="font-bold text-sm text-slate-900">{ev.title}</p>
                          <p>
                            <strong>Type:</strong> {ev.type || 'Emergency'} · <strong>Status:</strong>{' '}
                            {ev.status || 'Active'}
                          </p>
                          <p>
                            <strong>Location:</strong> {ev.location_name || 'Not reported'}
                          </p>
                          {ev.affected_population !== null && (
                            <p>
                              <strong>Affected Population:</strong>{' '}
                              {Number(ev.affected_population).toLocaleString()}
                            </p>
                          )}
                        </div>
                      </Popup>
                    </CircleMarker>
                  </React.Fragment>
                ))}

              {filters.sos &&
                mappedSos.map((req) => (
                  <CircleMarker
                    key={`sos-${req.id}`}
                    center={[Number(req.latitude), Number(req.longitude)]}
                    radius={7}
                    pathOptions={{
                      color: '#c2410c',
                      fillColor: '#f97316',
                      fillOpacity: 0.9,
                      weight: 2,
                    }}
                  >
                    <Popup>
                      <div className="min-w-[200px] space-y-1 text-xs text-slate-800">
                        <div className="flex items-center justify-between gap-2">
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-orange-100 text-orange-800">
                            Authorized SOS
                          </span>
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 uppercase">
                            {req.priority || 'normal'}
                          </span>
                        </div>
                        <p className="font-bold text-sm text-slate-900">
                          {req.simulation_code ? `[${req.simulation_code}] ` : ''}{req.request_number || `SOS #${req.id}`}
                        </p>
                        <p>
                          <strong>Need:</strong> {req.request_type}
                        </p>
                        <p>
                          <strong>Location:</strong> {req.location_name}
                        </p>
                        <p>
                          <strong>Status:</strong> {req.status} · <strong>People:</strong>{' '}
                          {formatMetric(req.people_affected)}
                        </p>
                        <p className="text-[10px] text-slate-500 pt-1 border-t border-slate-100">
                          Read-only location (linked via{' '}
                          {req.coordinate_source === 'shelter' ? 'assigned shelter' : 'disaster zone'}).
                        </p>
                      </div>
                    </Popup>
                  </CircleMarker>
                ))}

              {/* 4. Volunteers Layer (Only static camp-linked volunteers, no live GPS) */}
              {filters.volunteers &&
                mappedVolunteers.map((vol) => (
                  <CircleMarker
                    key={`vol-${vol.volunteer_id}`}
                    center={[Number(vol.latitude), Number(vol.longitude)]}
                    radius={7}
                    pathOptions={{
                      color: '#0369a1',
                      fillColor: '#0ea5e9',
                      fillOpacity: 0.9,
                      weight: 2,
                    }}
                  >
                    <Popup>
                      <div className="min-w-[200px] space-y-1 text-xs text-slate-800">
                        <div className="flex items-center justify-between gap-2">
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">
                            Volunteer
                          </span>
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                            {vol.assignment_status || (vol.is_available ? 'available' : 'busy')}
                          </span>
                        </div>
                        <p className="font-bold text-sm text-slate-900">{vol.volunteer_code ? `[${vol.volunteer_code}] ` : ''}{vol.name}</p>
                        <p>
                          <strong>Assigned Camp:</strong> {vol.shelter_name || vol.assigned_area}
                        </p>
                        {vol.skills && (
                          <p>
                            <strong>Skills:</strong> {vol.skills}
                          </p>
                        )}
                        {vol.current_activity && (
                          <p>
                            <strong>Activity:</strong> {vol.current_activity}
                          </p>
                        )}
                        <p className="text-[10px] text-slate-500 pt-1 border-t border-slate-100">
                          Static camp assignment (no live GPS tracking).
                        </p>
                      </div>
                    </Popup>
                  </CircleMarker>
                ))}
            </MapContainer>

            {/* Friendly Empty State Overlay when 0 markers match current filters */}
            {visiblePoints.length === 0 && (
              <div className="absolute inset-0 z-[400] bg-white/85 backdrop-blur-xs flex items-center justify-center p-6 pointer-events-auto">
                <div className="max-w-md text-center space-y-2.5 bg-white border border-[#D8DEE8] rounded-2xl p-5 shadow-md">
                  <MapPin className="w-7 h-7 text-slate-400 mx-auto" />
                  <h3 className="text-sm font-bold text-[#172033]">
                    {anyFilterEnabled
                      ? 'No coordinate-backed markers for the selected layers'
                      : 'No map layers selected'}
                  </h3>
                  <p className="text-xs text-[#5B6475]">
                    {anyFilterEnabled
                      ? 'Selected records either use text-only locations (such as warehouse resources) or do not yet have latitude/longitude coordinates. See the location summary panel for details.'
                      : 'Enable one or more layer filters above (such as Relief Camps or Shelters) to view markers on the map.'}
                  </p>
                </div>
              </div>
            )}
          </div>

          {/* Map Legend */}
          <div className="px-4 py-3 bg-[#F7F9FC] border-t border-[#D8DEE8] flex flex-wrap items-center gap-x-5 gap-y-2 text-[11px] text-[#5B6475]">
            <span className="font-bold text-[#172033] uppercase tracking-wider text-[10px]">
              Map Legend:
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="w-3 h-3 rounded-full bg-violet-600 border-2 border-violet-900" />
              Active Relief Camp
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="w-3 h-3 rounded-full bg-slate-400 border-2 border-slate-600" />
              Inactive Camp
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="w-3 h-3 rounded-full bg-emerald-500 border-2 border-emerald-700" />
              Open Shelter
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="w-3 h-3 rounded-full bg-rose-500 border-2 border-rose-800" />
              Full Shelter / Disaster Zone
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="w-2.5 h-2.5 rounded-full bg-orange-500 border border-orange-800" />
              Linked SOS (Read-Only)
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="w-2.5 h-2.5 rounded-full bg-sky-500 border border-sky-800" />
              Assigned Volunteer
            </span>
          </div>
        </div>

        {/* Side Panel: Text-Only & Unmapped Locations */}
        <div className="bg-white border border-[#D8DEE8] rounded-2xl p-5 shadow-xs space-y-4 flex flex-col min-w-0">
          <div className="flex items-start gap-2.5 pb-3 border-b border-[#F1F5F9]">
            <Info className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
            <div>
              <h3 className="text-sm font-bold text-[#172033]">Locations Without Map Coordinates</h3>
              <p className="text-[11px] text-[#5B6475] mt-0.5">
                Records stored with text areas or warehouses only. Coordinates are never fabricated.
              </p>
            </div>
          </div>

          <div className="space-y-4 overflow-y-auto max-h-[430px] pr-1 text-xs">
            {/* Camps missing coordinates */}
            {filters.camps && unmappedCamps.length > 0 && (
              <div className="space-y-2">
                <p className="font-bold text-violet-800 uppercase text-[10px] tracking-wider">
                  Relief Camps Missing Coordinates ({unmappedCamps.length})
                </p>
                {unmappedCamps.map((camp) => (
                  <div key={`unmapped-camp-${camp.shelter_id}`} className="p-2.5 rounded-xl bg-violet-50/50 border border-violet-100">
                    <p className="font-semibold text-[#172033]">{camp.camp_name}</p>
                    <p className="text-[11px] text-[#5B6475]">
                      {camp.location || 'No area'} · Available: {formatMetric(camp.available_capacity)}
                    </p>
                  </div>
                ))}
              </div>
            )}

            {/* Shelters missing coordinates */}
            {filters.shelters && unmappedShelters.length > 0 && (
              <div className="space-y-2">
                <p className="font-bold text-emerald-800 uppercase text-[10px] tracking-wider">
                  Shelters Missing Coordinates ({unmappedShelters.length})
                </p>
                {unmappedShelters.map((s) => (
                  <div key={`unmapped-shelter-${s.shelter_id}`} className="p-2.5 rounded-xl bg-emerald-50/50 border border-emerald-100">
                    <p className="font-semibold text-[#172033]">{s.shelter_name}</p>
                    <p className="text-[11px] text-[#5B6475]">
                      {s.area || 'No area'} · Available: {formatMetric(s.available_capacity)}
                    </p>
                  </div>
                ))}
              </div>
            )}

            {/* Resources (text warehouse locations) */}
            {filters.resources && (
              <div className="space-y-2">
                <p className="font-bold text-amber-800 uppercase text-[10px] tracking-wider">
                  Resource Warehouses — Text Only ({unmappedResources.length})
                </p>
                {unmappedResources.length === 0 ? (
                  <p className="text-[11px] text-[#5B6475]">No unmapped warehouse resources.</p>
                ) : (
                  unmappedResources.map((res) => (
                    <div key={`res-${res.resource_id}`} className="p-2.5 rounded-xl bg-amber-50/60 border border-amber-100">
                      <div className="flex items-center justify-between gap-2">
                        <p className="font-semibold text-[#172033] truncate">{res.item_name}</p>
                        <span className="font-bold text-amber-900 shrink-0">
                          {formatMetric(res.quantity_available)} {res.unit || 'units'}
                        </span>
                      </div>
                      <p className="text-[11px] text-[#5B6475] mt-0.5">
                        Warehouse: {res.warehouse_location || 'Not specified'}
                      </p>
                    </div>
                  ))
                )}
              </div>
            )}

            {/* Unmapped SOS requests */}
            {filters.sos && unmappedSos.length > 0 && (
              <div className="space-y-2">
                <p className="font-bold text-rose-800 uppercase text-[10px] tracking-wider">
                  SOS Requests (Text Location Only) ({unmappedSos.length})
                </p>
                {unmappedSos.map((req) => (
                  <div key={`unmapped-sos-${req.id}`} className="p-2.5 rounded-xl bg-rose-50/60 border border-rose-100">
                    <div className="flex items-center justify-between gap-2">
                      <p className="font-semibold text-[#172033]">
                        {req.request_number || `SOS #${req.id}`}
                      </p>
                      <span className="text-[10px] font-bold uppercase text-rose-700">{req.priority}</span>
                    </div>
                    <p className="text-[11px] text-[#5B6475] mt-0.5">
                      {req.request_type} · {req.location_name || 'No location text'}
                    </p>
                  </div>
                ))}
              </div>
            )}

            {/* Unmapped Volunteers */}
            {filters.volunteers && unmappedVolunteers.length > 0 && (
              <div className="space-y-2">
                <p className="font-bold text-sky-800 uppercase text-[10px] tracking-wider">
                  Volunteers — Area Text Only ({unmappedVolunteers.length})
                </p>
                {unmappedVolunteers.map((vol) => (
                  <div key={`unmapped-vol-${vol.volunteer_id}`} className="p-2.5 rounded-xl bg-sky-50/60 border border-sky-100">
                    <p className="font-semibold text-[#172033]">{vol.name}</p>
                    <p className="text-[11px] text-[#5B6475]">
                      Area: {vol.assigned_area || 'Unassigned'} · {vol.assignment_status || 'available'}
                    </p>
                  </div>
                ))}
              </div>
            )}

            {unmappedCamps.length === 0 &&
              unmappedShelters.length === 0 &&
              (!filters.resources || unmappedResources.length === 0) &&
              (!filters.sos || unmappedSos.length === 0) &&
              (!filters.volunteers || unmappedVolunteers.length === 0) && (
                <div className="py-6 text-center text-[#5B6475] space-y-1">
                  <ShieldAlert className="w-5 h-5 text-emerald-600 mx-auto" />
                  <p className="font-medium text-[#172033]">All visible records are mapped</p>
                  <p className="text-[11px]">No unmapped items for your active filters.</p>
                </div>
              )}
          </div>
        </div>
      </div>
    </div>
  );
}

export default OrganizationMapView;
