import CashReleaseModal from '@/components/cash-incentives/admin/partials/admin-cash-release-modal';
import type { ReleaseRecipient } from '@/components/cash-incentives/staff/partials/cash-release-modal';
import DistributionBarangayTable from '@/components/cash-incentives/admin/partials/admin-distribution-barangay-table';
import DistributionEducationTable from '@/components/cash-incentives/admin/partials/admin-distribution-education-table';
import IndividualBeneficiaryLedgerModal from '@/components/cash-incentives/admin/partials/admin-individual-beneficiary-ledger-modal';
import ProgramBudgetStatsBar from '@/components/cash-incentives/admin/partials/admin-program-budget-stats-bar';
import ProgramCreateEditModal from '@/components/cash-incentives/admin/partials/admin-program-create-edit-modal';
import { ReleaseStatusBadge } from '@/components/cash-incentives/admin/partials/admin-release-status-badge';
import YouthEventValidationModal from '@/components/cash-incentives/youth-event-validation-modal';
import AdminAuthLayout from '@/layouts/admin-auth-layout';
import {
  CashIncentiveBeneficiary,
  CashIncentiveProgram,
  CashIncentiveProgramSummary,
  ProgramStudentRow,
  ProgramStudentsResponse,
} from '@/types/cash-incentive';
import { Head, Link, router } from '@inertiajs/react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import axios from 'axios';
import {
  Avatar,
  Button,
  Checkbox,
  Dropdown,
  Input,
  Modal,
  Select,
  Spin,
  Table,
  Tabs,
  Tag,
  message,
} from 'antd';
import type { ColumnsType } from 'antd/es/table';
import {
  ArrowLeft,
  CheckSquare,
  Download,
  Edit,
  FileText,
  ListChecks,
  Plus,
  MapPin,
  MoreVertical,
  Printer,
  RotateCcw,
  Search,
  Trash2,
  Users,
} from 'lucide-react';
import { type ComponentProps, useEffect, useState } from 'react';
import { User } from '@/types';

/** Shape of the reports summary endpoint, as the two distribution tables read it. */
type ProgramReports = {
  by_barangay?: ComponentProps<typeof DistributionBarangayTable>['data'];
  by_education?: ComponentProps<typeof DistributionEducationTable>['data'];
};

type Props = {
  program: CashIncentiveProgram;
  summary: CashIncentiveProgramSummary;
  beneficiaries: CashIncentiveBeneficiary[];
  barangays: { brgyCode: string; brgyDesc: string }[];
  auth: { user: User };
};

