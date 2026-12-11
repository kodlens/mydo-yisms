import BrandLogo from '@/components/brand-logo';
import MydoLogo from '@/components/mydo-logo';
import { Head, router } from '@inertiajs/react';
import { Button, DatePicker, Select } from 'antd';
import dayjs, { type Dayjs } from 'dayjs';
import { ArrowLeft, CalendarDays, Coins, Printer } from 'lucide-react';

type RecipientRow = {
  id: number;
  reference_code?: string | null;
  full_name: string;
  barangay: string;
  program_code?: string | null;
  program_title: string;
  amount: number;
  released_at?: string | null;
  acknowledgment_reference?: string | null;
  released_by?: string | null;
};

type ProgramOption = {
  id: number;
  code: string;
  title: string;
  funding_year: number;
};

type Props = {
  records: RecipientRow[];
  totalAmount: number;
  programs: ProgramOption[];
  filters: { program_id: number | null; from: string | null; to: string | null };
  generatedAt: string;
  preparedBy: string;
};

const peso = (value: number) =>
  '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const formatDateTime = (iso?: string | null) => {
  if (!iso) return { date: '—', time: '' };
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return { date: '—', time: '' };
  return {
    date: d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'Asia/Manila' }),
    time: d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'Asia/Manila' }),
  };
};

const formatDate = (value: string) => dayjs(value).format('MMM D, YYYY');

