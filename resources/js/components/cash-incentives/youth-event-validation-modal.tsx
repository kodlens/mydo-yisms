import { YouthEventAttendanceResponse, YouthEventParticipation } from '@/types/cash-incentive';
import { useQuery } from '@tanstack/react-query';
import { Alert, Button, Modal, Table, Tag } from 'antd';
import axios from 'axios';
import { CalendarCheck2, CalendarClock, CalendarX2, ListChecks, MapPin, Plus } from 'lucide-react';

type Props = {
  open: boolean;
  onClose: () => void;
  /** e.g. route('staff.cash-incentives.youth.event-attendance', [programId, youthId]) */
  url: string | null;
  youthName?: string;
  /** Optional shortcut to add the youth to the program from the modal. */
  onSelect?: () => void;
  selectDisabled?: boolean;
  selectLoading?: boolean;
  /** Button text; defaults to "Add to Program". */
  selectLabel?: string;
};

const RESULT_TAG: Record<YouthEventParticipation['result'], { color: string; label: string }> = {
  attended: { color: 'green', label: 'Attended' },
  missed: { color: 'red', label: 'Did not attend' },
  upcoming: { color: 'blue', label: 'Upcoming' },
  not_confirmed: { color: 'default', label: 'Sign-up not approved' },
  event_cancelled: { color: 'default', label: 'Event cancelled' },
};

const METHOD_LABEL: Record<string, string> = {
  qr: 'QR scan by staff',
  manual: 'Manual entry by staff',
  self_qr: 'Self check-in',
};

const formatDate = (iso?: string | null, withTime = true) =>
  iso
    ? new Date(iso).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        ...(withTime ? { hour: 'numeric', minute: '2-digit', hour12: true } : {}),
        timeZone: 'Asia/Manila',
      })
    : '—';

const formatDistance = (m: number) => (m >= 1000 ? `${(m / 1000).toFixed(1)} km` : `${Math.round(m)} m`);

/**
 * "Validate" view for a cash incentive candidate: every event the youth signed up
 * for or attended, and whether they actually attended it.
 */
export default function YouthEventValidationModal({
  open,
  onClose,
  url,
  youthName,
  onSelect,
  selectDisabled,
  selectLoading,
  selectLabel = 'Add to Program',
}: Props) {
  const { data, isLoading, error } = useQuery({
    queryKey: ['youth-event-attendance', url],
    queryFn: async () => (await axios.get<YouthEventAttendanceResponse>(url as string)).data,
    enabled: open && !!url,
    staleTime: 30_000,
  });

  const summary = data?.summary;

  return (
    <Modal
      open={open}
      onCancel={onClose}
      width={860}
      destroyOnHidden
      title={
        <span className="inline-flex items-center gap-2">
          <ListChecks size={18} className="text-emerald-700" />
          Validate event participation{youthName ? `: ${youthName}` : ''}
        </span>
      }
      footer={
        <div className="flex justify-end gap-2">
          <Button onClick={onClose}>Close</Button>
          {onSelect && (
            <Button
              type="primary"
              icon={<Plus size={14} />}
              disabled={selectDisabled}
              loading={selectLoading}
              onClick={onSelect}
              className="!bg-emerald-600 hover:!bg-emerald-700"
            >
              {selectLabel}
            </Button>
          )}
        </div>
      }
    >
      {error ? (
        <Alert type="error" showIcon message="Unable to load this youth's event attendance." />
      ) : (
        <div className="space-y-4">
          <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <SummaryTile icon={<ListChecks size={15} />} label="Events joined" value={summary?.total} tone="slate" />
            <SummaryTile icon={<CalendarCheck2 size={15} />} label="Attended" value={summary?.attended} tone="emerald" />
            <SummaryTile icon={<CalendarX2 size={15} />} label="Did not attend" value={summary?.missed} tone="rose" />
            <SummaryTile icon={<CalendarClock size={15} />} label="Upcoming" value={summary?.upcoming} tone="sky" />
          </div>

          <Table<YouthEventParticipation>
            rowKey="id"
            size="small"
            loading={isLoading}
            dataSource={data?.events ?? []}
            pagination={{ pageSize: 8, size: 'small', hideOnSinglePage: true }}
            locale={{ emptyText: 'This youth has not joined any events yet.' }}
            columns={[
              {
                title: 'Event',
                key: 'event',
                render: (_, e) => (
                  <div className="leading-tight">
                    <p className="font-semibold text-slate-900">{e.title}</p>
                    <p className="mt-0.5 inline-flex items-center gap-1 text-[11px] text-slate-500">
                      {e.category && <span>{e.category} •</span>}
                      <MapPin size={11} /> {e.venue_name}
                    </p>
                  </div>
                ),
              },
              {
                title: 'Date',
                key: 'date',
                width: 130,
                render: (_, e) => <span className="text-xs text-slate-600">{formatDate(e.starts_at, false)}</span>,
              },
              {
                title: 'Attendance',
                key: 'result',
                width: 230,
                render: (_, e) => (
                  <div className="leading-tight">
                    <Tag color={RESULT_TAG[e.result].color} className="m-0 text-[11px] font-semibold">
                      {RESULT_TAG[e.result].label}
                    </Tag>
                    {e.result === 'attended' && (
                      <p className="mt-1 text-[11px] text-slate-500">
                        {formatDate(e.attended_at)}
                        {e.method && ` • ${METHOD_LABEL[e.method] ?? e.method}`}
                        {e.distance_from_venue != null && ` • ${formatDistance(e.distance_from_venue)} from venue`}
                      </p>
                    )}
                  </div>
                ),
              },
            ]}
          />
        </div>
      )}
    </Modal>
  );
}

function SummaryTile({
  icon,
  label,
  value,
  tone,
}: {
  icon: React.ReactNode;
  label: string;
  value?: number;
  tone: 'slate' | 'emerald' | 'rose' | 'sky';
}) {
  const tones = {
    slate: 'border-slate-200 bg-slate-50 text-slate-700',
    emerald: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    rose: 'border-rose-200 bg-rose-50 text-rose-800',
    sky: 'border-sky-200 bg-sky-50 text-sky-800',
  };

  return (
    <div className={`rounded-xl border p-3 ${tones[tone]}`}>
      <p className="inline-flex items-center gap-1.5 text-[11px] font-bold tracking-wide uppercase">
        {icon} {label}
      </p>
      <p className="mt-1 text-xl font-black">{value ?? '—'}</p>
    </div>
  );
}
