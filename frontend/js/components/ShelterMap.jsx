import React from 'react';
import { CircleMarker, MapContainer, Popup, TileLayer } from 'react-leaflet';

function coordinatesFor(shelter) {
  const latitude = Number(shelter.latitude);
  const longitude = Number(shelter.longitude);
  return Number.isFinite(latitude) && Number.isFinite(longitude)
    && latitude >= -90 && latitude <= 90
    && longitude >= -180 && longitude <= 180
    ? [latitude, longitude]
    : null;
}

export function ShelterMap({ shelters = [], className = 'h-80' }) {
  const markers = shelters
    .map((shelter) => ({ shelter, position: coordinatesFor(shelter) }))
    .filter((entry) => entry.position);

  if (markers.length === 0) {
    return (
      <div className={`${className} flex items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-500`}>
        Add latitude and longitude to shelters to show their locations on the map.
      </div>
    );
  }

  const center = [
    markers.reduce((total, marker) => total + marker.position[0], 0) / markers.length,
    markers.reduce((total, marker) => total + marker.position[1], 0) / markers.length,
  ];

  return (
    <MapContainer center={center} zoom={7} scrollWheelZoom className={`${className} w-full rounded-xl`}>
      <TileLayer
        attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
      />
      {markers.map(({ shelter, position }) => {
        const capacity = Number(shelter.capacity) || 0;
        const occupancy = Number(shelter.current_occupancy) || 0;
        const full = capacity > 0 && occupancy >= capacity;
        return (
          <CircleMarker
            key={shelter.shelter_id}
            center={position}
            radius={10}
            pathOptions={{
              color: full ? '#be123c' : '#047857',
              fillColor: full ? '#f43f5e' : '#10b981',
              fillOpacity: 0.9,
            }}
          >
            <Popup>
              <strong>{shelter.shelter_name}</strong>
              <br />
              {shelter.area}
              <br />
              Occupancy: {occupancy} / {capacity || 'unknown'}
              {full ? ' · Full' : ' · Available'}
            </Popup>
          </CircleMarker>
        );
      })}
    </MapContainer>
  );
}

export default ShelterMap;
