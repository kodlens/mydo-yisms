<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\CashIncentiveProgram;
use App\Models\CashIncentiveRelease;
use App\Services\Staff\StaffReportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffReportController extends Controller
{
    public function __construct(
        protected StaffReportService $reportService
    ) {}

    /**
     * Render the staff reports analytics & summary view.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'program_id' => $request->query('program_id'),
            'year' => $request->query('year'),
        ];

        $reportData = $this->reportService->getReportsData($filters);

        return Inertia::render('staff/reports/staff-reports-page', [
            'reportData' => $reportData,
        ]);
    }

    /**
     * Return JSON for asynchronous updates or queries.
     */
    public function data(Request $request): JsonResponse
    {
        $filters = [
            'program_id' => $request->query('program_id'),
            'year' => $request->query('year'),
        ];

        return response()->json($this->reportService->getReportsData($filters));
    }

    /**
     * Export reports to CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = [
            'program_id' => $request->query('program_id'),
            'year' => $request->query('year'),
        ];

        $type = $request->query('type', 'barangay');

        return $this->reportService->exportCsv($filters, $type);
    }

    /**
     * Printable list of youth who received a cash incentive: when, how much, and from which program.
     * Optional filters: program_id, from, to (dates the cash was released).
     */
    public function cashIncentiveRecipients(Request $request): Response
    {
        $validated = $request->validate([
            'program_id' => ['nullable', 'integer', 'exists:cash_incentive_programs,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $programId = $validated['program_id'] ?? null;
        $from = ! empty($validated['from']) ? Carbon::parse($validated['from'], 'Asia/Manila')->startOfDay() : null;
        $to = ! empty($validated['to']) ? Carbon::parse($validated['to'], 'Asia/Manila')->endOfDay() : null;

        $releases = CashIncentiveRelease::query()
            ->where('status', 'released')
            ->when($programId, fn ($q) => $q->where('program_id', $programId))
            ->when($from, fn ($q) => $q->where('actual_release_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('actual_release_date', '<=', $to))
            ->with(['program:id,code,title', 'beneficiary.youthProfile.barangay', 'releasedBy:id,fname,lname'])
            ->orderBy('actual_release_date')
            ->get();

        $records = $releases->map(function (CashIncentiveRelease $release) {
            $beneficiary = $release->beneficiary;
            $youth = $beneficiary?->youthProfile;

            return [
                'id' => $release->id,
                'reference_code' => $youth?->reference_code,
                'full_name' => trim(implode(' ', array_filter([
                    $youth?->lname ? "{$youth->lname}," : null,
                    $youth?->fname,
                    $youth?->mname,
                    $youth?->suffix,
                ]))) ?: 'Unknown Youth',
                'barangay' => $beneficiary?->historical_brgy_name ?: ($youth?->barangay?->brgyDesc ?? 'N/A'),
                'program_code' => $release->program?->code,
                'program_title' => $release->program?->title ?? 'N/A',
                'amount' => (float) $release->amount,
                'released_at' => $release->actual_release_date?->toIso8601String(),
                'acknowledgment_reference' => $release->acknowledgment_reference,
                'released_by' => $release->releasedBy
                    ? trim("{$release->releasedBy->fname} {$release->releasedBy->lname}")
                    : null,
            ];
        })->values();

        $staffUser = $request->user();
        $preparedBy = trim(implode(' ', array_filter([$staffUser?->fname, $staffUser?->mname, $staffUser?->lname])))
            ?: ($staffUser?->username ?? 'MYDO Staff Officer');

        return Inertia::render('staff/reports/staff-cash-incentive-recipients-print-page', [
            'records' => $records,
            'totalAmount' => (float) $releases->sum('amount'),
            'programs' => CashIncentiveProgram::query()
                ->orderByDesc('funding_year')
                ->orderBy('title')
                ->get(['id', 'code', 'title', 'funding_year']),
            'filters' => [
                'program_id' => $programId ? (int) $programId : null,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
            'generatedAt' => now('Asia/Manila')->format('M d, Y h:i A'),
            'preparedBy' => $preparedBy,
        ]);
    }
}
