import BrandLogo from '@/components/brand-logo';
import MydoLogo from '@/components/mydo-logo';
import { Head, router } from '@inertiajs/react';
import { Button, DatePicker, Segmented, Select } from 'antd';
import dayjs, { type Dayjs } from 'dayjs';
import { ArrowLeft, CalendarDays, MapPin, Printer } from 'lucide-react';

type StatusFilter = 'all' | 'pending' | 'approved' | 'rejected';

type RegistrationRow = {
  id: number;
  reference_code?: string | null;
  full_name: string;
  barangay: string;
  status: string;
  applied_at?: string | null;
  approved_at?: string | null;
  approved_by?: string | null;
  rejected_at?: string | null;
  rejected_by?: string | null;
  rejection_reason?: string | null;
};

type Filters = {
  status: StatusFilter;
  brgy_code: string | null;
  from: string | null;
  to: string | null;
};

type Props = {
  records: RegistrationRow[];
  counts: Record<StatusFilter, number>;
  barangays: { brgyCode: string; brgyDesc: string }[];
  filters: Filters;
  generatedAt: string;
  preparedBy: string;
};

const REPORT_TITLES: Record<StatusFilter, { title: string; subtitle: string }> = {
  all: {
    title: 'Youth Profile Registration Status Report',
    subtitle: 'Every youth registration with the date applied and the approval or rejection decision',
  },
  pending: {
    title: 'List of Youth Registrations Pending Review',
    subtitle: 'Youth who applied and are still waiting for approval',
  },
  approved: {
    title: 'List of Approved Youth Profiles',
    subtitle: 'Youth whose registration was approved, with the date applied and the date approved',
  },
  rejected: {
    title: 'List of Rejected Youth Registrations',
    subtitle: 'Youth whose registration was rejected, with the date and reason',
  },
};

const STATUS_STYLES: Record<string, string> = {
  approved: 'border-emerald-300 bg-emerald-50 text-emerald-900',
  rejected: 'border-rose-300 bg-rose-50 text-rose-900',
  pending: 'border-amber-300 bg-amber-50 text-amber-900',
};

const splitDateTime = (iso?: string | null) => {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return null;
  return {
    date: d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'Asia/Manila' }),
    time: d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'Asia/Manila' }),
  };
};

const formatDate = (value: string) => dayjs(value).format('MMM D, YYYY');

function DateCell({ iso, by }: { iso?: string | null; by?: string | null }) {
  const value = splitDateTime(iso);
  if (!value) return <span className="text-slate-400">—</span>;
  return (
    <div>
      <div className="font-medium text-slate-900">{value.date}</div>
      <div className="text-[10px] text-slate-500">
        {value.time}
        {by ? ` • ${by}` : ''}
      </div>
    </div>
  );
}

