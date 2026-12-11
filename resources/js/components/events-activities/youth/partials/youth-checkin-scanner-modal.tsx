import QrScanner from '@/components/events-activities/staff/partials/qr-scanner';
import { Alert, Button, Modal, Spin } from 'antd';
import axios from 'axios';
import { CalendarCheck2, CheckCircle2, LocateFixed, MapPin, RefreshCw, ScanLine } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

/** Must match ActivityCheckinTokenService::PREFIX */
const CHECKIN_QR_PREFIX = 'MYDO-CHECKIN:';

type Props = {
  open: boolean;
  onClose: () => void;
  /** Called after a successful check-in, e.g. to reload the youth's activities. */
  onCheckedIn?: () => void;
};

type LocationState =
  | { status: 'locating' }
  | { status: 'ready'; accuracy: number }
  | { status: 'error'; message: string };

type CheckinResult = {
  activity_title: string;
  venue_name?: string | null;
  attended_at?: string | null;
};

const geolocationErrorMessage = (err: GeolocationPositionError) => {
  if (err.code === err.PERMISSION_DENIED) {
    return 'Location access was denied. Your location is required to check in. Please allow location access for this site in your browser settings, then try again.';
  }
  if (err.code === err.TIMEOUT) {
    return 'Getting your location took too long. Move to an open area or turn on GPS, then try again.';
  }
  return 'Unable to get your location. Please turn on location / GPS and try again.';
};

/**
 * Youth-side scanner for the rotating event QR displayed by MYDO staff.
 * Location is required: it is captured before scanning and sent with the check-in.
 */
export default function YouthCheckinScannerModal({ open, onClose, onCheckedIn }: Props) {
  const [location, setLocation] = useState<LocationState>({ status: 'locating' });
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<CheckinResult | null>(null);

  // Latest position and in-flight flag live in refs: the scanner calls onScan
  // from its own animation loop.
  const positionRef = useRef<GeolocationPosition | null>(null);
  const submittingRef = useRef(false);
  const watchIdRef = useRef<number | null>(null);

  const stopWatching = () => {
    if (watchIdRef.current !== null && navigator.geolocation) {
      navigator.geolocation.clearWatch(watchIdRef.current);
    }
    watchIdRef.current = null;
  };

  const startWatching = useCallback(() => {
    stopWatching();
    positionRef.current = null;

    if (!window.isSecureContext || !navigator.geolocation) {
      setLocation({
        status: 'error',
        message: 'Location is not available on this browser or connection. Please open the youth portal over HTTPS.',
      });
      return;
    }

    setLocation({ status: 'locating' });
    watchIdRef.current = navigator.geolocation.watchPosition(
      (pos) => {
        positionRef.current = pos;
        setLocation({ status: 'ready', accuracy: pos.coords.accuracy });
      },
      (err) => {
        // Keep using an earlier fix if we already have one.
        if (!positionRef.current) {
          setLocation({ status: 'error', message: geolocationErrorMessage(err) });
        }
      },
      { enableHighAccuracy: true, timeout: 20000, maximumAge: 15000 },
    );
  }, []);

  useEffect(() => {
    if (!open) return;
    setResult(null);
    setError(null);
    startWatching();
    return stopWatching;
  }, [open, startWatching]);

  const handleScan = async (code: string) => {
    if (submittingRef.current || result) return;

    if (!code.startsWith(CHECKIN_QR_PREFIX)) {
      setError('This is not an event attendance QR code. Please scan the QR code displayed by MYDO staff at the event.');
      return;
    }

    const pos = positionRef.current;
    if (!pos) {
      setError('Still getting your location. Please wait a moment and scan again.');
      return;
    }

    submittingRef.current = true;
    setSubmitting(true);
    setError(null);

    try {
      const response = await axios.post('/youth/services/events-activities/self-check-in', {
        token: code,
        latitude: pos.coords.latitude,
        longitude: pos.coords.longitude,
        accuracy: pos.coords.accuracy,
      });

      if (response.data?.success) {
        setResult(response.data.data);
        stopWatching();
        onCheckedIn?.();
      }
    } catch (err) {
      const data = axios.isAxiosError<{ message?: string; errors?: Record<string, string[]> }>(err)
        ? err.response?.data
        : undefined;
      const status = axios.isAxiosError(err) ? err.response?.status : undefined;

      setError(
        data?.errors?.duplicate?.[0] ||
          data?.errors?.location?.[0] ||
          data?.errors?.token?.[0] ||
          data?.errors?.latitude?.[0] ||
          (status === 429 ? 'Too many attempts. Please wait a minute and try again.' : undefined) ||
          data?.message ||
          'Unable to record your attendance. Please try again or approach MYDO staff.',
      );
    } finally {
      submittingRef.current = false;
      setSubmitting(false);
    }
  };

  const formatTime = (iso?: string | null) =>
    iso
      ? new Date(iso).toLocaleString('en-US', {
          dateStyle: 'medium',
          timeStyle: 'short',
          timeZone: 'Asia/Manila',
        })
      : '';

  return (
    <Modal
      open={open}
      onCancel={onClose}
      footer={null}
      centered
      destroyOnHidden
      title={
        <span className="inline-flex items-center gap-2">
          <ScanLine size={18} className="text-teal-700" /> Scan Attendance QR
        </span>
      }
    >
      {result ? (
        <div className="flex flex-col items-center gap-3 py-6 text-center">
          <CheckCircle2 className="h-14 w-14 text-emerald-600" />
          <h3 className="text-lg font-bold text-slate-900">You're checked in!</h3>
          <p className="text-sm font-semibold text-slate-800">{result.activity_title}</p>
          {result.venue_name && (
            <p className="inline-flex items-center gap-1 text-xs text-slate-500">
              <MapPin size={13} /> {result.venue_name}
            </p>
          )}
          <p className="inline-flex items-center gap-1 text-xs text-slate-500">
            <CalendarCheck2 size={13} /> {formatTime(result.attended_at)}
          </p>
          <Button type="primary" onClick={onClose} className="mt-2 !bg-teal-800 hover:!bg-teal-900">
            Done
          </Button>
        </div>
      ) : (
        <div className="space-y-4 py-2">
          <p className="text-sm text-slate-600">
            Point your camera at the attendance QR code shown by MYDO staff at the event. Your location will be recorded
            with your check-in.
          </p>

          {/* Location status */}
          {location.status === 'locating' && (
            <div className="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
              <Spin size="small" /> Getting your location…
            </div>
          )}
          {location.status === 'ready' && (
            <div className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">
              <LocateFixed size={14} /> Location ready (±{Math.round(location.accuracy)} m)
            </div>
          )}
          {location.status === 'error' && (
            <Alert
              type="error"
              showIcon
              message={location.message}
              action={
                <Button size="small" icon={<RefreshCw size={13} />} onClick={startWatching}>
                  Retry
                </Button>
              }
            />
          )}

          {error && <Alert type="warning" showIcon message={error} closable onClose={() => setError(null)} />}

          {location.status === 'ready' ? (
            <Spin spinning={submitting} tip="Checking you in…">
              <QrScanner disabled={submitting} onScan={handleScan} />
            </Spin>
          ) : (
            <p className="text-center text-xs text-slate-400">The camera will start once your location is ready.</p>
          )}
        </div>
      )}
    </Modal>
  );
}
