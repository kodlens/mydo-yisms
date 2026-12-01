import BrandLogo from '@/components/brand-logo';
import MydoLogo from '@/components/mydo-logo';
import { Head } from '@inertiajs/react';
import { Button, Segmented } from 'antd';
import { ArrowLeft, CalendarDays, CheckCircle2, MapPin, Printer, Users, XCircle } from 'lucide-react';
import { useMemo, useState } from 'react';

type FilterMode = 'all' | 'attended' | 'unattended';

type ActivityInfo = {
  id: number;
  title: string;
  slug: string;
  status: string;
  starts_at?: string | null;
  ends_at?: string | null;
  venue_name: string;
  venue_address?: string | null;
  capacity?: number | null;
  category_name?: string | null;
};

type SummaryInfo = {
  total_registered: number;
  attended_count: number;
  unattended_count: number;
  attendance_rate: number;
};

type AttendanceRow = {
  youth_profile_id: number;
  reference_code?: string | null;
  full_name: string;
  sex?: string | null;
  mobile_number?: string | null;
  email?: string | null;
  barangay: string;
  school_name?: string | null;
  program?: string | null;
  year?: number | null;
  registered_at?: string | null;
  has_attended: boolean;
  method?: 'qr' | 'manual' | string | null;
  attended_at?: string | null;
  remarks?: string | null;
  recorded_by_name?: string | null;
};

type Props = {
  activity: ActivityInfo;
  summary: SummaryInfo;
  records: AttendanceRow[];
  initialFilter: FilterMode;
  generatedAt: string;
  preparedBy: string;
};

const formatDateTime = (iso?: string | null) => {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
    timeZone: 'Asia/Manila',
  });
};

const formatSchedule = (startsAt?: string | null, endsAt?: string | null) => {
  if (!startsAt) return '—';
  const start = new Date(startsAt);
  if (Number.isNaN(start.getTime())) return startsAt;

  const startStr = start.toLocaleString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
    timeZone: 'Asia/Manila',
  });

  if (!endsAt) return startStr;
  const end = new Date(endsAt);
  if (Number.isNaN(end.getTime())) return startStr;

  const sameDay =
    start.toLocaleDateString('en-US', { timeZone: 'Asia/Manila' }) ===
    end.toLocaleDateString('en-US', { timeZone: 'Asia/Manila' });

  const endStr = sameDay
    ? end.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: 'Asia/Manila',
      })
    : end.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: 'Asia/Manila',
      });

  return `${startStr} – ${endStr}`;
};

const REPORT_TITLES: Record<FilterMode, { title: string; subtitle: string }> = {
  all: {
    title: 'Official Youth Event Attendance Master List',
    subtitle: 'Complete roster of confirmed youth registrants (Attended & Did Not Attend)',
  },
  attended: {
    title: 'Official List of Youth Who Attended',
    subtitle: 'Verified present youth participants recorded via QR Pass or Manual Check-in',
  },
  unattended: {
    title: 'Official List of Registered Youth Who Did Not Attend',
    subtitle: 'Confirmed youth registrants with no attendance check-in recorded for this event',
  },
};

