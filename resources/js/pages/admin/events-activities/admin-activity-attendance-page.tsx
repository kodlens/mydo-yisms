import AttendanceConfirmationCard, {
  ConfirmationData,
} from '@/components/events-activities/staff/partials/attendance-confirmation-card';
import AttendanceHistoryTable, {
  AttendeeRecord,
} from '@/components/events-activities/staff/partials/attendance-history-table';
import AttendanceStatsBar, {
  AttendanceSummary,
} from '@/components/events-activities/staff/partials/attendance-stats-bar';
import ManualCodeEntry from '@/components/events-activities/staff/partials/manual-code-entry';
import QrScanner from '@/components/events-activities/staff/partials/qr-scanner';
import SelfCheckinQrPanel from '@/components/events-activities/staff/partials/self-checkin-qr-panel';
import AdminAuthLayout from '@/layouts/admin-auth-layout';
import { SharedData } from '@/types';
import YouthAttendanceBrowser from '@/components/events-activities/staff/partials/youth-attendance-browser';
import { Head, Link, router } from '@inertiajs/react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Dropdown, Segmented, Tag } from 'antd';
import axios from 'axios';
import {
  ArrowLeft,
  CalendarDays,
  Camera,
  CheckCircle2,
  ChevronDown,
  Printer,
  UserPlus,
  XCircle,
  Keyboard,
  Lock,
  MapPin,
  QrCode,
  RefreshCw,
  Users,
} from 'lucide-react';
import { ReactElement, ReactNode, useState } from 'react';

type ActivityProps = {
  id: number;
  title: string;
  slug: string;
  status: string;
  starts_at?: string | null;
  ends_at?: string | null;
  venue_name: string;
  venue_address?: string | null;
  capacity?: number | null;
  category_name?: string;
  has_ended?: boolean;
  has_venue_pin?: boolean;
  checkin_radius_meters?: number | null;
};

type Props = {
  activity: ActivityProps;
  initialSummary: AttendanceSummary;
};

