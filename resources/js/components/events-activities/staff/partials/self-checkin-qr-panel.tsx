import { useQuery } from '@tanstack/react-query';
import { Alert, Button, Modal, QRCode, Spin } from 'antd';
import axios from 'axios';
import { Expand, MapPin, ShieldCheck, Smartphone } from 'lucide-react';
import { useEffect, useState } from 'react';

type TokenResponse = {
  success: boolean;
  payload: string;
  expires_in: number;
};

type Props = {
  /** e.g. `/staff/events-activities/3/attendance` or the admin equivalent */
  attendanceBaseUrl: string;
  activityTitle: string;
  venueName?: string | null;
  /** Whether the event has a venue map pin, which turns on the distance check. */
  hasVenuePin?: boolean;
  checkinRadiusMeters?: number | null;
};

/**
 * Displays the rotating event QR that youth scan from their own phones to
 * check themselves in. The code is re-issued by the server every 30 seconds,
 * so a photo of it shared outside the venue stops working quickly.
 */
export default function SelfCheckinQrPanel({
  attendanceBaseUrl,
  activityTitle,
  venueName,
  hasVenuePin = false,
  checkinRadiusMeters,
}: Props) {
  const [fullscreen, setFullscreen] = useState(false);
  const [secondsLeft, setSecondsLeft] = useState<number | null>(null);

  const { data, error, refetch } = useQuery({
    queryKey: ['self-checkin-token', attendanceBaseUrl],
    queryFn: async () => (await axios.get<TokenResponse>(`${attendanceBaseUrl}/self-checkin-token`)).data,
    // Fetch the next code right after the current window rolls over.
    refetchInterval: (query) => ((query.state.data?.expires_in ?? 5) + 1) * 1000,
    refetchIntervalInBackground: true,
    gcTime: 0,
    retry: 1,
  });

  // Local countdown so staff can see when the code changes.
  useEffect(() => {
    if (!data) return;
    setSecondsLeft(data.expires_in);
    const timer = window.setInterval(() => {
      setSecondsLeft((s) => (s === null ? s : Math.max(0, s - 1)));
    }, 1000);
    return () => window.clearInterval(timer);
  }, [data]);

  const errorMessage = axios.isAxiosError<{ message?: string }>(error)
    ? error.response?.data?.message || 'Unable to load the check-in QR code.'
    : error
      ? 'Unable to load the check-in QR code.'
      : null;

  const renderQr = (size: number) =>
    data?.payload ? (
      <QRCode value={data.payload} size={size} errorLevel="M" bordered={false} />
    ) : (
      <div className="flex items-center justify-center" style={{ width: size, height: size }}>
        <Spin />
      </div>
    );

  if (errorMessage) {
    return (
      <Alert
        type="warning"
        showIcon
        message={errorMessage}
        action={
          <Button size="small" onClick={() => refetch()}>
            Retry
          </Button>
        }
      />
    );
  }

  return (
    <div className="flex flex-col items-center gap-4">
      <div className="rounded-2xl border-2 border-slate-200 bg-white p-4">{renderQr(240)}</div>

      <p className="text-xs font-semibold text-slate-600">
        Code refreshes in <span className="font-mono text-slate-900">{secondsLeft ?? '—'}s</span>
      </p>

      <ul className="w-full space-y-1.5 rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
        <li className="flex items-start gap-2">
          <Smartphone className="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-700" />
          Youth open <b>Events &amp; Activities → Scan Attendance QR</b> on their phone and scan this code.
        </li>
        <li className="flex items-start gap-2">
          <MapPin className="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-700" />
          {hasVenuePin ? (
            <span>
              Their location is recorded, and they must be within <b>{checkinRadiusMeters ?? 200} m</b> of the venue pin.
            </span>
          ) : (
            <span>
              Their location is recorded. <b>No venue pin is set</b>, so distance from the venue is not checked. Edit the
              event to add one.
            </span>
          )}
        </li>
        <li className="flex items-start gap-2">
          <ShieldCheck className="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-700" />
          Only youth with an approved sign-up can check in. The code changes every 30 seconds.
        </li>
      </ul>

      <Button icon={<Expand className="h-3.5 w-3.5" />} onClick={() => setFullscreen(true)} className="text-xs font-semibold">
        Show full screen (for projector / TV)
      </Button>

      <Modal open={fullscreen} onCancel={() => setFullscreen(false)} footer={null} width="100vw" centered destroyOnHidden>
        <div className="flex flex-col items-center gap-4 py-6 text-center">
          <p className="text-xs font-bold tracking-widest text-emerald-700 uppercase">Scan to check in</p>
          <h2 className="text-2xl font-extrabold text-slate-900 sm:text-3xl">{activityTitle}</h2>
          {venueName && <p className="text-sm text-slate-500">{venueName}</p>}
          <div className="rounded-3xl border-2 border-slate-200 bg-white p-6">
            {renderQr(Math.min(520, typeof window !== 'undefined' ? window.innerHeight - 320 : 420))}
          </div>
          <p className="text-sm text-slate-600">
            Open <b>Events &amp; Activities → Scan Attendance QR</b> in the MYDO youth portal. Code refreshes in{' '}
            <span className="font-mono font-bold text-slate-900">{secondsLeft ?? '—'}s</span>
          </p>
        </div>
      </Modal>
    </div>
  );
}
