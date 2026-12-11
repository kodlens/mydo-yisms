<?php

namespace App\Http\Controllers\Admin\CashIncentives;

use App\Http\Controllers\Staff\CashIncentives\StaffCashIncentiveReleaseController;

/**
 * Cash releases in the admin console, including releasing straight from the
 * student list. Redirects back, so nothing differs from the staff console.
 */
class AdminCashIncentiveReleaseController extends StaffCashIncentiveReleaseController
{
}