const AdminActivityAttendancePage = ({ activity, initialSummary }: Props) => {
  const hasEnded = Boolean(activity.has_ended);
  // qr/manual: admin records the youth's code. display: youth scan the event QR themselves.
  const [inputMode, setInputMode] = useState<'qr' | 'manual' | 'display'>('qr');
  const [submitting, setSubmitting] = useState<boolean>(false);
  const [confirmation, setConfirmation] = useState<ConfirmationData | null>(null);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const queryClient = useQueryClient();
  const [searchQuery, setSearchQuery] = useState('');
  const [methodFilter, setMethodFilter] = useState('');

  const { data, isFetching, refetch } = useQuery({
    queryKey: ['admin-activity-attendance', activity.id, searchQuery, methodFilter],
    queryFn: async () => {
      const response = await axios.get(
        `/admin/events-activities/${activity.id}/attendance/data`,
        {
          params: {
            search: searchQuery,
            method: methodFilter,
          },
        }
      );
      return response.data;
    },
    initialData: {
      summary: initialSummary,
      attendances: { data: [], total: 0 },
    },
    refetchInterval: 12000,
  });

  const summary = data?.summary ?? initialSummary;
  const attendees: AttendeeRecord[] = data?.attendances?.data ?? [];
  const totalAttendees: number = data?.attendances?.total ?? 0;

  const handleRecordAttendance = async (code: string, remarks?: string, methodOverride?: 'qr' | 'manual') => {
    if (submitting || hasEnded) return;

    setSubmitting(true);
    setErrorMessage(null);

    const method = methodOverride || inputMode;

    try {
      const response = await axios.post(
        `/admin/events-activities/${activity.id}/attendance`,
        {
          reference_code: code,
          method: method,
          remarks: remarks,
        }
      );

      if (response.data.success) {
        setConfirmation(response.data.data);
        refetch();
        queryClient.invalidateQueries({ queryKey: ['admin-activity-youth-directory', activity.id] });
      }
    } catch (err) {
      const data = axios.isAxiosError<{ message?: string; errors?: Record<string, string[]> }>(err)
        ? err.response?.data
        : undefined;
      const msg =
        data?.errors?.duplicate?.[0] ||
        data?.errors?.reference_code?.[0] ||
        data?.errors?.activity?.[0] ||
        data?.message ||
        'Unable to record attendance. Please check the code and try again.';

      setErrorMessage(msg);
      setConfirmation(null);
    } finally {
      setSubmitting(false);
    }
  };

  const handleRemoveAttendance = async (attendanceId: number, reason: string) => {
    await axios.delete(
      `/admin/events-activities/${activity.id}/attendance/${attendanceId}`,
      {
        data: { reason },
      }
    );
    refetch();
    queryClient.invalidateQueries({ queryKey: ['admin-activity-youth-directory', activity.id] });
  };

  const formatSchedule = (startsAt?: string | null, endsAt?: string | null) => {
    if (!startsAt) return '—';
    try {
      const start = new Date(startsAt).toLocaleString('en-US', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Manila',
      });
      const end = endsAt
        ? new Date(endsAt).toLocaleTimeString('en-US', {
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
            timeZone: 'Asia/Manila',
          })
        : '';
      return `${start} - ${end}`;
    } catch {
      return startsAt;
    }
  };

  return (
    <>
      <Head title={`Attendance: ${activity.title}`} />

      <div className="mx-auto max-w-7xl space-y-6">
        {/* Top Header & Navigation */}
        <div className="flex flex-col gap-4 border-b border-stone-200 pb-5 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-center gap-3">
            <Link
              href="/admin/events-activities"
              className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-stone-200 bg-white text-stone-600 hover:bg-stone-50 hover:text-stone-900"
              title="Back to Events & Activities"
            >
              <ArrowLeft className="h-4 w-4" />
            </Link>

            <div>
              <div className="flex items-center gap-2">
                <span className="text-xs font-bold tracking-wider text-amber-700 uppercase">
                  {activity.category_name || 'Event'} Attendance
                </span>
                <Tag color={activity.status === 'published' ? 'green' : 'default'} className="text-[10px] uppercase">
                  {activity.status}
                </Tag>
                {hasEnded && (
                  <Tag color="default" className="text-[10px] uppercase">
                    Ended
                  </Tag>
                )}
              </div>
              <h1 className="text-2xl font-extrabold tracking-tight text-stone-900">
                {activity.title}
              </h1>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {!hasEnded && (
              <a
                href="#youth-attendance-browser"
                className="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100"
              >
                <UserPlus className="h-4 w-4 text-amber-700" />
                <span>Browse &amp; Add Youth</span>
              </a>
            )}

            <Dropdown
              trigger={['click']}
              placement="bottomRight"
              menu={{
                items: [
                  {
                    key: 'print-all',
                    icon: <Users size={15} />,
                    label: `Print All Youth Attendance (${summary.approved_registrations_count})`,
                    onClick: () => router.visit(`/admin/events-activities/${activity.id}/attendance/print?filter=all`),
                  },
                  {
                    key: 'print-attended',
                    icon: <CheckCircle2 size={15} className="text-emerald-600" />,
                    label: `Print Youth Who Attended (${summary.attended_count})`,
                    onClick: () =>
                      router.visit(`/admin/events-activities/${activity.id}/attendance/print?filter=attended`),
                  },
                  {
                    key: 'print-unattended',
                    icon: <XCircle size={15} className="text-rose-600" />,
                    label: `Print Youth Who Did Not Attend (${summary.unattended_count})`,
                    onClick: () =>
                      router.visit(`/admin/events-activities/${activity.id}/attendance/print?filter=unattended`),
                  },
                ],
              }}
            >
              <Button
                type="primary"
                icon={<Printer className="h-3.5 w-3.5" />}
                className="!bg-amber-700 hover:!bg-amber-800 text-xs font-semibold"
              >
                <span className="inline-flex items-center gap-1">
                  Print Attendance <ChevronDown size={13} />
                </span>
              </Button>
            </Dropdown>

            <Link
              href={`/admin/events-activities/${activity.id}/participants`}
              className="inline-flex items-center gap-1.5 rounded-lg border border-stone-200 bg-white px-3.5 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50"
            >
              <Users className="h-4 w-4 text-stone-500" />
              <span>Manage Sign-ups</span>
            </Link>

            <Button
              icon={<RefreshCw className={`h-3.5 w-3.5 ${isFetching ? 'animate-spin' : ''}`} />}
              onClick={() => refetch()}
              className="text-xs"
            >
              Sync
            </Button>
          </div>
        </div>

        {/* Activity Quick Info Bar */}
        <div className="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-stone-200 bg-white px-4 py-2.5 text-xs text-stone-600 shadow-2xs">
          <span className="flex items-center gap-1.5">
            <CalendarDays className="h-4 w-4 text-emerald-700" />
            <span>{formatSchedule(activity.starts_at, activity.ends_at)}</span>
          </span>
          <span className="flex items-center gap-1.5">
            <MapPin className="h-4 w-4 text-emerald-700" />
            <span>{activity.venue_name}</span>
          </span>
          {activity.capacity && (
            <span className="flex items-center gap-1.5">
              <Users className="h-4 w-4 text-emerald-700" />
              <span>Capacity: {activity.capacity} seats</span>
            </span>
          )}
        </div>

        {/* Live Metrics Bar */}
        <AttendanceStatsBar summary={summary} />

        {/* Main Attendance Check-in Station */}
        <div className="grid gap-6 lg:grid-cols-[1.05fr_1fr]">
          {/* Left Column: Check-in Workstation */}
          <div className="space-y-4">
            <div className="rounded-2xl border border-stone-200 bg-white p-5 shadow-xs">
              <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h2 className="text-base font-bold text-stone-900">
                    Check-in Terminal
                  </h2>
                  <p className="text-xs text-stone-500">
                    {inputMode === 'display'
                      ? 'Youth scan this QR with their phone to check themselves in'
                      : 'Scan youth QR event pass or enter reference code'}
                  </p>
                </div>

                <Segmented
                  disabled={hasEnded}
                  value={inputMode}
                  onChange={(val) => setInputMode(val as 'qr' | 'manual' | 'display')}
                  options={[
                    {
                      label: (
                        <div className="flex items-center gap-1.5 px-1 py-0.5">
                          <Camera className="h-3.5 w-3.5" />
                          <span>QR Scanner</span>
                        </div>
                      ),
                      value: 'qr',
                    },
                    {
                      label: (
                        <div className="flex items-center gap-1.5 px-1 py-0.5">
                          <Keyboard className="h-3.5 w-3.5" />
                          <span>Manual Code</span>
                        </div>
                      ),
                      value: 'manual',
                    },
                    {
                      label: (
                        <div className="flex items-center gap-1.5 px-1 py-0.5">
                          <QrCode className="h-3.5 w-3.5" />
                          <span>Show QR</span>
                        </div>
                      ),
                      value: 'display',
                    },
                  ]}
                />
              </div>

              <div className="mb-4">
                <AttendanceConfirmationCard
                  data={confirmation}
                  error={errorMessage}
                  onClear={() => {
                    setConfirmation(null);
                    setErrorMessage(null);
                  }}
                />
              </div>

              {hasEnded ? (
                <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed border-stone-300 bg-stone-50 px-4 py-10 text-center">
                  <Lock className="h-6 w-6 text-stone-400" />
                  <p className="text-sm font-semibold text-stone-700">This event has ended</p>
                  <p className="max-w-sm text-xs text-stone-500">
                    Check-in is closed. You can still review or correct the recorded attendance.
                  </p>
                </div>
              ) : inputMode === 'display' ? (
                <SelfCheckinQrPanel
                  attendanceBaseUrl={`/admin/events-activities/${activity.id}/attendance`}
                  activityTitle={activity.title}
                  venueName={activity.venue_name}
                  hasVenuePin={Boolean(activity.has_venue_pin)}
                  checkinRadiusMeters={activity.checkin_radius_meters}
                />
              ) : inputMode === 'qr' ? (
                <QrScanner
                  disabled={submitting}
                  onScan={(code) => handleRecordAttendance(code, undefined, 'qr')}
                />
              ) : (
                <ManualCodeEntry
                  loading={submitting}
                  onSubmit={(code, remarks) => handleRecordAttendance(code, remarks, 'manual')}
                />
              )}
            </div>
          </div>

          {/* Right Column: Real-time Attendee Log */}
          <div>
            <AttendanceHistoryTable
              attendees={attendees}
              total={totalAttendees}
              loading={isFetching}
              onRefresh={() => refetch()}
              onSearchChange={(q) => setSearchQuery(q)}
              onMethodChange={(m) => setMethodFilter(m)}
              onRemove={handleRemoveAttendance}
            />
          </div>
        </div>

        {/* Full-Width Browse Youth Directory & Manual Attendance Manager */}
        <YouthAttendanceBrowser
          activityId={activity.id}
          activityStatus={activity.status}
          hasEnded={hasEnded}
          onChanged={() => refetch()}
          basePath="/admin"
        />
      </div>
    </>
  );
};

AdminActivityAttendancePage.layout = (page: ReactNode) => (
  <AdminAuthLayout user={(page as ReactElement<SharedData>).props.auth.user} header="Attendance Management">
    {page}
  </AdminAuthLayout>
);

export default AdminActivityAttendancePage;