export default function AdminYouthRegistrationsPrintPage({
  records,
  counts,
  barangays,
  filters,
  generatedAt,
  preparedBy,
}: Props) {
  const reportMeta = REPORT_TITLES[filters.status] ?? REPORT_TITLES.all;
  const barangayName = barangays.find((b) => b.brgyCode === filters.brgy_code)?.brgyDesc ?? null;

  // Reload the list from the server with the new filters.
  const applyFilters = (next: Partial<Filters>) => {
    const merged = { ...filters, ...next };
    router.get(
      route('admin.reports.youth-registrations'),
      {
        status: merged.status === 'all' ? undefined : merged.status,
        brgy_code: merged.brgy_code ?? undefined,
        from: merged.from ?? undefined,
        to: merged.to ?? undefined,
      },
      { preserveScroll: true, replace: true }
    );
  };

  const periodLabel =
    filters.from && filters.to
      ? `Applied ${formatDate(filters.from)} – ${formatDate(filters.to)}`
      : filters.from
        ? `Applied from ${formatDate(filters.from)}`
        : filters.to
          ? `Applied up to ${formatDate(filters.to)}`
          : 'All application dates';

  // Columns that only make sense for some statuses are hidden for the others.
  const showApproved = filters.status === 'all' || filters.status === 'approved';
  const showRejected = filters.status === 'all' || filters.status === 'rejected';
  const showStatus = filters.status === 'all';
  const columnCount = 5 + (showStatus ? 1 : 0) + (showApproved ? 1 : 0) + (showRejected ? 1 : 0);

  return (
    <div className="min-h-screen bg-slate-100 p-4 text-slate-900 sm:p-8 print:bg-white print:p-0">
      <Head title={reportMeta.title} />

      {/* Top Screen Action Bar (Hidden when printing) */}
      <div className="mx-auto mb-6 flex max-w-6xl flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-xs print:hidden">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <Button
            icon={<ArrowLeft size={16} />}
            onClick={() => {
              if (window.history.length > 1) {
                window.history.back();
              } else {
                window.location.href = route('admin.reports.index');
              }
            }}
            className="font-medium"
          >
            Back
          </Button>

          <Segmented
            value={filters.status}
            onChange={(val) => applyFilters({ status: val as StatusFilter })}
            options={[
              { value: 'all', label: `All (${counts.all})` },
              { value: 'pending', label: `Pending (${counts.pending})` },
              { value: 'approved', label: `Approved (${counts.approved})` },
              { value: 'rejected', label: `Rejected (${counts.rejected})` },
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

        <div className="flex flex-wrap items-center gap-2">
          <Select
            value={filters.brgy_code ?? 'all'}
            onChange={(val) => applyFilters({ brgy_code: val === 'all' ? null : val })}
            className="min-w-56"
            showSearch
            optionFilterProp="label"
            options={[
              { value: 'all', label: 'All Barangays' },
              ...barangays.map((b) => ({ value: b.brgyCode, label: b.brgyDesc })),
            ]}
          />
          <DatePicker.RangePicker
            value={[filters.from ? dayjs(filters.from) : null, filters.to ? dayjs(filters.to) : null]}
            onChange={(range) => {
              const [start, end] = (range ?? [null, null]) as [Dayjs | null, Dayjs | null];
              applyFilters({
                from: start ? start.format('YYYY-MM-DD') : null,
                to: end ? end.format('YYYY-MM-DD') : null,
              });
            }}
            allowEmpty={[true, true]}
            placeholder={['Applied from', 'Applied to']}
            format="MMM D, YYYY"
          />
        </div>
      </div>

      {/* Printable Sheet */}
      <div className="mx-auto max-w-6xl rounded-2xl border border-slate-200 bg-white p-8 shadow-sm sm:p-10 print:max-w-none print:rounded-none print:border-none print:p-2 print:shadow-none">
        {/* Official MYDO Header */}
        <header className="mb-6 border-b-2 border-slate-900 pb-5">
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
            <h1 className="text-lg font-black tracking-wide text-slate-950 uppercase sm:text-xl">{reportMeta.title}</h1>
            <p className="mt-0.5 text-xs text-slate-600">{reportMeta.subtitle}</p>

            <div className="mt-3 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-xs font-medium text-slate-700">
              <span className="inline-flex items-center gap-1">
                <MapPin size={12} className="text-slate-500" />
                {barangayName ?? 'All Barangays'}
              </span>
              <span className="inline-flex items-center gap-1">
                <CalendarDays size={12} className="text-slate-500" />
                {periodLabel}
              </span>
            </div>
            <p className="mt-1 text-[11px] text-slate-500">Generated on {generatedAt}</p>
          </div>
        </header>

        {/* Registrations Table */}
        <section className="mb-8">
          <div className="mb-2 text-xs font-bold tracking-wider text-slate-800 uppercase">
            Youth Registrations ({records.length})
          </div>

          <div className="overflow-x-auto">
            <table className="w-full border-collapse border border-slate-300 text-left text-xs">
              <thead>
                <tr className="bg-slate-100 text-[11px] font-bold tracking-wide text-slate-800 uppercase print:bg-slate-100">
                  <th className="w-9 border border-slate-300 px-2 py-2 text-center">#</th>
                  <th className="w-28 border border-slate-300 px-2.5 py-2">Ref Code</th>
                  <th className="border border-slate-300 px-2.5 py-2">Youth Full Name</th>
                  <th className="w-32 border border-slate-300 px-2.5 py-2">Barangay</th>
                  <th className="w-32 border border-slate-300 px-2.5 py-2">Date Applied</th>
                  {showStatus && <th className="w-24 border border-slate-300 px-2.5 py-2 text-center">Status</th>}
                  {showApproved && <th className="w-36 border border-slate-300 px-2.5 py-2">Date Approved</th>}
                  {showRejected && <th className="w-44 border border-slate-300 px-2.5 py-2">Date Rejected &amp; Reason</th>}
                </tr>
              </thead>
              <tbody>
                {records.length > 0 ? (
                  records.map((row, index) => (
                    <tr key={row.id} className="break-inside-avoid odd:bg-white even:bg-slate-50/40">
                      <td className="border border-slate-300 px-2 py-1.5 text-center font-mono text-[11px] text-slate-600">
                        {index + 1}
                      </td>
                      <td className="border border-slate-300 px-2.5 py-1.5 font-mono text-[11px] font-semibold text-slate-800">
                        {row.reference_code || '—'}
                      </td>
                      <td className="border border-slate-300 px-2.5 py-1.5 font-semibold text-slate-900">{row.full_name}</td>
                      <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-800">{row.barangay}</td>
                      <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-700">
                        <DateCell iso={row.applied_at} />
                      </td>
                      {showStatus && (
                        <td className="border border-slate-300 px-2.5 py-1.5 text-center">
                          <span
                            className={`inline-block rounded border px-2 py-0.5 text-[10px] font-bold uppercase ${
                              STATUS_STYLES[row.status] ?? 'border-slate-300 bg-slate-50 text-slate-700'
                            }`}
                          >
                            {row.status}
                          </span>
                        </td>
                      )}
                      {showApproved && (
                        <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-700">
                          <DateCell iso={row.approved_at} by={row.approved_by} />
                        </td>
                      )}
                      {showRejected && (
                        <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-700">
                          <DateCell iso={row.rejected_at} by={row.rejected_by} />
                          {row.status === 'rejected' && row.rejection_reason && (
                            <div className="mt-0.5 text-[10px] italic text-rose-800">“{row.rejection_reason}”</div>
                          )}
                        </td>
                      )}
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td
                      colSpan={columnCount}
                      className="border border-slate-300 px-4 py-8 text-center text-xs italic text-slate-500"
                    >
                      No youth registrations match the selected status, barangay and dates.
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
            I hereby certify that the above youth registration records are true, accurate, and generated from the
            official eKabataan Youth Information &amp; Scholarship Management System of the Municipal Youth Development
            Office.
          </p>

          <div className="grid grid-cols-2 gap-12 text-center text-xs sm:px-12">
            <div>
              <div className="mb-1 border-b border-slate-900 pb-1 font-bold text-slate-900 uppercase">{preparedBy}</div>
              <span className="text-[11px] text-slate-500">Prepared &amp; Verified By (MYDO Administrator)</span>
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
