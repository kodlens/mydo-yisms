<?php

namespace App\Http\Controllers\Admin\CashIncentives;

use App\Http\Controllers\Staff\CashIncentives\StaffCashIncentiveReportController;

/**
 * Program reports, CSV export and the beneficiary dossier in the admin console.
 */
class AdminCashIncentiveReportController extends StaffCashIncentiveReportController
{
    protected function page(string $name): string
    {
        return "admin/cash-incentives/admin-{$name}";
    }
}