export default function AdminCashIncentiveRecipientsPrintPage({
  records,
  totalAmount,
  programs,
  filters,
  generatedAt,
  preparedBy,
}: Props) {
  const selectedProgram = programs.find((p) => p.id === filters.program_id) ?? null;

  // Reload the list from the server with the new filters.
  const applyFilters = (next: Partial<Props['filters']>) => {
    const merged = { ...filters, ...next };
    router.get(
      route('admin.reports.cash-incentive-recipients'),
      {
        program_id: merged.program_id ?? undefined,
        from: merged.from ?? undefined,
        to: merged.to ?? undefined,
      },
      { preserveScroll: true, replace: true }
    );
  };

  const periodLabel =
    filters.from && filters.to
      ? `${formatDate(filters.from)} – ${formatDate(filters.to)}`
      : filters.from
        ? `From ${formatDate(filters.from)}`
        : filters.to
          ? `Up to ${formatDate(filters.to)}`
          : 'All dates';

  return (
    <div className="min-h-screen bg-slate-100 p-4 text-slate-900 sm:p-8 print:bg-white print:p-0">
      <Head title="Cash Incentive Recipients" />

      {/* Top Screen Action Bar (Hidden when printing) */}
      <div className="mx-auto mb-6 flex max-w-5xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-xs print:hidden">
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

        <div className="flex flex-wrap items-center gap-2">
          <Select
            value={filters.program_id ?? 'all'}
            onChange={(val) => applyFilters({ program_id: val === 'all' ? null : Number(val) })}
            className="min-w-56"
            popupMatchSelectWidth={false}
            options={[
              { value: 'all', label: 'All Cash Incentive Programs' },
              ...programs.map((p) => ({ value: p.id, label: `${p.title} (${p.funding_year})` })),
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
            placeholder={['Received from', 'Received to']}
            format="MMM D, YYYY"
          />
        </div>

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
            <h1 className="text-lg font-black tracking-wide text-slate-950 uppercase sm:text-xl">
              Official List of Cash Incentive Recipients
            </h1>
            <p className="mt-0.5 text-xs text-slate-600">
              Youth who received a cash incentive, with the date and time received and the amount
            </p>

            <p className="mt-3 text-base font-bold text-slate-950">
              {selectedProgram ? selectedProgram.title : 'All Cash Incentive Programs'}
            </p>
            <div className="mt-1 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-xs font-medium text-slate-700">
              {selectedProgram && (
                <span className="inline-flex items-center gap-1">
                  <Coins size={12} className="text-slate-500" />
                  {selectedProgram.code} · FY {selectedProgram.funding_year}
                </span>
              )}
              <span className="inline-flex items-center gap-1">
                <CalendarDays size={12} className="text-slate-500" />
                {periodLabel}
              </span>
            </div>
            <p className="mt-1 text-[11px] text-slate-500">Generated on {generatedAt}</p>
          </div>
        </header>

        {/* Recipients Table */}
        <section className="mb-8">
          <div className="mb-2 text-xs font-bold tracking-wider text-slate-800 uppercase">
            Recipients ({records.length} Youth)
          </div>

          <div className="overflow-x-auto">
            <table className="w-full border-collapse border border-slate-300 text-left text-xs">
              <thead>
                <tr className="bg-slate-100 text-[11px] font-bold tracking-wide text-slate-800 uppercase print:bg-slate-100">
                  <th className="w-9 border border-slate-300 px-2 py-2 text-center">#</th>
                  <th className="w-28 border border-slate-300 px-2.5 py-2">Ref Code</th>
                  <th className="border border-slate-300 px-2.5 py-2">Youth Full Name</th>
                  <th className="w-32 border border-slate-300 px-2.5 py-2">Barangay</th>
                  {!selectedProgram && (
                    <th className="border border-slate-300 px-2.5 py-2">Cash Incentive Program</th>
                  )}
                  <th className="w-36 border border-slate-300 px-2.5 py-2">Date &amp; Time Received</th>
                  <th className="w-28 border border-slate-300 px-2.5 py-2 text-right">Amount</th>
                </tr>
              </thead>
              <tbody>
                {records.length > 0 ? (
                  records.map((row, index) => {
                    const received = formatDateTime(row.released_at);
                    return (
                      <tr key={row.id} className="break-inside-avoid odd:bg-white even:bg-slate-50/40">
                        <td className="border border-slate-300 px-2 py-1.5 text-center font-mono text-[11px] text-slate-600">
                          {index + 1}
                        </td>
                        <td className="border border-slate-300 px-2.5 py-1.5 font-mono text-[11px] font-semibold text-slate-800">
                          {row.reference_code || '—'}
                        </td>
                        <td className="border border-slate-300 px-2.5 py-1.5 font-semibold text-slate-900">
                          {row.full_name}
                          {row.acknowledgment_reference && (
                            <div className="font-mono text-[10px] font-normal text-slate-500">
                              Ref #{row.acknowledgment_reference}
                            </div>
                          )}
                        </td>
                        <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-800">
                          {row.barangay}
                        </td>
                        {!selectedProgram && (
                          <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-800">
                            {row.program_title}
                          </td>
                        )}
                        <td className="border border-slate-300 px-2.5 py-1.5 text-[11px] text-slate-700">
                          <div className="font-medium text-slate-900">{received.date}</div>
                          {received.time && <div className="text-[10px] text-slate-500">{received.time}</div>}
                        </td>
                        <td className="border border-slate-300 px-2.5 py-1.5 text-right font-mono text-[11px] font-semibold text-slate-900">
                          {peso(row.amount)}
                        </td>
                      </tr>
                    );
                  })
                ) : (
                  <tr>
                    <td
                      colSpan={selectedProgram ? 6 : 7}
                      className="border border-slate-300 px-4 py-8 text-center text-xs italic text-slate-500"
                    >
                      No cash incentive has been released for the selected program and dates.
                    </td>
                  </tr>
                )}
              </tbody>
              {records.length > 0 && (
                <tfoot>
                  <tr className="bg-slate-100 font-bold text-slate-900 print:bg-slate-100">
                    <td
                      colSpan={selectedProgram ? 5 : 6}
                      className="border border-slate-300 px-2.5 py-2 text-right text-[11px] uppercase tracking-wide"
                    >
                      Total Amount Released
                    </td>
                    <td className="border border-slate-300 px-2.5 py-2 text-right font-mono text-xs">
                      {peso(totalAmount)}
                    </td>
                  </tr>
                </tfoot>
              )}
            </table>
          </div>
        </section>

        {/* Official Certification & Signature Block */}
        <footer className="break-inside-avoid border-t border-slate-300 pt-6">
          <p className="mb-10 text-center text-[11px] italic text-slate-600">
            I hereby certify that the above cash incentive releases are true, accurate, and generated from the official
            eKabataan Youth Information &amp; Scholarship Management System of the Municipal Youth Development Office.
          </p>

          <div className="grid grid-cols-2 gap-12 text-center text-xs sm:px-12">
            <div>
              <div className="mb-1 border-b border-slate-900 pb-1 font-bold text-slate-900 uppercase">
                {preparedBy}
              </div>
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
