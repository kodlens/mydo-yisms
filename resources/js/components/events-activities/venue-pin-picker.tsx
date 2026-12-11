import { App, Button, Input, List, Spin } from 'antd';
import { Crosshair, MapPin, Search, Trash2 } from 'lucide-react';
import { lazy, Suspense, useState } from 'react';
import type { VenuePin } from './venue-pin-map';

// Leaflet needs `window`, so the map is loaded only in the browser (keeps SSR safe).
const VenuePinMap = lazy(() => import('./venue-pin-map'));

export type { VenuePin };

type SearchResult = { display_name: string; lat: string; lon: string };

type Props = {
  /** Controlled by antd Form.Item */
  value?: VenuePin | null;
  onChange?: (pin: VenuePin | null) => void;
  radiusMeters?: number | null;
  /** Pre-fills the search box, e.g. with the venue address. */
  suggestedQuery?: string;
  disabled?: boolean;
};

/**
 * Venue location picker for the event form: search an address, use the device's
 * current location, or click / drag the pin on the map. The circle shows the
 * self check-in radius.
 */
export default function VenuePinPicker({ value = null, onChange, radiusMeters, suggestedQuery, disabled }: Props) {
  const { message } = App.useApp();
  const [focusKey, setFocusKey] = useState(0);
  const [query, setQuery] = useState('');
  const [searching, setSearching] = useState(false);
  const [results, setResults] = useState<SearchResult[] | null>(null);
  const [locating, setLocating] = useState(false);

  const setPin = (pin: VenuePin | null, focus = false) => {
    onChange?.(pin ? { lat: Number(pin.lat.toFixed(7)), lng: Number(pin.lng.toFixed(7)) } : null);
    if (focus) setFocusKey((k) => k + 1);
  };

  const search = async (text: string) => {
    const q = text.trim();
    if (!q) return;
    setSearching(true);
    setResults(null);
    try {
      // OpenStreetMap Nominatim geocoder (free, no key). Limited to the Philippines.
      const params = new URLSearchParams({ q, format: 'json', limit: '5', countrycodes: 'ph' });
      const res = await fetch(`https://nominatim.openstreetmap.org/search?${params}`, {
        headers: { Accept: 'application/json' },
      });
      if (!res.ok) throw new Error(String(res.status));
      setResults((await res.json()) as SearchResult[]);
    } catch {
      message.error('Address search is unavailable right now. Click on the map to place the pin instead.');
    } finally {
      setSearching(false);
    }
  };

  const useMyLocation = () => {
    if (!navigator.geolocation || !window.isSecureContext) {
      message.error('Location is not available on this browser or connection (HTTPS required).');
      return;
    }
    setLocating(true);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setLocating(false);
        setPin({ lat: pos.coords.latitude, lng: pos.coords.longitude }, true);
      },
      () => {
        setLocating(false);
        message.error('Unable to get your current location. Please allow location access or place the pin manually.');
      },
      { enableHighAccuracy: true, timeout: 15000 },
    );
  };

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap gap-2">
        <Input.Search
          className="min-w-60 flex-1"
          placeholder={suggestedQuery ? `Search e.g. “${suggestedQuery}”` : 'Search a place or address'}
          value={query}
          onChange={(e) => setQuery(e.target.value)}
          onSearch={(text) => search(text || suggestedQuery || '')}
          enterButton={<Search size={14} />}
          loading={searching}
          disabled={disabled}
        />
        <Button icon={<Crosshair size={14} />} onClick={useMyLocation} loading={locating} disabled={disabled}>
          Use my current location
        </Button>
        {value && (
          <Button danger icon={<Trash2 size={14} />} onClick={() => setPin(null)} disabled={disabled}>
            Remove pin
          </Button>
        )}
      </div>

      {results && (
        <List
          size="small"
          bordered
          className="rounded-lg bg-white"
          locale={{ emptyText: 'No places found. Try a shorter search, or click on the map.' }}
          dataSource={results}
          renderItem={(item) => (
            <List.Item
              className="cursor-pointer hover:bg-stone-50"
              onClick={() => {
                setPin({ lat: Number(item.lat), lng: Number(item.lon) }, true);
                setResults(null);
              }}
            >
              <span className="inline-flex items-start gap-2 text-xs">
                <MapPin size={13} className="mt-0.5 shrink-0 text-emerald-700" />
                {item.display_name}
              </span>
            </List.Item>
          )}
        />
      )}

      <Suspense
        fallback={
          <div className="flex h-80 items-center justify-center rounded-xl border border-stone-200 bg-stone-50">
            <Spin />
          </div>
        }
      >
        <VenuePinMap
          pin={value}
          radiusMeters={radiusMeters || 200}
          focusKey={focusKey}
          disabled={disabled}
          onChange={(pin) => setPin(pin)}
        />
      </Suspense>

      <p className="text-xs text-stone-500">
        {value ? (
          <>
            Pin at{' '}
            <span className="font-mono">
              {value.lat.toFixed(6)}, {value.lng.toFixed(6)}
            </span>
            . Drag the pin to adjust. Youth self check-ins must be within the green circle.
          </>
        ) : (
          'No pin yet. Click on the map to place it. Without a pin, youth locations are recorded but not checked against the venue.'
        )}
      </p>
    </div>
  );
}
