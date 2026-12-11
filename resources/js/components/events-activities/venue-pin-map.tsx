import 'leaflet/dist/leaflet.css';

import L from 'leaflet';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';
import { useEffect } from 'react';
import { Circle, MapContainer, Marker, TileLayer, useMap, useMapEvents } from 'react-leaflet';

// Bundlers rename Leaflet's default marker images, so point the icon at the imported URLs.
const markerIconDefault = L.icon({
  iconUrl: markerIcon,
  iconRetinaUrl: markerIcon2x,
  shadowUrl: markerShadow,
  iconSize: [25, 41],
  iconAnchor: [12, 41],
  shadowSize: [41, 41],
});

export type VenuePin = { lat: number; lng: number };

/** Used when no pin is set yet: Dumingag, Zamboanga del Sur (town proper). */
const DEFAULT_CENTER: VenuePin = { lat: 8.1556, lng: 123.3442 };

type Props = {
  pin: VenuePin | null;
  radiusMeters: number;
  /** Bumped by the parent when the pin should be brought into view (search / my location). */
  focusKey: number;
  disabled?: boolean;
  onChange: (pin: VenuePin) => void;
};

function ClickToPlace({ disabled, onChange }: { disabled?: boolean; onChange: (pin: VenuePin) => void }) {
  useMapEvents({
    click: (e) => {
      if (!disabled) onChange({ lat: e.latlng.lat, lng: e.latlng.lng });
    },
  });
  return null;
}

function FocusOnPin({ pin, focusKey }: { pin: VenuePin | null; focusKey: number }) {
  const map = useMap();
  useEffect(() => {
    if (pin && focusKey > 0) map.flyTo([pin.lat, pin.lng], Math.max(map.getZoom(), 17), { duration: 0.6 });
    // Only react to explicit focus requests, not every drag.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [focusKey]);
  return null;
}

/** Leaflet / OpenStreetMap map: click to drop the venue pin, drag to adjust. */
export default function VenuePinMap({ pin, radiusMeters, focusKey, disabled, onChange }: Props) {
  const center = pin ?? DEFAULT_CENTER;

  return (
    <MapContainer
      center={[center.lat, center.lng]}
      zoom={pin ? 17 : 13}
      scrollWheelZoom
      className="h-80 w-full rounded-xl border border-stone-200"
    >
      <TileLayer
        attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
      />
      <ClickToPlace disabled={disabled} onChange={onChange} />
      <FocusOnPin pin={pin} focusKey={focusKey} />
      {pin && (
        <>
          <Marker
            position={[pin.lat, pin.lng]}
            icon={markerIconDefault}
            draggable={!disabled}
            eventHandlers={{
              dragend: (e) => {
                const { lat, lng } = (e.target as L.Marker).getLatLng();
                onChange({ lat, lng });
              },
            }}
          />
          <Circle
            center={[pin.lat, pin.lng]}
            radius={radiusMeters}
            pathOptions={{ color: '#047857', fillColor: '#10b981', fillOpacity: 0.12, weight: 2 }}
          />
        </>
      )}
    </MapContainer>
  );
}
