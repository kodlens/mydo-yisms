import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  App,
  Button,
  Empty,
  Input,
  Pagination,
  Popconfirm,
  Segmented,
  Space,
  Table,
  Tag,
  Tooltip,
} from 'antd';
import axios from 'axios';
import {
  CheckCircle2,
  Clock,
  MapPin,
  RefreshCw,
  Search,
  UserCheck,
  UserMinus,
  UserPlus,
  Users,
  XCircle,
} from 'lucide-react';
import { useEffect, useState } from 'react';

type DirectoryYouth = {
  id: number;
  reference_code?: string | null;
  full_name: string;
  email?: string | null;
  mobile_number?: string | null;
  barangay: string;
  school_name?: string | null;
  program?: string | null;
  year?: number | null;
  registration_status?: 'pending' | 'approved' | 'rejected' | 'cancelled' | string | null;
  has_attended: boolean;
  attendance_id?: number | null;
  attended_at?: string | null;
  attendance_method?: string | null;
};

type DirectoryResponse = {
  success: boolean;
  youth: {
    data: DirectoryYouth[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
};

type FilterType = 'all' | 'registered' | 'unregistered' | 'attended' | 'unattended';

type Props = {
  activityId: number;
  activityStatus: string;
  /** Once the event is over, adding youth or marking them present is blocked. */
  hasEnded?: boolean;
  onChanged?: () => void;
  /** URL prefix of the console using this panel: '/staff' (default) or '/admin'. */
  basePath?: '/staff' | '/admin';
};

export default function YouthAttendanceBrowser({
  activityId,
  activityStatus,
  hasEnded = false,
  onChanged,
  basePath = '/staff',
}: Props) {
  const { notification } = App.useApp();
  const queryClient = useQueryClient();

  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [filter, setFilter] = useState<FilterType>('all');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(10);
  const [loadingYouthId, setLoadingYouthId] = useState<number | null>(null);

  const isActivityLocked = activityStatus === 'cancelled' || activityStatus === 'draft';
  const isAddLocked = isActivityLocked || hasEnded;

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setSearch(searchInput.trim());
      setPage(1);
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput]);

  const { data, isFetching, refetch } = useQuery({
    queryKey: [`${basePath.slice(1)}-activity-youth-directory`, activityId, search, filter, page, perPage],
    queryFn: async () => {
      const response = await axios.get<DirectoryResponse>(
        `${basePath}/events-activities/${activityId}/attendance/youth-directory`,
        {
          params: {
            search,
            filter,
            page,
            per_page: perPage,
          },
        }
      );
      return response.data;
    },
  });

  const rows = data?.youth?.data ?? [];
  const total = data?.youth?.total ?? 0;

  const refreshAll = async () => {
    await Promise.all([
      refetch(),
      queryClient.invalidateQueries({ queryKey: [`${basePath.slice(1)}-activity-attendance`, activityId] }),
    ]);
    onChanged?.();
  };

  const handleManualAdd = async (youth: DirectoryYouth, mode: 'attend' | 'register') => {
    setLoadingYouthId(youth.id);
    try {
      const res = await axios.post(
        `${basePath}/events-activities/${activityId}/attendance/youth/${youth.id}/add`,
        { mode }
      );
      if (res.data?.success) {
        notification.success({
          message: mode === 'attend' ? 'Attendance Recorded' : 'Added to Event',
          description: res.data.message,
          placement: 'topRight',
        });
        await refreshAll();
      }
    } catch (err) {
      const msg = axios.isAxiosError(err)
        ? err.response?.data?.message || 'Unable to update youth event status.'
        : 'Unable to update youth event status.';
      notification.error({
        message: 'Action Failed',
        description: msg,
        placement: 'topRight',
      });
    } finally {
      setLoadingYouthId(null);
    }
  };

  const handleManualRemove = async (youth: DirectoryYouth, scope: 'attendance' | 'event') => {
    setLoadingYouthId(youth.id);
    try {
      const res = await axios.delete(
        `${basePath}/events-activities/${activityId}/attendance/youth/${youth.id}/remove`,
        {
          data: { scope },
        }
      );
      if (res.data?.success) {
        notification.info({
          message: scope === 'event' ? 'Removed from Event' : 'Attendance Removed',
          description: res.data.message,
          placement: 'topRight',
        });
        await refreshAll();
      }
    } catch (err) {
      const msg = axios.isAxiosError(err)
        ? err.response?.data?.message || 'Unable to remove record.'
        : 'Unable to remove record.';
      notification.error({
        message: 'Removal Failed',
        description: msg,
        placement: 'topRight',
      });
    } finally {
      setLoadingYouthId(null);
    }
  };

  const formatTime = (iso?: string | null) => {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '';
    return d.toLocaleString('en-US', {
      month: 'short',
      day: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      hour12: true,
      timeZone: 'Asia/Manila',
    });
  };

  return (
    <section
      id="youth-attendance-browser"
      className="scroll-mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs"
    >
      <div className="h-1.5 bg-gradient-to-r from-emerald-700 via-teal-600 to-cyan-600" />

      <div className="p-5 sm:p-6">
        {/* Module Header */}
        <div className="flex flex-col gap-4 border-b border-slate-100 pb-5 lg:flex-row lg:items-center lg:justify-between">
          <div className="flex items-start gap-3">
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200">
              <Users className="h-5 w-5" />
            </span>
            <div>
              <h2 className="text-base font-bold text-slate-900">
                Browse Youth Directory — Manual Event &amp; Attendance Manager
              </h2>
              <p className="mt-0.5 text-xs text-slate-500">
                Search verified youth profiles to manually add them into this event, mark them present, or remove them from event attendance.
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <Segmented
              size="middle"
              value={filter}
              onChange={(val) => {
                setFilter(val as FilterType);
                setPage(1);
              }}
              options={[
                { label: 'All Youth', value: 'all' },
                { label: 'In Event', value: 'registered' },
                { label: 'Not in Event', value: 'unregistered' },
                { label: 'Attended', value: 'attended' },
                { label: 'Absent', value: 'unattended' },
              ]}
            />
            <Button
              icon={<RefreshCw className={`h-4 w-4 ${isFetching ? 'animate-spin' : ''}`} />}
              onClick={() => refetch()}
              title="Refresh Youth Directory"
            />
          </div>
        </div>

        {/* Search Bar */}
        <div className="my-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <Input
            allowClear
            size="large"
            value={searchInput}
            onChange={(e) => setSearchInput(e.target.value)}
            prefix={<Search className="mr-1.5 h-4 w-4 text-slate-400" />}
            placeholder="Search youth by name, reference code (YD-...), barangay, email, or school..."
            className="sm:max-w-md"
          />

          <p className="text-xs font-medium text-slate-500">
            Showing <strong className="text-slate-800">{rows.length}</strong> of{' '}
            <strong className="text-slate-800">{total}</strong> verified youth profiles
          </p>
        </div>

        {/* Directory Table */}
        <Table<DirectoryYouth>
          dataSource={rows}
          rowKey="id"
          loading={isFetching}
          pagination={false}
          scroll={{ x: 940 }}
          size="middle"
          rowClassName={() => 'hover:bg-slate-50/80'}
          className="overflow-hidden rounded-xl border border-slate-200 [&_.ant-table-thead>tr>th]:bg-slate-50 [&_.ant-table-thead>tr>th]:text-xs [&_.ant-table-thead>tr>th]:font-bold [&_.ant-table-thead>tr>th]:text-slate-600 [&_.ant-table-thead>tr>th]:uppercase"
          locale={{
            emptyText: (
              <Empty
                image={Empty.PRESENTED_IMAGE_SIMPLE}
                description={
                  <span className="text-xs text-slate-500">
                    No matching youth profiles found for the selected filter.
                  </span>
                }
              />
            ),
          }}
        >
          <Table.Column<DirectoryYouth>
            title="Youth Member"
            key="youth"
            width={260}
            render={(_, row) => (
              <div>
                <p className="font-bold text-slate-900">{row.full_name}</p>
                <div className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                  {row.reference_code && (
                    <code className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-emerald-800">
                      {row.reference_code}
                    </code>
                  )}
                  {row.email && <span className="truncate">{row.email}</span>}
                </div>
              </div>
            )}
          />

          <Table.Column<DirectoryYouth>
            title="Barangay & School"
            key="barangay"
            width={230}
            render={(_, row) => (
              <div className="text-xs">
                <p className="inline-flex items-center gap-1 font-semibold text-slate-800">
                  <MapPin size={12} className="text-teal-700" />
                  {row.barangay}
                </p>
                {row.school_name && (
                  <p className="mt-0.5 truncate text-[11px] text-slate-500" title={row.school_name}>
                    {row.school_name}
                  </p>
                )}
              </div>
            )}
          />

          <Table.Column<DirectoryYouth>
            title="Event Sign-Up"
            key="registration"
            width={140}
            render={(_, row) => {
              const regStatus = row.registration_status;
              if (regStatus === 'approved') {
                return (
                  <Tag color="green" className="m-0 text-xs font-semibold">
                    In Event
                  </Tag>
                );
              }
              if (regStatus === 'pending') {
                return (
                  <Tag color="gold" className="m-0 text-xs font-semibold">
                    Pending Approval
                  </Tag>
                );
              }
              return (
                <Tag color="default" className="m-0 text-xs text-slate-500">
                  Not Added
                </Tag>
              );
            }}
          />

          <Table.Column<DirectoryYouth>
            title="Attendance Status"
            key="attendance"
            width={180}
            render={(_, row) =>
              row.has_attended ? (
                <div>
                  <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-900">
                    <CheckCircle2 size={12} className="text-emerald-700" />
                    Attended
                  </span>
                  {row.attended_at && (
                    <p className="mt-1 flex items-center gap-1 text-[11px] text-slate-500">
                      <Clock size={11} />
                      {formatTime(row.attended_at)}
                    </p>
                  )}
                </div>
              ) : (
                <span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                  <XCircle size={12} className="text-slate-400" />
                  Not Attended
                </span>
              )
            }
          />

          <Table.Column<DirectoryYouth>
            title="Manual Actions"
            key="actions"
            fixed="right"
            width={270}
            align="right"
            render={(_, row) => {
              const isBusy = loadingYouthId === row.id;
              const isInEvent =
                row.registration_status === 'approved' || row.registration_status === 'pending';

              if (row.has_attended) {
                return (
                  <Space size="small">
                    <Popconfirm
                      title="Remove from event attendance?"
                      description={`Mark ${row.full_name} as not attended (keeps event registration)?`}
                      onConfirm={() => handleManualRemove(row, 'attendance')}
                      okText="Remove Attendance"
                      okButtonProps={{ danger: true }}
                    >
                      <Button
                        danger
                        size="small"
                        loading={isBusy}
                        disabled={isActivityLocked}
                        icon={<UserMinus size={14} />}
                        className="text-xs font-semibold"
                      >
                        Remove Attendance
                      </Button>
                    </Popconfirm>

                    <Popconfirm
                      title="Remove completely from event?"
                      description={`Remove both attendance and event sign-up for ${row.full_name}?`}
                      onConfirm={() => handleManualRemove(row, 'event')}
                      okText="Remove from Event"
                      okButtonProps={{ danger: true }}
                    >
                      <Tooltip title="Remove from event & attendance">
                        <Button
                          danger
                          type="text"
                          size="small"
                          disabled={isActivityLocked || isBusy}
                          icon={<XCircle size={15} />}
                        />
                      </Tooltip>
                    </Popconfirm>
                  </Space>
                );
              }

              return (
                <Space size="small">
                  {!isInEvent && (
                    <Tooltip title="Add youth to event participant list without marking attendance yet">
                      <Button
                        size="small"
                        loading={isBusy}
                        disabled={isAddLocked}
                        icon={<UserPlus size={14} />}
                        onClick={() => handleManualAdd(row, 'register')}
                        className="text-xs font-medium"
                      >
                        Add to Event
                      </Button>
                    </Tooltip>
                  )}

                  <Button
                    type="primary"
                    size="small"
                    loading={isBusy}
                    disabled={isAddLocked}
                    icon={<UserCheck size={14} />}
                    onClick={() => handleManualAdd(row, 'attend')}
                    className="!bg-emerald-700 hover:!bg-emerald-800 text-xs font-semibold"
                  >
                    {isInEvent ? 'Mark Present' : 'Add & Mark Present'}
                  </Button>

                  {isInEvent && (
                    <Popconfirm
                      title="Remove from event?"
                      description={`Withdraw ${row.full_name} from this event's participant list?`}
                      onConfirm={() => handleManualRemove(row, 'event')}
                      okText="Remove"
                      okButtonProps={{ danger: true }}
                    >
                      <Tooltip title="Remove from event">
                        <Button
                          danger
                          type="text"
                          size="small"
                          disabled={isActivityLocked || isBusy}
                          icon={<UserMinus size={15} />}
                        />
                      </Tooltip>
                    </Popconfirm>
                  )}
                </Space>
              );
            }}
          />
        </Table>

        {total > 0 && (
          <div className="mt-4 flex justify-end">
            <Pagination
              current={page}
              pageSize={perPage}
              total={total}
              showSizeChanger
              pageSizeOptions={[10, 20, 50]}
              responsive
              onChange={(nextPage, nextPerPage) => {
                setPage(nextPerPage !== perPage ? 1 : nextPage);
                setPerPage(nextPerPage);
              }}
              showTotal={(val, range) => `${range[0]}–${range[1]} of ${val} youth`}
            />
          </div>
        )}
      </div>
    </section>
  );
}