export default function AdminCashIncentiveProgramShowPage({
  program,
  summary,
  beneficiaries,
  barangays,
  auth,
}: Props) {
  const [activeTab, setActiveTab] = useState('beneficiaries');

  // Modals state
  const [validatingYouth, setValidatingYouth] = useState<ProgramStudentRow | null>(null);
  const [releaseRecipient, setReleaseRecipient] = useState<ReleaseRecipient | null>(null);
  const [releaseAddsToProgram, setReleaseAddsToProgram] = useState(false);
  const [addingYouthId, setAddingYouthId] = useState<number | null>(null);
  const [editProgramModalOpen, setEditProgramModalOpen] = useState(false);
  const [releaseModalOpen, setReleaseModalOpen] = useState(false);
  const [ledgerModalOpen, setLedgerModalOpen] = useState(false);
  const [selectedBeneficiary, setSelectedBeneficiary] = useState<CashIncentiveBeneficiary | null>(null);

  // Batch selection for releasing
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [batchReleasing, setBatchReleasing] = useState(false);

  // Filters
  const [searchQuery, setSearchQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [brgyFilter, setBrgyFilter] = useState<string>('all');

  // Student list: every youth who attended at least one event, loaded from the
  // server page by page. Filters are applied server-side.
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(10);
  const [debouncedSearch, setDebouncedSearch] = useState('');

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(searchQuery.trim());
      setPage(1);
    }, 350);
    return () => window.clearTimeout(timer);
  }, [searchQuery]);

  // Inertia actions (add, release, undo, remove) reload the `beneficiaries` prop;
  // bump a version so the student list refetches with the new state.
  const [listVersion, setListVersion] = useState(0);
  useEffect(() => {
    setListVersion((v) => v + 1);
  }, [beneficiaries]);

  const { data: studentsData, isFetching: studentsLoading } = useQuery({
    queryKey: ['program-students', program.id, debouncedSearch, statusFilter, brgyFilter, page, pageSize, listVersion],
    queryFn: async () =>
      (
        await axios.get<ProgramStudentsResponse>(route('admin.cash-incentives.students', program.id), {
          params: {
            search: debouncedSearch || undefined,
            membership: statusFilter,
            brgy_code: brgyFilter === 'all' ? undefined : brgyFilter,
            page,
            per_page: pageSize,
          },
        })
      ).data,
    placeholderData: keepPreviousData,
  });

  // Reports tab: loaded with axios only while the tab is open, and refreshed
  // after any add / release / undo through the same listVersion as the list.
  const {
    data: reportsData,
    isFetching: reportsLoading,
    isError: reportsError,
  } = useQuery({
    queryKey: ['program-reports', program.id, listVersion],
    queryFn: async () =>
      (await axios.get<ProgramReports>(route('admin.cash-incentives.reports.summary', program.id))).data,
    enabled: activeTab === 'reports',
  });

  const students = studentsData?.data ?? [];
  const totalStudents = studentsData?.total ?? 0;
  const isQuotaFull = beneficiaries.length >= program.max_beneficiaries;

  /**
   * Release cash straight from the Validate window. A student not yet in the
   * program is added to it and released in one step on the server.
   */
  const handleAddToProgram = (row: ProgramStudentRow) => {
    setAddingYouthId(row.youth_profile_id);
    router.post(
      route('admin.cash-incentives.beneficiaries.select', program.id),
      { youth_profile_id: row.youth_profile_id },
      {
        preserveScroll: true,
        onSuccess: () => message.success(`${row.full_name} added to this program.`),
        onError: (errs) => {
          const firstErr = Object.values(errs)[0];
          message.error(firstErr ? String(firstErr) : 'Could not add this student.');
        },
        onFinish: () => setAddingYouthId(null),
      }
    );
  };

  const handleReleaseFromValidate = (row: ProgramStudentRow) => {
    const b = row.beneficiary;
    if (b) {
      setReleaseRecipient(b);
      setReleaseAddsToProgram(false);
    } else {
      setReleaseRecipient({
        full_name: row.full_name,
        reference_code: row.reference_code ?? '',
        barangay: row.barangay,
        youth_profile_id: row.youth_profile_id,
      });
      setReleaseAddsToProgram(true);
    }
    setValidatingYouth(null);
    setReleaseModalOpen(true);
  };

  const validatingStatus = validatingYouth?.beneficiary?.release?.status;
  const validatingReleased = validatingStatus === 'released';
  const validatingBlocked = !validatingYouth?.beneficiary && isQuotaFull;
  const validatingPaidElsewhere = !validatingReleased && !!validatingYouth?.received_other_program;

  const handleOpenLedger = (b: CashIncentiveBeneficiary) => {
    setSelectedBeneficiary(b);
    setLedgerModalOpen(true);
  };

  const handleRevertRelease = (b: CashIncentiveBeneficiary) => {
    Modal.confirm({
      title: 'Undo Cash Release?',
      content: `Revert disbursement for ${b.full_name} back to Pending? This will restore ₱${Number(
        program.amount_per_beneficiary
      ).toLocaleString()} to the program balance.`,
      okText: 'Yes, Undo Release',
      okType: 'danger',
      cancelText: 'Cancel',
      onOk: () => {
        router.post(
          route('admin.cash-incentives.releases.revert', [program.id, b.id]),
          {},
          {
            preserveScroll: true,
            onSuccess: () => message.success('Disbursement reverted to pending.'),
          }
        );
      },
    });
  };

  const handleRemoveBeneficiary = (b: CashIncentiveBeneficiary) => {
    Modal.confirm({
      title: `Remove ${b.full_name} from list?`,
      content: 'This will remove this student from the program recipient list.',
      okText: 'Yes, Remove',
      okType: 'danger',
      cancelText: 'Cancel',
      onOk: () => {
        router.delete(route('admin.cash-incentives.beneficiaries.destroy', [program.id, b.id]), {
          preserveScroll: true,
          onSuccess: () => message.success('Beneficiary removed.'),
        });
      },
    });
  };

  const handleBatchRelease = () => {
    if (selectedIds.length === 0) return;
    Modal.confirm({
      title: `Confirm Batch Disbursement?`,
      content: `Mark ${selectedIds.length} checked students as Cash Released? Total payout: ₱${(
        selectedIds.length * Number(program.amount_per_beneficiary)
      ).toLocaleString()}.`,
      okText: `Release to ${selectedIds.length} Students`,
      okType: 'primary',
      onOk: () => {
        setBatchReleasing(true);
        router.post(
          route('admin.cash-incentives.releases.batch', program.id),
          { beneficiary_ids: selectedIds },
          {
            preserveScroll: true,
            onSuccess: () => {
              setBatchReleasing(false);
              setSelectedIds([]);
              message.success('Selected beneficiaries marked as released!');
            },
            onError: () => setBatchReleasing(false),
          }
        );
      },
    });
  };

  const toggleSelectAll = (checked: boolean) => {
    if (checked) {
      // Only students in this program whose cash is not yet released
      setSelectedIds(pendingOnPage.map((b) => b.id));
    } else {
      setSelectedIds([]);
    }
  };

  const toggleSelectOne = (id: number, checked: boolean) => {
    if (checked) {
      setSelectedIds((prev) => [...prev, id]);
    } else {
      setSelectedIds((prev) => prev.filter((item) => item !== id));
    }
  };

  const formattedAmount =
    '₱' +
    Number(program.amount_per_beneficiary).toLocaleString('en-PH', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });

  const columns: ColumnsType<ProgramStudentRow> = [
    {
      title: 'Student',
      key: 'name',
      render: (_, row) => {
        const b = row.beneficiary;
        const isPendingRelease = !!b && b.release?.status !== 'released' && !row.received_other_program;

        return (
          <div className="flex items-center gap-3">
            {isPendingRelease && (
              <Checkbox
                checked={selectedIds.includes(b.id)}
                onChange={(e) => toggleSelectOne(b.id, e.target.checked)}
              />
            )}
            <Avatar size="default" className="!bg-teal-600 font-bold shrink-0">
              {row.full_name[0] || 'Y'}
            </Avatar>
            <div className="min-w-0 leading-tight">
              <button
                type="button"
                onClick={() => (b ? handleOpenLedger(b) : setValidatingYouth(row))}
                className="text-left font-bold text-sm text-slate-900 hover:text-emerald-700 transition truncate max-w-56 block"
              >
                {row.full_name}
              </button>
              <div className="flex items-center gap-1.5 mt-0.5 text-xs text-slate-500 flex-wrap">
                {row.reference_code && (
                  <span className="font-mono text-[10px] text-emerald-800 font-bold bg-emerald-50 px-1.5 py-0.2 rounded border border-emerald-200">
                    {row.reference_code}
                  </span>
                )}
                <span>•</span>
                <span className="inline-flex items-center gap-0.5">
                  <MapPin size={11} className="text-slate-400" /> {row.barangay}
                </span>
              </div>
            </div>
          </div>
        );
      },
    },
    {
      title: 'School & Program',
      key: 'education',
      render: (_, row) => (
        <div className="leading-tight text-xs">
          <Tag color="cyan" className="text-[10px] m-0 mb-0.5">
            {row.beneficiary?.educational_status || row.educational_status || 'Enrolled'}
          </Tag>
          <p className="text-slate-700 font-medium truncate max-w-44">{row.school_name || 'N/A'}</p>
          {row.program && row.program !== 'N/A' && (
            <p className="text-[11px] text-slate-400 truncate max-w-44">{row.program}</p>
          )}
        </div>
      ),
    },
    {
      title: 'Events',
      key: 'events',
      align: 'center',
      render: (_, row) => (
        <button
          type="button"
          onClick={() => setValidatingYouth(row)}
          title="Validate event attendance"
        >
          <Tag color="green" className="m-0 cursor-pointer text-[11px] font-semibold">
            {row.events_attended_count} attended
            {row.events_joined_count > 0 && ` / ${row.events_joined_count} joined`}
          </Tag>
        </button>
      ),
    },
    {
      title: 'Program Status',
      key: 'release_status',
      align: 'center',
      render: (_, row) => {
        const b = row.beneficiary;
        const other = row.received_other_program;
        const isReleased = b?.release?.status === 'released';
        const otherTag =
          other && !isReleased ? (
            <Tag color="orange" className="m-0 mt-1 text-[11px] whitespace-normal">
              Received from {other.program_title ?? 'another program'}
              {other.released_at ? ` · ${other.released_at}` : ''}
            </Tag>
          ) : null;

        if (!b) {
          return (
            <div className="flex flex-col items-center">
              <Tag color="default" className="m-0 text-[11px]">
                Not in program
              </Tag>
              {otherTag}
            </div>
          );
        }
        return (
          <div>
            {otherTag}
            <ReleaseStatusBadge status={b.release?.status} />
            {isReleased && b.release?.actual_release_date && (
              <span className="text-[10px] text-slate-400 block mt-0.5">{b.release.actual_release_date}</span>
            )}
            {isReleased && b.release?.released_by && (
              <span className="text-[10px] text-emerald-700 block font-medium">By: {b.release.released_by}</span>
            )}
            {b.release?.acknowledgment_reference && (
              <span className="text-[10px] font-mono text-slate-500 block">#{b.release.acknowledgment_reference}</span>
            )}
          </div>
        );
      },
    },
    {
      title: 'Action',
      key: 'action',
      align: 'right',
      render: (_, row) => {
        const b = row.beneficiary;
        const isReleased = b?.release?.status === 'released';
        const validateItem = {
          key: 'validate',
          icon: <ListChecks size={14} />,
          label: 'Validate Event Attendance',
          onClick: () => setValidatingYouth(row),
        };

        return (
          <div className="flex items-center justify-end">
            <Dropdown
              trigger={['click']}
              menu={{
                items: !b
                  ? [
                      validateItem,
                      {
                        key: 'add',
                        icon: <Plus size={14} />,
                        label: row.received_other_program
                          ? 'Add to Program (received from another program)'
                          : isQuotaFull
                            ? `Add to Program (full: ${program.max_beneficiaries})`
                            : 'Add to Program',
                        disabled: !!row.received_other_program || isQuotaFull || addingYouthId !== null,
                        onClick: () => handleAddToProgram(row),
                      },
                    ]
                  : [
                      validateItem,
                      {
                        key: 'ledger',
                        icon: <FileText size={14} />,
                        label: 'View Dossier Ledger',
                        onClick: () => handleOpenLedger(b),
                      },
                      isReleased
                        ? {
                            key: 'undo',
                            icon: <RotateCcw size={14} />,
                            label: 'Undo / Revert to Pending',
                            danger: true,
                            onClick: () => handleRevertRelease(b),
                          }
                        : {
                            key: 'remove',
                            icon: <Trash2 size={14} />,
                            label: 'Remove from Program',
                            danger: true,
                            onClick: () => handleRemoveBeneficiary(b),
                          },
                    ],
              }}
            >
              <Button type="text" shape="circle" icon={<MoreVertical size={15} />} aria-label="More actions" />
            </Dropdown>
          </div>
        );
      },
    },
  ];

  // Students on this page who are in the program and still awaiting their cash
  // (those already paid by another program cannot be released here)
  const pendingOnPage = students
    .filter((s) => !s.received_other_program)
    .map((s) => s.beneficiary)
    .filter((b): b is CashIncentiveBeneficiary => !!b && b.release?.status !== 'released');

  return (
    <AdminAuthLayout user={auth.user} header={program.title}>
      <Head title={`${program.title} | Cash Incentives`} />

      <div className="space-y-6">
        {/* Header Bar */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="space-y-1">
            <Link
              href={route('admin.cash-incentives.index')}
              className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-emerald-700 transition mb-1"
            >
              <ArrowLeft size={14} /> Back to Incentive Programs
            </Link>

            <div className="flex items-center gap-2 flex-wrap">
              <span className="font-mono text-xs font-bold text-emerald-900 bg-emerald-50 px-2.5 py-1 rounded-md border border-emerald-200">
                {program.code}
              </span>
              <Tag color="success" className="font-bold uppercase text-xs">
                {program.status}
              </Tag>
              <Tag color="blue" className="font-semibold text-xs">
                {program.funding_year} Funding Year
              </Tag>
            </div>

            <h1 className="text-2xl font-black tracking-tight text-slate-900">
              {program.title}
            </h1>
            <p className="text-sm text-slate-500">{program.description || 'No description provided.'}</p>
          </div>

          <div className="flex items-center gap-2 flex-wrap shrink-0">
            <Button
              icon={<Edit size={15} />}
              onClick={() => setEditProgramModalOpen(true)}
              className="font-medium"
            >
              Settings
            </Button>

            <Button
              icon={<Download size={15} />}
              href={route('admin.cash-incentives.reports.export-csv', program.id)}
              download
              className="font-medium"
            >
              Export CSV
            </Button>

            <Button
              type="primary"
              icon={<Printer size={15} />}
              href={route('admin.reports.cash-incentive-recipients', { program_id: program.id })}
              className="!bg-emerald-700 hover:!bg-emerald-800 font-semibold"
            >
              Print
            </Button>
          </div>
        </div>

        {/* Dynamic Budget Stats */}
        <ProgramBudgetStatsBar summary={summary} />

        {/* Tabbed Workspace */}
        <div className="rounded-2xl border border-slate-200/80 bg-white shadow-xs p-5">
          <Tabs
            activeKey={activeTab}
            onChange={setActiveTab}
            items={[
              {
                key: 'beneficiaries',
                label: (
                  <span className="inline-flex items-center gap-2 font-bold text-sm">
                    <Users size={16} />
                    Students & Releasing ({beneficiaries.length} / {program.max_beneficiaries} in program)
                  </span>
                ),
                children: (
                  <div className="space-y-4 pt-2">
                    {/* Batch Release Toolbar when students are selected */}
                    {selectedIds.length > 0 && (
                      <div className="flex items-center justify-between bg-emerald-50 border border-emerald-300 rounded-xl p-3 shadow-xs">
                        <div className="flex items-center gap-2 text-xs font-bold text-emerald-950">
                          <CheckSquare size={16} className="text-emerald-700" />
                          <span>
                            {selectedIds.length} student{selectedIds.length > 1 ? 's' : ''} checked for payout (Total: ₱
                            {(selectedIds.length * Number(program.amount_per_beneficiary)).toLocaleString()})
                          </span>
                        </div>
                        <div className="flex items-center gap-2">
                          <Button size="small" onClick={() => setSelectedIds([])}>
                            Cancel
                          </Button>
                          <Button
                            type="primary"
                            loading={batchReleasing}
                            onClick={handleBatchRelease}
                            className="!bg-emerald-600 hover:!bg-emerald-700 font-bold"
                          >
                            Mark {selectedIds.length} as Released
                          </Button>
                        </div>
                      </div>
                    )}

                    {/* Filter controls */}
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50/70 p-3.5 rounded-xl border border-slate-200">
                      <div className="flex items-center gap-2 flex-1 flex-wrap">
                        <div className="w-full sm:w-64">
                          <Input
                            placeholder="Search student, reference code, barangay..."
                            prefix={<Search size={14} className="text-slate-400" />}
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            allowClear
                          />
                        </div>

                        <Select
                          value={statusFilter}
                          onChange={(v) => {
                            setStatusFilter(v);
                            setPage(1);
                            setSelectedIds([]);
                          }}
                          style={{ width: 190 }}
                          options={[
                            { value: 'all', label: 'All Students' },
                            { value: 'not_in_program', label: 'Not in Program' },
                            { value: 'in_program', label: 'In Program' },
                            { value: 'pending', label: '🟡 In Program · Pending Release' },
                            { value: 'released', label: '🟢 In Program · Released' },
                          ]}
                        />

                        <Select
                          value={brgyFilter}
                          onChange={(v) => {
                            setBrgyFilter(v);
                            setPage(1);
                            setSelectedIds([]);
                          }}
                          style={{ width: 170 }}
                          showSearch
                          optionFilterProp="label"
                          options={[
                            { value: 'all', label: 'All Barangays' },
                            ...barangays.map((b) => ({ value: b.brgyCode, label: b.brgyDesc })),
                          ]}
                        />
                      </div>

                      <div className="flex items-center gap-3 text-xs text-slate-500">
                        {pendingOnPage.length > 0 && (
                          <Checkbox
                            checked={selectedIds.length > 0 && selectedIds.length === pendingOnPage.length}
                            indeterminate={selectedIds.length > 0 && selectedIds.length < pendingOnPage.length}
                            onChange={(e) => toggleSelectAll(e.target.checked)}
                          >
                            Select All Pending on Page
                          </Checkbox>
                        )}
                        <span>
                          <strong>{totalStudents}</strong> students who attended at least one event
                        </span>
                      </div>
                    </div>

                    {/* Students Table */}
                    <div className="overflow-x-auto rounded-xl border border-slate-200">
                      <Table<ProgramStudentRow>
                        columns={columns}
                        dataSource={students}
                        rowKey="youth_profile_id"
                        loading={studentsLoading}
                        locale={{
                          emptyText: 'No students found. Only youth who attended at least one event are listed here.',
                        }}
                        pagination={{
                          current: page,
                          pageSize,
                          total: totalStudents,
                          size: 'small',
                          showSizeChanger: true,
                          pageSizeOptions: [10, 20, 50],
                          onChange: (p, size) => {
                            setPage(p);
                            setPageSize(size);
                            setSelectedIds([]);
                          },
                        }}
                      />
                    </div>
                  </div>
                ),
              },
              {
                key: 'reports',
                label: (
                  <span className="inline-flex items-center gap-2 font-bold text-sm">
                    <FileText size={16} />
                    Distribution Reports & Analytics
                  </span>
                ),
                children: (
                  <div className="space-y-6 pt-2">
                    <div className="flex items-center justify-between">
                      <div>
                        <h3 className="text-base font-bold text-slate-900">
                          Program Distribution Analytics
                        </h3>
                        <p className="text-xs text-slate-500">
                          Breakdown of cash releases by barangay and educational status.
                        </p>
                      </div>

                      <Button
                        type="primary"
                        icon={<Download size={14} />}
                        href={route('admin.cash-incentives.reports.export-csv', program.id)}
                        download
                        className="!bg-emerald-600 hover:!bg-emerald-700"
                      >
                        Download Full CSV
                      </Button>
                    </div>

                    {reportsError && (
                      <p className="text-xs font-semibold text-rose-600">
                        Could not load the reports. Refresh the page and try again.
                      </p>
                    )}

                    <Spin spinning={reportsLoading}>
                      <div className="space-y-6">
                        {/* Barangay Distribution */}
                        <div>
                          <h4 className="text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">
                            1. Distribution by Barangay
                          </h4>
                          <DistributionBarangayTable data={reportsData?.by_barangay || []} />
                        </div>

                        {/* Educational Status Distribution */}
                        <div>
                          <h4 className="text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">
                            2. Recipients by Educational Status
                          </h4>
                          <DistributionEducationTable data={reportsData?.by_education || []} />
                        </div>
                      </div>
                    </Spin>
                  </div>
                ),
              },
            ]}
          />
        </div>
      </div>

      {/* Validate a student's event attendance */}
      <YouthEventValidationModal
        open={validatingYouth !== null}
        onClose={() => setValidatingYouth(null)}
        url={
          validatingYouth
            ? route('admin.cash-incentives.youth.event-attendance', [program.id, validatingYouth.youth_profile_id])
            : null
        }
        youthName={validatingYouth?.full_name}
        onSelect={() => {
          if (validatingYouth) handleReleaseFromValidate(validatingYouth);
        }}
        selectLabel={
          validatingReleased
            ? 'Already Released'
            : validatingPaidElsewhere
              ? 'Received from Another Program'
              : validatingBlocked
                ? `Program Full (${program.max_beneficiaries})`
                : `Release Cash (${formattedAmount})`
        }
        selectDisabled={validatingReleased || validatingPaidElsewhere || validatingBlocked}
      />

      {/* Program Settings Modal */}
      <ProgramCreateEditModal
        open={editProgramModalOpen}
        onClose={() => setEditProgramModalOpen(false)}
        program={program}
      />

      {/* Cash Release Modal */}
      <CashReleaseModal
        open={releaseModalOpen}
        onClose={() => setReleaseModalOpen(false)}
        beneficiary={releaseRecipient}
        addsToProgram={releaseAddsToProgram}
        program={program}
      />

      {/* Individual Beneficiary Ledger Modal */}
      <IndividualBeneficiaryLedgerModal
        open={ledgerModalOpen}
        onClose={() => setLedgerModalOpen(false)}
        beneficiary={selectedBeneficiary}
        program={program}
      />
    </AdminAuthLayout>
  );
}