export default function StaffActivityAttendancePrintPage({
  activity,
  summary,
  records,
  initialFilter,
  generatedAt,
  preparedBy,
}: Props) {
  const [filter, setFilter] = useState<FilterMode>(initialFilter || 'all');

  const filteredRecords = useMemo(() => {
    if (filter === 'attended') return records.filter((r) => r.has_attended);
    if (filter === 'unattended') return records.filter((r) => !r.has_attended);
    return records;
  }, [records, filter]);

  const handleFilterChange = (next: FilterMode) => {
    setFilter(next);
    const url = new URL(window.location.href);
    url.searchParams.set('filter', next);
    window.history.replaceState({}, '', url.toString());
  };

  const reportMeta = REPORT_TITLES[filter];

  return (
    <div className="min-h-screen bg-slate-100 p-4 text-slate-900 sm:p-8 print:bg-white print:p-0">
      <Head title={`${reportMeta.title} - ${activity.title}`} />

      {/* Top Screen Action Bar (Hidden when printing) */}
      <div className="mx-auto mb-6 flex max-w-5xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-xs print:hidden">
        <Button
          icon={<ArrowLeft size={16} />}
          onClick={() => {
            if (window.history.length > 1) {
              window.history.back();
            } else {
              window.location.href = `/staff/events-activities/${activity.id}/attendance`;
            }
          }}
          className="font-medium"
        >
          Back
        </Button>

        <Segmented
          value={filter}
          onChange={(val) => handleFilterChange(val as FilterMode)}
          options={[
            {
              value: 'all',
              label: (
                <span className="inline-flex items-center gap-1.5 px-1 text-xs font-semibold">
                  <Users size={14} />
                  All Youth Attendance ({summary.total_registered})
                </span>
              ),
            },
            {
              value: 'attended',
              label: (
                <span className="inline-flex items-center gap-1.5 px-1 text-xs font-semibold text-emerald-700">
                  <CheckCircle2 size={14} />
                  Who Attended ({summary.attended_count})
                </span>
              ),
            },
            {
              value: 'unattended',
              label: (
                <span className="inline-flex items-center gap-1.5 px-1 text-xs font-semibold text-rose-700">
                  <XCircle size={14} />
                  Who Did Not Attend ({summary.unattended_count})
                </span>
              ),
            },
          ]}
        />

        <Button
          type="primary"
          icon={<Printer size={16} />}
          onClick={() => window.print()}
          className="!bg-emerald-700 hover:!bg-emerald-800 font-semibold"
        >
          Print Report
        </Button>
      </div>

      {/* Printable Sheet */}
      <div className="mx-auto max-w-5xl rounded-2xl border border-slate-200 bg-white p-8 shadow-sm sm:p-10 print:max-w-none print:rounded-none print:border-none print:p-2 print:shadow-none">
        {/* Official MYDO Header */}
        <header className="border-b-2 border-slate-900 pb-5 mb-6">
          <div className="flex items-center justify-between gap-4">
            <div className="flex items-center gap-3.5">
              <div className="rounded-full bg-white p-1 ring-1 ring-slate-200">
                <MydoLogo className="h-14 w-14 rounded-full" />
              </div>
              <div>
                <p className="text-[10px] font-bold tracking-widest text-slate-500 uppercase">
                  Republic of the Philippines
                </p>
                <h2 className="text-base font-black tracking-tight text-slate-900 uppercase">
                  Municipal Youth Development Office (MYDO)
                </h2>
                <p className="text-xs font-medium text-slate-600">
                  eKabataan Youth Information &amp; Scholarship Management System
                </p>
              </div>
            </div>

            <div className="rounded-xl border border-slate-200 bg-slate-50 p-2">
              <BrandLogo className="h-11 w-11" />
            </div>
          </div>

          <div className="mt-5 text-center">
            <h1 className="text-lg font-black tracking-wide text-slate-950 uppercase sm:text-xl">
              {reportMeta.title}
            </h1>
            <p className="mt-0.5 text-xs text-slate-600">{reportMeta.subtitle}</p>
            <p className="mt-1 font-mono text-[11px] text-slate-500">
              EVENT ID #{activity.id} • GENERATED ON {generatedAt.toUpperCase()}
            </p>
          </div>
        </header>

        {/* Event Details & Summary Counts */}
        <section className="mb-6 rounded-xl border border-slate-300 bg-slate-50/70 p-4 print:bg-white">
          <div className="grid gap-3 border-b border-slate-200 pb-3 text-xs sm:grid-cols-3">
            <div className="sm:col-span-2">
              <span className="block text-[10px] font-bold tracking-wider text-slate-500 uppercase">
                Event / Activity Title
              </span>
              <span className="text-sm font-bold text-slate-950">{activity.title}</span>
              {activity.category_name && (
                <span className="ml-2 rounded border border-slate-300 bg-white px-2 py-0.5 text-[10px] font-semibold text-slate-700">
                  {activity.category_name}
                </span>
              )}
            </div>
            <div>
              <span className="block text-[10px] font-bold tracking-wider text-slate-500 uppercase">
                Venue
              </span>
              <span className="inline-flex items-center gap-1 font-semibold text-slate-800">
                <MapPin size={12} className="text-slate-500" />
                {activity.venue_name}
              </span>
            </div>
            <div className="sm:col-span-3">
              <span className="block text-[10px] font-bold tracking-wider text-slate-500 uppercase">
                Schedule
              </span>
              <span className="inline-flex items-center gap-1 font-semibold text-slate-800">
                <CalendarDays size={12} className="text-slate-500" />
                {formatSchedule(activity.starts_at, activity.ends_at)}
              </span>
            </div>
          </div>

          <div className="mt-3 grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
            <div>
              <span className="block text-[10px] font-bold tracking-wider text-slate-500 uppercase">
                Confirmed Registrants
              </span>
              <span className="font-mono text-base font-black text-slate-900">
                {summary.total_registered}
              </span>
            </div>
            <div>
              <span className="block text-[10px] font-bold tracking-wider text-slate-500 uppercase">
                Attended (Present)
              </span>
              <span className="font-mono text-base font-black text-emerald-800">
                {summary.attended_count}
              </span>
            </div>
            <div>
              <span className="block text-[10px] font-bold tracking-wider text-slate-500 uppercase">
                Did Not Attend (Absent)
              </span>
              <span className="font-mono text-base font-black text-rose-700">
                {summary.unattended_count}
              </span>
            </div>
            <div>
              <span className="block text-[10px] font-bold tracking-wider text-slate-500 uppercase">
                Attendance Turnout Rate
              </span>
              <span className="font-mono text-base font-black text-slate-900">
                {summary.attendance_rate}%
              </span>
            </div>
          </div>
        </section>

        {/* Attendance Roster Table */}
        <section className="mb-8">
          <div className="mb-2 flex items-center justify-between text-xs">
            <span className="font-bold tracking-wider text-slate-800 uppercase">
              {filter === 'all'
                ? `Complete Attendance Roster (${filteredRecords.length} Youth)`
                : filter === 'attended'
                  ? `Youth Attendees Roster (${filteredRecords.length} Present)`
                  : `Non-Attending Youth Roster (${filteredRecords.length} Absent)`}
            </span>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full border-collapse border border-slate-300 text-left text-xs">
              <thead>
                <tr className="bg-slate-100 text-[11px] font-bold tracking-wide text-slate-800 uppercase print:bg-slate-100">
                  <th className="w-9 border border-slate-300 px-2 py-2 text-center">#</th>
                  <th className="w-28 border border-slate-300 px-2.5 py-2">Ref Code</th>
                  <th className="border border-slate-300 px-2.5 py-2">Youth Full Name</th>
                  <th className="w-16 border border-slate-300 px-2 py-2 text-center">Sex</th>
                  <th className="w-32 border border-slate-300 px-2.5 py-2">Barangay</th>
                  <th className="border border-slate-300 px-2.5 py-2">School / Course</th>
                  <th className="w-28 border border-slate-300 px-2.5 py-2">Mobile No.</th>
                  {filter !== 'unattended' && (
                    <th className="w-40 border border-slate-300 px-2.5 py-2">Check-In Time &amp; Mode</th>
                  )}
                  <th className="w-28 border border-slate-300 px-2.5 py-2 text-center">
                    {filter === 'unattended' ? 'Status / Remarks' : 'Attendance'}
                  </th>
                </tr>
              </thead>
              <tbody>
                {filteredRecords.length > 0 ? (
                  filteredRecords.map((row, index) => (
                    <tr key={row.youth_profile_id} className="break-inside-avoid odd:bg-white even:bg-slate-50/40">
                      <td className="border border-slate-300 px-2 py-1.5 text-center font-mono text-[11px] text-slate-600">
                        {index + 1}
                      </td>
                      <td className="border border-slate-300 px-2.5 py-1.5 font-mono text-[11px] font-semibold text-slate-800">
                        {row.reference_code || '—'}
                      </td>
                      <td className="border border-slate-300 px-2.5 py-1.5 font-semibold text-slate-900">
                        {row.full_name}
                      </td>
                      <td className="border border-slate-300 px-2 py-1.5 text-center text-[11px] text-slate-700">
                        {row.sex || '—'}
                      </td>
                      <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-800">
                        {row.barangay}
                      </td>
                      <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-700">
                        <div className="font-medium text-slate-800">{row.school_name || '—'}</div>
                        {row.program && (
                          <div className="text-[10px] text-slate-500">
                            {row.program}
                            {row.year ? ` (Yr ${row.year})` : ''}
                          </div>
                        )}
                      </td>
                      <td className="border border-slate-300 px-2.5 py-1.5 font-mono text-[11px] text-slate-700">
                        {row.mobile_number || '—'}
                      </td>
                      {filter !== 'unattended' && (
                        <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-700">
                          {row.has_attended ? (
                            <div>
                              <div className="font-medium text-slate-900">{formatDateTime(row.attended_at)}</div>
                              <div className="text-[10px] text-slate-500 uppercase">
                                {row.method === 'qr' ? 'QR Scan' : 'Manual'}
                                {row.recorded_by_name ? ` • ${row.recorded_by_name}` : ''}
                              </div>
                            </div>
                          ) : (
                            <span className="text-slate-400">—</span>
                          )}
                        </td>
                      )}
                      <td className="border border-slate-300 px-2.5 py-1.5 text-center text-[11px] font-bold">
                        {row.has_attended ? (
                          <span className="inline-block rounded border border-emerald-300 bg-emerald-50 px-2 py-0.5 text-[10px] text-emerald-900 uppercase">
                            Attended
                          </span>
                        ) : (
                          <span className="inline-block rounded border border-rose-300 bg-rose-50 px-2 py-0.5 text-[10px] text-rose-900 uppercase">
                            Did Not Attend
                          </span>
                        )}
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td
                      colSpan={filter !== 'unattended' ? 9 : 8}
                      className="border border-slate-300 px-4 py-8 text-center text-xs italic text-slate-500"
                    >
                      {filter === 'attended'
                        ? 'No youth attendance records have been logged for this event yet.'
                        : filter === 'unattended'
                          ? 'No absent / non-attending registered youth found for this event.'
                          : 'No confirmed youth registrations found for this event.'}
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </section>

        {/* Official Certification & Signature Block */}
        <footer className="break-inside-avoid border-t border-slate-300 pt-6">
          <p className="mb-10 text-center text-[11px] italic text-slate-600">
            I hereby certify that the above attendance records are true, accurate, and generated from the official
            eKabataan Youth Information &amp; Scholarship Management System of the Municipal Youth Development Office.
          </p>

          <div className="grid grid-cols-2 gap-12 text-center text-xs sm:px-12">
            <div>
              <div className="mb-1 border-b border-slate-900 pb-1 font-bold text-slate-900 uppercase">
                {preparedBy}
              </div>
              <span className="text-[11px] text-slate-500">Prepared &amp; Verified By (MYDO Staff)</span>
            </div>

            <div>
              <div className="mb-1 border-b border-slate-900 pb-1 font-bold text-slate-900 uppercase">
                Municipal Youth Development Officer
              </div>
              <span className="text-[11px] text-slate-500">Noted &amp; Approved By</span>
            </div>
          </div>
        </footer>
      </div>
    </div>
  );
}
