<?php

namespace App\Http\Controllers\Admin\CashIncentives;

use App\Http\Controllers\Staff\CashIncentives\StaffCashIncentiveProgramController;

/**
 * Cash incentive programs in the admin console: same rules and data as the
 * staff console (including the student list), rendered with admin pages and routes.
 */
class AdminCashIncentiveProgramController extends StaffCashIncentiveProgramController
{
    protected string $area = 'admin';
}
